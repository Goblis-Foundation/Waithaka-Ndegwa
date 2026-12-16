<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/providers/http.php';
require dirname(__DIR__).'/app/meetings.php';require dirname(__DIR__).'/app/communication.php';require dirname(__DIR__).'/app/communication_notifications.php';
function cc(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected validation rejection.');}
foreach(['2026-02-29','2026-13-01','yesterday',[],"2026-01-01\n"]as$d)reject(fn()=>comm_date($d));cc(comm_date('2028-02-29')==='2028-02-29','Leap date');reject(fn()=>comm_zone('Bogus/Zone'));
$cfg=['timezone'=>'Africa/Nairobi','days'=>[1,2,3,4,5],'start'=>'09:00','end'=>'12:00','notice'=>1,'horizon'=>30,'buffer'=>15,'daily_limit'=>3,'excluded_dates'=>[]];$type=['minutes'=>30];$now=strtotime('2026-10-25T00:00:00Z');$date='2026-10-26';$base=strtotime('2026-10-26T06:00:00Z');
$s=comm_slot_candidates($cfg,$type,$date,[],[],$now);cc($s[0]===$base&&end($s)===$base+9000,'Host working hours and duration');

// Exercise the public preview without a database, calendar credentials or HTTP.
$previewCfg=array_replace($cfg,['days'=>range(1,7),'daily_limit'=>1]);
$previewDay=new DateTimeImmutable('+2 days',comm_zone($cfg['timezone']));
$previewDate=$previewDay->format('Y-m-d');
$previewStart=$previewDay->setTime(9,0)->getTimestamp();
$unreachable=static function():array{throw new LogicException('Local exclusions should not invoke calendars.');};
foreach([
    ['days'=>[]], ['excluded_dates'=>[$previewDate]], ['notice'=>168], ['horizon'=>1],
    ['travel_blocks'=>[['start'=>$previewStart,'end'=>$previewStart+3*3600,'timezone'=>'Africa/Nairobi']]],
]as$closed){
    cc(comm_public_slot_preview(array_replace($previewCfg,$closed),$type,$previewDate,[],$unreachable)===[],'Local rules eliminate every time before the provider read.');
}
$reserved=[['start'=>$previewStart,'end'=>$previewStart+1800,'status'=>'requested']];
cc(comm_public_slot_preview($previewCfg,$type,$previewDate,$reserved,$unreachable)===[],'An active reservation at the daily limit skips the provider read.');
$busyReads=0;
$readBusy=static function(array $config,string $day,int $deadlineNs)use(&$busyReads,$previewCfg,$previewDate,$previewStart):array{
    cc($config===$previewCfg&&$day===$previewDate,'Calendar verification uses the requested day and host configuration.');
    $remaining=$deadlineNs-hrtime(true);
    cc($remaining>0&&$remaining<=12_000_000_000,'Preview calendar reads have one bounded deadline.');
    return ++$busyReads===1?[[$previewStart,$previewStart+1800]]:[];
};
$firstPreview=comm_public_slot_preview($previewCfg,$type,$previewDate,[],$readBusy);
$nextPreview=comm_public_slot_preview($previewCfg,$type,$previewDate,[],$readBusy);
cc($busyReads===2&&$firstPreview[0]===$previewStart+2700&&$nextPreview[0]===$previewStart,'Fresh provider reads enforce calendar conflicts and buffers on every eligible preview.');
try{
    comm_public_slot_preview($previewCfg,$type,$previewDate,[],static function():array{throw new PublishingRemoteException('Calendar unavailable.');});
    throw new LogicException('Unverified slots must never be offered.');
}catch(PublishingRemoteException){}
cc(publishing_read_timeout_ms(12_000_000_000,0)===12000&&publishing_read_timeout_ms(12_000_000_000,9_750_000_000)===2250,'Sequential calendar requests consume one shared time budget.');
cc(publishing_read_timeout_ms(100_000_000_000,0)===45000,'A deadline cannot extend the normal transport timeout.');
foreach([0,999999,-1]as$remainingNs){
    try{publishing_read_timeout_ms(1_000_000+$remainingNs,1_000_000);throw new LogicException('An exhausted read must never start with a zero cURL timeout.');}
    catch(PublishingRemoteException){}
}
$s=comm_slot_candidates($cfg,$type,$date,[[$base+3600,$base+5400]],[],$now);foreach($s as$t)cc(!comm_overlap($t-900,$t+2700,$base+3600,$base+5400),'Preparation buffers block conflicts');
foreach(['requested','creating','confirmed','review','rescheduling','cancelling']as$status){$b=['id'=>'one','start'=>$base,'end'=>$base+1800,'status'=>$status];$s=comm_slot_candidates($cfg,$type,$date,[],[$b],$now);cc(!in_array($base,$s,true),'All unresolved reservations block');}
$s=comm_slot_candidates($cfg,$type,$date,[],[['start'=>$base,'end'=>$base+1800,'status'=>'cancelled']],$now);cc(in_array($base,$s,true),'Cancelled releases slot');
$cfg['excluded_dates']=[$date];cc(comm_slot_candidates($cfg,$type,$date,[],[],$now)===[],'Travel/holiday override');$cfg['excluded_dates']=[];$cfg['daily_limit']=1;cc(comm_slot_candidates($cfg,$type,$date,[],[['start'=>$base,'end'=>$base+1800,'status'=>'requested']],$now)===[],'Daily meeting limit');cc(comm_slot_candidates($cfg,$type,'2026-10-24',[],[],$now)===[],'Past dates');
$cfg['timezone']='America/New_York';$cfg['days']=[7];$cfg['start']='00:00';$cfg['end']='04:00';$cfg['daily_limit']=4;$s=comm_slot_candidates($cfg,['minutes'=>30],'2026-11-01',[],[],strtotime('2026-10-31T00:00:00Z'));cc(count($s)===19,'DST fall-back preserves distinct UTC slots');
$p=comm_preferences(['timezone'=>'Africa/Nairobi','enabled'=>1]);cc(comm_quiet($p,strtotime('2026-10-26T19:00:00Z')),'Nairobi quiet hours');cc(!comm_quiet($p,strtotime('2026-10-26T09:00:00Z')),'Daytime alert');
foreach(['http://fcm.googleapis.com/x','https://fcm.googleapis.com.evil.test/x','https://user@fcm.googleapis.com/x','https://127.0.0.1/x','https://fcm.googleapis.com:443/x','https://fcm.googleapis.com/x#token']as$u)cc(!comm_push_endpoint($u),'Reject unsafe push endpoint');foreach(['https://fcm.googleapis.com/fcm/send/a','https://updates.push.services.mozilla.com/wpush/v2/a','https://web.push.apple.com/a']as$u)cc(comm_push_endpoint($u),'Allow official push services');
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);openssl_sign('fixture',$der,$key,OPENSSL_ALGO_SHA256);cc(strlen(comm_es256_raw($der))===64,'VAPID signature width');
$sw=file_get_contents(dirname(__DIR__).'/sw.js');cc(!str_contains($sw,"caches.put")&&!str_contains($sw,'e.data.json'),'No private response cache or push payload');
echo "PASS: availability, DST, reservation states, buffers, quiet hours and notification boundaries.\n";

$b=['id'=>'fixture','join'=>''];$e=['extendedProperties'=>['private'=>['websiteBooking'=>'fixture']],'conferenceData'=>['createRequest'=>['status'=>['statusCode'=>'pending']]]];cc(comm_conference_result($b,$e)['conference_status']==='pending','Async conference remains pending');$e['hangoutLink']='https://meet.google.com/abc-defg-hij';cc(comm_conference_result($b,$e)['conference_status']==='ready','Async conference becomes joinable');$e['extendedProperties']['private']['websiteBooking']='different';$failed=false;try{comm_conference_result($b,$e);}catch(RuntimeException){$failed=true;}cc($failed,'Reject a different meeting identity');

// Private travel/time-off intervals use exact instants and the same public slot gate.
$blocks=booking_blocks_parse([['start'=>'2026-10-26T10:00','end'=>'2026-10-26T11:00','timezone'=>'Africa/Nairobi']]);
cc($blocks[0]['start']===strtotime('2026-10-26T07:00:00Z'),'Nairobi travel time converted to UTC');
$travel=['timezone'=>'Africa/Nairobi','days'=>[1,2,3,4,5],'start'=>'09:00','end'=>'12:00','notice'=>1,'horizon'=>30,'buffer'=>15,'daily_limit'=>3,'excluded_dates'=>[],'travel_blocks'=>$blocks];
$slots=comm_slot_candidates($travel,['minutes'=>30],'2026-10-26',[],[],strtotime('2026-10-25T00:00:00Z'));
cc($slots===[strtotime('2026-10-26T06:00:00Z'),strtotime('2026-10-26T06:15:00Z'),strtotime('2026-10-26T08:15:00Z'),strtotime('2026-10-26T08:30:00Z')],'Travel blocks remove overlap plus buffer but preserve exact boundary slots');
cc(booking_blocks_parse([['start'=>'','end'=>'','timezone'=>'']])===[],'Blank rows remove blocks');
cc(count(booking_blocks_parse([['start'=>'2026-10-26T10:00','end'=>'2026-10-26T11:00','timezone'=>'Africa/Nairobi'],['start'=>'2026-10-26T07:00','end'=>'2026-10-26T08:00','timezone'=>'UTC']]))===1,'Equal instants deduplicate across timezones');
foreach([
 ['start'=>'2026-02-30T10:00','end'=>'2026-03-01T11:00','timezone'=>'Africa/Nairobi'],
 ['start'=>'2026-10-26T10:00','end'=>'2026-10-26T10:00','timezone'=>'Africa/Nairobi'],
 ['start'=>'2026-10-26T10:00','end'=>'2027-10-26T11:00','timezone'=>'Africa/Nairobi'],
 ['start'=>'2026-10-26T10:00','end'=>'','timezone'=>'Africa/Nairobi'],
 ['start'=>[],'end'=>'2026-10-26T11:00','timezone'=>'Africa/Nairobi'],
 ['start'=>'2026-03-08T02:30','end'=>'2026-03-08T04:00','timezone'=>'America/New_York'],
 ['start'=>'2026-11-01T01:30','end'=>'2026-11-01T04:00','timezone'=>'America/New_York'],
]as$r)reject(fn()=>booking_blocks_parse([$r]));
reject(fn()=>booking_blocks_parse(array_fill(0,21,[])));
$cross=booking_blocks_parse([['start'=>'2026-10-25T22:00','end'=>'2026-10-26T04:00','timezone'=>'America/New_York']]);
cc($cross[0]['start']===strtotime('2026-10-26T02:00Z')&&$cross[0]['end']===strtotime('2026-10-26T08:00Z'),'Overnight foreign-zone travel remains exact');
$wide=booking_blocks_parse([['start'=>'2026-11-01T00:00','end'=>'2026-11-01T04:00','timezone'=>'America/New_York']]);cc($wide[0]['end']-$wide[0]['start']===5*3600,'Unambiguous boundaries cover DST transition');
cc(booking_blocks_update($travel,[])===$travel,'Old form retains blocks');
$changed=booking_blocks_update($travel,['travel_blocks_present'=>'1','travel_blocks_revision'=>booking_blocks_revision($travel),'travel_blocks'=>[]]);cc($changed['travel_blocks']===[],'Current version can explicitly clear blocks');
try{booking_blocks_update($travel,['travel_blocks_present'=>'1','travel_blocks_revision'=>booking_blocks_revision([]),'travel_blocks'=>[]]);throw new LogicException('Stale form erased blocks');}catch(RuntimeException){}
try{booking_blocks_busy(['travel_blocks'=>[['start'=>'invalid','end'=>1]]]);throw new LogicException('Malformed stored block opened availability');}catch(RuntimeException){}
echo "PASS: private travel blocks, buffers, timezone/DST validation, stale updates and fail-closed availability.\n";

$reviewCfg=['buffer'=>15,'travel_blocks'=>[['start'=>10000,'end'=>12000,'timezone'=>'Africa/Nairobi'],['start'=>11500,'end'=>13000,'timezone'=>'UTC']]];
$bookingFixture=static fn(string $id,int $start,int $end,string $status='confirmed'):array=>['id'=>str_repeat($id,32),'start'=>$start,'end'=>$end,'status'=>$status,'type'=>'intro','email'=>'PRIVATE_FIXTURE_MAIL','agenda'=>'PRIVATE_FIXTURE_AGENDA'];
$rows=[$bookingFixture('a',8000,9100),$bookingFixture('b',8000,9101),$bookingFixture('c',11000,12500,'requested'),$bookingFixture('d',13900,14500),$bookingFixture('e',13899,14500,'review'),$bookingFixture('f',11000,12500,'cancelled'),$bookingFixture('0',11000,12500,'declined'),$bookingFixture('1',1000,2000,'confirmed')];
$before=$rows;$conflicts=booking_block_conflicts($reviewCfg,$rows,5000);
cc(array_column($conflicts,'id')===[str_repeat('b',32),str_repeat('c',32),str_repeat('e',32)],'Saved reservation conflict review includes buffered overlap and excludes exact boundary, terminal and past reservations');
cc($conflicts[1]['blocks']===[1,2]&&count($conflicts)===3,'One reservation is listed once even when two saved blocks overlap');
cc(!str_contains(json_encode($conflicts),'PRIVATE_FIXTURE')&&$rows===$before,'Conflict review omits private participant details and never changes bookings');
cc(booking_block_conflicts($reviewCfg,$rows,13001)===[],'Past blocks do not create future conflict alerts');
foreach(['creating','rescheduling','cancelling','review','requested','confirmed']as$state)cc(count(booking_block_conflicts($reviewCfg,[$bookingFixture('2',11000,12500,$state)],5000))===1,'Retain every slot-reserving lifecycle state: '.$state);
try{booking_block_conflicts($reviewCfg,[array_replace($rows[1],['start'=>'invalid'])],5000);throw new LogicException('Malformed active reservation accepted');}catch(RuntimeException){}
try{booking_block_conflicts(array_replace($reviewCfg,['buffer'=>-1]),$rows,5000);throw new LogicException('Invalid saved buffer accepted');}catch(RuntimeException){}
echo "PASS: private read-only travel conflict review, buffered boundaries and terminal status exclusion.\\n";

require_once dirname(__DIR__).'/app/field_operations.php';
(static function():void {
    // Departure in the first New York 01:30, entered unambiguously in Nairobi.
    $start=booking_block_time('2026-11-01T08:30','Africa/Nairobi');
    $end=booking_block_time('2026-11-01T02:30','America/New_York');
    $now=$start-7200;
    $id=str_repeat('a',32);
    $leg=['id'=>$id,'state'=>'planned','start'=>$start,'end'=>$end,'origin'=>'PRIVATE_ORIGIN',
        'from_zone'=>'Africa/Nairobi','to_zone'=>'America/New_York'];
    $trip=['owner'=>9,'id'=>str_repeat('b',32),'kind'=>'trip','version'=>2,'archived'=>false,'legs'=>[$id=>$leg]];
    $cfg=['owner'=>9,'buffer'=>15,'timezone'=>'America/New_York','enabled'=>false];
    $booking=['id'=>str_repeat('c',32),'status'=>'confirmed','start'=>$start-1800,'end'=>$start-899,'email'=>'PRIVATE_CONTACT'];
    $rows=[$booking,array_replace($booking,['id'=>str_repeat('d',32),'end'=>$start-900])];
    $review=field_leg_block_review(9,$trip,$id,$cfg,$rows,$now);
    cc($review['state']==='open'&&count($review['conflicts'])===1,'Only meetings within the saved buffer overlap');
    cc(!str_contains(json_encode($review),'PRIVATE_')&&!str_contains(json_encode($review),$booking['id']),'Preview omits participant and itinerary details');
    $in=['confirm'=>'1','acknowledge'=>'1','version'=>'2','leg'=>$id,'review'=>$review['review'],'start'=>1,'timezone'=>'Bogus/Zone'];
    $saved=field_leg_block_update(9,$trip,$cfg,$rows,$in,$now);
    $utc=booking_blocks_parse([['start'=>'2026-11-01T05:30','end'=>'2026-11-01T07:30','timezone'=>'UTC']]);
    cc($end-$start===7200&&$saved===$cfg+['travel_blocks'=>$utc],'Only the validated interval is copied, retaining UTC instants and booking settings');
    $apply=static fn($input,$record,$config,$bookings,$when)=>field_leg_block_update(9,$record,$config,$bookings,$input,$when);
    foreach(['confirm'=>'','acknowledge'=>'','leg'=>str_repeat('0',32),'review'=>[]]as$key=>$value){
        reject(fn()=>$apply(array_replace($in,[$key=>$value]),$trip,$cfg,$rows,$now));
    }
    foreach([['owner'=>10],['archived'=>true],['kind'=>'session'],['legs'=>[$id=>$leg+['cancelled'=>true]]],
             ['legs'=>[$id=>array_replace($leg,['end'=>$end+60])]]]as$change){
        reject(fn()=>$apply($in,array_replace($trip,$change),$cfg,$rows,$now));
    }
    try{$apply($in,array_replace($trip,['version'=>3]),$cfg,$rows,$now);throw new LogicException('Stale journey accepted');}catch(RuntimeException){}
    reject(fn()=>$apply($in,$trip,array_replace($cfg,['owner'=>10]),$rows,$now));
    reject(fn()=>$apply($in,$trip,$cfg,[],$now));
    reject(fn()=>$apply($in,$trip,$cfg,$rows,$start));
    reject(fn()=>$apply($in,$trip,$saved,$rows,$now));
    $first=array_replace($utc[0],['end'=>$start+600]);
    $second=array_replace($utc[0],['start'=>$start+600]);
    $partial=$cfg+['travel_blocks'=>[$first]];
    reject(fn()=>$apply($in,$trip,$partial,$rows,$now));
    foreach([['partial',[$first]],['covered',[$second,$first]],['full',array_fill(0,20,$first)]]as[$state,$blocks]){
        $current=$cfg+['travel_blocks'=>$blocks];
        $check=field_leg_block_review(9,$trip,$id,$current,$rows,$now);
        cc($check['state']===$state,'Adjacent, partial and full block lists');
        $fresh=array_replace($in,['review'=>$check['review']]);
        if($state==='partial')cc($apply($fresh,$trip,$current,$rows,$now)['travel_blocks']===[$first,$utc[0]],'Existing rows retained');
        else reject(fn()=>$apply($fresh,$trip,$current,$rows,$now));
    }

    $tracked=$apply($in+['track'=>'1'],$trip,$cfg,$rows,$now);
    $current=field_link_review(9,$trip,$id,$tracked,$rows,$now);
    cc($current['state']==='current'&&$current['replacement']===null,'A private link requires an explicit tracked import.');
    cc(field_link_review(9,$trip,$id,$saved,$rows,$now)===null,'No link inferred from a matching manual or historical block.');
    cc(!str_contains(json_encode($tracked),'PRIVATE_')&&!str_contains(json_encode($tracked),$id),'Never copy itinerary content or raw identifiers to availability.');
    $manual=['travel_blocks_present'=>'1','travel_blocks_revision'=>booking_blocks_revision($tracked),
        'travel_blocks'=>[['start'=>'2026-11-01T05:30','end'=>'2026-11-01T07:30','timezone'=>'UTC']]];
    cc(booking_blocks_update($tracked,$manual)===$tracked,'Saving unchanged availability preserves the link.');
    cc(booking_blocks_update($tracked,array_replace($manual,['travel_blocks'=>[]]))===$tracked,'Absent fields cannot drop linked blocks.');
    $forged=$manual;
    $forged['travel_blocks'][0]['end']='2026-11-01T08:30';
    reject(fn()=>booking_blocks_update($tracked,$forged));
    $detach=$manual;
    $detach['travel_blocks'][0]['detach']='1';
    $detached=booking_blocks_update($tracked,$detach);
    cc($detached['travel_blocks']===$utc&&field_link_review(9,$trip,$id,$detached,$rows,$now)===null,'Detach keeps the same instants as a manual block.');
    $other=$trip;
    $other['id']=str_repeat('c',32);
    cc(field_link_review(9,$other,$id,$tracked,$rows,$now)===null,'A different journey cannot take over a link.');
    $moved=$trip;
    $moved['version']=3;
    $moved['legs'][$id]['start']+=3600;
    $moved['legs'][$id]['end']+=3600;
    $later=[array_replace($booking,['start'=>$end+600,'end'=>$end+2400])];
    $change=field_link_review(9,$moved,$id,$tracked,$later,$now);
    cc($change['state']==='moved'&&count($change['replacement']['conflicts'])===1,'Replacement checks the new interval while retaining the original block.');
    $replace=['action'=>'replace-block','version'=>'3','leg'=>$id,'review'=>$change['replacement']['review'],'confirm'=>'1','acknowledge'=>'1'];
    reject(fn()=>$apply(array_replace($replace,['acknowledge'=>'']),$moved,$tracked,$later,$now));
    reject(fn()=>$apply(array_replace($replace,['action'=>'remove-block']),$moved,$tracked,$later,$now));
    reject(fn()=>$apply($replace,$moved,$tracked,[],$now));
    reject(fn()=>$apply($replace,$moved,$detached,$later,$now));
    reject(fn()=>$apply($replace,$moved,array_replace($tracked,['owner'=>10]),$later,$now));
    reject(fn()=>$apply($replace,$moved,$tracked,$later,$start+3600));
    $new=$apply($replace,$moved,$tracked,$later,$now);
    cc(booking_blocks_busy($new)===[[$start+3600,$end+3600]]&&field_linked_block(9,$moved,$id,$new)['state']==='current','Replace only the tracked interval.');
    $revised=$moved;
    $revised['legs'][$id]['origin']='REVISED';
    cc(field_linked_block(9,$revised,$id,$new)['state']==='revised','An itinerary correction with identical times can still be reviewed.');
    $cancelled=$moved;
    $cancelled['legs'][$id]['cancelled']=true;
    foreach(['archived'=>array_replace($moved,['archived'=>true]),'cancelled'=>$cancelled] as $reason=>$record){
        $check=field_link_review(9,$record,$id,$new,$later,$now);
        cc($check['state']===$reason&&$check['replacement']===null,'Inactive sources do not propose replacement times.');
        $remove=array_replace($replace,['action'=>'remove-block','review'=>$check['remove']]);
        reject(fn()=>$apply(array_replace($remove,['confirm'=>'']),$record,$new,$later,$now));
        reject(fn()=>$apply($remove,$record,$new,[],$now));
        reject(fn()=>$apply($remove,$moved,$new,$later,$now));
        $cleared=$apply($remove,$record,$new,$later,$now);
        cc($cleared['travel_blocks']===[],'Only the explicitly reviewed interval is released.');
        reject(fn()=>$apply($remove,$record,$cleared,$later,$now));
        reject(fn()=>$apply($in,$trip,$cleared,$rows,$now));
    }
    $withManual=$apply($in+['track'=>'1'],$trip,$cfg,$rows,$now);
    array_unshift($withManual['travel_blocks'],$first);
    $remove=['action'=>'remove-block','version'=>'2','leg'=>$id,'confirm'=>'1',
        'review'=>field_link_review(9,$trip,$id,$withManual,$rows,$now)['remove']];
    cc($apply($remove,$trip,$withManual,$rows,$now)['travel_blocks']===[$first],'An overlapping manual block remains intact.');
})();
echo "PASS: owner-confirmed private itinerary blocks, UTC, overlap review and stale form rejection.\n";

// No HTTP, provider credentials or calendar writes. Simulate independent calendars
// completing out of sequence, pagination, partial data and a shared deadline.
(static function(): void {
    $writer = ['kind'=>'destination','id'=>'writer'];
    $source = ['kind'=>'events','id'=>'source','zone'=>'Africa/Nairobi'];
    $reads = [$writer,$source,$source,$source,$source];
    $destination = ['calendars'=>['writer'=>['busy'=>[['start'=>'2026-10-26T10:00:00Z','end'=>'2026-10-26T11:00:00Z']]]]];
    $allDay = ['start'=>['date'=>'2026-10-26'],'end'=>['date'=>'2026-10-27']];
    $appointment = ['start'=>['dateTime'=>'2026-10-26T09:30:00+03:00'],'end'=>['dateTime'=>'2026-10-26T10:00:00+03:00']];
    $until = hrtime(true)+12_000_000_000;
    $widths = [];
    $busy = booking_preview_collect($reads, $until,
        static function(array $batch, int $deadline) use ($destination,$allDay,$appointment,$until,&$widths): array {
            cc($deadline===$until,'Every parallel group must share the original monotonic deadline.');
            $widths[] = count($batch);
            if (count($widths)===1) {
                return [
                    3=>['items'=>[['status'=>'cancelled'],['transparency'=>'transparent'],
                        ['attendees'=>[['self'=>true,'responseStatus'=>'declined']]]]],
                    2=>['items'=>[$allDay]],
                    1=>['items'=>[],'nextPageToken'=>'page-two'],
                    0=>$destination
                ];
            }
            cc(count($widths)===2 && $batch[1]['page']==='page-two' && $batch[1]['id']==='source','Only a calendar with more pages should be read again.');
            return [1=>['items'=>[$appointment]],0=>['items'=>[]]];
        });
    cc($widths===[4,2],'Bound concurrency while combining independent calendar reads.');
    cc($busy===[
        [strtotime('2026-10-26T10:00:00Z'),strtotime('2026-10-26T11:00:00Z')],
        [strtotime('2026-10-25T21:00:00Z'),strtotime('2026-10-26T21:00:00Z')],
        [strtotime('2026-10-26T06:30:00Z'),strtotime('2026-10-26T07:00:00Z')]
    ],'Preserve writer conflicts, local all-day dates and later pages, excluding declined, cancelled and transparent events.');
    foreach ([
        [$destination],
        [['calendars'=>['writer'=>['errors'=>[['reason'=>'notFound']],'busy'=>[]]]],['items'=>[]]],
        [$destination,[]],
        [$destination,['items'=>[['start'=>['date'=>'2026-10-26']]]]],
        [$destination,['items'=>[['start'=>['date'=>'2026-02-30'],'end'=>['date'=>'2026-03-03']]]]],
        [$destination,['items'=>[['start'=>['date'=>'2026-10-26'],'end'=>['date'=>'2026-10-26']]]]],
        [$destination,['error'=>['code'=>403],'items'=>[]]]
    ] as $partial) {
        try {
            booking_preview_collect([$writer,$source],$until,static fn()=>$partial);
            throw new LogicException('Incomplete calendar responses must not open slots.');
        } catch (RuntimeException) {}
    }
    foreach ([true,false] as $repeat) {
        $count = 0;
        try {
            booking_preview_collect([$source],$until,static function() use ($repeat,&$count): array {
                if (++$count>10) throw new LogicException('More than ten calendar pages were fetched.');
                return [['items'=>[],'nextPageToken'=>$repeat?'again':(string)$count]];
            });
            throw new LogicException('Calendar paging cannot silently truncate.');
        } catch (RuntimeException) {
            cc($count===($repeat?2:10),'Reject repeated cursors and overlong calendar lists.');
        }
    }
    try {
        booking_preview_collect([$source],hrtime(true)-1,static function(): array {throw new LogicException('Started an expired calendar read.');});
        throw new LogicException('An exhausted preview budget must reject the read.');
    } catch (PublishingRemoteException) {}
})();
echo "PASS: parallel booking previews preserve all required calendars, page order, time limits and availability rules.\n";

// Tomorrow can no longer fit a full appointment after the notice cutoff.
$late=strtotime('2026-12-16T17:04:00+03:00');
$week=array_replace($previewCfg,['days'=>[1,2,3,4,5],'notice'=>24,'end'=>'17:00','daily_limit'=>1]);
cc(comm_booking_candidate_date($week,$type,[],'2026-12-16',$late)==='2026-12-18','After hours, start with the next day that fits a full meeting.');
cc(comm_booking_candidate_date($week,$type,[],'2026-12-16',$late-34*60)==='2026-12-17','Keep the last slot exactly at the notice boundary.');
$closedWeek=array_replace($week,['excluded_dates'=>['2026-12-18']]);
cc(comm_booking_candidate_date($closedWeek,$type,[],'2026-12-16',$late)==='2026-12-21','Skip exclusions and weekends.');
$monday=strtotime('2026-12-21T09:00:00+03:00');
$atLimit=[['status'=>'requested','start'=>$monday,'end'=>$monday+1800]];
$closedWeek['travel_blocks']=[['start'=>$monday+86400,'end'=>$monday+86400+8*3600,'timezone'=>'Africa/Nairobi']];
cc(comm_booking_candidate_date($closedWeek,$type,$atLimit,'2026-12-16',$late)==='2026-12-23','Apply daily limits and saved travel blocks.');
cc(comm_booking_candidate_date(array_replace($closedWeek,['horizon'=>6]),$type,$atLimit,'2026-12-16',$late)===null,'Respect the last bookable date.');
$ny=array_replace($week,['timezone'=>'America/New_York','notice'=>1]);
cc(comm_booking_candidate_date($ny,$type,[],'2026-10-30',strtotime('2026-10-30T23:10:00-04:00'))==='2026-11-02','Follow host days across daylight saving changes.');

$localToday=new DateTimeImmutable('today',comm_zone('Africa/Nairobi'));
$tomorrow=$localToday->modify('+1 day')->format('Y-m-d');
$following=$localToday->modify('+2 days')->format('Y-m-d');
$calendarCfg=array_replace($previewCfg,['enabled'=>true,'types'=>['intro'=>$type+['enabled'=>true]],'excluded_dates'=>[$tomorrow]]);
[$manual,$empty,$suggestion]=comm_booking_day_preview($calendarCfg,'intro',$tomorrow,[],$unreachable);
cc($manual===$tomorrow&&!$empty&&$suggestion===$following,'A chosen closed date stays selected and suggests a separate check.');
$queries=[];
$checkOnce=static function(array $cfg,string $date,int $deadline)use(&$queries):array{
    $queries[]=$date;
    return [];
};
[$automatic,$times,$suggestion]=comm_booking_day_preview($calendarCfg,'intro',null,[],$checkOnce);
cc($automatic===$following&&$times&&$suggestion===null&&$queries===[$following],'Automatic date reads only the first locally eligible day.');
$allBusy=static function(array $cfg,string $date,int $deadline)use(&$queries):array{
    $queries[]=$date;
    return [[0,PHP_INT_MAX]];
};
[$automatic,$times,$suggestion]=comm_booking_day_preview($calendarCfg,'intro',null,[],$allBusy);
cc(!$times&&$suggestion===$localToday->modify('+3 days')->format('Y-m-d')&&count($queries)===2,'A fully busy calendar offers another date without a speculative provider call.');
[$fallback,$times,$suggestion]=comm_booking_day_preview(array_replace($calendarCfg,['days'=>[]]),'intro',null,[],$unreachable);
cc(!$times&&$suggestion===null&&$fallback===$tomorrow,'No eligible date means no remote calendar checks.');
try{
    comm_booking_day_preview($calendarCfg,'intro',null,[],static function():array{throw new RuntimeException('Calendar unavailable');});
    throw new LogicException('A failed calendar must not reveal unchecked time slots.');
}catch(RuntimeException $e){cc($e->getMessage()==='Calendar unavailable','Preserve provider failures.');}
echo "PASS: default booking dates, local limits, explicit choices and a single calendar check.\\n";
