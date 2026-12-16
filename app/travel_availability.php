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

/** A one-time copy into private availability. No persistent link or itinerary metadata. */
function field_leg_block_update(int $uid,array $trip,array $cfg,array $bookings,array $in,int $now):array {
    field_confirm($in);
    field_revision($trip,$in);
    $review=field_leg_block_review($uid,$trip,field_nonce($in['leg']??null),$cfg,$bookings,$now);
    if(!is_string($in['review']??null)||!hash_equals($review['review'],$in['review'])||
       !in_array($review['state'],['open','partial'],true)){
        throw new InvalidArgumentException('Review the latest journey, booking overlaps and availability before saving.');
    }
    if($review['conflicts']&&($in['acknowledge']??null)!=='1'){
        throw new InvalidArgumentException('Review the existing reservations before blocking this time.');
    }
    $cfg['travel_blocks'][]=$review['block'];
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
