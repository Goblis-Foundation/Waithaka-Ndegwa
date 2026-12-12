<?php
declare(strict_types=1);

/** Private project and dependency register. A responsibility label is not an
 * assignment to another account. Links refer to existing owner-private sources.
 * No external write, automated fulfilment, deletion or notification occurs. */
function execproj_id(mixed $id):string {
 if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose a saved project or milestone.');
 return $id;
}
function execproj_key(int $uid,string $id):string {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 return 'executive.project.'.$uid.'.'.execproj_id($id);
}
function execproj_owned(int $uid,string $id):array {
 $r=comm_get(execproj_key($uid,$id));if(!$r||(int)($r['user']??0)!==$uid||($r['id']??'')!==$id)throw new InvalidArgumentException('Project unavailable.');return $r;
}
function execproj_rows(int $uid):array {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 return array_values(array_filter(comm_records('executive.project.'.$uid,50),static fn($r)=>(int)($r['user']??0)===$uid));
}
function execproj_digest(array $fields):string {return hash('sha256',json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
function execproj_date(mixed $date):string {
 if($date==='')return '';if(!is_string($date))throw new InvalidArgumentException('Choose a valid target date.');return comm_date($date);
}
function execproj_confirm(array $in):void {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm this private project action.');
}
function execproj_version(array $r,array $in):void {
 if((string)$r['version']!==(string)($in['version']??''))throw new RuntimeException('This project changed. Reload before saving.');
}
function execproj_open(array $r):void {
 if(!in_array($r['state'],['active','on_hold'],true))throw new InvalidArgumentException('Reopen this project before changing its milestones.');
}
function execproj_history(array $history,array $event):array {
 if(count($history)>=100)throw new RuntimeException('Decision history limit reached. Retain this record; create a separate project or milestone if necessary.');
 $history[]=$event+['at'=>time()];return $history;
}
function execproj_write(int $uid,array $r):array {
 // Keep a single bounded encrypted aggregate, so changes and their history
 // become durable together. Never truncate historical decisions.
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>750000)throw new RuntimeException('The retained project is too large for another change. Keep the record and create a separate project.');
 comm_put(execproj_key($uid,$r['id']),$r);return $r;
}
function execproj_project_fields(array $in):array {
 return ['title'=>reader_text($in['title']??'','Project title',200,true),'responsible'=>reader_text($in['responsible']??'','Responsible person',180),'objective'=>reader_text($in['objective']??'','Project objective',2000),'due'=>execproj_date($in['due']??'')];
}
/** Caller must hold the executive-project writer lock. Shared by ordinary
 * creation and the atomic native-project linkage workflow. */
function execproj_create_locked(int $uid,array $in,?array $documentSource=null):array {
 execproj_confirm($in);$nonce=execproj_id($in['request_id']??null);$id=substr(hash('sha256','executive-project|'.$uid.'|'.$nonce),0,32);
 $fields=execproj_project_fields($in)+['entity'=>portfolio_context($in['entity']??null),'timezone'=>comm_zone($in['timezone']??followup_timezone($uid))->getName()];if($documentSource!==null)$fields['document_source']=$documentSource;
 $digest=execproj_digest($fields);
 $prior=comm_get(execproj_key($uid,$id));if($prior){if((int)$prior['user']!==$uid||!hash_equals($prior['create_digest'],$digest))throw new RuntimeException('This creation form was already used for different content. Reload.');return $prior;}
 if(count(execproj_rows($uid))>=50)throw new RuntimeException('The private project register has reached 50 retained projects.');
 $r=$fields+['id'=>$id,'user'=>$uid,'state'=>'active','version'=>1,'created'=>time(),'updated'=>time(),'create_digest'=>$digest,'milestones'=>[],'history'=>[['at'=>time(),'type'=>'created','reason'=>$documentSource===null?'Explicitly created private project':'Explicitly created from a reviewed private document']]];
 return execproj_write($uid,$r);
}
function execproj_create(int $uid,array $in):array {
 return comm_lock('executive.project.'.$uid,static fn()=>execproj_create_locked($uid,$in));
}
function execproj_link(int $uid,string $entity,string $kind,mixed $id):?array {
 if($id===''||$id===null)return null;$id=execproj_id($id);
 $source=match($kind){'commitment'=>followup_owned($uid,$id),'activity'=>planner_owned($uid,$id),default=>throw new LogicException('Unknown project source.')};
 if(portfolio_record_context($source)!==$entity)throw new InvalidArgumentException('Choose a source with the same organisation context. A project does not transfer source access.');
 return ['id'=>$id,'version'=>(int)$source['version']];
}
function execproj_dependency_ids(mixed $ids):array {
 if(!is_array($ids)||!array_is_list($ids)||count($ids)>60)throw new InvalidArgumentException('Choose existing milestone prerequisites.');
 $out=[];foreach($ids as$id){$id=execproj_id($id);if(isset($out[$id]))throw new InvalidArgumentException('A prerequisite cannot be repeated.');$out[$id]=true;}
 $ids=array_keys($out);sort($ids,SORT_STRING);return $ids;
}
function execproj_milestone_fields(int $uid,array $p,array $in):array {
 return ['title'=>reader_text($in['title']??'','Milestone title',240,true),'responsible'=>reader_text($in['responsible']??'','Responsible person',180),'due'=>execproj_date($in['due']??''),'dependencies'=>execproj_dependency_ids($in['dependencies']??[]),'commitment'=>execproj_link($uid,$p['entity'],'commitment',$in['commitment']??''),'activity'=>execproj_link($uid,$p['entity'],'activity',$in['activity']??'')];
}
function execproj_validate_graph(array $milestones):void {
 if(count($milestones)>60)throw new InvalidArgumentException('Use at most 60 milestones per project.');
 $visited=[];$active=[];
 $visit=function(string $id)use(&$visit,&$visited,&$active,$milestones):void{
  if(isset($active[$id]))throw new InvalidArgumentException('Milestone dependencies cannot contain a cycle.');
  if(isset($visited[$id]))return;
  if(!isset($milestones[$id]))throw new InvalidArgumentException('Choose prerequisites from this project.');
  $active[$id]=true;foreach($milestones[$id]['dependencies']as$dep)$visit($dep);
  unset($active[$id]);$visited[$id]=true;
 };
 foreach(array_keys($milestones)as$id)$visit($id);
}
/** Cancellation is not fulfilment. A reopened ancestor makes even an already
 * completed intermediate prerequisite unresolved until its chain is complete. */
function execproj_satisfied(string $id,array $milestones,array &$memo,array &$visiting):bool {
 if(array_key_exists($id,$memo))return $memo[$id];
 if(isset($visiting[$id])||($milestones[$id]['state']??'')!=='completed')return $memo[$id]=false;
 $visiting[$id]=true;$ok=true;
 foreach($milestones[$id]['dependencies']??[]as$dep)if(!execproj_satisfied($dep,$milestones,$memo,$visiting))$ok=false;
 unset($visiting[$id]);return $memo[$id]=$ok;
}
function execproj_blockers(array $m,array $milestones):array {
 $memo=[];$visiting=[];$blocked=[];foreach($m['dependencies']as$id)if(!execproj_satisfied($id,$milestones,$memo,$visiting))$blocked[]=$id;return $blocked;
}
function execproj_source_summary(array $p,array $m,array $commitments,array $activities):array {
 $out=[];foreach(['commitment'=>$commitments,'activity'=>$activities]as$kind=>$items){
  $link=$m[$kind]??null;if(!$link)continue;$r=$items[$link['id']]??null;
  if(!$r||portfolio_record_context($r)!==$p['entity']){$out[$kind]=['id'=>$link['id'],'title'=>'Source unavailable or classification changed','status'=>'unavailable','changed'=>true,'url'=>null];continue;}
  $href=$kind==='commitment'?'/write/followups?id='.$link['id']:'/write/program?date='.(new DateTimeImmutable('@'.$r['start']))->setTimezone(comm_zone($r['timezone']))->format('Y-m-d').'&edit='.$link['id'];
  $out[$kind]=['id'=>$link['id'],'title'=>$r['title'],'status'=>$kind==='commitment'?$r['state']:$r['status'],'changed'=>(int)$r['version']!==(int)$link['version'],'url'=>$href];
 }
 return $out;
}
function execproj_milestone_create(int $uid,string $id,array $in,bool $fromAudit=false):array {
 execproj_confirm($in);
 $nonce=$fromAudit?'':execproj_id($in['request_id']??null);
 return comm_lock('executive.project.'.$uid,function()use($uid,$id,$nonce,$in,$fromAudit){
  $p=execproj_owned($uid,$id);$fields=execproj_milestone_fields($uid,$p,$in);
  if($fromAudit){
   $source=executive_ai_remediation_source($uid,$p,$in);
   $fields['audit_source']=$source;
   $mid=substr(hash('sha256','audit-remediation|'.$uid.'|'.$id.'|'.$source['review'].'|'.hash('sha256',$source['excerpt'])),0,32);
  }else $mid=substr(hash('sha256','executive-milestone|'.$uid.'|'.$id.'|'.$nonce),0,32);
  // The request identity is tied to selected source IDs, not mutable source versions.
  $signature=$fields;foreach(['commitment','activity']as$kind)if($signature[$kind])$signature[$kind]=$signature[$kind]['id'];$digest=execproj_digest($signature);
  if(isset($p['milestones'][$mid])){if(!hash_equals($p['milestones'][$mid]['create_digest'],$digest))throw new RuntimeException($fromAudit?'This audit excerpt already has a remediation milestone. Review the saved milestone before editing.':'This milestone form was already used for different content. Reload.');return $p;}
  execproj_version($p,$in);execproj_open($p);
  $total=0;foreach(execproj_rows($uid)as$other)$total+=count($other['milestones']);if($total>=1000)throw new RuntimeException('The private workspace has reached 1,000 retained milestones.');
  $p['milestones'][$mid]=$fields+['id'=>$mid,'state'=>'open','create_digest'=>$digest,'created'=>time(),'updated'=>time(),'history'=>[['at'=>time(),'type'=>'created','reason'=>$fromAudit?'Explicitly accepted finding from retained Claude audit':'Explicitly recorded milestone']]];
  execproj_validate_graph($p['milestones']);$p['version']++;$p['updated']=time();return execproj_write($uid,$p);
 });
}
function execproj_milestone_edit(int $uid,string $id,array $in):array {
 execproj_confirm($in);$mid=execproj_id($in['milestone']??null);$reason=reader_text($in['reason']??'','Change reason',500,true);
 return comm_lock('executive.project.'.$uid,function()use($uid,$id,$mid,$in,$reason){
  $p=execproj_owned($uid,$id);execproj_version($p,$in);execproj_open($p);$m=$p['milestones'][$mid]??null;
  if(!$m||!in_array($m['state'],['open','in_progress'],true))throw new InvalidArgumentException('Reopen this milestone before editing its details.');
  $fields=execproj_milestone_fields($uid,$p,$in);$old=array_intersect_key($m,$fields);if($old===$fields)return $p;
  $m=array_replace($m,$fields);$m['history']=execproj_history($m['history'],['type'=>'edited','reason'=>$reason,'previous'=>$old,'current'=>$fields]);$m['updated']=time();$p['milestones'][$mid]=$m;
  execproj_validate_graph($p['milestones']);$p['version']++;$p['updated']=time();return execproj_write($uid,$p);
 });
}
function execproj_milestone_state(int $uid,string $id,array $in):array {
 execproj_confirm($in);$mid=execproj_id($in['milestone']??null);$state=$in['state']??null;$reason=reader_text($in['reason']??'','Decision or completion evidence',1000,true);
 if(!in_array($state,['open','in_progress','completed','cancelled'],true))throw new InvalidArgumentException('Choose a milestone disposition.');
 return comm_lock('executive.project.'.$uid,function()use($uid,$id,$mid,$in,$state,$reason){
  $p=execproj_owned($uid,$id);execproj_version($p,$in);execproj_open($p);$m=$p['milestones'][$mid]??null;if(!$m)throw new InvalidArgumentException('Milestone unavailable.');
  if($state===$m['state'])return $p;
  if(in_array($m['state'],['completed','cancelled'],true)&&$state!=='open')throw new InvalidArgumentException('Reopen the resolved milestone first.');
  if(in_array($state,['in_progress','completed'],true)&&execproj_blockers($m,$p['milestones']))throw new InvalidArgumentException('Resolve prerequisites before starting or completing this milestone.');
  $m['history']=execproj_history($m['history'],['type'=>'state','reason'=>$reason,'previous'=>$m['state'],'current'=>$state]);$m['state']=$state;$m['updated']=time();$p['milestones'][$mid]=$m;
  $p['version']++;$p['updated']=time();return execproj_write($uid,$p);
 });
}
function execproj_project_edit(int $uid,string $id,array $in):array {
 execproj_confirm($in);$reason=reader_text($in['reason']??'','Change reason',500,true);$fields=execproj_project_fields($in);
 return comm_lock('executive.project.'.$uid,function()use($uid,$id,$in,$reason,$fields){
  $p=execproj_owned($uid,$id);execproj_version($p,$in);execproj_open($p);$old=array_intersect_key($p,$fields);if($old===$fields)return $p;
  $p=array_replace($p,$fields);$p['history']=execproj_history($p['history'],['type'=>'edited','reason'=>$reason,'previous'=>$old,'current'=>$fields]);$p['version']++;$p['updated']=time();return execproj_write($uid,$p);
 });
}
function execproj_project_state(int $uid,string $id,array $in):array {
 execproj_confirm($in);$state=$in['state']??null;$reason=reader_text($in['reason']??'','Decision or completion evidence',1000,true);
 if(!in_array($state,['active','on_hold','completed','cancelled'],true))throw new InvalidArgumentException('Choose a project disposition.');
 return comm_lock('executive.project.'.$uid,function()use($uid,$id,$in,$state,$reason){
  $p=execproj_owned($uid,$id);execproj_version($p,$in);if($state===$p['state'])return $p;
  if(in_array($p['state'],['completed','cancelled'],true)&&$state!=='active')throw new InvalidArgumentException('Reopen the resolved project first.');
  if(in_array($state,['completed','cancelled'],true)){
   $done=0;foreach($p['milestones']as$m){if(!in_array($m['state'],['completed','cancelled'],true))throw new InvalidArgumentException('Explicitly resolve all open milestones before closing the project.');if($m['state']==='completed'){$done++;if($state==='completed'&&execproj_blockers($m,$p['milestones']))throw new InvalidArgumentException('Review the reopened or cancelled prerequisites before completing the project.');}}
   if($state==='completed'&&$done===0)throw new InvalidArgumentException('Record at least one evidenced completed milestone before completing the project.');
  }
  $p['history']=execproj_history($p['history'],['type'=>'state','reason'=>$reason,'previous'=>$p['state'],'current'=>$state]);$p['state']=$state;$p['version']++;$p['updated']=time();return execproj_write($uid,$p);
 });
}
function execproj_exceptions(int $uid,int $now,string $selected,array $commitments,array $activities):array {
 $out=[];
 foreach(execproj_rows($uid)as$p){
  if(!portfolio_match($p,$selected)||!in_array($p['state'],['active','on_hold'],true))continue;
  $url='/write/projects?id='.$p['id'];$deadline=followup_deadline($p,$now);
  if(in_array($deadline,['overdue','today','soon'],true)||!$p['milestones']||$deadline==='undated')$out[]=['kind'=>'project review','title'=>$p['title'],'entity'=>$p['entity'],'reason'=>($p['state']==='on_hold'?'On hold; ':'').($p['due']===''?'No target date recorded.':'Target '.$p['due'].' · '.$deadline.'.').(!$p['milestones']?' No milestones recorded.':''),'url'=>$url,'critical'=>in_array($deadline,['overdue','today','soon'],true)];
  foreach($p['milestones']as$m){
   if($m['state']==='cancelled')continue;
   $blocked=execproj_blockers($m,$p['milestones']);$open=$m['state']!=='completed';$deadline=followup_deadline($m+['timezone'=>$p['timezone']],$now);
   $changed=false;foreach(execproj_source_summary($p,$m,$commitments,$activities)as$source)if($source['changed'])$changed=true;
   $reasons=[];if($blocked)$reasons[]=$open?'Prerequisites unresolved.':'Previously completed milestone has unresolved prerequisites; review history.';
   if($open&&$deadline==='undated')$reasons[]='No milestone deadline recorded.';
   if($open&&in_array($deadline,['overdue','today','soon'],true))$reasons[]='Due '.$m['due'].' · '.$deadline.'.';
   if($changed)$reasons[]='Linked source changed or is unavailable; check the original record.';
   $auditUrgent=$open&&in_array($m['audit_source']['severity']??null,['critical','high'],true);
   if($auditUrgent)$reasons[]='Accepted '.($m['audit_source']['severity']).'-severity Claude finding requires corrective work and verification.';
   if($reasons)$out[]=['kind'=>'project milestone','title'=>$p['title'].' — '.$m['title'],'entity'=>$p['entity'],'reason'=>implode(' ',$reasons),'url'=>$url.'#milestone-'.$m['id'],'critical'=>!empty($blocked)||$changed||$auditUrgent||($open&&in_array($deadline,['overdue','today','soon'],true))];
  }
 }
 return $out;
}
/** Safe readback of the original document reference, never its contents. */
function execproj_document_source_summary(int $uid,array $project):?array {
 $source=$project['document_source']??null;if(!is_array($source))return null;
 $out=['revision'=>(int)($source['revision']??0),'state'=>'Source unavailable','url'=>null];
 try{
  $id=docbox_id($source['id']??null);$doc=docbox_owned($uid,$id);
  if($doc['id']!==$id||$doc['entity']!==$project['entity']||!hash_equals((string)$source['sha256'],(string)$doc['sha256']))return $out;
  $out['url']='/write/documents?id='.$id;
  $out['state']=!empty($doc['archived'])?'Archived source':(($doc['state']==='reviewed'&&(int)$doc['version']===$out['revision']&&hash_equals((string)$source['report_sha256'],hash('sha256',(string)$doc['report'])))?'Original reviewed revision':'Source changed; review the current document');
 }catch(Throwable){}
 return $out;
}
function execproj_dispatch(string $path):bool {
 if($path!=='/write/projects')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$project=null;$prefill='';
 try{$selected=portfolio_select($_GET['entity']??null);}catch(InvalidArgumentException){$selected='all';}
 if(isset($_GET['id']))try{$project=execproj_owned($uid,execproj_id($_GET['id']));}catch(InvalidArgumentException){not_found();return true;}
 if(isset($_GET['commitment']))try{$r=followup_owned($uid,execproj_id($_GET['commitment']));if($project&&$project['entity']!==portfolio_record_context($r))throw new InvalidArgumentException('Choose a matching project.');$selected=portfolio_record_context($r);$prefill=$r['id'];}catch(InvalidArgumentException){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='create_project'){if($prefill!==''&&portfolio_context($_POST['entity']??null)!==$selected)throw new InvalidArgumentException('Choose the selected commitment’s organisation context.');$project=execproj_create($uid,$_POST);}
  else{
   if(!$project||($_POST['project']??'')!==$project['id'])throw new InvalidArgumentException('Reload the exact project.');
   $id=$project['id'];$project=match($action){'edit_project'=>execproj_project_edit($uid,$id,$_POST),'project_state'=>execproj_project_state($uid,$id,$_POST),'create_milestone'=>execproj_milestone_create($uid,$id,$_POST),'create_audit_remediation'=>execproj_milestone_create($uid,$id,$_POST,true),'edit_milestone'=>execproj_milestone_edit($uid,$id,$_POST),'milestone_state'=>execproj_milestone_state($uid,$id,$_POST),default=>throw new InvalidArgumentException('Choose a project action.')};
  }
  flash('success','Private project record saved. No external assignment, calendar event or message was created.');
  redirect(url('/write/projects?id='.$project['id'].($prefill!==''&&$action==='create_project'?'&commitment='.$prefill:'')));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||$e instanceof ExecutiveAiException||get_class($e)===RuntimeException::class?$e->getMessage():'The project could not be changed. Retained records remain unchanged.';if($project)$project=execproj_owned($uid,$project['id']);}}
 $projects=[];$commitments=[];$activities=[];$coverage=[];
 try{$projects=array_values(array_filter(execproj_rows($uid),static fn($p)=>portfolio_match($p,$selected)));usort($projects,static fn($a,$b)=>[$a['state']!=='active',$a['due']?:'9999-12-31',$a['title']]<=>[$b['state']!=='active',$b['due']?:'9999-12-31',$b['title']]);}catch(Throwable){$coverage[]='Project inventory unavailable.';}
 try{$commitments=array_column(followup_rows($uid),null,'id');}catch(Throwable){$coverage[]='Commitment sources unavailable.';}
 try{$activities=array_column(array_values(array_filter(planner_rows($uid),static fn($r)=>(int)($r['user']??0)===$uid)),null,'id');}catch(Throwable){$coverage[]='Program activity sources unavailable.';}
 $projectAiReviews=null;$canProjectAi=$uid>0&&$uid===(int)(comm_config()['owner']??0);
 if($project&&$canProjectAi)try{$projectAiReviews=executive_ai_reviews($uid,$project['id']);}catch(Throwable){$coverage[]='Saved AI project reviews unavailable.';}
 $nativeProjectLink=null;if($project&&function_exists('chatlaunch_native_for_project'))try{$nativeProjectLink=chatlaunch_native_for_project($uid,$project);}catch(Throwable){$coverage[]='Native project association needs review.';}
 $documentProjectSource=$project?execproj_document_source_summary($uid,$project):null;
 render_write('executive_projects',['documentProjectSource'=>$documentProjectSource,'writeTitle'=>'Projects & milestones','project'=>$project,'projects'=>$projects,'commitments'=>$commitments,'activities'=>$activities,'selected'=>$selected,'prefill'=>$prefill,'coverage'=>$coverage,'zone'=>followup_timezone($uid),'canProjectAi'=>$canProjectAi,'projectAiReviews'=>$projectAiReviews,'nativeProjectLink'=>$nativeProjectLink,'error'=>$error]);return true;
}
