<?php
declare(strict_types=1);

/** Preview one future leg using saved instants, never route estimates or browser dates. */
function field_leg_block_review(int $uid,array $trip,string $legId,array $cfg,array $bookings,int $now):array {
    $leg=$trip['legs'][$legId]??null;
    if($uid<1||($cfg['owner']??null)!==$uid||($trip['owner']??null)!==$uid||
       ($trip['kind']??null)!=='trip'||($trip['archived']??null)!==false||
       !is_int($trip['version']??null)||!is_array($leg)||($leg['id']??null)!==field_nonce($legId)||
       !empty($leg['cancelled'])||!in_array($leg['state']??null,['planned','operator_confirmed'],true)){
        throw new InvalidArgumentException('Choose an active leg in your own journey.');
    }
    $start=$leg['start']??null;
    $end=$leg['end']??null;
    if(!is_int($start)||!is_int($end)||$start<=$now||$end<=$start||$end-$start>90*86400||
       $start%60!==0||$end%60!==0){
        throw new InvalidArgumentException('Choose a future leg with valid departure and arrival times.');
    }
    // UTC also round-trips in the manual editor during a repeated local hour.
    $block=['start'=>$start,'end'=>$end,'timezone'=>'UTC'];
    $busy=booking_blocks_busy($cfg);
    sort($busy);
    $coveredUntil=$start;
    $overlap=false;
    foreach($busy as [$a,$b]){
        if($a>=$end||$b<=$start)continue;
        $overlap=true;
        if($a<=$coveredUntil)$coveredUntil=max($coveredUntil,$b);
    }
    $state=$coveredUntil>=$end?'covered':(count($busy)>=20?'full':($overlap?'partial':'open'));
    $hits=booking_block_conflicts(array_replace($cfg,['travel_blocks'=>[$block]]),$bookings,$now);
    $review=field_digest([$uid,field_nonce($trip['id']??null),$trip['version'],$legId,$block,
        booking_blocks_revision($cfg),$cfg['buffer'],$hits]);
    return ['state'=>$state,'block'=>$block,'buffer'=>(int)$cfg['buffer'],'review'=>$review,
        'conflicts'=>array_map(static fn($hit)=>[$hit['start'],$hit['end'],$hit['status']],$hits)];
}

/** Opaque owner, trip and leg key. A time match never establishes provenance. */
function field_leg_ref(int $uid,array $trip,string $legId):string {
    return field_digest(['booking-leg',$uid,field_nonce($trip['id']??null),field_nonce($legId)]);
}
function field_linked_block(int $uid,array $trip,string $legId,array $cfg):?array {
    $leg=$trip['legs'][$legId]??null;
    if($uid<1||($trip['owner']??null)!==$uid||($cfg['owner']??null)!==$uid||
        ($trip['kind']??null)!=='trip'||!is_bool($trip['archived']??null)||
        !is_int($trip['version']??null)||!is_array($leg)||($leg['id']??null)!==$legId){
        throw new InvalidArgumentException('Choose a journey you own.');
    }
    $ref=field_leg_ref($uid,$trip,$legId);
    $match=null;
    foreach($cfg['travel_blocks']??[] as $index=>$row){
        if(($row['leg_ref']??null)!==$ref)continue;
        if($match!==null||($row['timezone']??null)!=='UTC'||!is_string($row['leg_stamp']??null)){
            throw new RuntimeException('Check the linked intervals in Availability.');
        }
        $state=match(true){
            $trip['archived']=>'archived',
            !empty($leg['cancelled'])=>'cancelled',
            $row['start']!==$leg['start']||$row['end']!==$leg['end']=>'moved',
            $row['leg_stamp']!==field_digest($leg)=>'revised',
            default=>'current'
        };
        $match=['index'=>$index,'state'=>$state,'start'=>$row['start'],'end'=>$row['end']];
    }
    return $match;
}

/** A linked review binds the exact saved block, current trip, operation and booking conflicts. */
function field_link_review(int $uid,array $trip,string $legId,array $cfg,array $bookings,int $now):?array {
    $link=field_linked_block($uid,$trip,$legId,$cfg);
    if(!$link)return null;
    booking_blocks_busy($cfg);
    $old=$cfg['travel_blocks'][$link['index']];
    $hits=booking_block_conflicts(array_replace($cfg,['travel_blocks'=>[$old]]),$bookings,$now);
    $basis=[$uid,$trip['id'],$trip['version'],$legId,field_digest($trip['legs'][$legId]),
        $link,booking_blocks_revision($cfg),$cfg['buffer'],$hits];
    $link['remove']=field_digest(['remove',$basis]);
    $link['overlaps']=count($hits);
    $link['replacement']=null;
    if(in_array($link['state'],['moved','revised'],true)&&$trip['legs'][$legId]['start']>$now){
        $remaining=$cfg;
        unset($remaining['travel_blocks'][$link['index']]);
        $next=field_leg_block_review($uid,$trip,$legId,$remaining,$bookings,$now);
        $next['review']=field_digest(['replace',$basis,$next['review']]);
        $link['replacement']=$next;
    }
    return $link;
}

/** Recheck under both locks. This changes availability only, never a calendar or reservation. */
function field_leg_block_update(int $uid,array $trip,array $cfg,array $bookings,array $in,int $now):array {
    field_confirm($in);
    field_revision($trip,$in);
    $legId=field_nonce($in['leg']??null);
    $link=field_link_review($uid,$trip,$legId,$cfg,$bookings,$now);
    $operation=$in['action']??'block-leg';
    $token=$in['review']??null;
    if(!is_string($token))throw new InvalidArgumentException('Review the latest booking blocks.');
    if($operation==='remove-block'&&$link&&hash_equals($link['remove'],$token)){
        unset($cfg['travel_blocks'][$link['index']]);
        $cfg['travel_blocks']=array_values($cfg['travel_blocks']);
        $cfg['travel_revision']=bin2hex(random_bytes(16));
        return $cfg;
    }
    if($operation==='replace-block'&&$link&&$link['replacement']){
        $review=$link['replacement'];
        unset($cfg['travel_blocks'][$link['index']]);
    }elseif($operation==='block-leg'&&!$link){
        $review=field_leg_block_review($uid,$trip,$legId,$cfg,$bookings,$now);
    }else{
        throw new InvalidArgumentException('The linked block changed. Review the current journey.');
    }
    if(!hash_equals($review['review'],$token)||!in_array($review['state'],['open','partial'],true)){
        throw new InvalidArgumentException('Review the latest journey, booking overlaps and availability before saving.');
    }
    if($review['conflicts']&&($in['acknowledge']??null)!=='1'){
        throw new InvalidArgumentException('Review the existing reservations before blocking this time.');
    }
    $block=$review['block'];
    if($link||($in['track']??'')==='1'){
        $block['leg_ref']=field_leg_ref($uid,$trip,$legId);
        $block['leg_stamp']=field_digest($trip['legs'][$legId]);
        $cfg['travel_revision']=bin2hex(random_bytes(16));
    }
    $cfg['travel_blocks'][]=$block;
    usort($cfg['travel_blocks'],static fn($a,$b)=>[$a['start'],$a['end']]<=>[$b['start'],$b['end']]);
    return $cfg;
}

function field_leg_block_save(int $uid,string $id,array $in):void {
    // Serialize against itinerary edits, then re-read the booking state under its own lock.
    comm_lock('field.'.$uid,static function()use($uid,$id,$in){
        comm_lock('reservations',static function()use($uid,$id,$in){
            $trip=field_owned($uid,'trip',$id);
            $cfg=comm_config();
            $bookings=comm_records('booking');
            comm_put('config',field_leg_block_update($uid,$trip,$cfg,$bookings,$in,time()));
        });
    });
}
