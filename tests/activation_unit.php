<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
function ac_check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function impact_sources():array{return ['ubunifu'=>'Ubunifu','afritrace'=>'AfriTrace'];}
function url(string $path=''):string{return 'https://www.example.org/'.ltrim($path,'/');}
function asset(string $path):string{return '/assets/'.$path;}
function csrf_token():string{return 'fixture-csrf';}
function csrf_field():string{return '<input type="hidden" name="csrf" value="fixture-csrf">';}
function path_only():string{return '/write/activation';}
function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function app_config(string $key,mixed $default=null):mixed{return $key==='worker_enabled'?false:$default;}
function comm_config():array{return ['owner'=>42];}
function current_user():array{return ['id'=>$GLOBALS['fixture_owner']??42];}
function require_auth():void{$GLOBALS['did_auth']=true;}
function private_response_headers():void{$GLOBALS['did_private_headers']=true;}
function journeys_method(array $methods):void{ac_check($methods===['GET','HEAD'],'Activation should be read-only.');}
function publishing_connection(string $service):?array{return $GLOBALS['oauth_connections'][$service]??null;}
function publishing_service_client(string $service):array{return $GLOBALS['oauth_clients'][$service]??['client_id'=>'','client_secret'=>''];}
function integration_hub_configured(string $name):bool{return false;}
function setting(string $key,mixed $default=null):mixed{return $default;}
function newsletter_sender():array{return ['from'=>'','name'=>'','reply_to'=>'','postal_address'=>''];}
function email_transport_ready():bool{return false;}
function impact_snapshot(string $name):array{return [];}
function google_calendar_accounts(int $owner):array{return [];}
require dirname(__DIR__).'/app/reconciliation_register.php';
function render_write(string $view,array $data):void{$GLOBALS['rendered_view']=$view;$GLOBALS['rendered_data']=$data;}
require dirname(__DIR__).'/app/activity.php';
require dirname(__DIR__).'/app/activation_centre.php';
$GLOBALS['oauth_connections']=[];$GLOBALS['oauth_clients']=[];

function fitness_client_fingerprint(array $client):string{return hash('sha256',json_encode($client,JSON_THROW_ON_ERROR));}
$syntheticClient=['client_id'=>'fixture-client','client_secret'=>'SECRET_MUST_NOT_RENDER','dedicated_project'=>true];
$syntheticConnection=['status'=>'connected','connected_by'=>42,'selected_resource'=>'PRIVATE_TARGET','metadata_json'=>'{}','scopes_json'=>'["threads_basic","threads_content_publish"]'];
ac_check(activation_connection_state($syntheticConnection,42,'threads')==='connected','Threads needs exact owner and publishing scopes.');
ac_check(activation_connection_state($syntheticConnection,9,'threads')==='other_owner','Another Writer grant cannot become owner-ready.');
$declared=$syntheticConnection;$declared['metadata_json']='{"owner_declared":true}';ac_check(activation_connection_state($declared,42,'discord')==='assisted','An owner-declared label is assisted, not verified webhook access.');
$noScope=$syntheticConnection;$noScope['scopes_json']='[]';ac_check(activation_connection_state($noScope,42,'threads')==='permissions_missing','Login alone does not authorize publishing.');
$grant=['owner'=>42,'status'=>'connected','client'=>fitness_client_fingerprint($syntheticClient),'tokens'=>['access_token'=>'SECRET_MUST_NOT_RENDER']];
ac_check(activation_activity_state(42,'google_health',$grant,$syntheticClient)==='connected','Only the same configured dedicated client is confirmed.');
$changed=$syntheticClient;$changed['client_secret']='changed';ac_check(activation_activity_state(42,'google_health',$grant,$changed)==='reconnect','Changed health clients require reconnect.');
ac_check(activation_activity_state(9,'strava',$grant,$syntheticClient)==='other_owner','Health ownership never crosses Writers.');
$withoutProject=$syntheticClient;$withoutProject['dedicated_project']=false;ac_check(activation_activity_state(42,'google_health',$grant,$withoutProject)==='reconnect','Google Health cannot share an unconfirmed project.');
$unconfirmed=$syntheticConnection;$unconfirmed['selected_resource']=null;ac_check(activation_connection_state($unconfirmed,42,'telegram')==='pending_confirmation','A saved grant without a chosen destination is never ready.');
$GLOBALS['oauth_clients']['linkedin']=['client_id'=>'fixture','client_secret'=>'fixture-secret'];
$GLOBALS['oauth_clients']['x']=['client_id'=>'fixture','client_secret'=>'fixture-secret'];
$GLOBALS['oauth_clients']['instagram']=['client_id'=>'fixture','client_secret'=>'fixture-secret'];
$GLOBALS['oauth_connections']['linkedin']=['status'=>'connected','connected_by'=>42,'selected_resource'=>'PRIVATE_MEMBER'];
$GLOBALS['oauth_connections']['x']=['status'=>'pending_confirmation','connected_by'=>42,'selected_resource'=>null];
$GLOBALS['oauth_connections']['tiktok_read']=['status'=>'connected','connected_by'=>9,'selected_resource'=>'OTHER_OWNER'];
$oauthRows=activation_oauth_rows(42);
ac_check(count($oauthRows)===count(activation_oauth_services()),'OAuth queue must retain every reviewed service.');
$oauthByService=array_column($oauthRows,null,'service');
ac_check($oauthByService['linkedin']['complete']===true&&$oauthByService['linkedin']['state']==='connected','Confirmed owner grant is complete.');
ac_check($oauthByService['x']['complete']===false&&$oauthByService['x']['state']==='pending_confirmation'&&$oauthByService['x']['configured']===true,'Returned account must be confirmed before completion.');
ac_check($oauthByService['tiktok_read']['state']==='other_owner','Another Writer connection cannot satisfy owner authorization.');
ac_check($oauthByService['facebook_profile']['configured']===false&&$oauthByService['facebook_profile']['complete']===false,'Missing app credentials remain setup work.');
ac_check(!str_contains(json_encode($oauthRows,JSON_THROW_ON_ERROR),'PRIVATE_MEMBER')&&!str_contains(json_encode($oauthRows,JSON_THROW_ON_ERROR),'OTHER_OWNER'),'OAuth queue never exposes returned provider IDs.');
$connectionRows=activation_connection_rows(['threads'=>'connected','signal'=>'assisted','google_health'=>'connected','samsung_health'=>'imported','unsafe'=>'SECRET_MUST_NOT_RENDER']);
ac_check(count($connectionRows)===10&&!str_contains(json_encode($connectionRows),'SECRET_MUST_NOT_RENDER'),'Ten exact services expose only allowlisted labels and next steps.');
$empty=activation_assess([]);
ac_check($empty[7]['issue']===209 && $empty[7]['acceptance']==='SPF verified. Delivery checks pending'
    && str_contains($empty[7]['observed'],'49756299227') && str_contains($empty[7]['observed'],'four authoritative nameservers')
    && str_contains($empty[7]['next'],'separately approved delivery test')
    && !str_contains($empty[7]['next'],'Confirm every authorized outbound sender'),
    'The recorded DNS change is distinct from ongoing monitoring and inbox delivery.');
ac_check(str_contains($empty[8]['observed'],'49748676375') && str_contains($empty[8]['observed'],'81 of 81'),
    'The later catalogue review and the original dated acceptance remain visible together.');
$releaseEvidence=activation_release_receipts();ac_check(array_keys($releaseEvidence)===[287,288,393,438,446]&&count(array_merge(...array_values($releaseEvidence)))===11,'Only independently checked dated release evidence is listed.');
$gateEvidence=array_column($empty,null,'issue');ac_check(str_contains($gateEvidence[438]['observed'],'do not establish an actual KRA sandbox call')&&str_contains($gateEvidence[446]['observed'],'not verification of every original checklist group'),'Recovered streams preserve independent provider and full-scope acceptance gates.');ac_check($gateEvidence[287]['release_receipts'][0]['state']==='Failed precondition'&&$gateEvidence[287]['release_receipts'][1]['run']===48944955924,'Historical failure and successor evidence remain distinct.');
foreach([287,288,393,438,446]as$issue)ac_check($gateEvidence[$issue]['acceptance']==='Open until independently evidenced','Release receipts never close runtime acceptance.');
ac_check(count($empty)===17&&array_column($empty,'issue')===[70,71,72,73,74,75,76,209,280,286,287,288,340,353,393,438,446],'All fifteen historical gates and both recovered acceptance streams must remain ordered and present.');
ac_check(str_contains($empty[7]['observed'],'does not inspect DNS')&&str_contains($empty[8]['observed'],'independent review')&&str_contains($empty[9]['observed'],'do not establish')&&str_contains($empty[10]['observed'],'do not certify'),'New acceptance rows distinguish recorded gaps from live evidence.');
ac_check(str_contains($empty[8]['observed'],'10 December 2026')&&str_contains($empty[8]['observed'],'80 of 80')&&str_contains($empty[8]['observed'],'future additions')&&$empty[8]['acceptance']==='Dated backlog complete; ongoing verification'&&$empty[12]['acceptance']==='Open until independently evidenced','Only the verified dated photo backlog is complete; other runtime gates remain open.');
ac_check(str_contains($empty[4]['observed'],'incomplete')&&!str_contains($empty[4]['observed'],'0 approved'),'Unknown impact must remain unavailable, not numeric zero.');
ac_check(str_contains($empty[2]['observed'],'incomplete')&&!str_contains($empty[2]['observed'],'0/3'),'Unknown merchant inventory is not zero confirmed providers.');
$secret='DO-NOT-EXPOSE-SYNTHETIC-SECRET';
$facts=['services'=>['facebook_profile'=>'connected','linkedin'=>'connected','x'=>'disconnected','tiktok_read'=>'connected',
  'unsafe_credentials'=>$secret],'finance'=>['mpesa'=>'configured_live','pesapal'=>'configured_nonlive','paypal'=>'not_configured','token'=>$secret],
 'sender'=>['from_valid'=>true,'reply_valid'=>true,'name_present'=>true,'postal_present'=>false,'transport_ready'=>true,'mail_address'=>$secret],
 'impact'=>['goblis_group'=>'approved_snapshot','ubunifu'=>'approved_snapshot','afritrace'=>'withdrawn','goblis_foundation'=>'approved_snapshot'],
 'calendars'=>['connected'=>7,'pending'=>1,'other'=>0],'delivery_worker'=>false];
$facts['jikimu']=['state'=>'accepting','checked_at'=>time(),'private_record'=>$secret];
$rows=activation_assess($facts);
$access=$rows[12];
ac_check($access['issue']===340&&str_contains($access['observed'],'locally cached public source reports accepting')&&str_contains($access['observed'],'still require verification'),'Accepting cached source cannot certify institutional activation.');
foreach(['legacy','not_accepting','unavailable','unknown']as$state){
    $check=activation_assess(['jikimu'=>['state'=>$state,'checked_at'=>time()]])[12];
    ac_check(!str_contains($check['observed'],'reports accepting access'),'Only exact accepting state may report that cached observation.');
}
foreach([time()-1900,time()+120,'bad']as$stamp){
    $check=activation_assess(['jikimu'=>['state'=>'accepting','checked_at'=>$stamp]])[12];
    ac_check(str_contains($check['observed'],'No current locally cached public status'),'Stale, future and invalid status cannot certify accepting access.');
}
ac_check(!str_contains($access['observed'],$secret),'Jikimu cache output is allowlisted and never includes private source fields.');
ac_check(str_contains($rows[0]['observed'],'saved')&&str_contains($rows[0]['observed'],'does not verify'),'Identity confirmation must not be described as WhatsApp activation.');
ac_check(str_contains($rows[1]['observed'],'2/3')&&str_contains($rows[1]['observed'],'permissions'),'Social count is a saved-connection count, not delivery proof.');
ac_check(str_contains($rows[2]['observed'],'1/3')&&str_contains($rows[2]['observed'],'settlement remains unverified'),'Live merchant credentials must not be settlement.');
ac_check(str_contains($rows[3]['observed'],'do not release subscriber mail'),'Missing sender postal address blocks delivery acceptance.');
ac_check(str_contains($rows[4]['observed'],'1/2')&&str_contains($rows[4]['observed'],'verification'),'Impact snapshot count is separate from an actual metric.');
ac_check(str_contains($rows[5]['observed'],'7 saved')&&str_contains($rows[5]['observed'],'1 awaiting'),'Calendar counts are evidence of saved connection states only.');
ac_check(!str_contains(json_encode($rows,JSON_THROW_ON_ERROR),$secret),'No credentials, mail addresses or remote IDs may enter the output.');

$activationRows=$rows;$activationOauthRows=$oauthRows;$activationObservedAt='2026-10-29T05:00:00+00:00';$activationWorker=false;$activationWorkAreas=59;
$activationStreamInventory=reconciliation_stream_inventory(reconciliation_items(),reconciliation_issue_links(),array_column($rows,'issue'));
ob_start();include dirname(__DIR__).'/views/write/activation.php';$html=(string)ob_get_clean();
ac_check(substr_count($html,'<h1')===1&&substr_count($html,'class="activation-card"')===17,'Accessible rendered workspace must have one H1 and seventeen issue cards.');
ac_check(str_contains($html,'issues/70')&&str_contains($html,'issues/76')&&str_contains($html,'/write/monthly-roundup'),'Issue and local setup links must be available.');
ac_check(!str_contains($html,$secret),'Rendered view must not show supplied secret-like fields.');
ac_check(str_contains($html,'Paused in config')&&str_contains($html,'59'),'Delivery configuration and complete preserved register remain separate.');
ac_check(str_contains($html,'Owner authorization queue')&&str_contains($html,'Confirm returned account')&&str_contains($html,'Authorize Instagram professional publishing'),'Activation renders sequential least-privilege authorization actions.');
ac_check(!str_contains($html,'PRIVATE_MEMBER')&&!str_contains($html,'OTHER_OWNER'),'Rendered authorization queue never leaks provider identifiers.');
ac_check(substr_count($html,'data-activation-release-receipts=')===5&&str_contains($html,'https://github.com/Goblis-Foundation/Waithaka-Ndegwa/actions/runs/48951280493')&&str_contains($html,'Failed precondition')&&str_contains($html,'not a current live service check'),'Render dated receipt links and historical failure without implying current activation.');
ac_check(substr_count($html,'data-activation-work-area=')===59&&substr_count($html,'data-activation-stream=')===17&&str_contains($html,'51 work areas mapped')&&str_contains($html,'8 preserved without a separate issue'),'Activation renders the complete grouped historical inventory.');
foreach(reconciliation_items()as$item)ac_check(substr_count($html,'data-activation-work-area="'.$item['id'].'"')===1&&str_contains($html,'/write/reconciliation#'.$item['id']),'Every original work area appears once and links to its register evidence.');
$validInventory=$activationStreamInventory;$activationStreamInventory=null;$activationWorkAreas=null;
ob_start();include dirname(__DIR__).'/views/write/activation.php';$unavailableHtml=(string)ob_get_clean();
ac_check(str_contains($unavailableHtml,'Work-area reconciliation is unavailable')&&!str_contains($unavailableHtml,'data-activation-work-area='),'Unavailable inventory cannot silently appear complete.');
$activationStreamInventory=$validInventory;$activationWorkAreas=59;

$GLOBALS['fixture_owner']=9;
ob_start();$handled=activation_dispatch('/write/activation');$forbidden=ob_get_clean();
ac_check($handled&&http_response_code()===403&&str_contains($forbidden,'Owner access required.')&&!isset($GLOBALS['rendered_view']),'Non-owner cannot inspect the activation centre.');
http_response_code(200);$GLOBALS['fixture_owner']=42;
ac_check(!activation_dispatch('/write/unrelated'),'Other routes remain unchanged.');
$handled=activation_dispatch('/write/activation');
ac_check($handled&&($GLOBALS['rendered_view']??'')==='activation'&&count($GLOBALS['rendered_data']['activationRows']??[])===17,'Owner can view read-only source-safe local activation status.');
ac_check(count($GLOBALS['rendered_data']['activationOauthRows']??[])===count(activation_oauth_services()),'Owner activation route includes the complete safe OAuth queue.');
ac_check(($GLOBALS['rendered_data']['activationStreamInventory']['total']??null)===59&&($GLOBALS['rendered_data']['activationStreamInventory']['mapped']??null)===51,'Actual owner route reconciles all historical work areas against acceptance streams.');
ac_check(!empty($GLOBALS['did_auth'])&&!empty($GLOBALS['did_private_headers']),'Protected route enforces authentication and private headers.');
$writeTitle='Private workspace';$content='<main id="synthetic">Fixture</main>';
$writerShellUser=['id'=>9,'name'=>'Other writer'];ob_start();include dirname(__DIR__).'/views/write/layout.php';$otherMenu=(string)ob_get_clean();
ac_check(!str_contains($otherMenu,'href="https://www.example.org/write/activation"'),'Non-owner navigation must not link to an owner-only activation route.');
ac_check(!str_contains($otherMenu,'href="https://www.example.org/write/applications"'),'Non-owner cannot discover the private application register in navigation.');
$writerShellUser=['id'=>42,'name'=>'Configured owner'];ob_start();include dirname(__DIR__).'/views/write/layout.php';$ownerMenu=(string)ob_get_clean();
ac_check(str_contains($ownerMenu,'href="https://www.example.org/write/activation"'),'Owner navigation must retain activation access.');
echo "PASS: source-aware acceptance gates, sequential OAuth authorization queue, output privacy, rendered layout, no-drop count and owner-only GET boundaries.\n";
