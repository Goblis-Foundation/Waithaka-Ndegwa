<?php
declare(strict_types=1);

/** Immutable, explicitly retained outgoing PDF copies. Separate from the
 * incoming Document Inbox and AI selections; use its protected byte store
 * and integrity checks, but keep independent source and approval receipts. */
function letter_copy_owner(int $uid):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private retained copy unavailable.');
}
function letter_copy_key(int $uid,string $id):string{return 'letter.copy.'.$uid.'.'.field_nonce($id);}
function letter_copy_id(int $uid,string $fid,string $lid,string $approval,string $choice):string{
 return substr(hash('sha256','letter-pdf-copy|'.$uid.'|'.$fid.'|'.$lid.'|'.$approval.'|'.$choice),0,32);
}
function letter_copy_owned(int $uid,string $id):array{
 letter_copy_owner($uid);$r=comm_get(letter_copy_key($uid,$id));
 if(!$r||($r['owner']??null)!==$uid||($r['id']??null)!==$id||!in_array($r['state']??null,['pending','retained'],true))throw new InvalidArgumentException('Private retained copy unavailable.');
 // Both the receipt and original correspondence must still belong to this owner.
 $f=letter_owned($uid,field_nonce($r['folder']??null));$l=letter_entry($f,$r['letter']??null);
 $revision=null;
 if($l['revision']===$r['revision']&&letter_reviewed($l))$revision=$l;
 else foreach($l['history']as$h)if(($h['fields']['revision']??null)===$r['revision']&&is_string($h['approval']['digest']??null)&&hash_equals($h['approval']['digest'],field_digest($h['fields'])))$revision=$h['fields']+['approval'=>$h['approval']];
 if(!$revision||$r['reference']!==$revision['reference']||!hash_equals($revision['approval']['digest'],$r['approval_digest']))throw new RuntimeException('Retained copy source requires reconciliation.');
 $signed=$r['signature_mode']==='signed';
 if($signed){field_nonce($r['signature_id']??null);if(!is_string($r['signature_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['signature_sha256']))throw new RuntimeException('Retained signature receipt invalid.');}
 elseif($r['signature_mode']!=='unsigned'||$r['signature_id']!==null||$r['signature_sha256']!==null)throw new RuntimeException('Retained copy choice invalid.');
 $choice=$signed?$r['signature_id'].':'.$r['signature_sha256']:'unsigned';
 if($id!==letter_copy_id($uid,$r['folder'],$r['letter'],$r['approval_digest'],$choice)||$r['filename']!==letter_layout_filename($revision,'pdf',$signed,true))throw new RuntimeException('Retained copy reference invalid.');
 docbox_storage_key($r);return $r;
}
function letter_copy_rows(int $uid,?string $fid=null,?string $lid=null):array{
 letter_copy_owner($uid);$rows=[];
 foreach(comm_records('letter.copy.'.$uid,200)as$r){
  if(($r['owner']??null)!==$uid)throw new RuntimeException('Retained copy ownership requires reconciliation.');
  if(($fid!==null&&$r['folder']!==$fid)||($lid!==null&&$r['letter']!==$lid))continue;
  $rows[]=$r;
 }
 usort($rows,static fn($a,$b)=>[$b['created'],$b['id']]<=>[$a['created'],$a['id']]);return $rows;
}
function letter_copy_signature_choice(array $in):array{
 $mode=field_choice($in['copy_mode']??null,['unsigned'=>'Unsigned','signed'=>'Signed'],'copy signature choice');
 if($mode==='unsigned'){
  if(($in['signature']??'')!=='')throw new InvalidArgumentException('Unsigned copy cannot contain a signature selection.');
  return ['mode'=>'unsigned','id'=>null,'sha256'=>null,'key'=>'unsigned'];
 }
 if(($in['signature_confirm']??null)!=='1')throw new InvalidArgumentException('Explicitly confirm the selected handwritten signature.');
 $s=$in['signature']??null;
 if(!is_string($s)||!preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D',$s,$m))throw new InvalidArgumentException('Select one active private signature.');
 return ['mode'=>'signed','id'=>$m[1],'sha256'=>$m[2],'key'=>$s];
}
function letter_copy_bytes(array $r):string{
 $bytes=docbox_bytes($r);
 if(!str_starts_with($bytes,'%PDF-')||!str_ends_with(rtrim($bytes),'%%EOF'))throw new RuntimeException('Retained PDF integrity unavailable.');
 return $bytes;
}
function letter_copy_finalize(int $uid,array $r):array{
 letter_copy_bytes($r);
 if($r['state']==='pending'){
  $r['state']='retained';$r['verified_at']=time();comm_put(letter_copy_key($uid,$r['id']),$r);
  $saved=letter_copy_owned($uid,$r['id']);
  if($saved!==$r)throw new RuntimeException('Retained copy receipt needs reconciliation.');
 }
 return $r;
}
function letter_copy_retain(int $uid,string $fid,string $lid,array $in):array{
 letter_copy_owner($uid);field_confirm($in);
 if(($in['retain_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm retaining a permanent private copy of the exact approved letter.');
 $choice=letter_copy_signature_choice($in);
 return comm_lock('letter.'.$uid,function()use($uid,$fid,$lid,$in,$choice){
  $f=letter_owned($uid,$fid);field_revision($f,$in);$l=letter_entry($f,$lid);
  if($f['archived']||$l['body']===''||!letter_reviewed($l)||!is_string($in['approval_digest']??null)||!hash_equals($l['approval']['digest'],$in['approval_digest']))throw new InvalidArgumentException('Review and approve the current active letter revision first.');
  $approval=$l['approval']['digest'];$id=letter_copy_id($uid,$fid,$lid,$approval,$choice['key']);$key=letter_copy_key($uid,$id);
  if(comm_get($key)){
   // A previous attempt may have saved the bytes before its response was lost.
   // Reconcile exactly that receipt. Do not regenerate different bytes.
   $prior=letter_copy_owned($uid,$id);
   if($prior['folder']!==$fid||$prior['letter']!==$lid||$prior['approval_digest']!==$approval||$prior['signature_mode']!==$choice['mode']||$prior['signature_id']!==$choice['id']||$prior['signature_sha256']!==$choice['sha256'])throw new RuntimeException('Retained copy receipt needs reconciliation.');
   return letter_copy_finalize($uid,$prior);
  }
  $rows=letter_copy_rows($uid);
  if(count($rows)>=200)throw new RuntimeException('Retained copy capacity reached. Preserve the existing archive.');
  $signature=$choice['mode']==='signed'?letter_signature_bytes($uid,$choice['id'],$choice['sha256']):'';
  if(!journeys_rate_limit('private-native-pdf',(string)$uid,30,3600))throw new RuntimeException('PDF export limit reached.');
  $out=letter_layout_output($l,'pdf',$signature,true);$bytes=$out['bytes'];$size=strlen($bytes);
  if($size<1||$size>4*1024*1024||array_sum(array_column($rows,'size'))+$size>100*1024*1024)throw new RuntimeException('Retained copy capacity reached (4 MB per copy, 100 MB total). The existing download option remains available.');
  $sha=hash('sha256',$bytes);
  $r=['id'=>$id,'owner'=>$uid,'folder'=>$fid,'letter'=>$lid,'entity'=>'personal','reference'=>$l['reference'],'revision'=>$l['revision'],'approval_digest'=>$approval,
   'filename'=>letter_layout_filename($l,'pdf',$choice['mode']==='signed',true),'signature_mode'=>$choice['mode'],'signature_id'=>$choice['id'],'signature_sha256'=>$choice['sha256'],
   'sha256'=>$sha,'size'=>$size,'driver'=>app_config('media.driver','local'),'storage_key'=>'release-proofs/executive-documents/'.gmdate('Y/m').'/'.$id.'-'.$sha.'.bin',
   'created'=>time(),'verified_at'=>null,'state'=>'pending'];
  // Reserve a single immutable receipt before attempting storage. A failure
  // retains the pending receipt; no automatic re-render, overwrite or retry.
  comm_put($key,$r);if(letter_copy_owned($uid,$id)!==$r)throw new RuntimeException('Pending receipt could not be verified.');
  docbox_write_bytes($r,$bytes);return letter_copy_finalize($uid,$r);
 });
}
function letter_copy_reconcile(int $uid,string $id,array $in):array{
 letter_copy_owner($uid);field_confirm($in);
 return comm_lock('letter.'.$uid,function()use($uid,$id,$in){
  $r=letter_copy_owned($uid,$id);
  if(!is_string($in['copy_digest']??null)||!hash_equals($r['sha256'],$in['copy_digest']))throw new InvalidArgumentException('Review the exact retained receipt.');
  return letter_copy_finalize($uid,$r);
 });
}
function letter_copy_serve(array $r):void{
 if($r['state']!=='retained'||!is_string($r['filename']??null)||!preg_match('/^[A-Za-z0-9 .-]+\.pdf$/D',$r['filename']))throw new RuntimeException('Review the retained copy receipt first.');
 $bytes=letter_copy_bytes($r);private_response_headers();
 header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$r['filename'].'"');
 header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($bytes));
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $bytes;
}
function letter_copy_dispatch(string $path):bool{
 if($path!=='/write/letters/archive')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);return true;}
 try{
  if(is_post()){
   verify_csrf();$action=$_POST['action']??null;
   if($action==='retain'){
    $r=letter_copy_retain($uid,field_nonce($_POST['folder']??null),field_nonce($_POST['letter']??null),$_POST);
   }elseif($action==='reconcile'){
    $r=letter_copy_reconcile($uid,field_nonce($_POST['copy']??null),$_POST);
   }else throw new InvalidArgumentException('Choose a supported archive action.');
   // The explicit archive action returns to the receipt list. Download is a
   // separate read-only request, even after an interrupted response.
   flash('success','Exact approved PDF copy retained and verified. No delivery or external action was performed.');
   redirect(url('/write/letters?id='.$r['folder'].'&letter='.$r['letter']));
  }
  $r=letter_copy_owned($uid,field_nonce($_GET['copy']??null));letter_copy_serve($r);
 }catch(Throwable){
  http_response_code(409);header('Content-Type: text/plain; charset=UTF-8');
  echo 'The private retained copy could not be confirmed. Review the correspondence and archive receipt. A pending receipt is not a verified copy; do not regenerate it automatically.';
 }
 return true;
}
