<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/reader_tools.php';
function url(string $path): string{return 'https://www.waithakandegwa.com'.$path;}
function rt(bool $ok,string $message): void{if(!$ok)throw new RuntimeException($message);}
$now=strtotime('2027-01-04T12:00:00Z');
$at=strtotime('2027-01-08T17:30:00+03:00');
$path='/opportunities/sample-round';
$r=['slug'=>'sample-round','kind'=>'opportunity','state'=>'published','fields'=>['deadline'=>$now-1],
  'public_visible'=>true,'public'=>['fields'=>['deadline'=>$at]]];
$index=reader_opportunity_index([$r],$now);
rt($index===[$path=>['label'=>'Closing soon · Closes 8 Jan 2027, 17:30 EAT','closed'=>false]],'Show the approved deadline in Nairobi time without leaking draft fields');
rt(reader_opportunity_index([$r],$at)===[$path=>['label'=>'Closed','closed'=>true]],'Closed at the precise cutoff');
rt(reader_opportunity_index([$r],$at+91*86400)===[$path=>['label'=>'Archived','closed'=>true]],'Archived links remain identifiable');
foreach([['state'=>'withdrawn'],['kind'=>'sponsored'],['public_visible'=>false],['public'=>[]],['slug'=>'fake-call?secret'],['public'=>['fields'=>['sponsored'=>true]]]]as$overrides){
    rt(reader_opportunity_index([$overrides+$r],$now)===[],'Do not send hidden, malformed or commercial records to readers');
}
rt(reader_opportunity_deadline($r,$now)===['at'=>$at],'Read only approved fields');
rt(reader_job_deadline(['closes_at'=>$at],$now)===['at'=>$at]&&reader_job_deadline(['closes_at'=>$now],$now)===null,'Live jobs only');
foreach([['state'=>'closed'],['state'=>'withdrawn'],['kind'=>'sponsored'],['public_visible'=>false],['public'=>[]]]as$overrides){
    rt(reader_opportunity_deadline($overrides+$r,$now)===null,'Private, closed and commercial content excluded');
}
foreach([['sponsored'=>true,'deadline'=>$at],['deadline'=>$now],['deadline_mode'=>'rolling'],['deadline_mode'=>'unknown'],['deadline_date'=>'2027-02-31']]as$fields){
    rt(reader_opportunity_deadline(['public'=>['fields'=>$fields]]+$r,$now)===null,'Unusable or ineligible date');
}
$r['public']['fields']=['deadline_date'=>'2027-01-08'];
rt(reader_opportunity_deadline(['lifecycle'=>['reported'=>true]]+$r,$now)===null,'Unconfirmed date excluded');
rt(reader_opportunity_deadline($r,$now)===['date'=>'2027-01-08'],'Date only remains date only');
rt(str_ends_with(reader_opportunity_index([$r],$now)[$path]['label'],'2027-01-08 (time unspecified)'),'Saved reading never shows a synthetic end time');
rt(!str_contains(reader_opportunity_index([['lifecycle'=>['reported'=>true]]+$r],$now)[$path]['label'],'2027-01-08'),'Unconfirmed date omitted from saved labels');
$ics=reader_calendar_file($path,'Round 1',['date'=>'2027-01-08'],$now);
rt(str_contains($ics,"DTSTART;VALUE=DATE:20270108\r\n")&&!str_contains($ics,'DTSTART:')&&!str_contains($ics,'DTEND'),'No synthetic expiry time');
$r['public']['fields']+=['deadline_mode'=>'unknown','deadline_label'=>'Two calls'];
$r['lifecycle']=['application_windows'=>['original_label'=>'Two calls','original_deadline_date'=>'2027-01-08',
    'windows'=>[['opens'=>'2026-12-01','closes'=>'2027-01-08'],['opens'=>'2027-02-01','closes'=>'2027-02-28']]]];
rt(reader_opportunity_deadline($r,$now)===['date'=>'2027-01-08'],'Earliest remaining closing date');
rt(reader_opportunity_deadline($r,strtotime('2027-01-11T12:00:00Z'))===['date'=>'2027-02-28'],'Next application window');
$ics=reader_calendar_file($path,"Research, work; Africa\r\nATTENDEE:bad".str_repeat('Ā🗓',60),['at'=>$at],$now);
rt(str_contains($ics,"DTSTART:20270108T143000Z\r\n"),'UTC deadline');
rt(!str_contains($ics,"\r\nATTENDEE:")&&!str_contains($ics,'METHOD:')&&!str_contains($ics,'BEGIN:VALARM'),'No invitation or alarm');
rt(str_contains($ics,'Research\\, work\\; Africa'),'Escape calendar text');
foreach(explode("\r\n",$ics)as$line)rt(strlen($line)<=75&&mb_check_encoding($line,'UTF-8'),'Fold byte-safe lines');
rt(str_ends_with($ics,"END:VCALENDAR\r\n"),'Complete calendar');
foreach(['//other.example','/write/letters','/portal','/my-thoughts/a?token=unsafe','/opportunities/../private',[],null]as$value){
    rt(reader_feedback_path($value,'correction')==='','Reject unrelated references');
}
rt(reader_feedback_path($path,'reader_question')===''&&reader_feedback_path('/my-thoughts/essay','reader_question')==='/my-thoughts/essay','Match purpose to public record');
rt(str_ends_with(reader_feedback_url($path),'?type=correction&from=%2Fopportunities%2Fsample-round#contact-message'),'Carry listing into the correct form');
echo "PASS public reading, feedback and calendar boundaries.\n";
