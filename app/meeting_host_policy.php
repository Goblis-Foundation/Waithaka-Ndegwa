<?php
declare(strict_types=1);

/** A deliberately narrow, pre-meeting settings pilot. No participant,
 * recording, attendance-report, event or mailbox actions. */
function meet_host_scope():string{return 'https://www.googleapis.com/auth/meetings.space.settings';}
function meet_host_scopes(array $scopes):void{
 $allowed=['openid','profile','email','https://www.googleapis.com/auth/userinfo.profile','https://www.googleapis.com/auth/userinfo.email',meet_host_scope()];
 if(!in_array(meet_host_scope(),$scopes,true))throw new RuntimeException('The dedicated Meet settings scope is missing.');
 foreach($scopes as$s)if(!is_string($s)||!in_array($s,$allowed,true))throw new RuntimeException('The host app returned additional scopes. Reauthorize only its dedicated settings grant.');
}
function meet_host_owner(int $uid):void{if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');}
function meet_host_space(mixed $name):string{
 if(!is_string($name)||!preg_match('~^spaces/[A-Za-z0-9_-]{1,200}$~D',$name)||preg_match('~^spaces/[a-z]+-[a-z]+-[a-z]+$~D',$name))throw new InvalidArgumentException('Use the immutable space resource name, not a reusable meeting code or join URL.');
 return $name;
}
function meet_host_allowlist():array{
 $raw=getenv('WAITHAKA_MEET_HOST_SPACES');
 if(!is_string($raw)||$raw===''||strlen($raw)>4200)throw new RuntimeException('Configure the approved Meet space resource names.');
 $spaces=array_map(static fn($v)=>meet_host_space(trim($v)),explode(',',$raw));
 if(count($spaces)>20||count(array_unique($spaces))!==count($spaces))throw new RuntimeException('Use at most 20 distinct approved spaces.');
 return $spaces;
}
function meet_host_enabled():bool{return getenv('WAITHAKA_MEET_HOST_ENABLED')==='1';}
function meet_host_runtime(?callable $http):void{
 if(!meet_host_enabled()||($http===null&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))||($http!==null&&app_config('app_env')==='production'))throw new RuntimeException('Meet host management is disabled for this runtime.');
}
function meet_host_bound(int $uid,?string $expected=null):array{
 meet_host_owner($uid);$c=publishing_connection('google_meet_host');
 if(!$c||($c['provider']??null)!=='google'||($c['status']??null)!=='connected'||(int)($c['connected_by']??0)!==$uid||empty($c['external_id'])||($c['selected_resource']??null)!==$c['external_id'])throw new RuntimeException('Connect and confirm the dedicated Meet host account first.');
 meet_host_scopes(publishing_decode($c['scopes_json']??'[]'));
 $app=publishing_service_client('google_meet_host');if($app['client_id']===''||$app['client_secret']==='')throw new RuntimeException('Configure the dedicated Meet host OAuth app.');
 $regular=publishing_client('google');if($app['client_id']===$regular['client_id'])throw new RuntimeException('Use an independent host app, not the calendar or artifact app.');
 $fp=mart_fingerprint($c);
 if($expected!==null&&!hash_equals($expected,$fp))throw new RuntimeException('The host account or grant changed; prepare a fresh review.');
 return ['connection'=>$c,'fingerprint'=>$fp];
}
function meet_host_http(string $method,string $url,array $headers,?array $body=null):array{return publishing_http($method,$url,$headers,$body,false,$method==='PATCH');}
function meet_host_headers(int $uid,array $bound,callable $http,?callable $token):array{
 if(app_config('app_env')!=='production'&&$token===null)throw new RuntimeException('Synthetic token transport required outside production.');
 $c=$bound['connection'];$h=publishing_bearer($token?$token($c):publishing_access_token($c));
 meet_host_bound($uid,$bound['fingerprint']);
 $who=mart_json($http,'https://openidconnect.googleapis.com/v1/userinfo',$h)['data'];
 if(!is_string($who['sub']??null)||!hash_equals((string)$c['external_id'],$who['sub']))throw new RuntimeException('The current provider identity differs from the approved host account.');
 return $h;
}
function meet_host_fields():array{
 return [
  'accessType'=>['label'=>'Join without knocking','values'=>['OPEN','TRUSTED','RESTRICTED'],'target'=>'RESTRICTED'],
  'chatRestriction'=>['label'=>'In-meeting chat','values'=>['NO_RESTRICTION','HOSTS_ONLY'],'target'=>'HOSTS_ONLY'],
  'reactionRestriction'=>['label'=>'In-meeting reactions','values'=>['NO_RESTRICTION','HOSTS_ONLY'],'target'=>'HOSTS_ONLY'],
  'presentRestriction'=>['label'=>'Screen presentation','values'=>['NO_RESTRICTION','HOSTS_ONLY'],'target'=>'HOSTS_ONLY']
 ];
}
/** Only project documented fields. Never persist join URLs, conference IDs
 * or raw provider bodies. Unknown values are not writable. */
function meet_host_snapshot(array $data,string $space):array{
 if(($data['name']??null)!==$space||!is_array($data['config']??null))throw new RuntimeException('Provider did not return the exact approved space.');
 $cfg=$data['config'];$moderation=in_array($cfg['moderation']??null,['ON','OFF'],true)?$cfg['moderation']:null;
 $out=['space'=>$space,'active'=>array_key_exists('activeConference',$data)&&$data['activeConference']!==null,'moderation'=>$moderation,'values'=>[]];
 foreach(meet_host_fields()as$key=>$def){$v=$key==='accessType'?($cfg[$key]??null):($cfg['moderationRestrictions'][$key]??null);$out['values'][$key]=in_array($v,$def['values'],true)?$v:null;}
 return $out;
}
function meet_host_observe(string $space,array $h,callable $http):array{return meet_host_snapshot(mart_json($http,'https://meet.googleapis.com/v2/'.meet_host_space($space),$h)['data'],$space);}
function meet_host_key(int $uid):string{return 'meeting.host.policy.'.$uid;}
function meet_host_rows(int $uid):array{meet_host_owner($uid);$r=comm_get(meet_host_key($uid),[]);if(!is_array($r)||count($r)>100)throw new RuntimeException('Host policy register requires review.');return $r;}
function meet_host_read(int $uid,string $space,int $now,?callable $http=null,?callable $token=null):array{
 meet_host_runtime($http);$space=meet_host_space($space);if(!in_array($space,meet_host_allowlist(),true))throw new InvalidArgumentException('Choose an approved immutable space.');
 $b=meet_host_bound($uid);$send=$http??'meet_host_http';$h=meet_host_headers($uid,$b,$send,$token);
 $snapshot=meet_host_observe($space,$h,$send);meet_host_bound($uid,$b['fingerprint']);
 return comm_lock(meet_host_key($uid),function()use($uid,$snapshot,$b,$now){
  $observation=['snapshot'=>$snapshot,'fingerprint'=>$b['fingerprint'],'account'=>mart_label($b['connection']['display_name']??null,'Confirmed account'),'observed'=>$now,'revision'=>bin2hex(random_bytes(16))];
  comm_put('meeting.host.observation.'.$uid,$observation);return $observation;
 });
}
function meet_host_digest(array $r):string{return hash('sha256',publishing_json([$r['id'],$r['owner'],$r['entity'],$r['fingerprint'],$r['before'],$r['field'],$r['target'],$r['expires']]));}
function meet_host_patch(array $r):array{
 $field=$r['field'];$def=meet_host_fields()[$field]??throw new InvalidArgumentException('Unsupported host policy field.');
 if($r['target']!==$def['target'])throw new InvalidArgumentException('Only the supported restrictive change is permitted.');
 $mask=$field==='accessType'?'config.accessType':'config.moderationRestrictions.'.$field;
 $config=$field==='accessType'?[$field=>$r['target']]:['moderationRestrictions'=>[$field=>$r['target']]];
 return ['url'=>'https://meet.googleapis.com/v2/'.meet_host_space($r['before']['space']).'?updateMask='.$mask,'body'=>['name'=>$r['before']['space'],'config'=>$config]];
}
function meet_host_prepare(int $uid,array $in,int $now):array{
 meet_host_owner($uid);if(!meet_host_enabled())throw new RuntimeException('Host policy is disabled.');if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm preparing the exact observed space and organisation.');
 $field=$in['field']??null;if(!is_string($field)||!isset(meet_host_fields()[$field]))throw new InvalidArgumentException('Choose one restrictive host policy.');
 $entity=portfolio_context($in['entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose an explicit organisation.');
 return comm_lock(meet_host_key($uid),function()use($uid,$in,$now,$field,$entity){
  $rows=meet_host_rows($uid);$o=comm_get('meeting.host.observation.'.$uid,[]);
  if(!$o||($in['revision']??null)!==($o['revision']??null)||$o['observed']<$now-300||$o['observed']>$now)throw new InvalidArgumentException('Read the current space again before preparing a change.');
  $s=$o['snapshot'];$def=meet_host_fields()[$field];
  if(!in_array($s['space'],meet_host_allowlist(),true)||$s['active']||($field!=='accessType'&&$s['moderation']!=='ON')||$s['values'][$field]===null||$s['values'][$field]===$def['target'])throw new InvalidArgumentException('The selected restriction is unavailable, already set, or the space is active. Use native Meet.');
  meet_host_bound($uid,$o['fingerprint']);
  if(count($rows)>=100)throw new RuntimeException('Preserve existing host policy receipts; register is full.');
  foreach($rows as$r)if(($r['before']['space']??null)===$s['space']&&in_array($r['state'],['prepared','attempting','unconfirmed'],true))throw new RuntimeException('Resolve or cancel the previous proposal for this space first.');
  $id=bin2hex(random_bytes(16));$r=['id'=>$id,'owner'=>$uid,'entity'=>$entity,'fingerprint'=>$o['fingerprint'],'account'=>$o['account'],'before'=>$s,'field'=>$field,'target'=>$def['target'],'prepared'=>$now,'expires'=>$now+600,'state'=>'prepared','version'=>1];
  $r['digest']=meet_host_digest($r);$rows[$id]=$r;comm_put(meet_host_key($uid),$rows);return $r;
 });
}
function meet_host_change(int $uid,array $in,int $now,?callable $http=null,?callable $token=null):array{
 meet_host_owner($uid);$action=$in['action']??null;$id=$in['id']??null;
 if(!in_array($action,['apply','cancel','reconcile'],true)||($in['confirm']??'')!=='1'||!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Confirm the exact retained proposal.');
 return comm_lock(meet_host_key($uid),function()use($uid,$in,$now,$http,$token,$action,$id){
  $rows=meet_host_rows($uid);$r=$rows[$id]??null;
  if(!$r||$r['owner']!==$uid||($in['version']??null)!==(string)$r['version']||!is_string($in['digest']??null)||!hash_equals($r['digest'],$in['digest'])||!hash_equals($r['digest'],meet_host_digest($r)))throw new InvalidArgumentException('This proposal changed. Reload and review.');
  $save=static function(array $row,string $state)use(&$rows,$uid,$id):array{$row['state']=$state;$row['version']++;$row['updated']=time();$rows[$id]=$row;comm_put(meet_host_key($uid),$rows);return $row;};
  if($action==='cancel'){if($r['state']!=='prepared')throw new InvalidArgumentException('Only a prepared proposal can be cancelled.');return $save($r,'cancelled');}
  if($action==='apply'&&($r['state']!=='prepared'||$r['expires']<=$now))throw new InvalidArgumentException('The proposal is expired or already attempted. No replay.');
  if($action==='reconcile'&&!in_array($r['state'],['attempting','unconfirmed'],true))throw new InvalidArgumentException('Choose an unresolved attempt.');
  meet_host_runtime($http);if(!in_array($r['before']['space'],meet_host_allowlist(),true))throw new RuntimeException('This space is no longer approved.');
  $b=meet_host_bound($uid,$r['fingerprint']);$send=$http??'meet_host_http';$h=meet_host_headers($uid,$b,$send,$token);
  $current=meet_host_observe($r['before']['space'],$h,$send);
  meet_host_bound($uid,$r['fingerprint']);
  if($action==='reconcile'){if($current['values'][$r['field']]===null)throw new RuntimeException('The current setting is unknown; keep the receipt unresolved.');$r['observed_after']=$current;return $save($r,$current['values'][$r['field']]===$r['target']?'observed desired':'observed different');}
  if($current!==$r['before']||$current['active']){$r['observed_after']=$current;return $save($r,'source changed');}
  if($http===null&&$r['expires']<=time())throw new RuntimeException('Authorization expired during preflight.');
  if(!journeys_rate_limit('meet-host-policy-write',(string)$uid,6,3600))throw new RuntimeException('Host policy change limit reached.');
  $spec=meet_host_patch($r);$r=$save($r,'attempting');
  try{
   // The API has no documented conditional ETag update. A provider-side
   // change can race this read and the PATCH; do not claim atomicity.
   meet_host_runtime($http);meet_host_bound($uid,$r['fingerprint']);if($http===null&&$r['expires']<=time())throw new RuntimeException('Authorization expired.');
   if(!in_array($r['before']['space'],meet_host_allowlist(),true))throw new RuntimeException('Space approval changed.');
   $response=$send('PATCH',$spec['url'],$h,$spec['body']);
   if(($response['status']??0)!==200||!is_array($response['data']??null))throw new RuntimeException('Patch response unconfirmed.');
   $reported=meet_host_snapshot($response['data'],$r['before']['space']);
   $after=meet_host_observe($r['before']['space'],$h,$send);meet_host_bound($uid,$r['fingerprint']);
   $expected=$r['before'];$expected['values'][$r['field']]=$r['target'];
   if($reported['values'][$r['field']]!==$r['target']||$after!==$expected)throw new RuntimeException('Read-back differs from the reviewed change.');
   $r['observed_after']=$after;return $save($r,'verified');
  }catch(Throwable){return $save($r,'unconfirmed');}
 });
}
function meet_host_dispatch(string $path):bool{
 if($path!=='/write/meetings/host-policy')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'Owner access required.';return true;}
 $error='';$spaces=[];$ready=false;
 try{if(is_post()){
  verify_csrf();$action=$_POST['action']??null;
  if(!journeys_rate_limit('meet-host-policy',(string)$uid,30,3600))throw new RuntimeException('Host policy request limit reached.');
  if($action==='read'){if(($_POST['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the selected settings read.');meet_host_read($uid,meet_host_space($_POST['space']??null),time());}
  elseif($action==='prepare')meet_host_prepare($uid,$_POST,time());
  else meet_host_change($uid,$_POST,time());
  redirect(url('/write/meetings/host-policy'));
 }}catch(InvalidArgumentException|RuntimeException $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'The host policy request could not complete. Review the retained status, provider connection and runtime.';}
 catch(Throwable){$error='The host policy request could not be confirmed. Review retained receipts.';}
 try{$spaces=meet_host_allowlist();meet_host_bound($uid);$ready=meet_host_enabled()&&app_config('app_env')==='production'&&base_url()==='https://www.waithakandegwa.com';}catch(Throwable){}
 $rows=null;$observation=null;try{$rows=meet_host_rows($uid);$observation=comm_get('meeting.host.observation.'.$uid,[]);}catch(Throwable){}
 render_write('meeting_host_policy',compact('spaces','ready','rows','observation','error')+['writeTitle'=>'Google Meet host policy']);return true;
}
