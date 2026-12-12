<?php
declare(strict_types=1);
require_once __DIR__.'/portfolio.php';
require_once __DIR__.'/booking_blocks.php';

/** Private travel and production planning, never a booking or broadcast API. */
function field_types():array{return ['air'=>'Flight','road'=>'Road / car','rail'=>'Train','bus'=>'Bus / coach','ferry'=>'Ferry','ship'=>'Ship / cruise','walk'=>'Walking','cycle'=>'Cycling','stay'=>'Accommodation','visit'=>'Visit / activity'];}
function field_channels():array{return ['local'=>'Local recording / rehearsal','youtube'=>'YouTube Live','linkedin'=>'LinkedIn Live (scheduled)','ivs'=>'Amazon IVS (future connection)','meeting'=>'Existing meeting provider','encoder'=>'Dedicated encoder / OBS'];}
function field_formats():array{return ['travel'=>'Travel report','interview'=>'Interview','field'=>'Field report','event'=>'Event / discussion','documentary'=>'Documentary / story','rehearsal'=>'Private rehearsal'];}
function field_kind(string $kind):string{if(!in_array($kind,['trip','session'],true))throw new InvalidArgumentException('Choose a travel or production record.');return $kind;}
function field_key(int $uid,string $kind,string $id):string {
 if($uid<1||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose a saved private record.');
 return 'field.'.field_kind($kind).'.'.$uid.'.'.$id;
}
function field_owned(int $uid,string $kind,string $id):array {
 $r=comm_get(field_key($uid,$kind,$id));if(!$r||($r['id']??null)!==$id||(int)($r['owner']??0)!==$uid||($r['kind']??null)!==$kind)throw new InvalidArgumentException('Private record unavailable.');return $r;
}
function field_rows(int $uid,string $kind):array {
 field_kind($kind);if($uid<1)throw new InvalidArgumentException('Sign in first.');
 $rows=array_values(array_filter(comm_records('field.'.$kind.'.'.$uid,100),static fn($r)=>(int)($r['owner']??0)===$uid&&($r['kind']??null)===$kind));
 usort($rows,static fn($a,$b)=>[$b['updated'],$b['id']]<=>[$a['updated'],$a['id']]);return $rows;
}
function field_nonce(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{32}$/D',$v))throw new InvalidArgumentException('Reload the current form.');return $v;}
function field_digest(array $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
function field_confirm(array $in):void{if(($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the private action first.');}
function field_revision(array $r,array $in):void{if(!is_string($in['version']??null)||$in['version']!==(string)$r['version'])throw new RuntimeException('The record changed. Reload before editing.');}
function field_choice(mixed $v,array $choices,string $label):string{if(!is_string($v)||!isset($choices[$v]))throw new InvalidArgumentException('Choose a valid '.$label.'.');return $v;}
function field_create(int $uid,string $kind,array $in):array {
 field_kind($kind);field_confirm($in);$nonce=field_nonce($in['request_id']??null);
 $id=substr(hash('sha256','field|'.$kind.'|'.$uid.'|'.$nonce),0,32);
 return comm_lock('field.'.$uid,function()use($uid,$kind,$in,$id){
  $fields=['title'=>reader_text($in['title']??'','Title',200,true),'entity'=>portfolio_context($in['entity']??null),'brief'=>reader_text($in['brief']??'','Brief / notes',4000)];
  if($kind==='session'){
   $trip=$in['trip']??'';if(!is_string($trip))throw new InvalidArgumentException('Choose a private journey.');
   if($trip!==''){$t=field_owned($uid,'trip',$trip);if($t['entity']!==$fields['entity']||!empty($t['archived']))throw new InvalidArgumentException('Select an active journey with the same organisation context.');}
   $fields+=['format'=>field_choice($in['format']??null,field_formats(),'production format'),'channel'=>field_choice($in['channel']??null,field_channels(),'destination'),'trip'=>$trip,'consent_note'=>reader_text($in['consent_note']??'','Consent and filming permissions',1500),'questions'=>reader_text($in['questions']??'','Interview questions / running order',4000)];
   // Readiness is reported as a plan, never as a provider-confirmed stream.
   if(isset($in['checks'])&&!is_array($in['checks']))throw new InvalidArgumentException('Review the preparation checklist.');
   $fields['checks']=[];foreach(['permission','connectivity','power','audio','backup','review']as$key)$fields['checks'][$key]=($in['checks'][$key]??null)==='1';
  }
  $digest=field_digest($fields);$prior=comm_get(field_key($uid,$kind,$id));
  if($prior){if(($prior['owner']??null)!==$uid||!hash_equals($prior['create_digest'],$digest))throw new RuntimeException('This form was already used for different content.');return $prior;}
  if(count(field_rows($uid,$kind))>=100)throw new RuntimeException('Retained record limit reached. Existing records are preserved.');
  $r=$fields+['kind'=>$kind,'id'=>$id,'owner'=>$uid,'version'=>1,'archived'=>false,'created'=>time(),'updated'=>time(),'create_digest'=>$digest,'legs'=>[]];
  comm_put(field_key($uid,$kind,$id),$r);return $r;
 });
}
function field_leg_fields(array $in):array{
 $mode=field_choice($in['mode']??null,field_types(),'transport mode');$fromZone=comm_zone($in['from_zone']??null)->getName();$toZone=comm_zone($in['to_zone']??null)->getName();
 $start=booking_block_time($in['departure']??null,$fromZone);$end=booking_block_time($in['arrival']??null,$toZone);
 if($end<=$start||$end-$start>90*86400)throw new InvalidArgumentException('Arrival must follow departure in absolute time, within 90 days.');
 return ['mode'=>$mode,'origin'=>reader_text($in['origin']??'','Departure place',200,true),'destination'=>reader_text($in['destination']??'','Arrival place',200,true),'operator'=>reader_text($in['operator']??'','Transport operator',180),'service'=>reader_text($in['service']??'','Flight, route or service number',80),'start'=>$start,'end'=>$end,'from_zone'=>$fromZone,'to_zone'=>$toZone,'state'=>field_choice($in['state']??null,['planned'=>'Planned','operator_confirmed'=>'Owner checked with operator'],'verification status'),'evidence'=>reader_text($in['evidence']??'','Operator evidence / connection notes',1500,($in['state']??null)==='operator_confirmed')];
}
function field_leg_add(int $uid,string $id,array $in):array{
 field_confirm($in);$nonce=field_nonce($in['request_id']??null);$legId=substr(hash('sha256','field-leg|'.$uid.'|'.$id.'|'.$nonce),0,32);$fields=field_leg_fields($in);
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$legId,$fields){
  $r=field_owned($uid,'trip',$id);$digest=field_digest($fields);
  if(isset($r['legs'][$legId])){if(!hash_equals($r['legs'][$legId]['digest'],$digest))throw new RuntimeException('This leg form was already used with different details.');return $r;}
  field_revision($r,$in);if($r['archived'])throw new InvalidArgumentException('Reopen the journey first.');
  if(count($r['legs'])>=30)throw new InvalidArgumentException('Use at most 30 legs per journey.');
  $r['legs'][$legId]=$fields+['id'=>$legId,'digest'=>$digest];uasort($r['legs'],static fn($a,$b)=>[$a['start'],$a['id']]<=>[$b['start'],$b['id']]);
  $r['version']++;$r['updated']=time();comm_put(field_key($uid,'trip',$id),$r);return $r;
 });
}
function field_map(array $leg):string{
 $mode=match($leg['mode']){'road'=>'driving','rail','bus'=>'transit','walk'=>'walking','cycle'=>'bicycling',default=>null};
 if($mode===null)return '';
 return 'https://www.google.com/maps/dir/?'.http_build_query(['api'=>1,'origin'=>$leg['origin'],'destination'=>$leg['destination'],'travelmode'=>$mode],'','&',PHP_QUERY_RFC3986);
}
function field_calendar_id(int $uid,string $trip,string $leg):array {
 $nonce=substr(hash('sha256','field-calendar|'.$uid.'|'.$trip.'|'.$leg),0,32);
 return [$nonce,substr(hash('sha256',$uid.'|'.$nonce),0,32)];
}
function field_calendar_read(int $uid,array $trip,array $leg):array {
 [, $id]=field_calendar_id($uid,$trip['id'],$leg['id']);$r=comm_get('planner.item.'.$uid.'.'.$id);
 if(!$r)return [];
 if((int)($r['user']??0)!==$uid||($r['id']??null)!==$id)throw new RuntimeException('The existing calendar record cannot be verified.');
 return ['id'=>$id,'same'=>($r['start']??null)===$leg['start']&&($r['end']??null)===$leg['end']&&portfolio_record_context($r)===$trip['entity']&&empty($r['recipients']),'status'=>$r['status']??'unknown'];
}
function field_calendar_handoff(int $uid,string $id,array $in):array {
 field_confirm($in);$legId=field_nonce($in['leg']??null);
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$legId){
  $r=field_owned($uid,'trip',$id);field_revision($r,$in);$leg=$r['legs'][$legId]??null;
  if(!$leg||$r['archived'])throw new InvalidArgumentException('Choose an active journey leg.');
  if($leg['end']-$leg['start']>7*86400)throw new InvalidArgumentException('Use the programme to review shorter activities for a journey longer than seven days.');
  if($existing=field_calendar_read($uid,$r,$leg))return $existing;
  [$nonce,$plannedId]=field_calendar_id($uid,$id,$legId);
  // Explicit local plan only. UTC preserves both departure and arrival instants.
  // No recipient, provider call, booking block or invitation is inferred.
  $saved=planner_save($uid,['request_id'=>$nonce,'title'=>mb_substr(field_types()[$leg['mode']].': '.$leg['origin'].' → '.$leg['destination'],0,240),'timezone'=>'Africa/Nairobi','start'=>gmdate('Y-m-d\TH:i:s\Z',$leg['start']),'end'=>gmdate('Y-m-d\TH:i:s\Z',$leg['end']),'kind'=>'travel','entity'=>$r['entity'],'reminder_sequence'=>'inherit','reminder'=>'20','notes'=>'Private journey source: '.$id.' / '.$legId,'recipients'=>'']);
  if($saved['id']!==$plannedId)throw new RuntimeException('Programme handoff needs review.');
  return field_calendar_read($uid,$r,$leg);
 });
}
function field_archive(int $uid,string $kind,string $id,array $in):array{
 field_confirm($in);return comm_lock('field.'.$uid,function()use($uid,$kind,$id,$in){
  $r=field_owned($uid,$kind,$id);field_revision($r,$in);$r['archived']=!$r['archived'];$r['version']++;$r['updated']=time();comm_put(field_key($uid,$kind,$id),$r);return $r;
 });
}
function field_time(int $ts,string $zone):string{return (new DateTimeImmutable('@'.$ts))->setTimezone(comm_zone($zone))->format('j M Y · H:i T');}
function field_dispatch(string $path):bool {
 if(!in_array($path,['/write/travel','/write/live-studio'],true))return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'This private workspace is reserved for its owner.';return true;}
 $kind=$path==='/write/travel'?'trip':'session';$error='';$record=null;
 if(isset($_GET['id']))try{$record=field_owned($uid,$kind,field_nonce($_GET['id']));}catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';$id=$record['id']??'';
  if($action==='create')$record=field_create($uid,$kind,$_POST);
  elseif($action==='leg'&&$kind==='trip'&&$record)$record=field_leg_add($uid,$id,$_POST);
  elseif($action==='calendar'&&$kind==='trip'&&$record){field_calendar_handoff($uid,$id,$_POST);flash('success','Local programme handoff recorded. Review the existing item and any overlap. No invitation or booking change was made.');redirect(url($path.'?id='.$id));}
  elseif($action==='archive'&&$record)$record=field_archive($uid,$kind,$id,$_POST);
  else throw new InvalidArgumentException('Choose a supported private action.');
  flash('success','Private record saved. No external action was taken.');redirect(url($path.'?id='.$record['id']));
 }catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}catch(Throwable){$error='The private update could not be verified. Reload before retrying.';}}
 render_write('field_operations',['writeTitle'=>$kind==='trip'?'Travel & journeys':'Live & field studio','fieldKind'=>$kind,'fieldRecord'=>$record,'fieldRows'=>field_rows($uid,$kind),'fieldTrips'=>$kind==='session'?field_rows($uid,'trip'):[],'fieldUid'=>$uid,'fieldError'=>$error]);return true;
}
