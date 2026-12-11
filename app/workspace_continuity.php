<?php
declare(strict_types=1);

/** Independent navigation and outage recovery. No remote requests, credentials,
 * provider mutations, browser session copying or automatic replay. */
function continuity_services():array {
 return [
  'ChatGPT'=>['ChatGPT workspace','https://chatgpt.com/'],
  'Google Mail'=>['Gmail','https://mail.google.com/'],
  'Google Drive'=>['Google Drive','https://drive.google.com/'],
  'Google Calendar'=>['Google Calendar','https://calendar.google.com/'],
  'Google Meet'=>['Google Meet','https://meet.google.com/'],
  'Outlook'=>['Outlook for Microsoft 365','https://outlook.office.com/mail/'],
  'Teams'=>['Microsoft Teams','https://teams.microsoft.com/'],
  'Microsoft 365'=>['Microsoft 365','https://www.microsoft365.com/'],
  'Zoom'=>['Zoom','https://zoom.us/'],
  'Webex'=>['Webex','https://web.webex.com/'],
  'GitHub'=>['GitHub','https://github.com/'],
  'Repository'=>['Waithaka Ndegwa repository','https://github.com/Goblis-Foundation/Waithaka-Ndegwa'],
  'OpenAI status'=>['OpenAI service status','https://status.openai.com/'],
  'Google status'=>['Google Workspace service status','https://www.google.com/appsstatus/dashboard/'],
  'AWS status'=>['AWS public service health','https://health.aws.amazon.com/health/status'],
  'Dashboard'=>['Waithaka Ndegwa dashboard (when available)','https://www.waithakandegwa.com/write']
 ];
}
function continuity_escape(string $s):string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function continuity_export_data(int $uid,array $in,int $now):array {
 if($uid<1||($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm preparing your continuity download.');
 $private=($in['private_links']??'')==='1';$deadlines=($in['deadlines']??'')==='1';
 $entity='';$links=[];$rows=[];
 if($private||$deadlines)if(($in['private_consent']??'')!=='1')throw new InvalidArgumentException('Confirm that the optional private data will be in an unencrypted local file.');
 if($private)foreach(chatlaunch_list($uid,'all','',false)as$r)$links[]=['title'=>$r['title'],'url'=>$r['url'],'entity'=>portfolio_label($r)];
 if($deadlines){
  $entity=portfolio_context($in['entity']??null);
  if($entity==='unassigned')throw new InvalidArgumentException('Choose a specific personal or organisation context for the deadline snapshot.');
  foreach(followup_rows($uid)as$r)if($r['state']==='open'&&portfolio_match($r,$entity)){
   $rows[]=['id'=>$r['id'],'title'=>$r['title'],'due'=>$r['due'],'timezone'=>$r['timezone'],'deadline'=>followup_deadline($r,$now)];
  }
  if(count($rows)>500)throw new RuntimeException('This context has more than 500 open commitments. No incomplete deadline snapshot was exported.');
  usort($rows,static fn($a,$b)=>[$a['due']?:'9999-12-31',$a['id']]<=>[$b['due']?:'9999-12-31',$b['id']]);
 }
 return ['generated'=>gmdate('c',$now),'native'=>array_values(continuity_services()),'private_links'=>$links,'deadlines_included'=>$deadlines,'private_included'=>$private,'entity'=>$entity,'rows'=>$rows];
}
function continuity_bookmarks(array $d):string {
 $h="<!DOCTYPE NETSCAPE-Bookmark-file-1>\n<META HTTP-EQUIV=\"Content-Type\" CONTENT=\"text/html; charset=UTF-8\">\n<TITLE>Waithaka Ndegwa independent access</TITLE>\n<H1>Waithaka Ndegwa independent access</H1>\n<DL><p>\n<DT><H3>Independent native systems</H3>\n<DL><p>\n";
 foreach($d['native']as[$label,$url])$h.='<DT><A HREF="'.continuity_escape($url).'">'.continuity_escape($label)."</A>\n";
 $h.="</DL><p>\n";
 if($d['private_included']){
  $h.="<DT><H3>Saved native ChatGPT shortcuts (private)</H3>\n<DL><p>\n";
  foreach($d['private_links']as$r)$h.='<DT><A HREF="'.continuity_escape($r['url']).'">'.continuity_escape($r['title'].' · '.$r['entity'])."</A>\n";
  $h.="</DL><p>\n";
 }
 return $h."</DL><p>\n";
}
function continuity_html(array $d):string {
 $e='continuity_escape';$generated=$e($d['generated']);
 $h='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><title>Waithaka Ndegwa | Independent workspace</title><style>body{font:16px/1.55 system-ui,sans-serif;max-width:960px;margin:0 auto;padding:24px;color:#172721;background:#f5f7f5}h1,h2{line-height:1.2}section{background:white;border:1px solid #d9e2db;border-radius:12px;padding:20px;margin:18px 0}a{color:#13563d;overflow-wrap:anywhere}li{margin:.5rem 0}small,code{overflow-wrap:anywhere}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:.6rem;border-bottom:1px solid #d9e2db;vertical-align:top}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#eef3ef;padding:12px} @media(max-width:600px){body{padding:12px}section{padding:12px}td,th{padding:.35rem}} @media print{body{background:white}section{break-inside:avoid}}</style></head><body><header><p>WAITHAKA NDEGWA · BUSINESS CONTINUITY</p><h1>Independent workspace</h1><p>Prepared '.$generated.' (UTC). This file works without the Waithaka Ndegwa website. Internet access and your original provider accounts are still required to open native applications.</p></header>';
 if($d['private_included']||$d['deadlines_included'])$h.='<section><h2>Private snapshot</h2><p>This unencrypted file contains selected private links or deadline information. Keep it in protected local storage. Do not share it or sync it into an unapproved account. It is not a current source of truth or a database backup.</p></section>';
 $h.='<section><h2>Open your original systems</h2><ul>';
 foreach($d['native']as[$label,$url])$h.='<li><a href="'.$e($url).'" target="_blank" rel="noopener noreferrer">'.$e($label).'</a></li>';
 $h.='</ul><p>Use the same existing ChatGPT account, workspace and subscription. All original projects remain available directly in ChatGPT, subject to provider availability and your permissions. Do not create replacement accounts or transfer sessions.</p></section>';
 if($d['private_included']){
  $h.='<section><h2>Saved ChatGPT projects and conversations</h2><ul>';
  foreach($d['private_links']as$r)$h.='<li><a href="'.$e($r['url']).'" target="_blank" rel="noopener noreferrer">'.$e($r['title']).'</a> · '.$e($r['entity']).'</li>';
  $h.='</ul><p>Only shortcuts explicitly retained in the dashboard at export time are included. Open native ChatGPT for the complete original workspace. Local archive is not a native project deletion.</p></section>';
 }
 if($d['deadlines_included']){
  $label=portfolio_entities()[$d['entity']]??'Selected context';
  $h.='<section><h2>Open commitments · '.$e($label).'</h2><p>As of '.$generated.'. Saved local records only; no live refresh, meeting details, provider credentials or financial evidence. Never assume current status from this snapshot.</p><table><thead><tr><th>Commitment / local reference</th><th>Original deadline</th></tr></thead><tbody>';
  foreach($d['rows']as$r)$h.='<tr><td>'.$e($r['title']).'<br><small>Reference: '.$e($r['id']).'</small></td><td>'.$e($r['due']!==''?$r['due'].' · '.$r['timezone'].' · '.$r['deadline']:'No recorded date').'</td></tr>';
  $h.='</tbody></table><p>'.count($d['rows']).' open commitment(s) retained at export. Other modules and later changes are not included.</p></section>';
 }
 $h.='<section><h2>Work during an outage</h2><ol><li>Open native ChatGPT or the original application directly. Continue your existing project; do not duplicate its records.</li><li>Keep original evidence and due dates. Record what was actually done, what remains open and any uncertain external outcome in your existing project or a protected local note.</li><li>Give each recovery item a stable reference (for example WN-20261211-01); reuse that reference for the same item. Keep the original native conversation address if relevant.</li><li>After recovery, inspect authoritative records and use the private continuity review. Link to an existing commitment, retain evidence only, or create an explicitly reviewed new local commitment. Do not blindly repeat a calendar, publication, payment or mail operation.</li></ol><pre>Recovery reference:\nOrganisation:\nOriginal native ChatGPT conversation address (optional):\nReviewed item / next action:\nResponsible person:\nOriginal due date and timezone:\nEvidence and what is still unresolved:\nExisting commitment reference (if known):</pre><p>Copy this template into your existing native project or protected local note. The file itself does not store new entries. Institutional mailbox replies, forwards and acknowledgements remain with Isaac; no automatic correspondence or replay is permitted.</p><p><a href="https://www.waithakandegwa.com/write/continuity" target="_blank" rel="noopener noreferrer">Open continuity and recovery when the dashboard is available</a></p></section></body></html>';
 return $h;
}
function continuity_receipt_key(int $uid,string $id):string {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 return 'continuity.receipt.'.$uid.'.'.followup_id($id);
}
function continuity_receipts(int $uid):array {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 $rows=array_values(array_filter(comm_records('continuity.receipt.'.$uid,2000),static fn($r)=>(int)($r['owner']??0)===$uid));
 usort($rows,static fn($a,$b)=>[$b['at'],$b['id']]<=>[$a['at'],$a['id']]);return $rows;
}
function continuity_fields(int $uid,array $in):array {
 $reference=$in['reference']??null;
 if(!is_string($reference)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{5,79}$/D',$reference))throw new InvalidArgumentException('Use a stable recovery reference of 6–80 letters, numbers, dots, hyphens or underscores.');
 $reference=strtolower($reference);
 $source=$in['native_source']??'';$native=null;
 if($source!==''){$native=chatlaunch_url($source);if($native['kind']!=='conversation')throw new InvalidArgumentException('Use the original conversation address, not a project or share link.');}
 $entity=portfolio_context($in['entity']??null);
 $due=$in['due']??'';if($due!=='')$due=comm_date($due);
 return ['reference'=>$reference,'native'=>$native,'title'=>chatlaunch_label($in['title']??'','Reviewed item',240,true),'responsible'=>chatlaunch_label($in['responsible']??'','Responsible person',180),'entity'=>$entity,'due'=>$due,'timezone'=>comm_zone($in['timezone']??followup_timezone($uid))->getName(),'evidence'=>chatlaunch_label($in['evidence']??'','Recovery evidence',2000,true)];
}
function continuity_identity(int $uid,string $reference):string {return substr(hash('sha256','continuity|'.$uid.'|'.$reference),0,32);}
function continuity_digest(array $fields):string {return hash('sha256',json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
function continuity_matches(int $uid,array $fields):array {
 $rows=[];foreach(followup_rows($uid)as$r)if(portfolio_record_context($r)===$fields['entity']&&mb_strtolower(trim($r['title']))===mb_strtolower(trim($fields['title'])))$rows[]=$r;
 return $rows;
}
function continuity_preview(int $uid,array $in,int $now):array {
 $fields=continuity_fields($uid,$in);$id=continuity_identity($uid,$fields['reference']);$digest=continuity_digest($fields);
 return comm_lock('followup.'.$uid,function()use($uid,$now,$fields,$id,$digest){
  $prior=comm_get(continuity_receipt_key($uid,$id));
  if($prior){
   if((int)($prior['owner']??0)!==$uid||!hash_equals($prior['digest'],$digest))throw new RuntimeException('This recovery reference already records different evidence. Open the retained receipt; use a new reference only for a distinct item.');
   return ['receipt'=>$prior];
  }
  $matches=continuity_matches($uid,$fields);
  $p=['owner'=>$uid,'id'=>$id,'fields'=>$fields,'digest'=>$digest,'revision'=>bin2hex(random_bytes(16)),'expires'=>$now+900];
  comm_put('continuity.preview.'.$uid,$p);
  return ['preview'=>$p,'matches'=>array_slice($matches,0,25),'match_count'=>count($matches)];
 });
}
function continuity_commit(int $uid,array $in,int $now):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm that you reviewed authoritative records and the chosen local recovery decision.');
 $mode=$in['disposition']??null;if(!in_array($mode,['evidence','link','new'],true))throw new InvalidArgumentException('Choose a recovery decision.');
 $revision=followup_id($in['revision']??null);$existing=$mode==='link'?followup_id($in['existing']??null):null;
 return comm_lock('followup.'.$uid,function()use($uid,$in,$now,$mode,$revision,$existing){
  $p=comm_get('continuity.preview.'.$uid);
  if(($p['owner']??null)!==$uid||($p['revision']??'')!==$revision||($p['expires']??0)<$now||!hash_equals($p['digest'],continuity_digest($p['fields'])))throw new RuntimeException('The recovery review expired or changed. Prepare the exact item again.');
  $f=$p['fields'];$id=$p['id'];$key=continuity_receipt_key($uid,$id);
  $prior=comm_get($key);
  if($prior){
   if(($prior['owner']??null)!==$uid||!hash_equals($prior['digest'],$p['digest'])||$prior['disposition']!==$mode||($mode==='link'&&$prior['commitment']!==$existing))throw new RuntimeException('The reference has already been retained with a different decision. Review the original receipt.');
   return $prior;
  }
  if(count(continuity_receipts($uid))>=2000)throw new RuntimeException('The retained recovery register has reached its capacity. Existing evidence remains unchanged.');
  $commitment=null;
  if($mode==='link'){
   $r=followup_owned($uid,$existing);
   if(portfolio_record_context($r)!==$f['entity'])throw new InvalidArgumentException('Link only an existing commitment in the same organisation context.');
   $commitment=$r['id'];
  }elseif($mode==='new'){
   if(continuity_matches($uid,$f)&&($in['distinct']??'')!=='1')throw new InvalidArgumentException('A matching local title exists. Link the existing record or explicitly confirm this is a distinct obligation.');
   followup_capacity($uid,1);$commitment=substr(hash('sha256','continuity-commitment|'.$uid.'|'.$id),0,32);
   if(comm_get(followup_key($uid,$commitment)))throw new RuntimeException('Existing recovery commitment identity needs review.');
  }
  $receipt=['id'=>$id,'owner'=>$uid,'fields'=>$f,'digest'=>$p['digest'],'disposition'=>$mode,'commitment'=>$commitment,'at'=>$now];
  return followup_atomic(function()use($uid,$key,$receipt,$mode,$commitment,$f,$id,$now){
   if($mode==='new'){
    $r=['id'=>$commitment,'user'=>$uid,'kind'=>'manual','title'=>$f['title'],'responsible'=>$f['responsible'],'due'=>$f['due'],'timezone'=>$f['timezone'],'entity'=>$f['entity'],'state'=>'open','version'=>1,'created'=>$now,'updated'=>$now,'source'=>null,'recovery_source'=>['receipt'=>$id,'reference'=>$f['reference']],'history'=>[['state'=>'open','at'=>$now,'reason'=>'Explicitly reviewed recovery commitment; external outcome not inferred']]];
    comm_put(followup_key($uid,$commitment),$r);
   }
   comm_put($key,$receipt);return $receipt;
  });
 });
}
function continuity_dispatch(string $path):bool {
 if($path!=='/write/continuity')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$review=null;
 if(is_post()){verify_csrf();try{
  if(!journeys_rate_limit('continuity',(string)$uid,60,3600))throw new RuntimeException('Continuity request limit reached.');
  $action=$_POST['action']??'';
  if($action==='export'){
   $format=$_POST['format']??'';
   if(!in_array($format,['html','bookmarks'],true))throw new InvalidArgumentException('Choose an offline page or browser bookmark file.');
   if($format==='bookmarks'&&($_POST['deadlines']??'')==='1')throw new InvalidArgumentException('Choose the offline page for a deadline snapshot.');
   $d=continuity_export_data($uid,$_POST,time());$body=$format==='bookmarks'?continuity_bookmarks($d):continuity_html($d);
   header('Content-Type: text/html; charset=UTF-8');
   header('Content-Disposition: attachment; filename="waithaka-'.($format==='bookmarks'?'bookmarks':'continuity').'-'.gmdate('Ymd').'.html"');
   header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'; sandbox");
   header('X-Content-Type-Options: nosniff');echo $body;return true;
  }
  if($action==='preview')$review=continuity_preview($uid,$_POST,time());
  elseif($action==='commit'){
   $receipt=continuity_commit($uid,$_POST,time());flash('success','Recovery evidence retained. No external action was replayed.');
   redirect(url('/write/continuity?receipt='.$receipt['id']));
  }else throw new InvalidArgumentException('Choose a continuity action.');
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The continuity action could not be completed. Existing records remain unchanged.';}}
 $receipt=null;if(isset($_GET['receipt']))try{$receipt=comm_get(continuity_receipt_key($uid,followup_id($_GET['receipt'])));if(!$receipt||(int)($receipt['owner']??0)!==$uid){not_found();return true;}}catch(InvalidArgumentException){not_found();return true;}
 $rows=[];try{$rows=continuity_receipts($uid);}catch(Throwable){$error='Retained recovery records are unavailable. Do not assume the register is empty.';}
 render_write('continuity',['writeTitle'=>'Independent workspace & recovery','review'=>$review,'receipts'=>$rows,'receipt'=>$receipt,'zone'=>followup_timezone($uid),'error'=>$error]);return true;
}
