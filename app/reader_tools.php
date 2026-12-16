<?php
declare(strict_types=1);
require_once __DIR__.'/opportunity_lifecycle_policy.php';

/** Only a public, non-commercial detail path may be carried into a contact message. */
function reader_feedback_path(mixed $path, string $type): string {
    if(!is_string($path) || strlen($path)>280 || !in_array($type,['reader_question','correction'],true))return '';
    if(preg_match('~^/my-thoughts/[a-z0-9]+(?:-[a-z0-9]+)*$~D',$path))return $path;
    if($type==='correction' && preg_match('~^/opportunities/(?:[a-f0-9]{32}|[a-z0-9]+(?:-[a-z0-9]+)+)$~D',$path))return $path;
    return '';
}

function reader_feedback_url(string $path, string $type='correction'): string {
    return url('/contact?'.http_build_query(['type'=>$type,'from'=>reader_feedback_path($path,$type)]).'#contact-message');
}

/** Called after publication and individual eligibility checks. Do not use editorial expiry envelopes as cutoffs. */
function reader_opportunity_deadline(array $r, ?int $now=null): ?array {
    $now??=time();
    if(($r['kind']??'')!=='opportunity'||empty($r['public_visible'])||empty($r['public']['fields']))return null;
    $r=ol_public_record($r);
    if(!empty($r['fields']['sponsored'])||ol_closed($r,$now)||($r['fields']['deadline_mode']??'')==='rolling')return null;
    $boundary=ol_relevant_boundary($r,$now);
    if($boundary['precision']==='exact'&&$boundary['at']>$now)return ['at'=>$boundary['at']];
    if($boundary['precision']==='date'&&($boundary['date']??'')>=gmdate('Y-m-d',$now))return ['date'=>$boundary['date']];
    return null;
}

/** Public, person-eligible directory rows only. Never expose draft fields, titles or application URLs. */
function reader_opportunity_index(array $records, ?int $now=null): array {
    $now??=time();
    $zone=new DateTimeZone('Africa/Nairobi');
    $index=[];
    foreach($records as $r){
        if(($r['kind']??'')!=='opportunity'||empty($r['public_visible'])||empty($r['public']['fields'])
            ||($r['state']??'')==='withdrawn'||!empty($r['public']['fields']['sponsored'])||!is_string($r['slug']??null))continue;
        $path=reader_feedback_path('/opportunities/'.$r['slug'],'correction');
        if($path==='')continue;
        $public=ol_public_record($r);
        $label=ol_status($public,$now);
        $deadline=reader_opportunity_deadline($public,$now);
        if(isset($deadline['at'])){
            $local=(new DateTimeImmutable('@'.$deadline['at']))->setTimezone($zone);
            $label.=' · Closes '.$local->format('j M Y, H:i').' EAT';
        }elseif(isset($deadline['date'])){
            $label.=' · Closes '.$deadline['date'].' (time unspecified)';
        }
        $index[$path]=['label'=>$label,'closed'=>ol_closed($public,$now)];
    }
    return $index;
}

function reader_job_deadline(array $public, ?int $now=null): ?array {
    $at=(int)($public['closes_at']??0);
    return $at>($now??time())?['at'=>$at]:null;
}

/** RFC 5545 content lines. Fold at UTF-8 character boundaries and count the continuation space. */
function reader_calendar_line(string $line): string {
    $result='';
    while(strlen($line)>75){
        $part=mb_strcut($line,0,75,'UTF-8');
        $result.=$part."\r\n";
        $line=' '.substr($line,strlen($part));
    }
    return $result.$line."\r\n";
}

function reader_calendar_file(string $path, string $title, array $deadline, int $now): string {
    if(!str_starts_with($path,'/opportunities/')||reader_feedback_path($path,'correction')==='')throw new InvalidArgumentException('Unknown listing.');
    $title=preg_replace('/[\x00-\x1f\x7f]+/u',' ',trim($title))??'';
    $title=str_replace(['\\',',',';'],['\\\\','\\,','\\;'],$title);
    $stamp=gmdate('Ymd\THis\Z',$now);
    if(isset($deadline['date'])&&ol_date_valid($deadline['date'])){
        $start='DTSTART;VALUE=DATE:'.str_replace('-','',$deadline['date']);
        $note='Closing date only. Check the exact cutoff and timezone with the provider.';
    }elseif(!empty($deadline['at'])&&$deadline['at']>$now){
        $start='DTSTART:'.gmdate('Ymd\THis\Z',$deadline['at']);
        $note='Check the closing time with the provider before applying.';
    }else throw new InvalidArgumentException('Deadline unavailable.');
    $uid=hash('sha256',$path).'@waithakandegwa.com';
    $link=url($path);
    $lines=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Waithaka Ndegwa//Opportunity deadlines//EN',
        'BEGIN:VEVENT','UID:'.$uid,'DTSTAMP:'.$stamp,$start,'TRANSP:TRANSPARENT','SUMMARY:Application deadline — '.$title,
        'DESCRIPTION:'.$note.' This saved copy does not update automatically.\\n'.$link,
        'URL:'.$link,'END:VEVENT','END:VCALENDAR'];
    return implode('',array_map('reader_calendar_line',$lines));
}

function reader_deadline_download(string $path, string $title, ?array $deadline): void {
    if(($_GET['download']??null)!=='deadline')return;
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $now=time();
    if(!$deadline||(isset($deadline['at'])&&$deadline['at']<=$now)){
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'There is no confirmed future deadline to download. Check the current listing.';
        exit;
    }
    $file=reader_calendar_file($path,$title,$deadline,$now);
    header('Content-Type: text/calendar; charset=UTF-8');
    header('Content-Disposition: attachment; filename="opportunity-deadline.ics"');
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $file;
    exit;
}
