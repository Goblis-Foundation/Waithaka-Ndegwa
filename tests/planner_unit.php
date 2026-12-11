<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/functions.php';
require dirname(__DIR__).'/app/reader.php';
require dirname(__DIR__).'/app/communication.php';
require dirname(__DIR__).'/app/planner.php';
require dirname(__DIR__).'/app/trusted_devices.php';
$CONFIG=['base_url'=>'https://www.waithakandegwa.com','app_key'=>'fixture-only'];
function pc(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function pr(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected rejected input.');}
$input=['title'=>'Project visit','start'=>'2026-11-02T09:00','end'=>'2026-11-02T10:00','location'=>'Nairobi','kind'=>'project','latitude'=>'-1.2','longitude'=>'36.8'];
$r=planner_fields($input,'Africa/Nairobi');pc($r['end']-$r['start']===3600,'Timezone interval');pc(str_contains(planner_maps($r),'query=-1.2%2C36.8'),'Coordinate Maps target');pc(str_contains(planner_maps($r,true),'destination='),'Directions target');
pr(fn()=>planner_time('2026-02-30T09:00+03:00','Africa/Nairobi'));pr(fn()=>planner_time('2026-03-08T02:30','America/New_York'));pr(fn()=>planner_time('2026-11-01T01:30','America/New_York'));
pc(planner_time('2026-11-01T01:30-04:00','America/New_York')!==planner_time('2026-11-01T01:30-05:00','America/New_York'),'Explicit DST offsets respected');
pr(fn()=>planner_fields($input+['recipients'=>"bad\r\nBcc:someone@example.invalid"],'Africa/Nairobi'));
pr(fn()=>planner_fields(array_replace($input,['end'=>'2026-11-02T08:00']),'Africa/Nairobi'));
pr(fn()=>planner_fields(array_replace($input,['latitude'=>'91']),'Africa/Nairobi'));
$parsed=planner_parse("title,start,end,recipients\nReview,2026-11-02T09:00,2026-11-02T10:00,unreviewed@example.invalid\n",'csv','Africa/Nairobi');pc(count($parsed['rows'])===1&&$parsed['rows'][0]['recipients']===[],'Import cannot smuggle notice recipients');
$many="title,start,end\n".str_repeat("Review,2026-11-02T09:00,2026-11-02T10:00\n",101);pr(fn()=>planner_parse($many,'csv','Africa/Nairobi'));
$ics="BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART;VALUE=DATE:20261102\nDTEND;VALUE=DATE:20261103\nSUMMARY:Planning day\nEND:VEVENT\nEND:VCALENDAR";
pc(planner_parse($ics,'ics','Africa/Nairobi')['rows'][0]['end']-planner_parse($ics,'ics','Africa/Nairobi')['rows'][0]['start']===86400,'All-day exclusive end');
pr(fn()=>planner_parse(str_replace('SUMMARY:','RRULE:FREQ=DAILY'."\nSUMMARY:",$ics),'ics','UTC'));
pr(fn()=>planner_parse(str_replace('20261102','20261340',$ics),'ics','UTC'));
pc(!planner_calendar_write_allowed(['https://www.googleapis.com/auth/calendar.readonly']),'Read-only cannot mutate calendar');pc(planner_calendar_write_allowed(['https://www.googleapis.com/auth/calendar.events']),'Event-edit grant accepted');
$a=$r+['status'=>'planned'];$b=array_replace($a,['start'=>$r['end'],'end'=>$r['end']+3600]);pc(planner_conflicts([$a,$b])===[],'Adjacent events do not overlap');$b['start']--;pc(count(planner_conflicts([$a,$b]))===1,'Actual conflict exposed');
pc(app_trust_choice('1')&&!app_trust_choice('0')&&!app_trust_choice(null)&&!app_trust_choice([]),'Only explicit private-device choice enables trust');
$token=str_repeat('a',64);$trust=['user'=>1,'hash'=>hash('sha256',$token),'epoch'=>'epoch','expires'=>2000,'revoked'=>false];pc(app_trust_valid($trust,$token,'epoch',1000),'Valid remembered credential');pc(!app_trust_valid($trust,$token,'new-epoch',1000),'Password change invalidates trust');pc(!app_trust_valid($trust,'other','epoch',1000),'Wrong token rejected');pc(!app_trust_valid($trust,$token,'epoch',2000),'Expired device rejected');pc(!app_trust_valid(array_replace($trust,['revoked'=>true]),$token,'epoch',1000),'Revoked device rejected');
echo "PASS: program parsing, DST, maps, review boundaries, calendar scopes and trusted-device policy.\n";

$schema=planner_openai_schema();pc($schema['additionalProperties']===false&&$schema['properties']['rows']['maxItems']===100,'Strict structured extraction stays bounded');pc(count($schema['properties']['rows']['items']['required'])===5,'Every extracted field is declared in the strict schema');

pc(planner_reminder_times(['start'=>10000,'reminder'=>15],'staggered')===[9100,9700,10000],'Staggered plan has lead, five-minute and start-time alerts');
pc(planner_reminder_times(['start'=>10000,'reminder'=>0],'staggered')===[],'Disabled entries never gain reminders');
pc(planner_reminder_times(['start'=>10000,'reminder'=>5],'staggered')===[9700,10000],'Five-minute lead is not duplicated');
pc(planner_reminder_latest([9100,9700,10000],9800)===9700,'Late worker selects only latest due stage');
pc(planner_reminder_times(['start'=>10000,'reminder'=>15,'snooze_until'=>9500],'staggered')===[9500,9700,10000],'Snooze suppresses previous stages but keeps future stages');
$move=planner_remote_times(['start'=>['dateTime'=>'2026-11-02T09:00:00+03:00']],['new_start'=>'2026-11-03T11:00','new_end'=>'2026-11-03T12:00'],'Africa/Nairobi');
pc($move['start']['dateTime']==='2026-11-03T08:00:00+00:00'&&$move['end']['dateTime']==='2026-11-03T09:00:00+00:00','Date and time can change together with explicit timezone');
$allDay=planner_remote_times(['start'=>['date'=>'2026-11-02']],['new_start_date'=>'2026-11-04','new_last_date'=>'2026-11-05'],'Africa/Nairobi');
pc($allDay===['start'=>['date'=>'2026-11-04'],'end'=>['date'=>'2026-11-06']],'Inclusive all-day last date becomes Google exclusive end date');
pr(fn()=>planner_remote_times(['start'=>['dateTime'=>'x']],['new_start'=>'2026-11-03T12:00','new_end'=>'2026-11-03T11:00'],'Africa/Nairobi'));
echo "PASS: staged reminder timing, no catch-up burst, snooze and timed/all-day rescheduling.\n";

pc(planner_reminder_times(['start'=>10000,'reminder'=>20],'paired')===[8800,9400],'Exactly two default leads: 20 and 10 minutes');
pc(planner_reminder_times(['start'=>10000,'reminder'=>0],'paired')===[],'Opt-out remains silent');
pc(planner_reminder_latest([8800,9400],9500)===9400,'Only latest paired stage after reconnect');
$p=planner_pair_preference_migration(['timezone'=>'Europe/London','sync'=>true,'booking_reminder'=>0,'reminder_sequence'=>'single','other'=>'retained']);pc($p['timezone']==='Europe/London'&&$p['sync']&&$p['booking_reminder']===0&&$p['reminder_sequence']==='paired'&&$p['other']==='retained','Owner migration preserves timezone, sync, opt-out and other values');pc(planner_pair_preference_migration(array_replace($p,['reminder_sequence'=>'single']))['reminder_sequence']==='single','Subsequent explicit changes are not overwritten');
$empty=['error'=>UPLOAD_ERR_NO_FILE];$upload=['error'=>UPLOAD_ERR_OK];pc(planner_import_source(['program'=>$empty,'program_camera'=>$upload],'')==='program_camera','Camera capture selected');pc(planner_import_source(['program'=>$upload,'program_camera'=>$empty],'')==='program','File upload selected');pc(planner_import_source([], '2026-12-11 | 09:00 | 10:00 | Review')==='text','Text selected');pr(fn()=>planner_import_source(['program'=>$upload,'program_camera'=>$upload],''));pr(fn()=>planner_import_source(['program_camera'=>$upload],'text'));pr(fn()=>planner_import_source([],''));pc(planner_import_source(['program_camera'=>['error'=>UPLOAD_ERR_INI_SIZE]],'')==='program_camera','Failed capture cannot silently fall back to text');
echo "PASS: paired reminders, one-time owner preference migration and mutually exclusive document/camera/text intake.\n";
