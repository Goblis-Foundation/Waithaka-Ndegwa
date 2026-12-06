<?php
declare(strict_types=1);
/** Deterministic dates and retention; never infer an organiser timezone from the reader. */
function ol_seed(array $r): array {
    static $seeds;
    if($seeds===null){$file=__DIR__.'/content/opportunity-lifecycle-sources.json';$seeds=is_file($file)?json_decode((string)file_get_contents($file),true,32,JSON_THROW_ON_ERROR):[];}
    return array_replace($seeds[$r['slug']??'']??[],is_array($r['lifecycle']??null)?$r['lifecycle']:[]);
}
function ol_date_valid(string $date): bool {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
    return $d!==false&&$d->format('Y-m-d')===$date;
}
function ol_boundary(array $r): array {
    $f=$r['fields']??[];
    if(($r['kind']??'')!=='opportunity')return ['at'=>$f['offer_expires']??null,'precision'=>'exact'];
    if(isset($f['deadline']))return ['at'=>(int)$f['deadline'],'precision'=>'exact'];
    if(($f['deadline_mode']??'')==='rolling')return ['at'=>null,'precision'=>'unknown'];
    $seed=ol_seed($r);$date=(string)(($f['deadline_date']??'')!==''?$f['deadline_date']:($seed['date']??''));
    if($date===''||!ol_date_valid($date))return ['at'=>null,'precision'=>'unknown'];
    // UTC-12 is the last civil timezone to finish a calendar day. This is an
    // editorial expiry boundary, NOT an invented organiser cutoff time.
    $at=(new DateTimeImmutable($date.'T00:00:00+00:00'))->modify('+1 day +12 hours')->getTimestamp();
    return ['at'=>$at,'precision'=>($seed['reported']??false)?'reported_date':'date','date'=>$date];
}
function ol_closed(array $r,?int $now=null): bool {
    $now??=time();if(in_array($r['state']??'',['closed','withdrawn'],true))return true;
    $at=ol_boundary($r)['at'];return $at!==null&&$at<=$now;
}
function ol_closed_at(array $r): ?int {
    if(($r['state']??'')==='withdrawn')return null;
    $seed=ol_seed($r);$at=ol_boundary($r)['at'];
    if(($seed['close_reason']??'')==='manual')return isset($seed['closed_at'])?(int)$seed['closed_at']:null;
    if($at!==null)return $at;
    return isset($seed['closed_at'])?(int)$seed['closed_at']:null;
}
function ol_archived(array $r,?int $now=null): bool {
    $now??=time();if(($r['kind']??'')!=='opportunity'||!empty($r['fields']['sponsored'])||($r['state']??'')==='withdrawn')return false;
    $at=ol_closed_at($r);return ol_closed($r,$now)&&$at!==null&&$now>=$at+90*86400;
}
function ol_public_record(array $r): array {
    if(isset($r['public']['fields']))$r['fields']=$r['public']['fields'];return $r;
}
/** Published calls can have an officially confirmed future application opening. */
function ol_upcoming(array $r,?int $now=null): bool {
    $now??=time();$at=(int)($r['fields']['opens_at']??0);
    return ($r['kind']??'')==='opportunity'&&$at>$now&&!ol_closed($r,$now);
}
function ol_status(array $r,?int $now=null): string {
    $now??=time();if(($r['state']??'')==='withdrawn')return 'Withdrawn';
    if(ol_archived($r,$now))return 'Archived';
    $b=ol_boundary($r);
    if(ol_closed($r,$now))return $b['precision']==='exact'||$b['at']===null||($r['state']??'')==='closed'&&(ol_seed($r)['close_reason']??'')==='manual'?'Closed':'Closed - published date passed';
    if(ol_upcoming($r,$now))return 'Upcoming';
    if($b['at']!==null&&$b['at']-$now<=7*86400)return $b['precision']==='exact'?'Closing soon':'Closing soon - confirm cutoff';
    if(($r['kind']??'')==='opportunity'&&($r['fields']['deadline_mode']??'')==='rolling'&&$b['at']===null)return !empty($r['fields']['review_notice'])?'Rolling - confirm details':'Rolling';
    if(!empty($r['fields']['review_notice'])||$b['precision']==='unknown')return 'Confirm details';
    return 'Open';
}
function ol_interval(array $r,?int $now=null): ?int {
    $now??=time();if(($r['state']??'')==='withdrawn'||empty($r['public_visible'])||ol_archived($r,$now))return null;
    $seed=ol_seed($r);if(($seed['close_reason']??'')==='manual')return null;
    $at=ol_closed_at($r);$closed=ol_closed($r,$now);
    if($closed)return $at!==null&&$now-$at<=14*86400?86400:7*86400;
    $deadline=ol_boundary($r)['at'];return $deadline!==null&&$deadline-$now<=7*86400?6*3600:86400;
}
function ol_directory_match(array $r,string $status,?int $now=null): bool {
    if(($r['kind']??'')!=='opportunity')return $status==='closed'?ol_closed($r,$now):($status==='all'||!ol_closed($r,$now));
    $archived=ol_archived($r,$now);if($status==='archived')return $archived;if($archived)return false;
    $closed=ol_closed($r,$now);if($status==='closed')return $closed;if($status==='all')return true;if($closed)return false;
    $upcoming=ol_upcoming($r,$now);if($status==='upcoming')return $upcoming;if($upcoming)return false;
    if($status==='soon'){$at=ol_boundary($r)['at'];return $at!==null&&$at<=($now??time())+7*86400;}
    if($status==='rolling')return ($r['fields']['deadline_mode']??'')==='rolling'&&ol_boundary($r)['at']===null;
    return true;
}
/** Keep route pagination and rendering on one policy; partner stories are unchanged. */
function ol_directory_page_size(string $kind,bool $landing=false): int {
    return $kind==='opportunity'?($landing?12:36):18;
}
/** Display only retained public application dates, never publication dates or inferred opening times. */
function ol_display_dates(array $r): array {
    $f=$r['fields']??[];$b=ol_boundary($r);
    try{$zone=new DateTimeZone((string)($f['timezone']??'UTC'));}catch(Exception){$zone=new DateTimeZone('UTC');}
    $format=static fn(int $at):string=>(new DateTimeImmutable('@'.$at))->setTimezone($zone)->format('j M Y, H:i T');
    $rolling=($f['deadline_mode']??'')==='rolling'&&$b['at']===null;
    $opening=!empty($f['opens_at'])?$format((int)$f['opens_at']):($rolling?'Rolling / ongoing intake':'Not specified');
    $label=trim((string)($f['deadline_label']??''));
    // A reviewed date-only source must not fabricate an opening time. Keep
    // legacy combined labels separate only when the exact reviewed wording
    // still matches; newer editorial deadline revisions take precedence.
    $reviewed=ol_seed($r)['display_dates']??[];
    if(!$rolling&&is_array($reviewed)&&$label!==''&&$label===($reviewed['combined_label']??null)){
        $date=(string)($reviewed['opening_date']??'');
        if(empty($f['opens_at'])&&ol_date_valid($date))$opening=(new DateTimeImmutable($date.'T00:00:00+00:00'))->format('j M Y').' — time not specified';
        if(is_string($reviewed['closing_label']??null)&&trim($reviewed['closing_label'])!=='')$label=$reviewed['closing_label'];
    }
    if($rolling){
        $closing=$label===''?'Rolling applications — no fixed closing date':(preg_match('/\\brolling\\b/i',$label)?$label:'Rolling / ongoing — '.$label);
    }elseif($label!==''){$closing=$label;}
    elseif($b['precision']==='exact'&&$b['at']!==null){$closing=$format((int)$b['at']);}
    elseif(isset($b['date'])){$closing=$b['date'].($b['precision']==='reported_date'?'; reported date, confirm cutoff':'; exact cutoff not specified');}
    else{$closing='Not specified — check the official source';}
    return ['opening'=>$opening,'closing'=>$closing,'rolling'=>$rolling];
}
/** No active application invitation before opening or after closure; preserve official sources. */
function ol_public_body(string $body,array $r,?int $now=null): string {
    if(($r['kind']??'')!=='opportunity')return $body;
    $upcoming=ol_upcoming($r,$now);if(!$upcoming&&!ol_closed($r,$now))return $body;
    $dom=new DOMDocument();$old=libxml_use_internal_errors(true);
    try{$dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$body.'</body></html>',LIBXML_NONET);
        foreach(iterator_to_array($dom->getElementsByTagName('a'))as$a){
            if($a->getAttribute('href')===($r['fields']['apply_url']??'')&&preg_match('/apply|application|register|submit/i',$a->textContent)){
                $span=$dom->createElement('span');$span->appendChild($dom->createTextNode($upcoming?'Applications have not opened yet. Check the official source for timing.':'Applications closed. See the official source for any later round.'));$a->parentNode->replaceChild($span,$a);
            }
        }
        $out='';foreach($dom->getElementsByTagName('body')->item(0)->childNodes as$node)$out.=$dom->saveHTML($node);return $out;
    }finally{libxml_clear_errors();libxml_use_internal_errors($old);}
}
