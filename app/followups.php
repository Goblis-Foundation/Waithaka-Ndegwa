<?php
declare(strict_types=1);
require_once __DIR__.'/followup_sources.php';
require_once __DIR__.'/executive_projects.php';
require_once __DIR__.'/followup_operations.php';
require_once __DIR__.'/agreements.php';
require_once __DIR__.'/document_library.php';
require_once __DIR__.'/action_inbox.php';

/** Owner-private commitment register. Reviewed obligations are retained independently
 * of mutable source notes. No model, email, calendar, provider or institution write.
 * Dates retain their captured timezone; elapsed time is not evidence of completion. */
function followup_id(mixed $v):string {
 if(!is_string($v)||!preg_match('/^[a-f0-9]{32}$/D',$v))throw new InvalidArgumentException('Choose a saved follow-up.');return $v;
}
function followup_key(int $uid,string $id):string {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');return 'followup.commitment.'.$uid.'.'.followup_id($id);
}
function followup_owned(int $uid,string $id):array {
 $r=comm_get(followup_key($uid,$id));if(!$r||(int)($r['user']??0)!==$uid)throw new InvalidArgumentException('Follow-up unavailable.');return $r;
}
function followup_rows(int $uid):array {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 return array_values(array_filter(comm_records('followup.commitment.'.$uid,5000),static fn($r)=>(int)($r['user']??0)===$uid));
}
function followup_capacity(int $uid,int $additional):void {
 $q=db()->prepare('SELECT COUNT(*) FROM settings WHERE setting_key LIKE ?');$q->execute(['communication.followup.commitment.'.$uid.'.%']);
 if((int)$q->fetchColumn()+$additional>5000)throw new RuntimeException('Commitment capacity reached. Review existing records before adding new obligations.');
}
function followup_action_digest(array $a):string {
 return hash('sha256',json_encode([$a['id'],$a['title'],$a['classification'],$a['owner'],$a['due'],$a['evidence']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function followup_meeting_id(string $note,array $a):string {
 return substr(hash('sha256','agreed-meeting-action|'.followup_id($note).'|'.followup_action_digest($a)),0,32);
}
function followup_timezone(int $uid):string {
 return comm_zone(comm_get('planner.preferences.'.$uid,['timezone'=>'Africa/Nairobi'])['timezone']??'Africa/Nairobi')->getName();
}
/** Called within the same database transaction as the reviewed meeting write.
 * A review and its durable obligations succeed or fail together. Reconciliation
 * also captures pre-existing reviewed records, including those with stale notes.
 * Changed or removed actions NEVER close an older commitment. */
function followup_capture_review(int $uid,array $review,?array $note):int {
 if(($review['state']??'')!=='reviewed'||(int)($review['owner']??0)!==$uid)return 0;
 $noteId=followup_id($review['note_id']??null);
 if($note!==null&&((int)($note['user']??0)!==$uid||($note['id']??'')!==$noteId))throw new RuntimeException('Meeting source ownership mismatch.');
 $current=$note!==null&&meeting_current($review,$note);
 $entity=isset($review['entity'])?portfolio_record_context($review):($current?portfolio_record_context($note):'unassigned');
 $zone=isset($review['commitment_timezone'])?comm_zone($review['commitment_timezone'])->getName():followup_timezone($uid);
 $new=[];
 foreach($review['actions']??[]as$a){
  if(($a['classification']??'')!=='agreed')continue;
  $id=followup_meeting_id($noteId,$a);$key=followup_key($uid,$id);$prior=comm_get($key);
  if($prior){if((int)($prior['user']??0)!==$uid)throw new RuntimeException('Commitment ownership mismatch.');continue;}
  $due=$a['due']===''?'':comm_date($a['due']);
  $new[$key]=['id'=>$id,'user'=>$uid,'kind'=>'meeting','title'=>$a['title'],'responsible'=>$a['owner'],'due'=>$due,'timezone'=>$zone,'entity'=>$entity,'state'=>'open','version'=>1,'created'=>(int)($review['reviewed_at']??time()),'updated'=>time(),'source'=>['note'=>$noteId,'action'=>$a['id'],'digest'=>followup_action_digest($a),'source_digest'=>$review['source_digest'],'revision'=>(int)$review['revision'],'evidence'=>$a['evidence'],'meeting_title'=>$current?$note['title']:'','meeting_date'=>$current?$note['date']:''],'history'=>[['state'=>'open','at'=>time(),'reason'=>'Captured from reviewed agreed action']]];
 }
 if($new){followup_capacity($uid,count($new));foreach($new as$key=>$r)comm_put($key,$r);}
 return count($new);
}
function followup_atomic(callable $work):mixed {
 if(db()->inTransaction())return $work();
 db()->beginTransaction();try{$result=$work();db()->commit();return $result;}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function followup_store_review(int $uid,array $note,array $record,string $key,array $prior=[]):void {
 if(($record['state']??'')!=='reviewed'&&($prior['state']??'')!=='reviewed'){comm_put($key,$record);return;}
 comm_lock('followup.'.$uid,function()use($uid,$note,$record,$key,$prior){
  followup_atomic(function()use($uid,$note,$record,$key,$prior){followup_capture_review($uid,$prior,$note);followup_capture_review($uid,$record,$note);comm_put($key,$record);});
 });
}
/** Reconcile old records, never regenerate an already retained action.
 * Serialize with meeting review writes; all source reads are local. */
function followup_reconcile(int $uid):int {
 return comm_lock('followup.'.$uid,function()use($uid){
  $notes=[];foreach(comm_records('notes.'.$uid,2000)as$n)if((int)($n['user']??0)===$uid)$notes[$n['id']]=$n;
  $records=comm_records('meeting.workbench.'.$uid,2000);
  return followup_atomic(function()use($uid,$notes,$records){
   $count=0;foreach($records as$r)if((int)($r['owner']??0)===$uid&&($r['state']??'')==='reviewed')$count+=followup_capture_review($uid,$r,$notes[$r['note_id']]??null);
   return $count;
  });
 });
}
function followup_manual(int $uid,array $in):array {
 $request=followup_id($in['request_id']??null);$id=substr(hash('sha256','manual-commitment|'.$uid.'|'.$request),0,32);
 $title=reader_text($in['title']??'','Commitment',240,true);$responsible=reader_text($in['responsible']??'','Responsible person',180);
 $due=$in['due']??'';if($due!=='')$due=comm_date($due);$entity=portfolio_context($in['entity']??null);$zone=comm_zone($in['timezone']??followup_timezone($uid))->getName();
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm adding this private commitment.');
 return comm_lock('followup.'.$uid,function()use($uid,$id,$title,$responsible,$due,$entity,$zone){
  $key=followup_key($uid,$id);$prior=comm_get($key);if($prior){
   if((int)($prior['user']??0)!==$uid||[$prior['title'],$prior['responsible'],$prior['due'],$prior['entity'],$prior['timezone']]!==[$title,$responsible,$due,$entity,$zone])throw new RuntimeException('This form was already used. Reload before creating another commitment.');return $prior;
  }
  followup_capacity($uid,1);$r=['id'=>$id,'user'=>$uid,'kind'=>'manual','title'=>$title,'responsible'=>$responsible,'due'=>$due,'timezone'=>$zone,'entity'=>$entity,'state'=>'open','version'=>1,'created'=>time(),'updated'=>time(),'source'=>null,'history'=>[['state'=>'open','at'=>time(),'reason'=>'Explicitly recorded commitment']]];
  comm_put($key,$r);return $r;
 });
}
function followup_change(int $uid,array $in):array {
 $id=followup_id($in['id']??null);$action=$in['state']??'';$reason=reader_text($in['reason']??'','Decision or completion evidence',1000,true);
 if(!in_array($action,['open','completed','superseded','cancelled'],true)||($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm an explicit follow-up decision.');
 return comm_lock('followup.'.$uid,function()use($uid,$in,$id,$action,$reason){
  $r=followup_owned($uid,$id);if((string)$r['version']!==(string)($in['version']??''))throw new RuntimeException('This commitment changed. Reload before recording a decision.');
  if($r['state']===$action)return $r;if(($r['state']==='open')===($action==='open'))throw new InvalidArgumentException('Reopen the commitment before recording a different disposition.');
  if(count($r['history']??[])>=100)throw new RuntimeException('Decision history limit reached. Retain this record and create a separate commitment if necessary.');
  $r['state']=$action;$r['version']++;$r['updated']=time();$r['history'][]=['state'=>$action,'at'=>time(),'reason'=>$reason];comm_put(followup_key($uid,$id),$r);return $r;
 });
}
function followup_deadline(array $r,int $now):string {
 if($r['due']==='')return 'undated';$tz=comm_zone($r['timezone']);$day=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->format('Y-m-d');$soon=(new DateTimeImmutable($day.' 00:00:00',$tz))->modify('+3 days')->format('Y-m-d');
 if($r['due']<$day)return 'overdue';if($r['due']===$day)return 'today';return $r['due']<=$soon?'soon':'later';
}
function followup_source_state(array $r,array $notes,array $reviews):string {
 if(isset($r['agreement_source']))return agreement_commitment_state($r);
 if(isset($r['actionplan_source']))return actionplan_commitment_state($r);
 if($r['kind']==='manual')return 'manual';$s=$r['source'];$note=$notes[$s['note']]??null;$review=$reviews[$s['note']]??null;
 if(!$note||!$review)return 'source unavailable';
 if(($review['state']??'')!=='reviewed'||!meeting_current($review,$note))return 'source changed';
 foreach($review['actions']??[]as$a)if(($a['classification']??'')==='agreed'&&$a['id']===$s['action']&&hash_equals($s['digest'],followup_action_digest($a)))return portfolio_record_context($r)===portfolio_record_context($note)?'current':'organisation changed';
 return 'action changed or removed';
}
function followup_rank(array $r):int {
 if($r['state']!=='open')return 6;
 return ['overdue'=>0,'today'=>1,'soon'=>2,'undated'=>4,'later'=>5][$r['deadline']]??5;
}
/** Read-only consolidated exception view. No provider refresh on page load.
 * Errors and incomplete coverage are distinct from an empty queue. */
function followup_snapshot(int $uid,int $now,string $selected='all'):array {
 $selected=portfolio_select($selected);$errors=[];$rows=[];$notes=[];$reviews=[];$program=[];$exceptions=[];$critical=0;
 try{$rows=followup_rows($uid);}catch(Throwable){$errors[]='Commitment records unavailable.';}
 try{foreach(comm_records('notes.'.$uid,2000)as$n)if((int)($n['user']??0)===$uid)$notes[$n['id']]=$n;}catch(Throwable){$errors[]='Meeting notes unavailable.';}
 try{foreach(comm_records('meeting.workbench.'.$uid,2000)as$r)if((int)($r['owner']??0)===$uid)$reviews[$r['note_id']]=$r;}catch(Throwable){$errors[]='Meeting reviews unavailable.';}
 try{foreach(planner_rows($uid)as$p)if((int)($p['user']??0)===$uid)$program[$p['id']]=$p;}catch(Throwable){$errors[]='Program activities unavailable.';}
 $counts=['open'=>0,'overdue'=>0,'today'=>0,'soon'=>0,'undated'=>0,'closed'=>0,'source_changed'=>0];$visible=[];$linkedPlans=[];foreach($program as$p)if(isset($p['commitment_source']['id']))$linkedPlans[$p['commitment_source']['id']]=$p;
 foreach($rows as$r){
  if(!portfolio_match($r,$selected))continue;$r['deadline']=followup_deadline($r,$now);$r['source_state']=followup_source_state($r,$notes,$reviews);$r['plan']=null;
  if(isset($linkedPlans[$r['id']]))$r['plan']=$linkedPlans[$r['id']];
  elseif($r['kind']==='meeting'){
   $s=$r['source'];$planId=substr(hash('sha256',$uid.'|'.meeting_plan_request($s['note'],$s['action'])),0,32);
   if(isset($program[$planId]))$r['plan']=$program[$planId];
  }
  if($r['state']==='open'){
   $counts['open']++;if(isset($counts[$r['deadline']]))$counts[$r['deadline']]++;
   $changed=!in_array($r['source_state'],['current','manual'],true);if($changed)$counts['source_changed']++;
   if($changed||in_array($r['deadline'],['overdue','today','soon'],true))$critical++;
   if($r['plan']){$planEnd=(new DateTimeImmutable('@'.$r['plan']['end']))->setTimezone(comm_zone($r['timezone']))->format('Y-m-d');if($r['due']!==''&&$planEnd>$r['due'])$exceptions[]=['kind'=>'commitment schedule','title'=>$r['title'],'entity'=>$r['entity'],'reason'=>'Linked activity ends after the retained commitment deadline. Review the existing schedule.','url'=>'/write/followups?id='.$r['id'],'critical'=>true];}
  }else $counts['closed']++;
  $visible[]=$r;
 }
 // Historical reviews are visible immediately, even before the first durable
 // backfill succeeds. They are not silently counted as persisted commitments.
 $retained=[];foreach($rows as$r)$retained[$r['id']]=true;
 foreach($reviews as$r){
  $n=$notes[$r['note_id']]??null;$entity=$n?portfolio_record_context($n):'unassigned';if($selected!=='all'&&$selected!==$entity)continue;
  $href='/write/notes/meeting?id='.$r['note_id'];
  if(!$n||!meeting_current($r,$n)||($r['state']??'')!=='reviewed')$exceptions[]=['kind'=>'meeting review','title'=>$n['title']??'Meeting source unavailable','entity'=>$entity,'reason'=>'Review draft or changed source','url'=>$href,'critical'=>false];
  if(($r['state']??'')==='reviewed')foreach($r['actions']??[]as$a){
   if(($a['classification']??'')==='agreed'&&!isset($retained[followup_meeting_id($r['note_id'],$a)]))$exceptions[]=['kind'=>'uncaptured commitment','title'=>$a['title'],'entity'=>$entity,'reason'=>'Reviewed action needs durable reconciliation','url'=>$href,'critical'=>true];
   elseif(($a['classification']??'')==='proposed'&&$n&&meeting_current($r,$n))$exceptions[]=['kind'=>'proposed action','title'=>$a['title'],'entity'=>$entity,'reason'=>'Proposal, not an agreed obligation; decide in the source meeting','url'=>$href,'critical'=>false];
  }
 }
 foreach($notes as$n)if(isset($n['meeting_source'])&&!isset($reviews[$n['id']])&&portfolio_match($n,$selected))$exceptions[]=['kind'=>'meeting preparation','title'=>$n['title'],'entity'=>portfolio_record_context($n),'reason'=>'Retained meeting source has no reviewed minutes yet','url'=>'/write/notes/meeting?id='.$n['id'],'critical'=>false];
 foreach($program as$p)if(portfolio_match($p,$selected)&&!in_array($p['status']??'',['cancelled','completed'],true)&&($p['end']??PHP_INT_MAX)<=$now){
  $date=(new DateTimeImmutable('@'.$p['start']))->setTimezone(comm_zone($p['timezone']))->format('Y-m-d');
  $exceptions[]=['kind'=>'unfinished activity','title'=>$p['title'],'entity'=>portfolio_record_context($p),'reason'=>'Scheduled end has passed; completion is not established','url'=>'/write/program?date='.$date.'&edit='.$p['id'],'critical'=>true];
 }
 try{foreach(docbox_records($uid)as$d)if(portfolio_match($d,$selected)&&empty($d['archived'])&&($d['state']??'')!=='reviewed')$exceptions[]=['kind'=>'document review','title'=>$d['title'],'entity'=>portfolio_record_context($d),'reason'=>'Stored source or draft awaiting interpretation/review','url'=>'/write/documents?id='.$d['id'],'critical'=>false];}catch(Throwable){$errors[]='Document inbox unavailable.';}
 try{foreach(comm_records('planner.export.'.$uid,5000)as$r)if((int)($r['owner']??0)===$uid&&portfolio_match($r,$selected)&&in_array($r['state']??'',['attempting','unconfirmed','needs_review'],true))$exceptions[]=['kind'=>'calendar reconciliation','title'=>$r['title'],'entity'=>portfolio_record_context($r),'reason'=>'Original calendar outcome needs review; do not blindly retry','url'=>'/write/program/calendar?id='.$r['item'],'critical'=>true];}catch(Throwable){$errors[]='Calendar export records unavailable.';}
 $cfg=[];try{$cfg=comm_config();}catch(Throwable){$errors[]='Booking configuration unavailable.';}
 if((int)($cfg['owner']??0)===$uid&&$selected==='all'){
  try{foreach(comm_records('booking')as$b)if(in_array($b['status']??'',['requested','creating','rescheduling','cancelling','review'],true))$exceptions[]=['kind'=>'booking decision','title'=>'Booking '.$b['status'],'entity'=>'unassigned','reason'=>'Review exact request or uncertain provider outcome','url'=>'/write/booking-review?id='.$b['id'],'critical'=>true];}catch(Throwable){$errors[]='Booking records unavailable.';}
  try{$snapshot=comm_get('planner.calendar.'.$uid);if(($snapshot['observed']??0)<$now-900||!empty($snapshot['errors'])||!empty($snapshot['truncated']))$exceptions[]=['kind'=>'calendar freshness','title'=>'Calendar coverage incomplete or stale','entity'=>'unassigned','reason'=>'Refresh selected sources; no assumption of complete availability','url'=>'/write/program','critical'=>true];}catch(Throwable){$errors[]='Calendar freshness unavailable.';}
 }
 try{$extra=followup_extra_sources($uid,$selected,$now);array_push($exceptions,...$extra['rows']);array_push($errors,...$extra['errors']);}catch(Throwable){$errors[]='Additional source coverage unavailable.';}
 try{array_push($exceptions,...execproj_exceptions($uid,$now,$selected,array_column($rows,null,'id'),$program));}catch(Throwable){$errors[]='Project and milestone coverage unavailable.';}
 try{array_push($exceptions,...agreement_exceptions($uid,$now,$selected));}catch(Throwable){$errors[]='Agreement deadline and source coverage unavailable.';}
 try{array_push($exceptions,...doclib_exceptions($uid,$now,$selected));}catch(Throwable){$errors[]='Document retention review coverage unavailable.';}
 try{array_push($exceptions,...actionplan_exceptions($uid,$now,$selected));}catch(Throwable){$errors[]='Reviewed action inbox coverage unavailable.';}
 try{$ops=followup_operational_sources($uid,$selected,$now);array_push($exceptions,...$ops['rows']);array_push($errors,...$ops['errors']);}catch(Throwable){$errors[]='Publishing and financial exception coverage unavailable.';}
 try{array_push($exceptions,...recurrence_exceptions($uid,$now,$selected,$program));}catch(Throwable){$errors[]='Recurring activity coverage unavailable.';}
 try{array_push($exceptions,...planner_notice_exceptions($uid,$now,$selected,$program));}catch(Throwable){$errors[]='Programme correspondence review coverage unavailable.';}
 if(function_exists('gcs_local_exceptions'))try{array_push($exceptions,...gcs_local_exceptions($uid,$now,$selected));}catch(Throwable){$errors[]='Selected Google recovery coverage unavailable.';}
 if(function_exists('msdelta_exceptions'))try{array_push($exceptions,...msdelta_exceptions($uid,$now,$selected));}catch(Throwable){$errors[]='Selected Outlook recovery coverage unavailable.';}
 foreach($exceptions as$e)if($e['critical'])$critical++;
 usort($visible,static fn($a,$b)=>[followup_rank($a),$a['due']?:'9999-12-31',$a['created'],$a['id']]<=>[followup_rank($b),$b['due']?:'9999-12-31',$b['created'],$b['id']]);
 usort($exceptions,static fn($a,$b)=>[!$a['critical'],$a['due_sort']??PHP_INT_MAX,$a['kind'],$a['title'],$a['url']]<=>[!$b['critical'],$b['due_sort']??PHP_INT_MAX,$b['kind'],$b['title'],$b['url']]);
 return ['rows'=>$visible,'counts'=>$counts,'exceptions'=>$exceptions,'critical'=>$critical,'errors'=>$errors,'observed'=>$now];
}
function followup_preferences(int $uid):array {
 return comm_get('followup.preferences.'.$uid,['enabled'=>false,'hour'=>'07:00']);
}
function followup_set_preferences(int $uid,array $in):void {
 if((int)(comm_config()['owner']??0)!==$uid||$uid<1)throw new RuntimeException('Only the owner can configure the worker briefing.');
 $hour=$in['hour']??'';if(!is_string($hour)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$hour))throw new InvalidArgumentException('Choose a valid briefing time.');
 comm_put('followup.preferences.'.$uid,['enabled'=>($in['enabled']??'')==='1','hour'=>$hour]);
}
function followup_daily_key(int $uid,string $day):string {return 'followup.briefing.'.$uid.'.'.comm_date($day);}
function followup_worker(int $uid,int $now,callable $push):void {
 if($uid<1||(int)(comm_config()['owner']??0)!==$uid)return;
 $key='followup.worker.'.$uid;$prior=comm_get($key);
 if(($prior['attempted']??0)>$now-900)return;
 comm_put($key,['attempted'=>$now,'state'=>'running','heartbeat'=>$prior['heartbeat']??null]);
 try{
  followup_reconcile($uid);$view=followup_snapshot($uid,$now);$p=followup_preferences($uid);
  $briefState='disabled';$zone=comm_zone(followup_timezone($uid));$local=(new DateTimeImmutable('@'.$now))->setTimezone($zone);$day=$local->format('Y-m-d');$briefKey=followup_daily_key($uid,$day);
  $notify=comm_get('preferences.'.$uid,comm_preferences([]));
  if(!empty($p['enabled'])){
   $briefState='not due';
   if($local->format('H:i')>=$p['hour']){
    $previous=comm_get($briefKey);
    if($previous)$briefState=$previous['state'];
    elseif(empty($notify['enabled'])||!in_array('planner',$notify['categories']??[],true))$briefState='device notifications disabled';
    elseif(comm_quiet($notify,$now))$briefState='quiet hours';
    elseif($view['critical']===0&&!$view['errors'])$briefState='no urgent items';
    else{
     $devices=array_values(array_filter(comm_user_devices($uid),static fn($d)=>!empty($d['enabled'])));
     if(!$devices)$briefState='no registered device';
     else{
      // A receipt precedes all sends; after interruption never replay an ambiguous signal.
      $receipt=['day'=>$day,'at'=>$now,'state'=>'attempting','critical'=>$view['critical'],'incomplete'=>!empty($view['errors']),'devices'=>[]];
      comm_put($briefKey,$receipt);comm_event('planner','followups-daily');
      foreach($devices as$d){
       $receipt['devices'][$d['id']]='attempting';comm_put($briefKey,$receipt);
       try{$status=$push($d);$receipt['devices'][$d['id']]=$status>=200&&$status<300?'provider accepted':'unconfirmed';}catch(Throwable){$receipt['devices'][$d['id']]='unconfirmed';}
       comm_put($briefKey,$receipt);
      }
      $receipt['state']=in_array('unconfirmed',$receipt['devices'],true)?'unconfirmed':'provider accepted';comm_put($briefKey,$receipt);$briefState=$receipt['state'];
     }
    }
   }
  }
  comm_put($key,['attempted'=>$now,'heartbeat'=>$now,'state'=>$view['errors']?'incomplete':'checked','critical'=>$view['critical'],'errors'=>count($view['errors']),'briefing'=>$briefState]);
 }catch(Throwable){comm_put($key,['attempted'=>$now,'heartbeat'=>$prior['heartbeat']??null,'state'=>'review required']);}
}
function followup_dispatch(string $path):bool {
 if($path!=='/write/followups')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';
 try{$selected=portfolio_select($_GET['entity']??null);}catch(InvalidArgumentException){$selected='all';}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='reconcile'){$n=followup_reconcile($uid);flash('success',$n.' previously reviewed commitments retained. No provider or mailbox action performed.');}
  elseif($action==='create'){followup_manual($uid,$_POST);flash('success','Private commitment saved.');}
  elseif($action==='change'){followup_change($uid,$_POST);flash('success','Commitment decision retained. Original source unchanged.');}
  elseif($action==='preferences'){followup_set_preferences($uid,$_POST);flash('success','Daily briefing preferences saved.');}
  else throw new InvalidArgumentException('Choose a follow-up action.');
  redirect(url('/write/followups?entity='.$selected));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The follow-up could not be updated. Existing records remain available.';}}
 $focus='';if(isset($_GET['id']))try{$r=followup_owned($uid,followup_id($_GET['id']));$focus=$r['id'];$selected=portfolio_record_context($r);}catch(InvalidArgumentException){not_found();return true;}
 $view=followup_snapshot($uid,time(),$selected);if($focus!==''){$view['rows']=array_values(array_filter($view['rows'],static fn($r)=>$r['id']===$focus));$view['exceptions']=[];}$prefs=followup_preferences($uid);$isOwner=(int)(comm_config()['owner']??0)===$uid;$worker=$isOwner?comm_get('followup.worker.'.$uid):[];$zone=followup_timezone($uid);
 $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>500]]);if($page===false)$page=1;$page=min($page,max(1,(int)ceil(max(count($view['rows']),count($view['exceptions']))/30)));
 render_write('followups',['writeTitle'=>'Commitments & deadlines','followupView'=>$view,'focus'=>$focus,'selected'=>$selected,'prefs'=>$prefs,'isOwner'=>$isOwner,'worker'=>$worker,'zone'=>$zone,'error'=>$error,'page'=>$page]);return true;
}
