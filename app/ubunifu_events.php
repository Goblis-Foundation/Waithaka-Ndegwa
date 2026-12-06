<?php
declare(strict_types=1);
/** Public source mirror, not a booking calendar or an opportunity publication importer. */
const UBI_EVENTS_ENDPOINT='https://www.ubunifuinstitute.com/api/public/events/waithaka/';
const UBI_EVENTS_STORAGE='ubunifu.public.events.v1';
const UBI_EVENTS_REFRESH_SECONDS=900;
const UBI_EVENTS_MAX_AGE=1800;
function ubie_text(mixed $v,int $max,bool $required=false):string {
    if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||trim($v)!==$v||($required&&$v==='')||mb_strlen($v)>$max||preg_match('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]/',$v))throw new RuntimeException('Invalid public event text');
    return $v;
}
function ubie_day(mixed $s):string {
    if(!is_string($s))throw new RuntimeException('Invalid event day');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s,new DateTimeZone('Africa/Nairobi'));
    if(!$d||$d->format('Y-m-d')!==$s)throw new RuntimeException('Invalid event day');
    return $s;
}
function ubie_instant(mixed $v,string $zone):DateTimeImmutable {
    if(!is_string($v)||!preg_match('/\\A\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}[+-]\\d{2}:\\d{2}\\z/D',$v))throw new RuntimeException('An exact source event time is required');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP',$v);
    if(!$d||$d->format(DATE_ATOM)!==$v||$d->setTimezone(new DateTimeZone($zone))->format(DATE_ATOM)!==$v)throw new RuntimeException('Source time or timezone differs');
    return $d;
}
function ubie_keys(array $r,array $keys):bool {
    $actual=array_keys($r);sort($actual);sort($keys);return $actual===$keys;
}
function ubie_validate(array $data,int $now):array {
    if(!ubie_keys($data,['schema','source','complete','generated_at','events'])||($data['schema']??null)!=='ubunifu-public-events/v1'||($data['source']??null)!=='ubunifu'||($data['complete']??null)!==true||!is_int($data['generated_at']??null)||$data['generated_at']>$now+60||$data['generated_at']<$now-600||!is_array($data['events']??null)||!array_is_list($data['events'])||count($data['events'])>500)throw new RuntimeException('Invalid or stale complete event snapshot');
    $events=[];
    foreach($data['events']as$r){
        if(!is_array($r)||!ubie_keys($r,['id','title','date','starts_at','ends_at','timezone','venue','county','access','status','url']))throw new RuntimeException('Unexpected event fields');
        $id=$r['id'];if(!is_string($id)||!preg_match('/\\A(?:field:[A-Za-z0-9-]{1,80}|legacy:[1-9][0-9]{0,14})\\z/D',$id)||isset($events[$id]))throw new RuntimeException('Invalid or repeated event reference');
        if(!is_string($r['timezone'])||(!in_array($r['timezone'],DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true)&&$r['timezone']!=='UTC'))throw new RuntimeException('Invalid source timezone');
        $date=ubie_day($r['date']);$zone=$r['timezone'];
        if(str_starts_with($id,'field:')){
            if($r['starts_at']!==null||$r['ends_at']!==null||$zone!=='Africa/Nairobi')throw new RuntimeException('Field event must retain date-only precision');
        }else{
            $start=ubie_instant($r['starts_at'],$zone);
            if($start->format('Y-m-d')!==$date)throw new RuntimeException('Source event date differs');
            if($r['ends_at']!==null&&ubie_instant($r['ends_at'],$zone)<$start)throw new RuntimeException('Invalid event interval');
        }
        if(!in_array($r['status'],['published','registration_closed'],true)||$r['url']!=='https://www.ubunifuinstitute.com/network/events?event='.rawurlencode($id))throw new RuntimeException('Invalid event visibility or destination');
        $events[$id]=['id'=>$id,'title'=>ubie_text($r['title'],190,true),'date'=>$date,'starts_at'=>$r['starts_at'],'ends_at'=>$r['ends_at'],'timezone'=>$zone,'venue'=>ubie_text($r['venue'],250),'county'=>ubie_text($r['county'],120),'access'=>ubie_text($r['access'],40),'status'=>$r['status'],'url'=>$r['url']];
    }
    $events=array_values($events);usort($events,static fn($a,$b)=>[$a['date'],$a['starts_at']??'',$a['id']]<=>[$b['date'],$b['starts_at']??'',$b['id']]);
    return ['schema'=>'ubunifu-public-events/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$data['generated_at'],'events'=>$events];
}
function ubie_fetch():array {
    $body='';$ch=curl_init(UBI_EVENTS_ENDPOINT);
    if($ch===false)throw new RuntimeException('Event source unavailable');
    curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json','Cache-Control: no-cache'],CURLOPT_USERAGENT=>'Waithaka-Public-Events/1.0',CURLOPT_WRITEFUNCTION=>static function($ch,string $part)use(&$body):int{if(strlen($body)+strlen($part)>524288)return 0;$body.=$part;return strlen($part);}]);
    try{$ok=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$mime=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
        if($ok===false||$http!==200||!preg_match('~^application/json(?:;|$)~i',$mime))throw new RuntimeException('Event source unavailable');
        $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Invalid event source response');return $data;
    }finally{curl_close($ch);}
}
function ubie_sync(?callable $fetch=null,?int $now=null):array {
    $now??=time();$fetch??='ubie_fetch';
    return comm_lock('ubunifu.public.events',static function()use($fetch,$now){
        $old=comm_get(UBI_EVENTS_STORAGE);
        $attempt=(int)($old['attempted_at']??0);
        if($attempt>0&&$attempt<=$now&&$now-$attempt<UBI_EVENTS_REFRESH_SECONDS)return ['checked'=>0,'failed'=>($old['state']??'')==='available'?0:1];
        try{
            $new=ubie_validate($fetch(),$now);
            if(($old['accepted']['generated_at']??0)>$new['generated_at'])throw new RuntimeException('Older event snapshot rejected');
            comm_put(UBI_EVENTS_STORAGE,['state'=>'available','attempted_at'=>$now,'success_at'=>$now,'accepted'=>$new]);
            return ['checked'=>1,'failed'=>0,'prepared'=>count($new['events'])];
        }catch(Throwable){
            // Preserve the last good snapshot for private evidence, but never continue
            // advertising registrations when source updates or cancellations cannot be checked.
            comm_put(UBI_EVENTS_STORAGE,['state'=>'unavailable','attempted_at'=>$now,'success_at'=>$old['success_at']??null,'accepted'=>$old['accepted']??null]);
            return ['checked'=>1,'failed'=>1];
        }
    });
}
function ubie_current_event(array $r,int $now):bool {
    if($r['starts_at']===null)return $r['date']>=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d');
    return ubie_instant($r['ends_at']??$r['starts_at'],$r['timezone'])->getTimestamp()>=$now;
}
function ubie_public_state(?array $snapshot=null,?int $now=null):array {
    $now??=time();
    try{
        $snapshot??=comm_get(UBI_EVENTS_STORAGE);
        $success=$snapshot['success_at']??null;
        if(($snapshot['state']??null)!=='available'||!is_int($success)||$success>$now+60||$now-$success>UBI_EVENTS_MAX_AGE||!is_array($snapshot['accepted']??null))throw new RuntimeException('No current accepted event snapshot');
        // The stored feed was already validated at receipt; validate again against its receipt time,
        // then check the current freshness and individual expiry independently.
        $checked=ubie_validate($snapshot['accepted'],$success);
        return ['state'=>'available','checked_at'=>$success,'events'=>array_values(array_filter($checked['events'],static fn($r)=>ubie_current_event($r,$now)))];
    }catch(Throwable){return ['state'=>'unavailable','checked_at'=>null,'events'=>[]];}
}
function ubie_dispatch(string $path):bool {
    if($path!=='/events')return false;
    journeys_method(['GET','HEAD']);
    header('Cache-Control: private, no-store, max-age=0, must-revalidate');
    $snapshot=ubie_public_state();$total=count($snapshot['events']);$pageSize=18;
    $pageNumber=archive_page_number($_GET['page']??null);
    if($pageNumber===null||$pageNumber>max(1,(int)ceil($total/$pageSize))){http_response_code(404);return true;}
    $events=array_slice($snapshot['events'],($pageNumber-1)*$pageSize,$pageSize);
    $canonical=url('/events').($pageNumber===1?'':'?page='.$pageNumber);
    render('ubunifu_events',['page'=>'opportunities','events'=>$events,'snapshot'=>$snapshot,'pageNumber'=>$pageNumber,'pageSize'=>$pageSize,'total'=>$total,'seo'=>['title'=>'Ubunifu Institute events · Waithaka Ndegwa','description'=>'Current public Ubunifu Institute events, learning sessions and enterprise gatherings, synchronized from the official source.','canonical'=>$canonical,'robots'=>$total>0&&$pageNumber===1?'index,follow':'noindex,follow']]);return true;
}
