<?php
declare(strict_types=1);
require_once __DIR__.'/knowledge.php';
require_once __DIR__.'/letters.php';
require_once __DIR__.'/document_inbox.php';
require_once __DIR__.'/voice_notes.php';
require_once __DIR__.'/action_plan_ai.php';

/** Reviewed local action orchestration. Original records and the commitment
 * register remain authoritative; plans are approval and execution receipts.
 * No provider call, mail write, calendar mutation, payment or worker execution. */
function actionplan_owner(int $uid):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private action inbox unavailable.');
}
function actionplan_kinds():array{return ['document'=>'Reviewed document','letter'=>'Letter','note'=>'Note or report','voice'=>'Saved transcript in a classified context'];}
function actionplan_types():array{return ['task'=>'Local work task','decision'=>'Decision required','review'=>'Review required','research'=>'Research or preparation'];}
function actionplan_key(int $uid,string $id):string{return 'actionplan.record.'.$uid.'.'.field_nonce($id);}
function actionplan_owned(int $uid,string $id):array{
 actionplan_owner($uid);$r=comm_get(actionplan_key($uid,$id));
 if(!$r||($r['owner']??null)!==$uid||($r['id']??null)!==$id)throw new InvalidArgumentException('Private action plan unavailable.');return $r;
}
function actionplan_rows(int $uid):array{
 actionplan_owner($uid);$rows=array_values(array_filter(comm_records('actionplan.record.'.$uid,200),static fn($r)=>($r['owner']??null)===$uid));
 usort($rows,static fn($a,$b)=>[$b['updated'],$b['id']]<=>[$a['updated'],$a['id']]);return $rows;
}
function actionplan_source_lock(int $uid,string $kind):string{
 return match($kind){'document'=>'document.inbox.'.$uid,'letter'=>'letter.'.$uid,'note'=>'notes.'.$uid,'voice'=>'voice.'.$uid,default=>throw new InvalidArgumentException('Unsupported action source.')};
}
/** Read only stable selected-source fields; hash private content rather than
 * storing it a second time. Filing labels do not change the original evidence.
 * No content from a reviewed source is automatically executed. */
function actionplan_source(int $uid,string $kind,string $id,bool $verifyBytes=false):array{
 actionplan_owner($uid);
 if(!isset(actionplan_kinds()[$kind]))throw new InvalidArgumentException('Choose a supported source.');
 $path=knowledge_path($kind,$id);
 $title='';$entity='unassigned';$version=0;$state='';$digest='';
 if($kind==='document'){
  $d=docbox_owned($uid,$id);
  if(!empty($d['archived'])||($d['state']??null)!=='reviewed'||trim((string)($d['report']??''))==='')throw new InvalidArgumentException('Review the retained original in Document Inbox first.');
  if($verifyBytes)docbox_bytes($d);
  $title=$d['title'];$entity=portfolio_record_context($d);$version=(int)$d['version'];$state='reviewed document';
  $digest=field_digest([$d['sha256'],hash('sha256',$d['report'])]);
 }elseif($kind==='letter'){
  [$fid,$lid]=explode('.',$id);$f=letter_owned($uid,$fid);$l=letter_entry($f,$lid);
  if(!empty($f['archived'])||trim((string)($l['body']??''))==='')throw new InvalidArgumentException('Choose a retained letter with a body in an active folder.');
  $title=$l['reference'].' — '.$l['subject'];$entity='personal';$version=(int)$l['revision'];
  $state=!empty($l['delivery'])?'owner recorded delivery':(letter_reviewed($l)?'reviewed letter':'draft letter — no delivery established');
  $digest=field_digest([letter_fields($l),$l['approval']['digest']??null,$l['delivery']??null]);
 }elseif($kind==='note'){
  $r=comm_get('notes.'.$uid.'.'.$id);if(!$r||($r['id']??null)!==$id||(int)($r['user']??0)!==$uid||trim((string)($r['notes']??''))==='')throw new InvalidArgumentException('Choose a saved note.');
  $title=$r['title'];$entity=portfolio_record_context($r);$version=(int)$r['version'];$state=($r['report_state']??'')==='reviewed'?'reviewed report':'saved note — review before acting';
  $digest=field_digest([$r['notes'],$r['report']??'',$r['report_state']??null]);
 }else{
  $r=voice_owned($uid,$id);if(trim((string)($r['text']??''))==='')throw new InvalidArgumentException('Choose a saved transcript.');
  $title=$r['title'];$entity=portfolio_record_context($r);$version=(int)$r['version'];$state='saved transcript — review against recording';
  $digest=field_digest([$r['audio']['sha256']??null,$r['text']]);
 }
 if($entity==='unassigned'||$version<1)throw new InvalidArgumentException('Classify the source context first. An unclassified source cannot create a commitment.');
 $s=['kind'=>$kind,'id'=>$id,'entity'=>$entity,'title'=>knowledge_text($title,280),'version'=>$version,'state'=>$state,'content_digest'=>$digest,'path'=>$path];
 $s['digest']=field_digest($s);return $s;
}
function actionplan_status(int $uid,array $r):string{
 try{$s=actionplan_source($uid,$r['source']['kind'],$r['source']['id']);return hash_equals($r['source']['digest'],$s['digest'])?'current':'source changed — review required';}
 catch(Throwable){return 'source unavailable or no longer eligible — review required';}
}
function actionplan_token(array $s):string{return $s['kind'].':'.$s['id'].':'.$s['digest'];}
function actionplan_parse_token(mixed $token):array{
 if(!is_string($token)||!preg_match('/^(document|letter|note|voice):([a-f0-9]{32}(?:\.[a-f0-9]{32})?):([a-f0-9]{64})$/D',$token,$m))throw new InvalidArgumentException('Choose an exact source revision.');
 knowledge_path($m[1],$m[2]);return ['kind'=>$m[1],'id'=>$m[2],'digest'=>$m[3]];
}
function actionplan_actions(array $in,bool $allowEmpty=false):array{
 $items=$in['items']??null;if(!is_array($items)||(!$allowEmpty&&count($items)<1)||count($items)>5||!array_is_list($items))throw new InvalidArgumentException('Enter one to five local action proposals.');
 $out=[];$seen=[];
 foreach($items as$item){
  if(!is_array($item))throw new InvalidArgumentException('Invalid action proposal.');
  $title=reader_text($item['title']??'','Proposed action',240);$person=reader_text($item['responsible']??'','Responsible person',180);$due=$item['due']??'';
  $evidence=reader_text($item['evidence']??'','Evidence or review basis',1000);
  if($title===''&&$person===''&&$due===''&&$evidence==='')continue;
  if($title===''||$evidence==='')throw new InvalidArgumentException('Every proposed action needs a title and an evidence or review basis.');
  if($due!=='')$due=comm_date($due);
  $type=field_choice($item['type']??null,actionplan_types(),'local action type');
  $a=['title'=>$title,'responsible'=>$person,'due'=>$due,'type'=>$type,'evidence'=>$evidence];
  $norm=static fn(string $x):string=>mb_strtolower(trim((string)preg_replace('/\s+/u',' ',$x)),'UTF-8');
  $key=field_digest([$norm($title),$norm($person),$due,$type]);
  if(isset($seen[$key]))throw new InvalidArgumentException('Remove repeated actions within this plan.');
  $seen[$key]=true;$a['action_key']=$key;$out[]=$a;
 }
 if(!$out&&!$allowEmpty)throw new InvalidArgumentException('Enter at least one local action proposal.');return $out;
}
function actionplan_fields(array $in,bool $allowEmpty=false):array{
 return ['title'=>reader_text($in['title']??'','Action plan title',200,true),'timezone'=>comm_zone($in['timezone']??'Africa/Nairobi')->getName(),'items'=>actionplan_actions($in,$allowEmpty)];
}
function actionplan_digest(array $r):string{return field_digest([$r['source'],$r['title'],$r['timezone'],$r['items']]);}
function actionplan_preference(int $uid):array{
 actionplan_owner($uid);return comm_get('actionplan.preference.'.$uid,['paused'=>false,'version'=>0]);
}
function actionplan_pause(int $uid,array $in):void{
 actionplan_owner($uid);field_confirm($in);
 comm_lock('actionplan.'.$uid,function()use($uid,$in){
  $p=actionplan_preference($uid);field_revision($p,$in);
  $choice=field_choice($in['mode']??null,['pause'=>'Pause local plan execution','resume'=>'Allow reviewed local plan execution'],'execution mode');
  comm_put('actionplan.preference.'.$uid,['paused'=>$choice==='pause','version'=>$p['version']+1,'at'=>time()]);
 });
}
function actionplan_create(int $uid,array $in):array{
 actionplan_owner($uid);field_confirm($in);
 if(($in['source_review']??null)!=='1')throw new InvalidArgumentException('Review the selected original before preparing a plan.');
 $token=actionplan_parse_token($in['source_token']??null);$request=field_nonce($in['request_id']??null);$id=substr(hash('sha256','actionplan|'.$uid.'|'.$request),0,32);$fields=actionplan_fields($in,($in['empty_draft']??null)==='1');
 return comm_lock(actionplan_source_lock($uid,$token['kind']),function()use($uid,$id,$token,$fields){
  $s=actionplan_source($uid,$token['kind'],$token['id'],true);
  if(!hash_equals($s['digest'],$token['digest']))throw new InvalidArgumentException('The source changed. Open and review its current revision.');
  return comm_lock('actionplan.'.$uid,function()use($uid,$id,$s,$fields){
   $r=$fields+['id'=>$id,'owner'=>$uid,'entity'=>$s['entity'],'source'=>$s,'state'=>'draft','version'=>1,'history'=>[],'receipt'=>null,'created'=>time(),'updated'=>time()];
   $r['create_digest']=actionplan_digest($r);
   $old=comm_get(actionplan_key($uid,$id));
   if($old){$old=actionplan_owned($uid,$id);if(!hash_equals($old['create_digest'],$r['create_digest']))throw new InvalidArgumentException('This form was already used for a different plan.');return $old;}
   if(count(actionplan_rows($uid))>=200)throw new RuntimeException('Action plan register capacity reached; retain existing receipts.');
   comm_put(actionplan_key($uid,$id),$r);return $r;
  });
 });
}
function actionplan_store(int $uid,array $r):array{
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>280000)throw new RuntimeException('Action plan revision capacity reached.');
 $r['version']++;$r['updated']=time();comm_put(actionplan_key($uid,$r['id']),$r);return $r;
}
function actionplan_change(int $uid,string $id,array $in,string $action):array{
 actionplan_owner($uid);field_confirm($in);$r=actionplan_owned($uid,$id);
 return comm_lock(actionplan_source_lock($uid,$r['source']['kind']),function()use($uid,$id,$in,$action){
  return comm_lock('actionplan.'.$uid,function()use($uid,$id,$in,$action){
   $r=actionplan_owned($uid,$id);
   // A completed local transaction may have succeeded despite a lost response.
   // Exact previous approval may retrieve its receipt, never run a second batch.
   if($action==='commit'&&$r['state']==='committed'){
    if(!is_string($in['plan_digest']??null)||!hash_equals($r['receipt']['plan_digest'],$in['plan_digest'])||($in['approve_actions']??null)!=='1')throw new InvalidArgumentException('Review the retained execution receipt.');
    foreach($r['receipt']['commitments']as$c)actionplan_verify_commitment($uid,$r,$c);
    return $r;
   }
   field_revision($r,$in);
   if($r['state']!=='draft')throw new InvalidArgumentException('The retained plan is no longer a draft.');
   if($action==='cancel'){
    $r['state']='cancelled';$r['cancel_reason']=reader_text($in['reason']??'','Cancellation reason',500,true);return actionplan_store($uid,$r);
   }
   $s=actionplan_source($uid,$r['source']['kind'],$r['source']['id'],$action==='commit');
   if(!hash_equals($s['digest'],$r['source']['digest']))throw new InvalidArgumentException('The source changed. Retain or cancel this plan and create a new reviewed proposal from the current original.');
   if($action==='edit'){
    $fields=actionplan_fields($in);$next=array_replace($r,$fields);
    if(actionplan_digest($next)===actionplan_digest($r))return $r;
    if(count($r['history'])>=20)throw new RuntimeException('Action plan revision history is full.');
    $next['history'][]=['prior'=>array_intersect_key($r,array_flip(['title','timezone','items','version'])),'at'=>time()];return actionplan_store($uid,$next);
   }
   if($action!=='commit')throw new InvalidArgumentException('Choose a supported action plan operation.');
   if(!$r['items'])throw new InvalidArgumentException('Add and review at least one local action before approving execution.');
   if(actionplan_preference($uid)['paused'])throw new RuntimeException('Local plan execution is paused. Review the control first.');
   $digest=actionplan_digest($r);
   if(($in['approve_actions']??null)!=='1'||!is_string($in['plan_digest']??null)||!hash_equals($digest,$in['plan_digest']))throw new InvalidArgumentException('Approve the exact saved actions and review their evidence.');
   return comm_lock('followup.'.$uid,function()use($uid,$r,$digest){
    return followup_atomic(function()use($uid,$r,$digest){
     $pending=[];
     foreach($r['items']as$a){
      // Repeated action for the same original is held across separate plans,
      // including later revisions of the source. No silent task substitution.
      $cid=substr(hash('sha256','source-action|'.$uid.'|'.$r['entity'].'|'.$r['source']['kind'].'|'.$r['source']['id'].'|'.$r['timezone'].'|'.$a['action_key']),0,32);
      if(comm_get(followup_key($uid,$cid)))throw new InvalidArgumentException('A matching source action already has a commitment. Review the existing plan and commitments before creating another.');
      $ad=field_digest($a);
      $pending[$cid]=['id'=>$cid,'user'=>$uid,'kind'=>'manual','title'=>$a['title'],'responsible'=>$a['responsible'],'due'=>$a['due'],'timezone'=>$r['timezone'],'entity'=>$r['entity'],
       'state'=>'open','version'=>1,'created'=>time(),'updated'=>time(),'source'=>null,'actionplan_source'=>['plan'=>$r['id'],'action_digest'=>$ad,'plan_digest'=>$digest],
       'history'=>[['state'=>'open','at'=>time(),'reason'=>'Explicitly approved local action from a reviewed source']]];
     }
     followup_capacity($uid,count($pending));$ids=[];
     foreach($pending as$cid=>$c){comm_put(followup_key($uid,$cid),$c);$ids[]=['id'=>$cid,'action_digest'=>$c['actionplan_source']['action_digest']];}
     $r['state']='committed';$r['receipt']=['plan_digest'=>$digest,'commitments'=>$ids,'at'=>time(),'scope'=>'local commitments only'];
     $saved=actionplan_store($uid,$r);
     foreach($ids as$c)actionplan_verify_commitment($uid,$saved,$c);
     return $saved;
    });
   });
  });
 });
}
function actionplan_verify_commitment(int $uid,array $r,array $receipt):array{
 $c=followup_owned($uid,followup_id($receipt['id']??null));$s=$c['actionplan_source']??null;
 if(!is_array($s)||$c['entity']!==$r['entity']||($s['plan']??null)!==$r['id']||!hash_equals($r['receipt']['plan_digest'],$s['plan_digest']??'')||!hash_equals($receipt['action_digest'],$s['action_digest']??''))throw new RuntimeException('Commitment receipt needs reconciliation.');
 $match=null;foreach($r['items']as$a)if(hash_equals($receipt['action_digest'],field_digest($a)))$match=$a;
 if(!$match||[$c['title'],$c['responsible'],$c['due'],$c['timezone']]!==[$match['title'],$match['responsible'],$match['due'],$r['timezone']])throw new RuntimeException('Commitment does not match the approved action.');
 return $c;
}
function actionplan_commitment_state(array $c):string{
 try{
  $uid=(int)$c['user'];$r=actionplan_owned($uid,field_nonce($c['actionplan_source']['plan']??null));
  if($r['state']!=='committed'||!hash_equals(actionplan_digest($r),$r['receipt']['plan_digest']??''))return 'action plan receipt needs review';
  foreach($r['receipt']['commitments']as$receipt)if($receipt['id']===$c['id']){
   actionplan_verify_commitment($uid,$r,$receipt);return actionplan_status($uid,$r);
  }
  return 'action plan association unavailable';
 }catch(Throwable){return 'action plan source unavailable — review required';}
}
/** Summarise the saved draft only. No source reads, inference, edits or approvals.
 * Keep the same local-day boundaries as the commitment register. */
function actionplan_review_summary(array $r,int $now):array{
 $counts=['overdue'=>0,'today'=>0,'soon'=>0,'later'=>0,'undated'=>0];
 $first='';$uncertain=0;$zone=comm_zone($r['timezone']);
 foreach($r['items']as$item){
  $due=$item['due']===''?'':comm_date($item['due']);
  $counts[followup_deadline(['due'=>$due,'timezone'=>$zone->getName()],$now)]++;
  if($due!==''&&($first===''||$due<$first))$first=$due;
 }
 foreach($r['ai_attempts']??[]as$a){
  if($a['state']==='unconfirmed'||($a['state']==='attempting'&&$a['at']+120<=$now))$uncertain++;
 }
 $labels=[];
 foreach(['overdue'=>'overdue','today'=>'due today','soon'=>'due within 3 days','later'=>'due later','undated'=>'without a date']as$key=>$label){
  if($counts[$key])$labels[]=$counts[$key].' '.$label;
 }
 if(!$labels)$labels[]='No actions entered';
 if($uncertain)$labels[]='Check AI receipts ('.$uncertain.' unconfirmed)';
 $sort=PHP_INT_MAX;
 if($first!==''){
  $labels[]='Earliest date '.$first.' ('.$zone->getName().')';
  $sort=(new DateTimeImmutable($first.' 00:00:00',$zone))->modify('+1 day')->getTimestamp();
 }
 $rank=match(true){
  $counts['overdue']>0=>0,$counts['today']>0=>1,$uncertain>0=>2,
  $counts['soon']>0=>3,$counts['undated']>0=>4,$counts['later']>0=>5,default=>6
 };
 return ['counts'=>$counts,'uncertain'=>$uncertain,'rank'=>$rank,'due_sort'=>$sort,'summary'=>implode(' · ',$labels)];
}
/** The owner-scoped register has at most 200 plans. Project only review metadata. */
function actionplan_review_queue(int $uid,array $plans,int $now):array{
 $rows=[];$overdue=$today=$undated=$uncertain=0;
 foreach($plans as$r){
  if($uid<1||($r['owner']??null)!==$uid||($r['state']??null)!=='draft')continue;
  if(!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$r['id']))throw new InvalidArgumentException('Invalid saved plan reference.');
  $review=actionplan_review_summary($r,$now);
  $overdue+=$review['counts']['overdue'];$today+=$review['counts']['today'];
  $undated+=$review['counts']['undated'];$uncertain+=$review['uncertain'];
  $rows[]=['id'=>$r['id'],'title'=>$r['title'],'entity'=>$r['entity']]+$review;
 }
 usort($rows,static fn($a,$b)=>[$a['rank'],$a['due_sort'],$a['title'],$a['id']]<=>[$b['rank'],$b['due_sort'],$b['title'],$b['id']]);
 return compact('rows','overdue','today','undated','uncertain');
}
function actionplan_exceptions(int $uid,int $now,string $selected):array{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))return [];
 $out=[];$pause=actionplan_preference($uid)['paused'];
 foreach(actionplan_rows($uid)as$r){
  if($r['state']!=='draft'||!portfolio_match($r,$selected))continue;
  $status=actionplan_status($uid,$r);
  // Keep other exceptions visible when one retained plan has an invalid date.
  try{$review=actionplan_review_summary($r,$now);}
  catch(InvalidArgumentException){$review=['summary'=>'Check saved dates and timezone','due_sort'=>PHP_INT_MAX];}
  $reason=$status==='current'?($pause?'Local execution paused; reviewed proposals retained':'Draft awaiting explicit review; no action performed'):$status;
  $out[]=['kind'=>'action plan review','title'=>$r['title'],'entity'=>$r['entity'],
   'reason'=>$reason.' · Proposed actions · '.$review['summary'],
   'url'=>'/write/action-inbox?id='.$r['id'],'critical'=>$status!=='current','due_sort'=>$review['due_sort']];
 }
 return $out;
}
function actionplan_dispatch(string $path):bool{
 if($path!=='/write/action-inbox')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'This action inbox is private.';return true;}
 $r=null;$source=null;$error='';$rows=[];$receipts=[];$review=null;$status='';$prefs=['paused'=>true,'version'=>0];
 try{
  if(isset($_GET['id']))$r=actionplan_owned($uid,field_nonce($_GET['id']));
  elseif(isset($_GET['kind'],$_GET['source'])){
   if(!is_string($_GET['kind'])||!is_string($_GET['source']))throw new InvalidArgumentException('Choose a source.');
   $source=actionplan_source($uid,$_GET['kind'],$_GET['source']);
  }
 }catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='create')$r=actionplan_create($uid,$_POST);
  elseif($action==='preference'){actionplan_pause($uid,$_POST);flash('success','Local execution control saved.');redirect(url('/write/action-inbox'));}
  elseif($r&&$action==='ai-infer')$r=actionplan_ai_infer($uid,$r['id'],$_POST);
  elseif($r&&$action==='ai-adopt')$r=actionplan_ai_adopt($uid,$r['id'],$_POST);
  elseif($r&&in_array($action,['edit','cancel','commit'],true))$r=actionplan_change($uid,$r['id'],$_POST,$action);
  else throw new InvalidArgumentException('Choose an action inbox operation.');
  flash('success',$action==='ai-infer'?'AI attempt receipt retained; review its outcome. No commitment or mailbox action was performed.':($r['state']==='committed'?'Local commitments retained and verified. No provider or mailbox action was performed.':'Private plan retained. No external action was performed.'));
  redirect(url('/write/action-inbox?id='.$r['id']));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The plan action could not be confirmed. Check the saved receipt and original commitment register before any retry.';}}
 try{
  $rows=actionplan_rows($uid);$prefs=actionplan_preference($uid);
  if(!$r&&!$source)$review=actionplan_review_queue($uid,$rows,time());
  if($r){$r=actionplan_owned($uid,$r['id']);$status=actionplan_status($uid,$r);
   if($r['state']==='committed')foreach($r['receipt']['commitments']as$c){
    try{$receipts[]=['commitment'=>actionplan_verify_commitment($uid,$r,$c),'status'=>'retained'];}
    catch(Throwable){$receipts[]=['commitment'=>null,'status'=>'receipt needs reconciliation'];}
   }
  }
 }catch(Throwable){if($error==='')$error='Some saved plan or control records could not be read. Do not assume an empty inbox.';}
 $aiToken='';$aiSelection='';$aiProviders=[];
 if($r&&$r['state']==='draft'&&$status==='current')try{$aiToken=actionplan_ai_token($uid,$r);$aiSelection=actionplan_ai_selection($uid,$r);$aiProviders=executive_ai_readiness();}catch(Throwable){}
 render_write('action_inbox',['actionAiToken'=>$aiToken,'actionAiSelection'=>$aiSelection,'actionAiProviders'=>$aiProviders,'writeTitle'=>'Reviewed action inbox','actionPlan'=>$r,'actionSource'=>$source,'actionRows'=>$rows,'actionReview'=>$review,'actionReceipts'=>$receipts,'actionStatus'=>$status,'actionPreferences'=>$prefs,'actionError'=>$error]);return true;
}
