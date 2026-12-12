<?php
declare(strict_types=1);
/** Reviewed local agreement register. The document inbox remains the original
 * evidence store and followups remains the authoritative obligation register.
 * No signing, legal conclusion, email, payment, calendar or provider write. */
function agreement_owner(int $uid):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private agreements are unavailable.');
}
function agreement_key(int $uid,string $id):string{return 'agreement.record.'.$uid.'.'.followup_id($id);}
function agreement_owned(int $uid,string $id):array{
 agreement_owner($uid);$r=comm_get(agreement_key($uid,$id));
 if(!$r||($r['owner']??null)!==$uid||($r['id']??null)!==$id)throw new InvalidArgumentException('Private agreement unavailable.');return $r;
}
function agreement_rows(int $uid):array{
 agreement_owner($uid);$rows=array_values(array_filter(comm_records('agreement.record.'.$uid,200),static fn($r)=>($r['owner']??null)===$uid));
 usort($rows,static fn($a,$b)=>[$b['updated'],$b['id']]<=>[$a['updated'],$a['id']]);return $rows;
}
function agreement_types():array{return ['services'=>'Services / commercial','partnership'=>'Partnership / memorandum','employment'=>'Employment / appointment','lease'=>'Lease / property','finance'=>'Financing / repayment','grant'=>'Grant / funding','other'=>'Other agreement'];}
function agreement_states():array{return ['proposal'=>'Proposal — not executed','reviewed'=>'Reviewed terms — execution not established','executed'=>'Execution evidence recorded by owner','ended'=>'End / termination evidence recorded by owner'];}
function agreement_obligation_types():array{return ['contractual'=>'Contractual obligation','review'=>'Review / decision','notice'=>'Notice preparation','renewal'=>'Renewal review','expiry'=>'Expiry review'];}
function agreement_date(mixed $v):string{if($v==='')return '';if(!is_string($v))throw new InvalidArgumentException('Enter a date or leave it blank.');return comm_date($v);}
function agreement_fields(array $in):array{
 $title=reader_text($in['title']??'','Agreement title',200,true);$party=reader_text($in['counterparty']??'','Counterparty',200,true);
 $type=field_choice($in['type']??null,agreement_types(),'agreement type');$state=field_choice($in['state']??null,agreement_states(),'recorded agreement status');
 $effective=agreement_date($in['effective']??'');$expiry=agreement_date($in['expiry']??'');$notice=agreement_date($in['notice']??'');$renewal=agreement_date($in['renewal']??'');
 if($effective!==''&&$expiry!==''&&$expiry<$effective)throw new InvalidArgumentException('Expiry cannot precede the recorded effective date.');
 $evidence=reader_text($in['evidence']??'','Reviewed evidence reference',1000,true);
 $zone=comm_zone($in['timezone']??'Africa/Nairobi')->getName();
 return ['title'=>$title,'counterparty'=>$party,'type'=>$type,'state'=>$state,'effective'=>$effective,'expiry'=>$expiry,'notice'=>$notice,'renewal'=>$renewal,
  'timezone'=>$zone,'evidence'=>$evidence,'terms'=>reader_text($in['terms']??'','Reviewed terms and limitations',6000)];
}
function agreement_source_token(array $d):string{return $d['id'].':'.$d['version'].':'.$d['sha256'];}
function agreement_source_snapshot(array $d):array{
 return ['id'=>$d['id'],'version'=>(int)$d['version'],'sha256'=>$d['sha256'],'report_sha256'=>hash('sha256',$d['report'])];
}
function agreement_source_from_token(int $uid,mixed $token):array{
 if(!is_string($token)||!preg_match('/^([a-f0-9]{32}):([1-9][0-9]{0,9}):([a-f0-9]{64})$/D',$token,$m))throw new InvalidArgumentException('Choose an exact reviewed original document.');
 $d=docbox_owned($uid,$m[1]);if(!empty($d['archived'])||($d['state']??null)!=='reviewed'||$d['report']===''||(string)$d['version']!==$m[2]||!hash_equals($d['sha256'],$m[3])||portfolio_record_context($d)==='unassigned')throw new InvalidArgumentException('Original review changed, is unavailable or lacks an organisation context.');
 // Verify the retained original bytes before a new source binding.
 docbox_bytes($d);return $d;
}
function agreement_source_status(int $uid,array $r):string{
 try{
  $d=docbox_owned($uid,$r['source']['id']);
  if(portfolio_record_context($d)!==$r['entity'])return 'source context changed';
  if(!empty($d['archived']))return 'source archived';
  if(($d['state']??null)!=='reviewed'||$d['report']===''||agreement_source_snapshot($d)!==$r['source'])return 'source review changed';
  return 'current';
 }catch(Throwable){return 'source unavailable';}
}
function agreement_fields_snapshot(array $r):array{
 return array_intersect_key($r,array_flip(['title','counterparty','type','state','effective','expiry','notice','renewal','timezone','evidence','terms','source']));
}
function agreement_terms_digest(array $r):string{return field_digest(agreement_fields_snapshot($r));}
function agreement_source_reserved(array $r,string $sourceId):bool{
 if($r['source']['id']===$sourceId)return true;
 foreach($r['history']as$h)if(($h['prior']['source']['id']??null)===$sourceId)return true;
 return false;
}
function agreement_create(int $uid,array $in):array{
 agreement_owner($uid);field_confirm($in);if(($in['source_review']??null)!=='1')throw new InvalidArgumentException('Confirm the exact original and reviewed terms.');
 return comm_lock('document.inbox.'.$uid,function()use($uid,$in){
  $d=agreement_source_from_token($uid,$in['source_token']??null);$fields=agreement_fields($in);
  return comm_lock('agreement.'.$uid,function()use($uid,$d,$fields){
   $rows=agreement_rows($uid);foreach($rows as$r)if(agreement_source_reserved($r,$d['id']))return $r;
   if(count($rows)>=200)throw new RuntimeException('Agreement capacity reached; preserve the existing register.');
   $id=substr(hash('sha256','agreement|'.$uid.'|'.$d['id']),0,32);
   $r=$fields+['id'=>$id,'owner'=>$uid,'entity'=>$d['entity'],'source'=>agreement_source_snapshot($d),'history'=>[],'obligations'=>[],'archived'=>false,'version'=>1,'created'=>time(),'updated'=>time()];
   comm_put(agreement_key($uid,$id),$r);return $r;
  });
 });
}
function agreement_store(int $uid,array $r):array{
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>550000)throw new RuntimeException('Agreement capacity reached; preserve existing evidence.');
 $r['version']++;$r['updated']=time();comm_put(agreement_key($uid,$r['id']),$r);return $r;
}
function agreement_change(int $uid,string $id,array $in,string $action):array{
 agreement_owner($uid);field_confirm($in);
 return comm_lock('document.inbox.'.$uid,function()use($uid,$id,$in,$action){
  return comm_lock('agreement.'.$uid,function()use($uid,$id,$in,$action){
   $r=agreement_owned($uid,$id);field_revision($r,$in);
   if($action==='archive'){$r['archived']=!$r['archived'];return agreement_store($uid,$r);}
   if($r['archived'])throw new InvalidArgumentException('Reopen the agreement before revising it.');
   if($action==='revise'){
    if(($in['source_review']??null)!=='1')throw new InvalidArgumentException('Confirm the current original, amendments and reviewed terms.');
    $d=agreement_source_from_token($uid,$in['source_token']??null);
    if($d['entity']!==$r['entity'])throw new InvalidArgumentException('An amendment must have the exact same organisation context.');
    foreach(agreement_rows($uid)as$other)if($other['id']!==$id&&agreement_source_reserved($other,$d['id']))throw new InvalidArgumentException('This original belongs to a different agreement.');
    if($d['id']!==$r['source']['id']&&($in['amendment_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm replacing the current source with this reviewed amendment. Earlier evidence remains retained.');
    $fields=agreement_fields($in)+['source'=>agreement_source_snapshot($d)];
    $next=array_replace($r,$fields);if(agreement_fields_snapshot($next)===agreement_fields_snapshot($r))return $r;
    if(count($r['history'])>=30)throw new RuntimeException('Revision history capacity reached; preserve this agreement.');
    $next['history'][]=['prior'=>agreement_fields_snapshot($r),'at'=>time(),'reason'=>reader_text($in['reason']??'','Revision reason',500,true)];
    return agreement_store($uid,$next);
   }
   if($action!=='obligation')throw new InvalidArgumentException('Choose a supported agreement action.');
   if(agreement_source_status($uid,$r)!=='current'||!is_string($in['terms_digest']??null)||!hash_equals(agreement_terms_digest($r),$in['terms_digest']))throw new InvalidArgumentException('Review the current agreement and source before retaining an obligation.');
   if($r['state']==='ended')throw new InvalidArgumentException('Review the ended agreement before adding obligations.');
   $category=field_choice($in['category']??null,agreement_obligation_types(),'obligation type');
   if($category==='contractual'&&$r['state']!=='executed')throw new InvalidArgumentException('Record actual execution evidence before capturing a contractual obligation. A proposal may have a review task instead.');
   if(($in['obligation_review']??null)!=='1')throw new InvalidArgumentException('Confirm the exact obligation and responsibility.');
   $nonce=field_nonce($in['request_id']??null);$oid=substr(hash('sha256','agreement-obligation|'.$id.'|'.$nonce),0,32);
   $fields=['title'=>reader_text($in['obligation_title']??'','Obligation title',240,true),'responsible'=>reader_text($in['responsible']??'','Responsible person',180),
    'due'=>agreement_date($in['due']??''),'category'=>$category,'evidence'=>reader_text($in['clause']??'','Original clause / review evidence',1000,true),'terms_digest'=>agreement_terms_digest($r)];
   $digest=field_digest($fields);$prior=$r['obligations'][$oid]??null;
   if($prior){if(!hash_equals($prior['digest'],$digest))throw new InvalidArgumentException('This form already belongs to a different obligation.');return $r;}
   if(count($r['obligations'])>=100)throw new RuntimeException('Agreement obligation capacity reached.');
   // Existing commitment register and lock, not a parallel task engine. The
   // source association and durable commitment commit in one transaction.
   return comm_lock('followup.'.$uid,function()use($uid,$r,$oid,$fields,$digest){
    return followup_atomic(function()use($uid,$r,$oid,$fields,$digest){
     $cid=substr(hash('sha256','agreement-commitment|'.$uid.'|'.$oid),0,32);$key=followup_key($uid,$cid);
     if(comm_get($key))throw new RuntimeException('An unmatched commitment already exists. Review it rather than creating a replacement.');
     followup_capacity($uid,1);
     $c=['id'=>$cid,'user'=>$uid,'kind'=>'manual','title'=>$fields['title'],'responsible'=>$fields['responsible'],'due'=>$fields['due'],'timezone'=>$r['timezone'],'entity'=>$r['entity'],
      'state'=>'open','version'=>1,'created'=>time(),'updated'=>time(),'source'=>null,'agreement_source'=>['agreement'=>$r['id'],'obligation'=>$oid,'digest'=>$digest],
      'history'=>[['state'=>'open','at'=>time(),'reason'=>'Explicitly retained from reviewed agreement evidence']]];
     comm_put($key,$c);
     $r['obligations'][$oid]=['id'=>$oid,'commitment'=>$cid,'digest'=>$digest,'fields'=>$fields,'at'=>time()];
     return agreement_store($uid,$r);
    });
   });
  });
 });
}
/** Existing obligations are never closed automatically after a source change. */
function agreement_commitment_state(array $c):string{
 try{
  $uid=(int)$c['user'];$s=$c['agreement_source'];$r=agreement_owned($uid,followup_id($s['agreement']??null));
  if($r['entity']!==$c['entity'])return 'agreement context changed';
  $o=$r['obligations'][followup_id($s['obligation']??null)]??null;
  if(!$o||$o['commitment']!==$c['id']||!hash_equals($o['digest'],$s['digest']??''))return 'agreement association unavailable';
  if($r['archived'])return 'agreement archived';
  if(agreement_source_status($uid,$r)!=='current'||!hash_equals($o['fields']['terms_digest'],agreement_terms_digest($r)))return 'agreement source or terms changed';
  return 'current';
 }catch(Throwable){return 'agreement source unavailable';}
}
function agreement_exceptions(int $uid,int $now,string $selected):array{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))return [];
 $out=[];
 foreach(agreement_rows($uid)as$r){
  if(!portfolio_match($r,$selected)||$r['archived'])continue;
  $url='/write/agreements?id='.$r['id'];$status=agreement_source_status($uid,$r);
  if($status!=='current')$out[]=['kind'=>'agreement source review','title'=>$r['title'],'entity'=>$r['entity'],'reason'=>$status.'; review original evidence, do not infer fulfilment','url'=>$url,'critical'=>true,'due_sort'=>0];
  if($r['state']==='ended')continue;
  $zone=comm_zone($r['timezone']);$today=(new DateTimeImmutable('@'.$now))->setTimezone($zone);$day=$today->format('Y-m-d');$soon=$today->modify('+30 days')->format('Y-m-d');$urgent=$today->modify('+3 days')->format('Y-m-d');
  foreach(['notice'=>'Notice review','renewal'=>'Renewal review','expiry'=>'Expiry review']as$key=>$label){
   $date=$r[$key];if($date===''||$date>$soon)continue;
   $out[]=['kind'=>'agreement deadline','title'=>$r['title'].' · '.$label,'entity'=>$r['entity'],'reason'=>($date<$day?'Recorded date passed; outcome unverified. ':'Review recorded date. ').$date.' · '.$r['timezone'],'url'=>$url,'critical'=>$date<=$urgent,'due_sort'=>(new DateTimeImmutable($date.' 00:00:00',$zone))->getTimestamp()];
  }
 }return $out;
}
function agreement_dispatch(string $path):bool{
 if($path!=='/write/agreements')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'This agreement register is private.';return true;}
 $r=null;$prefill=null;$error='';$rows=[];$docs=[];$obligations=[];$status='';
 try{if(isset($_GET['id']))$r=agreement_owned($uid,field_nonce($_GET['id']));elseif(isset($_GET['document']))$prefill=docbox_owned($uid,field_nonce($_GET['document']));}catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='create')$r=agreement_create($uid,$_POST);
  elseif($r&&is_string($action))$r=agreement_change($uid,$r['id'],$_POST,$action);
  else throw new InvalidArgumentException('Choose an agreement action.');
  flash('success','Private agreement record retained. No external action or legal execution was performed.');redirect(url('/write/agreements?id='.$r['id']));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The private agreement action could not be confirmed.';}}
 try{
  $rows=agreement_rows($uid);$docs=array_values(array_filter(docbox_records($uid),static fn($d)=>empty($d['archived'])&&($d['state']??null)==='reviewed'&&$d['report']!==''&&portfolio_record_context($d)!=='unassigned'));
  if($r){$r=agreement_owned($uid,$r['id']);$status=agreement_source_status($uid,$r);foreach($r['obligations']as$o){try{$c=followup_owned($uid,$o['commitment']);$obligations[]=['obligation'=>$o,'commitment'=>$c,'status'=>agreement_commitment_state($c)];}catch(Throwable){$obligations[]=['obligation'=>$o,'commitment'=>null,'status'=>'Commitment unavailable'];}}}
 }catch(Throwable){if($error==='')$error='Some saved records could not be read. Review the original document and commitment registers.';}
 render_write('agreements',['writeTitle'=>'Agreements & obligations','agreementRecord'=>$r,'agreementPrefill'=>$prefill,'agreementRows'=>$rows,'agreementDocuments'=>$docs,'agreementObligations'=>$obligations,'agreementStatus'=>$status,'agreementError'=>$error]);return true;
}
