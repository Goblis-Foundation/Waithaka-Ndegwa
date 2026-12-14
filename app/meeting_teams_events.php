<?php
declare(strict_types=1);

/** Basic Graph transcript notifications for one selected nonrecurring work/
 * school meeting. clientState is a shared secret, not a body signature.
 * Neither a notice nor a lifecycle warning authorizes a Graph write. */
function teams_notice_enabled():bool{return getenv('WAITHAKA_TEAMS_EVENT_ENABLED')==='1';}
function teams_notice_guid(mixed $value):string{
 if(!is_string($value)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$value))throw new InvalidArgumentException('Choose the exact Graph identifier.');
 return $value;
}
function teams_notice_time(mixed $value):int{
 if(!is_string($value)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):([0-5]\d):([0-5]\d)(?:\.\d{1,7})?(?:Z|\+00:00)$/D',$value,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))throw new InvalidArgumentException('Use the exact UTC subscription expiry.');
 $seconds=strtotime(substr($value,0,19).'Z');if($seconds===false||$seconds<=0)throw new InvalidArgumentException('Invalid provider expiry.');return $seconds;
}
function teams_notice_config():array{
 if(!teams_notice_enabled())throw new RuntimeException('Teams event intake disabled.');
 $cfg=[];
 foreach(['secret','owner','subscription','tenant','organizer','meeting','join','expiry']as$k){
  $v=getenv('WAITHAKA_TEAMS_EVENT_'.strtoupper($k));
  if(!is_string($v)||$v==='')throw new RuntimeException('Configure the dedicated Teams subscription and organizer.');$cfg[$k]=$v;
 }
 if(!preg_match('/^[a-f0-9]{64}$/D',$cfg['secret'])||!preg_match('/^[1-9][0-9]{0,9}$/D',$cfg['owner']))throw new RuntimeException('Configure a distinct 256-bit clientState secret and exact local owner.');
 foreach(['subscription','tenant','organizer']as$k)$cfg[$k]=teams_notice_guid($cfg[$k]);
 $cfg['owner']=(int)$cfg['owner'];$cfg['meeting']=mart_id($cfg['meeting']);
 $cfg['join']=teams_room_destination($cfg['join']);
 // Bind the original participant-link context to the selected tenant and organizer.
 $query=parse_url($cfg['join'],PHP_URL_QUERY);
 $context=json_decode(rawurldecode(substr($query,8)),true,8,JSON_THROW_ON_ERROR);
 if(strtolower($context['Tid'])!==$cfg['tenant']||strtolower($context['Oid'])!==$cfg['organizer'])throw new RuntimeException('The meeting link does not match the selected tenant and organizer.');
 $cfg['expiry']=teams_notice_time($cfg['expiry']);return $cfg;
}
function teams_notice_validation(mixed $token,mixed $until,int $now):?string{
 // A short separate operator window is required before the registration ID
 // exists. This unauthenticated echo is plain text only and stores nothing.
 if(!is_string($until)||!preg_match('/^[1-9][0-9]{9}$/D',$until)||(int)$until<$now||(int)$until>$now+900)return null;
 if(!is_string($token)||$token===''||strlen($token)>1024||preg_match('/[^\x20-\x7e]/',$token))return null;
 return $token;
}
function teams_notice_resource(array $cfg,string $id):string{
 return 'users/'.$cfg['organizer']."/onlineMeetings('".$cfg['meeting']."')/transcripts('".mart_id($id)."')";
}
/** Validate a bounded collection before storing any projected entries. Only
 * the documented basic metadata and lifecycle envelopes are accepted. */
function teams_notice_project(string $raw,array $cfg):array{
 if($raw===''||strlen($raw)>131072)throw new InvalidArgumentException('Invalid notification size.');
 $d=json_decode($raw,true,20,JSON_THROW_ON_ERROR);
 if(!is_array($d)||!is_array($d['value']??null)||!array_is_list($d['value'])||count($d['value'])<1||count($d['value'])>50||array_key_exists('validationTokens',$d))throw new InvalidArgumentException('Only bounded basic notifications are accepted.');
 $out=[];
 foreach($d['value']as$n){
  if(!is_array($n))throw new InvalidArgumentException('Invalid notification.');
  if(($n['subscriptionId']??null)!==$cfg['subscription']||($n['tenantId']??null)!==$cfg['tenant'])continue;
  if(!is_string($n['clientState']??null)||!hash_equals($cfg['secret'],$n['clientState']))continue;
  if(teams_notice_time($n['subscriptionExpirationDateTime']??null)!==$cfg['expiry'])continue;
  if(array_key_exists('encryptedContent',$n))throw new InvalidArgumentException('Rich notifications are not supported.');
  if(isset($n['lifecycleEvent'])){
   if(array_key_exists('changeType',$n)||array_key_exists('resourceData',$n)||!in_array($n['lifecycleEvent'],['reauthorizationRequired','subscriptionRemoved','missed'],true))throw new InvalidArgumentException('Invalid lifecycle notification.');
   $out[]=['kind'=>'lifecycle','event'=>$n['lifecycleEvent']];continue;
  }
  if(($n['changeType']??null)!=='created')continue;
  $r=$n['resourceData']??null;
  if(!is_array($r)||array_diff(array_keys($r),['id','@odata.type','@odata.id'])||!is_string($r['id']??null)||($r['@odata.type']??null)!=='#Microsoft.Graph.callTranscript')throw new InvalidArgumentException('Choose basic transcript identifier metadata only.');
  $id=mart_id($r['id']);$path=teams_notice_resource($cfg,$id);
  if(($n['resource']??null)!==$path||($r['@odata.id']??null)!==$path)continue;
  $out[]=['kind'=>'transcript','transcript'=>$id];
 }
 return $out;
}
function teams_notice_key(int $uid):string{return 'meeting.teams.events.'.$uid;}
function teams_notice_binding(int $uid,array $cfg):array{
 mart_watch_owner($uid);if($uid!==$cfg['owner'])throw new RuntimeException('The Teams event owner changed.');
 $c=mart_ready('meetings_microsoft_transcripts',$uid);
 if(($c['external_id']??null)!==$cfg['organizer'])throw new RuntimeException('Confirm the exact organizer on the separate delegated Teams transcript connection.');
 $fingerprint=mart_fingerprint($c);$public=$cfg;unset($public['secret']);
 return ['binding'=>hash_hmac('sha256',publishing_json([$public,$fingerprint]),$cfg['secret']),'fingerprint'=>$fingerprint,'account'=>mart_label($c['display_name']??null,'Confirmed Teams account')];
}
function teams_notice_rows(int $uid):array{
 mart_watch_owner($uid);$rows=comm_get(teams_notice_key($uid),[]);
 if(!is_array($rows)||count($rows)>30)throw new RuntimeException('Review the retained Teams notification register.');return $rows;
}
function teams_notice_id(int $uid,array $cfg):string{return substr(hash('sha256','teams-notice|'.$uid.'|'.$cfg['subscription'].'|'.$cfg['meeting']),0,32);}
function teams_notice_change(int $uid,array $in,int $now):array{
 mart_watch_owner($uid);$action=$in['action']??null;
 if(!in_array($action,['teams-authorize','teams-pause'],true)||($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the exact local notification action.');
 return comm_lock(teams_notice_key($uid),function()use($uid,$in,$now,$action){
  $rows=teams_notice_rows($uid);
  if($action==='teams-pause'){
   $id=mart_watch_id($in['id']??null);$r=$rows[$id]??null;
   if(!$r||!in_array($r['state'],['authorized','received'],true)||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Review the current notification authorization.');
   $r['state']='paused';$r['paused']=$now;$r['version']++;
  }else{
   $cfg=teams_notice_config();$b=teams_notice_binding($uid,$cfg);
   if($cfg['expiry']<=$now||$cfg['expiry']>$now+259200||($in['meeting']??null)!==$cfg['meeting']||($in['subscription']??null)!==$cfg['subscription'])throw new InvalidArgumentException('Choose the current approved meeting and unexpired Graph subscription of at most three days.');
   $entity=portfolio_context($in['entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose an explicit organisation.');
   $id=teams_notice_id($uid,$cfg);
   if(isset($rows[$id])||count($rows)>=30)throw new InvalidArgumentException('This registration is already retained or the register is full.');
   foreach($rows as$old)if($old['meeting']===$cfg['meeting']&&in_array($old['state'],['authorized','received'],true)&&$old['expires']>$now&&!isset($old['lifecycle']['subscriptionRemoved']))throw new InvalidArgumentException('Pause the previous active authorization for this meeting before approving a new registration.');
   $r=['id'=>$id,'owner'=>$uid,'meeting'=>$cfg['meeting'],'subscription'=>$cfg['subscription'],'entity'=>$entity,'account'=>$b['account'],'binding'=>$b['binding'],'authorized'=>$now,'expires'=>$cfg['expiry'],'state'=>'authorized','version'=>1,'receipt'=>null,'lifecycle'=>[]];
  }
  $rows[$id]=$r;comm_put(teams_notice_key($uid),$rows);return $r;
 });
}
function teams_notice_accept(array $notices,array $cfg,int $now):void{
 if(!$notices)return;
 $uid=$cfg['owner'];if($uid!==(int)(comm_config()['owner']??0))return;$id=teams_notice_id($uid,$cfg);
 comm_lock(teams_notice_key($uid),function()use($uid,$id,$notices,$cfg,$now){
  $rows=teams_notice_rows($uid);$r=$rows[$id]??null;
  if(!$r||!in_array($r['state'],['authorized','received'],true)||$r['authorized']>$now||$r['expires']<=$now||isset($r['lifecycle']['subscriptionRemoved']))return;
  $fresh=teams_notice_config();if($fresh!==$cfg)return;
  try{$b=teams_notice_binding($uid,$fresh);}catch(Throwable){return;}
  if(!hash_equals($r['binding'],$b['binding']))return;
  $changed=false;
  // A removal in the same batch conservatively stops new transcript intake.
  foreach($notices as$n)if($n['kind']==='lifecycle'&&!isset($r['lifecycle'][$n['event']])){$r['lifecycle'][$n['event']]=$now;$changed=true;}
  if(!isset($r['lifecycle']['subscriptionRemoved'])&&$r['receipt']===null)foreach($notices as$n)if($n['kind']==='transcript'){
   $r['receipt']=['transcript'=>$n['transcript'],'received'=>$now];$r['state']='received';$changed=true;break;
  }
  if($changed){$r['version']++;$rows[$id]=$r;comm_put(teams_notice_key($uid),$rows);}
 });
}
function teams_notice_receive(string $raw,int $now):int{
 $cfg=teams_notice_config();
 try{$notices=teams_notice_project($raw,$cfg);}catch(InvalidArgumentException|JsonException){return 400;}
 teams_notice_accept($notices,$cfg,$now);return 202;
}
function teams_notice_webhook(string $path):bool{
 if($path!=='/hooks/teams-meetings')return false;
 private_response_headers();header('X-Content-Type-Options: nosniff');
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);header('Allow: POST');return true;}
 if(!teams_notice_enabled()||app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'){http_response_code(404);return true;}
 if(array_key_exists('validationToken',$_GET)){
  $token=teams_notice_validation($_GET['validationToken'],getenv('WAITHAKA_TEAMS_EVENT_VALIDATE_UNTIL'),time());
  if($token===null){http_response_code(404);return true;}
  header('Content-Type: text/plain; charset=UTF-8');http_response_code(200);echo $token;return true;
 }
 if(strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json'){http_response_code(415);return true;}
 if((int)($_SERVER['CONTENT_LENGTH']??0)>131072){http_response_code(413);return true;}
 $raw=file_get_contents('php://input',false,null,0,131073);if(!is_string($raw)||strlen($raw)>131072){http_response_code(413);return true;}
 try{http_response_code(teams_notice_receive($raw,time()));}catch(Throwable){http_response_code(503);header('Retry-After: 30');}
 return true;
}
function teams_notice_review(int $uid,array $in,?callable $http=null,?callable $token=null):array{
 mart_watch_owner($uid);
 if(($in['confirm']??null)!=='1'||($http===null&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))||($http!==null&&(app_config('app_env')==='production'||$token===null)))throw new InvalidArgumentException('Confirm a fresh review in the appropriate runtime.');
 $id=mart_watch_id($in['id']??null);$r=teams_notice_rows($uid)[$id]??null;
 if(!$r||!$r['receipt']||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Review the exact retained notification first.');
 $cfg=teams_notice_config();$b=teams_notice_binding($uid,$cfg);
 if(!hash_equals($r['binding'],$b['binding']))throw new RuntimeException('The subscription or original grant changed. Use manual discovery.');
 $service='meetings_microsoft_transcripts';
 $report=mart_discover($service,$uid,['join'=>$cfg['join']],$http,$token,false,$b['fingerprint'],$r['meeting']);
 if($report['meeting']!==$r['meeting'])throw new RuntimeException('The original join URL resolved to a different meeting.');
 $rows=array_filter($report['rows'],static function($row)use($r){
  if($row['id']!==$r['receipt']['transcript']||!is_string($row['created'])||$row['created']==='')return false;
  $created=strtotime($row['created']);return $created!==false&&$created>=$r['authorized']&&$created<=$r['receipt']['received']+300&&$created<$r['expires'];
 });
 if(count($rows)!==1)throw new RuntimeException('The notified transcript or its creation time is not independently confirmed within the approved window. Use manual discovery.');
 $report['rows']=$rows;$report['watch_entity']=$r['entity'];
 comm_lock('meeting.artifacts.'.$uid.'.'.$service,function()use($uid,$service,$report,$r){
  if(!hash_equals($r['binding'],teams_notice_binding($uid,teams_notice_config())['binding']))throw new RuntimeException('The original authorization changed.');
  mart_bound($service,$uid,$report['fingerprint']);comm_put(mart_stage_key($service,$uid),$report);
 });
 return $report;
}
