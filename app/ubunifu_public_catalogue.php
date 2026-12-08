<?php
declare(strict_types=1);
require_once __DIR__.'/foundation_access_intake.php';
/** Source-attributed public discovery only. No participant or relationship records. */
const UBIP_ORIGIN='https://www.ubunifuinstitute.com';
const UBIP_NAMES=['cohorts'=>'Published cohorts','partners'=>'Public institutional partners','programmes'=>'Programmes and pathways'];
const UBIP_PARTNERS=['afrisol-technologies'=>'Afrisol Technologies','afribiz-consultancy'=>'Afribiz Consultancy','goblis-foundation'=>'Goblis Foundation','labl-group-east-africa'=>'Labl Group','kenlife-resorts'=>'Kenlife Resorts'];
const UBIP_PROGRAMMES=['foundation-course'=>['Foundation Course','/courses/foundation'],'launch-bootcamp'=>['Launch Boot Camp','/bootcamp'],'direct-launch'=>['Direct Launch pathway','/how-it-works'],'institutional-programmes'=>['Corporate and institutional programmes','/organisations']];
function ubip_storage(string $kind):string {
    if(!isset(UBIP_NAMES[$kind]))throw new InvalidArgumentException('Unknown public catalogue collection');
    return 'ubunifu.public.catalogue.'.$kind.'.v1';
}
function ubip_text(mixed $value,int $max,bool $required=false):string {
    $s=ubie_text($value,$max,$required);
    if(preg_match('/[\x00-\x1F\x7F<>]/',$s))throw new RuntimeException('Invalid public catalogue text');
    return $s;
}
function ubip_validate(string $kind,array $data,int $now):array {
    ubip_storage($kind);
    $limit=['cohorts'=>500,'partners'=>count(UBIP_PARTNERS),'programmes'=>count(UBIP_PROGRAMMES)][$kind];
    if(!ubie_keys($data,['schema','source','complete','generated_at','count',$kind])||$data['schema']!=='ubunifu-public-'.$kind.'/v1'||$data['source']!=='ubunifu'||$data['complete']!==true||!is_int($data['generated_at'])||$data['generated_at']>$now+60||$data['generated_at']<$now-600||!is_array($data[$kind])||!array_is_list($data[$kind])||!is_int($data['count'])||$data['count']!==count($data[$kind])||$data['count']>$limit)throw new RuntimeException('Invalid or stale complete catalogue snapshot');
    $items=[];
    foreach($data[$kind] as $r){
        if(!is_array($r))throw new RuntimeException('Invalid catalogue row');
        if($kind==='cohorts'){
            if(!ubie_keys($r,['id','title','programme','status','start_date','end_date','location','cohort_type','sector','published_capacity','url'])||!is_string($r['id'])||!preg_match('/\Abootcamp:[1-9][0-9]{0,14}\z/D',$r['id'])||$r['programme']!=='launch-bootcamp'||!in_array($r['status'],['published','registration_closed','completed'],true)||$r['url']!==UBIP_ORIGIN.'/bootcamp#bc-cohorts')throw new RuntimeException('Invalid public cohort identity or scope');
            $start=ubie_day($r['start_date']);$end=ubie_day($r['end_date']);$cap=$r['published_capacity'];
            if($end<$start||($cap!==null&&(!is_int($cap)||$cap<0||$cap>10000)))throw new RuntimeException('Invalid public cohort period or capacity');
            $item=['id'=>$r['id'],'title'=>ubip_text($r['title'],190,true),'programme'=>'launch-bootcamp','status'=>$r['status'],'start_date'=>$start,'end_date'=>$end,'location'=>ubip_text($r['location'],200),'cohort_type'=>ubip_text($r['cohort_type'],80),'sector'=>ubip_text($r['sector'],120),'published_capacity'=>$cap,'url'=>$r['url']];
        }elseif($kind==='partners'){
            if(!ubie_keys($r,['id','slug','name','category','public_role','website','url'])||!is_string($r['slug'])||!isset(UBIP_PARTNERS[$r['slug']])||$r['id']!=='partner:'.$r['slug']||$r['name']!==UBIP_PARTNERS[$r['slug']]||$r['url']!==UBIP_ORIGIN.'/partners')throw new RuntimeException('Invalid approved public partner');
            $website=$r['website'];
            if($website!==null){
                $website=ubip_text($website,500,true);$u=parse_url($website);
                if(!filter_var($website,FILTER_VALIDATE_URL)||!is_array($u)||($u['scheme']??null)!=='https'||empty($u['host'])||isset($u['user'])||isset($u['pass'])||isset($u['port']))throw new RuntimeException('Invalid public partner website');
            }
            $item=['id'=>$r['id'],'slug'=>$r['slug'],'name'=>$r['name'],'category'=>ubip_text($r['category'],100),'public_role'=>ubip_text($r['public_role'],550),'website'=>$website,'url'=>$r['url']];
        }else{
            if(!ubie_keys($r,['id','title','url'])||!is_string($r['id'])||!isset(UBIP_PROGRAMMES[$r['id']])||[$r['title'],$r['url']]!==[UBIP_PROGRAMMES[$r['id']][0],UBIP_ORIGIN.UBIP_PROGRAMMES[$r['id']][1]])throw new RuntimeException('Invalid public programme');
            $item=['id'=>$r['id'],'title'=>$r['title'],'url'=>$r['url']];
        }
        if(isset($items[$item['id']]))throw new RuntimeException('Repeated public catalogue identity');
        $items[$item['id']]=$item;
    }
    $items=array_values($items);
    if($kind==='cohorts')usort($items,static fn($a,$b)=>[$b['start_date'],$b['id']]<=>[$a['start_date'],$a['id']]);
    return ['schema'=>$data['schema'],'source'=>'ubunifu','complete'=>true,'generated_at'=>$data['generated_at'],'count'=>count($items),$kind=>$items];
}
function ubip_fetch(string $kind):array {
    ubip_storage($kind);$body='';$ch=curl_init(UBIP_ORIGIN.'/api/public/v1/'.$kind.'/');
    if($ch===false)throw new RuntimeException('Catalogue unavailable');
    curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json','Cache-Control: no-cache'],CURLOPT_USERAGENT=>'Waithaka-Public-Catalogue/1.0',CURLOPT_WRITEFUNCTION=>static function($ch,string $part)use(&$body):int{if(strlen($body)+strlen($part)>524288)return 0;$body.=$part;return strlen($part);}]);
    try{
        $ok=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$mime=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
        if($ok===false||$http!==200||!preg_match('~^application/json(?:;|$)~i',$mime))throw new RuntimeException('Catalogue unavailable');
        $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Invalid source response');return $data;
    }finally{curl_close($ch);}
}
function ubip_sync(?callable $fetch=null,?int $now=null):array {
    $now??=time();$fetch??='ubip_fetch';$totals=['checked'=>0,'failed'=>0,'prepared'=>0];
    foreach(UBIP_NAMES as $kind=>$name){
        $key=ubip_storage($kind);
        try{
            $r=comm_lock('sync.'.$key,static function()use($fetch,$now,$kind,$key){
                $old=comm_get($key);$attempt=(int)($old['attempted_at']??0);
                if($attempt>0&&$attempt<=$now&&$now-$attempt<900)return ['checked'=>0,'failed'=>($old['state']??'')==='available'?0:1,'prepared'=>0];
                try{
                    $fresh=ubip_validate($kind,$fetch($kind),$now);
                    if(($old['accepted']['generated_at']??0)>$fresh['generated_at'])throw new RuntimeException('Older source snapshot rejected');
                    comm_put($key,['state'=>'available','attempted_at'=>$now,'success_at'=>$now,'accepted'=>$fresh]);
                    return ['checked'=>1,'failed'=>0,'prepared'=>$fresh['count']];
                }catch(Throwable){
                    comm_put($key,['state'=>'unavailable','attempted_at'=>$now,'success_at'=>$old['success_at']??null,'accepted'=>$old['accepted']??null]);
                    return ['checked'=>1,'failed'=>1,'prepared'=>0];
                }
            });
            foreach($totals as $k=>$v)$totals[$k]+=$r[$k];
        }catch(Throwable){$totals['failed']++;}
    }
    return $totals;
}
function ubip_public_state(string $kind,?array $snapshot=null,?int $now=null):array {
    $key=ubip_storage($kind);$now??=time();
    try{
        $snapshot??=comm_get($key);$success=$snapshot['success_at']??null;
        if(($snapshot['state']??null)!=='available'||!is_int($success)||$success>$now+60||$now-$success>1800||!is_array($snapshot['accepted']??null))throw new RuntimeException('No current accepted catalogue');
        $data=ubip_validate($kind,$snapshot['accepted'],$success);
        return ['state'=>'available','checked_at'=>$success,'items'=>$data[$kind]];
    }catch(Throwable){return ['state'=>'unavailable','checked_at'=>null,'items'=>[]];}
}

// Jikimu is a separate source-owned status, not a fourth catalogue collection.
// Discard source titles and all participant totals; persist only a fixed state and observation time.
const UBIJ_ENDPOINT='https://www.ubunifuinstitute.com/api/jikimu-foundation-access.php';
const UBIJ_STORAGE='ubunifu.public.jikimu-status.v1';
function ubij_validate(array $data):string {
    if(!ubie_keys($data,['ok','resource','access_provider','delivery_provider','capacity'])||$data['ok']!==true||$data['resource']!=='jikimu_foundation_access'||$data['access_provider']!=='Goblis Foundation · Jikimu'||$data['delivery_provider']!=='Ubunifu Institute'||!is_array($data['capacity']))throw new RuntimeException('Invalid Jikimu source');
    $c=$data['capacity'];$fields=['campaign_code','title','total','reserved','activated','remaining','waitlisted','status','reservation_hours'];
    $legacy=ubie_keys($c,$fields);$credit=ubie_keys($c,array_merge($fields,['unlimited']));
    if(!$legacy&&!$credit&&!ubie_keys($c,array_merge($fields,['capacity_mode','accepting'])))throw new RuntimeException('Unexpected Jikimu status fields');
    if($c['campaign_code']!=='JIKIMU-FOUNDATION-1000'||!is_string($c['title'])||strlen($c['title'])>500||!in_array($c['status'],['active','configured','paused','closed','unavailable'],true))throw new RuntimeException('Invalid campaign scope');
    foreach(['reserved','activated','waitlisted','reservation_hours'] as $k)if(!is_int($c[$k])||$c[$k]<0)throw new RuntimeException('Invalid aggregate');
    if($c['activated']>$c['reserved'])throw new RuntimeException('Inconsistent aggregate');
    // The reviewed successor credit contract supplies an explicit unlimited flag.
    if($credit){
        if(!is_bool($c['unlimited']))throw new RuntimeException('Invalid credit status');
        if($c['unlimited']===true){if($c['total']!==null||$c['remaining']!==null||$c['status']!=='active')throw new RuntimeException('Invalid uncapped credit status');return 'accepting';}
        if(!is_int($c['total'])||$c['total']<0||!is_int($c['remaining'])||$c['remaining']!==max(0,$c['total']-$c['reserved']))throw new RuntimeException('Invalid pending credit status');
        return $c['total']>0?'legacy':'not_accepting';
    }
    if($legacy){
        if(!is_int($c['total'])||$c['total']<0||!is_int($c['remaining'])||$c['remaining']!==max(0,$c['total']-$c['reserved']))throw new RuntimeException('Invalid legacy status');
        return 'legacy';
    }
    if(!is_bool($c['accepting'])||!in_array($c['capacity_mode'],['open','unavailable'],true)||$c['total']!==null||$c['remaining']!==null)throw new RuntimeException('Invalid open access status');
    if($c['capacity_mode']==='unavailable')return 'unavailable';
    return $c['status']==='active'&&$c['accepting']===true?'accepting':'not_accepting';
}
function ubij_fetch():array {
    $body='';$ch=curl_init(UBIJ_ENDPOINT);if($ch===false)throw new RuntimeException('Jikimu status unavailable');
    curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json','Cache-Control: no-cache'],CURLOPT_USERAGENT=>'Waithaka-Public-Jikimu/1.0',CURLOPT_WRITEFUNCTION=>static function($ch,string $part)use(&$body):int{if(strlen($body)+strlen($part)>16384)return 0;$body.=$part;return strlen($part);}]);
    try{$ok=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$mime=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
        if($ok===false||$http!==200||!preg_match('~^application/json(?:;|$)~i',$mime))throw new RuntimeException('Jikimu status unavailable');
        $data=json_decode($body,true,16,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Invalid Jikimu source');return $data;
    }finally{curl_close($ch);}
}
function ubij_sync(?callable $fetch=null,?int $now=null):array {
    $fetch??='ubij_fetch';$now??=time();
    try{return comm_lock('sync.'.UBIJ_STORAGE,static function()use($fetch,$now){
        $old=comm_get(UBIJ_STORAGE);$at=$old['checked_at']??null;
        if(is_int($at)&&$at<=$now&&$now-$at<900)return ['checked'=>0,'failed'=>($old['state']??null)==='unavailable'?1:0,'attention'=>($old['state']??null)==='legacy'?1:0];
        try{$state=ubij_validate($fetch());}catch(Throwable){$state='unavailable';}
        comm_put(UBIJ_STORAGE,['state'=>$state,'checked_at'=>$now]);
        return ['checked'=>1,'failed'=>$state==='unavailable'?1:0,'attention'=>$state==='legacy'?1:0];
    });}catch(Throwable){return ['checked'=>0,'failed'=>1,'attention'=>0];}
}
function ubij_public_state(?array $record=null,?int $now=null):array {
    $now??=time();
    try{$record??=comm_get(UBIJ_STORAGE);$at=$record['checked_at']??null;$state=$record['state']??null;
        if(!is_int($at)||$at>$now+60||$at<$now-1800||!in_array($state,['accepting','not_accepting','legacy','unavailable'],true))throw new RuntimeException('No current status');
        return ['state'=>$state,'checked_at'=>$at];
    }catch(Throwable){return ['state'=>'unavailable','checked_at'=>null];}
}

function ubip_dispatch(string $path):bool {
    if(wfa_public_dispatch($path))return true;
    if($path!=='/ubunifu')return false;
    journeys_method(['GET','HEAD']);
    header('Cache-Control: private, no-store, max-age=0, must-revalidate');
    $collections=[];foreach(UBIP_NAMES as $kind=>$name)$collections[$kind]=ubip_public_state($kind);
    render('ubunifu_public_catalogue',['page'=>'opportunities','collections'=>$collections,'jikimuStatus'=>ubij_public_state(),'seo'=>['title'=>'Ubunifu Institute programmes, cohorts and partners · Waithaka Ndegwa','description'=>'Explore Ubunifu Institute programmes, cohorts, partners and the Goblis Foundation Jikimu learning pathway.','canonical'=>url('/ubunifu'),'robots'=>'noindex,follow']]);return true;
}
