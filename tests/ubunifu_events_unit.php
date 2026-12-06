<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/ubunifu_events.php';
$store=[];$calls=0;
function comm_lock(string $key,callable $work):mixed{return $work();}
function comm_get(string $key,array $default=[]):array{return $GLOBALS['store'][$key]??$default;}
function comm_put(string $key,array $value):void{$GLOBALS['store'][$key]=$value;}
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$now=strtotime('2026-12-06T12:00:00Z');
$field=['id'=>'field:EVT-ONE','title'=>'Public clinic','date'=>'2026-12-06','starts_at'=>null,'ends_at'=>null,'timezone'=>'Africa/Nairobi','venue'=>'Hub','county'=>'Kilifi','access'=>'free','status'=>'published','url'=>'https://www.ubunifuinstitute.com/network/events?event=field%3AEVT-ONE'];
$timed=['id'=>'legacy:4','title'=>'Workshop','date'=>'2026-12-07','starts_at'=>'2026-12-07T09:00:00+03:00','ends_at'=>'2026-12-07T10:00:00+03:00','timezone'=>'Africa/Nairobi','venue'=>'Hub','county'=>'Kilifi','access'=>'paid','status'=>'registration_closed','url'=>'https://www.ubunifuinstitute.com/network/events?event=legacy%3A4'];
$feed=static fn(array $events,int $at):array=>['schema'=>'ubunifu-public-events/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$at,'events'=>$events];
check(ubie_public_state([], $now)['state']==='unavailable','Initial state is not falsely empty');
$first=$feed([$field,$timed],$now);
check(ubie_sync(static function()use($first){$GLOBALS['calls']++;return $first;},$now)['prepared']===2,'First complete snapshot saved');
check(count(ubie_public_state(null,$now)['events'])===2,'Both public events discoverable');
check(ubie_sync(static function(){throw new LogicException('Should not fetch twice');},$now+30)['checked']===0,'Fifteen-minute polling bound');
$updated=array_replace($timed,['title'=>'Updated workshop']);
check(ubie_sync(static fn()=>$feed([$updated],$now+900),$now+900)['prepared']===1,'Updated complete snapshot replaces source mirror');
$state=ubie_public_state(null,$now+900);
check(count($state['events'])===1&&$state['events'][0]['title']==='Updated workshop','Cancelled or withdrawn event disappears and update is not duplicated');
$old=$store[UBI_EVENTS_STORAGE]['accepted'];
check(ubie_sync(static function(){throw new RuntimeException('Simulated outage');},$now+1800)['failed']===1,'Outage recorded');
check(ubie_public_state(null,$now+1800)['state']==='unavailable'&&$store[UBI_EVENTS_STORAGE]['accepted']===$old,'Outage hides old listings but retains prior evidence');
check(ubie_sync(static fn()=>$feed([],$now+2700),$now+2700)['failed']===0&&ubie_public_state(null,$now+2700)['state']==='available'&&ubie_public_state(null,$now+2700)['events']===[],'Confirmed zero differs from unavailable');
check(ubie_public_state(null,$now+4501)['state']==='unavailable','Stale snapshot cannot continue advertising events');
foreach([$feed([$field,$field],$now),$feed([array_replace($field,['url'=>'https://example.invalid/'])],$now),$feed([array_replace($field,['attendee_email'=>'private@example.invalid'])],$now),$feed([array_replace($timed,['starts_at'=>'2026-12-07T09:00:00+00:00'])],$now),$feed([array_replace($field,['status'=>'draft'])],$now),array_replace($first,['complete'=>false])]as$bad){
    $rejected=false;try{ubie_validate($bad,$now);}catch(Throwable){$rejected=true;}check($rejected,'Reject duplicate, unsafe destination, private/unknown field, mismatched timezone, unpublished or partial snapshot');
}
check(!ubie_current_event($field,strtotime('2026-12-07T00:00:00+03:00')),'Date-only field occurrence expires without inventing a public time');
check(!ubie_current_event($timed,strtotime('2026-12-07T10:00:01+03:00')),'Timed event expires on its recorded end');
echo "PASS: automatic event snapshot, exact dates, cancellation, updates, privacy, bounded refresh, source outage and stale-state safeguards.\n";
