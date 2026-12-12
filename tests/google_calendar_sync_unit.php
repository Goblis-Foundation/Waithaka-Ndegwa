<?php
declare(strict_types=1);
require_once __DIR__.'/../app/google_calendar_sync.php';
final class PublishingRemoteException extends RuntimeException {public function __construct(string $m,public readonly int $httpStatus=0){parent::__construct($m);}}
$checks=0;$store=[];$requests=[];
function check(bool $v,string $m):void{$GLOBALS['checks']++;if(!$v)throw new RuntimeException($m);}
function denied(callable $f,string $m):void{try{$f();}catch(RuntimeException){check(true,$m);return;}throw new RuntimeException($m);}
function publishing_json(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR);}
function publishing_decode(string $v):array{return json_decode($v,true,32,JSON_THROW_ON_ERROR);}
function comm_get(string $k,array $default=[]):array{return $GLOBALS['store'][$k]??$default;}
function comm_put(string $k,array $v):void{$GLOBALS['store'][$k]=$v;}
function comm_lock(string $k,callable $f):mixed{if(isset($GLOBALS['lock_hook'])&&$k===($GLOBALS['hook_key']??'')){$hook=$GLOBALS['lock_hook'];unset($GLOBALS['lock_hook']);$hook();}return $f();}
function url(string $p):string{return 'https://example.invalid'.$p;}
function google_workspace_shift_date(string $date,int $days):string{return (new DateTimeImmutable($date.'T00:00:00Z'))->modify(($days>=0?'+':'').$days.' days')->format('Y-m-d');}
function fixture_event(string $id='a'):array{return ['id'=>$id,'summary'=>'Private title','start'=>['dateTime'=>'2026-10-29T10:00:00+03:00'],'end'=>['dateTime'=>'2026-10-29T11:00:00+03:00'],'etag'=>'v1','attendees'=>[['email'=>'never-copy@example.invalid']],'description'=>'private body excluded','attachments'=>[['fileUrl'=>'private-file']],'organizer'=>['self'=>true,'email'=>'private-organizer@example.invalid'],'conferenceData'=>['entryPoints'=>[['entryPointType'=>'video','uri'=>'https://meet.google.com/aaa-bbbb-ccc'],['entryPointType'=>'phone','uri'=>'tel:private']]]];}
$now=strtotime('2026-10-28T12:00:00Z');$pages=[['items'=>[fixture_event()],'nextPageToken'=>'page-2'],['items'=>[fixture_event('b')],'nextSyncToken'=>'token-1']];
$http=static function($method,$url,$h)use(&$pages){$GLOBALS['requests'][]=$url;check($method==='GET','Calendar content is read only');parse_str(parse_url($url,PHP_URL_QUERY),$q);check($q['singleEvents']==='true'&&$q['showDeleted']==='true','Stable sync parameters');return ['data'=>array_shift($pages)];};
$full=gcs_fetch('selected@example.invalid',[],$now,[],$http);check($full['mode']==='full'&&$full['sync_token']==='token-1'&&count($full['events'])===2,'Complete paginated full sync');check(!isset($full['events']['a']['attendees'],$full['events']['a']['description'],$full['events']['a']['attachments'],$full['events']['a']['organizer']['email']),'Only projected private agenda fields copied');check(count($full['events']['a']['conferenceData']['entryPoints'])===1,'No telephone conference details copied');
parse_str(parse_url($requests[1],PHP_URL_QUERY),$q);check($q['pageToken']==='page-2'&&isset($q['timeMin'],$q['timeMax']),'Initial pages preserve fixed window');
$requests=[];$pages=[['items'=>[['id'=>'a','status'=>'cancelled'],fixture_event('c')],'nextPageToken'=>'delta-2'],['items'=>[],'nextSyncToken'=>'token-2']];$next=gcs_fetch('selected@example.invalid',$full,$now+60,[],$http);check(!isset($next['events']['a'])&&isset($next['events']['b'],$next['events']['c'])&&$next['mode']==='incremental','Deltas retain unchanged and delete cancelled events');foreach($requests as$url){parse_str(parse_url($url,PHP_URL_QUERY),$q);check($q['syncToken']==='token-1'&&!isset($q['timeMin'],$q['timeMax'],$q['orderBy']),'Each delta page uses same token and no incompatible filters');}
$n=0;$reset=static function($method,$url,$h)use(&$n){$n++;parse_str(parse_url($url,PHP_URL_QUERY),$q);if($n===1){check(isset($q['syncToken']),'First request incremental');throw new PublishingRemoteException('expired',410);}check(!isset($q['syncToken'])&&isset($q['timeMin']),'410 starts a new bounded full sync');return ['data'=>['items'=>[fixture_event('fresh')],'nextSyncToken'=>'fresh-token']];};$fresh=gcs_fetch('selected@example.invalid',$next,$now+120,[],$reset);check(array_keys($fresh['events'])===['fresh']&&$fresh['mode']==='full','Expired tokens do not mix stale and full data');
$incomplete=static fn()=>['data'=>['items'=>[],'nextPageToken'=>'same-page']];denied(fn()=>gcs_fetch('selected',[],$now,[],$incomplete),'Repeated pagination rejected');$noToken=static fn()=>['data'=>['items'=>[]]];denied(fn()=>gcs_fetch('selected',$full,$now,[],$noToken),'Missing final sync token cannot commit');check(count($full['events'])===2&&$full['sync_token']==='token-1','Failed fetch leaves original snapshot unchanged');
$tomorrow=static function($method,$url,$h){parse_str(parse_url($url,PHP_URL_QUERY),$q);check(!isset($q['syncToken'])&&$q['timeMin']==='2026-10-28T00:00:00Z','Rolling date resets bounded window');return ['data'=>['items'=>[],'nextSyncToken'=>'tomorrow']];};gcs_fetch('selected',$full,$now+86400,[],$tomorrow);
$bad=fixture_event();unset($bad['start']);denied(fn()=>gcs_event($bad),'Missing event time rejected');$bad=fixture_event();$bad['summary']=str_repeat('x',501);denied(fn()=>gcs_event($bad),'Oversized projection rejected');
$token='private-random-token';$channel=['id'=>str_repeat('a',32),'status'=>'active','token_hash'=>hash('sha256',$token),'resource'=>'resource-1','expires'=>$now+1000,'number'=>'9'];$headers=['id'=>$channel['id'],'token'=>$token,'resource'=>'resource-1','number'=>'10','state'=>'exists'];check(gcs_notice_valid($channel,$headers,$now),'Authenticated next notification');
foreach(['token'=>'wrong','resource'=>'other','id'=>str_repeat('b',32),'number'=>'9','state'=>'malicious']as$key=>$value)check(!gcs_notice_valid($channel,array_replace($headers,[$key=>$value]),$now),'Reject wrong '.$key);check(!gcs_notice_valid(array_replace($channel,['status'=>'pending']),$headers,$now),'Early sync notification before watch response cannot bind resource');check(!gcs_notice_valid(array_replace($channel,['expires'=>$now]),$headers,$now),'Expired channel rejected');check(!gcs_notice_valid($channel,array_replace($headers,['number'=>'01']),$now),'Noncanonical sequence rejected');check(gcs_notice_valid(array_replace($channel,['number'=>'9999999999999999999']),array_replace($headers,['number'=>'10000000000000000000']),$now),'Sequence comparison cannot overflow integer');
$a=['id'=>1,'user_id'=>7,'google_sub'=>'account-7','verified_at'=>'version-1','selected_json'=>'["selected"]','status'=>'connected'];comm_put('google.calendar.sync.7',['enabled'=>true]);comm_put(gcs_key(1,'selected'),$full+['revision'=>gcs_revision($a)]);check(count(gcs_cached($a,'selected','2026-10-28','2026-10-30',$now)['items'])===2,'Fresh selected snapshot usable for agenda');check(gcs_cached($a,'unselected','2026-10-28','2026-10-30',$now)===null,'Unselected calendar cannot use cache');check(gcs_cached($a,'selected','2026-10-28','2026-10-30',$now+901)===null,'Stale cache falls back to live read');check(gcs_cached(array_replace($a,['verified_at'=>'new']),'selected','2026-10-28','2026-10-30',$now)===null,'Reauthorization invalidates old cache');check(gcs_cached($a,'selected','2026-09-01','2026-09-02',$now)===null,'Out-of-window reads stay live');
$calls=[];$watch=static function($method,$url,$h,$body,$form,$mutating)use(&$calls,$now){$calls[]=[$method,$url,$body];check($method==='POST'&&$mutating,'Watch mutation marked explicitly');if(str_ends_with($url,'/stop'))return ['data'=>[]];check($body['address']==='https://example.invalid/hooks/google-calendar'&&strlen($body['token'])===64,'Fixed HTTPS webhook and unguessable token');return ['data'=>['id'=>$body['id'],'resourceId'=>'new-resource','expiration'=>(string)(($now+86400)*1000)]];};
$old=['channel'=>['id'=>str_repeat('c',32),'resource'=>'old-resource','expires'=>$now+100]];$new=gcs_watch($a,'selected',gcs_key(1,'selected'),$old,[],$watch,$now);check($new['status']==='active'&&count($calls)===2,'Replacement verified before old channel stopped');check(($store['google.calendar.channel.'.str_repeat('c',32)]['status']??'')==='stopped','Old receipt invalidated');check(!isset($new['token']),'Plain notification secret not retained');$calls=[];gcs_watch($a,'selected',gcs_key(1,'selected'),['channel'=>$new],[],$watch,$now);check($calls===[],'Healthy channel not unnecessarily renewed');
// Worker orchestration: revocation during a network request cannot resurrect private data.
function comm_config():array{return ['owner'=>7];}
function comm_records(string $prefix,int $limit=2000):array{return array_values(array_filter($GLOBALS['store'],static fn($k)=>str_starts_with($k,$prefix.'.'),ARRAY_FILTER_USE_KEY));}
function db():object{return new class{function prepare(string $sql):object{return new class{function execute(array $args):void{unset($GLOBALS['store'][substr($args[0],14)]);}};}};}
function google_calendar_accounts(int $uid):array{return [$GLOBALS['worker_account']];}
function google_calendar_owned(int $id,int $uid):array{if($id!==1||$uid!==7)throw new RuntimeException('Wrong owner');return $GLOBALS['worker_account'];}
function google_calendar_token(array $a):string{if(isset($GLOBALS['token_error']))throw $GLOBALS['token_error'];return 'synthetic-only';}
function publishing_bearer(string $t):array{return ['Authorization: Bearer '.$t];}
$GLOBALS['worker_account']=$a;$store=[];$key=gcs_key(1,'selected');gcs_preferences(7,true,false);
$result=gcs_work($now,static fn()=>['data'=>['items'=>[fixture_event()],'nextSyncToken'=>'worker-token']]);check($result['checked']===1&&isset($store[$key]['events']['a']),'Worker stores only complete selected snapshot');
$before=$store[$key];$result=gcs_work($now+901,static function(){throw new RuntimeException('private-provider-secret');});check($result['failed']===1&&$store[$key]['events']===$before['events']&&!str_contains(publishing_json($store[$key]),'private-provider-secret'),'Provider failure preserves stale snapshot with generic error');
$result=gcs_work($now+1802,static function(){gcs_preferences(7,false,false);return ['data'=>['items'=>[fixture_event()],'nextSyncToken'=>'late-token']];});check(!isset($store[$key])&&$result['checked']===0,'Disable during successful fetch cannot restore cache');
gcs_preferences(7,true,false);$result=gcs_work($now+2703,static function(){gcs_preferences(7,false,false);throw new RuntimeException('late failure');});check(!isset($store[$key])&&$result['failed']===0,'Disable during failed fetch cannot restore old cache');
gcs_preferences(7,true,false);$result=gcs_work($now+3604,static function(){gcs_preferences(7,false,false);gcs_preferences(7,true,false);return ['data'=>['items'=>[fixture_event()],'nextSyncToken'=>'old-generation']];});check(!isset($store[$key]),'Disable and re-enable rejects response from old preference generation');
$result=gcs_work($now+4505,static function(){$GLOBALS['worker_account']['selected_json']='[]';return ['data'=>['items'=>[fixture_event()],'nextSyncToken'=>'unselected']];});check(empty($store[$key]['events']),'Unselection during read prevents snapshot commit');gcs_work($now+5406,static function(){throw new RuntimeException('Must not call provider');});check(!isset($store[$key]),'Next worker removes unselected local record');
$GLOBALS['worker_account']=$a;$store=[];gcs_preferences(7,false,false);$result=gcs_work($now,static function(){throw new RuntimeException('Disabled worker must never call provider');});check(!$result['enabled'],'Background refresh defaults and disables without provider calls');
foreach(['2026-02-30','2026-10-29T25:00:00Z','2026-10-29T10:00:00']as$value){$bad=fixture_event();$bad['start']=str_contains($value,'T')?['dateTime'=>$value]:['date'=>$value];denied(fn()=>gcs_event($bad),'Invalid or unzoned event time rejected');}
// Live first-attempt failure must retain backoff even when no successful snapshot exists.
$GLOBALS['worker_account']=$a;$store=[];gcs_preferences(7,true,false);$callCount=0;
$failure=static function()use(&$callCount){$callCount++;throw new PublishingRemoteException('private-provider-secret',429);};
gcs_work($now,$failure);$first=$store[$key];check($first['revision']===gcs_revision($a)&&$first['failures']===1,'Initial failure retains revision and retry history');check($first['retry_at']>=$now+300&&$first['retry_at']<=$now+360,'Initial transient backoff includes bounded jitter');
comm_put($key.'.notice',['at'=>$now+61,'number'=>'1']);$result=gcs_work($now+61,$failure);check($callCount===1&&$result['failed']===0,'Manual checks and notifications cannot bypass a pending retry');
gcs_work($first['retry_at'],$failure);$second=$store[$key];check($second['failures']===2&&$second['retry_at']>=$first['retry_at']+600,'Consecutive failures increase delay instead of retrying every minute');check(!str_contains(publishing_json($second),'private-provider-secret'),'Only classified status is persisted');
check(gcs_cached($a,'selected','2026-10-28','2026-10-30',$now+62)===null,'Failed snapshot cannot appear as fresh agenda data');
$result=gcs_work($second['retry_at'],static fn()=>['data'=>['items'=>[],'nextSyncToken'=>'recovered']]);check($result['checked']===1&&empty($store[$key]['error'])&&empty($store[$key]['retry_at'])&&empty($store[$key]['failures']),'Complete success clears failure history');
foreach([400,401,403,404,429,500,503]as$status){$classified=gcs_failure(new PublishingRemoteException('do-not-store-token',$status),'access',1,$now);check(str_contains($classified['error'],'HTTP '.$status)&&!str_contains(publishing_json($classified),'do-not-store-token'),'HTTP classification never copies provider body');if(in_array($status,[400,401,404],true))check($classified['retry_at']>=$now+1800,'Rejected access/request uses slower review interval');}
check(gcs_failure(new RuntimeException('secret'),'events',99,$now)['retry_at']===$now+3600,'Repeated failures cap retries at one hour');
$store=[];gcs_preferences(7,true,false);$GLOBALS['token_error']=new PublishingRemoteException('secret-refresh-token',400);gcs_work($now,$failure);unset($GLOBALS['token_error']);check(str_contains($store[$key]['error'],'access renewal')&&$callCount===2,'Access renewal failure is distinguished without calling events endpoint');
$GLOBALS['worker_account']['verified_at']='reviewed-again';$result=gcs_work($now+1,static fn()=>['data'=>['items'=>[],'nextSyncToken'=>'new-grant']]);check($result['checked']===1&&empty($store[$key]['retry_at']),'Account review invalidates failed revision and permits immediate recovery');
// A competing worker may commit after the queue is built but before this worker acquires its lock.
$GLOBALS['hook_key']=$key;$GLOBALS['lock_hook']=static function()use($key,$now){$GLOBALS['store'][$key]['attempted']=$now+1000;$GLOBALS['store'][$key]['retry_at']=$now+2000;};
$result=gcs_work($now+1000,$failure);check($callCount===2&&$result['failed']===0,'Worker rechecks retry eligibility after acquiring the calendar lock');
// Private scheduling uses complete observations for every selected Google calendar.
$store=[];$GLOBALS['worker_account']=$a+['calendars_json'=>'[{"id":"selected","timezone":"Africa/Nairobi"}]'];
gcs_preferences(7,true,false);
denied(fn()=>gcs_local_busy(7,$now),'Opted-in selected calendar cannot be assumed free before refresh');
check(count(gcs_local_exceptions(7,$now,'all'))===1&&gcs_local_exceptions(7,$now,'goblis-group')===[],'Recovery exception remains in shared owner context only');
$allDay=['id'=>'all-day','start'=>['date'=>'2026-10-29'],'end'=>['date'=>'2026-10-30']];
$withZone=['id'=>'timed-zone','start'=>['dateTime'=>'2026-10-29T16:00:00','timeZone'=>'Africa/Nairobi'],'end'=>['dateTime'=>'2026-10-29T17:00:00','timeZone'=>'Africa/Nairobi']];
gcs_work($now,static fn()=>['data'=>['items'=>[fixture_event(),$allDay,$withZone],'nextSyncToken'=>'planning-token']]);
$busy=gcs_local_busy(7,$now);
check(in_array([strtotime('2026-10-29T07:00:00Z'),strtotime('2026-10-29T08:00:00Z')],$busy,true),'Selected timed event contributes exact busy interval');
check(in_array([strtotime('2026-10-28T21:00:00Z'),strtotime('2026-10-29T21:00:00Z')],$busy,true),'All-day event respects actual calendar timezone and exclusive end');
check(in_array([strtotime('2026-10-29T13:00:00Z'),strtotime('2026-10-29T14:00:00Z')],$busy,true),'Offsetless zoned timed event retains correct offset');
check(gcs_local_busy(8,$now)===[]&&gcs_local_exceptions(8,$now,'all')===[],'Collaborators cannot receive owner calendar coverage');
check(gcs_local_exceptions(7,$now,'all')===[],'Fresh complete selected coverage clears recovery exception');
$saved=$store[$key];$store[$key]['until']='2026-11-01';
denied(fn()=>gcs_local_busy(7,$now),'Short observation cannot cover planning horizon');
$store[$key]=$saved;$store[$key]['attempted']=$now+1;
denied(fn()=>gcs_local_busy(7,$now+1),'In-flight newer refresh cannot establish complete availability');
$store[$key]=$saved;$store[$key.'.notice']=['number'=>'2','at'=>$now+1];
denied(fn()=>gcs_local_busy(7,$now+1),'Newer notification requires reconciliation before scheduling');
unset($store[$key.'.notice']);
denied(fn()=>gcs_local_busy(7,$now+901),'Stale selected coverage blocks automated planning');
$GLOBALS['worker_account']['verified_at']='new-grant';
denied(fn()=>gcs_local_busy(7,$now),'Reconnected grant must refresh selected calendars');
$GLOBALS['worker_account']['verified_at']=$a['verified_at'];$GLOBALS['worker_account']['selected_json']='[]';
denied(fn()=>gcs_local_busy(7,$now),'Enabled refresh without selected coverage requires review');
gcs_preferences(7,false,false);
check(gcs_local_busy(7,$now)===[]&&gcs_local_exceptions(7,$now,'all')===[],'Disabled policy never adds scheduling constraints');
denied(fn()=>gcs_local_interval($allDay,''),'All-day event without known calendar timezone requires review');
denied(fn()=>gcs_local_interval(['id'=>'mixed','start'=>['date'=>'2026-10-29'],'end'=>['dateTime'=>'2026-10-30T00:00:00Z']],'UTC'),'Mixed all-day and timed boundaries require review');
echo 'PASS: '.$checks." incremental-calendar, bounded-cache and authenticated-notification checks. No provider called.\n";
