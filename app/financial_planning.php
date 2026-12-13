<?php
declare(strict_types=1);
require_once __DIR__.'/custom_jobs.php';
require_once __DIR__.'/document_inbox.php';

/** Private management planning and owner-reviewed cash observations. No
 * connection to bank accounts, statutory accounting, tax or payment writes. */
function finplan_owner(int $uid):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private financial planning is unavailable.');
}
function finplan_categories():array{return ['commercial'=>'Commercial / professional work','support'=>'Voluntary support / grants','operations'=>'Operations','travel'=>'Travel and field activity','people'=>'People and professional services','assets'=>'Assets and equipment','transfer'=>'Internal transfers','other'=>'Other reviewed cash flows'];}
function finplan_month(mixed $v):string{
 if(!is_string($v)||!preg_match('/^20[0-9]{2}-(?:0[1-9]|1[0-2])$/D',$v))throw new InvalidArgumentException('Choose a valid reporting month.');return $v;
}
function finplan_entity(mixed $v):string{
 $e=portfolio_context($v);if($e==='unassigned')throw new InvalidArgumentException('Choose an exact organisation context.');return $e;
}
function finplan_id(int $uid,string $entity,string $currency,string $month):string{return substr(hash('sha256','financial-period|'.$uid.'|'.$entity.'|'.$currency.'|'.$month),0,32);}
function finplan_key(int $uid,string $id):string{return 'finance.period.'.$uid.'.'.field_nonce($id);}
function finplan_check(int $uid,array $r):array{
 if(($r['owner']??null)!==$uid||$r['id']!==finplan_id($uid,finplan_entity($r['entity']),cj_currency($r['currency']),finplan_month($r['month'])))throw new RuntimeException('Financial period context requires reconciliation.');return $r;
}
function finplan_owned(int $uid,string $id):array{
 finplan_owner($uid);$r=comm_get(finplan_key($uid,$id));if(!$r||($r['id']??null)!==$id)throw new InvalidArgumentException('Private financial period unavailable.');return finplan_check($uid,$r);
}
function finplan_rows(int $uid):array{
 finplan_owner($uid);$out=[];foreach(comm_records('finance.period.'.$uid,120)as$r)$out[]=finplan_check($uid,$r);
 usort($out,static fn($a,$b)=>[$b['month'],$a['entity'],$a['currency']]<=>[$a['month'],$b['entity'],$b['currency']]);return $out;
}
function finplan_amount(mixed $v,string $label,bool $signed=false,bool $zero=true):int{
 if(!is_string($v))throw new InvalidArgumentException('Enter '.$label.' as a decimal.');
 $negative=$signed&&str_starts_with($v,'-');$n=cj_decimal($negative?substr($v,1):$v,$label,10,$zero);
 return $negative?-$n:$n;
}
function finplan_decimal(int $n):string{return ($n<0?'-':'').cj_amount(abs($n));}
function finplan_money(int $n,string $currency):string{return ($n<0?'−':'').cj_money(abs($n),$currency);}
function finplan_budget(array $in):array{
 $budget=[];
 foreach(['in','out']as$direction){
  $input=$in['budget_'.$direction]??[];if(!is_array($input)||array_diff_key($input,finplan_categories()))throw new InvalidArgumentException('Choose supported budget categories.');
  foreach(finplan_categories()as$key=>$label){$raw=$input[$key]??'';$budget[$direction][$key]=$raw===''?0:finplan_amount($raw,'planned '.$label);}
 }
 return $budget;
}
function finplan_fields(array $in):array{
 $opening=$in['opening']??'';$balance=$opening===''?null:finplan_amount($opening,'opening cash balance',true);
 $basis=reader_text($in['opening_basis']??'','Opening balance evidence',500);
 if($balance!==null&&($basis===''||($in['opening_review']??null)!=='1'))throw new InvalidArgumentException('Review and confirm the opening balance and its evidence, or leave it unknown.');
 if($balance===null&&$basis!=='')throw new InvalidArgumentException('Clear the opening evidence or retain a reviewed balance.');
 return ['budget'=>finplan_budget($in),'opening'=>$balance,'opening_basis'=>$basis,'note'=>reader_text($in['note']??'','Planning assumptions',1500)];
}
function finplan_create(int $uid,array $in):array{
 finplan_owner($uid);field_confirm($in);$entity=finplan_entity($in['entity']??null);$currency=cj_currency($in['currency']??null);$month=finplan_month($in['month']??null);
 $id=finplan_id($uid,$entity,$currency,$month);
 return comm_lock('finance.period.'.$uid,function()use($uid,$entity,$currency,$month,$id){
  $prior=comm_get(finplan_key($uid,$id));if($prior)return finplan_owned($uid,$id);
  if(count(finplan_rows($uid))>=120)throw new RuntimeException('Financial period capacity reached; preserve retained records.');
  $r=['id'=>$id,'owner'=>$uid,'entity'=>$entity,'currency'=>$currency,'month'=>$month,'budget'=>finplan_budget([]),'opening'=>null,'opening_basis'=>'','note'=>'','budget_reviewed'=>false,'history'=>[],'entries'=>[],'archived'=>false,'version'=>1,'created'=>time(),'updated'=>time()];
  comm_put(finplan_key($uid,$id),$r);return $r;
 });
}
function finplan_store(int $uid,array $r):array{
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>600000)throw new RuntimeException('Financial period capacity reached; preserve retained evidence.');
 $r['version']++;$r['updated']=time();comm_put(finplan_key($uid,$r['id']),$r);return $r;
}
function finplan_source_token(array $d):string{return $d['id'].':'.$d['version'].':'.$d['sha256'];}
function finplan_source(int $uid,array $r,mixed $token):array{
 if(!is_string($token)||!preg_match('/^([a-f0-9]{32}):([1-9][0-9]{0,9}):([a-f0-9]{64})$/D',$token,$m))throw new InvalidArgumentException('Choose an exact reviewed original.');
 $d=docbox_owned($uid,$m[1]);
 if($d['entity']!==$r['entity']||!empty($d['archived'])||$d['state']!=='reviewed'||trim($d['report'])===''||(string)$d['version']!==$m[2]||!hash_equals($d['sha256'],$m[3]))throw new InvalidArgumentException('Use a current reviewed original in this exact organisation context.');
 docbox_bytes($d);return ['id'=>$d['id'],'revision'=>$d['version'],'sha256'=>$d['sha256'],'review_hash'=>hash('sha256',$d['report'])];
}
function finplan_source_status(int $uid,array $r,array $entry):string{
 try{
  $s=$entry['source'];$d=docbox_owned($uid,$s['id']);
  if($d['entity']!==$r['entity']||!hash_equals($d['sha256'],$s['sha256']))return 'source integrity or context changed';
  if(!empty($d['archived']))return 'source archived';
  if($d['state']!=='reviewed'||$d['version']!==$s['revision']||!hash_equals($s['review_hash'],hash('sha256',$d['report'])))return 'source review changed';
  return 'review current';
 }catch(Throwable){return 'source unavailable';}
}
function finplan_ref(string $v):string{return mb_strtolower(trim((string)preg_replace('/\s+/u',' ',$v)),'UTF-8');}
function finplan_entry_fields(int $uid,array $r,array $in):array{
 $date=comm_date($in['date']??null);if(substr($date,0,7)!==$r['month']||$date>cj_today())throw new InvalidArgumentException('Use an observed cash date in this reporting month, no later than today.');
 if(($in['cash_review']??null)!=='1')throw new InvalidArgumentException('Confirm reviewing actual movement evidence, not a quotation, proposed payment or invoice alone.');
 $alias=reader_text($in['account_alias']??'','Non-sensitive account label',80,true);$ref=reader_text($in['reference']??'','Evidence movement reference',160,true);
 foreach([$alias,$ref]as$v)if(preg_match('/[\r\n\t]/u',$v))throw new InvalidArgumentException('Use a single-line account label and reference.');
 $source=finplan_source($uid,$r,$in['source_token']??null);
 return ['date'=>$date,'direction'=>field_choice($in['direction']??null,['in'=>'Cash in','out'=>'Cash out'],'cash direction'),
  'category'=>field_choice($in['category']??null,finplan_categories(),'cash category'),'amount'=>finplan_amount($in['amount']??null,'observed amount',false,false),
  'account_alias'=>$alias,'reference'=>$ref,'description'=>reader_text($in['description']??'','Cash movement description',240,true),
  'source'=>$source,'basis'=>reader_text($in['basis']??'','Exact source line or evidence basis',500,true),
  'dedupe'=>field_digest([$r['entity'],$r['currency'],finplan_ref($alias),finplan_ref($ref)])];
}
/** Account-specific, month-to-date statement comparison. A review receipt
 * records owner-entered evidence and the exact observed subset, not a bank
 * connection, line-item import, accounting balance or settlement receipt. */
function finplan_statement_observations(array $r,string $alias,string $through):array{
 $rows=[];$totals=['in'=>0,'out'=>0];$ids=[];
 foreach($r['entries']as$e)if($e['state']==='observed'&&finplan_ref($e['account_alias'])===finplan_ref($alias)&&$e['date']<=$through){
  $rows[$e['id']]=$e['digest'];$ids[]=$e['id'];$totals[$e['direction']]+=$e['amount'];
 }
 ksort($rows,SORT_STRING);sort($ids,SORT_STRING);
 return ['digest'=>field_digest($rows),'ids'=>$ids,'count'=>count($rows),'in'=>$totals['in'],'out'=>$totals['out']];
}
function finplan_statement_fields(int $uid,array $r,array $in):array{
 $alias=reader_text($in['statement_account']??'','Non-sensitive account label',80,true);
 if(preg_match('/[\r\n\t]/u',$alias))throw new InvalidArgumentException('Use a single-line non-sensitive account label.');
 $through=comm_date($in['statement_through']??null);
 if(substr($through,0,7)!==$r['month']||$through>cj_today())throw new InvalidArgumentException('Choose an actual statement closing date in this reporting month.');
 if(($in['statement_review']??null)!=='1')throw new InvalidArgumentException('Confirm reviewing the complete original account statement from the first day of the month through the selected date.');
 $source=finplan_source($uid,$r,$in['statement_source']??null);
 $observed=finplan_statement_observations($r,$alias,$through);
 $opening=finplan_amount($in['statement_opening']??null,'statement opening',true);
 $closing=finplan_amount($in['statement_closing']??null,'statement closing',true);
 $credit=finplan_amount($in['statement_in']??null,'statement cash in');
 $debit=finplan_amount($in['statement_out']??null,'statement cash out');
 $linesReviewed=($in['statement_lines_reviewed']??null)==='1';
 return ['account_alias'=>$alias,'from'=>$r['month'].'-01','through'=>$through,'source'=>$source,
  'opening'=>$opening,'closing'=>$closing,'in'=>$credit,'out'=>$debit,
  'basis'=>reader_text($in['statement_basis']??'','Exact statement pages, references and coverage',500,true),
  'lines_reviewed'=>$linesReviewed,'observations'=>$observed];
}
function finplan_statement_id(array $r,string $alias,string $through):string{
 return substr(hash('sha256','finance-statement|'.$r['id'].'|'.field_digest([finplan_ref($alias),$through])),0,32);
}
function finplan_statement_differences(array $s):array{
 return ['statement_arithmetic'=>$s['closing']-($s['opening']+$s['in']-$s['out']),
  'in'=>$s['in']-$s['observations']['in'],'out'=>$s['out']-$s['observations']['out'],
  'closing'=>$s['closing']-($s['opening']+$s['observations']['in']-$s['observations']['out'])];
}
function finplan_statement_status(int $uid,array $r,array $s,array $statuses):string{
 $current=finplan_statement_observations($r,$s['account_alias'],$s['through']);
 if($current!==$s['observations'])return 'Observations changed — review again';
 if(finplan_source_status($uid,$r,$s)!=='review current')return 'Statement source review changed or unavailable';
 foreach($current['ids']as$id)if(($statuses[$id]??'')!=='review current')return 'Observation source review changed or unavailable';
 foreach(finplan_statement_differences($s)as$n)if($n!==0)return 'Differences remain';
 return $s['lines_reviewed']?'Owner-reviewed lines and totals match — local evidence only':'Totals match — line-by-line review outstanding';
}
function finplan_statement_save(int $uid,array $r,array $in):array{
 $fields=finplan_statement_fields($uid,$r,$in);
 $id=finplan_statement_id($r,$fields['account_alias'],$fields['through']);
 $rows=$r['statements']??[];$prior=$rows[$id]??null;$digest=field_digest($fields);
 if($prior&&hash_equals($prior['digest'],$digest))return $r;
 if(!$prior&&count($rows)>=30)throw new RuntimeException('Statement review capacity reached; preserve retained evidence.');
 $history=$prior['history']??[];
 if($prior){
  if(!is_string($in['statement_digest']??null)||!hash_equals($prior['digest'],$in['statement_digest']))throw new InvalidArgumentException('Review the exact existing statement receipt before revising it.');
  if(count($history)>=10)throw new RuntimeException('Statement review history capacity reached.');
  $history[]=['prior'=>array_diff_key($prior,['history'=>true]),'reason'=>reader_text($in['statement_reason']??'','Statement correction reason',500,true),'at'=>time()];
 }elseif(($in['statement_digest']??'')!=='')throw new InvalidArgumentException('The selected statement review identity changed.');
 $rows[$id]=$fields+['id'=>$id,'digest'=>$digest,'history'=>$history,'reviewed_at'=>time()];
 $r['statements']=$rows;return finplan_store($uid,$r);
}
function finplan_change(int $uid,string $id,array $in,string $action):array{
 finplan_owner($uid);field_confirm($in);
 // Stable lock order matches the original document and agreement modules.
 return comm_lock('document.inbox.'.$uid,function()use($uid,$id,$in,$action){
  return comm_lock('finance.period.'.$uid,function()use($uid,$id,$in,$action){
   $r=finplan_owned($uid,$id);field_revision($r,$in);
   if($action==='archive'){$r['archived']=!$r['archived'];return finplan_store($uid,$r);}
   if($r['archived'])throw new InvalidArgumentException('Reopen the retained period before editing.');
   if($action==='budget'){
    $fields=finplan_fields($in)+['budget_reviewed'=>true];$prior=array_intersect_key($r,$fields);
    if($fields===$prior)return $r;
    if(count($r['history'])>=30)throw new RuntimeException('Budget revision history capacity reached.');
    $r['history'][]=['prior'=>$prior,'at'=>time(),'reason'=>reader_text($in['reason']??'','Planning revision reason',500,true)];return finplan_store($uid,array_replace($r,$fields));
   }
   if($action==='statement')return finplan_statement_save($uid,$r,$in);
   if($action==='observe'){
    $a=finplan_entry_fields($uid,$r,$in);$nonce=field_nonce($in['request_id']??null);$eid=substr(hash('sha256','financial-movement|'.$id.'|'.$nonce),0,32);
    if(isset($r['entries'][$eid])){if(!hash_equals($r['entries'][$eid]['digest'],field_digest($a)))throw new InvalidArgumentException('This form belongs to a different observation.');return $r;}
    if(count($r['entries'])>=100)throw new RuntimeException('Monthly observation capacity reached.');
    // A voided reference is also reserved. Never substitute or silently
    // rebook a cash movement. A mistaken observation needs reviewed correction.
    foreach(finplan_rows($uid)as$period)if($period['entity']===$r['entity']&&$period['currency']===$r['currency'])foreach($period['entries']as$old)if(hash_equals($old['dedupe'],$a['dedupe']))throw new InvalidArgumentException('This account label and movement reference are already retained. Review the existing observation.');
    $r['entries'][$eid]=$a+['id'=>$eid,'digest'=>field_digest($a),'state'=>'observed','created'=>time(),'corrections'=>[]];return finplan_store($uid,$r);
   }
   if(!in_array($action,['void','correct'],true))throw new InvalidArgumentException('Choose a supported financial record action.');
   $eid=field_nonce($in['entry']??null);$old=$r['entries'][$eid]??null;
   if(!$old||$old['state']!=='observed'||!is_string($in['entry_digest']??null)||!hash_equals($old['digest'],$in['entry_digest']))throw new InvalidArgumentException('Review the exact active observation first.');
   $reason=reader_text($in['reason']??'','Correction or void reason',500,true);
   if(count($old['corrections'])>=10)throw new RuntimeException('Observation correction history capacity reached.');
   $snapshot=array_diff_key($old,['corrections'=>true]);
   $history=$old['corrections'];$history[]=['prior'=>$snapshot,'reason'=>$reason,'at'=>time()];
   if($action==='void'){$old['state']='voided';$old['corrections']=$history;$r['entries'][$eid]=$old;}
   else{
    $a=finplan_entry_fields($uid,$r,$in);
    if(!hash_equals($a['dedupe'],$old['dedupe']))throw new InvalidArgumentException('Correction must retain the same account label and movement reference. Void an incorrectly identified movement and review a distinct reference.');
    $r['entries'][$eid]=$a+['id'=>$eid,'digest'=>field_digest($a),'state'=>'observed','created'=>$old['created'],'corrections'=>$history];
   }
   return finplan_store($uid,$r);
  });
 });
}
function finplan_summary(array $r):array{
 $actual=['in'=>[],'out'=>[]];foreach(['in','out']as$dir)foreach(finplan_categories()as$key=>$label)$actual[$dir][$key]=0;
 foreach($r['entries']as$a)if($a['state']==='observed')$actual[$a['direction']][$a['category']]+=$a['amount'];
 $plannedIn=array_sum($r['budget']['in']);$plannedOut=array_sum($r['budget']['out']);$in=array_sum($actual['in']);$out=array_sum($actual['out']);
 return ['actual'=>$actual,'planned_in'=>$plannedIn,'planned_out'=>$plannedOut,'observed_in'=>$in,'observed_out'=>$out,
  'planned_net'=>$plannedIn-$plannedOut,'observed_net'=>$in-$out,
  'planned_closing'=>$r['opening']===null||!$r['budget_reviewed']?null:$r['opening']+$plannedIn-$plannedOut,
  'recorded_balance'=>$r['opening']===null?null:$r['opening']+$in-$out];
}
function finplan_dispatch(string $path):bool{
 if($path!=='/write/finance')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);return true;}
 $r=null;$rows=[];$docs=[];$statuses=[];$error='';$summary=null;
 try{if(isset($_GET['id']))$r=finplan_owned($uid,field_nonce($_GET['id']));}catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='create')$r=finplan_create($uid,$_POST);
  elseif($r&&is_string($action))$r=finplan_change($uid,$r['id'],$_POST,$action);
  else throw new InvalidArgumentException('Choose a supported financial planning action.');
  flash('success','Private financial planning record retained. No payment, bank or statutory accounting record changed.');
  redirect(url('/write/finance?id='.$r['id']));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'Private financial record could not be confirmed.';}}
 try{$rows=finplan_rows($uid);if($r){
  $r=finplan_owned($uid,$r['id']);$summary=finplan_summary($r);
  $docs=array_values(array_filter(docbox_records($uid),static fn($d)=>$d['entity']===$r['entity']&&empty($d['archived'])&&$d['state']==='reviewed'&&trim($d['report'])!==''));
  foreach($r['entries']as$e)$statuses[$e['id']]=finplan_source_status($uid,$r,$e);
 }}catch(Throwable){if($error==='')$error='Some financial or source records could not be read. Coverage is incomplete.';}
 render_write('finance',['writeTitle'=>'Financial planning','financeRecord'=>$r,'financeRows'=>$rows,'financeDocuments'=>$docs,'financeStatuses'=>$statuses,'financeSummary'=>$summary,'financeError'=>$error]);return true;
}
