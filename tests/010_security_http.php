<?php
declare(strict_types=1);
/** End-to-end local HTTP regression. Start tests/010_security_router.php with
 * APP_ENV=testing against the same disposable DB, then run this script with
 * WK_TEST_BASE_URL and WK_TEST_DB_* variables. No external providers are called.
 */
require __DIR__.'/../app/functions.php';
require __DIR__.'/../app/integrations.php';
$database=getenv('WK_TEST_DB_NAME')?:'';$base=rtrim(getenv('WK_TEST_BASE_URL')?:'http://127.0.0.1:8092','/');
if(!preg_match('/^[a-zA-Z0-9_]+_test$/D',$database)||parse_url($base,PHP_URL_HOST)!=='127.0.0.1'){fwrite(STDERR,"Use a local 127.0.0.1 server and database ending _test.\n");exit(2);}
$CONFIG=['app_key'=>'local-test-key-not-for-production-use','base_url'=>$base,'db'=>[
    'host'=>getenv('WK_TEST_DB_HOST')?:'127.0.0.1','port'=>(int)(getenv('WK_TEST_DB_PORT')?:3307),'name'=>$database,
    'user'=>getenv('WK_TEST_DB_USER')?:'wk_test','pass'=>getenv('WK_TEST_DB_PASS')?:'','charset'=>'utf8mb4'
]];
$APP_INSTALLED=true;date_default_timezone_set('Africa/Nairobi');
$checks=0;$userId=0;$postId=0;$releaseId=0;$wfaFixtureKey='';$wpaFixtureKey='';$oldCommConfigRow=null;$commConfigCaptured=false;$email='http-security-'.bin2hex(random_bytes(6)).'@example.test';$password=bin2hex(random_bytes(16));
$cookie=tempnam(sys_get_temp_dir(),'wk-test-cookie-');
function http_check(bool $condition,string $message):void{global $checks;$checks++;if(!$condition)throw new RuntimeException($message);}
function request_local(string $path,?array $post=null,bool $cookies=true,array $requestHeaders=[]):array{
    global $base,$cookie;
    $ch=curl_init($base.$path);$headers=[];
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>12,CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers){$pair=explode(':',$line,2);if(count($pair)===2)$headers[strtolower(trim($pair[0]))]=trim($pair[1]);return strlen($line);}]);
    if($requestHeaders)curl_setopt($ch,CURLOPT_HTTPHEADER,$requestHeaders);
    if($cookies)curl_setopt_array($ch,[CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie]);
    if($post!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
    if($body===false)throw new RuntimeException('Local HTTP request failed: '.$error);
    return ['status'=>$status,'headers'=>$headers,'body'=>$body];
}
function response_csrf(array $response):string{if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$response['body'],$m))throw new RuntimeException('CSRF field was not rendered.');return $m[1];}
try{
    db()->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)')->execute(['HTTP security test',$email,password_hash($password,PASSWORD_DEFAULT)]);$userId=(int)db()->lastInsertId();
    $category=(int)db()->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
    $input=['article_groups_present'=>'1','article_groups'=>['personal-experiences'],'id'=>0,'title'=>'HTTP original '.bin2hex(random_bytes(4)),'content_html'=>'<p>PUBLIC_SNAPSHOT_MARKER</p>','category_id'=>$category,'published_at'=>date('Y-m-d\TH:i',time()-300)];
    $saved=writer_save_post($input,$userId,true);$postId=$saved['id'];$slug=writer_post_by_id($postId)['slug'];
    $input['id']=$postId;$input['draft_version']=$saved['version'];$input['title']='Private HTTP title';$input['content_html']='<p>PRIVATE_PREVIEW_MARKER</p>';$input['writer_note']='PRIVATE_PLAN_DO_NOT_RENDER';
    $saved=writer_save_post($input,$userId,false);
    $groupPath='/my-thoughts/group/personal-experiences';
    $r=request_local($groupPath);http_check($r['status']===200&&str_contains($r['body'],'Personal Experiences')&&str_contains($r['body'],'/my-thoughts/'.$slug),'Public group route links to the original article URL.');
    http_check(!str_contains($r['body'],'PRIVATE_PREVIEW_MARKER')&&!str_contains($r['body'],'Private HTTP title'),'Grouped archive uses public fields, never the working copy.');
    $r=request_local($groupPath.'?q=PUBLIC_SNAPSHOT_MARKER');http_check($r['status']===200&&str_contains($r['body'],'noindex,follow')&&str_contains($r['body'],'/my-thoughts/'.$slug),'Group search works across article text and is excluded from indexing.');
    $r=request_local($groupPath.'?q=%3Cscript%3E');http_check($r['status']===200&&!str_contains($r['body'],'value="<script>"')&&str_contains($r['body'],'value="&lt;script&gt;"'),'Group search safely escapes the retained phrase.');
    foreach(['/my-thoughts/group/unsupported',$groupPath.'?page[]=2',$groupPath.'?page=999',$groupPath.'?topic=does-not-exist',$groupPath.'?q[]=x']as$invalid){$r=request_local($invalid);http_check($r['status']===404,'Invalid group filters and page shapes fail with 404.');}
    $r=request_local($groupPath,[]);http_check($r['status']===405,'Public group routes reject writes.');
    $r=request_local('/my-thoughts/'.$slug);http_check($r['status']===200&&str_contains($r['body'],'Keep exploring')&&str_contains($r['body'],$groupPath),'Canonical articles expose their public group navigation.');
    $token=bin2hex(random_bytes(32));db()->prepare("INSERT INTO media_releases(reference,public_token,title,status,created_by) VALUES(?,?,?,'closed',?)")->execute(['HTTP-'.bin2hex(random_bytes(8)),$token,'Closed fixture',$userId]);$releaseId=(int)db()->lastInsertId();

    $r=request_local('/contribute/recent-support',null,false);$feed=json_decode($r['body'],true);http_check($r['status']===200&&isset($feed['supporters'])&&str_contains($r['headers']['cache-control']??'','no-store'),'Public support feed is read-only JSON without caching.');
    $r=request_local('/contribute/recent-support',[],false);http_check($r['status']===405,'Public support feed rejects writes.');
    $r=request_local('/write/applications',null,false);http_check($r['status']===302,'Personal application records require sign-in.');
    $r=request_local('/write/foundation-access',null,false);http_check($r['status']===302,'Foundation handoff requires sign-in.');
    $r=request_local('/ubunifu/access',[],false);http_check($r['status']===419,'Public access intake must reject missing CSRF.');
    $r=request_local('/ubunifu/access');http_check($r['status']===200&&str_contains($r['headers']['cache-control']??'','no-store')&&str_contains($r['headers']['x-robots-tag']??'','noindex'),'Access request form uses private no-store and noindex headers.');
    http_check(!str_contains($r['body'],'googletagmanager.com')&&!str_contains($r['body'],'application/ld+json'),'Private access form excludes analytics and public structured data.');
    $fixture=['csrf'=>response_csrf($r),'name'=>'Synthetic applicant','email'=>$email,'location'=>'Kenya','title'=>'Local fixture idea '.bin2hex(random_bytes(5)),'problem'=>'Private fixture problem','solution'=>'PRIVATE_INNOVATION_FIXTURE','evidence'=>'','learning'=>'Private fixture learning','privacy_ack'=>'1','website'=>''];
    $q=db()->query("SELECT setting_key FROM settings WHERE setting_key LIKE 'communication.foundation.intake.%'");$beforeKeys=$q->fetchAll(PDO::FETCH_COLUMN);$beforeMail=(int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();
    $r=request_local('/ubunifu/access',$fixture);http_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/ubunifu/access'),'Valid access request saves and redirects without an identity or token in the URL.');
    $q=db()->query("SELECT setting_key FROM settings WHERE setting_key LIKE 'communication.foundation.intake.%'");$added=array_values(array_diff($q->fetchAll(PDO::FETCH_COLUMN),$beforeKeys));http_check(count($added)===1,'Exactly one private access request was stored.');$wfaFixtureKey=$added[0];
    $q=db()->prepare('SELECT is_secret,setting_value FROM settings WHERE setting_key=?');$q->execute([$wfaFixtureKey]);$row=$q->fetch();http_check((int)$row['is_secret']===1&&!str_contains($row['setting_value'],'PRIVATE_INNOVATION_FIXTURE'),'Private innovation data is encrypted in the saved record.');
    $r=request_local('/ubunifu/access');http_check($r['status']===200&&str_contains($r['body'],'Request recorded for private review.')&&!str_contains($r['body'],'PRIVATE_INNOVATION_FIXTURE'),'Receipt reveals only the private reference and no applicant content.');
    $r=request_local('/ubunifu/access',$fixture);http_check($r['status']===302,'Exact form replay safely redirects.');
    $q=db()->query("SELECT setting_key FROM settings WHERE setting_key LIKE 'communication.foundation.intake.%'");http_check(count(array_diff($q->fetchAll(PDO::FETCH_COLUMN),$beforeKeys))===1,'Exact replay does not create a second saved record.');
    http_check((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$beforeMail,'Access intake does not create email outbox entries.');
    $r=request_local('/write/foundation-access',['id'=>substr($wfaFixtureKey,strlen('communication.foundation.intake.'))],false);http_check($r['status']===302,'Unauthenticated review POST cannot change a request.');

    $r=request_local('/write/preview/'.$postId,null,false);http_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/login'),'Unauthenticated preview must redirect to login.');
    http_check(!str_contains($r['body'],'PRIVATE_PREVIEW_MARKER'),'Anonymous preview leaked private content.');
    $r=request_local('/write/login',['email'=>$email,'password'=>$password],false);http_check($r['status']===419,'Missing CSRF token must fail before login.');
    $r=request_local('/write/login');$csrf=response_csrf($r);http_check($r['status']===200,'Login page must render.');
    $r=request_local('/write/login',['csrf'=>$csrf,'email'=>$email,'password'=>'incorrect-fixture-password']);
    $r=request_local('/write/login');$csrf=response_csrf($r);
    http_check(str_contains($r['body'],'value="'.$email.'"')&&!str_contains($r['body'],'incorrect-fixture-password'),'Rejected login retains email but never password.');
    http_check(!preg_match('/name="trust_device"[^>]*checked/',$r['body']),'Shared-device choice survives rejection.');
    $r=request_local('/write/communication?tab=content');http_check($r['status']===302,'Workspace requires sign-in.');
    $r=request_local('/write/login',['csrf'=>$csrf,'email'=>$email,'password'=>$password]);http_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/communication?tab=content'),'Valid login resumes the intended safe workspace.');
    $r=request_local('/write/applications');http_check($r['status']===403,'Ordinary writer cannot inspect personal application records.');
    $r=request_local('/write/applications',['csrf'=>$csrf,'action'=>'record_submission']);http_check($r['status']===403,'Ordinary writer cannot create private personal application records.');
    $r=request_local('/write/foundation-access');http_check($r['status']===403,'Ordinary writer cannot access owner Foundation handoff.');
    $r=request_local('/write/foundation-access',['csrf'=>$csrf,'id'=>substr($wfaFixtureKey,strlen('communication.foundation.intake.')),'version'=>'1','decision'=>'approved_for_referral','funding'=>'waiver','notes'=>'Must be denied']);http_check($r['status']===403,'Ordinary writer cannot approve a Foundation access request.');
    $q=db()->prepare('SELECT setting_value FROM settings WHERE setting_key=?');$q->execute([$wfaFixtureKey]);$current=json_decode(decrypt_secret((string)$q->fetchColumn()),true,32,JSON_THROW_ON_ERROR);http_check($current['state']==='submitted'&&$current['version']===1&&$current['review_history']===[],'Unauthorized owner actions leave the original request unchanged.');
    // Exercise the actual owner-only personal applications route with a disposable user.
    $q=db()->prepare('SELECT setting_value,is_secret FROM settings WHERE setting_key=?');$q->execute(['communication.config']);$oldCommConfigRow=$q->fetch()?:null;$commConfigCaptured=true;
    set_setting('communication.config',json_encode(['owner'=>$userId],JSON_THROW_ON_ERROR),true);
    $r=request_local('/write/applications');http_check($r['status']===200&&str_contains($r['body'],'Personal applications and outcomes')&&str_contains($r['headers']['cache-control']??'','no-store'),'Configured owner can open the private personal applications register.');
    $applicationCsrf=response_csrf($r);$beforePersonalKeys=db()->query("SELECT setting_key FROM settings WHERE setting_key LIKE 'communication.personal.application.%'")->fetchAll(PDO::FETCH_COLUMN);
    $application=['csrf'=>$applicationCsrf,'action'=>'record_submission','title'=>'HTTP fixture personal scholarship','provider'=>'Fixture university','round'=>'2027','official_source'=>'https://example.test/official-scholarships','submitted_on'=>date('Y-m-d'),'reference'=>'HTTP-APP-'.bin2hex(random_bytes(4)),'submission_evidence'=>'Disposable HTTP submission receipt fixture','requested_amount'=>'1000','requested_currency'=>'USD','personal_ack'=>'1'];
    $r=request_local('/write/applications',$application);http_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/applications'),'Owner can record an actual individual submission with evidence.');
    $q=db()->query("SELECT setting_key FROM settings WHERE setting_key LIKE 'communication.personal.application.%' ORDER BY setting_key");$personalKeys=$q->fetchAll(PDO::FETCH_COLUMN);$addedPersonal=array_values(array_diff($personalKeys,$beforePersonalKeys));http_check(count($addedPersonal)===1,'Exactly one private personal application record was created.');$wpaFixtureKey=$addedPersonal[0];
    $q=db()->prepare('SELECT is_secret,setting_value FROM settings WHERE setting_key=?');$q->execute([$wpaFixtureKey]);$personalRow=$q->fetch();http_check((int)$personalRow['is_secret']===1&&!str_contains($personalRow['setting_value'],'HTTP fixture personal scholarship'),'Personal application details are encrypted at rest.');
    $r=request_local('/write/applications');http_check($r['status']===200&&str_contains($r['body'],'HTTP fixture personal scholarship')&&str_contains($r['body'],'Submitted'),'Owner can read the saved application without publishing it.');
    $applicationCsrf=response_csrf($r);$applicationId=substr($wpaFixtureKey,strlen('communication.personal.application.'));
    $outcome=['csrf'=>$applicationCsrf,'action'=>'record_outcome','id'=>$applicationId,'version'=>'1','status'=>'shortlisted','outcome_date'=>date('Y-m-d'),'outcome_evidence'=>'Disposable HTTP shortlist evidence'];
    $r=request_local('/write/applications',$outcome);http_check($r['status']===302,'Owner can record an evidenced shortlist outcome.');
    $r=request_local('/write/applications');http_check($r['status']===200&&str_contains($r['body'],'Shortlisted'),'Shortlist outcome is visible in the private owner register.');
    if($oldCommConfigRow){$q=db()->prepare('UPDATE settings SET setting_value=?,is_secret=? WHERE setting_key=?');$q->execute([$oldCommConfigRow['setting_value'],$oldCommConfigRow['is_secret'],'communication.config']);}
    else db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.config']);


    $r=request_local('/write/preview/'.$postId);http_check($r['status']===200&&str_contains($r['body'],'PRIVATE_PREVIEW_MARKER'),'Authenticated preview must show private saved draft.');
    http_check(str_contains($r['headers']['cache-control']??'','no-store')&&str_contains($r['headers']['x-robots-tag']??'','noindex'),'Preview must be private, no-store and noindex.');
    http_check(!str_contains($r['body'],'PRIVATE_PLAN_DO_NOT_RENDER')&&!str_contains($r['body'],'googletagmanager.com')&&!str_contains($r['body'],'application/ld+json'),'Preview must exclude private planning notes, analytics and public structured data.');
    $r=request_local('/my-thoughts/'.$slug,null,false);http_check($r['status']===200&&str_contains($r['body'],'PUBLIC_SNAPSHOT_MARKER')&&!str_contains($r['body'],'PRIVATE_PREVIEW_MARKER'),'Public article must keep its approved snapshot.');
    $r=request_local('/write/edit/'.$postId);$csrf=response_csrf($r);http_check($r['status']===200&&str_contains($r['body'],'/write/preview/'.$postId),'Editor must link to the authenticated preview.');
    http_check((bool)preg_match('~assets/js/write\.js\?v=[0-9]+~',$r['body']),'Writer script must be cache-versioned.');
    $input['csrf']=$csrf;$input['draft_version']=$saved['version'];$input['autosave']='1';$input['action']='publish';$input['content_html']='<p>AUTOSAVED_PRIVATE_MARKER</p>';
    $r=request_local('/write/save',$input);$json=json_decode($r['body'],true);http_check($r['status']===200&&!empty($json['ok']),'Autosave should succeed even with stale publish button data.');
    $r=request_local('/my-thoughts/'.$slug,null,false);http_check(str_contains($r['body'],'PUBLIC_SNAPSHOT_MARKER')&&!str_contains($r['body'],'AUTOSAVED_PRIVATE_MARKER'),'Autosave action=publish must not publish.');
    $input['draft_version']=$json['version'];unset($input['autosave']);$r=request_local('/write/save',$input);http_check($r['status']===302,'Explicit publish should succeed.');
    $r=request_local('/my-thoughts/'.$slug,null,false);http_check($r['status']===200&&str_contains($r['body'],'AUTOSAVED_PRIVATE_MARKER'),'Explicit publish must use the original public URL.');
    $input['autosave']='1';$input['content_html']='<p>STALE_SHOULD_NOT_EXIST</p>';$r=request_local('/write/save',$input);$json=json_decode($r['body'],true);http_check($r['status']===409&&!empty($json['conflict']),'Late pre-publish autosave must be rejected as a conflict.');
    $r=request_local('/write/preview/'.$postId);http_check(!str_contains($r['body'],'STALE_SHOULD_NOT_EXIST'),'Late autosave must not recreate or overwrite a private draft.');
    $r=request_local('/consent/'.$token,['csrf'=>$csrf,'affirm'=>1,'signer_name'=>'Fixture','signature_text'=>'Fixture','signer_capacity'=>'self','signer_attribution'=>'anonymous','consent_photo'=>1]);http_check($r['status']===410,'Closed consent POST must be rejected.');
    $q=db()->prepare('SELECT status,signed_at FROM media_releases WHERE id=?');$q->execute([$releaseId]);$release=$q->fetch();http_check($release['status']==='closed'&&$release['signed_at']===null,'Closed consent record was mutated.');
    $r=request_local('/sitemap.xml',null,false);$xml=new DOMDocument();http_check($r['status']===200&&$xml->loadXML($r['body'],LIBXML_NONET),'Sitemap endpoint must produce well-formed XML.');
    http_check(!str_contains($r['body'],'/write/')&&!str_contains($r['body'],'/portal/')&&!str_contains($r['body'],'/consent/'),'Sitemap must exclude private routes.');
    foreach(['/startup-journeys','/founders','/founders/submit','/newsletter'] as $path){$r=request_local($path,null,false);http_check($r['status']===200,'Public shared-layout route failed: '.$path.' ('.$r['status'].')');}
    foreach(['/write','/write/journeys','/write/journeys/founders','/write/publishing','/write/connections'] as $path){$r=request_local($path);http_check($r['status']===200,'Authenticated shared-layout route failed: '.$path.' ('.$r['status'].')');}
    foreach(['/app/config.php','/storage/installed.lock','/tests/010_security_http.php','/.git/config'] as $path){$r=request_local($path,null,false);http_check($r['status']===404,'Test router exposed a private source path: '.$path);}
    $r=request_local('/write/logout');http_check($r['status']===200,'GET logout should render confirmation only.');
    $r=request_local('/write/preview/'.$postId);http_check($r['status']===200,'GET logout must not destroy the authenticated session.');
    $r=request_local('/write/logout',['csrf'=>$csrf]);http_check($r['status']===302,'CSRF-protected logout should succeed.');
    $r=request_local('/write/preview/'.$postId);http_check($r['status']===302,'Private preview must require login after logout.');
    // Verify the canonical Portal independently, through the same real router and existing account.
    $r=request_local('/portal/preview/'.$postId,null,false);
    http_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/portal/login')&&str_contains($r['headers']['cache-control']??'','no-store')&&str_contains($r['headers']['x-robots-tag']??'','noindex'),'Canonical portal enforces the same anonymous boundary.');
    $r=request_local('/write/login',null,false,['Sec-Fetch-Mode: navigate','Sec-Fetch-Dest: document']);
    http_check($r['status']===308&&str_ends_with($r['headers']['location']??'','/portal/login'),'Legacy browser bookmark migrates to the canonical Portal.');
    $r=request_local('/portal/save',['id'=>$postId],false);
    http_check(in_array($r['status'],[302,403,419],true),'Anonymous Portal mutation is denied.');
    $r=request_local('/portal/login');
    http_check($r['status']===200&&str_contains($r['body'],'/portal/login')&&str_contains($r['body'],'data-workspace-prefix="/portal"'),'Portal sign-in and browser clients use the new namespace.');
    $r=request_local('/portal/login',['csrf'=>response_csrf($r),'email'=>$email,'password'=>$password]);
    http_check($r['status']===302&&str_contains($r['headers']['location']??'','/portal'),'The same existing account signs in to Portal.');
    $r=request_local('/portal');
    http_check($r['status']===200&&str_contains($r['body'],'/portal/projects')&&str_contains($r['body'],'/portal/documents')&&!preg_match('~(?:href|action)="(?:https?://[^"]+)?/write(?:/|[?"])~',$r['body']),'Portal dashboard uses current private navigation.');
    $r=request_local('/portal/preview/'.$postId);
    http_check($r['status']===200&&str_contains($r['body'],'/portal/edit/'.$postId)&&str_contains($r['headers']['cache-control']??'','no-store'),'Existing private article record survives the namespace migration.');
    $r=request_local('/portal/edit/'.$postId);
    $portalCsrf=response_csrf($r);
    $r=request_local('/portal/logout',['csrf'=>$portalCsrf]);
    http_check($r['status']===302,'Existing CSRF-protected sign out works in Portal.');
    $r=request_local('/robots.txt',null,false);
    http_check(str_contains($r['body'],'Disallow: /portal')&&str_contains($r['body'],'Disallow: /write'),'Both private route namespaces are excluded from crawling.');
    echo "PASS: {$checks} HTTP security and shared-layout assertions\n";
}finally{
    if($wpaFixtureKey!=='')db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute([$wpaFixtureKey]);
    if($commConfigCaptured){if($oldCommConfigRow){$q=db()->prepare('UPDATE settings SET setting_value=?,is_secret=? WHERE setting_key=?');$q->execute([$oldCommConfigRow['setting_value'],$oldCommConfigRow['is_secret'],'communication.config']);}else db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.config']);}
    if($wfaFixtureKey!=='')db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute([$wfaFixtureKey]);
    if($releaseId)db()->prepare('DELETE FROM media_releases WHERE id=?')->execute([$releaseId]);
    if($postId)db()->prepare('DELETE FROM posts WHERE id=?')->execute([$postId]);
    db()->prepare('DELETE FROM login_attempts WHERE email=?')->execute([$email]);
    if($userId)db()->prepare('DELETE FROM users WHERE id=?')->execute([$userId]);
    if($cookie&&is_file($cookie))unlink($cookie);
}
