<?php
declare(strict_types=1);
require_once __DIR__.'/portfolio.php';
require_once __DIR__.'/booking_blocks.php';
require_once __DIR__.'/travel_availability.php';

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
  $r['version']++;$r['updated']=time();if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>500000)throw new RuntimeException('This record is too large for another leg. Retain the original.');comm_put(field_key($uid,'trip',$id),$r);return $r;
 });
}
/** Retain the original revision rather than overwriting evidence or bookings. */
function field_commit_revision(int $uid,array $r,array $event):array{
 $history=$r['history']??[];
 if(!is_array($history)||count($history)>=50)throw new RuntimeException('The revision history is full. Keep this record and use a new linked plan.');
 $history[]=$event+['version'=>$r['version'],'at'=>time()];
 $r['history']=$history;$r['version']++;$r['updated']=time();
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>500000)throw new RuntimeException('This record is too large for another revision. Retain the original.');
 comm_put(field_key($uid,$r['kind'],$r['id']),$r);return $r;
}
function field_record_edit(int $uid,string $kind,string $id,array $in):array{
 field_confirm($in);
 return comm_lock('field.'.$uid,function()use($uid,$kind,$id,$in){
  $r=field_owned($uid,$kind,$id);field_revision($r,$in);
  if($r['archived'])throw new InvalidArgumentException('Reopen the record before revising it.');
  // Source organisation and linked trip remain immutable.
  $fields=['title'=>reader_text($in['title']??'','Title',200,true),'brief'=>reader_text($in['brief']??'','Brief / notes',4000)];
  if($kind==='session'){
   if(isset($in['checks'])&&!is_array($in['checks']))throw new InvalidArgumentException('Review the preparation checklist.');
   $fields+=['format'=>field_choice($in['format']??null,field_formats(),'production format'),'channel'=>field_choice($in['channel']??null,field_channels(),'destination'),'consent_note'=>reader_text($in['consent_note']??'','Consent and filming permissions',1500),'questions'=>reader_text($in['questions']??'','Interview questions / running order',4000),'checks'=>[]];
   foreach(['permission','connectivity','power','audio','backup','review']as$key)$fields['checks'][$key]=($in['checks'][$key]??null)==='1';
  }
  $before=array_intersect_key($r,$fields);if($before===$fields)return $r;
  return field_commit_revision($uid,array_replace($r,$fields),['action'=>'record_revised','before'=>$before,'reason'=>reader_text($in['reason']??'','Revision reason',500,true)]);
 });
}
function field_leg_edit(int $uid,string $id,array $in):array{
 field_confirm($in);$legId=field_nonce($in['leg']??null);$fields=field_leg_fields($in);
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$legId,$fields){
  $r=field_owned($uid,'trip',$id);field_revision($r,$in);$leg=$r['legs'][$legId]??null;
  if(!$leg||$r['archived']||!empty($leg['cancelled']))throw new InvalidArgumentException('Choose an active, non-cancelled leg.');
  $before=array_intersect_key($leg,$fields);
  if($before===$fields)return $r;
  $r['legs'][$legId]=array_replace($leg,$fields); // digest is the original creation receipt
  uasort($r['legs'],static fn($a,$b)=>[$a['start'],$a['id']]<=>[$b['start'],$b['id']]);
  return field_commit_revision($uid,$r,['action'=>'leg_revised','leg'=>$legId,'before'=>$before,'reason'=>reader_text($in['reason']??'','Revision reason',500,true)]);
 });
}
function field_leg_cancel(int $uid,string $id,array $in):array{
 field_confirm($in);$legId=field_nonce($in['leg']??null);
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$legId){
  $r=field_owned($uid,'trip',$id);field_revision($r,$in);$leg=$r['legs'][$legId]??null;
  if(!$leg||$r['archived']||!empty($leg['cancelled']))throw new InvalidArgumentException('Choose an active, non-cancelled leg.');
  $reason=reader_text($in['reason']??'','Cancellation reason',500,true);
  $r['legs'][$legId]['cancelled']=true;$r['legs'][$legId]['cancelled_at']=time();
  return field_commit_revision($uid,$r,['action'=>'leg_cancelled','leg'=>$legId,'before'=>$leg,'reason'=>$reason]);
 });
}
/** Amounts are recorded in original currency, in exact hundredths, with no FX inference. */
function field_currencies():array{return ['KES'=>'KES','USD'=>'USD','EUR'=>'EUR','GBP'=>'GBP','TZS'=>'TZS','UGX'=>'UGX','ZAR'=>'ZAR','AED'=>'AED','CHF'=>'CHF','CAD'=>'CAD','AUD'=>'AUD','NZD'=>'NZD','SGD'=>'SGD','CNY'=>'CNY','INR'=>'INR','JPY'=>'JPY','RWF'=>'RWF','ETB'=>'ETB','GHS'=>'GHS','NGN'=>'NGN','SEK'=>'SEK','NOK'=>'NOK','DKK'=>'DKK','PLN'=>'PLN','HKD'=>'HKD','KRW'=>'KRW'];}
function field_expense_categories():array{return ['transport'=>'Transport','stay'=>'Accommodation','food'=>'Meals','visa'=>'Visa / documents','insurance'=>'Insurance','equipment'=>'Equipment / data','event'=>'Event / interview','other'=>'Other'];}
function field_amount(mixed $value,string $currency):int{
 if(!is_string($value)||!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D',$value))throw new InvalidArgumentException('Enter a positive decimal amount, without separators, up to two decimal places.');
 [$whole,$decimal]=array_pad(explode('.',$value,2),2,'');
 if(in_array($currency,['JPY','KRW','RWF','UGX'],true)&&trim($decimal,'0')!=='')throw new InvalidArgumentException('Use whole units for this currency.');
 $minor=(int)$whole*100+(int)str_pad($decimal,2,'0');if($minor<1)throw new InvalidArgumentException('Enter a positive amount.');return $minor;
}
function field_money(int $minor,string $currency):string{return $currency.' '.number_format(intdiv($minor,100),0,'.',',').(in_array($currency,['JPY','KRW','RWF','UGX'],true)?'':'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT));}
function field_expense_add(int $uid,string $id,array $in):array{
 field_confirm($in);$nonce=field_nonce($in['request_id']??null);$expense=substr(hash('sha256','field-expense|'.$uid.'|'.$id.'|'.$nonce),0,32);
 $currency=field_choice($in['currency']??null,field_currencies(),'currency');
 $fields=['currency'=>$currency,'minor'=>field_amount($in['amount']??null,$currency),'category'=>field_choice($in['category']??null,field_expense_categories(),'expense category'),'state'=>field_choice($in['state']??null,['estimate'=>'Estimate','recorded'=>'Owner-recorded cost'],'expense state'),'description'=>reader_text($in['description']??'','Expense description',240,true),'date'=>comm_date($in['date']??null),'evidence'=>reader_text($in['evidence']??'','Expense evidence',500,($in['state']??null)==='recorded')];
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$expense,$fields){
  $r=field_owned($uid,'trip',$id);$digest=field_digest($fields);$rows=$r['expenses']??[];
  if(isset($rows[$expense])){if(!hash_equals($rows[$expense]['digest'],$digest))throw new RuntimeException('This expense form was already used with other details.');return $r;}
  field_revision($r,$in);if($r['archived'])throw new InvalidArgumentException('Reopen the journey before recording expenses.');
  if(count($rows)>=80)throw new InvalidArgumentException('Use at most 80 retained expense entries per journey.');
  $rows[$expense]=$fields+['id'=>$expense,'digest'=>$digest,'void'=>false];$r['expenses']=$rows;
  $r['version']++;$r['updated']=time();if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>500000)throw new RuntimeException('This record is too large for another expense. Retain the original.');comm_put(field_key($uid,'trip',$id),$r);return $r;
 });
}
function field_expense_void(int $uid,string $id,array $in):array{
 field_confirm($in);$expense=field_nonce($in['expense']??null);
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$expense){
  $r=field_owned($uid,'trip',$id);field_revision($r,$in);
  $row=$r['expenses'][$expense]??null;if(!$row||!empty($row['void'])||$r['archived'])throw new InvalidArgumentException('Choose an active expense entry.');
  $r['expenses'][$expense]['void']=true;
  return field_commit_revision($uid,$r,['action'=>'expense_voided','expense'=>$expense,'before'=>$row,'reason'=>reader_text($in['reason']??'','Correction reason',500,true)]);
 });
}
function field_expense_totals(array $r):array{
 $totals=[];foreach($r['expenses']??[]as$row){if(!empty($row['void']))continue;$c=$row['currency'];$totals[$c]??=['estimate'=>0,'recorded'=>0];$totals[$c][$row['state']]+=$row['minor'];}ksort($totals);return $totals;
}
function field_session_schedule(int $uid,string $id,array $in):array{
 field_confirm($in);$zone=comm_zone($in['timezone']??null)->getName();$start=booking_block_time($in['start']??null,$zone);$end=booking_block_time($in['end']??null,$zone);
 if($end<=$start||$end-$start>86400)throw new InvalidArgumentException('A production session must end after it starts and last no more than 24 hours.');
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$zone,$start,$end){
  $r=field_owned($uid,'session',$id);field_revision($r,$in);if($r['archived'])throw new InvalidArgumentException('Reopen the brief before scheduling.');
  $prior=$r['schedule']??null;$next=['start'=>$start,'end'=>$end,'timezone'=>$zone];if($prior===$next)return $r;
  $r['schedule']=$next;
  return field_commit_revision($uid,$r,['action'=>'production_schedule','before'=>$prior,'reason'=>reader_text($in['reason']??'','Schedule reason',500,true)]);
 });
}
function field_session_title(array $r):string{return mb_substr('Production: '.$r['title'],0,240);}
function field_session_calendar_read(int $uid,array $r):array{
 [, $id]=field_calendar_id($uid,$r['id'],'session');$item=comm_get('planner.item.'.$uid.'.'.$id);
 if(!$item)return [];if((int)($item['user']??0)!==$uid||($item['id']??null)!==$id)throw new RuntimeException('The existing programme record cannot be verified.');
 $s=$r['schedule']??[];
 return ['id'=>$id,'same'=>($item['start']??null)===($s['start']??null)&&($item['end']??null)===($s['end']??null)&&($item['title']??null)===field_session_title($r)&&portfolio_record_context($item)===$r['entity']&&empty($item['recipients']),'status'=>$item['status']??'unknown','start'=>$item['start']??null];
}
function field_session_calendar(int $uid,string $id,array $in):array{
 field_confirm($in);return comm_lock('field.'.$uid,function()use($uid,$id,$in){
  $r=field_owned($uid,'session',$id);field_revision($r,$in);$s=$r['schedule']??null;
  if(!$s||$r['archived'])throw new InvalidArgumentException('Choose a current scheduled production brief.');
  if($existing=field_session_calendar_read($uid,$r))return $existing;
  [$nonce,$plannedId]=field_calendar_id($uid,$id,'session');
  $saved=planner_save($uid,['request_id'=>$nonce,'title'=>field_session_title($r),'timezone'=>$s['timezone'],'start'=>gmdate('Y-m-d\TH:i:s\Z',$s['start']),'end'=>gmdate('Y-m-d\TH:i:s\Z',$s['end']),'kind'=>'task','entity'=>$r['entity'],'reminder_sequence'=>'inherit','reminder'=>'20','notes'=>'Private production source: '.$id,'recipients'=>'']);
  if($saved['id']!==$plannedId)throw new RuntimeException('Programme handoff needs review.');
  return field_session_calendar_read($uid,$r);
 });
}
function field_map(array $leg):string{
 if(!empty($leg['cancelled']))return '';
 $mode=match($leg['mode']){'road'=>'driving','rail','bus'=>'transit','walk'=>'walking','cycle'=>'bicycling',default=>null};
 if($mode===null)return '';
 return 'https://www.google.com/maps/dir/?'.http_build_query(['api'=>1,'origin'=>$leg['origin'],'destination'=>$leg['destination'],'travelmode'=>$mode],'','&',PHP_QUERY_RFC3986);
}
function field_calendar_id(int $uid,string $trip,string $leg):array {
 $nonce=substr(hash('sha256','field-calendar|'.$uid.'|'.$trip.'|'.$leg),0,32);
 return [$nonce,substr(hash('sha256',$uid.'|'.$nonce),0,32)];
}
function field_leg_title(array $leg):string{return mb_substr(field_types()[$leg['mode']].': '.$leg['origin'].' → '.$leg['destination'],0,240);}
function field_calendar_read(int $uid,array $trip,array $leg):array {
 [, $id]=field_calendar_id($uid,$trip['id'],$leg['id']);$r=comm_get('planner.item.'.$uid.'.'.$id);
 if(!$r)return [];
 if((int)($r['user']??0)!==$uid||($r['id']??null)!==$id)throw new RuntimeException('The existing calendar record cannot be verified.');
 return ['id'=>$id,'same'=>empty($leg['cancelled'])&&($r['title']??null)===field_leg_title($leg)&&($r['start']??null)===$leg['start']&&($r['end']??null)===$leg['end']&&portfolio_record_context($r)===$trip['entity']&&empty($r['recipients']),'status'=>$r['status']??'unknown','start'=>$r['start']??null];
}
function field_calendar_handoff(int $uid,string $id,array $in):array {
 field_confirm($in);$legId=field_nonce($in['leg']??null);
 return comm_lock('field.'.$uid,function()use($uid,$id,$in,$legId){
  $r=field_owned($uid,'trip',$id);field_revision($r,$in);$leg=$r['legs'][$legId]??null;
  if(!$leg||$r['archived']||!empty($leg['cancelled']))throw new InvalidArgumentException('Choose an active journey leg.');
  if($leg['end']-$leg['start']>7*86400)throw new InvalidArgumentException('Use the programme to review shorter activities for a journey longer than seven days.');
  if($existing=field_calendar_read($uid,$r,$leg))return $existing;
  [$nonce,$plannedId]=field_calendar_id($uid,$id,$legId);
  // Explicit local plan only. UTC preserves both departure and arrival instants.
  // No recipient, provider call, booking block or invitation is inferred.
  $saved=planner_save($uid,['request_id'=>$nonce,'title'=>field_leg_title($leg),'timezone'=>$leg['from_zone'],'start'=>gmdate('Y-m-d\TH:i:s\Z',$leg['start']),'end'=>gmdate('Y-m-d\TH:i:s\Z',$leg['end']),'kind'=>'travel','entity'=>$r['entity'],'reminder_sequence'=>'inherit','reminder'=>'20','notes'=>'Private journey source: '.$id.' / '.$legId,'recipients'=>'']);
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
/** Export the saved local plan without contacts, provider calls or reservations. */
function field_document_lines(array $r):array{
 $isTrip=$r['kind']==='trip';
 $lines=[['heading',$r['title']],['meta',portfolio_label($r).' | Revision '.$r['version'].' | '.($r['archived']?'Archived':'Active local record')],['body',$r['brief']]];
 if($isTrip){
  $lines[]=['heading','Itinerary'];
  foreach($r['legs']as$leg){$lines[]=['heading',field_types()[$leg['mode']].': '.$leg['origin'].' → '.$leg['destination']];
   $lines[]=['body',field_time($leg['start'],$leg['from_zone']).' ('.$leg['from_zone'].') → '.field_time($leg['end'],$leg['to_zone']).' ('.$leg['to_zone'].')'."\n".(!empty($leg['cancelled'])?'Cancelled locally; operator cancellation not verified':($leg['state']==='operator_confirmed'?'Owner checked with operator':'Planned; not verified'))."\n".trim($leg['operator'].' '.$leg['service'])."\n".$leg['evidence']];
  }
  if(!$r['legs'])$lines[]=['body','No itinerary legs recorded.'];
  $lines[]=['heading','Expenses and estimates'];
  foreach(field_expense_totals($r)as$c=>$total)$lines[]=['body',field_money($total['estimate'],$c).' estimated | '.field_money($total['recorded'],$c).' owner-recorded'];
  foreach($r['expenses']??[]as$row)$lines[]=['body',$row['date'].' | '.$row['description'].' | '.field_money($row['minor'],$row['currency']).' | '.(!empty($row['void'])?'Voided; excluded from totals':($row['state']==='estimate'?'Estimate':'Owner-recorded cost'))."\n".$row['evidence']];
  $lines[]=['meta','Original currencies are separate. This report does not establish settlement or reservation status.'];
 }else{
  $lines[]=['meta',field_formats()[$r['format']].' | Intended destination: '.field_channels()[$r['channel']]];
  if($s=$r['schedule']??null)$lines[]=['body','Private schedule: '.field_time($s['start'],$s['timezone']).' → '.field_time($s['end'],$s['timezone']).' ('.$s['timezone'].')'];
  $lines[]=['heading','Interview questions / running order'];$lines[]=['body',$r['questions']];
  $lines[]=['heading','Private preparation and permissions'];$lines[]=['body',$r['consent_note']];
  foreach(['permission'=>'Permissions','connectivity'=>'Connectivity','power'=>'Power and storage','audio'=>'Audio and camera','backup'=>'Local backup','review'=>'Audience and publication review']as$key=>$label)$lines[]=['body',$label.': '.(!empty($r['checks'][$key])?'Owner marked reviewed':'Outstanding')];
  $lines[]=['meta','Private production plan only; not a confirmed event or broadcast.'];
 }
 return $lines;
}
function field_dispatch(string $path):bool {
 if(!in_array($path,['/write/travel','/write/live-studio','/write/travel/output','/write/live-studio/output'],true))return false;
 $output=str_ends_with($path,'/output');if($output)$path=substr($path,0,-7);
 require_auth();private_response_headers();journeys_method($output?['GET','HEAD']:['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'This private workspace is reserved for its owner.';return true;}
 $kind=$path==='/write/travel'?'trip':'session';$error='';$record=null;
 if(isset($_GET['id']))try{$record=field_owned($uid,$kind,field_nonce($_GET['id']));}catch(Throwable){not_found();return true;}
 if($output){
  try{$format=$_GET['format']??null;$version=$_GET['version']??null;
   if(!$record||!is_string($format)||!is_string($version)||$version!==(string)$record['version'])throw new InvalidArgumentException('Reload the current record.');
   if($format==='pdf'&&!journeys_rate_limit('private-native-pdf',(string)$uid,30,3600))throw new RuntimeException('PDF export limit reached.');
   $label=$kind==='trip'?'Private travel itinerary':'Private production brief';
   wn_document_serve(wn_document_output(field_document_lines($record),$label,'Local planning record — not independently verified',$format),$kind==='trip'?'travel-itinerary':'production-brief');
  }catch(Throwable){http_response_code(409);header('Content-Type: text/plain; charset=UTF-8');echo 'The requested current planning document is unavailable.';}return true;
 }
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';$id=$record['id']??'';
  if($action==='create')$record=field_create($uid,$kind,$_POST);
  elseif($action==='leg'&&$kind==='trip'&&$record)$record=field_leg_add($uid,$id,$_POST);
  elseif(in_array($action,['block-leg','remove-block','replace-block'],true)&&$kind==='trip'&&$record){
   try{field_leg_block_save($uid,$id,$_POST);}
   catch(InvalidArgumentException $e){throw $e;}
   catch(Throwable){throw new RuntimeException('Availability could not be verified. Reload your journey and review the saved blocks.');}
   $message=match($action){
    'remove-block'=>'Booking block removed. The previous interval may be available again.',
    'replace-block'=>'Booking block updated to match the journey.',
    default=>'Time blocked for website bookings.'
   };
   flash('success',$message.' Existing reservations and calendars are unchanged.');
   redirect(url($path.'?id='.$id));
  }
  elseif($action==='calendar'&&$kind==='trip'&&$record){field_calendar_handoff($uid,$id,$_POST);flash('success','Local programme handoff recorded. Review the existing item and any overlap. No invitation or booking change was made.');redirect(url($path.'?id='.$id));}
  elseif($action==='revise'&&$record)$record=field_record_edit($uid,$kind,$id,$_POST);
  elseif($action==='revise-leg'&&$kind==='trip'&&$record)$record=field_leg_edit($uid,$id,$_POST);
  elseif($action==='cancel-leg'&&$kind==='trip'&&$record)$record=field_leg_cancel($uid,$id,$_POST);
  elseif($action==='expense'&&$kind==='trip'&&$record)$record=field_expense_add($uid,$id,$_POST);
  elseif($action==='void-expense'&&$kind==='trip'&&$record)$record=field_expense_void($uid,$id,$_POST);
  elseif($action==='schedule'&&$kind==='session'&&$record)$record=field_session_schedule($uid,$id,$_POST);
  elseif($action==='session-calendar'&&$kind==='session'&&$record){field_session_calendar($uid,$id,$_POST);flash('success','Private production programme item retained. No broadcast, calendar invitation or external event was created.');redirect(url($path.'?id='.$id));}
  elseif($action==='archive'&&$record)$record=field_archive($uid,$kind,$id,$_POST);
  else throw new InvalidArgumentException('Choose a supported private action.');
  flash('success','Private record saved. No external action was taken.');redirect(url($path.'?id='.$record['id']));
 }catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}catch(Throwable){$error='The private update could not be verified. Reload before retrying.';}}
 render_write('field_operations',['writeTitle'=>$kind==='trip'?'Travel & journeys':'Live & field studio','fieldKind'=>$kind,'fieldRecord'=>$record,'fieldRows'=>field_rows($uid,$kind),'fieldTrips'=>$kind==='session'?field_rows($uid,'trip'):[],'fieldUid'=>$uid,'fieldError'=>$error]);return true;
}
