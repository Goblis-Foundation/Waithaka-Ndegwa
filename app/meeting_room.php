<?php
declare(strict_types=1);
require_once __DIR__.'/meeting_room_teams.php';
require_once __DIR__.'/meeting_room_webex.php';

/** Participant-only Zoom Meeting SDK authorization. The SDK runs on an
 * isolated, operator-approved origin with no Portal login cookies.
 * No provider API call, host token, or meeting scheduling is performed. */
function meeting_room_number(mixed $number):string{
 if(!is_string($number)||!preg_match('/^[1-9][0-9]{8,10}$/D',$number))throw new InvalidArgumentException('Enter the exact approved Zoom meeting number.');
 return $number;
}
function meeting_room_origin(mixed $origin):string{
 if(!is_string($origin)||strlen($origin)>253||!preg_match('~^https://([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)$~D',$origin,$m))throw new InvalidArgumentException('Configure an exact HTTPS meeting client origin.');
 $host=$m[1];
 if(!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||!str_contains($host,'.')||filter_var($host,FILTER_VALIDATE_IP)||$host==='localhost'||str_ends_with($host,'.localhost')||str_ends_with($host,'.local')||str_ends_with($host,'.internal')||$host==='waithakandegwa.com'||str_ends_with($host,'.waithakandegwa.com'))throw new InvalidArgumentException('Use a separately registered, isolated meeting client domain, not the Portal domain.');
 return $origin;
}
function meeting_room_config():array{
 if(getenv('WAITHAKA_ZOOM_ROOM_ENABLED')!=='1')throw new RuntimeException('The embedded Zoom pilot is not enabled.');
 $origin=meeting_room_origin(getenv('WAITHAKA_ZOOM_ROOM_ORIGIN'));
 if(in_array($origin,[getenv('WAITHAKA_WEBEX_ROOM_ORIGIN'),getenv('WAITHAKA_TEAMS_ROOM_ORIGIN')],true))throw new RuntimeException('Use different isolated origins for Zoom and Webex.');
 $key=getenv('WAITHAKA_ZOOM_ROOM_CLIENT_ID');$secret=getenv('WAITHAKA_ZOOM_ROOM_CLIENT_SECRET');$allowed=getenv('WAITHAKA_ZOOM_ROOM_INTERNAL_MEETINGS');
 foreach([$key,$secret]as$v)if(!is_string($v)||$v===''||strlen($v)>1024||preg_match('/[\x00-\x20\x7f]/',$v))throw new RuntimeException('Configure dedicated Meeting SDK credentials.');
 if(!is_string($allowed)||strlen($allowed)>300)throw new RuntimeException('Configure the internal meeting allowlist.');
 $numbers=explode(',',$allowed);if(count($numbers)>20)throw new RuntimeException('At most 20 approved internal meeting numbers are allowed.');
 foreach($numbers as&$number)$number=meeting_room_number(trim($number));unset($number);
 if(count(array_unique($numbers))!==count($numbers))throw new RuntimeException('Remove duplicate approved meeting numbers.');
 return ['origin'=>$origin,'key'=>$key,'secret'=>$secret,'numbers'=>$numbers];
}
function meeting_room_b64(string $bytes):string{return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
function meeting_room_signature(array $cfg,string $number,int $now):array{
 $number=meeting_room_number($number);
 if(!in_array($number,$cfg['numbers'],true))throw new InvalidArgumentException('This meeting is not on the approved internal allowlist. Use the original provider instead.');
 $exp=$now+1800;
 $header=meeting_room_b64(json_encode(['alg'=>'HS256','typ'=>'JWT'],JSON_THROW_ON_ERROR));
 $payload=meeting_room_b64(json_encode(['appKey'=>$cfg['key'],'mn'=>$number,'role'=>0,'iat'=>$now-30,'exp'=>$exp,'tokenExp'=>$exp],JSON_THROW_ON_ERROR));
 $unsigned=$header.'.'.$payload;
 return ['signature'=>$unsigned.'.'.meeting_room_b64(hash_hmac('sha256',$unsigned,$cfg['secret'],true)),'expires'=>$exp,'meetingNumber'=>$number];
}
function meeting_room_issue(int $uid,array $in,int $now):array{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');
 if(($in['confirm']??null)!=='1')throw new InvalidArgumentException('Confirm participation in the exact approved Zoom meeting.');
 if(app_config('app_env')!=='production'||base_url()!=='https://www.waithakandegwa.com')throw new RuntimeException('Meeting SDK authorization requires the canonical production Portal.');
 $id=$in['request_id']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Reload the meeting room before authorizing.');
 $number=meeting_room_number($in['meeting_number']??null);$cfg=meeting_room_config();
 if(!in_array($number,$cfg['numbers'],true))throw new InvalidArgumentException('Choose an approved internal meeting.');
 return comm_lock('meeting.room.'.$uid,function()use($uid,$id,$number,$cfg,$now){
  $key='meeting.room.'.$uid;$rows=comm_get($key,[]);
  if(!is_array($rows)||count($rows)>100)throw new RuntimeException('Review the meeting authorization register.');
  if(isset($rows[$id]))throw new InvalidArgumentException('This authorization was already issued. No automatic replay.');
  if(!journeys_rate_limit('meeting-room-signature-hour',(string)$uid,4,3600)||!journeys_rate_limit('meeting-room-signature-day',(string)$uid,12,86400))throw new RuntimeException('Meeting room authorization limit reached.');
  // Retain bounded metadata, never the signed credential, passcode or media.
  $out=meeting_room_signature($cfg,$number,$now);
  $rows[$id]=['at'=>$now,'expires'=>$out['expires'],'meeting_digest'=>hash('sha256',$number),'state'=>'signature issued'];
  $rows=array_slice($rows,-100,null,true);comm_put($key,$rows);
  return $out+['request_id'=>$id];
 });
}
function meeting_room_dispatch(string $path):bool{
 if(!in_array($path,['/write/meetings/room','/write/meetings/room/signature','/write/meetings/room/webex-token','/write/meetings/room/webex-reconcile','/write/meetings/room/teams-token','/write/meetings/room/teams-reconcile'],true))return false;
 header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
 require_auth();private_response_headers();journeys_method($path==='/write/meetings/room'?['GET','HEAD']:['POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'Owner access required.';return true;}
 if(in_array($path,['/write/meetings/room/webex-reconcile','/write/meetings/room/teams-reconcile'],true)){
  $p=str_contains($path,'teams-')?'teams':'webex';verify_csrf();try{meeting_room_bearer_reconcile($p,$uid,$_POST,time());flash('success','Provider review reference retained. No new guest token issued.');}catch(Throwable){flash('error','The exact unresolved guest receipt could not be reconciled.');}redirect(url('/write/meetings/room?provider='.$p));return true;
 }
 if($path!=='/write/meetings/room'){
  verify_csrf();header('Content-Type: application/json; charset=UTF-8');
  try{$out=match($path){'/write/meetings/room/webex-token'=>webex_room_issue($uid,$_POST,time()),'/write/meetings/room/teams-token'=>teams_room_issue($uid,$_POST,time()),default=>meeting_room_issue($uid,$_POST,time())};echo json_encode($out,JSON_THROW_ON_ERROR);}
  catch(Throwable $e){http_response_code(409);echo json_encode(['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'Meeting SDK authorization is unavailable or unconfirmed.'],JSON_THROW_ON_ERROR);}
  return true;
 }
 $selected=$_GET['provider']??'zoom';$provider=in_array($selected,['zoom','webex','teams'],true)?$selected:'zoom';$room=null;
 if(app_config('app_env')==='production'&&base_url()==='https://www.waithakandegwa.com')try{
  if($provider==='webex'){$cfg=webex_room_config($uid);$room=['origin'=>$cfg['origin'],'numbers'=>$cfg['destinations']];}
  elseif($provider==='teams'){$cfg=teams_room_config($uid);$room=['origin'=>$cfg['origin'],'numbers'=>$cfg['destinations']];}
  else{$cfg=meeting_room_config();$room=['origin'=>$cfg['origin'],'numbers'=>$cfg['numbers']];}
 }catch(Throwable){}
 if($room!==null){
  $origin=$room['origin'];
  header('Permissions-Policy: camera=(self "'.$origin.'"), microphone=(self "'.$origin.'"), fullscreen=(self "'.$origin.'"), geolocation=()');
  header("Content-Security-Policy: frame-src 'self' ".$origin."; frame-ancestors 'self'");
 }
 $webexRows=null;if($provider!=='zoom')try{$webexRows=comm_get(meeting_room_bearer_key($provider,$uid),[]);if(!is_array($webexRows)||count($webexRows)>100)$webexRows=null;}catch(Throwable){}
 $requestId=bin2hex(random_bytes(16));
 render_write('meeting_room',compact('room','requestId','provider','webexRows')+['writeTitle'=>'Embedded meeting room']);return true;
}
