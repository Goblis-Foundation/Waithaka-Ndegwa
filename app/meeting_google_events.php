<?php
declare(strict_types=1);
require_once __DIR__.'/response_limits.php';
require_once __DIR__.'/google_meet.php';

/** Authenticated Google Pub/Sub push for one operator-provisioned Workspace
 * subscription, one meeting space, and individually approved conferences. */
function meet_notice_enabled():bool{return getenv('WAITHAKA_MEET_EVENT_ENABLED')==='1';}
function meet_notice_config():array{
 if(!meet_notice_enabled())throw new RuntimeException('Meet event intake disabled.');
 $cfg=[];foreach(['owner','email','subject','subscription','source','space']as$k){$v=getenv('WAITHAKA_MEET_EVENT_'.strtoupper($k));if(!is_string($v)||$v==='')throw new RuntimeException('Configure the dedicated Meet event delivery identity and subscription.');$cfg[$k]=$v;}
 if(!preg_match('/^[1-9][0-9]{0,9}$/D',$cfg['owner'])||!preg_match('/^[1-9][0-9]{9,29}$/D',$cfg['subject'])||!preg_match('/^[a-z0-9-]{1,63}@[a-z0-9-]{6,63}\.iam\.gserviceaccount\.com$/D',$cfg['email'])||!preg_match('~^projects/[a-z0-9-]{6,63}/subscriptions/[A-Za-z0-9_.-]{3,200}$~D',$cfg['subscription'])||!preg_match('~^//workspaceevents\.googleapis\.com/subscriptions/[A-Za-z0-9_-]{1,200}$~D',$cfg['source']))throw new RuntimeException('Invalid Meet event configuration.');
 $cfg['owner']=(int)$cfg['owner'];$cfg['space']=meet_host_space($cfg['space']);$cfg['audience']='https://www.waithakandegwa.com/hooks/google-meet-events';
 return $cfg;
}
function meet_notice_b64(string $value):string{
 if(!preg_match('/^[A-Za-z0-9_-]+$/D',$value))throw new InvalidArgumentException('Invalid JWT segment.');
 $raw=base64_decode(strtr($value,'-_','+/'),true);
 if(!is_string($raw)||rtrim(strtr(base64_encode($raw),'+/','-_'),'=')!==$value)throw new InvalidArgumentException('Noncanonical JWT segment.');
 return $raw;
}
function meet_notice_cert_fetch():array{
 $ch=curl_init('https://www.googleapis.com/oauth2/v1/certs');$raw='';$cache='';$age=0;$headers=0;
 curl_setopt_array($ch,[CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json'],
 CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$raw):int{return response_append_bounded($raw,$chunk,65536);},
 CURLOPT_HEADERFUNCTION=>static function($h,string $line)use(&$headers,&$cache,&$age):int{$headers+=strlen($line);if($headers>16384)return 0;if(stripos($line,'Cache-Control:')===0)$cache=trim(substr($line,14));if(stripos($line,'Age:')===0)$age=max(0,(int)trim(substr($line,4)));return strlen($line);}]);
 $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 if($ok===false||$status!==200)throw new RuntimeException('Google public verification keys unavailable.');
 $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
 if(!is_array($data)||!$data||count($data)>20)throw new RuntimeException('Invalid Google public key set.');
 $keys=[];foreach($data as$kid=>$pem){if(!is_string($kid)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$kid)||!is_string($pem)||strlen($pem)>8192||!str_starts_with($pem,'-----BEGIN CERTIFICATE-----')||!openssl_x509_read($pem))throw new RuntimeException('Invalid Google certificate.');$keys[$kid]=$pem;}
 $ttl=preg_match('/(?:^|,)\s*max-age=(\d+)(?:,|$)/i',$cache,$m)?max(0,min(3600,(int)$m[1]-$age)):0;
 return ['keys'=>$keys,'expires'=>time()+$ttl];
}
function meet_notice_cert(string $kid,int $now):?string{
 return comm_lock('meeting.google.event.public.keys',function()use($kid,$now){
  $cache=comm_get('meeting.google.event.public.keys',[]);
  if(($cache['expires']??0)<=$now){$cache=meet_notice_cert_fetch();if($cache['expires']>$now)comm_put('meeting.google.event.public.keys',$cache);}
  // Do not refresh on an attacker-controlled key ID before cache expiry.
  return $cache['keys'][$kid]??null;
 });
}
function meet_notice_jwt(mixed $header,array $cfg,int $now,callable $cert):bool{
 try{
  if(!is_string($header)||strlen($header)>8192||!preg_match('/^Bearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/D',$header,$m))return false;
  [$h,$p,$s]=explode('.',$m[1]);$meta=json_decode(meet_notice_b64($h),true,8,JSON_THROW_ON_ERROR);$claims=json_decode(meet_notice_b64($p),true,12,JSON_THROW_ON_ERROR);$sig=meet_notice_b64($s);
  if(!is_array($meta)||!is_array($claims)||($meta['alg']??null)!=='RS256'||isset($meta['jku'])||isset($meta['x5u'])||isset($meta['crit'])||!is_string($meta['kid']??null)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$meta['kid'])||strlen($sig)<256||strlen($sig)>512)return false;
  if(!in_array($claims['iss']??null,['https://accounts.google.com','accounts.google.com'],true)||($claims['aud']??null)!==$cfg['audience']||($claims['email']??null)!==$cfg['email']||($claims['email_verified']??null)!==true||($claims['sub']??null)!==$cfg['subject'])return false;
  $iat=$claims['iat']??null;$exp=$claims['exp']??null;
  if(!is_int($iat)||!is_int($exp)||$iat>$now+60||$iat<$now-3660||$exp<=$now||$exp<=$iat||$exp>$iat+3660||isset($claims['nbf'])&&(!is_int($claims['nbf'])||$claims['nbf']>$now))return false;
 }catch(InvalidArgumentException|JsonException){return false;}
 $pem=$cert($meta['kid'],$now);if(!is_string($pem))return false;
 $key=openssl_pkey_get_public($pem);if(!$key)return false;$details=openssl_pkey_get_details($key);
 return is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048&&openssl_verify($h.'.'.$p,$sig,$key,OPENSSL_ALGO_SHA256)===1;
}
function meet_notice_project(string $raw,array $cfg,int $now):?array{
 if(strlen($raw)>65536)throw new InvalidArgumentException('Oversized notice.');
 $d=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($d)||!is_array($d['message']??null))throw new InvalidArgumentException('Invalid Pub/Sub envelope.');
 if(($d['subscription']??null)!==$cfg['subscription'])return null;
 $m=$d['message'];$a=$m['attributes']??null;if(!is_array($a))throw new InvalidArgumentException('Invalid CloudEvent attributes.');
 if(($a['ce-type']??null)!=='google.workspace.meet.transcript.v2.fileGenerated')return null;
 if(($a['ce-source']??null)!==$cfg['source']||($a['ce-subject']??null)!=='//meet.googleapis.com/'.$cfg['space'])return null;
 $event=$a['ce-id']??null;$when=$a['ce-time']??null;$data=$m['data']??null;
 if(($a['ce-specversion']??null)!=='1.0'||($a['ce-datacontenttype']??null)!=='application/json'||!is_string($event)||strlen($event)>512||$event===''||preg_match('/[\x00-\x20\x7f]/',$event)||!is_string($when)||!is_string($data)||strlen($data)>8192)throw new InvalidArgumentException('Malformed transcript event.');
 $when=gmeet_timestamp($when);$ts=strtotime($when);if($ts===false||$ts>$now+300||$ts<$now-7*86400)throw new InvalidArgumentException('Invalid event time.');
 $bytes=base64_decode($data,true);if(!is_string($bytes)||base64_encode($bytes)!==$data)throw new InvalidArgumentException('Invalid event data encoding.');
 $payload=json_decode($bytes,true,8,JSON_THROW_ON_ERROR);
 if(!is_array($payload)||array_keys($payload)!==['transcript']||!is_array($payload['transcript'])||array_keys($payload['transcript'])!==['name'])throw new InvalidArgumentException('Only name-only transcript events are accepted.');
 $transcript=gmeet_name($payload['transcript']['name'],'transcript');$conference=explode('/transcripts/',$transcript)[0];
 return ['conference'=>$conference,'transcript'=>$transcript,'event_digest'=>hash('sha256',$cfg['source'].'|'.$event),'event_time'=>$ts];
}
function meet_notice_key(int $uid):string{return 'meeting.google.events.'.$uid;}
function meet_notice_binding(int $uid,array $cfg):array{
 mart_watch_owner($uid);if($uid!==$cfg['owner'])throw new RuntimeException('Meet event owner changed.');
 $b=mart_watch_binding('google',$uid);
 return ['binding'=>hash('sha256',publishing_json([$cfg,$b['binding']])),'fingerprint'=>$b['fingerprint'],'account'=>$b['account']];
}
function meet_notice_rows(int $uid):array{
 mart_watch_owner($uid);$rows=comm_get(meet_notice_key($uid),[]);if(count($rows)>30)throw new RuntimeException('Review the event register.');return $rows;
}
function meet_notice_change(int $uid,array $in,int $now):array{
 mart_watch_owner($uid);$action=$in['action']??null;if(!in_array($action,['meet-authorize','meet-pause'],true)||($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the exact local notification action.');
 return comm_lock(meet_notice_key($uid),function()use($uid,$in,$now,$action){
  $rows=meet_notice_rows($uid);
  if($action==='meet-pause'){$id=mart_watch_id($in['id']??null);$r=$rows[$id]??null;if(!$r||$r['state']!=='authorized'||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Review the current authorization.');$r['state']='paused';$r['version']++;$r['paused']=$now;}
  else{
   $cfg=meet_notice_config();$b=meet_notice_binding($uid,$cfg);$conference=gmeet_name($in['conference']??null);$entity=portfolio_context($in['entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose an organisation.');
   $id=substr(hash('sha256','meet-notice|'.$uid.'|'.$conference),0,32);
   if(isset($rows[$id])||count($rows)>=30)throw new InvalidArgumentException('This occurrence already has an authorization or the register is full.');
   $r=['id'=>$id,'owner'=>$uid,'conference'=>$conference,'space'=>$cfg['space'],'entity'=>$entity,'account'=>$b['account'],'binding'=>$b['binding'],'state'=>'authorized','authorized'=>$now,'expires'=>$now+7*86400,'version'=>1,'receipt'=>null];
  }
  $rows[$id]=$r;comm_put(meet_notice_key($uid),$rows);return $r;
 });
}
function meet_notice_accept(array $notice,array $cfg,int $now):bool{
 $uid=$cfg['owner'];if($uid!==(int)(comm_config()['owner']??0))return false;
 $id=substr(hash('sha256','meet-notice|'.$uid.'|'.$notice['conference']),0,32);
 return comm_lock(meet_notice_key($uid),function()use($uid,$id,$notice,$cfg,$now){
  $rows=meet_notice_rows($uid);$r=$rows[$id]??null;
  if(!$r||$r['state']!=='authorized'||$r['receipt']!==null||$r['expires']<=$now||$notice['event_time']<$r['authorized']||$notice['event_time']>=$r['expires'])return false;
  $fresh=meet_notice_config();if($fresh!==$cfg)return false;
  try{$b=meet_notice_binding($uid,$fresh);}catch(Throwable){return false;}
  if(!hash_equals($r['binding'],$b['binding']))return false;
  $r['receipt']=['event_digest'=>$notice['event_digest'],'event_time'=>$notice['event_time'],'transcript'=>$notice['transcript'],'received'=>$now];$r['state']='received';$r['version']++;$rows[$id]=$r;comm_put(meet_notice_key($uid),$rows);return true;
 });
}
function meet_notice_receive(string $raw,mixed $header,int $now,callable $cert):int{
 $cfg=meet_notice_config();if(!meet_notice_jwt($header,$cfg,$now,$cert))return 401;
 try{$notice=meet_notice_project($raw,$cfg,$now);}catch(InvalidArgumentException|JsonException|GoogleMeetException){return 400;}
 if($notice!==null)meet_notice_accept($notice,$cfg,$now);return 204;
}
function meet_notice_webhook(string $path):bool{
 if($path!=='/hooks/google-meet-events')return false;
 private_response_headers();
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);header('Allow: POST');return true;}
 if(!meet_notice_enabled()||app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'){http_response_code(404);return true;}
 if(strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json'){http_response_code(415);return true;}
 if((int)($_SERVER['CONTENT_LENGTH']??0)>65536){http_response_code(413);return true;}
 $raw=file_get_contents('php://input',false,null,0,65537);if(!is_string($raw)||strlen($raw)>65536){http_response_code(413);return true;}
 try{http_response_code(meet_notice_receive($raw,$_SERVER['HTTP_AUTHORIZATION']??null,time(),'meet_notice_cert'));}catch(Throwable){http_response_code(503);header('Retry-After: 30');}
 return true;
}
function meet_notice_review(int $uid,array $in,?callable $http=null,?callable $token=null):array{
 mart_watch_owner($uid);if(($in['confirm']??null)!=='1'||($http===null&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))||($http!==null&&(app_config('app_env')==='production'||$token===null)))throw new InvalidArgumentException('Confirm a fresh review in the appropriate runtime.');
 $id=mart_watch_id($in['id']??null);$r=meet_notice_rows($uid)[$id]??null;if(!$r||$r['state']!=='received'||($in['version']??null)!==(string)$r['version']||!$r['receipt'])throw new InvalidArgumentException('Review the retained notification first.');
 $cfg=meet_notice_config();$b=meet_notice_binding($uid,$cfg);if(!hash_equals($r['binding'],$b['binding']))throw new RuntimeException('The original event configuration or read grant changed.');
 $c=gmeet_bound($uid,$b['fingerprint']);$h=gmeet_headers($c,$token);$send=$http??'publishing_http';
 $who=mart_json($send,'https://openidconnect.googleapis.com/v1/userinfo',$h)['data'];if(($who['sub']??null)!==$c['external_id'])throw new RuntimeException('The approved account changed.');
 $conference=gmeet_get($r['conference'],$h,$send);if(($conference['name']??null)!==$r['conference']||($conference['space']??null)!==$r['space'])throw new RuntimeException('The conference does not belong to the approved space.');
 $name=gmeet_name($r['receipt']['transcript'],'transcript');$artifact=gmeet_artifact(gmeet_get($name,$h,$send),'transcript',$r['conference']);if($artifact['name']!==$name)throw new RuntimeException('Google returned a different transcript.');
 if(!hash_equals($r['binding'],meet_notice_binding($uid,meet_notice_config())['binding']))throw new RuntimeException('The original authorization changed.');
 return ['conference'=>$r['conference'],'fingerprint'=>$b['fingerprint'],'account'=>$c['display_name'],'artifacts'=>[$artifact],'event_entity'=>$r['entity']];
}
