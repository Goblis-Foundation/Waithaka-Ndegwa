<?php
declare(strict_types=1);
require_once __DIR__.'/response_limits.php';

/** Dedicated Webex Service App guest identity. Never use institutional
 * OAuth grants or an administrator's access token in the browser. */
function webex_room_destination(mixed $url):string{
 if(!is_string($url)||strlen($url)>512||$url==='')throw new InvalidArgumentException('Choose an approved Webex meeting destination.');
 meetings_link($url,'webex');
 $p=parse_url($url);$host=$p['host']??'';$path=$p['path']??'';$query=$p['query']??'';
 if(!preg_match('~^[a-z0-9](?:[a-z0-9-]{0,62})\.webex\.com$~D',$host))throw new InvalidArgumentException('Use an exact Webex meeting site.');
 if((preg_match('~^/(meet|join)/[A-Za-z0-9._-]{1,100}$~D',$path)&&!str_contains($path,'..')&&$query==='')||
    ($path==='/j.php'&&preg_match('/^MTID=m[a-fA-F0-9]{32}$/D',$query)))return $url;
 throw new InvalidArgumentException('Use a supported participant meeting link without passwords or host credentials.');
}
function webex_room_config(?int $uid=null):array{
 if(getenv('WAITHAKA_WEBEX_ROOM_ENABLED')!=='1')throw new RuntimeException('The embedded Webex pilot is not enabled.');
 $origin=meeting_room_origin(getenv('WAITHAKA_WEBEX_ROOM_ORIGIN'));
 if($origin===getenv('WAITHAKA_ZOOM_ROOM_ORIGIN'))throw new RuntimeException('Use different isolated origins for Webex and Zoom.');
 $owner=getenv('WAITHAKA_WEBEX_ROOM_OWNER_ID');
 if(!is_string($owner)||!preg_match('/^[1-9][0-9]{0,9}$/D',$owner)||($uid!==null&&(string)$uid!==$owner))throw new RuntimeException('Bind the dedicated guest to its approved local owner.');
 $token=getenv('WAITHAKA_WEBEX_ROOM_SERVICE_TOKEN');
 $subject=getenv('WAITHAKA_WEBEX_ROOM_GUEST_SUBJECT');
 $name=getenv('WAITHAKA_WEBEX_ROOM_GUEST_NAME');
 $allowed=getenv('WAITHAKA_WEBEX_ROOM_MEETINGS');
 if(!is_string($token)||!preg_match('~^[A-Za-z0-9._+/-]{16,8192}={0,2}$~D',$token))throw new RuntimeException('Configure the dedicated Webex Service App credential.');
 if(!is_string($subject)||!preg_match('/^[A-Za-z0-9_.-]{8,100}$/D',$subject)||!is_string($name)||!mb_check_encoding($name,'UTF-8')||trim($name)===''||mb_strlen($name)>80||preg_match('/[\x00-\x1f\x7f]/',$name))throw new RuntimeException('Configure the dedicated stable guest identity for this owner.');
 if(!is_string($allowed)||strlen($allowed)>6000)throw new RuntimeException('Configure approved Webex participant destinations.');
 $destinations=explode(',',$allowed);if(count($destinations)>12)throw new RuntimeException('At most twelve approved Webex destinations.');
 foreach($destinations as&$d)$d=webex_room_destination(trim($d));unset($d);
 if(count(array_unique($destinations))!==count($destinations))throw new RuntimeException('Remove duplicate Webex destinations.');
 return ['origin'=>$origin,'token'=>$token,'subject'=>$subject,'name'=>$name,'destinations'=>$destinations];
}
function webex_room_guest_payload(array $cfg):array{return ['subject'=>$cfg['subject'],'displayName'=>$cfg['name']];}
function webex_room_guest_http(string $token,array $payload):array{
 $ch=curl_init('https://webexapis.com/v1/guests/token');$raw='';$large=false;
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json','Accept: application/json'],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$raw,&$large):int{$n=response_append_bounded($raw,$chunk,65536);if($n!==strlen($chunk))$large=true;return $n;}]);
 curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_errno($ch);curl_close($ch);
 if($err||$large||$status<200||$status>=300)throw new RuntimeException('Guest issuance is unconfirmed.');
 $data=json_decode($raw,true,24);if(!is_array($data))throw new RuntimeException('Guest response is not verified.');
 return $data;
}
/** Guest bearer is not meeting-scoped or revoked by closing the frame. The
 * dedicated identity and its broader guest permissions require acceptance. */
function webex_room_guest_result(array $cfg,array $data,int $now):array{
 if(($data['subject']??null)!==$cfg['subject']||($data['displayName']??null)!==$cfg['name']||!is_string($data['id']??null)||!preg_match('/^[A-Za-z0-9_-]{8,1024}={0,2}$/D',$data['id']))throw new RuntimeException('Webex returned a different or unverified guest identity.');
 $token=$data['accessToken']??null;$lifetime=$data['expiresIn']??null;
 if(!is_string($token)||!preg_match('~^[A-Za-z0-9._+/-]{16,8192}={0,2}$~D',$token)||hash_equals($cfg['token'],$token)||!is_int($lifetime)||$lifetime<60||$lifetime>86400)throw new RuntimeException('Guest token or provider expiry is outside the accepted pilot limits.');
 return ['guestToken'=>$token,'expires'=>$now+$lifetime,'guestDigest'=>hash('sha256',$data['id'])];
}
function webex_room_issue(int $uid,array $in,int $now,?callable $transport=null):array{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');
 if(($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the selected Webex destination and guest identity issuance.');
 if($transport===null&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))throw new RuntimeException('Webex guest authorization requires the canonical production Portal.');
 $id=$in['request_id']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Reload the meeting room before authorizing.');
 $destination=webex_room_destination($in['meeting_number']??null);$cfg=webex_room_config($uid);
 if(!in_array($destination,$cfg['destinations'],true))throw new InvalidArgumentException('The exact Webex destination is not approved.');
 return comm_lock('meeting.webex.room.'.$uid,function()use($uid,$id,$destination,$cfg,$now,$transport){
  $key='meeting.webex.room.'.$uid;$rows=comm_get($key,[]);
  if(!is_array($rows)||count($rows)>=100)throw new RuntimeException('Review retained guest issuance receipts before another request.');
  if(isset($rows[$id]))throw new InvalidArgumentException('This request was already attempted. No automatic replay.');
  foreach($rows as$row)if(in_array($row['state'],['attempting','unconfirmed'],true))throw new RuntimeException('A guest issuance is unresolved. Review the provider account before using native Webex.');
  foreach($rows as$row)if(($row['expires']??0)>$now)throw new RuntimeException('A previously issued guest token may still be active. Use native Webex until it expires.');
  if(!journeys_rate_limit('meeting-webex-guest-day',(string)$uid,3,86400))throw new RuntimeException('Webex guest issuance limit reached.');
  $row=['at'=>$now,'destination_digest'=>hash('sha256',$destination),'state'=>'attempting'];$rows[$id]=$row;comm_put($key,$rows);
  try{
   $data=($transport??'webex_room_guest_http')($cfg['token'],webex_room_guest_payload($cfg));
   $out=webex_room_guest_result($cfg,$data,time());$row['state']='guest issued';$row['expires']=$out['expires'];$row['guest_digest']=$out['guestDigest'];$rows[$id]=$row;comm_put($key,$rows);
   return ['request_id'=>$id,'provider'=>'webex','destination'=>$destination,'guestToken'=>$out['guestToken'],'expires'=>$out['expires']];
  }catch(Throwable){
   $row['state']='unconfirmed';$rows[$id]=$row;comm_put($key,$rows);
   throw new RuntimeException('Guest issuance was not confirmed. No automatic retry was made; use native Webex and review the retained receipt.');
  }
 });
}

function webex_room_reconcile(int $uid,array $in,int $now):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');
 $id=$in['id']??null;$reference=$in['evidence']??null;
 if(($in['confirm']??null)!=='1'||!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||!is_string($reference)||!mb_check_encoding($reference,'UTF-8')||mb_strlen(trim($reference))<5||mb_strlen($reference)>160||preg_match('/[\x00-\x1f\x7f]/',$reference))throw new InvalidArgumentException('Confirm the exact unresolved receipt and a non-sensitive provider verification reference.');
 comm_lock('meeting.webex.room.'.$uid,function()use($uid,$id,$reference,$now){
  $key='meeting.webex.room.'.$uid;$rows=comm_get($key,[]);$r=$rows[$id]??null;
  if(!$r||!in_array($r['state'],['attempting','unconfirmed'],true)||($r['at']??PHP_INT_MAX)>$now-86400)throw new InvalidArgumentException('Review an unresolved request at least 24 hours old; elapsed time alone does not establish expiry.');
  $r['state']='owner reconciled';$r['reconciled']=$now;$r['evidence']=trim($reference);$rows[$id]=$r;comm_put($key,$rows);
 });
}
