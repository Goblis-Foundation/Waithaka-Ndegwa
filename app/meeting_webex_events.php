<?php
declare(strict_types=1);

/** Single creator-owned Webex registration, one approved meeting instance.
 * A signed notice is neither a fresh artifact read nor consent to retain it. */
function webex_notice_instance(mixed $v):string{
 if(!is_string($v)||!preg_match('/^[a-fA-F0-9]{32}_I_[0-9]{1,30}$/D',$v))throw new InvalidArgumentException('Use the exact Webex meeting instance ID, not a series or scheduled meeting ID.');
 return $v;
}
function webex_notice_enabled():bool{return getenv('WAITHAKA_WEBEX_EVENT_ENABLED')==='1';}
function webex_notice_config():array{
 if(!webex_notice_enabled())throw new RuntimeException('Webex event intake disabled.');
 $cfg=[];
 foreach(['secret','owner','registration','org','app','creator','instance']as$k){$v=getenv('WAITHAKA_WEBEX_EVENT_'.strtoupper($k));if(!is_string($v)||$v==='')throw new RuntimeException('Configure the dedicated Webex registration and owner.');$cfg[$k]=$v;}
 if(strlen($cfg['secret'])<32||strlen($cfg['secret'])>256||preg_match('/[\x00-\x20\x7f]/',$cfg['secret'])||!preg_match('/^[1-9][0-9]{0,9}$/D',$cfg['owner']))throw new RuntimeException('Invalid dedicated Webex event configuration.');
 foreach(['registration','org','app','creator']as$k)$cfg[$k]=mart_id($cfg[$k]);
 $cfg['instance']=webex_notice_instance($cfg['instance']);$cfg['owner']=(int)$cfg['owner'];$cfg['legacy']=getenv('WAITHAKA_WEBEX_EVENT_ALLOW_LEGACY')==='1';
 return $cfg;
}
function webex_notice_signature(string $raw,mixed $modern,mixed $legacy,array $cfg):bool{
 if($raw===''||strlen($raw)>131072)return false;
 // Never downgrade when a newer header is present but invalid.
 if($modern!==null){
  if(!is_string($modern)||strlen($modern)>256)return false;
  $seen=[];
  foreach(explode(',',$modern)as$part){
   if(!preg_match('/^(SHA-256|SHA-512)=([a-f0-9]+)$/D',trim($part),$m)||isset($seen[$m[1]]))return false;
   $algorithm=$m[1]==='SHA-256'?'sha256':'sha512';
   if(!hash_equals(hash_hmac($algorithm,$raw,$cfg['secret']),$m[2]))return false;
   $seen[$m[1]]=true;
  }
  return isset($seen['SHA-256'])||isset($seen['SHA-512']);
 }
 return $cfg['legacy']===true&&is_string($legacy)&&preg_match('/^[a-f0-9]{40}$/D',$legacy)&&hash_equals(hash_hmac('sha1',$raw,$cfg['secret']),$legacy);
}
function webex_notice_project(string $raw,array $cfg):?array{
 $d=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
 if(!is_array($d)||!is_string($d['resource']??null)||!is_string($d['event']??null))throw new InvalidArgumentException('Invalid Webex event envelope.');
 if($d['resource']!=='meetingTranscripts'||$d['event']!=='created')return null;
 foreach(['id'=>'registration','orgId'=>'org','appId'=>'app','createdBy'=>'creator']as$key=>$field)if(($d[$key]??null)!==$cfg[$field])return null;
 if(($d['ownedBy']??null)!=='creator'||($d['status']??null)!=='active'||($d['targetUrl']??null)!=='https://www.waithakandegwa.com/hooks/webex-meetings')return null;
 $data=$d['data']??null;if(!is_array($data))throw new InvalidArgumentException('Invalid transcript notice.');
 $instance=webex_notice_instance($data['meetingId']??null);if($instance!==$cfg['instance'])return null;
 if(isset($data['hostUserId'])&&$data['hostUserId']!==$cfg['creator'])return null;
 return ['instance'=>$instance,'transcript'=>mart_id($data['id']??null)];
}
function webex_notice_key(int $uid):string{return 'meeting.webex.events.'.$uid;}
function webex_notice_binding(int $uid,array $cfg):array{
 mart_watch_owner($uid);if($uid!==$cfg['owner'])throw new RuntimeException('Event owner changed.');
 $c=mart_ready('meetings_webex_transcripts',$uid);
 if(($c['external_id']??null)!==$cfg['creator'])throw new RuntimeException('Confirm the exact creator account on the transcript grant.');
 $fingerprint=mart_fingerprint($c);$public=$cfg;unset($public['secret']);
 return ['binding'=>hash_hmac('sha256',publishing_json([$public,$fingerprint]),$cfg['secret']),'fingerprint'=>$fingerprint,'account'=>mart_label($c['display_name']??null,'Confirmed Webex account')];
}
function webex_notice_rows(int $uid):array{
 mart_watch_owner($uid);$rows=comm_get(webex_notice_key($uid),[]);if(!is_array($rows)||count($rows)>30)throw new RuntimeException('Review the event register.');return $rows;
}
function webex_notice_id(int $uid,string $instance):string{return substr(hash('sha256','webex-event|'.$uid.'|'.$instance),0,32);}
function webex_notice_change(int $uid,array $in,int $now):array{
 mart_watch_owner($uid);$action=$in['action']??null;
 if(!in_array($action,['webex-authorize','webex-pause'],true)||($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the exact local notification action.');
 return comm_lock(webex_notice_key($uid),function()use($uid,$in,$now,$action){
  $rows=webex_notice_rows($uid);
  if($action==='webex-pause'){
   $id=mart_watch_id($in['id']??null);$r=$rows[$id]??null;
   if(!$r||$r['state']!=='authorized'||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Review the current authorization.');
   $r['state']='paused';$r['paused']=$now;$r['version']++;
  }else{
   $cfg=webex_notice_config();$b=webex_notice_binding($uid,$cfg);$instance=webex_notice_instance($in['instance']??null);
   if($instance!==$cfg['instance'])throw new InvalidArgumentException('Choose the configured exact occurrence.');
   $entity=portfolio_context($in['entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose an explicit organisation.');
   $id=webex_notice_id($uid,$instance);if(isset($rows[$id])||count($rows)>=30)throw new InvalidArgumentException('This occurrence already has a retained authorization or the register is full.');
   $r=['id'=>$id,'owner'=>$uid,'instance'=>$instance,'entity'=>$entity,'account'=>$b['account'],'binding'=>$b['binding'],'authorized'=>$now,'expires'=>$now+7*86400,'state'=>'authorized','version'=>1,'receipt'=>null];
  }
  $rows[$id]=$r;comm_put(webex_notice_key($uid),$rows);return $r;
 });
}
function webex_notice_accept(array $notice,array $cfg,int $now):bool{
 $uid=$cfg['owner'];if($uid!==(int)(comm_config()['owner']??0)||$notice['instance']!==$cfg['instance'])return false;
 $id=webex_notice_id($uid,$notice['instance']);
 return comm_lock(webex_notice_key($uid),function()use($uid,$id,$notice,$cfg,$now){
  $rows=webex_notice_rows($uid);$r=$rows[$id]??null;
  if(!$r||$r['state']!=='authorized'||$r['authorized']>$now||$r['expires']<=$now||$r['receipt']!==null)return false;
  $fresh=webex_notice_config();if($fresh!==$cfg)return false;
  try{$b=webex_notice_binding($uid,$fresh);}catch(Throwable){return false;}
  if(!hash_equals($r['binding'],$b['binding']))return false;
  // The envelope's created field describes registration, not event freshness.
  $r['receipt']=['transcript'=>$notice['transcript'],'received'=>$now];$r['state']='received';$r['version']++;$rows[$id]=$r;comm_put(webex_notice_key($uid),$rows);return true;
 });
}
function webex_notice_receive(string $raw,mixed $modern,mixed $legacy,int $now):int{
 $cfg=webex_notice_config();if(!webex_notice_signature($raw,$modern,$legacy,$cfg))return 401;
 try{$notice=webex_notice_project($raw,$cfg);}catch(InvalidArgumentException|JsonException){return 400;}
 if($notice!==null)webex_notice_accept($notice,$cfg,$now);return 204;
}
function webex_notice_webhook(string $path):bool{
 if($path!=='/hooks/webex-meetings')return false;
 private_response_headers();
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);header('Allow: POST');return true;}
 if(!webex_notice_enabled()||app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'){http_response_code(404);return true;}
 if(strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json'){http_response_code(415);return true;}
 if((int)($_SERVER['CONTENT_LENGTH']??0)>131072){http_response_code(413);return true;}
 $raw=file_get_contents('php://input',false,null,0,131073);
 if(!is_string($raw)||strlen($raw)>131072){http_response_code(413);return true;}
 try{http_response_code(webex_notice_receive($raw,$_SERVER['HTTP_X_WEBEX_SIGNATURE']??null,$_SERVER['HTTP_X_SPARK_SIGNATURE']??null,time()));}
 catch(Throwable){http_response_code(503);header('Retry-After: 30');}
 return true;
}
function webex_notice_review(int $uid,array $in,?callable $http=null,?callable $token=null):array{
 mart_watch_owner($uid);
 if(($in['confirm']??null)!=='1'||($http===null&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))||($http!==null&&(app_config('app_env')==='production'||$token===null)))throw new InvalidArgumentException('Confirm a fresh review in the appropriate runtime.');
 $id=mart_watch_id($in['id']??null);$r=webex_notice_rows($uid)[$id]??null;
 if(!$r||$r['state']!=='received'||($in['version']??null)!==(string)$r['version']||!$r['receipt'])throw new InvalidArgumentException('Review the retained notification first.');
 $cfg=webex_notice_config();$b=webex_notice_binding($uid,$cfg);if(!hash_equals($r['binding'],$b['binding']))throw new RuntimeException('The registration or original grant changed. Use manual artifact discovery.');
 // Reuse the existing scoped list and preview logic but retain only the
 // exact notified transcript, not unrelated rows or provider download URLs.
 $service='meetings_webex_transcripts';
 $report=mart_discover($service,$uid,['meeting'=>$r['instance']],$http,$token,false,$b['fingerprint']);
 $rows=array_filter($report['rows'],static fn($row)=>$row['id']===$r['receipt']['transcript']);
 if(count($rows)!==1)throw new RuntimeException('The notified transcript is not currently confirmed. Use manual discovery or review later.');
 $report['rows']=$rows;$report['watch_entity']=$r['entity'];
 comm_lock('meeting.artifacts.'.$uid.'.'.$service,function()use($uid,$service,$report,$r){
  if(!hash_equals($r['binding'],webex_notice_binding($uid,webex_notice_config())['binding']))throw new RuntimeException('The original authorization changed.');
  mart_bound($service,$uid,$report['fingerprint']);comm_put(mart_stage_key($service,$uid),$report);
 });
 return $report;
}
