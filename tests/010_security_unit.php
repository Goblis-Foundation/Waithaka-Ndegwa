<?php
declare(strict_types=1);
require __DIR__.'/../app/functions.php';
require __DIR__.'/../app/integrations.php';
$CONFIG=['app_key'=>'unit-tests-only','base_url'=>'https://www.example.test','allowed_hosts'=>['waithakandegwa.com','www.waithakandegwa.com','waithakandegwa.co.ke','www.waithakandegwa.co.ke']];
$APP_INSTALLED=false;
date_default_timezone_set('Africa/Nairobi');
$checks=0;
function check(bool $condition,string $message): void { global $checks; $checks++; if(!$condition)throw new RuntimeException($message); }
function rejects(callable $call,string $message): void { try{$call();}catch(PaymentValidationException|InvalidArgumentException $e){check(true,$message);return;}check(false,$message); }

check(!csrf_matches(null,''),'Missing session and request token must fail.');
check(!csrf_matches('',''),'Two empty tokens must fail.');
check(!csrf_matches(str_repeat('a',64),[]),'Array CSRF token must fail.');
check(!csrf_matches(str_repeat('a',64),str_repeat('b',64)),'Wrong CSRF token must fail.');
check(csrf_matches(str_repeat('a',64),str_repeat('a',64)),'Valid CSRF token must pass.');
$_SESSION=[];check(strlen(csrf_token())===64,'Generated token must be full length.');
$originalUri=$_SERVER['REQUEST_URI']??null;
foreach(['/portal'=>'/write','/portal/projects?id=abc'=>'/write/projects?id=abc','/portals'=>'/portals','/portalx/ai'=>'/portalx/ai']as$a=>$b)check(wn_portal_internal_uri($a)===$b,'Exact internal portal dispatch: '.$a);
$_SERVER['REQUEST_URI']='/portal/documents?id='.str_repeat('a',32);
check(path_only()==='/write/documents'&&url('/write/projects')===base_url().'/portal/projects','Portal uses the original protected handler and canonical links.');
check(writer_login_destination($_SERVER['REQUEST_URI'])==='/write/documents?id='.str_repeat('a',32),'Portal login preserves validated record selectors.');
check(writer_login_destination('/portal/documents?token=secret')==='/write/documents','Portal login strips arbitrary private parameters.');
check(url('/write/connections/callback/tiktok_business/')===base_url().'/write/connections/callback/tiktok_business/','Registered OAuth callback remains exact.');
check(url('/write/activity/callback/google_health')===base_url().'/write/activity/callback/google_health','Activity OAuth callback remains exact.');
check(wn_portal_href('/writing/example')==='/writing/example'&&wn_portal_href('https://outside.example/write/projects')==='https://outside.example/write/projects','Public writing and external URLs are not changed.');
check(wn_portal_href('/write/opportunities/delivery?token=old')==='/portal/desk/reviews','Retired opportunity shortcut resolves without forwarding a token.');
$markup='<a href="/write/projects?id=abc&amp;x=1">Original /write</a><form action="/write/save"><button formaction="/write/new">Save</button></form><div data-url="/write/notes"></div><script>const x="/write/save";</script><textarea>/write/save</textarea><a href="https://outside.example/write/projects">External</a>';
$converted=wn_portal_html($markup);
check(str_contains($converted,'href="/portal/projects?id=abc&amp;x=1"')&&str_contains($converted,'action="/portal/save"')&&str_contains($converted,'formaction="/portal/new"')&&str_contains($converted,'data-url="/portal/notes"'),'Portal rewrites actual local link/form/data URLs.');
check(str_contains($converted,'Original /write')&&str_contains($converted,'<script>const x="/write/save";</script>')&&str_contains($converted,'<textarea>/write/save</textarea>')&&str_contains($converted,'https://outside.example/write/projects')&&wn_portal_html($converted)===$converted,'Raw content, external links and idempotence are preserved.');
check(wn_portal_legacy_location('/write/projects?id=abc','GET','navigate','document')==='/portal/projects?id=abc','Old browser bookmarks migrate in the same origin.');
foreach([['/write/save','POST','navigate','document'],['/write/passkey','GET','cors','empty'],['/write/connections/callback/google_calendar?code=secret','GET','navigate','document'],['/write/activity/callback/strava','GET','navigate','document'],['/write/../logout','GET','navigate','document'],['//evil.example/write','GET','navigate','document']]as$args)check(wn_portal_legacy_location(...$args)===null,'No redirect of callbacks, action requests or malformed paths.');
if($originalUri===null)unset($_SERVER['REQUEST_URI']);else $_SERVER['REQUEST_URI']=$originalUri;

$payloads=[
    '<div><img src="https://example.test/a.jpg" onerror="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)">link</a></div>',
    '<section><span><a href="java&#x09;script:alert(1)">nested</a></span></section>',
    '<div><svg><foreignObject><img src=x onerror=alert(1)></foreignObject></svg><math><mtext><script>bad</script></mtext></math></div>',
    '<div id="wk-root"><p onclick="alert(1)" style="background:url(javascript:bad)">Words</p></div>',
    '</div></body><img src="data:image/svg+xml,bad" onload="alert(1)"><iframe srcdoc="bad"></iframe>',
    '<a href="//evil.test">protocol-relative</a><a href="/\\evil.test">backslash</a><img src="/assets/uploads/../../app/config.php">',
    '<noscript><p title="</noscript><img src=x onerror=alert(1)>">x</p>',
];
foreach($payloads as $payload){
    $clean=sanitize_html($payload);
    check(!preg_match('/<(?:script|svg|math|iframe|object|embed)\b|\son[a-z]+\s*=|\sstyle\s*=|javascript:|srcdoc\s*=/i',$clean),'Nested unsafe HTML survived: '.$clean);
    check(sanitize_html($clean)===$clean,'Sanitizer output must be stable after reparsing.');
}
$clean=sanitize_html('<section><p>Keep <strong>bold</strong> and <a href="https://example.test/?x=1&amp;y=2" target="_blank">a link</a>.</p></section>');
check(str_contains($clean,'<strong>bold</strong>')&&str_contains($clean,'noopener noreferrer'),'Useful article formatting should survive.');
check(!safe_content_url('https://example.test@evil.test/image.jpg',true),'Credentials in URLs must be rejected.');
check(!safe_content_url("java\nscript:alert(1)"),'Control characters in URLs must be rejected.');

$xml=sitemap_xml([['loc'=>'https://example.test/a?x=1&y=2','lastmod'=>'2026-10-21T12:00:00+03:00']]);
$dom=new DOMDocument();check($dom->loadXML($xml,LIBXML_NONET),'Sitemap must parse as XML.');
check($dom->getElementsByTagName('loc')->item(0)->textContent==='https://example.test/a?x=1&y=2','Sitemap URL escaping should round trip.');
check(!str_contains($xml,'\\n'),'Sitemap declaration must not contain literal backslash-n.');

check(media_release_can_sign(['status'=>'sent','signed_at'=>null,'expires_at'=>null]),'Open sent consent can be signed.');
foreach(['closed','draft','signed','withdrawal_requested'] as $status)check(!media_release_can_sign(['status'=>$status]),'Non-open consent cannot be signed.');
check(!media_release_can_sign(['status'=>'sent','expires_at'=>'2020-01-01 00:00:00']),'Expired consent cannot be signed.');

check(payment_minor_units('10.10')===1010,'Money must use decimal minor units.');
check(payment_decimal('10')==='10.00','Money formatting should preserve cents.');
check(!payment_equal('10.01','10.001'),'A rounded or truncated amount must not match.');
foreach(['1e3','-5','NaN','1.001',' 10','0001',[]] as $bad)rejects(fn()=>payment_minor_units($bad),'Malformed money accepted.');

$pesapal=['method'=>'pesapal','_primary'=>'TRACK-1','reference'=>'CON-TEST','amount'=>'100.00','currency'=>'KES'];
$status=['status'=>'200','status_code'=>1,'payment_status_description'=>'Completed','merchant_reference'=>'CON-TEST','amount'=>100,'currency'=>'KES','confirmation_code'=>'RECEIPT-1'];
check(payment_evaluate_pesapal($pesapal,'TRACK-1',$status)['status']==='completed','Matching Pesapal evidence must settle.');
foreach(['amount'=>1,'currency'=>'USD','merchant_reference'=>'CON-OTHER','payment_status_description'=>'Incomplete','status_code'=>2] as $key=>$value){$bad=$status;$bad[$key]=$value;rejects(fn()=>payment_evaluate_pesapal($pesapal,'TRACK-1',$bad),'Pesapal '.$key.' mismatch accepted.');}
rejects(fn()=>payment_evaluate_pesapal($pesapal,'TRACK-OTHER',$status),'Foreign Pesapal tracking ID accepted.');
rejects(fn()=>payment_evaluate_pesapal($pesapal+['x'=>1],'TRACK-1',array_diff_key($status,['currency'=>true])),'Missing Pesapal currency accepted.');

$paypal=['method'=>'paypal','_primary'=>'ORDER1','reference'=>'CON-TEST','amount'=>'10.25','currency'=>'USD'];
$order=['id'=>'ORDER1','intent'=>'CAPTURE','status'=>'COMPLETED','purchase_units'=>[['reference_id'=>'CON-TEST','custom_id'=>'CON-TEST','amount'=>['value'=>'10.25','currency_code'=>'USD'],'payee'=>['merchant_id'=>'MERCHANT1'],'payments'=>['captures'=>[['id'=>'CAPTURE1','status'=>'COMPLETED','amount'=>['value'=>'10.25','currency_code'=>'USD']]]]]]];
check(payment_evaluate_paypal($paypal,'ORDER1',$order,'MERCHANT1')['status']==='completed','Matching PayPal capture should settle.');
// A matching total cannot compensate for duplicated, refunded or conflicting evidence.
$split=$order;
$split['purchase_units'][0]['payments']['captures']=[
    ['id'=>'CAPTURE1','status'=>'COMPLETED','amount'=>['value'=>'6.00','currency_code'=>'USD']],
    ['id'=>'CAPTURE2','status'=>'COMPLETED','amount'=>['value'=>'4.25','currency_code'=>'USD']],
];
$verified=payment_evaluate_paypal($paypal,'ORDER1',$split,'MERCHANT1');
check($verified['status']==='completed'&&$verified['ids']===[['capture','CAPTURE1'],['capture','CAPTURE2']],'Distinct matching captures must retain both identifiers.');
$bad=$split;
$bad['purchase_units'][0]['payments']['captures'][1]['id']='CAPTURE1';
rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Duplicated capture ID accepted despite an exact total.');
foreach(['REFUNDED','PARTIALLY_REFUNDED','REVERSED'] as $captureState){
    $bad=$split;
    $bad['purchase_units'][0]['payments']['captures'][0]['status']=$captureState;
    rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Reversed or refunded capture accepted as current.');
}
foreach(['PENDING','COMPLETED'] as $refundState){
    $bad=$split;
    $bad['purchase_units'][0]['payments']['refunds']=[['id'=>'REFUND1','status'=>$refundState,'amount'=>['value'=>'0.01','currency_code'=>'USD']]];
    rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Existing refund did not require review.');
}
$bad=$order;$bad['purchase_units'][0]['payments']['captures'][0]['amount']['value']='0.25';rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Wrong captured amount accepted.');
$bad=$order;$bad['purchase_units'][0]['payments']['captures'][0]['status']='PENDING';rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Pending capture accepted as completed.');
$bad=$order;$bad['purchase_units'][0]['custom_id']='CON-OTHER';rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Wrong custom reference accepted.');
$bad=$order;$bad['purchase_units'][0]['payments']['captures'][0]['amount']['currency_code']='KES';rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Wrong capture currency accepted.');
$bad=$order;unset($bad['purchase_units'][0]['payments']);rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1'),'Completed order without capture accepted.');
rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$order),'Unknown receiving merchant accepted.');
rejects(fn()=>payment_evaluate_paypal($paypal,'ORDER1',$order,'OTHER'),'Wrong receiving merchant accepted.');
$bad=$order;$bad['status']='APPROVED';unset($bad['purchase_units'][0]['payments']);check(payment_evaluate_paypal($paypal,'ORDER1',$bad,'MERCHANT1')['status']==='pending','Approval must not mean payment completion.');

$mpesa=['method'=>'mpesa','_primary'=>'ws_CO_123','_merchant'=>'MERCHANT-1','amount'=>'100.00','currency'=>'KES'];
$query=['CheckoutRequestID'=>'ws_CO_123','MerchantRequestID'=>'MERCHANT-1','ResponseCode'=>'0','ResultCode'=>0];
$callback=['Body'=>['stkCallback'=>['CheckoutRequestID'=>'ws_CO_123','MerchantRequestID'=>'MERCHANT-1','ResultCode'=>0,'CallbackMetadata'=>['Item'=>[['Name'=>'Amount','Value'=>100],['Name'=>'MpesaReceiptNumber','Value'=>'TESTRECEIPT1'],['Name'=>'PhoneNumber','Value'=>254700000000]]]]]];
$decision=payment_evaluate_mpesa($mpesa,$query,$callback);
check($decision['status']==='completed'&&$decision['level']==='status_only','M-Pesa must distinguish authenticated status from unsigned receipt metadata.');
foreach (['Amount'=>100,'MpesaReceiptNumber'=>'OTHERRECEIPT'] as $name=>$value) {
    $bad=$callback;
    $bad['Body']['stkCallback']['CallbackMetadata']['Item'][]=['Name'=>$name,'Value'=>$value];
    rejects(fn()=>payment_evaluate_mpesa($mpesa,$query,$bad),'Repeated M-Pesa field accepted. '.$name);
}
rejects(fn()=>payment_evaluate_mpesa($mpesa,$query,null),'Missing M-Pesa metadata should stay for review.');
$bad=$callback;$bad['Body']['stkCallback']['CallbackMetadata']['Item'][0]['Value']=1;rejects(fn()=>payment_evaluate_mpesa($mpesa,$query,$bad),'M-Pesa amount mismatch accepted.');
$bad=$query;$bad['CheckoutRequestID']='ws_CO_FOREIGN';rejects(fn()=>payment_evaluate_mpesa($mpesa,$bad,$callback),'Wrong M-Pesa checkout accepted.');
$bad=$query;$bad['MerchantRequestID']='OTHER';rejects(fn()=>payment_evaluate_mpesa($mpesa,$bad,$callback),'Wrong M-Pesa merchant accepted.');
check(!str_contains(payment_payload_for_storage($callback),'254700000000'),'Callback phone must be redacted in stored events.');
check(payment_next_status('completed','failed')==='completed','Late failures must not downgrade completed payments.');
check(payment_next_status('completed','cancelled')==='completed','Unverified cancellation must not downgrade completed payment.');
check(payment_next_status('completed','cancelled',true)==='cancelled','Verified reversal should be recorded.');
check(payment_next_status('failed','pending')==='failed','A pending replay must not reopen a failed payment.');
check(!payment_checkout_url('paypal','https://www.paypal.com.evil.test/checkout'),'Lookalike checkout hosts must be rejected.');
check(!payment_checkout_url('pesapal','javascript:alert(1)'),'Unsafe checkout URLs must be rejected.');
check(payment_checkout_url('paypal','https://www.sandbox.paypal.com/checkoutnow?token=ORDER1'),'Expected PayPal checkout should be accepted.');

$notice=['id'=>'WH-FIXTURE','event_type'=>'PAYMENT.CAPTURE.COMPLETED','resource'=>['id'=>'CAPTURE123','supplementary_data'=>['related_ids'=>['order_id'=>'ORDER123']]]];
check(paypal_notification_locator($notice)===['kind'=>'order','id'=>'ORDER123','review'=>false],'PayPal capture must locate its original order.');
check(paypal_notification_locator(['event_type'=>'BILLING.SUBSCRIPTION.ACTIVATED'])===[],'Unrelated PayPal products are ignored.');
check(paypal_notification_locator(array_replace($notice,['resource'=>['supplementary_data'=>['related_ids'=>['order_id'=>'../FOREIGN']]]]))===[],'Malformed PayPal order identifiers rejected.');
$refund=array_replace($notice,['event_type'=>'PAYMENT.CAPTURE.REFUNDED','resource'=>['supplementary_data'=>['related_ids'=>['capture_id'=>'CAPTURE123']]]]);
check(paypal_notification_locator($refund)===['kind'=>'capture','id'=>'CAPTURE123','review'=>true],'Refunds match known captures and require review.');
$headers=['HTTP_PAYPAL_AUTH_ALGO'=>'SHA256withRSA','HTTP_PAYPAL_CERT_URL'=>'https://api.paypal.com/v1/notifications/certs/CERT-fixture','HTTP_PAYPAL_TRANSMISSION_ID'=>'delivery-123','HTTP_PAYPAL_TRANSMISSION_SIG'=>'fixture','HTTP_PAYPAL_TRANSMISSION_TIME'=>'2026-10-25T12:00:00Z'];
check(paypal_notification_verification($headers,$notice,'123ABC','live')['webhook_event']===$notice,'PayPal verification binds exact event and configured webhook.');
rejects(fn()=>paypal_notification_verification([],$notice,'123ABC','live'),'Missing signature headers rejected.');
foreach(['https://api.paypal.com.evil.invalid/v1/notifications/certs/CERT-fixture','https://user@api.paypal.com/v1/notifications/certs/CERT-fixture','http://api.paypal.com/v1/notifications/certs/CERT-fixture','https://api.paypal.com/v1/notifications/certs/CERT-fixture?secret=1','https://api.sandbox.paypal.com/v1/notifications/certs/CERT-fixture']as$cert)rejects(fn()=>paypal_notification_verification(array_replace($headers,['HTTP_PAYPAL_CERT_URL'=>$cert]),$notice,'123ABC','live'),'Foreign or unsafe certificate URLs rejected.');
echo "PASS: PayPal notification correlation, refund review and signature input boundaries.\n";

echo "PASS: {$checks} security unit assertions\n";

$monthlyPlan=monthly_paypal_plan('PROD-12345678901234567','10.00');
check(monthly_paypal_plan_matches($monthlyPlan,'PROD-12345678901234567','10.00'),'Monthly plan fixes price currency and monthly frequency.');
$changed=$monthlyPlan;$changed['billing_cycles'][0]['frequency']['interval_unit']='DAY';check(!monthly_paypal_plan_matches($changed,'PROD-12345678901234567','10.00'),'Daily schedule cannot masquerade as monthly.');
$changed=$monthlyPlan;$changed['billing_cycles'][0]['pricing_scheme']['fixed_price']['value']='100.00';check(!monthly_paypal_plan_matches($changed,'PROD-12345678901234567','10.00'),'Changed monthly price rejected.');
$changed=$monthlyPlan;$changed['payment_preferences']['setup_fee']=['currency_code'=>'USD','value'=>'1.00'];check(!monthly_paypal_plan_matches($changed,'PROD-12345678901234567','10.00'),'Unexpected setup fee rejected.');
rejects(fn()=>monthly_paypal_plan('PROD-12345678901234567','1000.00'),'Unsupported monthly amount rejected.');
$mr=['subscription'=>'I-FIXTURE','plan'=>'P-FIXTURE','id'=>'MONTHLY-FIXTURE'];$ms=['id'=>'I-FIXTURE','plan_id'=>'P-FIXTURE','custom_id'=>'MONTHLY-FIXTURE','status'=>'ACTIVE'];
check(monthly_subscription_matches($mr,$ms),'Exact provider subscription and plan correlate.');
check(!monthly_subscription_matches($mr,array_replace($ms,['custom_id'=>'FOREIGN'])),'Another support reference cannot take over a subscription.');
check(!monthly_subscription_matches($mr,array_replace($ms,['plan_overridden'=>true])),'Overridden plans require review.');
check(!monthly_subscription_matches($mr,array_replace($ms,['quantity'=>'2'])),'Unexpected multiplier rejected.');
check(!monthly_subscription_matches($mr,array_replace($ms,['status'=>'COMPLETED'])),'An instalment status cannot be substituted for a subscription status.');

require_once dirname(__DIR__).'/app/public_presentation.php';
$navigation=<<<'HTML'
<!doctype html><base href="/" TARGET="_blank"><script>const sample='<a target="_blank">';</script><!-- <a target="_blank">comment</a> --><a href="/local?x=1&amp;y=2" TARGET = '_blank' rel="noopener noreferrer" title='example target="_blank"'>Local</a><a href="https://provider.example.org/apply" target=external rel="sponsored noopener opener">External</a><a href="https://www.example.test/absolute" target="_blank">Absolute internal</a><a href="https://example.test/apex" target="_blank">Apex internal</a><a href="mailto:person@example.org" target="_blank">Email</a><a href="//research.example.org/reference">Protocol relative</a><a data-target="_blank" href="#section" target="_blank">Anchor</a><area href="https://map.example.org/place"><textarea><a target="_blank">literal</a></textarea><form action="/submit" target="payment"><input name="target" value="_blank"></form>
HTML;
$normal=wn_external_links_new_tab($navigation);
check(str_contains($normal,'<base href="/">')&&!preg_match('/<base[^>]*target=/i',$normal),'Base target cannot force every link into a new context.');
$navigationDom=new DOMDocument();@$navigationDom->loadHTML($normal);$navigationXp=new DOMXPath($navigationDom);$localLink=$navigationXp->query('//a[contains(@href,"/local?x=1")]')->item(0);check(str_contains($normal,'href="/local?x=1&amp;y=2" rel="noopener noreferrer" title=')&&$localLink instanceof DOMElement&&!$localLink->hasAttribute('target')&&$localLink->getAttribute('title')==='example target="_blank"','Internal relative links stay in the current tab without corrupting quoted title text.');
check(str_contains($normal,'href="https://provider.example.org/apply"')&&str_contains($normal,'target="_blank" rel="sponsored noopener noreferrer"'),'External links open a protected new tab and retain sponsored disclosure.');
check(str_contains($normal,'href="https://www.example.test/absolute"')&&!str_contains($normal,'href="https://www.example.test/absolute" target=')&&str_contains($normal,'href="https://example.test/apex"')&&!str_contains($normal,'href="https://example.test/apex" target='),'Canonical and www/non-www aliases stay in the current tab.');
check(str_contains($normal,'href="mailto:person@example.org"')&&!str_contains($normal,'href="mailto:person@example.org" target='),'Email actions are not forced into a browser tab.');
check(str_contains($normal,'href="//research.example.org/reference" target="_blank" rel="noopener noreferrer"'),'Protocol-relative external references open safely in a new tab.');
check(str_contains($normal,'href="#section"')&&!str_contains($normal,'href="#section" target=')&&str_contains($normal,'href="https://map.example.org/place" target="_blank" rel="noopener noreferrer"'),'Fragment navigation stays local while external map areas open safely.');
check(str_contains($normal,'data-target="_blank"')&&str_contains($normal,'title=\'example target="_blank"\'')&&str_contains($normal,'<script>const sample=\'<a target="_blank">\';</script>')&&str_contains($normal,'<!-- <a target="_blank">comment</a> -->')&&str_contains($normal,'<textarea><a target="_blank">literal</a></textarea>')&&str_contains($normal,'<form action="/submit" target="payment">'),'Link rewriting preserves other attributes, raw text, comments and explicit form workflows.');
check(wn_external_links_new_tab($normal)===$normal,'External-link policy is idempotent.');
$oldLinks=wn_external_links_new_tab('<a href="/media-centre">Contact</a><a href="https://www.example.test/media-centre">Contact</a><a href="https://www.waithakandegwa.co.ke/media-centre">Contact</a><a href="https://other.example.org/media-centre">External</a><a href="/write/media-centre">Private</a><a href="/media-centre?token=fixture">Parameter</a><a href="/media-centre#section">Anchor</a><form action="/media-centre"></form>');
check(substr_count($oldLinks,'href="/contact"')===3&&str_contains($oldLinks,'href="https://other.example.org/media-centre" target="_blank"')&&str_contains($oldLinks,'href="/write/media-centre"')&&str_contains($oldLinks,'href="/media-centre?token=fixture"')&&str_contains($oldLinks,'href="/media-centre#section"')&&str_contains($oldLinks,'action="/media-centre"'),'Only exact retired same-site public links resolve to the verified current route; private, external, parameterized and form destinations remain intact.');
check(wn_external_links_new_tab($oldLinks)===$oldLinks,'Retired-route resolution is idempotent.');
$retiredLinks=wn_external_links_new_tab('<p><a class="button" href="/resources"><strong>Historic guide</strong></a> · <a href="https://www.example.test/resources/old?x=1#section" target="_blank">Old worksheet</a> · <a href="//www.waithakandegwa.co.ke/resources/guide">Old alias</a></p><area href="/resources/map"><a href="/ubunifu">Enterprise support</a><a href="/events">Events</a><a href="/ubunifu#jikimu-access">Jikimu</a><a href="https://www.ubunifuinstitute.com/resources">Official external resources</a><a href="/write/resources">Private route</a><script>const retired="<a href=\"/resources\">literal</a>";</script><!-- <a href="/resources">comment</a> --><textarea><a href="/resources">literal</a></textarea>');
check(str_contains($retiredLinks,'<p><strong>Historic guide</strong> · Old worksheet · Old alias</p>')&&!str_contains($retiredLinks,'<area href="/resources/map">'),'Retired personal anchors and void map areas are removed, not converted into invalid empty links; inline article text remains.');
check(str_contains($retiredLinks,'href="https://www.ubunifuinstitute.com/" target="_blank"')&&str_contains($retiredLinks,'href="https://www.ubunifuinstitute.com/network/events" target="_blank"')&&str_contains($retiredLinks,'href="https://www.goblisfoundation.org/join-jikimu/" target="_blank"')&&str_contains($retiredLinks,'href="https://www.ubunifuinstitute.com/resources" target="_blank"')&&str_contains($retiredLinks,'href="/write/resources"'),'Official institution referrals and unrelated destinations remain actionable.');
check(str_contains($retiredLinks,'<script>const retired="<a href=\"/resources\">literal</a>";</script>')&&str_contains($retiredLinks,'<!-- <a href="/resources">comment</a> -->')&&str_contains($retiredLinks,'<textarea><a href="/resources">literal</a></textarea>'),'Retired anchor processing preserves literal raw text and comments.');
check(wn_external_links_new_tab($retiredLinks)===$retiredLinks,'Retired anchor removal is idempotent.');
$slashLinks=wn_external_links_new_tab('<a href="/ubunifu/">Enterprise</a><a href="/ubunifu/access/?ref=archive">Access</a><a href="/ubunifu/#jikimu-access">Jikimu</a><a href="https://www.example.test/events/">Events</a><a href="/resources/">Old guide</a><a href="https://other.example.org/events/">External events</a><a href="/portal/resources/">Private resource</a><a href="/events/calendar/">Unrelated child</a>');
check(substr_count($slashLinks,'href="https://www.ubunifuinstitute.com/" target="_blank"')===2&&str_contains($slashLinks,'href="https://www.goblisfoundation.org/join-jikimu/" target="_blank"')&&str_contains($slashLinks,'href="https://www.ubunifuinstitute.com/network/events" target="_blank"'),'Trailing-slash aliases follow the same authoritative institutional destinations as the public router.');
check(str_contains($slashLinks,'>Events</a>Old guide<a')&&str_contains($slashLinks,'href="https://other.example.org/events/" target="_blank"')&&str_contains($slashLinks,'href="/portal/resources/"')&&str_contains($slashLinks,'href="/events/calendar/"'),'Retired resource anchors are removed without changing unrelated external, private or child routes.');
check(wn_external_links_new_tab($slashLinks)===$slashLinks,'Trailing-slash institutional retirement is idempotent.');
$bareLinks=wn_external_links_new_tab('<p><a href=/resources/><em>Archive</em></a><a href=/about/>Profile</a><a href=https://other.example.org/guide/>Guide</a><area href=https://other.example.org/map/ /></p>');
check($bareLinks==='<p><em>Archive</em><a href=/about/>Profile</a><a href=https://other.example.org/guide/ target="_blank" rel="noopener noreferrer">Guide</a><area href=https://other.example.org/map/ target="_blank" rel="noopener noreferrer" /></p>','An unquoted URL keeps its trailing slash, and retired anchors lose both tags.');
check(wn_external_links_new_tab($bareLinks)===$bareLinks,'Processing bare URLs twice keeps the same destination and markup.');

$writingLinks=wn_external_links_new_tab('<a href="/writing">Archive</a><a href="/writing/published-article">Article</a><a href="https://www.example.test/writing/published-article">Article</a><a href="/writing?page=2">Page</a><a href="/writing/a#section">Section</a><a href="https://other.example.org/writing">External</a><a href="/write/articles">Private</a>');
check(substr_count($writingLinks,'href="/my-thoughts/published-article"')===2&&str_contains($writingLinks,'href="/my-thoughts"')&&str_contains($writingLinks,'href="/writing?page=2"')&&str_contains($writingLinks,'href="/writing/a#section"')&&str_contains($writingLinks,'href="https://other.example.org/writing" target="_blank"')&&str_contains($writingLinks,'href="/write/articles"'),'Only exact known incoming legacy editorial routes are canonicalized in rendered links.');
check(!wn_navigation_external_href('https://www.example.test/path')&&!wn_navigation_external_href('https://example.test/path')&&!wn_navigation_external_href('https://www.waithakandegwa.co.ke/contact')&&wn_navigation_external_href('https://provider.example.org/path')&&!wn_navigation_external_href('mailto:person@example.org'),'Host classification recognizes configured site aliases, external sites and mail actions.');
foreach(['/founders/submit','/founders/follow-up/request','/newsletter','/newsletter/preferences/request','/opportunities/submit','/opportunities/suggest','/promote']as$route)check(wn_public_navigation_required(true,$route),'Noindex public form still uses the public shell and link policy: '.$route);
foreach(['/newsletter/preferences','/founders/follow-up','/client/order','/write/login','/consent']as$route)check(!wn_public_navigation_required(true,$route),'Private token/account route retains its own response workflow: '.$route);
check(wn_public_navigation_required(false,'/opportunities'),'Public opportunity pages use the public shell and external-link policy.');

echo "PASS: fixed monthly PayPal pricing, no setup fee, subscription identity and no inferred payment settlement.\n";
