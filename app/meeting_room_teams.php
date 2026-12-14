<?php
declare(strict_types=1);
require_once __DIR__.'/response_limits.php';
require_once __DIR__.'/meeting_room_bearer.php';

function teams_room_destination(mixed $url):string{
 if(!is_string($url)||strlen($url)>1800||$url==='')throw new InvalidArgumentException('Choose an approved work or school Teams meeting link.');
 meetings_link($url,'microsoft');
 $p=parse_url($url);
 if(!in_array($p['host']??'',['teams.microsoft.com','teams.cloud.microsoft'],true))throw new InvalidArgumentException('Personal Teams meetings are not supported by this pilot.');
 $path=$p['path']??'';$query=$p['query']??'';
 if(!preg_match('~^/l/meetup-join/19:meeting_[A-Za-z0-9_-]{1,500}@thread\.v2/0$~D',rawurldecode($path))||preg_match('/%(?![a-fA-F0-9]{2})/',$path))throw new InvalidArgumentException('Use the original Teams work or school participant meeting link.');
 if(!preg_match('/^context=([^&]+)$/D',$query,$m))throw new InvalidArgumentException('Use the original meeting context only.');
 $context=json_decode(rawurldecode($m[1]),true,8);
 if(!is_array($context)||count($context)!==2||!isset($context['Tid'],$context['Oid']))throw new InvalidArgumentException('Invalid Teams meeting context.');
 foreach($context as$v)if(!is_string($v)||!preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D',$v))throw new InvalidArgumentException('Invalid Teams meeting context identity.');
 return $url;
}
function teams_room_config(int $uid):array{
 if(getenv('WAITHAKA_TEAMS_ROOM_ENABLED')!=='1')throw new RuntimeException('The embedded Teams pilot is not enabled.');
 $origin=meeting_room_origin(getenv('WAITHAKA_TEAMS_ROOM_ORIGIN'));
 if(in_array($origin,[getenv('WAITHAKA_ZOOM_ROOM_ORIGIN'),getenv('WAITHAKA_WEBEX_ROOM_ORIGIN')],true))throw new RuntimeException('Use distinct isolated provider origins.');
 if((string)$uid!==getenv('WAITHAKA_TEAMS_ROOM_OWNER_ID'))throw new RuntimeException('Bind the dedicated ACS identity to its approved local owner.');
 $resource=getenv('WAITHAKA_TEAMS_ROOM_RESOURCE');$key=getenv('WAITHAKA_TEAMS_ROOM_ACCESS_KEY');$identity=getenv('WAITHAKA_TEAMS_ROOM_IDENTITY');$allowed=getenv('WAITHAKA_TEAMS_ROOM_MEETINGS');
 if(!is_string($resource)||!preg_match('~^https://[a-z0-9](?:[a-z0-9-]{0,62})\.communication\.azure\.com$~D',$resource))throw new RuntimeException('Configure the dedicated Azure Communication Services resource endpoint.');
 if(!is_string($key)||strlen($key)>256||!is_string($decoded=base64_decode($key,true))||strlen($decoded)<32||strlen($decoded)>128||base64_encode($decoded)!==$key)throw new RuntimeException('Configure a dedicated ACS resource access key.');
 if(!is_string($identity)||!preg_match('/^8:acs:[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}_[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$identity))throw new RuntimeException('Configure the pre-provisioned dedicated ACS identity.');
 if(!is_string($allowed)||strlen($allowed)>21600)throw new RuntimeException('Configure approved Teams participant links.');
 $destinations=explode(',',$allowed);if(count($destinations)>12)throw new RuntimeException('At most twelve approved Teams links.');
 foreach($destinations as&$d)$d=teams_room_destination(trim($d));unset($d);
 if(count(array_unique($destinations))!==count($destinations))throw new RuntimeException('Remove duplicate Teams links.');
 return ['origin'=>$origin,'resource'=>$resource,'key'=>$decoded,'identity'=>$identity,'destinations'=>$destinations];
}
function teams_room_token_request(array $cfg,int $now):array{
 $path='/identities/'.rawurlencode($cfg['identity']).'/:issueAccessToken?api-version=2023-10-01';
 $body=json_encode(['scopes'=>['voip.join'],'expiresInMinutes'=>60],JSON_THROW_ON_ERROR);
 $host=parse_url($cfg['resource'],PHP_URL_HOST);
 $date=gmdate('D, d M Y H:i:s',$now).' GMT';$digest=base64_encode(hash('sha256',$body,true));
 $sign="POST\n".$path."\n".$date.';'.$host.';'.$digest;
 $authorization='HMAC-SHA256 SignedHeaders=x-ms-date;host;x-ms-content-sha256&Signature='.base64_encode(hash_hmac('sha256',$sign,$cfg['key'],true));
 return ['url'=>$cfg['resource'].$path,'body'=>$body,'headers'=>['Host: '.$host,'x-ms-date: '.$date,'x-ms-content-sha256: '.$digest,'Authorization: '.$authorization,'Content-Type: application/json','Accept: application/json']];
}
function teams_room_token_http(array $request):array{
 $ch=curl_init($request['url']);$raw='';$large=false;
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],CURLOPT_HTTPHEADER=>$request['headers'],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$raw,&$large):int{$n=response_append_bounded($raw,$chunk,65536);if($n!==strlen($chunk))$large=true;return $n;}]);
 curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_errno($ch);curl_close($ch);
 if($err||$large||$status!==200)throw new RuntimeException('ACS token issuance was not confirmed.');
 $data=json_decode($raw,true,24);if(!is_array($data))throw new RuntimeException('Invalid ACS response.');
 return $data;
}
function teams_room_token_result(array $cfg,array $data,int $now):array{
 $token=$data['token']??null;$expiry=$data['expiresOn']??null;
 if(!is_string($token)||strlen($token)>8192||!preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D',$token)||!is_string($expiry)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,7})?(?:Z|\+00:00)$/D',$expiry))throw new RuntimeException('Invalid ACS token or provider expiry.');
 $expires=strtotime($expiry);if($expires===false||$expires<$now+60||$expires>$now+3720)throw new RuntimeException('ACS token expiry is outside the accepted one-hour window.');
 // HTTPS response from the exact identity issuance route is the source of
 // truth. The client SDK verifies the JWT; no locally inferred claims.
 return ['guestToken'=>$token,'expires'=>$expires,'guestDigest'=>hash('sha256',$cfg['identity'])];
}
function teams_room_issue(int $uid,array $in,int $now,?callable $transport=null):array{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');
 if(($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm participant authorization and Azure usage.');
 if($transport===null&&(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com'))throw new RuntimeException('Teams authorization requires the canonical production Portal.');
 $id=$in['request_id']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Reload before authorizing.');
 $destination=teams_room_destination($in['meeting_number']??null);$cfg=teams_room_config($uid);
 if(!in_array($destination,$cfg['destinations'],true))throw new InvalidArgumentException('The exact Teams destination is not approved.');
 return meeting_room_bearer_issue('teams',$uid,$id,$destination,$now,static function()use($cfg,$transport){
  $data=($transport??'teams_room_token_http')(teams_room_token_request($cfg,time()));
  return teams_room_token_result($cfg,$data,time());
 });
}
