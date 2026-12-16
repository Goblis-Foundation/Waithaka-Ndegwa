<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/booking_notice_review.php';

// Exercise the real review path against an isolated in-memory store.
function expect_notice(bool $ok,string $reason): void {
    if(!$ok)throw new LogicException($reason);
}
function reject_notice(callable $attempt): void {
    try{$attempt();}catch(InvalidArgumentException){return;}
    throw new LogicException('Expected rejection');
}
function comm_config(): array {return $GLOBALS['cfg'];}
function comm_get(string $key): array {return $GLOBALS['data'][$key]??[];}
function comm_records(string $prefix,int $limit=2000): array {
    $GLOBALS['reads'][]=$prefix;
    return array_values(array_filter($GLOBALS['data'],static fn($key)=>str_starts_with($key,$prefix.'.'),ARRAY_FILTER_USE_KEY));
}
function comm_lock(string $key,callable $work): mixed {
    expect_notice($key==='reservations'&&!$GLOBALS['locked'],'Serialize booking decisions');
    $GLOBALS['locked']=true;
    if(isset($GLOBALS['beforeLock']))($GLOBALS['beforeLock'])();
    try{return $work();}finally{$GLOBALS['locked']=false;}
}
function comm_put(string $key,array $value): void {
    expect_notice($GLOBALS['locked']&&str_starts_with($key,'mail.'),'Only the notice may change under lock');
    $GLOBALS['writes']++;
    $GLOBALS['data'][$key]=$value;
}
function booking_mailbox_manual_delivery(array $b): bool {return !empty($b['protected']);}
function e(string $value): string {return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function url(string $path): string {return $path;}
function csrf_field(): string {return 'csrf-fixture';}
function comm_zone(string $zone): DateTimeZone {return new DateTimeZone($zone);}
function notice_view(array $notices,bool $noticeOwner=true): string {
    $cfg=comm_config();
    ob_start();
    require dirname(__DIR__).'/views/write/booking_notice_review.php';
    return ob_get_clean();
}
$cfg=['owner'=>1,'timezone'=>'UTC'];$reads=$data=[];$writes=0;$locked=false;
expect_notice(booking_notice_open_count(1)===0&&$reads===['mail'],'Skip bookings when there are no holds');
$id=bin2hex(random_bytes(16));
$b=['id'=>$id,'version'=>2,'protected'=>true,'start'=>time()+3600,'host_mailbox'=>['label'=>'<Team>'],'agenda'=>'private fixture','change_actor'=>'guest'];
$data['booking.'.$id]=$b;
function notice_job(string $id,int $version,string $event,string $status='manual_review'): array {
    return ['id'=>$id.'.'.$version.'.'.$event,'booking'=>$id,'version'=>$version,'event'=>$event,
        'status'=>$status,'reason'=>'institutional_mailbox_manual_only','created'=>100+$version];
}
$job=notice_job($id,2,'late');
foreach([$job,notice_job($id,1,'requested'),notice_job($id,2,'confirmed','pending'),notice_job($id,2,'reminder','review'),notice_job(bin2hex(random_bytes(16)),1,'requested')]as$row)$data['mail.'.$row['id']]=$row;
$books=[$b];
$queue=booking_notice_queue(1,$books,[]);
expect_notice($queue['counts']===['open'=>1,'handled'=>0,'older'=>1]&&$queue['unmatched']===1,'Isolate confirmed holds');
$reads=[];
$unmatched=0;
expect_notice(booking_notice_open_count(1,$unmatched)===1&&$unmatched===1&&$reads===['mail','booking'],'Count incomplete records separately in one scan per collection');
expect_notice($queue['rows'][0]['audience']==='For you','A guest delay goes to the owner');
$html=notice_view($queue);
expect_notice(str_contains($html,'csrf-fixture')&&str_contains($html,'&lt;Team&gt;')&&!str_contains($html,'private fixture'),'Escape labels and omit private content');
expect_notice(notice_view($queue,false)==='','Owner-only view');
expect_notice(!str_contains(notice_view(booking_notice_queue(1,$books,['show'=>'older'])),'<form'),'Earlier versions are read only');
reject_notice(fn()=>booking_notice_queue(2,$books,[]));
reject_notice(fn()=>booking_notice_open_count(0));
$input=['notice'=>$job['id'],'personal_review'=>'1'];
reject_notice(fn()=>booking_notice_mark_handled(2,$input));
foreach([['personal_review'=>'0'],['notice'=>[]],['notice'=>$id.'.1.requested'],['notice'=>$id.'.2.reminder'],['notice'=>$id.'.2.confirmed'],['notice'=>'../invalid']]as$bad){
    reject_notice(fn()=>booking_notice_mark_handled(1,$bad+$input));
}
$beforeLock=static function(){$GLOBALS['cfg']['owner']=2;};
reject_notice(fn()=>booking_notice_mark_handled(1,$input));
$cfg['owner']=1;
$beforeLock=static function()use($id){$GLOBALS['data']['booking.'.$id]['version']++;};
reject_notice(fn()=>booking_notice_mark_handled(1,$input));
unset($beforeLock);
$data['booking.'.$id]=['protected'=>false]+$b;
reject_notice(fn()=>booking_notice_mark_handled(1,$input));
$data['booking.'.$id]=$b;
expect_notice($writes===0,'No mutation for stale or unsupported requests');
expect_notice(booking_notice_mark_handled(1,$input)&&!booking_notice_mark_handled(1,$input),'Repeated submissions are idempotent');
$saved=$data['mail.'.$job['id']];
expect_notice($writes===1&&$saved['status']==='manual_handled'&&$saved['handled_by']===1&&$saved['handled_at']>0&&!isset($saved['provider_acknowledged']),'Record local review only once');
expect_notice(booking_notice_open_count(1)===0,'Dashboard only counts current holds');
$history=booking_notice_queue(1,$books,['show'=>'handled']);
expect_notice($history['counts']['handled']===1&&!str_contains(notice_view($history),'<form'),'Handled notices stay read only');
for($i=0;$i<21;$i++){
    $newId=bin2hex(random_bytes(16));
    $books[]=['id'=>$newId,'start'=>1000+$i]+$b;
    $row=notice_job($newId,2,'requested');
    $data['mail.'.$row['id']]=$row;
}
$page=booking_notice_queue(1,$books,['page'=>'99','show'=>'invalid']);
expect_notice($page['page']===2&&$page['filter']==='open'&&count($page['rows'])===1&&$page['rows'][0]['start']===1020,'Bounded review pages, nearest meetings first');
echo "Booking notice review tests passed.\n";
