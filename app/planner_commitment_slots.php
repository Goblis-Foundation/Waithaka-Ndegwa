<?php
declare(strict_types=1);

/** Deadline-aware LOCAL suggestions, never a live availability claim.
 * Source version and chosen exact slot are bound to an expiring review. */
function commitment_slot_existing(int $uid,array $r,array $items):?array {
 $meetingId=null;if($r['kind']==='meeting')$meetingId=substr(hash('sha256',$uid.'|'.meeting_plan_request($r['source']['note'],$r['source']['action'])),0,32);
 foreach($items as$p)if(($p['commitment_source']['id']??'')===$r['id']||($meetingId!==null&&$p['id']===$meetingId))return $p;
 return null;
}
function commitment_slot_candidates(array $r,array $busy,int $now,string $first,string $dayStart,string $dayEnd,int $duration):array {
 if($r['state']!=='open')throw new InvalidArgumentException('Choose an open commitment.');
 if($duration<15||$duration>240||$duration%15!==0)throw new InvalidArgumentException('Choose a duration of 15–240 minutes in 15-minute steps.');
 foreach([$dayStart,$dayEnd]as$t)if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$t))throw new InvalidArgumentException('Choose valid working hours.');
 if($dayEnd<=$dayStart)throw new InvalidArgumentException('Choose a same-day working window.');
 $tz=comm_zone($r['timezone']);$today=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->format('Y-m-d');comm_date($first);
 if($first<$today||$first>(new DateTimeImmutable($today.'T12:00:00Z'))->modify('+13 days')->format('Y-m-d'))throw new InvalidArgumentException('Choose a first date within the next 14 local dates.');
 $last=(new DateTimeImmutable($today.'T12:00:00Z'))->modify('+13 days')->format('Y-m-d');
 if($r['due']!==''&&$r['due']<$last)$last=$r['due'];
 $out=[];$d=new DateTimeImmutable($first.'T12:00:00Z');
 while($d->format('Y-m-d')<=$last&&count($out)<8){
  $date=$d->format('Y-m-d');$d=$d->modify('+1 day');
  try{$s=planner_time($date.'T'.$dayStart,$r['timezone']);$end=planner_time($date.'T'.$dayEnd,$r['timezone']);}catch(InvalidArgumentException){continue;}
  // Search non-overlapping candidate options in 15-minute increments.
  for($t=$s;$t+$duration*60<=$end&&count($out)<8;){
   $e=$t+$duration*60;
   if($t>$now+1200&&!recurrence_overlap($busy,$t,$e)){
    // A DST boundary can change local wall-clock duration. Do not propose it.
    $localStart=(new DateTimeImmutable('@'.$t))->setTimezone($tz);$localEnd=(new DateTimeImmutable('@'.$e))->setTimezone($tz);
    if($localStart->getOffset()===$localEnd->getOffset()){
     $out[]=['start'=>$t,'end'=>$e];$t=$e;continue;
    }
   }
   $t+=900;
  }
 }
 return $out;
}
function commitment_slot_preview(int $uid,string $id,array $in,int $now):array {
 $r=followup_owned($uid,$id);$items=planner_rows($uid);
 if(commitment_slot_existing($uid,$r,$items))throw new InvalidArgumentException('An existing activity is linked to this commitment. Review that activity instead of duplicating it.');
 $duration=filter_var($in['duration']??null,FILTER_VALIDATE_INT);
 if($duration===false||!is_string($in['first']??null)||!is_string($in['day_start']??null)||!is_string($in['day_end']??null))throw new InvalidArgumentException('Choose a planning window and duration.');
 $snapshot=comm_get('planner.calendar.'.$uid);$busy=recurrence_busy($uid,$items,comm_config(),$snapshot,$now);
 $slots=commitment_slot_candidates($r,$busy,$now,$in['first'],$in['day_start'],$in['day_end'],$duration);
 $preview=['owner'=>$uid,'source'=>$id,'version'=>$r['version'],'revision'=>bin2hex(random_bytes(16)),'expires'=>$now+600,'slots'=>$slots,'observed'=>$snapshot['observed']??0,'incomplete'=>empty($snapshot['observed'])||!empty($snapshot['errors'])||!empty($snapshot['truncated'])||($snapshot['observed']??0)<$now-900];
 comm_put('planner.commitment.preview.'.$uid,$preview);return $preview;
}
function commitment_slot_save(int $uid,string $id,array $in,int $now):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the selected private work slot.');
 $index=filter_var($in['slot']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>7]]);
 if($index===false)throw new InvalidArgumentException('Choose an exact reviewed work slot.');
 return comm_lock('followup.'.$uid,function()use($uid,$id,$in,$now,$index){
  return comm_lock('reservations',function()use($uid,$id,$in,$now,$index){
   return comm_lock('planner.'.$uid,function()use($uid,$id,$in,$now,$index){
    $r=followup_owned($uid,$id);$preview=comm_get('planner.commitment.preview.'.$uid);
    if(($preview['owner']??null)!==$uid||($preview['source']??'')!==$id||($preview['revision']??'')!==($in['revision']??null)||($preview['expires']??0)<$now||($preview['version']??null)!==$r['version']||$r['state']!=='open'||!isset($preview['slots'][$index]))throw new RuntimeException('The review expired or the commitment changed. Request fresh suggestions.');
    $slot=$preview['slots'][$index];$items=planner_rows($uid);
    if($existing=commitment_slot_existing($uid,$r,$items)){
     if(($existing['commitment_source']['revision']??'')===$preview['revision']&&($existing['commitment_source']['slot']??null)===$index)return $existing;
     throw new RuntimeException('An activity is already linked to this commitment. Review it instead of creating a duplicate.');
    }
    $tz=comm_zone($r['timezone']);$s=$slot['start'];$e=$slot['end'];
    $localEnd=(new DateTimeImmutable('@'.$e))->setTimezone($tz);$localStart=(new DateTimeImmutable('@'.$s))->setTimezone($tz);
    if($s<=$now||($r['due']!==''&&$localEnd->format('Y-m-d')>$r['due']))throw new RuntimeException('The suggested slot passed or exceeds the recorded deadline.');
    $busy=recurrence_busy($uid,$items,comm_config(),comm_get('planner.calendar.'.$uid),$now);if(recurrence_overlap($busy,$s,$e))throw new RuntimeException('The saved schedule changed. Request fresh suggestions.');
    if(count($items)>=5000)throw new RuntimeException('Planner capacity reached.');
    $fields=planner_fields(['title'=>$r['title'],'start'=>$localStart->format('Y-m-d\TH:i:sP'),'end'=>$localEnd->format('Y-m-d\TH:i:sP'),'kind'=>'task','priority'=>'high','reminder'=>20,'reminder_sequence'=>'paired','recipients'=>''],$r['timezone']);
    $pid=$r['kind']==='meeting'?substr(hash('sha256',$uid.'|'.meeting_plan_request($r['source']['note'],$r['source']['action'])),0,32):substr(hash('sha256','commitment-work-slot|'.$uid.'|'.$id),0,32);
    if(comm_get('planner.item.'.$uid.'.'.$pid))throw new RuntimeException('Existing source identity needs review.');
    $p=$fields+['entity'=>$r['entity'],'id'=>$pid,'user'=>$uid,'status'=>'planned','created'=>$now,'updated'=>$now,'version'=>1,'commitment_source'=>['id'=>$id,'version'=>$r['version'],'due'=>$r['due'],'revision'=>$preview['revision'],'slot'=>$index],'history'=>[['at'=>$now,'action'=>'reviewed commitment work slot','commitment'=>$id]]];
    comm_put('planner.item.'.$uid.'.'.$pid,$p);return $p;
   });
  });
 });
}
function commitment_slot_dispatch(string $path):bool {
 if($path!=='/write/program/suggest')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$preview=null;
 try{$r=followup_owned($uid,followup_id($_GET['commitment']??null));}catch(InvalidArgumentException){not_found();return true;}
 if(is_post()){verify_csrf();try{
  if(($_POST['action']??'')==='preview')$preview=commitment_slot_preview($uid,$r['id'],$_POST,time());
  elseif(($_POST['action']??'')==='save'){
   $p=commitment_slot_save($uid,$r['id'],$_POST,time());$date=(new DateTimeImmutable('@'.$p['start']))->setTimezone(comm_zone($p['timezone']))->format('Y-m-d');
   flash('success','Reviewed private work slot saved. The commitment remains open; no invitation or message sent.');redirect(url('/write/program?date='.$date.'&edit='.$p['id']));
  }else throw new InvalidArgumentException('Choose a planning action.');
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The work slot could not be reviewed.';}}
 $existing=commitment_slot_existing($uid,$r,planner_rows($uid));$today=(new DateTimeImmutable('now',comm_zone($r['timezone'])))->format('Y-m-d');
 render_write('commitment_slot',['writeTitle'=>'Suggest a work slot','commitment'=>$r,'preview'=>$preview,'existing'=>$existing,'today'=>$today,'error'=>$error]);return true;
}
