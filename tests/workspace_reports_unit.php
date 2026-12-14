<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/functions.php';require dirname(__DIR__).'/app/reader.php';require dirname(__DIR__).'/app/communication.php';require dirname(__DIR__).'/app/planner.php';require dirname(__DIR__).'/app/workspace_reports.php';require dirname(__DIR__).'/app/studio.php';
function wc(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function wx(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new LogicException('Expected invalid input.');}
$r=planner_routine_input(['timezone'=>'Africa/Nairobi','routine'=>"1,2,3,4,5,6,7 | 22:00 | 06:00 | Sleep | personal\n1,3 | 09:00 | 10:00 | Focus | focus"]);$rows=planner_routine_expand($r,'2026-11-04');wc(count($rows)===9,'Seven sleep blocks plus two focus blocks');wc($rows[0]['end']-$rows[0]['start']===8*3600,'Sleep crosses midnight');wc($rows[0]['recipients']===[]&&$rows[0]['reminder']===0,'Routine cannot send invitations or flood reminders');wc((new DateTimeImmutable('@'.$rows[0]['start']))->setTimezone(comm_zone('Africa/Nairobi'))->format('Y-m-d')==='2026-11-02','Week anchored to Monday');
foreach(["8 | 09:00 | 10:00 | Invalid | personal","1 | 25:00 | 06:00 | Invalid | personal","1 | 09:00 | 09:00 | Invalid | personal","1 | 09:00 | 10:00 | Invalid | execute"]as$text)wx(fn()=>planner_routine_input(['routine'=>$text]));
$structured=['timezone'=>'Africa/Nairobi','routine_complete'=>'1','routine_rows'=>[['days'=>[1,2],'start'=>'06:00','end'=>'07:00','title'=>'Wake up | prepare','kind'=>'personal']]];wc(planner_routine_input($structured)['rows'][0]['title']==='Wake up | prepare','Structured form preserves normal punctuation');wx(fn()=>planner_routine_input(array_replace($structured,['routine_complete'=>''])));wx(fn()=>planner_routine_input(array_replace($structured,['routine_rows'=>[['days'=>[],'start'=>'06:00','end'=>'07:00','title'=>'Empty days','kind'=>'personal']]])));
$d=planner_routine_input(['timezone'=>'America/New_York','routine'=>'7 | 02:30 | 03:30 | Gap | personal']);wx(fn()=>planner_routine_expand($d,'2026-03-08'));
$base=['title'=>'Place','start'=>'2026-11-02T09:00','end'=>'2026-11-02T10:00','location'=>'Nairobi','latitude'=>'-1','longitude'=>'36'];$search=planner_fields($base+['location_mode'=>'search'],'Africa/Nairobi');wc($search['latitude']===''&&str_contains(planner_maps($search),'query=Nairobi'),'Search mode ignores stale coordinates');$coord=planner_fields($base+['location_mode'=>'coordinates'],'Africa/Nairobi');wc($coord['location']===''&&str_contains(planner_maps($coord),'query=-1%2C36'),'Coordinate mode ignores stale search');wx(fn()=>planner_fields(array_replace($base,['location_mode'=>'coordinates','longitude'=>'']),'Africa/Nairobi'));
$b=['first'=>'Synthetic','last'=>'Visitor','agenda'=>'Discuss an idea'];$brief=booking_brief_initial($b);wc(booking_report_ready($brief),'Agenda-only briefing ready without AI');wc(!booking_report_ready(booking_brief_initial($b+['document'=>['name'=>'fixture.pdf']])),'Attachment blocks approval until report exists');wc(!booking_report_ready(['brief_status'=>'ready','brief_report'=>' ']),'Empty report cannot approve');wc(booking_document_upload([],false)===[],'No attachment needs no analysis consent');wx(fn()=>booking_document_upload(['error'=>UPLOAD_ERR_OK],false));
$layout=file_get_contents(dirname(__DIR__).'/views/layout.php');wc(!str_contains($layout,'document_record.php'),'No QR inserted on public pages');$booking=file_get_contents(dirname(__DIR__).'/views/booking.php');wc(!str_contains($booking,'preferred_time')&&!str_contains($booking,'preferred_date'),'Booking has no visitor-proposed time fallback');wc(str_contains($booking,'booking_document')&&str_contains($booking,'enctype="multipart/form-data"'),'Attachment form supported');
echo "PASS: weekly overnight routines, DST rejection, Maps input choice, briefing approval gate and public QR removal.\n";

wc(array_keys(booking_platforms())===['google_meet','phone','zoom','microsoft','webex','other'],'Requested platform display order');wc(booking_platform_input([])['platform']==='google_meet','Meet is default');wx(fn()=>booking_platform_input(['platform'=>'phone','platform_contact'=>'missing country code']));wx(fn()=>booking_platform_input(['platform'=>'other']));wx(fn()=>booking_platform_input(['platform'=>'signal','platform_contact'=>'@fixture']));
$fixture=['id'=>str_repeat('a',32),'type'=>'intro','agenda'=>'Synthetic','start'=>1793606400,'end'=>1793608200,'email'=>'fixture@example.invalid','first'=>'Synthetic','last'=>'Visitor'];$calendarCfg=['types'=>['intro'=>['name'=>'Intro']]];wc(isset(booking_calendar_body($fixture,$calendarCfg)['conferenceData']),'Default calendar request creates Meet');
$zoom=$fixture+['platform'=>'zoom','approved_join'=>'https://zoom.us/j/123456789'];$payload=booking_calendar_body($zoom,$calendarCfg);wc(!isset($payload['conferenceData'])&&$payload['location']===$zoom['approved_join'],'Zoom invitation uses approved link without an extra Meet');wc(!booking_platform_ready(['platform'=>'zoom'])&&booking_platform_ready($zoom),'Hosted alternatives need approved join link');
foreach(['isaac@ubunifuinstitute.com','ISAAC@GOBLISFOUNDATION.ORG']as$sender){$restricted=$fixture+['host_mailbox'=>['email'=>$sender]];$privateBody=booking_calendar_body($restricted,$calendarCfg);wc(!isset($privateBody['attendees'])&&$privateBody['visibility']==='private'&&isset($privateBody['conferenceData']),'Protected booking creates a private event without guest invitations');wc(booking_calendar_private($restricted,[]),'Protected booking policy');wc(booking_calendar_private($fixture,['selected_resource'=>$sender]),'Protected calendar destination policy');wc(booking_calendar_private($fixture,['display_name'=>'Fixture · '.$sender]),'Protected calendar account policy');}
wc(!booking_calendar_private($fixture+['host_mailbox'=>['email'=>'fixture@example.invalid']],['selected_resource'=>'fixture@example.invalid']),'Unrelated verified calendar retains its existing invitation policy');
wc(booking_calendar_private($fixture+['calendar_private'=>true],[]),'Stored private calendar policy remains sticky');
echo "PASS: requested meeting platform order, defaults, contact validation and provider-specific invitation payloads.\n";

$context=booking_ai_context(['agenda'=>'Synthetic agenda','platform'=>'phone','platform_contact'=>'+254700000000','email'=>'private@example.invalid','platform_detail'=>'Private address']);wc(!str_contains($context,'+254700000000')&&!str_contains($context,'private@example.invalid')&&!str_contains($context,'Private address'),'Separate booking contacts and arrangement details excluded from AI context');

wc(preg_match('/^[a-v0-9]{5,1024}$/D',booking_event_id($fixture))===1,'Calendar event id obeys Google base32hex contract');wc(booking_calendar_body($fixture,$calendarCfg)['id']===booking_event_id($fixture),'Creation and conflict recovery use identical deterministic ids');

wc(booking_document_provider([])==='openai','New booking forms default to the working OpenAI provider');
wc(booking_document_request_provider([])==='gemini','Legacy form consent stays with Gemini when provider snapshot is absent');
wc(booking_document_request_provider(['document_provider'=>'openai'])==='openai','New form provider snapshot is retained');
wx(fn()=>booking_document_request_provider(['document_provider'=>'unrecognised']));

wc(voice_format('audio/mp4','clip.m4a')===['m4a','audio/m4a'],'Safari audio MIME normalized for Gemini');
wx(fn()=>voice_format('text/html','clip.mp3'));wx(fn()=>voice_format('audio/mpeg','clip.html'));
$audio=voice_gemini_input('synthetic bytes','audio/webm');wc($audio[1]['type']==='audio'&&!isset($audio[1]['uri'])&&base64_decode($audio[1]['data'])==='synthetic bytes','Audio stays inline with no remote URL');
wx(fn()=>voice_gemini_input(str_repeat('x',4*1024*1024+1),'audio/webm'));wx(fn()=>voice_id('../another-user'));
wc(voice_transcription_provider([])==='gemini','Historical Gemini consent is not switched to OpenAI');wx(fn()=>voice_transcription_provider(['provider'=>'other']));wx(fn()=>voice_transcription_provider(['provider'=>['openai']]));
$voiceFixture=['version'=>2,'text'=>'','audio'=>['ext'=>'m4a']];
wx(fn()=>voice_transcription_request($voiceFixture,['version'=>2,'provider'=>'openai']));
wc(voice_transcription_request($voiceFixture,['version'=>2,'provider'=>'openai','ai_consent'=>'1'])==='openai','Explicit OpenAI selection allowed');
wx(fn()=>voice_transcription_request(array_replace($voiceFixture,['text'=>'existing']),['version'=>2,'provider'=>'openai','ai_consent'=>'1']));
wc(voice_transcription_request(array_replace($voiceFixture,['text'=>'existing']),['version'=>2,'provider'=>'gemini','ai_consent'=>'1','replace_ack'=>'1'])==='gemini','Replacement requires separate consent');
wx(fn()=>voice_transcription_request(array_replace($voiceFixture,['audio'=>['ext'=>'aac']]),['version'=>2,'provider'=>'openai','ai_consent'=>'1']));
$audioCalls=0;$audioTransport=static function($fields,$bytes,$name,$mime)use(&$audioCalls){$audioCalls++;wc($fields===['model'=>'gpt-transcribe','response_format'=>'json']&&$bytes==='synthetic audio'&&$name==='recording.m4a'&&$mime==='audio/mp4','OpenAI current model, exact bounded audio, generic filename and correct MIME only');return ['status'=>200,'data'=>['text'=>'Reviewed later.']];};
wc(voice_openai_transcribe('fixture-key','synthetic audio','m4a',$audioTransport)==='Reviewed later.'&&$audioCalls===1,'OpenAI transcript remains editable text');
wx(fn()=>voice_openai_transcribe('fixture-key','synthetic audio','aac',$audioTransport));wx(fn()=>voice_openai_transcribe('fixture-key',str_repeat('x',4*1024*1024+1),'m4a',$audioTransport));wc($audioCalls===1,'Unsupported and oversized audio rejected before transport');
$failed=false;try{voice_openai_transcribe('fixture-key','synthetic audio','m4a',static fn()=>['status'=>429,'data'=>['error'=>['type'=>'insufficient_quota','message'=>'private provider diagnostic']]]);}catch(OpenAiRequestException $e){$failed=$e->reason==='quota'&&!str_contains($e->getMessage(),'private provider diagnostic');}wc($failed,'Provider errors safely classified without diagnostic leakage or fallback');
$failed=false;try{voice_openai_transcribe('fixture-key','synthetic audio','m4a',static fn()=>['status'=>200,'data'=>['text'=>'']]);}catch(OpenAiRequestException $e){$failed=$e->reason==='empty';}wc($failed,'Empty result does not replace existing text');


$offer="v=0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\nm=application 9 UDP/DTLS/SCTP webrtc-datachannel\r\n";
$live=live_voice_payload($offer);
wc($live['session']['model']==='gpt-live-1.1'&&$live['session']['store']===false&&$live['transport']===['type'=>'webrtc','sdp'=>$offer],'Live voice uses only exact WebRTC audio offer and fixed model');
wc($live['session']['delegation']===['type'=>'client']&&$live['session']['client']['data_channel']['allowed_client_events']===['session.close']&&!isset($live['session']['tools']),'Live voice never configures tools or delegated inference');
foreach([$offer."m=video 9 UDP/TLS/RTP/SAVPF 96\r\n",$offer."m=audio 9 UDP/TLS/RTP/SAVPF 111\r\n",$offer."m=Video 9 UDP/TLS/RTP/SAVPF 96\r\n","v=0\nm=audio 9 UDP/TLS/RTP/SAVPF 111\n",$offer.str_repeat('x',49152),"not SDP",$offer."\0"]as$bad)wx(fn()=>live_voice_sdp($bad));
wx(fn()=>live_voice_id('../forged'));
$priorEnabled=getenv('WAITHAKA_OPENAI_LIVE_ENABLED');$priorLiveKey=getenv('WAITHAKA_OPENAI_LIVE_API_KEY');
try{putenv('WAITHAKA_OPENAI_LIVE_ENABLED');putenv('WAITHAKA_OPENAI_LIVE_API_KEY=fixture');wc(!live_voice_enabled(),'Dedicated credential does not enable live sessions by itself');putenv('WAITHAKA_OPENAI_LIVE_ENABLED=1');putenv('WAITHAKA_OPENAI_LIVE_API_KEY');wc(!live_voice_enabled(),'Explicit flag does not substitute for a credential');}
finally{foreach(['WAITHAKA_OPENAI_LIVE_ENABLED'=>$priorEnabled,'WAITHAKA_OPENAI_LIVE_API_KEY'=>$priorLiveKey]as$key=>$value)putenv($value===false?$key:$key.'='.$value);}


wc(live_voice_provider([])==='openai'&&live_voice_provider(['provider'=>'gemini'])==='gemini','Historical consent remains OpenAI; Gemini requires explicit selection');
foreach(['other',['gemini'],'',null]as$bad){if($bad!==null)wx(fn()=>live_voice_provider(['provider'=>$bad]));}
$tokenAt=strtotime('2026-12-14T09:00:00Z');$tokenPayload=live_gemini_token_payload($tokenAt);$setup=$tokenPayload['bidiGenerateContentSetup'];
wc($tokenPayload['uses']===1&&$tokenPayload['expireTime']==='2026-12-14T09:05:00Z'&&$tokenPayload['newSessionExpireTime']==='2026-12-14T09:01:00Z'&&!isset($tokenPayload['fieldMask']),'Single-use short token locks the entire initial setup');
wc($setup['model']==='models/gemini-4-live'&&$setup['generationConfig']['responseModalities']===['AUDIO']&&$setup['generationConfig']['maxOutputTokens']===2048&&$setup['tools']===[]&&!isset($setup['sessionResumption'],$setup['historyConfig']),'No tools, session resumption or historical context supplied');
wc(str_contains(json_encode($setup),'"inputAudioTranscription":{}')&&str_contains(json_encode($setup),'"outputAudioTranscription":{}'),'Wire JSON enables both audio transcriptions as objects');
wc(live_gemini_token_value('auth_tokens/'.str_repeat('a',32))==='auth_tokens/'.str_repeat('a',32),'Accept only a restricted provider token shape');
foreach(['ordinary-api-key','https://example.invalid','auth_tokens/../token','auth_tokens/'.str_repeat('x',2049)]as$bad){$rejected=false;try{live_gemini_token_value($bad);}catch(LiveVoiceException){$rejected=true;}wc($rejected,'Reject a malformed or unrestricted Gemini credential');}
$priorGeminiFlag=getenv('WAITHAKA_GEMINI_LIVE_ENABLED');$priorGeminiKey=getenv('WAITHAKA_GEMINI_LIVE_API_KEY');
try{putenv('WAITHAKA_GEMINI_LIVE_ENABLED');putenv('WAITHAKA_GEMINI_LIVE_API_KEY=fixture-gemini');wc(!live_gemini_enabled(),'Gemini credential alone cannot enable Live');putenv('WAITHAKA_GEMINI_LIVE_ENABLED=1');putenv('WAITHAKA_GEMINI_LIVE_API_KEY');wc(!live_gemini_enabled(),'Gemini flag alone cannot enable Live');}
finally{foreach(['WAITHAKA_GEMINI_LIVE_ENABLED'=>$priorGeminiFlag,'WAITHAKA_GEMINI_LIVE_API_KEY'=>$priorGeminiKey]as$key=>$value)putenv($value===false?$key:$key.'='.$value);}


$camOld=[];foreach(['WAITHAKA_GEMINI_LIVE_ENABLED','WAITHAKA_GEMINI_LIVE_API_KEY','WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED']as$key)$camOld[$key]=getenv($key);
try{
 putenv('WAITHAKA_GEMINI_LIVE_ENABLED=1');putenv('WAITHAKA_GEMINI_LIVE_API_KEY=fixture-camera');putenv('WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED');
 wc(!live_gemini_camera_enabled()&&live_voice_camera_request('gemini',[])===false,'Camera is off by default even with a configured Gemini Live connection');
 wx(fn()=>live_voice_camera_request('gemini',['camera_consent'=>'1']));
 putenv('WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED=1');
 wc(live_gemini_camera_enabled()&&live_voice_camera_request('gemini',['camera_consent'=>'1']),'Explicitly enabled Gemini camera mode requires consent');
 wx(fn()=>live_voice_camera_request('openai',['camera_consent'=>'1']));
 wx(fn()=>live_voice_camera_request('gemini',['camera_consent'=>['1']]));
 wc(!live_voice_camera_request('gemini',['camera_consent'=>'0']),'Audio-only selection stays audio-only');
 $audioSetup=live_gemini_token_payload($tokenAt,false)['bidiGenerateContentSetup'];
 $visualSetup=live_gemini_token_payload($tokenAt,true)['bidiGenerateContentSetup'];
 wc(str_contains($audioSetup['systemInstruction']['parts'][0]['text'],'audio only')&&str_contains($visualSetup['systemInstruction']['parts'][0]['text'],'sampled camera views'),'Camera permission changes only the approved conversation context');
 wc($visualSetup['tools']===[]&&!isset($visualSetup['sessionResumption']),'Camera mode adds no tools or persistent session resumption');
}finally{foreach($camOld as$key=>$value)putenv($value===false?$key:$key.'='.$value);}


$visionJpeg='/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA4KCw0LCQ4NDA0QDw4RFiQXFhQUFiwgIRokNC43NjMuMjI6QVNGOj1OPjIySGJJTlZYXV5dOEVmbWVabFNbXVn/2wBDAQ8QEBYTFioXFypZOzI7WVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVn/wAARCAACAAIDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAgP/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCAAUB//9k=';
$visionBytes=live_vision_image($visionJpeg);wc(base64_encode($visionBytes)===$visionJpeg,'Exact bounded JPEG snapshot retained only in request');
foreach(['https://example.invalid/photo.jpg','not base64',base64_encode('not an image'),str_repeat('A',46004),$visionJpeg."\n"]as$bad)wx(fn()=>live_vision_image($bad));
$wideJpeg='/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA4KCw0LCQ4NDA0QDw4RFiQXFhQUFiwgIRokNC43NjMuMjI6QVNGOj1OPjIySGJJTlZYXV5dOEVmbWVabFNbXVn/2wBDAQ8QEBYTFioXFypZOzI7WVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVn/wAARCAACAeEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFgEBAQEAAAAAAAAAAAAAAAAAAAID/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AgAGiAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAH//Z';
wx(fn()=>live_vision_image($wideJpeg));wx(fn()=>live_vision_question(str_repeat('a',801)));wx(fn()=>live_vision_question(''));
$visionBody=live_vision_body('fixture-model','What is visible?',$visionBytes);
wc($visionBody['store']===false&&$visionBody['input'][0]['content']===[['type'=>'input_text','text'=>'What is visible?'],['type'=>'input_image','image_url'=>'data:image/jpeg;base64,'.$visionJpeg,'detail'=>'high']]&&!isset($visionBody['tools']),'Vision request contains only exact question and selected image, without tools or history');
wc(live_voice_payload($offer,true)['session']['client']['data_channel']['allowed_client_events']===['session.close','session.commentary.append']&&live_voice_payload($offer)['session']['client']['data_channel']['allowed_client_events']===['session.close'],'Only opted-in OpenAI visual sessions permit reviewed spoken commentary');
wc(!live_vision_request('openai',[]),'Previous voice consent does not authorize visual assistance');
wx(fn()=>live_vision_request('gemini',['vision_consent'=>'1']));wx(fn()=>live_vision_request('openai',['vision_consent'=>['1']]));

$stale=false;try{voice_revision(['version'=>2],['version'=>1]);}catch(RuntimeException){$stale=true;}wc($stale,'Stale transcripts cannot overwrite newer edits');
$html=workspace_rich_text("# Heading\n\n**Important** and *careful*\n\n- First\n- Second\n\n1. Next\n\n> Quoted\n<script>alert(1)</script>");
wc(str_contains($html,'<h2>Heading</h2>')&&str_contains($html,'<strong>Important</strong>')&&str_contains($html,'<ul><li>First</li>')&&str_contains($html,'<ol><li>Next</li>'),'Notes formatting keeps semantic headings emphasis and lists');
wc(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'Raw note HTML is always escaped');
echo "PASS: private voice format bounds, inline AI payload, ownership identifiers, versions and escaped formatting.\n";

wc(!str_contains($booking,'document_consent')&&!str_contains($booking,'document_provider')&&!str_contains($booking,'sent to OpenAI'),'Internal AI workflow is absent from public booking form');
$manual=booking_brief_initial($b+['document'=>['name'=>'fixture.pdf','ai_consent'=>false]]);
wc($manual['brief_status']==='needs review'&&!booking_report_ready($manual),'Private attachments without AI authorisation require host review and never queue automatically');
$prior=booking_brief_initial($b+['document'=>['name'=>'fixture.pdf','ai_consent'=>true]]);
wc($prior['brief_status']==='pending','Existing explicitly consented attachments retain their processing path');
wc(wise_giving_iban('DE89370400440532013000'),'IBAN checksum valid');
wc(!wise_giving_iban('DE89370400440532013001'),'IBAN typo rejected');
wx(fn()=>wise_giving_validate('USD',['enabled'=>1,'holder'=>'Fixture','bank'=>'Fixture','routing'=>'000000000','account'=>'12345678','account_type'=>'checking','bank_address'=>'Fixture address']));
$gb=wise_giving_validate('GBP',['enabled'=>1,'holder'=>'Fixture','bank'=>'Fixture','sort_code'=>'12-34-56','account'=>'12345678','bank_address'=>'Fixture bank address']);
wc($gb['sort_code']==='123456','UK sort code preserves all digits');
wx(fn()=>wise_giving_validate('GBP',['enabled'=>1,'holder'=>'Fixture','bank'=>'Fixture','sort_code'=>'123456','account'=>'1234567']));
wc(!wise_giving_validate('EUR',[])['enabled'],'Unconfigured currencies stay disabled');
echo "PASS: private briefing controls, attachment review gate and Wise receiving validation.\n";

$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);$pub=openssl_pkey_get_details($key)['key'];$raw='{"fixture":"signed"}';openssl_sign($raw,$sig,$key,OPENSSL_ALGO_SHA256);
wc(wise_api_signature($raw,base64_encode($sig),$pub),'Valid Wise-style RSA signature accepted');
wc(!wise_api_signature($raw.' ',base64_encode($sig),$pub),'Tampered event rejected');
wc(!wise_api_signature($raw,'invalid-base64!',$pub),'Malformed signature rejected');
$cfg=['profile'=>'123','subscription'=>'fixture-sub'];$event=['schema_version'=>'4.0.0','subscription_id'=>'fixture-sub','event_type'=>'balances#update','data'=>['resource'=>['profile_id'=>123],'currency'=>'EUR','amount'=>10,'transaction_type'=>'credit']];
wc(wise_api_webhook_data($event,$cfg,true)['status']==='test only','Test notifications never acknowledge contributions');
wc(wise_api_webhook_data($event,$cfg,false)['status']==='awaiting reconciliation','Signed credits still need contribution reconciliation');
wx(fn()=>wise_api_webhook_data($event,array_replace($cfg,['profile'=>'456']),false));
wx(fn()=>wise_api_webhook_data($event,array_replace($cfg,['subscription'=>'other']),false));
wx(fn()=>wise_api_request([],'POST','/transfers',[]));
wc(openssl_pkey_get_public(wise_api_public_key('production'))!==false&&openssl_pkey_get_public(wise_api_public_key('sandbox'))!==false,'Pinned Wise environment keys are valid');
echo "PASS: Wise webhook signatures, profile binding, test isolation and money-movement operation rejection.\n";

wc(visitor_statistics_number(['rows'=>[['metricValues'=>[['value'=>'0']]]]])===0,'An explicitly measured zero remains zero');
wc(visitor_statistics_number([])===null,'Missing analytics does not fabricate zero');
$thresholded=['rows'=>[['metricValues'=>[['value'=>'7']]]],'metadata'=>['subjectToThresholding'=>true]];
wc(visitor_statistics_number($thresholded)===null,'Thresholded aggregate withheld');
$streams=[['name'=>'properties/123/dataStreams/456','webStreamData'=>['measurementId'=>'G-FIXTURE','defaultUri'=>'https://www.example.invalid']]];
wc(visitor_statistics_binding($streams,'G-FIXTURE','www.example.invalid')['id']==='456','Footer binds to exact deployed tag and host');
$threw=false;try{visitor_statistics_binding($streams,'G-FIXTURE','different.example.invalid');}catch(RuntimeException){$threw=true;}wc($threw,'Wrong website stream rejected');
echo "PASS: footer aggregate binding and missing/thresholded data handling.\n";

$ke=booking_platform_input(['platform'=>'phone','phone_code'=>'+254','phone'=>'0712 345 678','country'=>'Kenya','city'=>'Nairobi']);
wc($ke['phone']==='+254712345678'&&$ke['platform_contact']===$ke['phone'],'One Phone / WhatsApp method uses normalised Kenyan contact');
wc($ke['country']==='Kenya'&&$ke['city']==='Nairobi','Country and city saved in private booking');
$global=booking_contact_input(['phone_code'=>'+254','phone'=>'+442079460123','country'=>'United Kingdom','city'=>'London']);
wc($global['phone']==='+442079460123','Full international phone overrides default calling code');
wc(booking_contact_input([])['country']==='Kenya'&&booking_contact_input([])['phone_code']==='+254','Kenyan defaults');
wx(fn()=>booking_platform_input(['platform'=>'phone']));wx(fn()=>booking_contact_input(['phone_code'=>'+0','phone'=>'712345678']));
wc(booking_method_text(['platform'=>'whatsapp','platform_contact'=>'+254712345678'])==='WhatsApp · contact: +254712345678','Historical WhatsApp bookings keep their original method');
echo "PASS: unified Phone / WhatsApp, Kenya defaults, international contact parsing and legacy method display.\n";

$providerFields=integration_hub_values('paypal',['client_id'=>'fixture-id','secret'=>'fixture-secret','environment'=>'sandbox','mpesa_shortcode'=>'unexpected']);
wc(array_keys($providerFields)===['paypal.client_id','paypal.secret','paypal.environment'],'Focused connection setup cannot alter another provider');
wc(integration_hub_values('paypal',['client_id'=>'','secret'=>'','environment'=>'sandbox'])===['paypal.environment'=>['value'=>'sandbox','secret'=>false]],'Blank credentials retain saved secrets');
wx(fn()=>integration_hub_values('paypal',['environment'=>'invalid']));
wx(fn()=>integration_hub_values('unknown',[]));
wx(fn()=>integration_hub_values('openai',['api_key'=>"fixture".chr(10)."secret"]));
echo "PASS: provider-scoped integration settings and retained secrets.\n";

foreach(['EUR','USD','GBP']as$currency)wc(isset(wise_giving_fields($currency)['bank_address']),'Every Wise currency includes bank address');
wc(str_contains(file_get_contents(dirname(__DIR__).'/views/write/wise_accounts.php'),'Bank address exactly as shown in Wise'),'Bank address uses a multiline area with source guidance');
echo "PASS: EUR SEPA, USD ACH and GBP UK bank address fields.\n";

$gbIban=wise_giving_validate('GBP',['enabled'=>1,'holder'=>'Fixture','bank'=>'Fixture bank','bank_address'=>'Fixture bank address','sort_code'=>'123456','account'=>'98765432','iban'=>'GB82 WEST 1234 5698 7654 32','bic'=>'NWBKGB2L']);
wc($gbIban['iban']==='GB82WEST12345698765432'&&$gbIban['account']==='98765432','UK supports account number and IBAN together');
wx(fn()=>wise_giving_validate('GBP',array_replace($gbIban,['iban'=>'GB82WEST12345698765433'])));
echo "PASS: UK local account details and optional international IBAN checksum.\n";

$oldWise=['version'=>3,'accounts'=>['USD'=>['currency'=>'USD','enabled'=>false,'holder'=>'Retain existing USD']]];
$newWise=wise_giving_account_update($oldWise,'EUR',['currency'=>'EUR','enabled'=>false,'holder'=>'New EUR'],3,1);
wc($newWise['accounts']['USD']===$oldWise['accounts']['USD']&&$newWise['accounts']['EUR']['holder']==='New EUR','Saving one currency preserves other receiving accounts');
wc($newWise['version']===4&&isset($newWise['account_saved']['EUR']),'Currency save records its own save timestamp');
$staleCurrency=false;try{wise_giving_account_update($oldWise,'EUR',['currency'=>'EUR'],2,1);}catch(RuntimeException){$staleCurrency=true;}wc($staleCurrency,'Stale account changes cannot overwrite current details');
echo "PASS: independent Wise currency saves, retained accounts and optimistic version checks.\n";

wc(wise_api_setup_test(['event_type'=>'transfers#state-change','schema_version'=>'2.0.0'],true),'Signed Wise setup test may establish reachability before subscription exists');
wc(!wise_api_setup_test(['event_type'=>'balances#update','schema_version'=>'4.0.0'],false),'Live events cannot bypass configured profile and subscription checks');
wc(!wise_api_setup_test([],true),'Malformed test data rejected');
echo "PASS: Wise setup-only test classification preserves strict live event validation.\n";

$deposit=array_replace($event,['event_type'=>'balances#credit','schema_version'=>'2.0.0']);wc(wise_api_webhook_data($deposit,$cfg,false)['event']==='balances#credit','Personal Wise deposit events supported without settlement');

wc(wise_giving_link('https://wise.com/pay/business/fixture')==='https://wise.com/pay/business/fixture','Permanent Wise business link accepted');
wc(wise_giving_link('https://wise.com/pay/me/fixture')==='https://wise.com/pay/me/fixture','Personal Wisetag link accepted');
foreach(['https://wise.com.evil.invalid/pay/me/a','https://evil.invalid/pay/me/a','javascript:alert(1)','https://wise.com/pay/me/a?token=secret','https://user@wise.com/pay/me/a']as$bad)wx(fn()=>wise_giving_link($bad));
echo "PASS: hosted Wise receiving links reject foreign hosts, credentials and query parameters.\n";


// Native reviewed meeting exports are editable packages, not renamed CSV/HTML.
// No provider, network, mail or external application operation.
$meetingNote=['title'=>'Reviewed & <literal> meeting','date'=>'2026-12-11','entity'=>'ubunifu-institute'];
$longDiscussion=str_repeat("Paragraph α — source discussion.\n",100);
$meetingRecord=['revision'=>3,'summary'=>'Summary with café, 日本語 and literal _x0041_.','discussion'=>$longDiscussion,'decisions'=>'Review the plan.','questions'=>'What remains?','actions'=>[
 ['title'=>'=HYPERLINK("https://example.invalid")','classification'=>'proposed','owner'=>'','due'=>'','evidence'=>''],
 ['title'=>'Review <document> & plan','classification'=>'agreed','owner'=>'Isaac','due'=>'2026-12-15','evidence'=>'Confirmed & reviewed.'],
],'slides'=>[
 ['title'=>'Executive <review>','points'=>['First reviewed point','Use café and 日本語','Literal _x0041_']],
 ['title'=>'Next steps','points'=>["Two lines\nof a reviewed point",str_repeat('Long point ',21)]],
]];
function office_fixture_read(string $bytes,string $format,callable $inspect):array {
 $path=tempnam(sys_get_temp_dir(),'reviewed-office-');if($path===false)throw new RuntimeException('Cannot create fixture.');
 try{
  wc(file_put_contents($path,$bytes)===strlen($bytes),'Write bounded synthetic fixture');
  $z=new ZipArchive();wc($z->open($path,ZipArchive::RDONLY)===true,'Native Office output is a ZIP package');
  try{
   for($i=0;$i<$z->numFiles;$i++){
    $name=$z->getNameIndex($i);$data=$z->getFromIndex($i);
    wc(is_string($name)&&is_string($data)&&!str_contains($name,'..')&&!str_contains($name,'\\')&&!preg_match('/vbaProject|embeddings|activeX/i',$name),'No unsafe package part');
    $dom=new DOMDocument();wc($dom->loadXML($data,LIBXML_NONET)&&$dom->doctype===null,'Every emitted package part is well-formed inert XML');
    if(str_ends_with($name,'.rels')){
     foreach($dom->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/relationships','Relationship')as$rel){
      wc($rel->getAttribute('TargetMode')!=='External'&&!preg_match('~^[a-z]+:~i',$rel->getAttribute('Target')),'All package relationships are internal');
     }
    }
   }
   $inspect($z);
  }finally{$z->close();}
  return planner_office_extract($path,$format);
 }finally{unlink($path);}
}
$xlsx=meeting_output($meetingNote,$meetingRecord,'xlsx');wc($xlsx['download']&&$xlsx['name']==='waithaka-ndegwa-meeting-actions.xlsx'&&str_contains($xlsx['mime'],'spreadsheetml.sheet'),'Native workbook MIME and attachment name');
$workbook=office_fixture_read($xlsx['bytes'],'xlsx',function(ZipArchive $z){
 $sheet=$z->getFromName('xl/worksheets/sheet1.xml');wc(str_contains($sheet,'<pane ySplit="1"')&&str_contains($sheet,'<autoFilter ref="A1:F3"')&&!str_contains($sheet,'<f>'),'Workbook has frozen headings, filtering and no formulas');
 wc(str_contains($sheet,'t="inlineStr"'),'Text cells are explicitly literal');
 wc(str_contains($sheet,'Waithaka Ndegwa')&&str_contains($sheet,'www.waithakandegwa.com'),'Workbook print headers preserve current brand');
});
wc(array_column($workbook['sheets'],'name')===['Actions','Meeting'],'Action and meeting overview sheets preserve order');
$actionRows=$workbook['sheets'][0]['rows'];wc($actionRows[1]['values']['B']===$meetingRecord['actions'][0]['title']&&$actionRows[1]['metadata']['B']['type']==='inlineStr'&&!isset($actionRows[1]['metadata']['B']['formula']),'Formula-shaped action title remains inert');
wc($actionRows[2]['values']['E']==='2026-12-15'&&$actionRows[2]['values']['F']==='Confirmed & reviewed.','Dates and reviewed source excerpts remain literal');
$overview=$workbook['sheets'][1]['rows'];$joined='';foreach($overview as$row)if(str_starts_with($row['values']['A'],'Discussion'))$joined.=$row['values']['B'];
wc($joined===$longDiscussion,'Long summary passages split without loss');
wc(in_array('Waithaka Ndegwa | www.waithakandegwa.com',array_column(array_column($overview,'values'),'B'),true),'Workbook carries explicit current brand');
wc(meeting_office_text('_x0041_',true)==='_x005F_x0041_'&&meeting_office_text('_x0041_')==='_x0041_','Literal Excel escape syntax is preserved without changing slide text');
$pptx=meeting_output($meetingNote,$meetingRecord,'pptx');wc($pptx['download']&&$pptx['name']==='waithaka-ndegwa-meeting-presentation.pptx'&&str_contains($pptx['mime'],'presentationml.presentation'),'Native deck MIME and attachment name');
$deck=office_fixture_read($pptx['bytes'],'pptx',function(ZipArchive $z){
 wc($z->locateName('ppt/slideMasters/slideMaster1.xml')!==false&&$z->locateName('ppt/slideLayouts/slideLayout1.xml')!==false&&$z->locateName('ppt/theme/theme1.xml')!==false,'Presentation contains master, layout and theme');
 $presentation=$z->getFromName('ppt/presentation.xml');wc(str_contains($presentation,'cx="12192000" cy="6858000"'),'Widescreen presentation dimensions');
});
wc(json_decode($deck['sources']['S1:P2'],true)==='Executive <review>'&&json_decode($deck['sources']['S2:P2'],true)==='Next steps','Editable slide text and order round-trip');
wc(str_contains($deck['text'],'日本語')&&str_contains($deck['text'],'Literal _x0041_')&&str_contains($deck['text'],'Ubunifu Institute'),'Unicode and entity context retained');
wc(in_array("Two lines\nof a reviewed point",array_map(static fn($s)=>json_decode($s,true),$deck['sources']),true),'Reviewed multi-line presentation text preserved');
wx(fn()=>meeting_pptx($meetingNote,array_replace($meetingRecord,['slides'=>[]])));
wx(fn()=>meeting_office_text("bad\x01value",true));
echo "PASS: native editable XLSX/PPTX package integrity, inert literal text, internal relationships, Unicode and native extraction round-trip.\n";
