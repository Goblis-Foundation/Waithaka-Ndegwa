<?php
declare(strict_types=1);

/** One-time, explicitly authorised retention of one selected transcript.
 * No automatic import of future artifacts, recording, AI or external write. */
function mart_retention_enabled():bool{return getenv('WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED')==='1';}
function mart_retention_key(int $uid):string{return 'meeting.transcript.retention.'.$uid;}
function mart_retention_rows(int $uid):array{
 mart_watch_owner($uid);$rows=comm_get(mart_retention_key($uid),[]);
 if(count($rows)>40)throw new RuntimeException('The transcript retention register requires review.');
 return $rows;
}
/** Capture only the selected row from a current manual discovery preview.
 * Its later replacement or expiry does not broaden or alter this consent. */
function mart_retention_plan(int $uid,array $in,int $now):array{
 $entity=portfolio_context($in['entity']??null);
 if($entity==='unassigned')throw new InvalidArgumentException('Select the exact organisation for this transcript.');
 $service=$in['service']??null;
 if($service==='google_meet'){
  $name=gmeet_name($in['transcript']??null,'transcript');$b=mart_watch_binding('google',$uid);
  if(!is_string($in['fingerprint']??null)||!hash_equals($b['fingerprint'],$in['fingerprint']))throw new InvalidArgumentException('The Google Meet account changed. Read the artifact again.');
  return ['service'=>$service,'provider'=>'google','entity'=>$entity,'title'=>'Google Meet transcript','binding'=>$b['binding'],'fingerprint'=>$b['fingerprint'],'transcript'=>$name,'format'=>'entries','identity'=>hash('sha256',publishing_json([$service,$b['binding'],$name]))];
 }
 if(!in_array($service,['meetings_microsoft_transcripts','meetings_webex_transcripts','meetings_zoom_transcripts'],true))throw new InvalidArgumentException('Choose a selected Google Meet, Teams, Webex or Zoom transcript.');
 $key=$in['selection']??null;$rev=$in['revision']??null;$format=$in['format']??null;
 if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||!is_string($rev)||!is_string($format))throw new InvalidArgumentException('Review the current transcript selection.');
 $stage=comm_get(mart_stage_key($service,$uid));if(($stage['owner']??null)!==$uid||($stage['service']??null)!==$service||($stage['revision']??null)!==$rev||($stage['expires']??0)<=$now||!isset($stage['rows'][$key]))throw new InvalidArgumentException('The selected artifact changed or expired. Read its current list again.');
 $c=mart_bound($service,$uid,$stage['fingerprint']);$row=$stage['rows'][$key];mart_content_request($service,$stage['meeting'],$row['id'],$format);
 $snapshot=['owner'=>$uid,'service'=>$service,'provider'=>$stage['provider'],'meeting'=>$stage['meeting'],'fingerprint'=>$stage['fingerprint'],'revision'=>$rev,'rows'=>[$key=>$row],'expires'=>$now+86400];
 return ['service'=>$service,'provider'=>$stage['provider'],'entity'=>$entity,'title'=>$row['title'],'binding'=>$stage['fingerprint'],'stage'=>$snapshot,'selection'=>$key,'format'=>$format,'identity'=>hash('sha256',publishing_json([$service,$c['external_id'],$stage['meeting'],$row['id'],$format,$stage['fingerprint']]))];
}
function mart_retention_change(int $uid,array $in,int $now):array{
 mart_watch_owner($uid);$action=$in['action']??null;
 if(!in_array($action,['retention-queue','retention-cancel'],true)||($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the exact transcript retention action.');
 return comm_lock(mart_retention_key($uid),function()use($uid,$in,$now,$action){
  $rows=mart_retention_rows($uid);
  if($action==='retention-queue'){
   $plan=mart_retention_plan($uid,$in,$now);$id=substr(hash('sha256',publishing_json([$plan['identity'],$plan['entity']])),0,32);
   if(isset($rows[$id]))throw new InvalidArgumentException('This exact retention request is already recorded. Review its result or use manual retention.');
   if(count($rows)>=40)throw new RuntimeException('The transcript retention register is full; preserve earlier receipts.');
   $r=$plan+['id'=>$id,'owner'=>$uid,'state'=>'pending','version'=>1,'authorized'=>$now,'expires'=>$now+86400,'result'=>null];
  }else{
   $id=mart_watch_id($in['id']??null);$r=$rows[$id]??null;
   if(!$r||($r['owner']??null)!==$uid||$r['state']!=='pending'||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('Only the current pending request can be cancelled.');
   $r['state']='cancelled';$r['version']++;$r['finished']=$now;
  }
  $rows[$id]=$r;comm_put(mart_retention_key($uid),$rows);return $r;
 });
}
function mart_retention_guard(array $r,int $uid):void{
 $current=mart_retention_rows($uid)[$r['id']]??null;
 if(!mart_retention_enabled()||!$current||$current['state']!=='running'||$current['version']!==$r['version']||$current['run']!==$r['run']||$r['expires']<=time())throw new RuntimeException('The exact retention authorization is no longer active.');
 if($r['provider']==='google'){$b=mart_watch_binding('google',$uid);if(!hash_equals($r['binding'],$b['binding']))throw new RuntimeException('The original artifact grant changed.');}
 else mart_bound($r['service'],$uid,$r['binding']);
}
function mart_retention_work(int $uid,int $now,?callable $http=null,?callable $token=null,?callable $textHttp=null):array{
 mart_watch_owner($uid);
 if(!mart_retention_enabled()||(app_config('app_env')!=='production'&&$http===null))return ['enabled'=>false,'checked'=>0];
 $r=comm_lock(mart_retention_key($uid),function()use($uid,$now){
  $rows=mart_retention_rows($uid);$changed=false;$running=false;$due=[];
  foreach($rows as$id=>&$row){
   if($row['state']==='running'&&$row['started']<=$now-600){$row['state']='interrupted';$row['version']++;$changed=true;}
   if($row['state']==='running')$running=true;
   if($row['state']==='pending'&&$row['expires']<=$now){$row['state']='expired';$row['version']++;$changed=true;}
   if($row['state']==='pending')$due[$id]=$row['authorized'];
  }unset($row);
  if($running||!$due){if($changed)comm_put(mart_retention_key($uid),$rows);return null;}
  asort($due,SORT_NUMERIC);$id=array_key_first($due);$r=$rows[$id];$r['state']='running';$r['started']=$now;$r['run']=bin2hex(random_bytes(12));$r['version']++;$rows[$id]=$r;comm_put(mart_retention_key($uid),$rows);return $r;
 });
 if(!$r)return ['enabled'=>true,'checked'=>0];
 $result=null;$guard=static fn()=>mart_retention_guard($r,$uid);
 try{
  $guard();
  if($r['provider']==='google'){
   // Verify the current token's subject before requesting transcript entries.
   $c=gmeet_bound($uid,$r['fingerprint']);$h=gmeet_headers($c,$token);$send=$http??'publishing_http';
   $who=mart_json($send,'https://openidconnect.googleapis.com/v1/userinfo',$h)['data'];
   if(!is_string($who['sub']??null)||!hash_equals((string)$c['external_id'],$who['sub']))throw new RuntimeException('Google account subject changed.');
   $guard();
   $copy=gmeet_import($r['transcript'],$uid,$r['fingerprint'],$http,$token,$r['entity'],$guard);
   $result=['kind'=>'google','id'=>$copy];
  }else{
   $s=$r['stage'];
   $doc=mart_import($r['service'],$uid,['entity'=>$r['entity'],'selection'=>$r['selection'],'revision'=>$s['revision'],'format'=>$r['format'],'confirm'=>'1'],$http,$token,$textHttp,$s,$guard);
   $result=['kind'=>'document','id'=>$doc['id']];
  }
 }catch(Throwable){}
 $saved=comm_lock(mart_retention_key($uid),function()use($uid,$r,$result){
  $rows=mart_retention_rows($uid);$row=$rows[$r['id']]??null;
  if(!$row||$row['state']!=='running'||$row['run']!==$r['run']||$row['version']!==$r['version'])return false;
  $row['state']=$result===null?'unconfirmed':'retained';$row['result']=$result;$row['finished']=time();$row['version']++;$rows[$r['id']]=$row;comm_put(mart_retention_key($uid),$rows);return true;
 });
 return ['enabled'=>true,'checked'=>1,'prepared'=>$saved&&$result!==null?1:0,'attention'=>!$saved||$result===null?1:0];
}
function mart_retention_worker():array{
 $uid=(int)(comm_config()['owner']??0);return $uid>0?mart_retention_work($uid,time()):['enabled'=>false,'checked'=>0];
}
