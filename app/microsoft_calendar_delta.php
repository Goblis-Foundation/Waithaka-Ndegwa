<?php
declare(strict_types=1);

/** Delegated, opt-in default Outlook calendar delta cache. A complete local
 * observation is never a substitute for live booking/export availability. */
function msdelta_key(string $slot,int $uid,string $kind):string {
 ms_key($slot);if($uid<1||!in_array($kind,['policy','cache'],true))throw new MicrosoftWorkspaceException('Choose a private calendar context.');
 return 'microsoft.delta.'.$kind.'.'.$uid.'.'.$slot;
}
function msdelta_policy(string $slot,int $uid):array {
 return comm_get(msdelta_key($slot,$uid,'policy'),['enabled'=>false]);
}
function msdelta_grant(array $r):string {
 return hash('sha256',publishing_json([(int)($r['owner']??0),$r['identity']['id']??'',$r['verified_at']??0,$r['sync_grant']??'',$r['status']??'',ms_has_scope($r['scopes']??[],'Calendars.Read'),ms_has_scope($r['scopes']??[],'User.Read')]));
}
function msdelta_ready(array $r):bool {
 return ($r['status']??'')==='connected'&&is_string($r['identity']['id']??null)&&$r['identity']['id']!==''&&ms_has_scope($r['scopes']??[],'Calendars.Read')&&ms_has_scope($r['scopes']??[],'User.Read');
}
function msdelta_current(string $slot,int $uid,array $policy):bool {
 $r=ms_record($slot,$uid);return $uid===(int)(comm_config()['owner']??0)&&!empty($policy['enabled'])&&msdelta_ready($r)&&($policy['grant']??'')===msdelta_grant($r)&&msdelta_policy($slot,$uid)===$policy;
}
/** Caller holds the existing account lock. Reconnect/disconnect must not
 * silently carry an old cache policy across an identity or permission change. */
function msdelta_revoke_locked(string $slot,int $uid):void {
 comm_put(msdelta_key($slot,$uid,'policy'),['enabled'=>false,'generation'=>bin2hex(random_bytes(16))]);
 comm_put(msdelta_key($slot,$uid,'cache'),[]);
}
function msdelta_set(string $slot,int $uid,array $in):void {
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)||($in['confirm']??'')!=='1')throw new MicrosoftWorkspaceException('Confirm the exact private Outlook refresh policy.');
 comm_lock('ms365-'.$uid.'-'.$slot,static function()use($slot,$uid,$in){
  $r=ms_record($slot,$uid);if(!is_string($in['revision']??null)||!hash_equals(ms_revision($r),$in['revision']))throw new MicrosoftWorkspaceException('Account changed. Reload and review it.');
  if(($in['enabled']??'')!=='1'){msdelta_revoke_locked($slot,$uid);return;}
  if(!msdelta_ready($r))throw new MicrosoftWorkspaceException('Confirm this account and its calendar read permission first.');
  $p=['enabled'=>true,'grant'=>msdelta_grant($r),'generation'=>bin2hex(random_bytes(16))];
  comm_put(msdelta_key($slot,$uid,'cache'),[]);comm_put(msdelta_key($slot,$uid,'policy'),$p);
 });
}
/** Only the exact documented Graph delta endpoint may receive bearer headers.
 * Treat the provider cursor as opaque; do not re-encode or append parameters. */
function msdelta_cursor(mixed $url,string $type):string {
 if(!is_string($url)||strlen($url)>16000||preg_match('/[\x00-\x20\x7f]/',$url)||!in_array($type,['next','delta'],true))throw new MicrosoftWorkspaceException('Invalid Outlook delta continuation.');
 $p=parse_url($url);$token=$type==='next'?'skiptoken':'deltatoken';
 if(!is_array($p)||($p['scheme']??'')!=='https'||($p['host']??'')!=='graph.microsoft.com'||($p['path']??'')!=='/v1.0/me/calendarView/delta'||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment'])||!preg_match('~^(?:\$|%24)'.$token.'=[^&#=]+(?:=*)$~iD',(string)($p['query']??'')))throw new MicrosoftWorkspaceException('Unexpected Outlook delta continuation endpoint.');
 return $url;
}
function msdelta_time(mixed $v):int {
 if(!is_array($v)||($v['timeZone']??'')!=='UTC'||!is_string($v['dateTime']??null)||!preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.\d{1,7})?(?:Z|\+00:00)?$/D',$v['dateTime'],$m))throw new MicrosoftWorkspaceException('Outlook returned an invalid UTC event time.');
 $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s',$m[1],new DateTimeZone('UTC'));
 if(!$d||$d->format('Y-m-d\TH:i:s')!==$m[1])throw new MicrosoftWorkspaceException('Outlook returned an invalid UTC event time.');
 return $d->getTimestamp();
}
function msdelta_event(array $r,int $min,int $max):array {
 $id=$r['id']??null;if(!is_string($id)||$id===''||strlen($id)>1024||preg_match('/[\x00-\x1f\x7f]/',$id))throw new MicrosoftWorkspaceException('Outlook returned an invalid event identity.');
 $key=hash('sha256',$id);
 if(array_key_exists('@removed',$r)){if(!is_array($r['@removed']))throw new MicrosoftWorkspaceException('Outlook returned an invalid removal record.');return [$key,null];}
 if(($r['isCancelled']??false)===true)return [$key,null];
 $s=msdelta_time($r['start']??null);$e=msdelta_time($r['end']??null);
 if($e<=$s)throw new MicrosoftWorkspaceException('Outlook returned an invalid interval.');
 if($s>=$max||$e<=$min)return [$key,null];
 $title='Outlook event';
 if(in_array($r['sensitivity']??'normal',['private','personal','confidential'],true))$title='Private Outlook event';
 elseif(is_string($r['subject']??null)&&mb_check_encoding($r['subject'],'UTF-8')){$title=trim(mb_substr(preg_replace('/[\x00-\x1f\x7f]/',' ',$r['subject']),0,160))?:$title;}
 return [$key,['start'=>$s,'end'=>$e,'title'=>$title,'busy'=>($r['showAs']??'busy')!=='free']];
}
function msdelta_fetch(array $old,int $now,array $headers,callable $http):array {
 $from=gmdate('Y-m-d',$now-86400);$until=gmdate('Y-m-d',$now+30*86400);$min=strtotime($from.'T00:00:00Z');$max=strtotime($until.'T00:00:00Z');
 $initial='https://graph.microsoft.com/v1.0/me/calendarView/delta?'.http_build_query(['startDateTime'=>$from.'T00:00:00Z','endDateTime'=>$until.'T00:00:00Z'],'','&',PHP_QUERY_RFC3986);
 $incremental=($old['from']??'')===$from&&($old['until']??'')===$until&&!empty($old['cursor']);
 for($attempt=0;$attempt<2;$attempt++){
  $events=$incremental?($old['events']??[]):[];$url=$incremental?msdelta_cursor($old['cursor'],'delta'):$initial;$seen=[];$changes=[];$reset=false;
  try{
   for($page=0;$page<8;$page++){
    if(isset($seen[$url]))throw new MicrosoftWorkspaceException('Repeated Outlook continuation; no partial cache saved.');
    $seen[$url]=true;$data=$http('GET',$url,array_merge($headers,['Prefer: outlook.timezone="UTC"','Prefer: odata.maxpagesize=250']))['data']??null;
    if(!is_array($data)||!is_array($data['value']??null)||!array_is_list($data['value']))throw new MicrosoftWorkspaceException('Incomplete Outlook calendar response.');
    foreach($data['value']as$r){if(!is_array($r))throw new MicrosoftWorkspaceException('Invalid Outlook event record.');[$key,$value]=msdelta_event($r,$min,$max);if(array_key_exists($key,$changes)&&$changes[$key]!==$value){if($incremental&&$attempt===0){$incremental=false;$reset=true;break 2;}throw new MicrosoftWorkspaceException('Conflicting Outlook versions in the same refresh; no partial snapshot saved.');}$changes[$key]=$value;if(count($changes)>3600)throw new MicrosoftWorkspaceException('Outlook change set exceeds the safe bound.');if($value===null)unset($events[$key]);else $events[$key]=$value;if(count($events)>1800)throw new MicrosoftWorkspaceException('Outlook calendar exceeds the bounded cache; no partial snapshot saved.');}
    $next=$data['@odata.nextLink']??null;$delta=$data['@odata.deltaLink']??null;
    if($next!==null&&$delta!==null)throw new MicrosoftWorkspaceException('Ambiguous Outlook continuation.');
    if($next!==null){$url=msdelta_cursor($next,'next');continue;}
    if($delta===null)throw new MicrosoftWorkspaceException('Outlook did not return the final delta cursor.');
    return ['from'=>$from,'until'=>$until,'events'=>$events,'cursor'=>msdelta_cursor($delta,'delta'),'mode'=>$incremental?'incremental':'full','observed'=>$now,'attempted'=>$now,'state'=>'checked','failures'=>0,'retry_at'=>0];
   }
   if(!$reset)throw new MicrosoftWorkspaceException('Outlook page limit reached; no partial snapshot saved.');
  }catch(PublishingRemoteException $e){if($e->httpStatus===410&&$incremental&&$attempt===0){$incremental=false;$reset=true;}else throw $e;}
  if(!$reset)break;
 }
 throw new MicrosoftWorkspaceException('Outlook refresh needs review.');
}
function msdelta_commit(string $slot,int $uid,array $policy,array $cache):bool {
 return comm_lock('ms365-'.$uid.'-'.$slot,static function()use($slot,$uid,$policy,$cache){if(!msdelta_current($slot,$uid,$policy))return false;comm_put(msdelta_key($slot,$uid,'cache'),$cache);return true;});
}
function msdelta_failure(array $old,Throwable $e,int $now):array {
 $status=$e instanceof PublishingRemoteException?$e->httpStatus:0;$n=min(10,(int)($old['failures']??0)+1);
 $delay=min(3600,300*(2**min(4,$n-1)));if(in_array($status,[400,401,403,404],true))$delay=max(1800,$delay);
 return array_replace($old,['attempted'=>$now,'state'=>'review','error'=>$status===429?'Outlook request limit reached; automatic checks slow down.':(in_array($status,[400,401,403,404],true)?'Review the confirmed Outlook account and permission.':'Outlook refresh incomplete; the previous observation is stale.'),'failures'=>$n,'retry_at'=>$now+$delay]);
}
function msdelta_work(?int $now=null,?callable $http=null):array {
 $now??=time();$http??='publishing_http';$uid=(int)(comm_config()['owner']??0);
 $result=['enabled'=>false,'checked'=>0,'failed'=>0];if($uid<1)return $result;
 foreach(ms_accounts()as$slot=>$email){
  $p=msdelta_policy($slot,$uid);if(empty($p['enabled']))continue;$result['enabled']=true;
  try{comm_lock(msdelta_key($slot,$uid,'cache'),static function()use($slot,$uid,$p,$now,$http,&$result){
   if(!msdelta_current($slot,$uid,$p)){$result['failed']++;return;}
   $old=comm_get(msdelta_key($slot,$uid,'cache'));
   if(($old['generation']??'')!==$p['generation'])$old=[];
   if(($old['retry_at']??0)>$now||($old['attempted']??0)>$now-900)return;
   $old['generation']=$p['generation'];$old['attempted']=$now;$old['state']='refreshing';
   if(!msdelta_commit($slot,$uid,$p,$old))return;
   try{
    $token=ms_token($slot,$uid);if(!msdelta_current($slot,$uid,$p)){if(!empty(msdelta_policy($slot,$uid)['enabled']))$result['failed']++;return;}
    $headers=publishing_bearer($token);
    $who=$http('GET','https://graph.microsoft.com/v1.0/me?$select=id,displayName,mail,userPrincipalName',$headers)['data']??[];
    $identity=ms_identity($who,$slot);if($identity['id']!==ms_record($slot,$uid)['identity']['id'])throw new MicrosoftWorkspaceException('Outlook identity changed.');
    if(!msdelta_current($slot,$uid,$p)){if(!empty(msdelta_policy($slot,$uid)['enabled']))$result['failed']++;return;}
    $new=msdelta_fetch($old,$now,$headers,$http);$new['generation']=$p['generation'];
    if(msdelta_commit($slot,$uid,$p,$new))$result['checked']++;
   }catch(Throwable $e){if(msdelta_commit($slot,$uid,$p,msdelta_failure($old,$e,$now)))$result['failed']++;}
  });}catch(Throwable){$result['failed']++;}
 }
 return $result;
}
function msdelta_status(string $slot,int $uid,int $now):array {
 $p=msdelta_policy($slot,$uid);$r=ms_record($slot,$uid);$out=['slot'=>$slot,'enabled'=>!empty($p['enabled']),'eligible'=>msdelta_ready($r),'fresh'=>false,'state'=>'disabled','events'=>[],'observed'=>0,'retry_at'=>0];
 if(!$out['enabled'])return $out;
 if(!msdelta_current($slot,$uid,$p)){$out['state']='connection changed — review policy';return $out;}
 $cache=comm_get(msdelta_key($slot,$uid,'cache'));if(($cache['generation']??'')!==$p['generation']){$out['state']='not observed';return $out;}
 $out['observed']=(int)($cache['observed']??0);$out['retry_at']=(int)($cache['retry_at']??0);$out['state']=$cache['state']??'not observed';
 $out['fresh']=$out['state']==='checked'&&$out['observed']>=$now-900&&$out['observed']<=$now+60&&($cache['from']??'9999')<=gmdate('Y-m-d',$now-86400)&&($cache['until']??'')>=gmdate('Y-m-d',$now+15*86400);
 $out['mode']=$cache['mode']??'not observed';$out['error']=$cache['error']??'';$out['events']=array_values($cache['events']??[]);
 if(!msdelta_current($slot,$uid,$p))return array_replace($out,['fresh'=>false,'state'=>'connection changed — review policy','events'=>[],'observed'=>0,'retry_at'=>0,'mode'=>'not observed','error'=>'']);
 usort($out['events'],static fn($a,$b)=>$a['start']<=>$b['start']);return $out;
}
/** Use only fresh selected observations for additional local conflict checks.
 * Existing public booking and remote exports continue live free/busy checks. */
function msdelta_local_busy(int $uid,int $now):array {
 if($uid!==(int)(comm_config()['owner']??0))return [];
 $busy=[];foreach(ms_accounts()as$slot=>$email){$r=msdelta_status($slot,$uid,$now);if(!$r['enabled'])continue;if(!$r['fresh'])throw new MicrosoftWorkspaceException('Selected Outlook observation is stale or incomplete. Review calendar continuity before generating more work.');foreach($r['events']as$e)if($e['busy'])$busy[]=[$e['start'],$e['end']];}
 return $busy;
}
function msdelta_exceptions(int $uid,int $now,string $selected):array {
 if($selected!=='all'||$uid!==(int)(comm_config()['owner']??0))return [];
 $out=[];foreach(ms_accounts()as$slot=>$email){$r=msdelta_status($slot,$uid,$now);if($r['enabled']&&!$r['fresh'])$out[]=['kind'=>'Outlook calendar recovery','title'=>ucfirst($slot).' calendar observation requires review','entity'=>'unassigned','reason'=>'Selected Outlook cache is stale, incomplete or no longer bound to the confirmed grant. Review before relying on local availability.','url'=>'/write/microsoft#calendar-continuity','critical'=>true];}return $out;
}
function calendar_refresh_work():array {
 $result=['enabled'=>false,'checked'=>0,'failed'=>0];
 foreach(['gcs_work','msdelta_work']as$fn)try{$r=$fn();$result['enabled']=$result['enabled']||!empty($r['enabled']);$result['checked']+=(int)($r['checked']??0);$result['failed']+=(int)($r['failed']??0);}catch(Throwable){$result['enabled']=true;$result['failed']++;}
 return $result;
}
