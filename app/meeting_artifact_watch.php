<?php
declare(strict_types=1);

/** Owner-authorised, finite, metadata-only polling of existing provider artifacts.
 * No automatic content download, AI call, meeting mutation, mail or calendar write. */
function mart_watch_services():array{return ['google'=>'google_meet','microsoft'=>'meetings_microsoft_transcripts','webex'=>'meetings_webex_transcripts','zoom'=>'meetings_zoom_recordings'];}
function mart_watch_enabled():bool{return getenv('WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED')==='1';}
function mart_watch_owner(int $uid):void{if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');}
function mart_watch_key(int $uid):string{return 'meeting.artifact.watch.'.$uid;}
function mart_watch_id(mixed $id):string{if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose an existing artifact watch.');return $id;}
function mart_watch_target(mixed $provider,mixed $input):string{
 if(!is_string($provider)||!isset(mart_watch_services()[$provider])||!is_string($input))throw new InvalidArgumentException('Choose a provider and its exact watch target.');
 if($provider==='zoom'){if($input!=='')throw new InvalidArgumentException('Zoom watches the confirmed account’s recent recording inventory only.');return '';}
 if($provider==='google')return gmeet_name($input);
 if($provider==='webex')return mart_id($input);
 if(strlen($input)>2000||$input===''||meetings_link($input,'microsoft')!==$input||!in_array(strtolower((string)parse_url($input,PHP_URL_HOST)),['teams.microsoft.com','teams.cloud.microsoft'],true))throw new InvalidArgumentException('Use the exact eligible Teams participant join URL.');
 return $input;
}
/** Rebind the separate account, current grant and exact OAuth app; no provider
 * requests are performed while creating, pausing or renewing a local watch. */
function mart_watch_binding(string $p,int $uid):array{
 if($p==='google'){
  $c=gmeet_ready($uid);$fp=gmeet_fingerprint($c);$client=publishing_service_client('google_meet');
  $scopes=publishing_decode($c['scopes_json']??'[]');$allowed=['openid','profile','email','https://www.googleapis.com/auth/userinfo.email','https://www.googleapis.com/auth/userinfo.profile','https://www.googleapis.com/auth/meetings.space.readonly'];
  foreach($scopes as$scope)if(!is_string($scope)||!in_array($scope,$allowed,true))throw new RuntimeException('Confirm a dedicated Google Meet read-only grant before scheduling artifact checks.');
  if($client['client_id']===''||$client['client_secret']==='')throw new RuntimeException('Configure the confirmed Google OAuth application.');
  $binding=hash('sha256',publishing_json([$fp,$client['client_id'],$client['client_secret']]));
 }else{
  $service=mart_watch_services()[$p]??throw new InvalidArgumentException('Choose a meeting provider.');
  $c=mart_ready($service,$uid);$fp=mart_fingerprint($c);$binding=$fp;
 }
 return ['fingerprint'=>$fp,'binding'=>$binding,'account'=>mart_label($c['display_name']??null,'Confirmed account')];
}
function mart_watch_bound(array $r,int $uid):array{
 if(($r['owner']??null)!==$uid)throw new InvalidArgumentException('Watch ownership changed.');
 $b=mart_watch_binding($r['provider'],$uid);
 if(!hash_equals($r['binding'],$b['binding']))throw new RuntimeException('The exact account, OAuth application or grant changed. Reauthorize this watch.');
 return $b;
}
function mart_watch_rows(int $uid):array{
 mart_watch_owner($uid);$rows=comm_get(mart_watch_key($uid),[]);
 if(!is_array($rows)||count($rows)>12)throw new RuntimeException('Artifact watch register requires review.');
 return $rows;
}
function mart_watch_change(int $uid,array $in,int $now):array{
 mart_watch_owner($uid);$action=$in['action']??null;
 if(!in_array($action,['watch-create','watch-pause','watch-renew'],true)||($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the exact local watch action.');
 return comm_lock(mart_watch_key($uid),function()use($uid,$in,$now,$action){
  $rows=mart_watch_rows($uid);
  if($action==='watch-create'){
   $provider=$in['watch_provider']??null;$target=mart_watch_target($provider,$in['target']??'');
   $entity=portfolio_context($in['entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose the organisation for this private watch.');
   $label=reader_text($in['label']??'','Watch label',160,true);$b=mart_watch_binding($provider,$uid);
   $id=substr(hash('sha256',publishing_json([$provider,$target,$entity])),0,32);
   if(isset($rows[$id]))throw new InvalidArgumentException('This exact source and organisation already have a watch. Review its retained record.');
   if(count($rows)>=12)throw new RuntimeException('The watch register is full. Preserve the retained records.');
   $r=['id'=>$id,'owner'=>$uid,'provider'=>$provider,'target'=>$target,'entity'=>$entity,'label'=>$label,'binding'=>$b['binding'],'account'=>$b['account'],'state'=>'enabled','version'=>1,'created'=>$now,'authorized'=>$now,'expires'=>$now+7*86400,'next'=>$now,'attempts'=>0,'last'=>null,'previous'=>null];
  }else{
   $id=mart_watch_id($in['id']??null);$r=$rows[$id]??null;
   if(!$r||($r['owner']??null)!==$uid||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('This watch changed. Review its current revision.');
   if($action==='watch-pause'){$r['state']='paused';$r['next']=null;}
   else{
    if($r['state']==='running')throw new InvalidArgumentException('Pause the previous attempt before authorizing a new watch period.');
    if(($r['state']==='enabled'&&$r['expires']>$now)||($r['state']==='paused'&&($r['started']??0)>$now-600))throw new InvalidArgumentException('Wait for the active period or any in-flight provider read to finish before renewal.');
    $b=mart_watch_binding($r['provider'],$uid);$r['binding']=$b['binding'];$r['account']=$b['account'];
    $r['state']='enabled';$r['authorized']=$now;$r['expires']=$now+7*86400;$r['next']=$now;$r['attempts']=0;
   }
   $r['version']++;
  }
  $rows[$id]=$r;comm_put(mart_watch_key($uid),$rows);return $r;
 });
}
/** Read a bounded first page of artifact metadata from the exact Meet
 * conference. Unlike the manual import, never enumerate transcript entries. */
function mart_watch_google(array $r,int $uid,array $b,?callable $http=null,?callable $token=null):array{
 $target=gmeet_name($r['target']);$c=gmeet_bound($uid,$b['fingerprint']);$h=gmeet_headers($c,$token);$http??='publishing_http';
 $who=mart_json($http,'https://openidconnect.googleapis.com/v1/userinfo',$h)['data'];
 if(!is_string($who['sub']??null)||!hash_equals((string)$c['external_id'],$who['sub']))throw new RuntimeException('Google returned a different account; no watch metadata retained.');
 mart_watch_bound($r,$uid);
 $out=[];$limited=false;
 foreach(['recordings'=>'recording','transcripts'=>'transcript']as$collection=>$kind){
  $response=gmeet_get($target.'/'.$collection,$h,$http,['pageSize'=>30]);
  $items=$response[$collection]??[];if(!is_array($items)||!array_is_list($items)||count($items)>30)throw new RuntimeException('Google returned invalid watch metadata.');
  $next=$response['nextPageToken']??'';if(!is_string($next)||strlen($next)>4096)throw new RuntimeException('Google returned an invalid page token.');
  if($next!=='')$limited=true;
  $seen=[];foreach($items as$item){
   if(!is_array($item))throw new RuntimeException('Invalid Google artifact.');
   $a=gmeet_artifact($item,$kind,$target);if(isset($seen[$a['name']]))throw new RuntimeException('Duplicate Google artifact.');
   $seen[$a['name']]=true;$out[]=['kind'=>$kind,'state'=>$a['state'],'when'=>$a['start'],'title'=>'Google Meet '.$kind];
  }
 }
 gmeet_bound($uid,$b['fingerprint']);return ['items'=>$out,'limited'=>$limited];
}
function mart_watch_poll(array $r,int $uid,?callable $http=null,?callable $token=null):array{
 $b=mart_watch_bound($r,$uid);$p=$r['provider'];
 if($p==='google')$result=mart_watch_google($r,$uid,$b,$http,$token);
 else{
  $input=match($p){'microsoft'=>['join'=>$r['target']],'webex'=>['meeting'=>$r['target']],default=>[]};
  $report=mart_discover(mart_watch_services()[$p],$uid,$input,$http,$token,false,$b['fingerprint']);$items=[];$limited=$report['limited'];
  foreach($report['rows']as$row){
   if($p==='zoom'){
    foreach($row['files']as$f){if(count($items)>=100){$limited=true;break 2;}$items[]=['kind'=>$f['type'],'state'=>$f['status'],'when'=>$row['created'],'title'=>$row['title']];}
   }else $items[]=['kind'=>'transcript','state'=>'Listed by provider; content not checked','when'=>$row['created'],'title'=>$row['title']];
  }
  $result=['items'=>$items,'limited'=>$limited];
 }
 mart_watch_bound($r,$uid);return $result;
}
/** At most one due watch per worker invocation. Reserve before the network
 * call; an interrupted or failed attempt never silently replays. */
function mart_watch_work(int $uid,int $now,?callable $http=null,?callable $token=null):array{
 mart_watch_owner($uid);if(!mart_watch_enabled())return ['enabled'=>false,'checked'=>0];
 if(app_config('app_env')!=='production'&&$http===null)return ['enabled'=>false,'checked'=>0];
 $r=comm_lock(mart_watch_key($uid),function()use($uid,$now){
  $rows=mart_watch_rows($uid);$changed=false;$due=[];$running=false;
  foreach($rows as$id=>&$row){
   if($row['state']==='running'&&($row['started']??0)<=$now-600){$row['state']='interrupted';$row['next']=null;$row['version']++;$changed=true;}
   if($row['state']==='running')$running=true;
   if($row['state']==='enabled'&&($row['expires']<=$now||$row['attempts']>=28)){$row['state']='expired';$row['next']=null;$row['version']++;$changed=true;}
   if($row['state']==='enabled'&&$row['next']<=$now)$due[$id]=$row['next'];
  }unset($row);
  if($running||!$due){if($changed)comm_put(mart_watch_key($uid),$rows);return null;}
  asort($due,SORT_NUMERIC);$id=array_key_first($due);$row=$rows[$id];$row['state']='running';$row['attempts']++;$row['started']=$now;$row['version']++;$row['run']=bin2hex(random_bytes(12));$rows[$id]=$row;comm_put(mart_watch_key($uid),$rows);return $row;
 });
 if(!$r)return ['enabled'=>true,'checked'=>0];
 $result=null;$failed=false;
 try{
  $latest=mart_watch_rows($uid)[$r['id']]??null;
  if(!mart_watch_enabled()||!$latest||$latest['state']!=='running'||$latest['run']!==$r['run']||$latest['version']!==$r['version'])throw new RuntimeException('Watch authorization changed before the read.');
  $result=mart_watch_poll($r,$uid,$http,$token);
 }catch(Throwable){$failed=true;}
 $retained=comm_lock(mart_watch_key($uid),function()use($uid,$r,$result,$failed,$now){
  $rows=mart_watch_rows($uid);$row=$rows[$r['id']]??null;
  if(!$row||$row['state']!=='running'||$row['run']!==$r['run']||$row['version']!==$r['version'])return false;
  $row['finished']=time();$row['version']++;
  if($failed){$row['state']='attention';$row['next']=null;}
  else{$row['previous']=$row['last']===null?null:['observed'=>$row['last']['observed'],'count'=>count($row['last']['items']),'limited'=>$row['last']['limited']];$row['last']=['observed'=>time(),'items'=>$result['items'],'limited'=>$result['limited']];$row['state']=$row['expires']<=$now+21600||$row['attempts']>=28?'expired':'enabled';$row['next']=$row['state']==='enabled'?$now+21600:null;}
  $rows[$r['id']]=$row;comm_put(mart_watch_key($uid),$rows);return true;
 });
 return ['enabled'=>true,'checked'=>1,'attention'=>$failed||!$retained?1:0];
}
function mart_watch_worker():array{
 $uid=(int)(comm_config()['owner']??0);return $uid>0?mart_watch_work($uid,time()):['enabled'=>false,'checked'=>0];
}
/** Fresh manual review uses the existing selection pipeline and separate
 * retention consent, not stale watch metadata or an automatic import. */
function mart_watch_review(int $uid,array $in):array{
 mart_watch_owner($uid);if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm a fresh manual artifact read.');
 if(app_config('app_env')==='testing')throw new InvalidArgumentException('External artifact reads are disabled in test mode.');
 $id=mart_watch_id($in['id']??null);$r=mart_watch_rows($uid)[$id]??null;
 if(!$r||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('The watch changed; reload before reviewing.');
 $b=mart_watch_bound($r,$uid);$p=$r['provider'];
 if($p==='google')throw new InvalidArgumentException('Use the Google Meet artifact review form.');
 $input=match($p){'microsoft'=>['join'=>$r['target']],'webex'=>['meeting'=>$r['target']],default=>[]};
 $report=mart_discover(mart_watch_services()[$p],$uid,$input,null,null,true,$b['fingerprint']);$report['watch_entity']=$r['entity'];return $report;
}
