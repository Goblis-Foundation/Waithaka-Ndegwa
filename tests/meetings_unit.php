<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/meetings.php';
$checks=0;function mt_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);$GLOBALS['checks']++;}
function mt_reject(string $link,string $p):void{try{meetings_link($link,$p);}catch(InvalidArgumentException){$GLOBALS['checks']++;return;}throw new RuntimeException('Unsafe meeting link accepted');}
mt_check(meetings_link('https://us02web.zoom.us/j/123?pwd=participant','zoom')==='https://us02web.zoom.us/j/123?pwd=participant','Participant links work');
mt_check(meetings_link('https://teams.live.com/meet/123','microsoft')!=='','Personal Teams link supported');
foreach(['https://zoom.us.evil.test/j/1','https://evil@zoom.us/j/1','http://zoom.us/j/1','https://zoom.us:443/j/1','https://zoom.us/s/1','https://zoom.us/j/1?zak=secret','https://zoom.us/j/1#secret',"https://zoom.us/j/1\n"]as$v)mt_reject($v,'zoom');
mt_reject('https://notcalendly.com/x','calendly');mt_reject('https://sub.calendly.com/x','calendly');
$requests=[];$fixture=function($method,$url,$headers)use(&$requests){$requests[]=[$method,$url];return ['data'=>['value'=>[['subject'=>'Private test','start'=>['dateTime'=>'2026-10-23T12:00:00','timeZone'=>'UTC'],'onlineMeeting'=>['joinUrl'=>'https://teams.microsoft.com/l/meetup-join/test']],['subject'=>'Cancelled','isCancelled'=>true]],'@odata.nextLink'=>'https://evil.test/never-followed']];};
$r=meetings_read('microsoft',1,$fixture);mt_check(count($r['rows'])===1&&$r['limited'],'Cancelled events excluded; pagination disclosed');mt_check(count($requests)===1&&$requests[0][0]==='GET'&&str_starts_with($requests[0][1],'https://graph.microsoft.com/v1.0/me/calendarView?'),'Fixed read-only personal endpoint');
$fixture=function(){return ['data'=>['meetings'=>[['topic'=>'Zoom test','start_url'=>'https://zoom.us/s/secret','join_url'=>'https://evil.test']]]];};
$r=meetings_read('zoom',1,$fixture);mt_check($r['rows'][0]['join']===''&&!str_contains(json_encode($r),'secret'),'Host links and foreign links excluded');
foreach(meetings_providers()as$d)foreach($d['scopes']as$s)mt_check(!preg_match('/write|admin|recording|transcript/i',$s),'Only delegated read scopes');
mt_check(meetings_event_join(['conferenceData'=>['entryPoints'=>[['entryPointType'=>'video','uri'=>'https://meet.google.com/abc-defg-hij']]]])==='https://meet.google.com/abc-defg-hij','Google conference links available in agenda');
mt_reject('https://zoom.us/%73/1','zoom');mt_reject('https://zoom.us/j/1?%7Aak=secret','zoom');
echo "Meeting policy checks passed: $checks\n";

meetings_validate_client('microsoft',['client_id'=>'12345678-1234-1234-1234-123456789abc','client_secret'=>'fixture-secret-value']);
$rejected=false;try{meetings_validate_client('microsoft',['client_id'=>'12345678-1234-1234-1234-123456789abc','client_secret'=>'abcdefab-1234-1234-1234-123456789abc']);}catch(RuntimeException $e){$rejected=str_contains($e->getMessage(),'Secret ID');}mt_check($rejected,'Secret identifier rejected before any network request');
mt_check(str_contains(meetings_remote_error('microsoft','token',401),'token exchange')&&str_contains(meetings_remote_error('microsoft','identity',401),'account identity check'),'Credential and identity failures distinguished');
mt_check(!str_contains(meetings_remote_error('microsoft','token',401),'fixture-secret-value'),'Diagnostic excludes credential values');


// Provider times are taken from the actual source, not a fixed 30-minute duration.
$z=meeting_bridge_interval('zoom',['id'=>1234,'start_time'=>'2026-12-11T09:00:00Z','duration'=>75,'timezone'=>'Africa/Nairobi']);
mt_check($z['end_ts']-$z['start_ts']===4500&&strlen($z['provider_reference'])===64,'Zoom duration and opaque reference preserved');
$w=meeting_bridge_interval('webex',['id'=>'fixture-webex','start'=>'2026-12-11T12:00:00+03:00','end'=>'2026-12-11T14:30:00+03:00']);
mt_check($w['end_ts']-$w['start_ts']===9000,'Webex actual end time');
$t=meeting_bridge_interval('microsoft',['id'=>'fixture-teams','start'=>['dateTime'=>'2026-12-11T09:00:00.0000000','timeZone'=>'UTC'],'end'=>['dateTime'=>'2026-12-11T10:15:00.0000000','timeZone'=>'UTC']]);
mt_check($t['end_ts']-$t['start_ts']===4500,'Graph seven-digit timestamps and actual end');
mt_check(meeting_bridge_interval('zoom',['start_time'=>'2026-12-11T09:00:00Z','duration'=>0])['end_ts']===null,'Unknown duration remains unknown');
mt_check(meeting_bridge_interval('webex',['start'=>'2026-02-30T09:00:00Z','end'=>'2026-12-11T10:00:00Z'])['start_ts']===null,'Invalid source date does not become agenda entry');
mt_check(meeting_bridge_time('2026-11-01T01:30:00','America/New_York')===null&&meeting_bridge_time('2026-03-08T02:30:00','America/New_York')===null,'Ambiguous and nonexistent local source times rejected');
mt_check(meeting_bridge_time('2026-11-01T01:30:00-04:00','America/New_York')!==meeting_bridge_time('2026-11-01T01:30:00-05:00','America/New_York'),'Explicit DST offsets distinguish meetings');
mt_check(meeting_bridge_time('2026-12-11T09:00:00+14:15','UTC')===null,'Invalid UTC offset rejected');
mt_check(meeting_bridge_time('tomorrow','UTC')===null,'Relative time never becomes an observed meeting');
$fixture=static function($method,$url,$headers){mt_check(in_array('Prefer: outlook.timezone="UTC"',$headers,true)&&str_contains($url,'id%2Csubject'),'Graph requests UTC times and provider event identity');return ['data'=>['value'=>[['id'=>'fixture','subject'=>'Timed Teams meeting','start'=>['dateTime'=>'2026-12-11T09:00:00.0000000','timeZone'=>'UTC'],'end'=>['dateTime'=>'2026-12-11T10:30:00.0000000','timeZone'=>'UTC'],'onlineMeeting'=>['joinUrl'=>'https://teams.microsoft.com/l/meetup-join/test']]]]];};
$r=meetings_read('microsoft',1,$fixture);mt_check($r['rows'][0]['end_ts']-$r['rows'][0]['start_ts']===5400,'Meeting read exposes verified duration without changing existing grant');
echo "PASS: all provider meeting interval normalisation and uncertain-time boundaries.\n";


// Advanced grants never replace the existing scheduled-meeting access.
foreach(mart_services()as$service=>$def){
 $d=meetings_definition($service);mt_check($d['provider']===$def['provider']&&$d['scopes']===$def['scopes'],'Separate artifact OAuth definition preserves exact delegated scope list');
 mart_scope_check($service,$def['scopes']);
 $rejected=false;try{mart_scope_check($service,array_merge($def['scopes'],['arbitrary:admin:write']));}catch(RuntimeException){$rejected=true;}mt_check($rejected,'Excessive artifact permission rejected');
 $rejected=false;try{mart_scope_check($service,[]);}catch(RuntimeException){$rejected=true;}mt_check($rejected,'Missing artifact permission rejected');
}
$spec=mart_content_request('meetings_webex_transcripts','meeting_I_123','transcript_M_456','vtt');
mt_check($spec['url']==='https://webexapis.com/v1/meetingTranscripts/transcript_M_456/download?meetingId=meeting_I_123&format=vtt','Exact official Webex transcript resource');
$spec=mart_content_request('meetings_microsoft_transcripts','meeting-id','transcript-id','unattributed');
mt_check($spec['url']==='https://graph.microsoft.com/v1.0/me/onlineMeetings/meeting-id/transcripts/transcript-id/content'&&$spec['accept']==='application/vnd.microsoft.graph.transcript+text','Teams non-speaker format obeys explicit choice');
foreach(['../other','https://evil.invalid/path','a%2fb','a?x=1','a/b']as$bad){$rejected=false;try{mart_content_request('meetings_webex_transcripts',$bad,'safe','vtt');}catch(InvalidArgumentException){$rejected=true;}mt_check($rejected,'Unsafe artifact IDs never form provider paths');}
echo "PASS: separate provider artifact grants and fixed content destinations.\n";

$uuid=base64_encode(str_repeat("\xff",16));
mt_check(mart_zoom_uuid($uuid)===$uuid&&mart_zoom_transcript_endpoint($uuid)==='https://api.zoom.us/v2/meetings/'.rawurlencode(rawurlencode($uuid)).'/transcript','Zoom UUID with slash is encoded twice; exact occurrence retained');
$uuid2=base64_encode(str_repeat('a',16));
mt_check(mart_zoom_transcript_endpoint($uuid2)==='https://api.zoom.us/v2/meetings/'.rawurlencode($uuid2).'/transcript','Ordinary canonical UUID is encoded once');
foreach(['12345678901','../unsafe','https://zoom.us/j/123','not-an-instance','a'.str_repeat('a',21).'==']as$bad){
 $rejected=false;try{mart_zoom_uuid($bad);}catch(InvalidArgumentException){$rejected=true;}mt_check($rejected,'Reject noncanonical Zoom instance reference');
}
$direct='https://us02web.zoom.us/rec/meeting/transcript/download/fixture.safe-token';
mt_check(mart_zoom_download_url($direct)===$direct,'Official exact transcript download route accepted');
foreach(['https://evil.invalid/rec/meeting/transcript/download/fixture','https://zoom.us.evil.invalid/rec/meeting/transcript/download/fixture','https://zoom.us@evil.invalid/rec/meeting/transcript/download/fixture','http://zoom.us/rec/meeting/transcript/download/fixture','https://zoom.us:8443/rec/meeting/transcript/download/fixture','https://zoom.us/rec/meeting/transcript/download/../secret','https://zoom.us/rec/meeting/transcript/download/%2e%2e','https://zoom.us/rec/meeting/transcript/download/fixture?access_token=secret','https://zoom.us/rec/archive/download/recording','https://zoom.us/rec/meeting/transcript/download/fixture#fragment']as$bad){
 $rejected=false;try{mart_zoom_download_url($bad);}catch(RuntimeException){$rejected=true;}mt_check($rejected,'Refuse unexpected download route rather than forward bearer');
}
mt_check(mart_content_request('meetings_zoom_transcripts',$uuid2,$uuid2,'vtt')['url']===mart_zoom_transcript_endpoint($uuid2),'Zoom transcript import re-reads exact metadata, not a retained download address');
$rejected=false;try{mart_content_request('meetings_zoom_transcripts',$uuid2,$uuid,'vtt');}catch(InvalidArgumentException){$rejected=true;}mt_check($rejected,'Different Zoom occurrence cannot be substituted');
echo "PASS: Zoom exact occurrence and safe direct download boundaries.\n";

$roomCfg=['key'=>'fixture-sdk-id','secret'=>'fixture-sdk-secret','numbers'=>['12345678901']];
$roomNow=1800000000;$roomSigned=meeting_room_signature($roomCfg,'12345678901',$roomNow);
[$header,$payload,$signature]=explode('.',$roomSigned['signature']);
$decoded=json_decode(base64_decode(strtr($payload,'-_','+/')),true,16,JSON_THROW_ON_ERROR);
mt_check($decoded===['appKey'=>'fixture-sdk-id','mn'=>'12345678901','role'=>0,'iat'=>$roomNow-30,'exp'=>$roomNow+1800,'tokenExp'=>$roomNow+1800]&&$roomSigned['expires']===$roomNow+1800,'Exact participant-only, short-lived SDK claims');
mt_check(hash_equals(meeting_room_b64(hash_hmac('sha256',$header.'.'.$payload,'fixture-sdk-secret',true)),$signature)&&!str_contains(json_encode($roomSigned),'fixture-sdk-secret'),'SDK credential signs locally and never returns the secret');
foreach(['12345678','0123456789','123456789012','https://zoom.us/j/12345678901',12345678901,['12345678901']]as$bad){$denied=false;try{meeting_room_number($bad);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Reject noncanonical meeting numbers');}
$denied=false;try{meeting_room_signature($roomCfg,'22345678901',$roomNow);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Reject meetings outside explicit internal allowlist');
mt_check(meeting_room_origin('https://meeting-client.example.net')==='https://meeting-client.example.net','Exact isolated HTTPS origin');
foreach(['https://www.waithakandegwa.com','https://room.waithakandegwa.com','https://waithakandegwa.com','https://127.0.0.1','https://foo.localhost','https://room.example.net/','http://room.example.net','https://room.example.net:443','https://room.example.net?x=y','https://user@room.example.net','https://room..example.net']as$bad){$denied=false;try{meeting_room_origin($bad);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Do not trust same-site, non-HTTPS or ambiguous origins');}
$roomEnv=[];foreach(['WAITHAKA_ZOOM_ROOM_ENABLED','WAITHAKA_ZOOM_ROOM_ORIGIN','WAITHAKA_ZOOM_ROOM_CLIENT_ID','WAITHAKA_ZOOM_ROOM_CLIENT_SECRET','WAITHAKA_ZOOM_ROOM_INTERNAL_MEETINGS']as$k)$roomEnv[$k]=getenv($k);
try{
 putenv('WAITHAKA_ZOOM_ROOM_ENABLED');$denied=false;try{meeting_room_config();}catch(RuntimeException){$denied=true;}mt_check($denied,'Disabled by default');
 putenv('WAITHAKA_ZOOM_ROOM_ENABLED=1');putenv('WAITHAKA_ZOOM_ROOM_ORIGIN=https://meeting-client.example.net');putenv('WAITHAKA_ZOOM_ROOM_CLIENT_ID=fixture-sdk-id');putenv('WAITHAKA_ZOOM_ROOM_CLIENT_SECRET=fixture-sdk-secret');putenv('WAITHAKA_ZOOM_ROOM_INTERNAL_MEETINGS=12345678901,22345678901');
 mt_check(meeting_room_config()['numbers']===['12345678901','22345678901'],'Dedicated runtime configuration and exact internal meeting list');
 putenv('WAITHAKA_ZOOM_ROOM_INTERNAL_MEETINGS=12345678901,12345678901');$denied=false;try{meeting_room_config();}catch(RuntimeException){$denied=true;}mt_check($denied,'Duplicate internal allowlist rejected');
}finally{foreach($roomEnv as$k=>$v)putenv($v===false?$k:$k.'='.$v);}
echo "PASS: isolated Zoom room origin validation and exact participant-only SDK signature.\n";

$webexDest='https://fixture.webex.com/meet/fixture-owner';
mt_check(webex_room_destination($webexDest)===$webexDest&&webex_room_destination('https://fixture.webex.com/j.php?MTID=m'.str_repeat('a',32))!=='','Exact Webex participant destination');
foreach(['http://fixture.webex.com/meet/owner','https://webex.com.evil.invalid/meet/owner','https://fixture.webex.com/s/owner','https://fixture.webex.com/meet/owner?pwd=secret','https://fixture.webex.com/j.php?MTID=m'.str_repeat('a',32).'&hostKey=secret','https://fixture.webex.com/meet/..','https://fixture.webex.com/meet/owner#token','https://fixture.webex.com:8443/meet/owner',['bad']]as$bad){$denied=false;try{webex_room_destination($bad);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Unsupported Webex destination cannot authorize guest issuance');}
$webexCfg=['subject'=>'fixture-owner-guest','name'=>'Synthetic owner','token'=>'fixture-service-token-secret'];
mt_check(webex_room_guest_payload($webexCfg)===['subject'=>'fixture-owner-guest','displayName'=>'Synthetic owner'],'Only dedicated guest subject and name sent for token issuance');
$webexData=['subject'=>$webexCfg['subject'],'displayName'=>$webexCfg['name'],'id'=>'fixture-provider-guest-id','accessToken'=>'fixture-guest-token-private','expiresIn'=>64799];
$webexResult=webex_room_guest_result($webexCfg,$webexData,$roomNow);
mt_check($webexResult['guestToken']===$webexData['accessToken']&&$webexResult['expires']===$roomNow+64799&&!str_contains(json_encode($webexResult),$webexCfg['token']),'Return guest-only bearer and observed provider expiry, never the service token');
foreach([['subject'=>'other-owner'],['displayName'=>'Other name'],['id'=>''],['accessToken'=>$webexCfg['token']],['accessToken'=>'bad'],['expiresIn'=>86401],['expiresIn'=>'64799']]as$bad){$denied=false;try{webex_room_guest_result($webexCfg,array_replace($webexData,$bad),$roomNow);}catch(RuntimeException){$denied=true;}mt_check($denied,'Reject wrong identity, invalid guest credential or expiry');}
echo "PASS: Webex guest identity, exact approved destination and observed token expiry.\n";

$teamsCtx=['Tid'=>'11111111-1111-1111-1111-111111111111','Oid'=>'22222222-2222-2222-2222-222222222222'];
$teamsDest='https://teams.microsoft.com/l/meetup-join/'.rawurlencode('19:meeting_fixture@thread.v2').'/0?context='.rawurlencode(json_encode($teamsCtx));
mt_check(teams_room_destination($teamsDest)===$teamsDest,'Teams exact work or school participant link');
foreach([str_replace('teams.microsoft.com','teams.live.com',$teamsDest),str_replace('teams.microsoft.com','teams.microsoft.com.evil.invalid',$teamsDest),str_replace('https:','http:',$teamsDest),$teamsDest.'&token=secret',$teamsDest.'#fragment',str_replace('meeting_fixture','meeting_%252F',$teamsDest),str_replace('meeting_fixture','channel_fixture',$teamsDest),'https://teams.microsoft.com/','https://teams.microsoft.com/l/meetup-join/19%3Ameeting_fixture%40thread.v2/0?context=%7B%7D']as$bad){
 $denied=false;try{teams_room_destination($bad);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Reject unsupported or ambiguous Teams destination');
}
$teamsIdentity='8:acs:11111111-1111-1111-1111-111111111111_22222222-2222-2222-2222-222222222222';
$teamsCfg=['resource'=>'https://fixture.communication.azure.com','identity'=>$teamsIdentity,'key'=>str_repeat('x',32)];
$teamsRequest=teams_room_token_request($teamsCfg,$roomNow);
$teamsPath='/identities/'.rawurlencode($teamsIdentity).'/:issueAccessToken?api-version=2023-10-01';
$teamsBody='{"scopes":["voip.join"],"expiresInMinutes":60}';
$teamsDate=gmdate('D, d M Y H:i:s',$roomNow).' GMT';$teamsHash=base64_encode(hash('sha256',$teamsBody,true));
$teamsSig=base64_encode(hash_hmac('sha256',"POST\n".$teamsPath."\n".$teamsDate.';fixture.communication.azure.com;'.$teamsHash,str_repeat('x',32),true));
mt_check($teamsRequest['url']===$teamsCfg['resource'].$teamsPath&&$teamsRequest['body']===$teamsBody&&in_array('x-ms-content-sha256: '.$teamsHash,$teamsRequest['headers'],true)&&in_array('Authorization: HMAC-SHA256 SignedHeaders=x-ms-date;host;x-ms-content-sha256&Signature='.$teamsSig,$teamsRequest['headers'],true)&&!str_contains(json_encode($teamsRequest),str_repeat('x',32)),'Exact ACS HMAC signed request uses one-hour join-only scope and never transmits key');
$teamsData=['token'=>'fixture.guest.token','expiresOn'=>gmdate('Y-m-d\TH:i:s\Z',$roomNow+3600)];
$teamsResult=teams_room_token_result($teamsCfg,$teamsData,$roomNow);
mt_check($teamsResult['guestToken']==='fixture.guest.token'&&$teamsResult['expires']===$roomNow+3600,'ACS bearer and actual expiry returned without resource key');
foreach([['token'=>'invalid'],['expiresOn'=>gmdate('Y-m-d\TH:i:s\Z',$roomNow-1)],['expiresOn'=>gmdate('Y-m-d\TH:i:s\Z',$roomNow+7200)],['expiresOn'=>'tomorrow']]as$bad){$denied=false;try{teams_room_token_result($teamsCfg,array_replace($teamsData,$bad),$roomNow);}catch(RuntimeException){$denied=true;}mt_check($denied,'Reject unsupported token or expiry');}
echo "PASS: Teams exact work meeting, join-only scope, signed ACS request and bounded expiry.\n";


$noticeClock=1800000000;$noticeSecret='synthetic-signing-secret-12345';
$noticeRaw='{"event":"endpoint.url_validation","payload":{"plainToken":"fixture-token"}}';
$noticeStamp=(string)$noticeClock;$noticeSig='v0='.hash_hmac('sha256','v0:'.$noticeStamp.':'.$noticeRaw,$noticeSecret);
mt_check(zoom_notice_signature($noticeRaw,$noticeStamp,$noticeSig,$noticeSecret,$noticeClock),'Exact raw body signature verified');
foreach([[$noticeRaw.' ',$noticeStamp,$noticeSig],[$noticeRaw,(string)($noticeClock-301),$noticeSig],[$noticeRaw,(string)($noticeClock+301),$noticeSig],[$noticeRaw,$noticeClock,$noticeSig],[$noticeRaw,$noticeStamp,'v0='.str_repeat('0',64)],[str_repeat('a',262145),$noticeStamp,$noticeSig]]as[$r,$t,$s])mt_check(!zoom_notice_signature($r,$t,$s,$noticeSecret,$noticeClock),'Altered body, stale or malformed header and oversized requests rejected');
mt_check(zoom_notice_challenge(zoom_notice_parse($noticeRaw),$noticeSecret)===['plainToken'=>'fixture-token','encryptedToken'=>hash_hmac('sha256','fixture-token',$noticeSecret)],'Zoom challenge returns only the documented HMAC response');
$noticeData=['event'=>'recording.transcript_completed','event_ts'=>$noticeClock*1000,'download_token'=>'never-retain','payload'=>['account_id'=>'fixture-account','object'=>['uuid'=>$uuid,'host_id'=>'fixture-host','topic'=>'private title','download_url'=>'https://example.invalid/private','participant_email'=>'fixture@example.invalid']]];
mt_check(zoom_notice_project($noticeData,$noticeClock)===['account'=>'fixture-account','host'=>'fixture-host','uuid'=>$uuid,'event_ts'=>$noticeClock*1000],'Only exact account, host, occurrence and timestamp projected from event');
mt_check(zoom_notice_project(array_replace($noticeData,['event'=>'recording.completed']),$noticeClock)===null,'Recording completion is not transcript completion');
foreach([array_replace($noticeData,['event_ts'=>'1800000000000']),array_replace($noticeData,['event_ts'=>($noticeClock+301)*1000]),array_replace($noticeData,['event_ts'=>($noticeClock-7*86400-1)*1000]),array_replace($noticeData,['payload'=>['account_id'=>'fixture-account','object'=>['host_id'=>'fixture-host','uuid'=>'12345678901']]]),array_replace($noticeData,['payload'=>['account_id'=>'wrong/id','object'=>$noticeData['payload']['object']]])]as$bad){$denied=false;try{zoom_notice_project($bad,$noticeClock);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Reject invalid event identity or time');}
echo "PASS: Zoom webhook raw-body HMAC, timestamp and challenge validation, bounded transcript notice projection.\n";


// Locally generated synthetic RSA key, never a Google credential or live request.
$meetKey=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);$meetPublic=openssl_pkey_get_details($meetKey)['key'];
$meetCfg=['owner'=>7,'email'=>'fixture-push@fixture-project.iam.gserviceaccount.com','subject'=>'111111111111111111111','audience'=>'https://www.waithakandegwa.com/hooks/google-meet-events','subscription'=>'projects/fixture-project/subscriptions/meet-push','source'=>'//workspaceevents.googleapis.com/subscriptions/fixture-meet','space'=>'spaces/fixtureSpace'];
$meetClock=1800000000;
$claims=['iss'=>'https://accounts.google.com','aud'=>$meetCfg['audience'],'email'=>$meetCfg['email'],'email_verified'=>true,'sub'=>$meetCfg['subject'],'iat'=>$meetClock-100,'exp'=>$meetClock+3500];
$mint=static function(array $p,array $header=['alg'=>'RS256','kid'=>'fixture-key'])use($meetKey):string{$data=meeting_room_b64(json_encode($header,JSON_THROW_ON_ERROR)).'.'.meeting_room_b64(json_encode($p,JSON_THROW_ON_ERROR));openssl_sign($data,$signature,$meetKey,OPENSSL_ALGO_SHA256);return 'Bearer '.$data.'.'.meeting_room_b64($signature);};
$certReads=0;$cert=static function($kid,$now)use($meetPublic,&$certReads){$certReads++;return $kid==='fixture-key'?$meetPublic:null;};
mt_check(meet_notice_jwt($mint($claims),$meetCfg,$meetClock,$cert),'Locally verified RSA signature and exact service account claims');
foreach([['aud'=>'wrong'],['email'=>'wrong@example.invalid'],['email_verified'=>'true'],['sub'=>'222222222222222222222'],['iss'=>'https://evil.invalid'],['iat'=>$meetClock-3700],['exp'=>$meetClock],['exp'=>$meetClock+7200],['nbf'=>$meetClock+1]]as$change)mt_check(!meet_notice_jwt($mint(array_replace($claims,$change)),$meetCfg,$meetClock,$cert),'Reject wrong or stale identity claims before fetching key');
mt_check($certReads===1,'Bad claims never reach key lookup');
foreach([['alg'=>'HS256','kid'=>'fixture-key'],['alg'=>'none','kid'=>'fixture-key'],['alg'=>'RS256','kid'=>'fixture-key','jku'=>'https://evil.invalid'],['alg'=>'RS256','kid'=>'fixture-key','x5u'=>'https://evil.invalid'],['alg'=>'RS256','kid'=>'fixture-key','crit'=>['unsupported']]]as$header)mt_check(!meet_notice_jwt($mint($claims,$header),$meetCfg,$meetClock,$cert),'Reject algorithm confusion or token-specified key source');
$good=$mint($claims);$parts=explode('.',$good);$parts[1]=meeting_room_b64(json_encode(array_replace($claims,['extra'=>'tampered']),JSON_THROW_ON_ERROR));mt_check(!meet_notice_jwt(implode('.',$parts),$meetCfg,$meetClock,$cert),'Tampered signed claim set rejected');
mt_check(!meet_notice_jwt($mint($claims,['alg'=>'RS256','kid'=>'unknown']),$meetCfg,$meetClock,$cert),'Unknown key rejected');
$name='conferenceRecords/fixtureConference/transcripts/fixtureTranscript';
$msg=['subscription'=>$meetCfg['subscription'],'message'=>['attributes'=>['ce-type'=>'google.workspace.meet.transcript.v2.fileGenerated','ce-source'=>$meetCfg['source'],'ce-subject'=>'//meet.googleapis.com/'.$meetCfg['space'],'ce-id'=>'fixture-event','ce-time'=>gmdate('Y-m-d\TH:i:s\Z',$meetClock),'ce-specversion'=>'1.0','ce-datacontenttype'=>'application/json'],'data'=>base64_encode(json_encode(['transcript'=>['name'=>$name]]))]];
$projected=meet_notice_project(json_encode($msg),$meetCfg,$meetClock);
mt_check($projected===['conference'=>'conferenceRecords/fixtureConference','transcript'=>$name,'event_digest'=>hash('sha256',$meetCfg['source'].'|fixture-event'),'event_time'=>$meetClock],'Exact name-only event and subscription binding');
foreach(['ce-source'=>'//workspaceevents.googleapis.com/subscriptions/other','ce-subject'=>'//meet.googleapis.com/spaces/other','ce-type'=>'google.workspace.meet.recording.v2.fileGenerated']as$k=>$v){$bad=$msg;$bad['message']['attributes'][$k]=$v;mt_check(meet_notice_project(json_encode($bad),$meetCfg,$meetClock)===null,'Ignore mismatched source, space or event type');}
mt_check(meet_notice_project(json_encode(array_replace($msg,['subscription'=>'projects/fixture-project/subscriptions/other'])),$meetCfg,$meetClock)===null,'Wrong Pub/Sub subscription ignored');
foreach([['transcript'=>['name'=>$name,'text'=>'private']],['transcript'=>['name'=>'conferenceRecords/fixture/recordings/other']],['recording'=>['name'=>$name]]]as$payload){$bad=$msg;$bad['message']['data']=base64_encode(json_encode($payload));$denied=false;try{meet_notice_project(json_encode($bad),$meetCfg,$meetClock);}catch(InvalidArgumentException|GoogleMeetException){$denied=true;}mt_check($denied,'Only exact name-only transcript resources accepted');}
echo "PASS: Meet authenticated push RSA signature, dedicated service identity and exact name-only CloudEvent projection.\n";


$webexNoticeCfg=['secret'=>'synthetic-webex-signing-secret-123456789','owner'=>7,'registration'=>'fixture-registration','org'=>'fixture-org','app'=>'fixture-app','creator'=>'fixture-creator','instance'=>str_repeat('a',32).'_I_123456789','legacy'=>false];
$webexNoticeBody=['id'=>$webexNoticeCfg['registration'],'orgId'=>$webexNoticeCfg['org'],'appId'=>$webexNoticeCfg['app'],'createdBy'=>$webexNoticeCfg['creator'],'ownedBy'=>'creator','status'=>'active','targetUrl'=>'https://www.waithakandegwa.com/hooks/webex-meetings','resource'=>'meetingTranscripts','event'=>'created','data'=>['meetingId'=>$webexNoticeCfg['instance'],'id'=>'fixture-transcript','hostUserId'=>$webexNoticeCfg['creator'],'vttDownloadLink'=>'https://evil.invalid/never-follow','hostEmail'=>'fixture@example.invalid']];
$webexRaw=json_encode($webexNoticeBody,JSON_THROW_ON_ERROR);
$webex256='SHA-256='.hash_hmac('sha256',$webexRaw,$webexNoticeCfg['secret']);
$webex512='SHA-512='.hash_hmac('sha512',$webexRaw,$webexNoticeCfg['secret']);
$webexLegacy=hash_hmac('sha1',$webexRaw,$webexNoticeCfg['secret']);
mt_check(webex_notice_signature($webexRaw,$webex256.', '.$webex512,null,$webexNoticeCfg)&&webex_notice_signature($webexRaw,$webex512,null,$webexNoticeCfg),'Webex modern raw-body HMAC verified');
mt_check(!webex_notice_signature($webexRaw,null,$webexLegacy,$webexNoticeCfg)&&webex_notice_signature($webexRaw,null,$webexLegacy,array_replace($webexNoticeCfg,['legacy'=>true])),'Legacy only by explicit compatibility configuration');
foreach(['',$webex256.','.$webex256,$webex256.', SHA-512='.str_repeat('0',128),'SHA-1='.$webexLegacy,'SHA-256='.str_repeat('0',64)]as$bad)mt_check(!webex_notice_signature($webexRaw,$bad,$webexLegacy,array_replace($webexNoticeCfg,['legacy'=>true])),'Malformed or invalid modern header cannot downgrade to legacy');
mt_check(!webex_notice_signature($webexRaw.' ',$webex256,null,$webexNoticeCfg)&&!webex_notice_signature(str_repeat('a',131073),$webex256,null,$webexNoticeCfg),'Tampered and oversized event rejected');
mt_check(webex_notice_project($webexRaw,$webexNoticeCfg)===['instance'=>$webexNoticeCfg['instance'],'transcript'=>'fixture-transcript'],'Only occurrence and transcript ID projected');
foreach(['id'=>'other-registration','orgId'=>'other-org','createdBy'=>'other-user','appId'=>'other-app','ownedBy'=>'org','status'=>'inactive','targetUrl'=>'https://example.invalid','resource'=>'recordings','event'=>'updated']as$k=>$v)mt_check(webex_notice_project(json_encode(array_replace($webexNoticeBody,[$k=>$v])),$webexNoticeCfg)===null,'Unrelated signed registration or event ignored');
$other=$webexNoticeBody;$other['data']['meetingId']=str_repeat('b',32).'_I_123456789';mt_check(webex_notice_project(json_encode($other),$webexNoticeCfg)===null,'Wrong exact occurrence ignored');
$other=$webexNoticeBody;$other['data']['hostUserId']='other-host';mt_check(webex_notice_project(json_encode($other),$webexNoticeCfg)===null,'Different supplied host ignored');
foreach([str_repeat('a',32),str_repeat('a',32).'_S_123','12345678901','https://fixture.webex.com/meet/fixture']as$bad){$denied=false;try{webex_notice_instance($bad);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Do not accept scheduled/series/numeric/URL identifiers as exact Webex instance');}
echo "PASS: Webex modern signature, strict no-downgrade policy, exact registration/creator and instance-only event projection.\n";


$teamsNoticeClock=1800000000;$teamsNoticeCfg=['secret'=>str_repeat('a',64),'subscription'=>'11111111-1111-1111-1111-111111111111','tenant'=>'22222222-2222-2222-2222-222222222222','organizer'=>'33333333-3333-3333-3333-333333333333','meeting'=>'fixture-meeting','expiry'=>$teamsNoticeClock+3600];
$teamsNoticePath=teams_notice_resource($teamsNoticeCfg,'fixture-transcript');
$teamsNoticeItem=['subscriptionId'=>$teamsNoticeCfg['subscription'],'tenantId'=>$teamsNoticeCfg['tenant'],'clientState'=>$teamsNoticeCfg['secret'],'subscriptionExpirationDateTime'=>gmdate('Y-m-d\TH:i:s',$teamsNoticeCfg['expiry']).'.1234567+00:00','changeType'=>'created','resource'=>$teamsNoticePath,'resourceData'=>['id'=>'fixture-transcript','@odata.type'=>'#Microsoft.Graph.callTranscript','@odata.id'=>$teamsNoticePath]];
$teamsLifecycle=array_intersect_key($teamsNoticeItem,array_flip(['subscriptionId','tenantId','clientState','subscriptionExpirationDateTime']))+['lifecycleEvent'=>'reauthorizationRequired'];
$encodeTeams=static fn(array $rows)=>json_encode(['value'=>$rows],JSON_THROW_ON_ERROR);
mt_check(teams_notice_project($encodeTeams([$teamsNoticeItem,$teamsLifecycle]),$teamsNoticeCfg)===[['kind'=>'transcript','transcript'=>'fixture-transcript'],['kind'=>'lifecycle','event'=>'reauthorizationRequired']],'Basic Graph batch projects only exact transcript identifier and lifecycle kind');
foreach(['clientState'=>'wrong','tenantId'=>'wrong','subscriptionId'=>'wrong','resource'=>'users/other/onlineMeetings','changeType'=>'updated','subscriptionExpirationDateTime'=>gmdate('c',$teamsNoticeClock+3500)]as$k=>$v)mt_check(teams_notice_project($encodeTeams([array_replace($teamsNoticeItem,[$k=>$v])]),$teamsNoticeCfg)===[],'Unrelated or unauthenticated Graph notification ignored');
foreach([array_replace($teamsNoticeItem,['encryptedContent'=>[]]),array_replace($teamsNoticeItem,['resourceData'=>$teamsNoticeItem['resourceData']+['content'=>'private']]),array_replace($teamsLifecycle,['changeType'=>'created'])]as$bad){$denied=false;try{teams_notice_project($encodeTeams([$teamsNoticeItem,$bad]),$teamsNoticeCfg);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Malformed or rich batch rejected before any receipt');}
foreach([json_encode(['value'=>[$teamsNoticeItem],'validationTokens'=>['token']]),$encodeTeams(array_fill(0,51,$teamsNoticeItem)),str_repeat('a',131073)]as$bad){$denied=false;try{teams_notice_project($bad,$teamsNoticeCfg);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Rich or oversized notification envelope rejected');}
mt_check(teams_notice_validation('opaque+token<&',(string)($teamsNoticeClock+60),$teamsNoticeClock)==='opaque+token<&','Validation challenge plain-text echo only during short setup window');
foreach([['opaque',(string)($teamsNoticeClock-1)],['opaque',(string)($teamsNoticeClock+901)],[['opaque'],(string)($teamsNoticeClock+60)],["bad\nvalue",(string)($teamsNoticeClock+60)]]as[$challenge,$until])mt_check(teams_notice_validation($challenge,$until,$teamsNoticeClock)===null,'Invalid or out-of-window validation challenge rejected');
foreach(['2026-02-30T12:00:00Z','2026-12-14T25:00:00Z','2026-12-14T12:00:00+03:00']as$bad){$denied=false;try{teams_notice_time($bad);}catch(InvalidArgumentException){$denied=true;}mt_check($denied,'Invalid or noncanonical expiry rejected');}
echo "PASS: Graph basic notifications, exact subscription/tenant/clientState and resource paths, bounded validation and lifecycle projection.\n";
