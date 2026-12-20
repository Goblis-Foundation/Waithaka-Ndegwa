<?php
declare(strict_types=1);

/** Pure validation and rendering checks. No configuration file, DB or network. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$CONFIG=['app_env'=>'testing','timezone'=>'Africa/Nairobi','base_url'=>'https://www.waithakandegwa.com',
    'mail'=>['from'=>'newsletter@example.com','from_name'=>'Newsletter fixture','reply_to'=>'reply@example.com','postal_address'=>'Synthetic fixture address']];
$APP_INSTALLED=false;
require_once __DIR__.'/../app/functions.php';
require_once __DIR__.'/../app/newsletter.php';
$checks=0;
function nl_unit_check(bool $condition,string $label):void{global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;}
function nl_unit_reject(callable $action,string $label):void{try{$action();}catch(NewsletterValidationException|NewsletterConflictException $error){nl_unit_check(true,$label);return;}nl_unit_check(false,$label);}

nl_unit_check(newsletter_public_url('https://example.com/article?utm_source=writing'),'Ordinary HTTPS campaign links remain valid.');
nl_unit_check(newsletter_public_url('mailto:reply@example.com'),'A plain reply address is allowed.');
nl_unit_check(!newsletter_public_url('mailto:reply@example.com?body=private'),'Mailto commands are rejected.');
foreach([
    'http://example.com/article','https://user:secret@example.com/article','https://example.com:444/article',
    'https://127.0.0.1/a','https://192.168.1.2/a','https://[::1]/a','https://app.internal/a',
    'https://example.com/write/preview','https://example.com/payments/paypal?order=1',
    'https://example.com/newsletter/confirm','https://example.com/newsletter/unsubscribe',
    'https://example.com/newsletter/one-click','https://example.com/article?preview=1',
    'https://example.com/article?%2574oken=private','https://example.com/article?X-Amz-Signature=private',
    'https://example.com/article?X-Goog-Credential=private','https://example.com/article?Key-Pair-Id=private',
    'https://example.com/article?state=private','https://example.com/article?code=private',
    'https://example.com/article?api_key=private','https://example.com/%2577rite/preview',
    'https://example.com/a'."\r\n".'Injected: value',
]as$link)nl_unit_check(!newsletter_public_url($link),'Private capability or unsafe URL is rejected: '.strtok($link,'?'));
$CONFIG['base_url']='http://127.0.0.1:8123';
nl_unit_check(newsletter_public_url('http://127.0.0.1:8123/my-thoughts/fixture'),'The exact isolated test origin is allowed.');
nl_unit_check(!newsletter_public_url('http://127.0.0.1:8124/fixture'),'Different loopback test origins are rejected.');
$CONFIG['app_env']='production';
nl_unit_check(!newsletter_public_url('http://127.0.0.1:8123/fixture'),'The loopback exception is unavailable in production.');
$CONFIG['app_env']='testing';$CONFIG['base_url']='https://www.waithakandegwa.com';

$clean=newsletter_body('<p onclick="bad()">Keep <strong>these words</strong>.</p><script>bad()</script><a href="/my-thoughts/fixture">Read</a><img src="https://example.com/photo.jpg" onerror="bad()">');
nl_unit_check(!preg_match('/<script|onclick|onerror/i',$clean),'Email HTML removes scripts and event handlers.');
nl_unit_check(str_contains($clean,'https://www.waithakandegwa.com/my-thoughts/fixture'),'Relative public article links become absolute.');
nl_unit_check(str_contains($clean,'max-width:100%;height:auto'),'Email images receive bounded rendering dimensions.');
nl_unit_check(newsletter_body($clean)===$clean,'Sanitized email HTML is stable across saved preview and approval.');
nl_unit_reject(fn()=>newsletter_body('<a href="https://example.com/?token=secret">Private</a>'),'Private capability links cannot enter an edition.');
nl_unit_reject(fn()=>newsletter_body(str_repeat('x',180001)),'Oversized email HTML is rejected.');
nl_unit_reject(fn()=>newsletter_values(['title'=>'Fixture','subject'=>"Subject\r\nBcc: outside@example.com"]),'Subject header injection is rejected.');
nl_unit_reject(fn()=>newsletter_values(['title'=>['not a scalar']]),'Array form values are rejected.');
nl_unit_reject(fn()=>newsletter_values(['title'=>str_repeat('x',181)]),'Draft titles are bounded.');
nl_unit_check(newsletter_values(['title'=>'Work in progress'])['subject']==='','Incomplete private drafts can be saved.');
nl_unit_check(newsletter_id('',true)===null&&newsletter_id('42')===42,'Optional IDs and valid versions parse explicitly.');
foreach(['-1','0','1.5','1e3','2147483648',[]]as$id)nl_unit_reject(fn()=>newsletter_id($id),'Malformed identifiers do not reach SQL.');

$draft=newsletter_values(['title'=>'Fixture','subject'=>'Exact approved subject','preheader'=>'Inbox fixture','body_html'=>'<p>Reviewed words.</p>'])+['draft_version'=>1];
$snapshot=newsletter_snapshot($draft);$preview=newsletter_html($snapshot);
nl_unit_check($snapshot['brand_version']===email_design_brand_version(),'Approval pins the current email design.');
newsletter_assert_snapshot_current($snapshot);
$legacySnapshot=$snapshot;unset($legacySnapshot['brand_version']);nl_unit_reject(fn()=>newsletter_assert_snapshot_current($legacySnapshot),'An older approved edition is held for explicit review, never silently rebranded.');
nl_unit_reject(fn()=>newsletter_assert_snapshot_current(array_replace($snapshot,['brand_version'=>'20261102'])),'A retired email design cannot be delivered under a new wrapper.');
nl_unit_check($snapshot['sender']['from']==='newsletter@example.com'&&$snapshot['draft_version']===1,'Approval snapshots include sender identity and saved version.');
nl_unit_check(str_contains($preview,'Synthetic fixture address')&&str_contains($preview,'unique to each recipient'),'Saved preview contains mailing address and honest unsubscribe placeholder.');
nl_unit_check(!str_contains($preview,'?token=')&&!str_contains($preview,'List-Unsubscribe'),'Saved preview never creates a recipient capability.');
$CONFIG['mail']['postal_address']='';
nl_unit_reject(fn()=>newsletter_snapshot($draft),'Approval requires a configured mailing address.');
$CONFIG['mail']['postal_address']='Synthetic fixture address';$CONFIG['mail']['from_name']="Fixture\r\nInjected";
nl_unit_reject(fn()=>newsletter_snapshot($draft),'Sender header injection cannot be approved.');
$CONFIG['mail']['from_name']='Newsletter fixture';
nl_unit_reject(fn()=>newsletter_snapshot(array_replace($draft,['subject'=>''])),'Empty subjects cannot be approved.');
nl_unit_reject(fn()=>newsletter_snapshot(array_replace($draft,['body_html'=>'<img src="https://example.com/p.jpg">'])),'An image-only email must include accessible explanatory text before approval.');
$later=(new DateTimeImmutable('+1 hour',new DateTimeZone('Africa/Nairobi')))->format('Y-m-d\TH:i');
nl_unit_check(newsletter_schedule_time($later)===(new DateTimeImmutable($later,new DateTimeZone('Africa/Nairobi')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),'The local scheduling field is converted to UTC.');
nl_unit_reject(fn()=>newsletter_schedule_time('2026-02-31T12:00'),'Invalid calendar dates are rejected.');
nl_unit_reject(fn()=>newsletter_schedule_time('2000-01-01T00:00'),'Past schedules are rejected.');
nl_unit_reject(fn()=>newsletter_schedule_time((new DateTimeImmutable('+2 years'))->format('Y-m-d\TH:i')),'Unbounded distant schedules are rejected.');

$payload=['to'=>'Reader@example.com','subject'=>'Fixture','html'=>'<p>Body</p>','headers'=>['List-Unsubscribe'=>'<https://example.com/newsletter/one-click?token=opaque>','List-Unsubscribe-Post'=>'List-Unsubscribe=One-Click']];
nl_unit_check(newsletter_envelope_hash($payload)===newsletter_envelope_hash(array_replace($payload,['to'=>' reader@example.com ','headers'=>array_reverse($payload['headers'],true)])),'Envelope identity tolerates address case and header map order only.');
nl_unit_check(newsletter_envelope_hash($payload)!==newsletter_envelope_hash(array_replace($payload,['html'=>'<p>Changed body</p>'])),'Changing approved email content changes the envelope fingerprint.');
$candidate=['email'=>'reader@example.com','status'=>'confirmed','confirmed_at'=>'2026-10-21 12:00:00','suppressed_at'=>null,'consent_revision'=>5];
$delivery=['email_hash'=>newsletter_email_hash($candidate['email']),'consent_revision'=>5];
nl_unit_check(newsletter_recipient_eligible($candidate,$delivery),'An unchanged confirmed subscriber remains eligible.');
foreach([
    ['status'=>'pending'],['confirmed_at'=>null],['suppressed_at'=>'2026-10-21 12:00:00'],
    ['email'=>'different@example.com'],['consent_revision'=>6],['email'=>'invalid'],
]as$change)nl_unit_check(!newsletter_recipient_eligible(array_replace($candidate,$change),$delivery),'Changed consent or address cannot revive a frozen audience entry.');
nl_unit_check(newsletter_delivery_key('newsletter-campaign:'.str_repeat('a',64))===str_repeat('a',64),'Campaign dedupe keys parse only their expected prefix.');
nl_unit_check(newsletter_delivery_key('newsletter-confirm:'.str_repeat('a',64))===null,'Confirmation tokens cannot identify campaign deliveries.');
echo "PASS: {$checks} newsletter unit assertions\n";

$designed=email_design('Thanks <reader>','<p>Safe body.</p>',['name'=>'Amina <script>','preheader'=>'A private preview']);
nl_unit_check(str_contains($designed,'Hello Amina &lt;script&gt;,')&&!str_contains($designed,'<script>'),'Names are escaped in the shared salutation');
nl_unit_check(social_links()=== [
    'LinkedIn'=>'https://www.linkedin.com/in/iwaithakaw/',
    'Facebook'=>'https://www.facebook.com/iwaithakaw',
    'X'=>'https://x.com/iwaithakaw',
    'Instagram'=>'https://www.instagram.com/iwaithakaw',
    'Threads'=>'https://www.threads.com/@iwaithakaw',
    'YouTube'=>'https://www.youtube.com/@iwaithakaw',
    'TikTok'=>'https://www.tiktok.com/@iwaithakaw',
], 'All seven personal website and email destinations use the owner-approved handle.');
foreach(social_links()as$network=>$link){
    $icon=social_icon_path($network);$info=$icon?getimagesize(dirname(__DIR__).$icon):false;
    nl_unit_check($info!==false&&$info[0]===48&&$info[1]===48&&$info['mime']==='image/png','Local email-compatible icon exists for '.$network);
    nl_unit_check(substr_count($designed,'href="'.e($link).'"')===1&&str_contains($designed,'src="'.e(url($icon)).'"')&&str_contains($designed,'>'.e($network).'</span>'),'One linked icon and visible label for '.$network);
    nl_unit_check(str_contains(email_design_text($designed),$network)&&str_contains(email_design_text($designed),$link),'Plain-text fallback retains '.$network.' and its destination');
}
nl_unit_check(str_contains($designed,'role="presentation"')&&str_contains($designed,'brand-lockup.png?v='.email_design_brand_version())&&str_contains($designed,'alt="Waithaka Ndegwa"'),'Branded emails use the approved logo with accessible alternative text');
$withoutImages=preg_replace('~<img\b[^>]*>~i','',$designed);nl_unit_check(str_contains($withoutImages,'Waithaka Ndegwa')&&!str_contains($withoutImages,'People · Ideas · Impact')&&str_contains($withoutImages,'Safe body.')&&str_contains($withoutImages,'>Threads</span>'),'Live text branding, social labels and message remain readable when images are blocked');
nl_unit_check(str_contains(email_design_text($designed),'https://www.linkedin.com/in/iwaithakaw/')&&!str_contains(email_design_text($designed),'A private preview'),'Plain text retains link destinations and omits the hidden preheader');
nl_unit_check(!str_contains($designed,'Practical ideas. Honest learning. Lasting value.')&&!str_contains($designed,'MY THOUGHTS · IDEAS INTO IMPACT')&&!str_contains(email_design_text($designed),'People · Ideas · Impact')&&str_contains($designed,'data-email-design="waithaka-v1"'),'Retired branding is absent from new HTML and plain text; outbox identity is retained.');
nl_unit_check(!email_design_retired_wrapper($designed)&&email_design_retired_wrapper(str_replace('data-brand-version="'.email_design_brand_version().'"','data-brand-version="20261102"',$designed))&&!email_design_retired_wrapper(email_design('Historical discussion','<p>People · Ideas · Impact</p>')),'Only the verified retired generated wrapper is held; historical quotations in current messages do not trigger the wrapper guard.');
$welcome=newsletter_lifecycle_html('welcome',['first_name'=>'Amina','name'=>'Other name'],'https://example.com/unsubscribe');
nl_unit_check(str_contains($welcome,'Hello Amina,')&&str_contains($welcome,'Thank you for subscribing.')&&str_contains($welcome,'https://example.com/unsubscribe'),'Welcome appreciates the reader and provides direct unsubscribe');
$goodbye=newsletter_lifecycle_html('goodbye',['first_name'=>'Amina']);
nl_unit_check(str_contains($goodbye,'Your subscription has ended.')&&!str_contains($goodbye,'Confirm my subscription'),'Goodbye never tries to reactivate consent');
nl_unit_check(newsletter_lifecycle_identity('newsletter-lifecycle:welcome:12:3')===['kind'=>'welcome','id'=>12,'revision'=>'3']&&newsletter_lifecycle_identity('newsletter-lifecycle:other:12:3')===null,'Lifecycle delivery keys accept only the two supported messages');

$receipt=email_voice_contact_receipt('Amina <script>','WK-VOICE-123');
nl_unit_check(str_contains($receipt,'Hello Amina &lt;script&gt;,')&&str_contains($receipt,'I appreciate you taking the time to write to me.')&&str_contains($receipt,'WK-VOICE-123')&&!str_contains($receipt,'<script>'),'Contact receipt is personalised, first person, and retains the escaped reference.');
nl_unit_check(str_contains($receipt,'saved for review')&&str_contains($receipt,'automatic update from my website')&&str_contains($receipt,'Warm regards,'),'Receipt does not imply personal review or hide its automatic origin.');
$confirmVoice=email_voice_subscription_confirmation('Amina','https://example.com/confirm','https://example.com/cancel');
nl_unit_check(str_contains($confirmVoice,'I look forward to sharing')&&str_contains($confirmVoice,'expires in 24 hours')&&str_contains($confirmVoice,'only after you confirm')&&str_contains($confirmVoice,'https://example.com/cancel'),'Confirmation is personal but preserves consent, cancellation and expiry.');
nl_unit_check(!str_contains($confirmVoice,'preview with no private subscriber token')&&str_contains(email_voice_subscription_confirmation('Amina','https://example.com/newsletter','https://example.com/cancel',true),'preview with no private subscriber token'),'Preview and live copy share one template with honest token context.');
foreach(['requested','confirmed','rescheduled','reminder','declined','late','cancelled']as$event)nl_unit_check(email_voice_booking_intro($event)!==''&&email_voice_booking_intro($event,true)!==email_voice_booking_intro($event),'Booking guest and private owner messages stay distinct: '.$event);
nl_unit_check(str_contains(email_voice_booking_intro('requested'),'meeting request')&&!str_contains(email_voice_booking_intro('requested'),'meeting is confirmed'),'A request is not presented as a confirmed appointment.');
foreach(['late','rescheduled','cancelled']as$event)nl_unit_check(str_contains(email_voice_program_intro($event),'I '),'Programme change notices use a personal voice: '.$event);
$personal=email_design('Personal note','<p>I appreciate your time.</p>',['name'=>'Amina','kind'=>'personal']);
nl_unit_check(str_contains($personal,'I appreciate your time.')&&!str_contains($personal,'automatic update')&&!str_contains($personal,'subscribe you to my newsletter'),'Owner-authored correspondence is preserved without service boilerplate.');
$security=email_design('Verification','<p>Code: 123456</p>',['kind'=>'security']);
nl_unit_check(str_contains($security,'automatic security message')&&!str_contains($security,'subscribe you to my newsletter'),'Security notices have a clear purpose and no newsletter pitch.');
$internal=email_design('Private notice','<p>Review the record.</p>',['kind'=>'internal']);
nl_unit_check(str_contains($internal,'Private automatic notice')&&!str_contains($internal,'subscribe you to my newsletter'),'Private owner alerts are clearly labelled.');
nl_unit_check(str_contains($welcome,'I look forward to sharing ideas')&&str_contains($goodbye,'I respect your decision to unsubscribe'),'Lifecycle copy respects reader choice in a personal voice.');
nl_unit_check(str_contains(email_voice_guidance(),'Never send or change a mailbox.')&&str_contains(email_voice_guidance(),'first-person voice'),'AI email guidance preserves review-only boundaries.');
nl_unit_reject(fn()=>newsletter_assert_snapshot_current(array_replace($snapshot,['brand_version'=>'20261214'])),'Previously frozen design is held for exact-version review rather than rewritten.');
