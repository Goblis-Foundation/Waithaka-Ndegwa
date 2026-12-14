<?php
declare(strict_types=1);
require_once __DIR__.'/meeting_artifact_watch.php';
require_once __DIR__.'/meeting_retention.php';
require_once __DIR__.'/meeting_zoom_transcript.php';

/** Separate owner-delegated artifact grants. Keep ordinary schedule access unchanged.
 * Only exact selected artifact text is retained, never arbitrary provider links/tokens. */
function mart_services():array {
 return [
  'meetings_zoom_recordings'=>['provider'=>'zoom','name'=>'Zoom cloud recording inventory','scopes'=>['user:read:user','cloud_recording:read:list_user_recordings'],'description'=>'Read your own cloud recording file inventory. No file download or recording settings changes. Requires eligible paid Zoom account with cloud recording enabled.'],
  'meetings_zoom_transcripts'=>['provider'=>'zoom','name'=>'Zoom selected meeting transcript','scopes'=>['user:read:user','cloud_recording:read:meeting_transcript'],'description'=>'Read and retain a selected existing transcript for an exact meeting instance hosted by your confirmed Zoom account. No recording, video or meeting changes. Separate read-only grant.'],
  'meetings_webex_transcripts'=>['provider'=>'webex','name'=>'Webex meeting transcripts','scopes'=>['spark:people_read','meeting:transcripts_read'],'description'=>'Read and privately retain a selected existing transcript from one accessible meeting instance. No meeting or transcript edits.'],
  'meetings_microsoft_transcripts'=>['provider'=>'microsoft','name'=>'Teams meeting transcripts','scopes'=>['User.Read','OnlineMeetings.Read','OnlineMeetingTranscript.Read.All','offline_access'],'description'=>'Work or school account only: resolve a selected Teams join URL and read an eligible transcript. Tenant administrator consent and transcript access settings apply. No organization-wide app-only access.']
 ];
}
function mart_definition(string $service):?array {
 $d=mart_services()[$service]??null;return $d?$d+meetings_providers()[$d['provider']]:null;
}
function mart_scope_check(string $service,array $scopes):void {
 $d=mart_services()[$service]??throw new InvalidArgumentException('Choose a meeting artifact connection.');
 $actual=array_map('strtolower',array_filter($scopes,'is_string'));$required=array_map('strtolower',$d['scopes']);
 foreach($required as$s)if($s!=='offline_access'&&!in_array($s,$actual,true))throw new RuntimeException('A required artifact read permission is missing. Review the separate account connection.');
 $allowed=array_merge($required,['openid','profile','email']);
 foreach($actual as$s)if(!in_array($s,$allowed,true))throw new RuntimeException('The artifact app returned additional permissions. Configure its separate app for only the listed read permissions.');
}
function mart_ready(string $service,int $uid):array {
 $d=mart_services()[$service]??throw new InvalidArgumentException('Choose an artifact provider.');
 $c=publishing_connection($service);
 if($uid<1||!$c||($c['status']??'')!=='connected'||(int)($c['connected_by']??0)!==$uid||($c['provider']??'')!==$d['provider']||empty($c['external_id'])||$c['selected_resource']!==$c['external_id'])throw new RuntimeException('Connect and confirm your separate artifact account first.');
 mart_scope_check($service,publishing_decode($c['scopes_json']??'[]'));return $c;
}
function mart_fingerprint(array $c):string {
 $client=publishing_service_client($c['service']);
 return hash('sha256',publishing_json([$c['id'],$c['service'],$c['provider'],$c['external_id'],$c['selected_resource'],$c['connected_by'],$c['verified_at'],$c['scopes_json'],hash('sha256',$client['client_id'].'|'.$client['client_secret'])]));
}
function mart_bound(string $service,int $uid,string $fingerprint):array {
 $c=mart_ready($service,$uid);if(!hash_equals(mart_fingerprint($c),$fingerprint))throw new RuntimeException('The artifact account or grant changed. Read the selected source again.');return $c;
}
function mart_id(mixed $id):string {
 if(!is_string($id)||!preg_match('~^[A-Za-z0-9_+=-]{1,1024}$~D',$id))throw new InvalidArgumentException('Choose a supported exact provider resource ID.');return $id;
}
function mart_query(string $base,array $query):string {return $base.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);}
function mart_json(callable $http,string $url,array $headers):array {
 $r=$http('GET',$url,$headers);$data=$r['data']??null;
 if(($r['status']??200)!==200||!is_array($data)||isset($data['error'])||strlen(publishing_json($data))>1500000)throw new RuntimeException('The provider returned an unavailable or oversized artifact response.');
 return ['data'=>$data,'headers'=>$r['headers']??[]];
}
function mart_list(array $response,string $key,int $max=100):array {
 $rows=$response['data'][$key]??null;
 if(!is_array($rows)||!array_is_list($rows)||count($rows)>$max)throw new RuntimeException('The provider returned an invalid or oversized artifact list.');
 foreach($rows as$r)if(!is_array($r))throw new RuntimeException('The provider returned an invalid artifact.');
 return $rows;
}
function mart_limited(array $r):bool {
 return !empty($r['data']['next_page_token'])||!empty($r['data']['@odata.nextLink'])||!empty($r['headers']['link']);
}
function mart_headers(string $service,int $uid,string $fingerprint,callable $http,?callable $token=null):array {
 $c=mart_bound($service,$uid,$fingerprint);$d=mart_services()[$service];$access=$token?$token($c):meetings_access_token($d['provider'],$uid,$service);
 $h=publishing_bearer($access);mart_bound($service,$uid,$fingerprint);
 $endpoint=match($d['provider']){'zoom'=>'https://api.zoom.us/v2/users/me','webex'=>'https://webexapis.com/v1/people/me','microsoft'=>'https://graph.microsoft.com/v1.0/me?$select=id'};
 $who=mart_json($http,$endpoint,$h)['data'];
 if(!is_string($who['id']??null)||!hash_equals((string)$c['external_id'],$who['id']))throw new RuntimeException('The provider returned a different account. Nothing was retained.');
 return $h;
}
function mart_label(mixed $v,string $fallback):string {
 if(!is_string($v)||trim($v)===''||!mb_check_encoding($v,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$v))return $fallback;
 return mb_substr($v,0,240);
}
function mart_timestamp(mixed $v):string {
 if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:\d{2})$/D',$v)||meeting_bridge_time($v,'UTC')===null)return '';
 return $v;
}
function mart_stage_key(string $service,int $uid):string {
 if(!isset(mart_services()[$service])||$uid<1)throw new InvalidArgumentException('Choose an artifact provider.');return 'meeting.artifacts.preview.'.$uid.'.'.$service;
}
function mart_discover(string $service,int $uid,array $in,?callable $http=null,?callable $token=null,bool $retainPreview=true,?string $expectedFingerprint=null,?string $expectedMeeting=null):array {
 $http??='publishing_http';$c=mart_ready($service,$uid);$fingerprint=mart_fingerprint($c);if($expectedFingerprint!==null&&!hash_equals($fingerprint,$expectedFingerprint))throw new RuntimeException('The artifact account or grant changed. Review the connection again.');$p=$c['provider'];$meeting='';$title='';$rows=[];$limited=false;
 // Validate user selection before any network operation. Never fetch a pasted URL.
 if($p==='webex')$meeting=mart_id($in['meeting']??null);
 if($service==='meetings_zoom_transcripts')$meeting=mart_zoom_uuid($in['meeting']??null);
 if($p==='microsoft'){
  $join=$in['join']??null;if(!is_string($join)||$join===''||strlen($join)>2000)throw new InvalidArgumentException('Paste the exact Teams meeting participant join URL.');
  meetings_link($join,'microsoft');$host=strtolower((string)parse_url($join,PHP_URL_HOST));
  if(!in_array($host,['teams.microsoft.com','teams.cloud.microsoft'],true))throw new InvalidArgumentException('Use an eligible work or school Teams meeting link.');
 }
 $h=mart_headers($service,$uid,$fingerprint,$http,$token);
 if($service==='meetings_zoom_transcripts'){
  $row=mart_zoom_metadata($meeting,$c,$h,$http);unset($row['url']);
  $key=hash('sha256',publishing_json([$service,$c['external_id'],$meeting,$row['id']]));$rows[$key]=$row;
  $preview=['owner'=>$uid,'service'=>$service,'provider'=>$p,'account'=>$c['display_name'],'fingerprint'=>$fingerprint,'meeting'=>$meeting,'rows'=>$rows,'limited'=>false,'observed'=>time(),'expires'=>time()+600,'revision'=>bin2hex(random_bytes(16))];
  mart_bound($service,$uid,$fingerprint);if($retainPreview)comm_lock('meeting.artifacts.'.$uid.'.'.$service,function()use($service,$uid,$preview){mart_bound($service,$uid,$preview['fingerprint']);comm_put(mart_stage_key($service,$uid),$preview);});return $preview;
 }
 if($p==='zoom'){
  $from=gmdate('Y-m-d',time()-6*86400);$to=gmdate('Y-m-d');
  $r=mart_json($http,mart_query('https://api.zoom.us/v2/users/me/recordings',['from'=>$from,'to'=>$to,'page_size'=>30]),$h);$limited=mart_limited($r);
  foreach(mart_list($r,'meetings',30)as$m){
   $files=$m['recording_files']??[];if(!is_array($files)||!array_is_list($files)||count($files)>200)throw new RuntimeException('The provider returned an invalid recording file inventory.');
   $types=[];foreach($files as$f){if(!is_array($f))throw new RuntimeException('The provider returned an invalid recording file.');$type=mart_label($f['file_type']??null,'Unknown');$status=mart_label($f['status']??null,'Unknown');$types[]=['type'=>$type,'status'=>$status];}
   $row=['title'=>mart_label($m['topic']??null,'Zoom recording'),'created'=>mart_timestamp($m['start_time']??null),'files'=>$types];
   try{$row['uuid']=mart_zoom_uuid($m['uuid']??null);}catch(InvalidArgumentException){}
   $rows[]=$row;
  }
  mart_bound($service,$uid,$fingerprint);
  return ['provider'=>$p,'account'=>$c['display_name'],'observed'=>time(),'rows'=>$rows,'limited'=>$limited,'from'=>$from,'to'=>$to];
 }
 if($p==='microsoft'){
  // OData string escaping plus RFC3986 encoding, no URL follows or user-controlled endpoint.
  $r=mart_json($http,mart_query('https://graph.microsoft.com/v1.0/me/onlineMeetings',['$filter'=>"JoinWebUrl eq '".str_replace("'","''",$join)."'"]),$h);
  $found=mart_list($r,'value',10);if(count($found)!==1||mart_limited($r)||($found[0]['joinWebUrl']??null)!==$join)throw new RuntimeException('The exact Teams meeting could not be resolved uniquely by this account.');
  $meeting=mart_id($found[0]['id']??null);if($expectedMeeting!==null&&!hash_equals($expectedMeeting,$meeting))throw new RuntimeException('The original join URL resolved to a different meeting.');$title=mart_label($found[0]['subject']??null,'Teams meeting transcript');
  $r=mart_json($http,'https://graph.microsoft.com/v1.0/me/onlineMeetings/'.rawurlencode($meeting).'/transcripts',$h);$items=mart_list($r,'value');
 }else{
  $r=mart_json($http,mart_query('https://webexapis.com/v1/meetingTranscripts',['meetingId'=>$meeting,'max'=>100]),$h);$items=mart_list($r,'items');$title='Webex meeting transcript';
 }
 $limited=mart_limited($r);$seen=[];
 foreach($items as$m){
  $id=mart_id($m['id']??null);if(isset($seen[$id])||($p==='webex'&&($m['meetingId']??null)!==$meeting)||($p==='microsoft'&&isset($m['meetingId'])&&$m['meetingId']!==$meeting))throw new RuntimeException('The provider returned inconsistent meeting artifact references.');
  $seen[$id]=true;$created=mart_timestamp($p==='webex'?($m['startTime']??null):($m['createdDateTime']??null));
  $key=hash('sha256',publishing_json([$service,$c['external_id'],$meeting,$id]));
  $rows[$key]=['id'=>$id,'title'=>$title,'created'=>$created];
 }
 $preview=['owner'=>$uid,'service'=>$service,'provider'=>$p,'account'=>$c['display_name'],'fingerprint'=>$fingerprint,'meeting'=>$meeting,'rows'=>$rows,'limited'=>$limited,'observed'=>time(),'expires'=>time()+600,'revision'=>bin2hex(random_bytes(16))];
 mart_bound($service,$uid,$fingerprint);if($retainPreview)comm_lock('meeting.artifacts.'.$uid.'.'.$service,function()use($service,$uid,$preview){mart_bound($service,$uid,$preview['fingerprint']);comm_put(mart_stage_key($service,$uid),$preview);});
 return $preview;
}
function mart_content_request(string $service,string $meeting,string $id,string $format):array {
 if($service==='meetings_zoom_transcripts'){
  if($format!=='vtt'||mart_zoom_uuid($meeting)!==mart_zoom_uuid($id))throw new InvalidArgumentException('Choose the exact Zoom transcript and WebVTT format.');
  return ['url'=>mart_zoom_transcript_endpoint($meeting),'accept'=>'text/vtt, text/plain, application/octet-stream'];
 }
 $meeting=mart_id($meeting);$id=mart_id($id);
 if($service==='meetings_webex_transcripts'&&$format==='vtt')return ['url'=>mart_query('https://webexapis.com/v1/meetingTranscripts/'.rawurlencode($id).'/download',['meetingId'=>$meeting,'format'=>'vtt']),'accept'=>'text/vtt, text/plain, application/octet-stream'];
 if($service==='meetings_microsoft_transcripts'&&in_array($format,['vtt','unattributed'],true))return ['url'=>'https://graph.microsoft.com/v1.0/me/onlineMeetings/'.rawurlencode($meeting).'/transcripts/'.rawurlencode($id).'/content','accept'=>$format==='vtt'?'text/vtt':'application/vnd.microsoft.graph.transcript+text'];
 throw new InvalidArgumentException('Choose a supported transcript format.');
}
/** Fixed official GET endpoint, no redirect or returned download URL following.
 * Limit raw content to the existing inbox text limits. Never expose error bodies. */
function mart_text_http(string $service,string $meeting,string $id,string $format,array $headers):array {
 if($service==='meetings_zoom_transcripts')throw new RuntimeException('Zoom requires a fresh exact transcript metadata read.');
 return mart_bounded_text_http(mart_content_request($service,$meeting,$id,$format),$headers);
}
function mart_bounded_text_http(array $spec,array $headers):array{
 $raw='';$tooLarge=false;$headerBytes=0;
 $ch=curl_init($spec['url']);if($ch===false)throw new RuntimeException('Transcript retrieval is unavailable.');
 $headers[]='Accept: '.$spec['accept'];
 curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$raw,&$tooLarge):int{
  if(strlen($raw)+strlen($chunk)>200000){$tooLarge=true;return 0;}$raw.=$chunk;return strlen($chunk);
 },CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$headerBytes):int{$headerBytes+=strlen($line);return $headerBytes<=65536?strlen($line):0;}]);
 try{$ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);}finally{curl_close($ch);}
 if($tooLarge)throw new RuntimeException('The transcript exceeds 200 KB. Download and split it in the original provider; nothing was retained.');
 if($ok===false||$status!==200)throw new RuntimeException('Transcript content could not be retrieved (HTTP '.$status.'). Check the selected account, format, licence and provider policy. No content was retained.');
 return ['bytes'=>$raw,'type'=>$type];
}
function mart_content_validate(array $content,string $format):string {
 $raw=$content['bytes']??null;$mime=strtolower(trim(explode(';',(string)($content['type']??''))[0]));
 if(!is_string($raw)||trim($raw)===''||strlen($raw)>200000||!in_array($mime,$format==='unattributed'?['application/vnd.microsoft.graph.transcript+text']:['text/vtt','text/plain','application/octet-stream'],true))throw new RuntimeException('The provider did not return a supported bounded transcript.');
 docbox_text($raw);$text=str_starts_with($raw,"\xEF\xBB\xBF")?substr($raw,3):$raw;
 if($format==='vtt'&&(!preg_match('/^WEBVTT(?:[ \t][^\r\n]*)?\r?\n/',$text)||!preg_match('/\d{2}:\d{2}(?::\d{2})?\.\d{3}\s+-->\s+\d{2}:\d{2}(?::\d{2})?\.\d{3}/',$text)))throw new RuntimeException('The selected transcript is not a readable WebVTT file.');
 return $raw;
}
function mart_import(string $service,int $uid,array $in,?callable $http=null,?callable $token=null,?callable $textHttp=null,?array $authorizedStage=null,?callable $guard=null):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm authorised private retention of this exact transcript.');
 $entity=portfolio_context($in['entity']??null);$key=$in['selection']??null;$revision=$in['revision']??null;$format=$in['format']??null;
 if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||!is_string($revision)||!is_string($format))throw new InvalidArgumentException('Review the current transcript selection.');
 return comm_lock('meeting.artifacts.'.$uid.'.'.$service,function()use($service,$uid,$entity,$key,$revision,$format,$http,$token,$textHttp,$authorizedStage,$guard){
  if($guard)$guard();
  $stage=$authorizedStage??comm_get(mart_stage_key($service,$uid));if((int)($stage['owner']??0)!==$uid||($stage['service']??'')!==$service||($stage['revision']??'')!==$revision||($stage['expires']??0)<time()||!isset($stage['rows'][$key]))throw new RuntimeException('The artifact selection expired or changed. Read the list again.');
  $row=$stage['rows'][$key];$c=mart_bound($service,$uid,$stage['fingerprint']);mart_content_request($service,$stage['meeting'],$row['id'],$format);
  $reference=hash('sha256',publishing_json([$service,$c['external_id'],$stage['meeting'],$row['id'],$format]));
  $request=substr(hash('sha256','provider-transcript|'.$reference.'|'.$entity),0,32);$docId=substr(hash('sha256','docbox|'.$uid.'|'.$request),0,32);
  $prior=comm_get(docbox_key($uid,$docId));if($prior){
   $d=docbox_owned($uid,$docId);if(($d['provider_source']['reference']??'')!==$reference||$d['entity']!==$entity)throw new RuntimeException('The saved source identity does not match this selection.');
   docbox_bytes($d);return $d;
  }
  $http??='publishing_http';$h=mart_headers($service,$uid,$stage['fingerprint'],$http,$token);
  if($guard)$guard();
  if($service==='meetings_zoom_transcripts'){
   $fresh=mart_zoom_metadata($stage['meeting'],$c,$h,$http);mart_bound($service,$uid,$stage['fingerprint']);if($guard)$guard();
   $content=$textHttp?$textHttp($service,$stage['meeting'],$row['id'],$format,$h,$fresh['url']):mart_bounded_text_http(['url'=>$fresh['url'],'accept'=>'text/vtt, text/plain, application/octet-stream'],$h);
  }else{$content=($textHttp??'mart_text_http')($service,$stage['meeting'],$row['id'],$format,$h);}
  $bytes=mart_content_validate($content,$format);mart_bound($service,$uid,$stage['fingerprint']);if($guard)$guard();
  $source=['provider'=>$stage['provider'],'reference'=>$reference,'format'=>$format,'created'=>$row['created'],'observed'=>time(),'account_fingerprint'=>hash('sha256',$c['external_id'])];
  // Original bytes are retained with a server-derived source identity, not an edited AI summary.
  return docbox_store($uid,['storage_consent'=>'1','request_id'=>$request,'entity'=>$entity,'title'=>$row['title']],$bytes,'provider-transcript.txt',false,$source);
 });
}
function mart_dispatch(string $path):bool {
 if($path!=='/write/meetings/artifacts')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'Owner access required.';return true;}
 $report=null;$error='';
 if(is_post()){verify_csrf();try{
  if(!journeys_rate_limit('meeting-artifacts',(string)$uid,12,3600))throw new RuntimeException('Artifact request limit reached.');
  $action=$_POST['action']??null;
  if(in_array($action,['retention-queue','retention-cancel'],true)){mart_retention_change($uid,$_POST,time());redirect(url('/write/meetings/artifacts#transcript-retention'));}
  if(in_array($action,['watch-create','watch-pause','watch-renew'],true)){mart_watch_change($uid,$_POST,time());redirect(url('/write/meetings/artifacts#artifact-watches'));}
  if($action==='teams-event-review'){$report=teams_notice_review($uid,$_POST);}
  elseif($action==='webex-event-review'){$report=webex_notice_review($uid,$_POST);}
  elseif($action==='event-review'){$report=zoom_notice_review($uid,$_POST);}
  elseif($action==='watch-review'){$report=mart_watch_review($uid,$_POST);}
  else{
  $service=$_POST['service']??null;if(!is_string($service)||!isset(mart_services()[$service]))throw new InvalidArgumentException('Choose a supported provider.');
  if(($_POST['action']??'')==='discover')$report=mart_discover($service,$uid,$_POST);
  elseif(($_POST['action']??'')==='import'){$d=mart_import($service,$uid,$_POST);flash('success','Selected transcript retained privately. No AI call or meeting change was made.');redirect(url('/write/documents?id='.$d['id']));}
  else throw new InvalidArgumentException('Choose an artifact action.');
  }
 }catch(InvalidArgumentException|RuntimeException $e){$error=get_class($e)===RuntimeException::class||$e instanceof InvalidArgumentException?$e->getMessage():'The provider could not complete this artifact request. Check account eligibility and permissions.';}}
 $connections=[];foreach(mart_services()as$s=>$def){try{$connections[$s]=mart_ready($s,$uid);}catch(RuntimeException){$connections[$s]=null;}}
 $retention=null;try{$retention=mart_retention_rows($uid);}catch(Throwable){}
 $watches=null;$watchGoogle=null;try{$watches=mart_watch_rows($uid);}catch(Throwable){}
 try{$watchGoogle=mart_watch_binding('google',$uid);}catch(Throwable){}
 render_write('meeting_artifacts',['writeTitle'=>'Meeting artifacts','connections'=>$connections,'report'=>$report,'error'=>$error,'watches'=>$watches,'watchGoogle'=>$watchGoogle,'retention'=>$retention]);return true;
}
