<?php
declare(strict_types=1);
require_once __DIR__.'/../app/microsoft_workspace.php';
function publishing_json(mixed $v): string{return json_encode($v,JSON_THROW_ON_ERROR);}
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
function rejected(callable $fn,string $label):void {try{$fn();}catch(MicrosoftWorkspaceException){return;}throw new RuntimeException($label);}
$store=[];$reads=[];$refreshes=0;
function comm_get(string $key,array $default=[]):array{return $GLOBALS['store'][$key]??$default;}
function comm_put(string $key,array $value):void{$GLOBALS['store'][$key]=$value;}
function comm_lock(string $key,callable $work):mixed{return $work();}
function publishing_bearer(string $token):array{return ['Authorization: Bearer '.$token];}
function meetings_token_request(string $provider,array $grant):array{$GLOBALS['refreshes']++;check($provider==='microsoft'&&$grant['grant_type']==='refresh_token','Only delegated refresh.');return ['access_token'=>'refreshed-fixture','scope'=>'User.Read Calendars.Read','expires_at'=>time()+3600];}
function publishing_http(string $method,string $url,array $headers):array{
 check($method==='GET'&&str_starts_with($url,'https://graph.microsoft.com/v1.0/me/'),'Only fixed own-account Graph reads.');$GLOBALS['reads'][]=$url;
 return ['data'=>$GLOBALS['response']??['value'=>[]]];
}
$accounts=ms_accounts();check(count($accounts)===2&&count(array_unique($accounts))===2,'Two canonical target identities, with organisation aliases grouped.');
foreach($accounts as$slot=>$email){$who=ms_identity(['id'=>'fixture-'.$slot,'mail'=>strtoupper($email)],$slot);check($who['email']===$email,'Exact target matched case-insensitively.');rejected(fn()=>ms_identity(['id'=>'other','mail'=>'other@example.com'],$slot),'Wrong account rejected.');rejected(fn()=>ms_identity(['mail'=>$email],$slot),'Missing identity rejected.');}
rejected(fn()=>ms_identity(['id'=>'x','mail'=>[],'userPrincipalName'=>[]],'personal'),'Malformed identities rejected.');rejected(fn()=>ms_key('../personal'),'Invalid account slot rejected.');
$alias=ms_identity(['id'=>'foundation-fixture','mail'=>'isaac@goblisgroup.com'],'group');check($alias['email']==='isaac@goblisgroup.com'&&$alias['canonical_email']==='isaac@goblisfoundation.org','Owner-confirmed Group alias maps to one canonical account while retaining the actual returned address.');$alias=ms_identity(['id'=>'foundation-fixture','mail'=>'isaac@goblisfoundation.com'],'group');check($alias['canonical_email']==='isaac@goblisfoundation.org','Confirmed Foundation .com relationship shares the canonical connection.');$alias=ms_identity(['id'=>'foundation-fixture','mail'=>'isaac@waithakandegwa.com'],'group');check($alias['canonical_email']==='isaac@goblisfoundation.org','Owner-confirmed personal domain alias shares the organisation connection.');rejected(fn()=>ms_identity(['id'=>'x','mail'=>'isaac@goblisfoundation.org'],'personal'),'Organisation account is never merged into the personal identity.');
check(ms_has_scope(['https://graph.microsoft.com/Calendars.Read'],'calendars.read'),'Qualified grants recognized.');check(!ms_has_scope(['Mail.ReadWrite'],'Mail.ReadBasic'),'Unreturned grant not inferred.');rejected(fn()=>ms_granted([]),'Missing actual grants rejected.');
check(!in_array('Mail.Send',ms_scopes(),true)&&!in_array('Files.ReadWrite.All',ms_scopes(),true),'No sending or tenant-wide write grant.');
foreach(ms_features()as$key=>$d){$q=ms_query($key);$p=parse_url($q['url']);parse_str($p['query'],$params);check($p['host']==='graph.microsoft.com'&&(int)$params['$top']===20,'Bounded fixed endpoint.');check(!preg_match('/body|content|attachment/i',$params['$select']??''),'No mail bodies, attachments or file content.');if($key==='tasks')check(!isset($params['$select']),'To Do does not receive unsupported select query.');if($key==='calendar')check(strtotime($params['endDateTime'])-strtotime($params['startDateTime'])===604800,'Seven-day agenda.');}
rejected(fn()=>ms_query('https://evil.example'),'Arbitrary endpoint rejected.');check(ms_value(['emailAddress'=>['address'=>'test@example.com']])==='test@example.com','Sender address rendered.');check(ms_value(['dateTime'=>'2026-10-25T09:00:00','timeZone'=>'UTC'])==='Sun 25 Oct 2026, 12:00 EAT','Nairobi dates.');
$state=str_repeat('a',64);$_SESSION=['ms_workspace_oauth'=>['state_hash'=>hash('sha256',$state),'uid'=>7,'expires'=>time()+600,'slot'=>'personal']];check(ms_consume($state,7)['slot']==='personal','Owner-bound state consumed.');check(ms_callback_replay($state,7)&&!ms_callback_replay($state,8)&&!ms_callback_replay(str_repeat('b',64),7),'Only the same consumed callback and owner get a harmless redirect.');rejected(fn()=>ms_consume($state,7),'No state replay.');$_SESSION['ms_workspace_consumed']['expires']=time()-1;check(!ms_callback_replay($state,7),'Callback tombstone expires.');
foreach([['uid'=>8,'expires'=>time()+600],['uid'=>7,'expires'=>time()-1]]as$bad){$_SESSION=['ms_workspace_oauth'=>['state_hash'=>hash('sha256',$state)]+$bad];rejected(fn()=>ms_consume($state,7),'Other owner or expired state rejected.');}
$_SESSION=['ms_workspace_oauth'=>['state_hash'=>hash('sha256',$state),'uid'=>7,'expires'=>time()+600]];rejected(fn()=>ms_consume(str_repeat('b',64),7),'Wrong state rejected.');
$record=['owner'=>7,'status'=>'connected','identity'=>['id'=>'fixture','email'=>$accounts['personal']],'scopes'=>ms_scopes(),'token'=>['access_token'=>'fixture','expires_at'=>time()+3600]];comm_put(ms_key('personal'),$record);
check(ms_record('personal',8)===[],'Other owner cannot read grant.');rejected(fn()=>ms_token('group',7),'Other account does not inherit access.');
$response=['value'=>[['subject'=>'Fixture meeting','start'=>['dateTime'=>'2026-10-25T09:00:00','timeZone'=>'UTC'],'end'=>['dateTime'=>'2026-10-25T10:00:00','timeZone'=>'UTC'],'private-extra'=>'not exposed']]];
$report=ms_read('personal','calendar',7);check(count($report['rows'])===1&&!isset($report['rows'][0]['private-extra']),'Only approved projection returned.');
$record['scopes']=['User.Read'];comm_put(ms_key('personal'),$record);$count=count($reads);rejected(fn()=>ms_read('personal','mail',7),'Missing grant rejected.');check(count($reads)===$count,'Missing grant makes no data request.');
$record['token']['expires_at']=time()-1;$record['token']['refresh_token']='fixture-refresh';comm_put(ms_key('personal'),$record);check(ms_token('personal',7)==='refreshed-fixture'&&$refreshes===1,'Expired token refreshed.');check(ms_record('personal',7)['token']['refresh_token']==='fixture-refresh','Omitted refresh token retained.');
$record['status']='pending_confirmation';comm_put(ms_key('personal'),$record);rejected(fn()=>ms_token('personal',7),'Unconfirmed identity cannot read.');
$interval=['start'=>['dateTime'=>'2026-10-25T09:00:00'],'end'=>['dateTime'=>'2026-10-25T10:00:00'],'showAs'=>'busy'];
check(ms_busy_rows(['value'=>[$interval]])===[[1792918800,1792922400]],'Busy interval normalized to UTC.');check(ms_busy_rows(['value'=>[array_replace($interval,['showAs'=>'free']),array_replace($interval,['isCancelled'=>true])]])===[],'Free/cancelled events excluded.');
rejected(fn()=>ms_busy_rows(['value'=>[$interval],'@odata.nextLink'=>'https://example.invalid']),'Incomplete availability fails closed.');rejected(fn()=>ms_busy_rows(['value'=>[['start'=>[],'end'=>[]]]]),'Malformed availability fails closed.');
$record['status']='connected';$record['scopes']=['User.Read','Calendars.Read'];$record['token']=['access_token'=>'fixture','expires_at'=>time()+3600];$record['booking_conflicts']=false;comm_put(ms_key('personal'),$record);$count=count($reads);check(ms_booking_busy(7,'2026-10-25T00:00:00Z','2026-10-26T00:00:00Z')===[]&&count($reads)===$count,'Unselected accounts make no background availability request.');
$record['booking_conflicts']=true;comm_put(ms_key('personal'),$record);$response=['value'=>[$interval]];check(count(ms_booking_busy(7,'2026-10-25T00:00:00Z','2026-10-26T00:00:00Z'))===1,'Selected account supplies only busy intervals.');
$response=['value'=>[],'@odata.nextLink'=>'https://example.invalid'];rejected(fn()=>ms_booking_busy(7,'2026-10-25T00:00:00Z','2026-10-26T00:00:00Z'),'Selected incomplete account blocks availability.');
$record['status']='pending_confirmation';comm_put(ms_key('personal'),$record);rejected(fn()=>ms_booking_busy(7,'2026-10-25T00:00:00Z','2026-10-26T00:00:00Z'),'Selected reconnecting account does not become silently free.');
check(ms_revision(['token'=>'a'])!==ms_revision(['token'=>'b']),'Grant revisions invalidate stale confirmation.');
$alias=ms_identity(['id'=>'alias-afritrace','mail'=>'isaac@afritracelink.com'],'group');check($alias['canonical_email']==='isaac@goblisfoundation.org','AfriTrace is an owner-confirmed Foundation alias, not another Microsoft slot');
echo "Microsoft identity, OAuth state, refresh, projection and booking conflict checks passed.\n";


// Read-only per-account calendar continuity; no real network or provider credentials.
if(!class_exists('PublishingRemoteException')){class PublishingRemoteException extends RuntimeException{public function __construct(string $message,public readonly int $httpStatus=0){parent::__construct($message);}}}
function comm_config():array{return ['owner'=>7];}
$now=strtotime('2026-12-11T12:00:00Z');
$next='https://graph.microsoft.com/v1.0/me/calendarView/delta?$skiptoken=fixture-page';
$delta='https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=fixture-delta';
$newDelta='https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=fixture-new';
$event=['id'=>'private-event-id','subject'=>'Ordinary fixture subject','start'=>['dateTime'=>'2026-12-12T09:00:00.0000000','timeZone'=>'UTC'],'end'=>['dateTime'=>'2026-12-12T10:00:00','timeZone'=>'UTC'],'showAs'=>'busy','sensitivity'=>'normal','body'=>['content'=>'DO NOT RETAIN BODY'],'attendees'=>[['emailAddress'=>['address'=>'private-attendee@example.invalid']]],'onlineMeeting'=>['joinUrl'=>'https://example.invalid/private-meeting']];
$private=array_replace($event,['id'=>'private-sensitivity-event','subject'=>'MASK PRIVATE SUBJECT','sensitivity'=>'private']);
$pages=[['value'=>[$event],'@odata.nextLink'=>$next],['value'=>[$private],'@odata.deltaLink'=>$delta]];$requests=[];
$transport=static function($method,$url,$headers)use(&$pages,&$requests){check($method==='GET','Calendar continuity only reads');$requests[]=$url;check(in_array('Prefer: outlook.timezone="UTC"',$headers,true),'UTC on every delta page');return ['data'=>array_shift($pages)];};
$full=msdelta_fetch([],$now,[],$transport);
check(count($requests)===2&&$requests[1]===$next&&$full['cursor']===$delta&&$full['mode']==='full'&&count($full['events'])===2,'Full snapshot only after all pages and exact cursor');
check(!str_contains(json_encode($full),'DO NOT RETAIN BODY')&&!str_contains(json_encode($full),'private-attendee')&&!str_contains(json_encode($full),'private-meeting')&&!str_contains(json_encode($full),'MASK PRIVATE SUBJECT')&&!str_contains(json_encode($full),'private-event-id'),'Minimal projection masks private subject and excludes raw IDs and extra response data');
check(!str_contains($requests[0],'$select'),'Calendar delta does not request unsupported select');
$pages=[['value'=>[['id'=>$event['id'],'@removed'=>['reason'=>'deleted']],array_replace($private,['showAs'=>'free'])],'@odata.deltaLink'=>$newDelta]];$requests=[];
$changed=msdelta_fetch($full,$now+60,[],$transport);
check($requests===[$delta]&&$changed['mode']==='incremental'&&count($changed['events'])===1&&!array_values($changed['events'])[0]['busy'],'Deltas apply removals and free-state updates using exact opaque cursor');
check(count($full['events'])===2,'Original observation remains immutable during fetch');
foreach(['https://graph.microsoft.com.evil.invalid/v1.0/me/calendarView/delta?$skiptoken=x','https://evil.invalid@graph.microsoft.com/v1.0/me/calendarView/delta?$skiptoken=x','https://graph.microsoft.com:443/v1.0/me/calendarView/delta?$skiptoken=x','https://graph.microsoft.com/v1.0/me/messages?$skiptoken=x','https://graph.microsoft.com/v1.0/me/calendarView/delta?$skiptoken=x#fragment','https://graph.microsoft.com/v1.0/me/calendarView/delta?$skiptoken=x&other=y']as$url)rejected(fn()=>msdelta_cursor($url,'next'),'Unsafe continuation rejected');
rejected(fn()=>msdelta_cursor($next,'delta'),'Continuation type cannot substitute a different cursor');
rejected(fn()=>msdelta_fetch($full,$now+60,[],static fn()=>['data'=>['value'=>[]]]),'Missing terminal cursor cannot replace a complete snapshot');
rejected(fn()=>msdelta_fetch($full,$now+60,[],static fn()=>['data'=>['value'=>[],'@odata.nextLink'=>$next]]),'Repeated continuation rejected');
$resetCalls=0;$reset=static function($m,$url,$h)use(&$resetCalls,$delta,$newDelta,$event){$resetCalls++;if($resetCalls===1){check($url===$delta,'First request uses stored cursor');throw new PublishingRemoteException('expired fixture',410);}check(str_contains($url,'startDateTime='),'Expired delta resets to fixed full window');return ['data'=>['value'=>[$event],'@odata.deltaLink'=>$newDelta]];};
$rebuilt=msdelta_fetch($full,$now+60,[],$reset);check($resetCalls===2&&$rebuilt['mode']==='full'&&count($rebuilt['events'])===1,'410 rebuild replaces only after complete full response');
$conflictCalls=0;$conflict=static function($m,$url,$h)use(&$conflictCalls,$event,$newDelta){$conflictCalls++;return ['data'=>['value'=>$conflictCalls===1?[$event,array_replace($event,['showAs'=>'free'])]:[$event],'@odata.deltaLink'=>$newDelta]];};
$rebuilt=msdelta_fetch($full,$now+60,[],$conflict);check($conflictCalls===2&&$rebuilt['mode']==='full'&&count($rebuilt['events'])===1,'Conflicting duplicate versions cause one complete rebuild');
rejected(fn()=>msdelta_fetch([],$now,[],static fn()=>['data'=>['value'=>[$event,array_replace($event,['showAs'=>'free'])],'@odata.deltaLink'=>$newDelta]]),'Conflicting full response fails closed');
$requests=[];$pages=[['value'=>[$event],'@odata.deltaLink'=>$newDelta]];$tomorrow=msdelta_fetch($full,$now+86400,[],$transport);check($tomorrow['mode']==='full'&&str_contains($requests[0],'startDateTime='),'Rolling date boundary starts full observation');
foreach(['2026-02-30T10:00:00','2026-12-12T25:00:00','2026-12-12T10:00:00+03:00']as$bad)rejected(fn()=>msdelta_time(['dateTime'=>$bad,'timeZone'=>'UTC']),'Invalid UTC time rejected');
rejected(fn()=>msdelta_time(['dateTime'=>'2026-12-12T10:00:00','timeZone'=>'Africa/Nairobi']),'Unverified timezone rejected');

$record['status']='connected';$record['scopes']=['User.Read','Calendars.Read'];$record['verified_at']=$now;$record['sync_grant']='fixture-generation';$record['token']=['access_token'=>'fixture','expires_at'=>time()+3600];comm_put(ms_key('personal'),$record);
check(!msdelta_work($now,static function(){throw new LogicException('Disabled cache must not make provider calls');})['enabled'],'Private refresh defaults disabled');
$policy=['revision'=>ms_revision($record),'enabled'=>'1','confirm'=>'1'];
rejected(fn()=>msdelta_set('personal',8,$policy),'Another writer cannot approve refresh');
rejected(fn()=>msdelta_set('personal',7,array_replace($policy,['confirm'=>'0'])),'Explicit policy confirmation required');
msdelta_set('personal',7,$policy);check(!msdelta_policy('group',7)['enabled'],'One selected identity does not opt in the other');
$readCalls=0;$http=static function($m,$url,$h)use(&$readCalls,$record,$event,$delta){$readCalls++;check($m==='GET','No provider mutation');if(str_contains($url,'/me?$select='))return ['data'=>['id'=>$record['identity']['id'],'mail'=>$record['identity']['email']]];return ['data'=>['value'=>[$event],'@odata.deltaLink'=>$delta]];};
check(msdelta_work($now,$http)['checked']===1&&$readCalls===2,'Worker rechecks exact identity before reading selected calendar');
$status=msdelta_status('personal',7,$now);check($status['fresh']&&count($status['events'])===1&&!array_key_exists('cursor',$status),'Status contains no delta cursor or raw credentials');
check(msdelta_local_busy(7,$now)===[[$status['events'][0]['start'],$status['events'][0]['end']]],'Fresh busy observation feeds local conflict checks');
check(msdelta_local_busy(8,$now)===[],'Other writer gets no selected observations');
check(msdelta_work($now+60,$http)['checked']===0&&$readCalls===2,'Bounded worker does not repeatedly refresh');
$failCalls=0;$failing=static function($m,$url,$h)use(&$failCalls,$record){$failCalls++;if(str_contains($url,'/me?$select='))return ['data'=>['id'=>$record['identity']['id'],'mail'=>$record['identity']['email']]];throw new PublishingRemoteException('secret response should not persist',429);};
check(msdelta_work($now+901,$failing)['failed']===1,'Provider rate limit recorded');
$stale=msdelta_status('personal',7,$now+901);check(!$stale['fresh']&&count($stale['events'])===1&&$stale['observed']===$now&&!str_contains(json_encode($stale),'secret response'),'Failed refresh retains prior observation marked stale without raw error');
rejected(fn()=>msdelta_local_busy(7,$now+901),'Selected stale calendar fails closed for local slot generation');
check(count(msdelta_exceptions(7,$now+901,'all'))===1&&msdelta_exceptions(7,$now+901,'goblis-group')===[],'Shared-account coverage appears in all-context exceptions, not an invented institutional assignment');
msdelta_work($now+902,$failing);check($failCalls===2,'Failure backoff prevents immediate network retry');
$revoke=static function($m,$url,$h)use($record,$event,$delta,$policy){if(str_contains($url,'/me?$select='))return ['data'=>['id'=>$record['identity']['id'],'mail'=>$record['identity']['email']]];msdelta_set('personal',7,array_replace($policy,['enabled'=>'0']));msdelta_set('personal',7,$policy);return ['data'=>['value'=>[$event],'@odata.deltaLink'=>$delta]];};
msdelta_work($now+1802,$revoke);check(msdelta_status('personal',7,$now+1802)['events']===[],'Response from revoked generation cannot repopulate the cache after reenable');
msdelta_work($now+2703,$http);check(msdelta_status('personal',7,$now+2703)['fresh'],'New explicit generation receives its own full snapshot');
$record['identity']['id']='different-returned-id';comm_put(ms_key('personal'),$record);
check(!msdelta_status('personal',7,$now+2703)['fresh']&&msdelta_status('personal',7,$now+2703)['events']===[],'Changed identity hides prior observation');
msdelta_set('personal',7,['revision'=>ms_revision($record),'confirm'=>'1']);
check(!msdelta_status('personal',7,$now+2703)['enabled']&&comm_get(msdelta_key('personal',7,'cache'))===[],'Revocation clears the cached private observation');
echo "PASS: complete Outlook delta pagination, safe cursors, reset/rebuild, privacy projection, verified identity, backoff, stale coverage and revocation.\n";
