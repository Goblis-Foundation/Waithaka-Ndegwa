<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
function url(string $p=''):string{return 'https://www.example.org/'.ltrim($p,'/');}
function app_config(string $key,mixed $default=null):mixed{return $default;}
function e(string $v):string{return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
function social_links():array{return ['LinkedIn'=>'https://linkedin.com/in/iwaithakaw','Facebook'=>'https://facebook.com/iwaithakaw','X'=>'https://x.com/iwaithakaw','Instagram'=>'https://instagram.com/iwaithakaw','Threads'=>'https://www.threads.com/@iwaithakaw','YouTube'=>'https://youtube.com/@waithakandegwa','TikTok'=>'https://tiktok.com/@waithakandegwa'];}
require dirname(__DIR__).'/app/email_design.php';require dirname(__DIR__).'/app/location.php';require dirname(__DIR__).'/app/contact_experience.php';require dirname(__DIR__).'/app/client_contact.php';require dirname(__DIR__).'/app/reconciliation_register.php';
$n=0;function rc(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
$html=email_design('Thank you for writing.','<p>Your message is recorded.</p>',['name'=>'Amina','reference'=>'WN-EXAMPLE']);
rc(str_contains($html,'brand-lockup.png?v='.email_design_brand_version())&&str_contains($html,'alt="Waithaka Ndegwa"'),'Approved actual logo, not a generated likeness.');
rc(str_contains($html,'#073b6a')&&str_contains($html,'#2f6f3e')&&str_contains($html,'#ffffff'),'Blue, green and white email design.');
rc(!str_contains($html,'People · Ideas · Impact')&&!str_contains($html,'MY THOUGHTS · IDEAS INTO IMPACT')&&!str_contains($html,'Practical ideas. Honest learning. Lasting value.'),'Retired slogans must not return in shared email branding.');
rc(str_contains($html,'Hello Amina,')&&!str_contains(strip_tags($html),'@iwaithakaw'),'Personal salutation without a duplicate social handle.');
foreach(social_links()as$name=>$link)rc(str_contains($html,$link)&&str_contains($html,social_icon_path($name)),'Social destination and locally hosted icon retained.');
$text=email_design_text($html);rc(str_contains($text,'Waithaka Ndegwa')&&str_contains($text,'WN-EXAMPLE'),'Text alternative and reference remain useful without images.');
rc(!isset(contact_guides()['speaking'])&&count(contact_guides())===6,'Retired speaking invitation is not offered.');
rc(contact_draft_values(['enquiry_type'=>'speaking'])['enquiry_type']==='general','Old bookmarked purpose falls back safely.');
try{contact_guard_receive([],['enquiry_type'=>'speaking'],true,true);throw new RuntimeException('Retired purpose accepted');}catch(InvalidArgumentException){rc(true,'Server rejects a retired purpose before storing an enquiry.');}
$cfg=['enabled'=>true,'types'=>['media'=>['name'=>'Media & speaking','minutes'=>45,'approval'=>true]]];$changed=reconciliation_meeting_labels($cfg);rc($changed['types']['media']['name']==='Media & interviews'&&$changed['types']['media']['minutes']===45&&$changed['enabled'],'Only the obsolete label changes, not availability or meeting rules.');
$profile=client_contact_values(['country'=>'Kenya','county'=>'Nyeri','sub_county'=>'Kieni','city'=>'Endarasha','phone_code'=>'+254','phone'=>'0718751696']);rc($profile['phone']==='+254718751696'&&$profile['county']==='Nyeri','Client form reuses Kenyan location/phone rules.');
$foreign=client_contact_values(['country'=>'Uganda','county'=>'Nyeri','sub_county'=>'Kieni','region'=>'Central','district'=>'Kampala','city'=>'Kampala','phone_code'=>'+44','phone'=>'+447700900123']);rc($foreign['county']===''&&$foreign['sub_county']===''&&$foreign['region']==='Central'&&$foreign['phone']==='+447700900123','Residence and phone numbering remain independent; inactive Kenyan fields excluded.');
rc(count(location_kenya_counties())===47,'All 47 existing county options preserved.');
$css=file_get_contents(dirname(__DIR__).'/assets/css/brand-refresh.css');rc(str_contains($css,'grid-template-columns:repeat(3,minmax(0,1fr))')&&str_contains($css,'font-variant-numeric:tabular-nums'),'Equal visitor columns and stable number alignment.');
rc(str_contains($css,'body .site-footer .footer-note')&&str_contains($css,'@media(max-width:760px)'),'Shared views notice and mobile footer rules.');
$mainView=file_get_contents(dirname(__DIR__).'/views/layout.php');
$homeView=file_get_contents(dirname(__DIR__).'/views/home.php');
$aboutView=file_get_contents(dirname(__DIR__).'/views/about.php');
$impactView=file_get_contents(dirname(__DIR__).'/views/impact_summary.php');
preg_match('~<nav id="site-main-nav"[^>]*>(.*?)</nav>~s',$mainView,$mainNavigation);
rc(!empty($mainNavigation)&&!str_contains($mainNavigation[1],'goals-2030'),'Goal 2030 removed from all primary navigation sizes.');
rc(str_contains($mainView,'/about#goals-2030'),'Footer still offers in-page 2030 section link.');
rc(str_contains($homeView,'href="#goals-2030"')&&str_contains($aboutView,'href="#goals-2030"'),'Homepage and About retain in-page Goal 2030 access.');
rc(str_contains($homeView,"url('/opportunities')")&&str_contains($homeView,"url('/my-thoughts')")&&!str_contains($homeView,'home-latest-grid'),'Homepage links to the article archive and opportunities without duplicating article listings.');
rc(!str_contains($mainView,'partials_public_explore.php')&&!str_contains($mainView,"url('/contribute')"),'One public menu; no global Support link.');
rc(str_contains($homeView,'A meaningful life,<br>shared with others.')&&str_contains($homeView,'/about#personal-values'),'Previously approved homepage purpose must not disappear during redesign.');
rc(str_contains($impactView,'id="goals-2030"'),'Goal 2030 remains a section with unchanged anchor.');
$items=reconciliation_items();$ids=array_column($items,'id');$required=['writer-login','admin-redesign','admin-identities','module-integrity','worker-delivery','pwa-brand-20261028','ai-research-20261105','communications-cycle-20261028','brand','goal-navigation','footer','sitewide-flow','search-ui','speaking','location','email','monthly','opportunities','features','jobs','microsoft-actions','microsoft-domain','accounts','whatsapp','socials','planner','impact','google-expansion','google-actions','calendar-refresh','private-preparation','other-networks','giving','consent'];
rc(count($ids)===count(array_unique($ids))&&!array_diff($required,$ids),'Every one of the 34 historical work-area IDs is preserved without duplicates.');
$rows=array_column($items,null,'id');
rc(str_contains($rows['brand']['detail'],'superseded personal educational biography')&&str_contains($rows['brand']['detail'],'49530231442')&&reconciliation_followup($rows['brand']),'Brand policy reflects current professional identity and preserves the failed retirement acceptance.');
rc(str_contains($rows['email']['detail'],'Warm regards')&&str_contains($rows['email']['detail'],'seven locally hosted social icons')&&reconciliation_followup($rows['email']),'Current email design does not imply delivery or mailbox approval.');
rc($rows['jobs']['path']==='/write/desk/reviews'&&$rows['whatsapp']['path']==='/write/connections#integrations-meta','Historical work areas remain visible through their current management destinations.');
$writerLayout=file_get_contents(dirname(__DIR__).'/views/write/layout.php');rc(!str_contains($writerLayout,"'/write/opportunities'")&&str_contains($writerLayout,"'/write/desk/reviews'"),'Active owner sidebar no longer advertises the retired opportunity route.');
rc(isset($rows['mail-dns-20261205'])&&reconciliation_issue_links()['mail-dns-20261205']===209&&reconciliation_followup($rows['mail-dns-20261205']),'Closing the SPF issue keeps delivery verification in the register.');
$mailDns=$rows['mail-dns-20261205'];
rc(str_contains($mailDns['state'],'SPF verified') && str_contains($mailDns['gate'],'separately approved')
    && !str_contains($mailDns['gate'],'#209 remains open') && !str_contains($mailDns['state'],'sender confirmation required'),
    'Do not request the completed sender confirmation again.');
$newRequirements=['editorial-photographs-20261206'=>280,'research-publication-20261206'=>286,'operational-recovery-20261206'=>287,'additional-capabilities-20261206'=>288];
foreach($newRequirements as$id=>$issue)rc(isset($rows[$id])&&reconciliation_issue_links()[$id]===$issue&&reconciliation_followup($rows[$id]),'Every recovered gap remains independently tracked: '.$id);
$executive=['executive-document-intake-20261211','executive-meetings-20261211','executive-calendar-booking-20261211','executive-followthrough-20261211','executive-projects-20261211','executive-delivery-finance-20261211','executive-dashboard-20261212','native-chatgpt-continuity-20261211','chatgpt-private-plugin-20261212','multi-provider-ai-20261212','ai-audit-remediation-20261212','native-project-working-links-20261212'];
foreach($executive as$id)rc(isset($rows[$id])&&reconciliation_issue_links()[$id]===393&&reconciliation_followup($rows[$id]),'Executive requirement retained under issue #393: '.$id);
rc(isset($rows['world-class-seo-20261212'])&&reconciliation_issue_links()['world-class-seo-20261212']===288&&reconciliation_followup($rows['world-class-seo-20261212']),'New world-class SEO direction is a retained acceptance requirement.');
rc(isset($rows['intelligent-article-production-20261212'])&&reconciliation_issue_links()['intelligent-article-production-20261212']===393&&reconciliation_followup($rows['intelligent-article-production-20261212']),'Intelligent article production is a retained acceptance requirement.');
rc(count($ids)===59,'All 57 earlier work areas and two separately tracked acceptance requirements are retained.');
foreach(['kra-fiscal-acceptance-20261214'=>438,'whole-system-capability-acceptance-20261214'=>446]as$id=>$issue)rc(isset($rows[$id])&&reconciliation_issue_links()[$id]===$issue&&reconciliation_followup($rows[$id]),'Recovered independent acceptance stream remains open: '.$id);
$article=$rows['intelligent-article-production-20261212'];$seo=$rows['world-class-seo-20261212'];
rc(str_contains($article['state'],'production verified')&&str_contains($article['state'],'provider acceptance pending')&&str_contains($article['detail'],'48951280493')&&str_contains($article['gate'],'Verify actual OpenAI draft'),'Article release evidence does not close actual AI or publication acceptance.');
rc(str_contains($seo['state'],'production verified')&&str_contains($seo['state'],'search-engine acceptance pending')&&str_contains($seo['detail'],'48948909661')&&str_contains($seo['gate'],'Independently connect'),'SEO production evidence does not imply actual indexing or search performance.');
rc(str_contains($rows['chatgpt-private-plugin-20261212']['detail'],'48945484348')&&str_contains($rows['chatgpt-private-plugin-20261212']['state'],'actual plugin activation pending'),'MCP software release and native plugin activation remain distinct.');
rc(str_contains($rows['multi-provider-ai-20261212']['detail'],'OpenAI remains lead')&&str_contains($rows['multi-provider-ai-20261212']['detail'],'Claude independently audits')&&str_contains($rows['multi-provider-ai-20261212']['gate'],'Claude Code execution'),'Preserve the governing AI roles and independent runtime acceptance.');
rc(str_contains($rows['ai-audit-remediation-20261212']['detail'],'48940516514')&&str_contains($rows['ai-audit-remediation-20261212']['detail'],'failed the Ready/Green')&&str_contains($rows['ai-audit-remediation-20261212']['gate'],'later exact combined production release'),'Failed deployment remains visible until independent successor acceptance.');
rc(isset($rows['jikimu-open-access-20261207'])&&reconciliation_followup($rows['jikimu-open-access-20261207'])&&$rows['jikimu-open-access-20261207']['path']==='/write/foundation-access'&&str_contains($rows['jikimu-open-access-20261207']['gate'],'fixed-cap enforcement at source'),'Jikimu integration retains its independent source runtime acceptance gate.');
rc(isset($rows['ubunifu-catalogue-20261206'])&&reconciliation_issue_links()['ubunifu-catalogue-20261206']===286&&reconciliation_followup($rows['ubunifu-catalogue-20261206']),'Historic catalogue stream remains independently tracked after deploying direct referrals.');
rc(isset($rows['ubunifu-events-20261206'])&&reconciliation_issue_links()['ubunifu-events-20261206']===286&&reconciliation_followup($rows['ubunifu-events-20261206']),'Historic event stream remains independently tracked after deploying direct referrals.');
rc(str_contains($rows['ubunifu-events-20261206']['detail'],'zero current public events on both')&&str_contains($rows['ubunifu-events-20261206']['detail'],'private authenticated worker receipt is still not established')&&str_contains($rows['ubunifu-events-20261206']['state'],'Direct referral deployed')&&str_contains($rows['ubunifu-events-20261206']['gate'],'no recurring mirror retrieval'),'Preserve dated event parity and unverified historical worker receipt after deploying direct referrals.');
rc(str_contains($rows['ubunifu-catalogue-20261206']['detail'],'five public partners and four programmes')&&str_contains($rows['ubunifu-catalogue-20261206']['detail'],'private authenticated worker receipt is still not established')&&str_contains($rows['ubunifu-catalogue-20261206']['state'],'Direct referral deployed')&&str_contains($rows['ubunifu-catalogue-20261206']['gate'],'retirement of recurring mirror retrieval'),'Preserve dated catalogue parity and unverified historical worker receipt after deploying direct referrals.');
rc(str_contains($rows['jikimu-open-access-20261207']['detail'],'legacy numerical quota')&&str_contains($rows['jikimu-open-access-20261207']['detail'],'source_scope_unavailable')&&str_contains($rows['jikimu-open-access-20261207']['gate'],'#959/#960')&&str_contains($rows['jikimu-open-access-20261207']['gate'],'full-source acceptance failed'),'Keep dated quota evidence, current unavailable scope and failed integrated source acceptance distinct.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'47765430253')&&str_contains($rows['editorial-photographs-20261206']['detail'],'16 opportunity headers still require review')&&reconciliation_followup($rows['editorial-photographs-20261206']),'Exact #334 coverage evidence does not close the remaining photographic work.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'47786250509')&&str_contains($rows['editorial-photographs-20261206']['detail'],'15 opportunity headers requiring review')&&str_contains($rows['editorial-photographs-20261206']['detail'],'candidate projection only'),'Keep exact #336 live photo counts distinct from proposed additions.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'47795567937')&&str_contains($rows['editorial-photographs-20261206']['detail'],'13 opportunity headers outstanding')&&reconciliation_followup($rows['editorial-photographs-20261206']),'Keep exact #337 live counts and unresolved archival previews separate.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'47888191826')&&str_contains($rows['editorial-photographs-20261206']['detail'],'Projection 68 of 79 is candidate-only')&&reconciliation_followup($rows['editorial-photographs-20261206']),'Reviewed candidate images cannot certify additional live coverage.');
rc(str_contains($rows['jikimu-open-access-20261207']['gate'],'BOOTSTRAP_SCHEMA_DRIFT')&&str_contains($rows['jikimu-open-access-20261207']['detail'],'47786250507'),'Retain the current recovery blocker and unresolved source scope.');
rc(str_contains($rows['impact']['gate'],'47786250518')&&reconciliation_followup($rows['impact']),'Both approved reports remain unavailable, not zero.');
rc(str_contains($rows['private-preparation']['detail'],'26 timer and delivery stages')&&str_contains($rows['private-preparation']['detail'],'independent Jikimu access status'),'Latest merged worker inventory preserved.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'six exact Makerere')&&reconciliation_followup($rows['editorial-photographs-20261206']),'Exact imported photographs are not missing, but overall coverage remains incomplete.');
rc(str_contains($rows['impact']['detail'],'#316 was deployed in combined release #330')&&reconciliation_followup($rows['impact']),'Deployed report retrieval is distinct from approved report activation.');
$tracked=array_values(array_unique(reconciliation_issue_links()));sort($tracked);
rc($tracked===[70,71,72,73,74,75,76,209,280,286,287,288,340,353,393,438,446],'All fifteen historical streams and both recovered acceptance streams remain tracked.');
rc(isset($rows['personal-applications-20261208'])&&reconciliation_issue_links()['personal-applications-20261208']===353&&reconciliation_followup($rows['personal-applications-20261208']),'Personal applications remain an independent open evidence stream.');
rc(reconciliation_issue_links()['jikimu-open-access-20261207']===340,'Jikimu access has its own independent receiving-site acceptance issue.');
require_once dirname(__DIR__).'/app/activation_centre.php';
$activationKeys=array_keys(activation_definitions());sort($activationKeys);
rc($activationKeys===$tracked,'Activation centre and implementation register cannot silently diverge.');
rc(!str_contains($rows['opportunities']['detail'],'production #305')&&str_contains($rows['opportunities']['detail'],'61 opportunities'),'Latest dated public catalogue evidence replaces stale counts without claiming unverified publication.');

rc(!str_contains($rows['brand']['detail'],'People · Ideas · Impact')&&str_contains($rows['brand']['detail'],'Retired institutional slogan'),'Current website register does not reintroduce the retired slogan.');
rc(str_contains($rows['socials']['gate'],'personal Facebook posting pause')&&str_contains($rows['socials']['gate'],'without a Metricool subscription'),'Owner social pause and native tooling preferences retained.');
rc(str_contains($rows['communications-cycle-20261028']['detail'],'two retained Goal 2030 sources, Ubunifu Institute and AfriTrace Link')&&!str_contains($rows['communications-cycle-20261028']['detail'],'four-source'),'Communication register reflects both retained sources only.');
rc(str_contains($rows['sitewide-flow']['detail'],'independently of Goal 2030')&&!str_contains($rows['sitewide-flow']['detail'],'Goblis Group progress toward 30'),'Enterprise stories remain independent of retired commitments.');
rc(str_contains($rows['sitewide-flow']['detail'],'PR #378')&&str_contains($rows['sitewide-flow']['detail'],'protected new tabs')&&str_contains($rows['sitewide-flow']['gate'],'mailto actions'),'External links use protected new tabs while internal links and forms retain their own navigation.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'48399697148')&&str_contains($rows['editorial-photographs-20261206']['detail'],'75 source-reviewed plus two owner-approved')&&str_contains($rows['editorial-photographs-20261206']['detail'],'Exactly two routes remain photo-review-required'),'Historical two-gap photo baseline is retained as dated evidence.');
rc(str_contains($rows['impact']['gate'],'HTTP 503')&&str_contains($rows['impact']['gate'],'availability is not activation')&&reconciliation_followup($rows['impact']),'Dated unavailable source evidence does not close activation.');
rc(str_contains($rows['goal-navigation']['detail'],'two Goal 2030 pillars')&&str_contains($rows['goal-navigation']['source'],'docs/GOAL2030-TWO-PILLARS-20261206.md'),'Current governing decision is linked without changing the navigation anchor.');
$inventory=reconciliation_stream_inventory($items,reconciliation_issue_links(),$tracked);
rc($inventory['total']===59&&$inventory['mapped']===51&&count($inventory['unlinked'])===8&&array_keys($inventory['groups'])===$tracked,'All 59 work areas are reconciled once across 17 streams and preserved unlinked rows.');
$inventoryIds=array_column($inventory['unlinked'],'id');
foreach($inventory['groups']as$issue=>$group)foreach($group as$row){$inventoryIds[]=$row['id'];rc(reconciliation_issue_links()[$row['id']]===$issue,'Mapped work area belongs to its exact issue.');}
sort($inventoryIds);$sortedIds=$ids;sort($sortedIds);
rc($inventoryIds===$sortedIds,'No dropped, duplicated, or invented historical work area.');
rc(array_column($inventory['unlinked'],'id')===['module-integrity','brand','goal-navigation','footer','search-ui','speaking','location','consent'],'All eight preserved work areas without a separate issue remain visible.');
foreach([
    [array_merge($items,[$items[0]]),reconciliation_issue_links(),$tracked],
    [$items,reconciliation_issue_links()+['not-in-register'=>70],$tracked],
    [$items,array_replace(reconciliation_issue_links(),['writer-login'=>999]),$tracked],
    [$items,reconciliation_issue_links(),array_merge($tracked,[70])],
    [$items,reconciliation_issue_links(),array_merge($tracked,[999])],
    [[],reconciliation_issue_links(),$tracked],
]as[$badItems,$badLinks,$badStreams]){
    $rejected=false;try{reconciliation_stream_inventory($badItems,$badLinks,$badStreams);}catch(RuntimeException){$rejected=true;}
    rc($rejected,'Invalid, orphan, duplicate, empty or unknown reconciliation inventory fails closed.');
}
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'47914843656')&&str_contains($rows['editorial-photographs-20261206']['detail'],'11 opportunity headers remain')&&reconciliation_followup($rows['editorial-photographs-20261206']),'Exact live catalogue supersedes candidate projection without closing photo coverage.');
rc(str_contains($rows['editorial-photographs-20261206']['detail'],'#354')&&str_contains($rows['editorial-photographs-20261206']['detail'],'#361')&&str_contains($rows['editorial-photographs-20261206']['detail'],'#362')&&str_contains($rows['editorial-photographs-20261206']['detail'],'48056235516')&&reconciliation_followup($rows['editorial-photographs-20261206']),'Three source-reviewed assets and strict live acceptance are recorded without advancing the unverified coverage count.');
rc(str_contains($rows['editorial-photographs-20261206']['gate'],'1200x630/640x336')&&str_contains($rows['editorial-photographs-20261206']['gate'],'historic two photo-review-required routes')&&str_contains($rows['editorial-photographs-20261206']['gate'],'Thrive Capital and Mo Ibrahim/UNECA'),'Responsive live audit retains the history of the two resolved photo gaps.');

rc(str_contains($rows['additional-capabilities-20261206']['detail'],'47910131055')&&str_contains($rows['additional-capabilities-20261206']['detail'],'Automatic itinerary ingestion')&&reconciliation_followup($rows['additional-capabilities-20261206']),'Travel conflict deployment remains separate from automatic routing.');
rc(str_contains($rows['impact']['detail'],'47914843847')&&str_contains($rows['jikimu-open-access-20261207']['detail'],'47914843655')&&reconciliation_followup($rows['impact'])&&reconciliation_followup($rows['jikimu-open-access-20261207']),'New dated unavailable source receipts preserve both separate gates.');
$photo=$rows['editorial-photographs-20261206'];
rc(str_contains($photo['detail'],'80 of 80 verified')&&str_contains($photo['detail'],'48544790957')&&str_contains($photo['detail'],'78 source-reviewed plus 2 owner-approved')&&str_contains($photo['detail'],'zero photo-review-required')&&str_contains($photo['detail'],'Issue #280 closed as completed')&&str_contains($photo['gate'],'every subsequent article or opportunity'),'Exact dated backlog closure is separate from ongoing coverage review.');
rc(str_contains($rows['jikimu-open-access-20261207']['gate'],'48542862852')&&str_contains($rows['jikimu-open-access-20261207']['gate'],'48552529219')&&str_contains($rows['jikimu-open-access-20261207']['gate'],'authenticated runtime activation remain required'),'Successful access candidate and combined validation do not certify real activation.');
$registerView=file_get_contents(dirname(__DIR__).'/views/write/reconciliation.php');
rc(str_contains($registerView,'count(array_unique($issueLinks))')||str_contains($registerView,'count(array_unique('),'Register stream count follows the actual tracked issue inventory.');

// Reconcile the dated release with the earlier evidence above. A deployed feature
// must not be mistaken for a confirmed provider action or an approved applicant.
$releaseRows = [
    'brand' => ['49535058436', '49746087268', '8e08f167'],
    'sitewide-flow' => ['421 selector checks', '21 pages', '49748676498', '768 pixels', 'physical-device testing open'],
    'email' => ['#528', 'Isaac must confirm each protected mailbox change'],
    'mail-dns-20261205' => ['49661289042', '49744219190', 'preserved the existing root TXT values', '49756299227', 'v=spf1 include:_spf.google.com ~all', 'Issue #209 closed'],
    'opportunities' => ['49748676375', '66 opportunities and 15 articles'],
    'editorial-photographs-20261206' => ['49748676375', '81 photographic headers', '8e08f167'],
    'impact' => ['49681070365', '49748676473', 'HTTP 503', 'Both sources remain unavailable'],
    'operational-recovery-20261206' => ['49746087269', '14 days of retention', 'access denials', 'recovery time remain unverified'],
    'jikimu-open-access-20261207' => ['49748676414', 'Foundation handoff remained unverified', 'source_scope_unavailable'],
    'personal-applications-20261208' => ['merged #357', '8e08f167', 'did not establish any individual submission'],
    'whole-system-capability-acceptance-20261214' => ['#532', '49746087268', '#478 and #480 closed as superseded', '#308 remains on hold'],
];
foreach ($releaseRows as $id => $evidence) {
    foreach ($evidence as $text) {
        rc(str_contains($rows[$id]['detail'], $text), 'Missing 16 December release evidence for '.$id.': '.$text);
    }
    rc(reconciliation_followup($rows[$id]), 'Deployment keeps independent acceptance open for '.$id);
}
rc(str_contains($photo['state'], '81 of 81 verified'), 'The current catalogue count is independent of the dated 80-photo receipt.');
foreach (['ubunifu-events-20261206', 'ubunifu-catalogue-20261206'] as $id) {
    rc(str_contains($rows[$id]['detail'], '49748676397') && str_contains($rows[$id]['detail'], 'public source availability only'), 'Source observation cannot certify private worker delivery for '.$id);
    rc(!str_contains($rows[$id]['state'], 'retirement deployment pending'), 'Retired mirror no longer awaits deployment for '.$id);
}
echo 'PASS: '.$n." email branding, invitation removal, shared forms, footer and reconciliation assertions.\n";
