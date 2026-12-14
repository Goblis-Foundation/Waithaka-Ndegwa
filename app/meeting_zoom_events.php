<?php
declare(strict_types=1);

/** One selected Zoom occurrence's signed transcript-ready notice. A notice
 * is not provider-fetched artifact evidence or authorization to download. */
function zoom_notice_enabled():bool{return getenv('WAITHAKA_ZOOM_EVENT_ENABLED')==='1';}
function zoom_notice_config():array{
 if(!zoom_notice_enabled())throw new RuntimeException('Zoom event intake disabled.');
 $secret=getenv('WAITHAKA_ZOOM_EVENT_SECRET');$account=getenv('WAITHAKA_ZOOM_EVENT_ACCOUNT_ID');$owner=getenv('WAITHAKA_ZOOM_EVENT_OWNER_ID');
 if(!is_string($secret)||strlen($secret)<16||strlen($secret)>256||preg_match('/[\x00-\x20\x7f]/',$secret)||!is_string($account)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$account)||!is_string($owner)||!preg_match('/^[1-9][0-9]{0,9}$/D',$owner))throw new RuntimeException('Configure the separate Zoom event secret, account and local owner.');
 return ['secret'=>$secret,'account'=>$account,'owner'=>(int)$owner];
}
function zoom_notice_signature(string $raw,mixed $timestamp,mixed $signature,string $secret,int $now):bool{
 return strlen($raw)>0&&strlen($raw)<=262144&&is_string($timestamp)&&preg_match('/^[1-9][0-9]{9}$/D',$timestamp)&&abs($now-(int)$timestamp)<=300&&is_string($signature)&&preg_match('/^v0=[a-f0-9]{64}$/D',$signature)&&hash_equals('v0='.hash_hmac('sha256','v0:'.$timestamp.':'.$raw,$secret),$signature);
}
function zoom_notice_parse(string $raw):array{
 $d=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
 if(!is_array($d)||!is_string($d['event']??null)||strlen($d['event'])>100||!is_array($d['payload']??null))throw new InvalidArgumentException('Invalid event envelope.');
 return $d;
}
function zoom_notice_challenge(array $d,string $secret):array{
 $plain=$d['payload']['plainToken']??null;
 if(($d['event']??null)!=='endpoint.url_validation'||!is_string($plain)||!preg_match('/^[A-Za-z0-9_-]{1,256}$/D',$plain))throw new InvalidArgumentException('Invalid validation challenge.');
 return ['plainToken'=>$plain,'encryptedToken'=>hash_hmac('sha256',$plain,$secret)];
}
function zoom_notice_project(array $d,int $now):?array{
 if(($d['event']??null)!=='recording.transcript_completed')return null;
 $p=$d['payload'];$o=$p['object']??null;$ts=$d['event_ts']??null;
 if(!is_array($o)||!is_int($ts)||$ts<=0||$ts>($now+300)*1000||$ts<($now-7*86400)*1000)throw new InvalidArgumentException('Invalid transcript notice timestamp.');
 $account=$p['account_id']??null;$host=$o['host_id']??null;
 foreach([$account,$host]as$id)if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$id))throw new InvalidArgumentException('Invalid notice identity.');
 // Never project URLs, download tokens, titles, participant details,
 // recording file lists, or any other content from this signed envelope.
 return ['account'=>$account,'host'=>$host,'uuid'=>mart_zoom_uuid($o['uuid']??null),'event_ts'=>$ts];
}
function zoom_notice_key(int $uid):string{return 'meeting.zoom.events.'.$uid;}
function zoom_notice_binding(int $uid,array $cfg):array{
 mart_watch_owner($uid);
 if($uid!==$cfg['owner'])throw new RuntimeException('The event endpoint is bound to a different local owner.');
 $c=mart_ready('meetings_zoom_transcripts',$uid);
 if(!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',(string)$c['external_id']))throw new RuntimeException('Confirm the exact Zoom host identity.');
 $grant=mart_fingerprint($c);
 return ['host'=>(string)$c['external_id'],'grant_fingerprint'=>$grant,'fingerprint'=>hash_hmac('sha256',publishing_json([$uid,$cfg['account'],$grant]),$cfg['secret']),'account_label'=>mart_label($c['display_name']??null,'Confirmed Zoom account')];
}
function zoom_notice_rows(int $uid):array{
 mart_watch_owner($uid);$rows=comm_get(zoom_notice_key($uid),[]);
 if(count($rows)>30)throw new RuntimeException('The event register requires review.');
 return $rows;
}
function zoom_notice_change(int $uid,array $in,int $now):array{
 mart_watch_owner($uid);$action=$in['action']??null;
 if(!in_array($action,['authorize','pause'],true)||($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the exact local notification action.');
 return comm_lock(zoom_notice_key($uid),function()use($uid,$in,$now,$action){
  $rows=zoom_notice_rows($uid);
  if($action==='pause'){
   $id=mart_watch_id($in['id']??null);$r=$rows[$id]??null;
   if(!$r||$r['state']!=='authorized'||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Review the current notification authorization.');
   $r['state']='paused';$r['version']++;$r['paused']=$now;
  }else{
   $cfg=zoom_notice_config();$b=zoom_notice_binding($uid,$cfg);$uuid=mart_zoom_uuid($in['uuid']??null);$entity=portfolio_context($in['entity']??null);
   if($entity==='unassigned')throw new InvalidArgumentException('Choose an explicit organisation.');
   $id=substr(hash('sha256','zoom-notice|'.$uid.'|'.$uuid),0,32);
   if(isset($rows[$id]))throw new InvalidArgumentException('This exact occurrence already has a retained authorization. Review its receipt or use manual discovery.');
   if(count($rows)>=30)throw new RuntimeException('The register is full; preserve existing authorizations and receipts.');
   $r=['id'=>$id,'owner'=>$uid,'uuid'=>$uuid,'entity'=>$entity,'binding'=>$b['fingerprint'],'account'=>$b['account_label'],'state'=>'authorized','authorized'=>$now,'expires'=>$now+7*86400,'version'=>1,'receipt'=>null];
  }
  $rows[$id]=$r;comm_put(zoom_notice_key($uid),$rows);return $r;
 });
}
/** No provider call, watch renewal, download or message occurs here. Keep
 * one notice per occurrence, even when Zoom retries with another signature. */
function zoom_notice_accept(array $notice,array $cfg,int $now):bool{
 $uid=$cfg['owner'];
 if(!hash_equals($cfg['account'],$notice['account'])||$uid!==(int)(comm_config()['owner']??0))return false;
 $id=substr(hash('sha256','zoom-notice|'.$uid.'|'.$notice['uuid']),0,32);
 return comm_lock(zoom_notice_key($uid),function()use($uid,$id,$notice,$cfg,$now){
  $rows=zoom_notice_rows($uid);$r=$rows[$id]??null;
  if(!$r||$r['state']!=='authorized'||$r['expires']<=$now||$r['authorized']*1000>$notice['event_ts']||$r['expires']*1000<=$notice['event_ts']||$r['receipt']!==null)return false;
  // Re-read configured authorization and grant under the local receipt lock.
  $fresh=zoom_notice_config();
  if($fresh!==$cfg)return false;
  try{$b=zoom_notice_binding($uid,$fresh);}catch(Throwable){return false;}
  if(!hash_equals($r['binding'],$b['fingerprint'])||!hash_equals($b['host'],$notice['host']))return false;
  $r['receipt']=['event'=>'recording.transcript_completed','event_ts'=>$notice['event_ts'],'received'=>$now];
  $r['state']='received';$r['version']++;$rows[$id]=$r;comm_put(zoom_notice_key($uid),$rows);return true;
 });
}
function zoom_notice_receive(string $raw,mixed $timestamp,mixed $signature,int $now):array{
 $cfg=zoom_notice_config();
 if(!zoom_notice_signature($raw,$timestamp,$signature,$cfg['secret'],$now))return ['status'=>401];
 try{$d=zoom_notice_parse($raw);if($d['event']==='endpoint.url_validation')return ['status'=>200,'body'=>zoom_notice_challenge($d,$cfg['secret'])];$notice=zoom_notice_project($d,$now);}
 catch(JsonException|InvalidArgumentException){return ['status'=>400];}
 if($notice!==null)zoom_notice_accept($notice,$cfg,$now);
 return ['status'=>204];
}
function zoom_notice_webhook(string $path):bool{
 if($path!=='/hooks/zoom-meetings')return false;
 private_response_headers();header('Content-Type: application/json; charset=UTF-8');
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);header('Allow: POST');return true;}
 if(!zoom_notice_enabled()||app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'){http_response_code(404);return true;}
 if(strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json'){http_response_code(415);return true;}
 if((int)($_SERVER['CONTENT_LENGTH']??0)>262144){http_response_code(413);return true;}
 $raw=file_get_contents('php://input',false,null,0,262145);
 if(!is_string($raw)||strlen($raw)>262144){http_response_code(413);return true;}
 try{$r=zoom_notice_receive($raw,$_SERVER['HTTP_X_ZM_REQUEST_TIMESTAMP']??null,$_SERVER['HTTP_X_ZM_SIGNATURE']??null,time());http_response_code($r['status']);if(isset($r['body']))echo json_encode($r['body'],JSON_THROW_ON_ERROR);}
 catch(Throwable){http_response_code(503);header('Retry-After: 30');}
 return true;
}
function zoom_notice_review(int $uid,array $in,?callable $http=null,?callable $token=null):array{
 mart_watch_owner($uid);
 if(($in['confirm']??null)!=='1'||($http===null&&app_config('app_env')!=='production')||($http!==null&&app_config('app_env')==='production'))throw new InvalidArgumentException('Confirm a fresh authorized artifact read in the appropriate runtime.');
 $id=mart_watch_id($in['id']??null);$r=zoom_notice_rows($uid)[$id]??null;
 if(!$r||$r['state']!=='received'||!$r['receipt']||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Review the retained notification first.');
 $b=zoom_notice_binding($uid,zoom_notice_config());if(!hash_equals($r['binding'],$b['fingerprint']))throw new RuntimeException('The event account, grant or secret changed. Use the normal manual artifact read.');
 if($http!==null&&$token===null)throw new RuntimeException('Synthetic token provider required.');
 $report=mart_discover('meetings_zoom_transcripts',$uid,['meeting'=>$r['uuid']],$http,$token,true,$b['grant_fingerprint']);
 $report['watch_entity']=$r['entity'];return $report;
}
function zoom_notice_dispatch(string $path):bool{
 if($path!=='/write/meetings/events')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'Owner access required.';return true;}
 $error='';$ready=false;$rows=null;
 if(is_post()){verify_csrf();try{if(!journeys_rate_limit('zoom-event-authorization',(string)$uid,20,3600))throw new RuntimeException('Notification authorization limit reached.');if(($_POST['action']??null)==='authorize'&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))throw new RuntimeException('Event authorization is disabled outside the canonical production runtime.');if(in_array($_POST['action']??null,['meet-authorize','meet-pause'],true)){if($_POST['action']==='meet-authorize'&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))throw new RuntimeException('Event authorization is disabled outside production.');meet_notice_change($uid,$_POST,time());}elseif(in_array($_POST['action']??null,['webex-authorize','webex-pause'],true)){if($_POST['action']==='webex-authorize'&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))throw new RuntimeException('Event authorization is disabled outside production.');webex_notice_change($uid,$_POST,time());}elseif(in_array($_POST['action']??null,['teams-authorize','teams-pause'],true)){if($_POST['action']==='teams-authorize'&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))throw new RuntimeException('Event authorization is disabled outside production.');teams_notice_change($uid,$_POST,time());}else zoom_notice_change($uid,$_POST,time());redirect(url('/write/meetings/events'));}catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable){$error='The local notification authorization could not be changed. Review the dedicated configuration and retained records.';}}
 try{$rows=zoom_notice_rows($uid);zoom_notice_binding($uid,zoom_notice_config());$ready=app_config('app_env')==='production'&&base_url()==='https://www.waithakandegwa.com';}catch(Throwable){}
 $meetRows=null;$meetReady=false;$meetSpace='';try{$meetRows=meet_notice_rows($uid);$cfg=meet_notice_config();meet_notice_binding($uid,$cfg);$meetSpace=$cfg['space'];$meetReady=app_config('app_env')==='production'&&base_url()==='https://www.waithakandegwa.com';}catch(Throwable){}
 $webexRows=null;$webexReady=false;$webexInstance='';try{$webexRows=webex_notice_rows($uid);$cfg=webex_notice_config();webex_notice_binding($uid,$cfg);$webexInstance=$cfg['instance'];$webexReady=app_config('app_env')==='production'&&base_url()==='https://www.waithakandegwa.com';}catch(Throwable){}
 $teamsRows=null;$teamsReady=false;$teamsReviewReady=false;$teamsSelection=null;try{$teamsRows=teams_notice_rows($uid);$cfg=teams_notice_config();teams_notice_binding($uid,$cfg);$teamsSelection=['meeting'=>$cfg['meeting'],'subscription'=>$cfg['subscription'],'expires'=>$cfg['expiry']];$teamsReviewReady=app_config('app_env')==='production'&&base_url()==='https://www.waithakandegwa.com';$teamsReady=$teamsReviewReady&&$cfg['expiry']>time()&&$cfg['expiry']<=time()+259200;}catch(Throwable){}
 render_write('meeting_events',compact('error','ready','rows','meetRows','meetReady','meetSpace','webexRows','webexReady','webexInstance','teamsRows','teamsReady','teamsReviewReady','teamsSelection')+['writeTitle'=>'Meeting event notices']);return true;
}
