<?php
declare(strict_types=1);

/** Institutional notices are local records. A review never authorises a delivery. */
function booking_notice_owner(array $cfg,int $uid): bool {
    return $uid>0&&(int)($cfg['owner']??0)===$uid;
}

function booking_notice_events(): array {
    return [
        'requested'=>'Meeting request','confirmed'=>'Confirmation','rescheduled'=>'Change of time',
        'late'=>'Delay','declined'=>'Request declined','cancelled'=>'Cancellation',
        'owner_review'=>'Briefing ready','owner_attention'=>'Document review','reminder'=>'Reminder',
    ];
}

/** Validate the relationship before showing even a link to a booking. */
function booking_notice_state(array $job,array $booking): ?string {
    $id=$booking['id']??'';
    $version=$job['version']??null;
    $event=$job['event']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||($job['booking']??null)!==$id
        ||!is_int($version)||$version<1||!is_int($booking['version']??null)||$version>$booking['version']
        ||!is_string($event)||!isset(booking_notice_events()[$event])||($job['id']??null)!==$id.'.'.$version.'.'.$event
        ||($job['reason']??null)!=='institutional_mailbox_manual_only'||!booking_mailbox_manual_delivery($booking))return null;
    if(($job['status']??null)==='manual_handled')return 'handled';
    if(($job['status']??null)!=='manual_review')return null;
    return $version===$booking['version']?'open':'older';
}

function booking_notice_items(int $uid,?array $bookings): Generator {
    if(!booking_notice_owner(comm_config(),$uid))throw new InvalidArgumentException('Only the booking owner can review notices.');
    $byId=null;
    foreach(comm_records('mail',10000)as$job){
        if(!in_array($job['status']??null,['manual_review','manual_handled'],true))continue;
        if($bookings===null&&$job['status']!=='manual_review')continue;
        $byId??=array_column($bookings??comm_records('booking'),null,'id');
        $b=is_string($job['booking']??null)?($byId[$job['booking']]??[]):[];
        yield [booking_notice_state($job,$b),$job,$b];
    }
}

function booking_notice_open_count(int $uid,int &$unmatched=0): int {
    $count=0;$unmatched=0;
    foreach(booking_notice_items($uid,null)as[$state]){
        if($state==='open')$count++;
        elseif($state===null)$unmatched++;
    }
    return $count;
}

function booking_notice_queue(int $uid,array $bookings,array $query): array {
    $counts=['open'=>0,'handled'=>0,'older'=>0];
    $filter=in_array($query['show']??null,array_keys($counts),true)?$query['show']:'open';
    $rows=[];$unmatched=0;
    foreach(booking_notice_items($uid,$bookings)as[$state,$job,$b]){
        if($state===null){$unmatched++;continue;}
        $counts[$state]++;
        if($state!==$filter)continue;
        $event=$job['event'];
        $internal=in_array($event,['owner_attention','owner_review'],true)
            ||(($b['change_actor']??'')==='guest'&&in_array($event,['late','cancelled'],true));
        $rows[]=[
            'id'=>$job['id'],'booking'=>$b['id'],'title'=>booking_notice_events()[$event],
            'audience'=>$state==='open'?($internal?'For you':'For the visitor'):'',
            'sender'=>$b['host_mailbox']['label']??'Institutional sender',
            'start'=>(int)($b['start']??0),'created'=>(int)($job['created']??0),
            'handled'=>(int)($job['handled_at']??0),
        ];
    }
    usort($rows,static fn($a,$b)=>match($filter){
        'open'=>[$a['start'],$a['created'],$a['id']]<=>[$b['start'],$b['created'],$b['id']],
        'handled'=>[$b['handled'],$b['id']]<=>[$a['handled'],$a['id']],
        default=>[$b['created'],$b['id']]<=>[$a['created'],$a['id']],
    });
    $pages=max(1,(int)ceil(count($rows)/20));
    $page=max(1,min($pages,(int)filter_var($query['page']??1,FILTER_VALIDATE_INT)));
    return compact('counts','unmatched','filter','page','pages')+['rows'=>array_slice($rows,($page-1)*20,20)];
}

/** Recheck ownership, the exact hold and the booking version inside the reservation lock. */
function booking_notice_mark_handled(int $uid,array $input): bool {
    $key=$input['notice']??null;
    if(($input['personal_review']??null)!=='1'||!is_string($key)||!preg_match('/^([a-f0-9]{32})\.[1-9][0-9]{0,18}\.[a-z_]{1,24}$/D',$key,$match)){
        throw new InvalidArgumentException('Confirm that you personally handled this notice.');
    }
    return comm_lock('reservations',static function()use($uid,$key,$match){
        if(!booking_notice_owner(comm_config(),$uid))throw new InvalidArgumentException('Only the booking owner can record a review.');
        $job=comm_get('mail.'.$key);
        $booking=comm_get('booking.'.$match[1]);
        $state=($job['id']??null)===$key?booking_notice_state($job,$booking):null;
        if($state==='handled')return false;
        if($state!=='open')throw new InvalidArgumentException('This notice is no longer current. Review the latest booking.');
        $job['status']='manual_handled';
        $job['handled_by']=$uid;
        $job['handled_at']=time();
        comm_put('mail.'.$key,$job);
        return true;
    });
}
