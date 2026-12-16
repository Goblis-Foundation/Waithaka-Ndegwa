<?php
declare(strict_types=1);

/** Owner-entered private availability intervals; never infer location or alter events. */
function booking_block_time(mixed $value,string $zone): int {
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$value))throw new InvalidArgumentException('Choose a start and end date and time for each block.');
    $tz=comm_zone($zone);$date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$tz);
    if(!$date||$date->format('Y-m-d\TH:i')!==$value)throw new InvalidArgumentException('A block contains an invalid or skipped local time.');
    $nominal=(new DateTimeImmutable($value,new DateTimeZone('UTC')))->getTimestamp();$offsets=[];$matches=0;
    foreach($tz->getTransitions($date->getTimestamp()-86400,$date->getTimestamp()+86400)?:[]as$t)$offsets[$t['offset']]=true;
    foreach(array_keys($offsets)as$offset)if((new DateTimeImmutable('@'.($nominal-$offset)))->setTimezone($tz)->format('Y-m-d\TH:i')===$value)$matches++;
    if($matches>1)throw new InvalidArgumentException('A block boundary falls in a repeated daylight-saving hour. Choose a boundary outside that repeated hour.');
    return $date->getTimestamp();
}
function booking_blocks_parse(mixed $rows): array {
    if(!is_array($rows)||count($rows)>20)throw new InvalidArgumentException('Use at most 20 travel or time-off blocks.');
    $out=[];
    foreach($rows as$r){
        if(!is_array($r))throw new InvalidArgumentException('Review the travel or time-off blocks.');
        if(($r['start']??'')===''&&($r['end']??'')==='')continue;
        $zone=comm_zone($r['timezone']??'')->getName();$start=booking_block_time($r['start']??null,$zone);$end=booking_block_time($r['end']??null,$zone);
        if($end<=$start||$end-$start>90*86400)throw new InvalidArgumentException('Each block must end after it starts and last no more than 90 days.');
        $out[$start.':'.$end]=['start'=>$start,'end'=>$end,'timezone'=>$zone];
    }
    $out=array_values($out);usort($out,static fn($a,$b)=>[$a['start'],$a['end']]<=>[$b['start'],$b['end']]);return $out;
}
function booking_blocks_revision(array $cfg): string {
    $rows=$cfg['travel_blocks']??[];
    // Retain the old digest for installations without any linked imports.
    if(isset($cfg['travel_revision']))$rows=[$cfg['travel_revision'],$rows];
    return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
}
function booking_blocks_update(array $cfg,array $input): array {
    // Old forms do not silently remove blocks added after that form was opened.
    if(($input['travel_blocks_present']??'')!=='1')return $cfg;
    if(!is_string($input['travel_blocks_revision']??null)||!hash_equals(booking_blocks_revision($cfg),$input['travel_blocks_revision']))throw new RuntimeException('Travel or time-off blocks changed. Reload before saving.');
    $submitted=$input['travel_blocks']??[];
    if(!is_array($submitted)||count($submitted)>20)throw new InvalidArgumentException('Review the saved time blocks.');
    // Protected rows come only from the locked config. Never match a manual interval to a trip.
    $linked=[];
    foreach($cfg['travel_blocks']??[] as $index=>$row){
        if(!isset($row['leg_ref']))continue;
        $expected=['start'=>$row['start'],'end'=>$row['end'],'timezone'=>$row['timezone']];
        $posted=$submitted[$index]??null;
        if($posted!==null&&booking_blocks_parse([$posted])!==[$expected]){
            throw new InvalidArgumentException('Review linked intervals in Travel or detach them before editing.');
        }
        unset($submitted[$index]);
        if(($posted['detach']??'')==='1'){
            $row=$expected;
            $cfg['travel_revision']=bin2hex(random_bytes(16));
        }
        $linked[]=$row;
    }
    $manual=booking_blocks_parse($submitted);
    if(count($manual)+count($linked)>20)throw new InvalidArgumentException('Use at most 20 time blocks.');
    foreach($manual as $block)foreach($linked as $row){
        if($block['start']===$row['start']&&$block['end']===$row['end']){
            throw new InvalidArgumentException('This interval already belongs to a linked block.');
        }
    }
    $cfg['travel_blocks']=array_merge($manual,$linked);
    usort($cfg['travel_blocks'],static fn($a,$b)=>[$a['start'],$a['end']]<=>[$b['start'],$b['end']]);
    return $cfg;
}
function booking_blocks_busy(array $cfg): array {
    $rows=$cfg['travel_blocks']??[];
    if(!is_array($rows)||count($rows)>20)throw new RuntimeException('Travel or time-off availability needs review.');
    $busy=[];foreach($rows as$r){
        if(!is_array($r)||!is_int($r['start']??null)||!is_int($r['end']??null)||$r['end']<=$r['start']||$r['end']-$r['start']>90*86400)throw new RuntimeException('Travel or time-off availability needs review.');
        $busy[]=[$r['start'],$r['end']];
    }return $busy;
}

/** Reservation states are shared with the slot calculator; no provider action is performed. */
function booking_reservation_active(mixed $state): bool {
    return in_array($state,['requested','creating','confirmed','rescheduling','cancelling','review'],true);
}

/** Private review of saved blocks against existing website bookings, not external calendars. */
function booking_block_conflicts(array $cfg,array $bookings,int $now): array {
    $blocks=booking_blocks_busy($cfg);
    if(!$blocks)return [];
    $minutes=filter_var($cfg['buffer']??null,FILTER_VALIDATE_INT);
    if($minutes===false||$minutes<0||$minutes>120)throw new RuntimeException('Booking buffer needs review.');
    $buffer=$minutes*60;$out=[];$seen=[];
    foreach($bookings as$b){
        if(!is_array($b))throw new RuntimeException('Booking records need review.');
        if(!booking_reservation_active($b['status']??null))continue;
        $id=$b['id']??null;$start=$b['start']??null;$end=$b['end']??null;
        if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||isset($seen[$id])||!is_int($start)||!is_int($end)||$start<0||$end<=$start||$end>PHP_INT_MAX-7200)throw new RuntimeException('Booking records need review.');
        $seen[$id]=true;
        if($end<=$now)continue;
        $hits=[];
        foreach($blocks as$i=>[$a,$z]){
            if($z<=$now)continue;
            if(max($now,$start-$buffer)<$z&&$a<$end+$buffer)$hits[]=$i+1;
        }
        if($hits)$out[]=['id'=>$id,'type'=>is_string($b['type']??null)?$b['type']:'','status'=>$b['status'],'start'=>$start,'end'=>$end,'blocks'=>$hits];
    }
    usort($out,static fn($a,$b)=>[$a['start'],$a['id']]<=>[$b['start'],$b['id']]);
    return $out;
}
