<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_billing.php';
$n=0;
function check(bool $condition,string $message): void {global $n;$n++;if(!$condition)throw new RuntimeException($message);}
function rejects(callable $fn,string $message): void {try{$fn();}catch(InvalidArgumentException){check(true,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
$base=['title'=>'Example fellowship','organisation'=>'Example provider','summary'=>'A verified programme.','description'=>'A detailed opportunity.','eligibility'=>'Registered social enterprises','countries'=>'Kenya','source_url'=>'https://provider.example.org/call','apply_url'=>'https://provider.example.org/apply','verified_on'=>date('Y-m-d'),'timezone'=>'Africa/Nairobi','type'=>'grant'];
$f=desk_fields($base,'opportunity',true);
check($f['amount_min']===null&&$f['amount_max']===null,'Unknown funding remains unknown.');
check($f['deadline']===null&&$f['deadline_mode']==='unknown','No invented deadline.');
check(desk_fields($base+['deadline_mode'=>'rolling'],'opportunity',true)['deadline']===null,'Rolling opportunities need no invented date.');
rejects(fn()=>desk_fields(array_replace($base,['deadline_mode'=>'fixed']),'opportunity',true),'Fixed deadline required.');
rejects(fn()=>desk_fields(array_replace($base,['timezone'=>'Nowhere/Nope']),'opportunity'),'Invalid timezone.');
rejects(fn()=>desk_fields(array_replace($base,['deadline_mode'=>'fixed','deadline'=>'2027-02-30T09:00']),'opportunity'),'Impossible date.');
rejects(fn()=>desk_fields(array_replace($base,['verified_on'=>'2099-01-01']),'opportunity'),'Future verification date.');
rejects(fn()=>desk_fields(array_replace($base,['amount_min'=>'50','amount_max'=>'40']),'opportunity'),'Inverted funding range.');
rejects(fn()=>desk_fields(array_replace($base,['title'=>['bad']]),'opportunity'),'Array input rejected.');
foreach(['http://example.org','https://127.0.0.1/x','https://10.1.2.3/x','https://example.local/x','https://user:pass@example.org','https://example.org:444/x','https://example.org/?access_token=secret','https://example.org/?X-Amz-Signature=secret']as$u)rejects(fn()=>desk_url($u),'Unsafe URL '.$u);
check(desk_url('https://example.org/apply?programme=42')==='https://example.org/apply?programme=42','Public non-secret URL preserved.');
check(desk_money('7500.00')===750000&&desk_decimal(750001)==='7500.01','Integer minor units.');
foreach(['-1','1e3','10.001','1,000','NaN',[],1.2]as$v)rejects(fn()=>desk_money($v),'Invalid monetary input.');
check(desk_provider_minor(42.05)===4205,'JSON provider amount conversion.');
rejects(fn()=>desk_provider_minor(1.001),'Provider cannot silently round fractional minor units.');
$c=[['slug'=>'linkedin','account'=>'https://linkedin.com/in/example','method'=>'manual'],['slug'=>'facebook','account'=>'https://facebook.com/example','method'=>'manual']];
$q=desk_make_quote('weekly',$c);
check($q['minor']===1800000&&$q['rounds']===4&&$q['posts']===8&&$q['articles']===1,'Weekly contract exact deliverables.');
$three=desk_make_quote('three_weekly',$c);check($three['posts']===24,'Three/week means 24 individual posts, not duplicate articles.');
rejects(fn()=>desk_make_quote('weekly',[$c[0],$c[0]]),'Distinct accounts required.');
rejects(fn()=>desk_make_quote('weekly',[$c[0]]),'Two named accounts required.');
rejects(fn()=>desk_make_quote('weekly',[array_replace($c[0],['slug'=>'youtube']),$c[1]]),'Video not sold as a static banner.');
$renewal=desk_make_quote('weekly',$c,['renewal'=>1,'renewal_amount'=>'80.00','currency'=>'USD']);check($renewal['articles']===0&&$renewal['minor']===8000&&$renewal['currency']==='USD','Distribution-only renewal is separately priced.');
$foreign=desk_make_quote('single',$c,['custom_quote'=>1,'renewal_amount'=>'100','currency'=>'USD']);check($foreign['minor']===10000&&$foreign['currency']==='USD','Explicit currency quotation, no invented exchange conversion.');
$t=desk_round_times($q,'2027-01-04T09:00');check(count($t)===4&&$t[3]-$t[0]===21*86400,'Four weekly slots.');
$t3=desk_round_times($three,'2027-01-04T09:00');check(count($t3)===12&&$t3[1]-$t3[0]===2*86400&&$t3[11]-$t3[0]===25*86400,'Three rounds in each of four weeks.');
check(str_contains($q['terms'],'28 days')&&str_contains($q['terms'],'not a calendar month'),'Period wording precise.');
$r=['kind'=>'opportunity','fields'=>$f,'state'=>'draft','creatives'=>[]];$post=['title'=>$f['title'],'standfirst'=>'Summary','content_html'=>'<p>Useful facts.</p>','category_id'=>1];
$r['owner_approval']=desk_digest($r,$post);check(desk_publish_errors($r,$post)===[],'Verified owner-approved legacy organic opportunity can publish.');
$person=$r;$person['person_eligibility_required']=true;
check(count(desk_publish_errors($person,$post))>0,'New individual opportunities require separate person eligibility approval.');
$person['person_eligibility_approval']=desk_digest($person,$post);
check(desk_publish_errors($person,$post)===[],'Exact owner and individual eligibility approvals permit reviewed publication.');
$editedPerson=$person;$editedPerson['fields']['eligibility']='Changed eligibility';$editedPerson['owner_approval']=desk_digest($editedPerson,$post);
check(count(desk_publish_errors($editedPerson,$post))>0,'Person eligibility approval cannot survive changed eligibility.');
$publicTip=$r;$publicTip['intake']=['source'=>'public_submission'];check(count(desk_publish_errors($publicTip,$post))>0,'Older public submissions require explicit person approval too.');
require_once dirname(__DIR__).'/app/opportunity_editorial_research.php';
$batches=opportunity_editorial_research();$counts=array_column(array_map(static fn($b)=>['file'=>$b['file'],'count'=>count($b['items'])],$batches),'count','file');
foreach(['greece-personal-opportunities-20261205.json'=>2,'europe-personal-opportunities-transfer-20261205.json'=>11,'europe-personal-opportunities-transfer-extension-20261205.json'=>31,'portugal-personal-opportunities-transfer-20261205.json'=>4,'cyprus-personal-opportunities-reviewed-20261205.json'=>5,'malta-personal-opportunities-reviewed-20261205.json'=>1,'poland-personal-opportunities-reviewed-20261205.json'=>2]as$file=>$expected)check(($counts[$file]??0)===$expected,'Only approved Africa-benefit research retained: '.$file);
check(!isset($counts['bulgaria-personal-opportunities-reviewed-20261205.json']),'Bulgaria-only nationality routes removed, not transferred to Waithaka public opportunities.');
check(($counts['kenya-unaoc-generation-dialogue-reviewed-20261205.json']??0)===1,'Source-reviewed Africa individual peacebuilding call is selectable in the private ledger.');
check(($counts['malawi-personal-opportunities-reviewed-20261205.json']??0)===4,'Four reviewed individual routes serving Malawi load through the explicit Africa eligibility guard.');
foreach($batches as$b)foreach($b['items']as$item)check(($item['africa_benefit_verified']??false)===true,'Every selectable personal research opportunity must have affirmative Kenya/Africa eligibility: '.$b['file']);
$poland=array_values(array_filter($batches,static fn($b)=>$b['file']==='poland-personal-opportunities-reviewed-20261205.json'))[0];
$pick=opportunity_editorial_research_selection(opportunity_editorial_research_ref($poland['file'],$poland['items'][0]));
$prefill=opportunity_editorial_research_prefill($pick);
check($prefill['verified_on']===''&&$prefill['deadline_date']===''&&$prefill['deadline']===''&&$prefill['deadline_mode']==='unknown','Research prefill does not turn historical dates or source notes into verified application status.');
check(opportunity_editorial_research_duplicate($pick,[['id'=>'existing','kind'=>'opportunity','slug'=>$pick['item']['slug'],'fields'=>['title'=>'Different title']]])==='existing','Research detects exact canonical-slug match.');
check(opportunity_editorial_research_duplicate($pick,[['id'=>'existing','kind'=>'opportunity','research_origin'=>['identity'=>$pick['identity']],'fields'=>['title'=>'Edited title']]])==='existing','Stable source identity prevents duplicate research drafts.');
try{opportunity_editorial_research_selection(str_repeat('0',64));check(false,'Unknown research snapshot rejected');}catch(InvalidArgumentException){check(true,'Unknown research snapshot rejected');}
check(opportunity_editorial_research_url(['official_url'=>'javascript:alert(1)'])==='','Research links reject unsafe schemes.');
$mkFile='north-macedonia-personal-opportunities-reviewed-20261205.json';
check(($counts[$mkFile]??0)===1,'North Macedonia keeps Euroculture only; Kosovo/European-only nationality awards and duplicate Erasmus crossrefs removed.');
$mk=array_values(array_filter($batches,static fn($b)=>$b['file']===$mkFile))[0];
check(count($mk['items'])===1 && str_ends_with($mk['items'][0]['key'],':euroculture-2027'),'No duplicated WINTOUR/GLOBE/i-MESC country marketing entries.');
$recoveredResearch=['nordic-africa-personal-opportunities-reviewed-20261206.json'=>2,'africa-research-conservation-personal-opportunities-reviewed-20261206.json'=>3,'europe-africa-specialist-personal-opportunities-reviewed-20261206.json'=>3,'iceland-personal-opportunities-reviewed-20261206.json'=>1];$recoveredIds=[];$recoveredKeys=[];
foreach($recoveredResearch as$file=>$expected){check(($counts[$file]??0)===$expected,'Recovered Nordic, European or African research is selectable only after affirmative Africa eligibility: '.$file);foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){$id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);check($id!==null&&!isset($recoveredIds[$id])&&!isset($recoveredKeys[$key]),'Distinct recovered programme and research identity: '.$key);$recoveredIds[$id]=true;$recoveredKeys[$key]=true;check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['application_status']??'')==='not_submitted','Recovered evidence stays private and unsubmitted');}}
check(count($recoveredIds)===9,'All newly recovered, affirmative-eligibility research records are discoverable.');
$international=array_values(array_filter($batches,static fn($b)=>$b['file']==='international-personal-opportunities-reviewed-20261208.json'))[0];
check(count($international['items'])===6&&count($international['screening'])===5,'Six new international personal opportunities and five screening records are retained privately.');
$internationalById=array_column($international['items'],null,'canonical_programme_id');
check(array_keys($internationalById)===['US:WENNER-GREN:WADSWORTH-AFRICAN-2027','GLOBAL:INTERNET-SOCIETY-FELLOWSHIP-2027','FR:FRANCE-EXCELLENCE-EIFFEL:2027','RO:AUF:EUGEN-IONESCU:2026-2027','US:WENNER-GREN:FEJOS-PUBLIC-MEDIA:2027','US:WENNER-GREN:ENGAGED-RESEARCH-GRANT:2027'],'New exact programme identities are unique and source-specific.');
foreach($international['items']as$item)check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['application_status']??'')==='not_submitted'&&($item['indexed_source_rechecked_at']??'')==='2026-12-08','New international research remains explicitly Africa-eligible, private and unsubmitted.');
$wadsworth=$internationalById['US:WENNER-GREN:WADSWORTH-AFRICAN-2027'];
check($wadsworth['deadline']==='2026-12-15'&&str_contains($wadsworth['benefits'],'USD 20,000')&&str_contains($wadsworth['eligibility'],'citizens and residents of an African country'),'Wadsworth amount, deadline and African citizenship/residence rule retained.');
$isoc=$internationalById['GLOBAL:INTERNET-SOCIETY-FELLOWSHIP-2027'];
check($isoc['deadline']==='2026-12-18'&&str_contains($isoc['eligibility'],'before 22 November 2026')&&opportunity_editorial_research_apply_url($isoc)==='','Internet Society pre-enrolment gate is explicit and no unverified direct application URL is invented.');
$eiffel=$internationalById['FR:FRANCE-EXCELLENCE-EIFFEL:2027'];
check($eiffel['deadline']==='2027-01-06'&&str_contains($eiffel['benefits'],'Tuition fees are not covered by the Eiffel programme')&&str_contains($eiffel['steps'],'institution submits')&&str_contains($eiffel['steps'],'student cannot submit directly'),'Eiffel institution-only submission and tuition exclusion are explicit.');
$auf=$internationalById['RO:AUF:EUGEN-IONESCU:2026-2027'];
check($auf['deadline']==='2026-12-15'&&str_contains($auf['eligibility'],'French')&&str_contains($auf['countries'],'Kenya is not listed'),'AUF French dossier and OIF/AUF country restriction are explicit.');
$fejos=$internationalById['US:WENNER-GREN:FEJOS-PUBLIC-MEDIA:2027'];
check($fejos['deadline']==='2027-05-01'&&str_contains($fejos['benefits'],'USD 80,000')&&str_contains($fejos['eligibility'],'final post-production')&&$fejos['open_date']==='','Fejos remains forthcoming and final-post-production-only.');
$engaged=$internationalById['US:WENNER-GREN:ENGAGED-RESEARCH-GRANT:2027'];
check($engaged['deadline']==='2027-08-01'&&str_contains($engaged['benefits'],'USD 25,000')&&str_contains($engaged['eligibility'],'established community relationship')&&str_contains($engaged['eligibility'],'academic appointment in anthropology'),'Engaged Research Grant retains the partnership and academic eligibility rules.');

$globalDec9=array_values(array_filter($batches,static fn($b)=>$b['file']==='global-personal-opportunities-reviewed-20261209.json'))[0];
check(count($globalDec9['items'])===3&&count($globalDec9['screening'])===1,'Three newly reviewed global fellowships and one healthtech verification hold are retained privately.');
$globalDec9ById=array_column($globalDec9['items'],null,'canonical_programme_id');
check(array_keys($globalDec9ById)===['DE:AVH:HUMBOLDT-RESIDENCY:2027','GLOBAL:OPENAI-FOUNDATION-FELLOWSHIP:2027','GLOBAL:TOR-COMMUNITY-FELLOWSHIP:2027'],'Exact global fellowship identities are unique and source-specific.');
foreach($globalDec9['items']as$item)check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['application_status']??'')==='not_submitted'&&($item['indexed_source_rechecked_at']??'')==='2026-12-09','New global research stays Africa-eligible, private and unsubmitted.');
$humboldt=$globalDec9ById['DE:AVH:HUMBOLDT-RESIDENCY:2027'];
check($humboldt['deadline']==='2026-12-14'&&str_contains($humboldt['eligibility'],'social entrepreneurs')&&str_contains($humboldt['eligibility'],'must not currently hold an academic position')&&str_contains($humboldt['benefits'],'travel allowance'),'Humboldt civil-society category, blue-planet relevance and funded residency are explicit.');
$openaiFellow=$globalDec9ById['GLOBAL:OPENAI-FOUNDATION-FELLOWSHIP:2027'];
check($openaiFellow['deadline']==='2027-01-06'&&str_contains($openaiFellow['eligibility'],'at least two years')&&str_contains($openaiFellow['eligibility'],'do not sponsor visas')&&str_contains($openaiFellow['countries'],'Kenya')&&str_contains($openaiFellow['benefits'],'full-time paid employment'),'OpenAI Foundation role is conditional on technical experience, work authorisation and host match.');
$torFellow=$globalDec9ById['GLOBAL:TOR-COMMUNITY-FELLOWSHIP:2027'];
check($torFellow['deadline']==='2026-12-17'&&str_contains($torFellow['benefits'],'USD 500 per month')&&str_contains($torFellow['eligibility'],'Kenya')&&str_contains($torFellow['eligibility'],'two references'),'Tor fellowship retains country-of-origin, digital-rights and reference requirements.');
$eabHolds=array_values(array_filter($globalDec9['screening'],static fn($r)=>$r['group']==='Verification hold'));
check(count($eabHolds)===1&&str_contains($eabHolds[0]['name'],'East Africa Biodesign')&&$eabHolds[0]['deadline']==='2026-12-13','East Africa Biodesign remains a deadline-sensitive verification hold, not a selectable opportunity.');
$acumenUpdated=null;foreach($batches as$b)foreach($b['items']as$item)if(opportunity_editorial_research_programme($item)==='GLOBAL:ACUMEN-GREEN-RISE-EAST-AFRICA-2027')$acumenUpdated=$item;
check(is_array($acumenUpdated)&&($acumenUpdated['source_verified_at']??'')==='2026-12-09'&&str_contains($acumenUpdated['eligibility'],'five full-time employees')&&str_contains($acumenUpdated['eligibility'],'12 months')&&str_contains($acumenUpdated['eligibility'],'five years')&&!str_contains($acumenUpdated['eligibility'],'every 3yr')&&str_contains($acumenUpdated['benefit'],'No personal cash grant'),'Acumen recheck preserves the exact 2027 enterprise gates and removes unsupported cohort restriction.');
$mozillaUpdated=null;foreach($batches as$b)foreach($b['items']as$item)if(opportunity_editorial_research_programme($item)==='US:MOZILLA:2027-28-FELLOWS')$mozillaUpdated=$item;
check(is_array($mozillaUpdated)&&($mozillaUpdated['source_verified_at']??'')==='2026-12-09'&&$mozillaUpdated['deadline']==='2026-12-17'&&str_contains($mozillaUpdated['benefit'],'USD 100,000 stipend')&&str_contains($mozillaUpdated['eligibility'],'US citizenship is not required')&&str_contains($mozillaUpdated['eligibility'],'bank account in their own name'),'Mozilla recheck retains individual-only tracks, grant-receipt and public-benefit rules.');
$awfUpdated=null;foreach($batches as$b)foreach($b['items']as$item)if(opportunity_editorial_research_programme($item)==='AFR:AWF-GEOSPATIAL-LEADERS-2027')$awfUpdated=$item;
check(is_array($awfUpdated)&&($awfUpdated['status']??'')==='OPEN_REPORTED_OFFICIAL_PORTAL_NOT_READABLE'&&($awfUpdated['secondary_source_checked_at']??'')==='2026-12-09'&&str_contains($awfUpdated['deadline_note'],'remains unreadable'),'AWF remains explicitly held from primary-source confirmation.');
$globalReviewDates=opportunity_editorial_research_deadline_queue($batches,new DateTimeImmutable('2026-12-09T00:00:00+03:00'));
check(count(array_filter($globalReviewDates,static fn($r)=>in_array($r['title'],[$humboldt['name'],$openaiFellow['name'],$torFellow['name']],true)))===3,'New verified deadline dates enter the owner-only review queue without becoming public calls.');

$holds=array_values(array_filter($international['screening'],static fn($r)=>$r['group']==='Verification hold'));
check(count($holds)===3&&count(array_filter($holds,static fn($r)=>$r['status']==='OFFICIAL_SEARCH_INDEX_AND_RENDERED_PAGE_CONFLICT'))===2,'SVRI and Harvard indexed/live-page conflicts remain held, not selectable.');
check(count(array_filter($holds,static fn($r)=>str_contains($r['name'],'Hunt Fellowship')) )===1,'Hunt full proposals remain invitation-only after the Letter of Interest deadline.');
check(count(array_filter($international['screening'],static fn($r)=>$r['group']==='Excluded'&&str_contains($r['name'],'Anthropology and Black Experiences')))===1,'US-citizen/permanent-resident-only Wenner-Gren programme is not mislisted as Africa-wide.');

$existingCommonwealth=array_values(array_filter($international['screening'],static fn($r)=>$r['group']==='Existing programme / duplicate avoided'));
check(count($existingCommonwealth)===1&&str_contains($existingCommonwealth[0]['name'],'Commonwealth Shared Scholarships'),'Existing Commonwealth public listing is rechecked without duplication.');

$intakeExpected=['FR:MOPGA-2027-POSTDOC','UK:LMS-MARM-2026-27-R8','UK:LMS-MATHS-AFRICA-2027-JAN','IS:UNIVERSITY-ICELAND-MASTERS-TUITION-WAIVER-2027-28'];$intakeSeen=[];
foreach($batches as$b)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);
    if(!in_array($id,$intakeExpected,true))continue;
    check(!isset($intakeSeen[$id]),'Rechecked intake remains unique: '.$id);$intakeSeen[$id]=true;
    $selection=opportunity_editorial_research_selection(opportunity_editorial_research_ref($b['file'],$item));
    $prefill=opportunity_editorial_research_prefill($selection);
    check($prefill['verified_on']===''&&$prefill['deadline']===''&&$prefill['deadline_date']===''&&$prefill['deadline_mode']==='unknown','Indexed evidence does not preapprove a public deadline.');
    check(str_contains($prefill['verification_notes'],'indexed_source_rechecked_at: 2026-12-07')&&str_contains($prefill['verification_notes'],'verification_hold:'),'Private notes retain evidence date and verification hold.');
    check(($item['research_only_not_public']??false)===true&&($item['application_status']??'')==='not_submitted','Research only; no application action.');
    if($id==='FR:MOPGA-2027-POSTDOC'){
        check($prefill['apply_url']==='https://campusfrance.smapply.io/prog/mopga_2027/'&&str_contains($prefill['verification_notes'],'open_date: 2026-09-15')&&str_contains($prefill['verification_notes'],'deadline_eat: 2026-12-16 01:59 EAT')&&str_contains($prefill['verification_notes'],'Direct URL retrieval was unavailable'),'Portal route and local time retained without claiming direct form verification.');
    }
    if($id==='UK:LMS-MATHS-AFRICA-2027-JAN')check(str_contains($prefill['eligibility'],'current PhD students are ineligible')&&str_contains($prefill['eligibility'],'not researchers who already hold a doctorate')&&str_contains($prefill['benefits'],'Institutional payment only'),'Correct doctorate eligibility and institutional payment.');
    if($id==='IS:UNIVERSITY-ICELAND-MASTERS-TUITION-WAIVER-2027-28')check($item['status']==='ANNOUNCED_OPENS_2026-12-15'&&str_contains($prefill['verification_notes'],'open_date: 2026-12-15')&&str_contains($prefill['verification_notes'],'outdated August 2026 arrival notice'),'Future intake and stale arrival notice retained.');
}
check(count($intakeSeen)===4,'All four corroborated records retained.');
check(opportunity_editorial_research_apply_url(['application_url'=>'javascript:alert(1)','apply_url'=>'https://example.org/apply'])==='https://example.org/apply','Unsafe primary application route rejected; safe alternate retained.');
check(opportunity_editorial_research_apply_url(['application_url'=>'https://127.0.0.1/apply'])==='','Unsafe private network application route rejected.');
check(opportunity_editorial_research_apply_url(['official_url'=>'https://example.org/call'])==='','An official source alone is not a distinct application route.');


$specialistFiles=['global-raptor-kenya-personal-opportunities-reviewed-20261206.json'=>1,'unesco-ai-economy-fao-personal-opportunities-reviewed-20261206.json'=>3];
$specialistExpected=[
    'US:HAWKWATCH-GRRCG-2027'=>['global-raptor-kenya-personal-opportunities-reviewed-20261206.json','2026-12-31','OPEN_REQUIRES_CURRENT_PRIMARY_APPLICATION_READBACK'],
    'UNESCO:PMU-FUTURES-SCIENCE-2027'=>['unesco-ai-economy-fao-personal-opportunities-reviewed-20261206.json','2027-03-31','OPEN'],
    'US:MICROSOFT-AIEI-CALL4-2026'=>['unesco-ai-economy-fao-personal-opportunities-reviewed-20261206.json','2026-12-31','OPEN_OFFICIAL_CURRENT_DEC31_WITH_LOCALE_CONFLICT'],
    'FAO:LEAP-PIG-SUPPLYCHAIN-TAG-2026'=>['unesco-ai-economy-fao-personal-opportunities-reviewed-20261206.json','2026-12-31','OPEN'],
];
foreach($specialistFiles as$file=>$count)check(($counts[$file]??0)===$count,'Exact recovered specialist source count: '.$file);
$specialistSeen=[];
foreach($batches as$b)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);
    if($id===null||!isset($specialistExpected[$id]))continue;
    [$file,$date,$status]=$specialistExpected[$id];
    check($b['file']===$file&&!isset($specialistSeen[$id]),'Specialist programme is preserved once: '.$id);
    $specialistSeen[$id]=true;
    check(($item['indexed_source_rechecked_at']??'')==='2026-12-07'&&trim((string)($item['indexed_source_readback']??''))!==''&&trim((string)($item['verification_hold']??''))!=='','New indexed source evidence and direct-verification hold retained separately: '.$id);
    check(opportunity_editorial_research_review_date($item)===$date&&($item['status']??'')===$status,'Specialist review date and original source hold retained: '.$id);
    check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['application_status']??'')==='not_submitted','Specialist research is not a published or submitted application.');
    $selection=opportunity_editorial_research_selection(opportunity_editorial_research_ref($b['file'],$item));
    $prefill=opportunity_editorial_research_prefill($selection);
    check($prefill['source_url']!==''&&$prefill['deadline_mode']==='unknown'&&$prefill['deadline']===''&&$prefill['deadline_date']===''&&$prefill['verified_on']==='','Recovered source cannot preapprove publication or invent a deadline.');
    if($id==='US:HAWKWATCH-GRRCG-2027')check(str_contains($prefill['verification_notes'],'deadline_note:')&&str_contains($prefill['verification_notes'],'old archived page snapshot'),'Archived-versus-current source discrepancy must remain visible to the reviewer.');
    if($id==='US:MICROSOFT-AIEI-CALL4-2026')check(str_contains($prefill['verification_notes'],'source_conflict:')&&str_contains($prefill['verification_notes'],'deadline_time: 18:00 Pacific Time'),'Conflicting dates and stated source timezone are retained as unverified review notes.');
    if($id==='FAO:LEAP-PIG-SUPPLYCHAIN-TAG-2026')check(str_contains($prefill['benefits'],'NO salary')&&str_contains($prefill['verification_notes'],'type: expert_roster'),'Unpaid FAO advisory work retains its original type and cannot be represented as a paid award.');
}
check(count($specialistSeen)===4,'All four specialist programme identities are discoverable.');

$specialistMixed=array_values(array_filter($batches,static fn($b)=>$b['file']==='unesco-ai-economy-fao-personal-opportunities-reviewed-20261206.json'))[0];
check(count($specialistMixed['items'])===3&&count($specialistMixed['screening'])===5,'Mixed specialist batch retains its three selectable leads and all two exclusions plus three duplicate cross-references.');
check(count(array_filter($specialistMixed['screening'],static fn($r)=>$r['group']==='Excluded'))===2,'Historical exclusions remain separately identified.');
check(count(array_filter($specialistMixed['screening'],static fn($r)=>$r['group']==='Existing programme / duplicate avoided'))===3,'Canonical duplicate research remains visible without becoming selectable.');
$moldovaMixed=array_values(array_filter($batches,static fn($b)=>$b['file']==='moldova-personal-opportunities-reviewed-20261205.json'))[0];
check(count($moldovaMixed['screening'])>=3&&$moldovaMixed['screening'][0]['source_url']==='https://www.erasmusplus.md/en/students','Legacy url-based local exclusion source is retained safely.');
$screeningFixture=opportunity_editorial_research_mixed_screening(['excluded'=>[['name'=>'Wrong scope','reason'=>'Not eligible','official_url'=>'javascript:alert(1)']], 'exclusions'=>[['name'=>'Wrong scope','reason'=>'Other round']], 'existing_not_duplicated'=>[['canonical_programme_id'=>'FIXTURE:OTHER','note'=>'Already reviewed','file'=>'fixture.json']]]);
check(count($screeningFixture)===3&&$screeningFixture[0]['source_url']===''&&$screeningFixture[2]['programme']==='FIXTURE:OTHER','Retain distinct screening evidence, reject unsafe link, preserve duplicate identity.');
foreach($screeningFixture as$screen)check(!array_key_exists('ref',$screen)&&!array_key_exists('africa_benefit_verified',$screen),'Screening is evidence, not a selectable draft reference.');
$screeningOnlyBatch=[['name'=>'Fixture','file'=>'fixture.json','items'=>[],'screening'=>$screeningFixture]];
check(opportunity_editorial_research_programme_index($screeningOnlyBatch)===[]&&opportunity_editorial_research_deadline_queue($screeningOnlyBatch)===[],'Mixed screening metadata cannot enter eligibility, duplicate or date-review queues.');
$europeScreen=array_values(array_filter($batches,static fn($b)=>$b['file']==='europe-africa-specialist-personal-opportunities-reviewed-20261206.json'))[0];
$urgentRows=array_values(array_filter($europeScreen['screening'],static fn($r)=>$r['group']==='Verification hold'));
check(count($europeScreen['items'])===3&&array_column($urgentRows,'programme')===['INT:IWMF-KIM-WALL-2027','INT:D-PRIZE-2026'],'Both historical urgent holds retained without adding selectable research.');
$iceScreen=array_values(array_filter($batches,static fn($b)=>$b['file']==='iceland-personal-opportunities-reviewed-20261206.json'))[0];
$iceDuplicates=array_values(array_filter($iceScreen['screening'],static fn($r)=>$r['group']==='Existing programme / duplicate avoided'));
$iceUnverified=array_values(array_filter($iceScreen['screening'],static fn($r)=>$r['group']==='Africa eligibility not verified'));
check(count($iceScreen['items'])===1&&count($iceDuplicates)===5&&count($iceUnverified)===1,'Iceland retains five cross-references and one unverified nomination route, with the original selectable count.');
check($iceDuplicates[0]['source_file']==='app/content/estonia-personal-opportunities-reviewed-20261205.json'&&$iceDuplicates[0]['source_url']==='https://each.ut.ee/EACH/admission-requirements/'&&str_contains($iceDuplicates[0]['reason'],'first admission period'),'Historical aliases retain reference file, safe official link and next action.');
check($iceUnverified[0]['programme']==='IS:GRO-LRT-PARTNER-NOMINATION-WATCH'&&$iceUnverified[0]['reason']!=='','Unverified nomination evidence remains visible without draft eligibility.');
foreach(array_merge($urgentRows,$iceDuplicates,$iceUnverified)as$screen)check(!array_key_exists('ref',$screen)&&!array_key_exists('africa_benefit_verified',$screen),'Retained screening evidence never becomes a draft selection.');
$aliasFixture=opportunity_editorial_research_mixed_screening(['existing_items_not_duplicated'=>[['key'=>'legacy-key','existing_file'=>'source.json','source_confirmed'=>'https://127.0.0.1/x','next_action'=>'Review original']], 'urgent_holds'=>[['canonical_programme_id'=>'FIXTURE:HOLD','name'=>'Unverified call','deadline'=>'2026-12-10']]], [['name'=>'Unknown eligibility','africa_benefit_verified'=>'pending','eligibility'=>'No established route']]);
check(count($aliasFixture)===3&&$aliasFixture[0]['source_url']===''&&$aliasFixture[0]['source_file']==='source.json'&&$aliasFixture[2]['reason']==='No established route','Alias normalization rejects unsafe URL, preserves source references and unresolved eligibility.');
check(opportunity_editorial_research_deadline_queue([['name'=>'Screening','file'=>'fixture.json','items'=>[],'screening'=>$aliasFixture]],new DateTimeImmutable('2026-12-07T00:00:00+03:00'))===[],'Even urgent screening dates never enter the selectable review queue.');

$researchView=(string)file_get_contents(dirname(__DIR__).'/views/write/opportunity_research.php');
check(str_contains($researchView,'Review recorded application route')&&str_contains($researchView,'availability requires independent verification')&&str_contains($researchView,"'open_date','open_time'"),'Private UI exposes opening dates and recorded application route, not live acceptance.');
check(str_contains($researchView,'Screening history')&&str_contains($researchView,'source_conflict')&&str_contains($researchView,'deadline_note')&&str_contains($researchView,'No matching local record'),'Private research UI exposes screening history, conflict evidence and reconciliation status.');

$chatFile='chat-shared-fellowships-personal-opportunities-reviewed-20261206.json';
check(($counts[$chatFile]??0)===2,'Both chat-shared personal fellowship sources are discoverable.');
$chatExpected=['US:ROBERTSON-GLOBAL-GOVERNANCE-LEADERSHIP-LAB-2027'=>'2027-01-08','AFRICA:ARUA-EARLY-CAREER-RESEARCH-FELLOWSHIP-COHORT-3-2027'=>'2027-02-15'];
$chatMatches=[];
foreach($batches as$b)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);
    if($id===null||!isset($chatExpected[$id]))continue;
    check($b['file']===$chatFile&&!isset($chatMatches[$id]),'Shared fellowship canonical programme has no duplicate reviewed intake.');
    $chatMatches[$id]=true;
    check(opportunity_editorial_research_review_date($item)===$chatExpected[$id]&&($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['application_status']??'')==='not_submitted','Preserved date-only fellowship review hint, eligibility and private/unsubmitted status.');
    $selection=opportunity_editorial_research_selection(opportunity_editorial_research_ref($b['file'],$item));
    $prefill=opportunity_editorial_research_prefill($selection);
    check($prefill['deadline_mode']==='unknown'&&$prefill['deadline']===''&&$prefill['deadline_date']===''&&$prefill['verified_on']==='','Private fellowship review cannot pre-verify publication dates.');
}
check(count($chatMatches)===2,'Both exact fellowship programme identities retained.');
$index=opportunity_editorial_research_programme_index($batches);
check(is_array($index),'Canonical eligible programme ID index still functions.');
$usFiles=['us-states-12-16'=>5,'us-states-17-21'=>8,'us-states-22-26'=>7,'us-states-27-31'=>10,'us-states-32-36'=>8,'us-states-37-41'=>9,'us-states-42-46'=>11,'us-states-47-50'=>10,'us-states-01-36'=>9,'us-new-york-arts'=>7];$usIds=[];$usKeys=[];
foreach($usFiles as$range=>$nExpected){$file=$range.'-personal-opportunities-reviewed-20261206.json';check(($counts[$file]??0)===$nExpected,'Exact preserved US research batch: '.$file);foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){$id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);check($id!==null&&!isset($usIds[$id])&&!isset($usKeys[$key]),'Unique US programme and research identity: '.$key);$usIds[$id]=true;$usKeys[$key]=true;check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','US source records remain private and unsubmitted.');}}
check(count($usIds)===84,'All ten reviewed US batches and sector backfills retained.');
$canadaFile='canada-personal-opportunities-reviewed-20261206.json';check(($counts[$canadaFile]??0)===12,'All twelve Canadian individual research records retained.');
$canadaIds=[];foreach($batches as$b)if($b['file']===$canadaFile)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
    check($id!==null&&!isset($canadaIds[$id])&&!isset($usIds[$id])&&!isset($usKeys[$key]),'Distinct Canadian programme: '.$key);$canadaIds[$id]=true;
    check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Canadian source remains private and unsubmitted.');
}
check(count($canadaIds)===12,'Canadian research does not duplicate the US programme identifiers.');
$auCounts=['australia-personal-opportunities-reviewed-20261206.json'=>5,'australia-states-01-03-personal-opportunities-reviewed-20261206.json'=>10,'australia-states-04-08-personal-opportunities-reviewed-20261206.json'=>7];
$auIds=[];foreach($auCounts as$file=>$n){check(($counts[$file]??0)===$n,'Australian research source preserved: '.$file);foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){$id=opportunity_editorial_research_programme($item);check($id!==null&&!isset($auIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id]),'Distinct Australian programme');$auIds[$id]=true;check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Australian research remains private and unsubmitted');}}
check(count($auIds)===22&&!isset($auIds['AU:AUSTRALIAN-VOLUNTEERS:KENYA-INELIGIBLE:2026']),'All 22 eligible or conditional Australian research rows retained, nationality-restricted volunteer route excluded.');
$extraResearch=['canada-provinces-personal-opportunities-reviewed-20261206.json'=>2,'new-zealand-personal-opportunities-reviewed-20261206.json'=>18];
$extraIds=[];$extraKeys=[];
foreach($extraResearch as$file=>$n){check(($counts[$file]??0)===$n,'Latest Canadian and New Zealand research preserved: '.$file);foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
    check($id!==null&&!isset($extraIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraKeys[$key]),'Distinct additional research programme: '.$key);
    $extraIds[$id]=true;$extraKeys[$key]=true;
    check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Additional research remains private and unsubmitted.');
}}
check(count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)===138,'All 138 named country-batch records remain present.');
$japanFile='japan-personal-opportunities-reviewed-20261206.json';check(($counts[$japanFile]??0)===16,'All sixteen Japanese research records retained.');
$japanIds=[];foreach($batches as$b)if($b['file']===$japanFile)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);
    check($id!==null&&!isset($japanIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id]),'Distinct Japanese programme identifier.');
    $japanIds[$id]=true;
    check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Japanese research stays private and unsubmitted.');
}
check(count($japanIds)===16&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)===154,'All 154 named country-batch records retained.');
$asiaCounts=['hong-kong-personal-opportunities-reviewed-20261206.json'=>4,'indonesia-personal-opportunities-reviewed-20261206.json'=>3,'malaysia-personal-opportunities-reviewed-20261206.json'=>3,'philippines-personal-opportunities-reviewed-20261206.json'=>1,'qatar-personal-opportunities-reviewed-20261206.json'=>1,'saudi-arabia-personal-opportunities-reviewed-20261206.json'=>3,'singapore-personal-opportunities-reviewed-20261206.json'=>2,'thailand-personal-opportunities-reviewed-20261206.json'=>4,'united-arab-emirates-personal-opportunities-reviewed-20261206.json'=>3,'vietnam-personal-opportunities-reviewed-20261206.json'=>2,'south-korea-personal-opportunities-reviewed-20261206.json'=>14,'china-personal-opportunities-reviewed-20261206.json'=>3,'taiwan-personal-opportunities-reviewed-20261206.json'=>1];
$asiaIds=[];$asiaKeys=[];
foreach($asiaCounts as$file=>$n){check(($counts[$file]??0)===$n,'Exact preserved Asian individual research batch: '.$file);foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
    $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
    check($id!==null&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($asiaKeys[$key]),'Distinct Asia research programme: '.$key);
    $asiaIds[$id]=true;$asiaKeys[$key]=true;
    check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Asian research remains private and unsubmitted.');
}}
check(count($asiaIds)===44&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)===198,'All 198 named country-batch records retained.');
$additionalCounts=['bangladesh-personal-opportunities-reviewed-20261206.json'=>2,'bhutan-personal-opportunities-reviewed-20261206.json'=>1,'india-personal-opportunities-reviewed-20261206.json'=>4,'international-bridges-personal-opportunities-reviewed-20261206.json'=>4,'nepal-personal-opportunities-reviewed-20261206.json'=>3,'pakistan-personal-opportunities-reviewed-20261206.json'=>2,'sri-lanka-personal-opportunities-reviewed-20261206.json'=>1];
$additionalIds=[];$additionalKeys=[];
foreach($additionalCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact preserved additional individual research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
        check($id!==null&&!isset($additionalIds[$id])&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($asiaKeys[$key])&&!isset($additionalKeys[$key]),'Distinct additional programme: '.$key);
        $additionalIds[$id]=true;$additionalKeys[$key]=true;
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Additional research remains private and unsubmitted.');
    }
}
check(count($additionalIds)===17&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)===215,'All 215 named country-batch research records retained.');
$centralAndGlobalCounts=['kazakhstan-personal-opportunities-reviewed-20261206.json'=>1,'kyrgyzstan-personal-opportunities-reviewed-20261206.json'=>1,'uzbekistan-personal-opportunities-reviewed-20261206.json'=>1,'global-grassroots-personal-opportunities-reviewed-20261206.json'=>1];
$centralAndGlobalIds=[];$centralAndGlobalKeys=[];
foreach($centralAndGlobalCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact latest Central Asian and global research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
        check($id!==null&&!isset($centralAndGlobalIds[$id])&&!isset($additionalIds[$id])&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($asiaKeys[$key])&&!isset($additionalKeys[$key])&&!isset($centralAndGlobalKeys[$key]),'Distinct Central Asian or global programme: '.$key);
        $centralAndGlobalIds[$id]=true;$centralAndGlobalKeys[$key]=true;
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Central Asian and global research remains private and unsubmitted.');
    }
}
check(count($centralAndGlobalIds)===4&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)+count($centralAndGlobalIds)===219,'All 219 named country-batch research records retained.');
$caucasusAndConservationCounts=['armenia-personal-opportunities-reviewed-20261206.json'=>3,'azerbaijan-personal-opportunities-reviewed-20261206.json'=>3,'georgia-personal-opportunities-reviewed-20261206.json'=>1,'global-conservation-personal-opportunities-reviewed-20261206.json'=>2];
$caucasusIds=[];$caucasusKeys=[];
foreach($caucasusAndConservationCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact preserved Caucasus or conservation research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
        check($id!==null&&!isset($caucasusIds[$id])&&!isset($centralAndGlobalIds[$id])&&!isset($additionalIds[$id])&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($asiaKeys[$key])&&!isset($additionalKeys[$key])&&!isset($centralAndGlobalKeys[$key])&&!isset($caucasusKeys[$key]),'Distinct Caucasus or conservation programme: '.$key);
        $caucasusIds[$id]=true;$caucasusKeys[$key]=true;
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Caucasus and conservation research remains private and unsubmitted.');
    }
}
check(count($caucasusIds)===9&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)+count($centralAndGlobalIds)+count($caucasusIds)===228,'All 228 named country-batch research records retained.');
$middleEastCounts=['bahrain-personal-opportunities-reviewed-20261206.json'=>3,'global-isdb-kenya-personal-opportunities-reviewed-20261206.json'=>1,'kuwait-personal-opportunities-reviewed-20261206.json'=>1,'oman-personal-opportunities-reviewed-20261206.json'=>2,'turkiye-personal-opportunities-reviewed-20261206.json'=>3];
$middleEastIds=[];$middleEastKeys=[];
foreach($middleEastCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact preserved Middle East research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
        check($id!==null&&!isset($middleEastIds[$id])&&!isset($caucasusIds[$id])&&!isset($centralAndGlobalIds[$id])&&!isset($additionalIds[$id])&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($asiaKeys[$key])&&!isset($additionalKeys[$key])&&!isset($centralAndGlobalKeys[$key])&&!isset($caucasusKeys[$key])&&!isset($middleEastKeys[$key]),'Distinct Middle East programme: '.$key);
        $middleEastIds[$id]=true;$middleEastKeys[$key]=true;
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Middle East research remains private and unsubmitted.');
    }
}
check(count($middleEastIds)===10&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)+count($centralAndGlobalIds)+count($caucasusIds)+count($middleEastIds)===238,'All 238 named country-batch research records retained.');
$easternMediterraneanCounts=['cyprus-personal-opportunities-reviewed-20261206.json'=>4,'global-refugee-education-personal-opportunities-reviewed-20261206.json'=>2,'iran-personal-opportunities-reviewed-20261206.json'=>1,'israel-personal-opportunities-reviewed-20261206.json'=>2,'lebanon-personal-opportunities-reviewed-20261206.json'=>2];
$easternMediterraneanIds=[];$easternMediterraneanKeys=[];
foreach($easternMediterraneanCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact preserved Eastern Mediterranean and education research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
        check($id!==null&&!isset($easternMediterraneanIds[$id])&&!isset($middleEastIds[$id])&&!isset($caucasusIds[$id])&&!isset($centralAndGlobalIds[$id])&&!isset($additionalIds[$id])&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($easternMediterraneanKeys[$key]),'Distinct named research programme identifier: '.$key);
        $easternMediterraneanIds[$id]=true;$easternMediterraneanKeys[$key]=true;
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Additional research remains private and unsubmitted.');
    }
}
check(count($easternMediterraneanIds)===11&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)+count($centralAndGlobalIds)+count($caucasusIds)+count($middleEastIds)+count($easternMediterraneanIds)===249,'All 249 named country-batch research rows retained; prior European aliases are not new awards.');
$northAfricaCounts=['algeria-personal-opportunities-reviewed-20261206.json'=>1,'morocco-personal-opportunities-reviewed-20261206.json'=>3,'tunisia-personal-opportunities-reviewed-20261206.json'=>1,'egypt-personal-opportunities-reviewed-20261206.json'=>1];
$northAfricaIds=[];$northAfricaKeys=[];
foreach($northAfricaCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact retained North Africa research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);$key=opportunity_editorial_research_identity($item);
        check($id!==null&&!isset($northAfricaIds[$id])&&!isset($easternMediterraneanIds[$id])&&!isset($middleEastIds[$id])&&!isset($caucasusIds[$id])&&!isset($centralAndGlobalIds[$id])&&!isset($additionalIds[$id])&&!isset($asiaIds[$id])&&!isset($usIds[$id])&&!isset($canadaIds[$id])&&!isset($auIds[$id])&&!isset($extraIds[$id])&&!isset($japanIds[$id])&&!isset($northAfricaKeys[$key]),'Distinct named North African programme: '.$key);
        $northAfricaIds[$id]=true;$northAfricaKeys[$key]=true;
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','North African research remains private and unsubmitted.');
    }
}
check(count($northAfricaIds)===6&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)+count($centralAndGlobalIds)+count($caucasusIds)+count($middleEastIds)+count($easternMediterraneanIds)+count($northAfricaIds)===255,'All 255 named country-batch research rows retained.');
$professionalCounts=['east-africa-professional-and-venture-personal-opportunities-reviewed-20261206.json'=>3,'global-kenya-expert-personal-opportunities-reviewed-20261206.json'=>1];
$professionalIds=[];$professionalRows=[];
foreach($professionalCounts as$file=>$n){
    check(($counts[$file]??0)===$n,'Exact preserved professional research batch: '.$file);
    foreach($batches as$b)if($b['file']===$file)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);
        check($id!==null&&!isset($professionalIds[$id]),'Distinct retained professional source row: '.$id);
        $professionalIds[$id]=true;$professionalRows[$id]=['file'=>$file,'item'=>$item,'identity'=>opportunity_editorial_research_identity($item)];
        check(($item['africa_benefit_verified']??false)===true&&($item['research_only_not_public']??false)===true&&($item['publication_status']??'')==='private_research_not_live'&&($item['application_status']??'')==='not_submitted','Professional research remains private and unsubmitted.');
    }
}
check(count($professionalIds)===4&&count($usIds)+count($canadaIds)+count($auIds)+count($extraIds)+count($japanIds)+count($asiaIds)+count($additionalIds)+count($centralAndGlobalIds)+count($caucasusIds)+count($middleEastIds)+count($easternMediterraneanIds)+count($northAfricaIds)+count($professionalIds)===259,'All 259 named research rows retained; aliases are not new awards.');
$acumen=$professionalRows['GLOBAL:ACUMEN-GREEN-RISE-EAST-AFRICA-2027'];
check($acumen['identity']==='waithaka:us:ny:acumen-greenrise-east-2027'&&opportunity_editorial_research_duplicate($acumen,[['id'=>'existing-acumen','kind'=>'opportunity','research_origin'=>['identity'=>'waithaka:us:ny:acumen-greenrise-east-2027'],'fields'=>['title'=>'Earlier Acumen review']]],$index)==='existing-acumen','Acumen update reconciles the earlier canonical draft.');
$dprize=$professionalRows['GLOBAL:DPRIZE-2026-EXTENSION'];
check(opportunity_editorial_research_duplicate($dprize,[['id'=>'existing-dprize','kind'=>'opportunity','slug'=>'d-prize-2026-27','fields'=>['title'=>'Earlier D-Prize review']]],$index)==='existing-dprize','D-Prize extension reconciles the existing listing and never becomes a new unrestricted call.');
check(str_contains($professionalRows['GLOBAL:CAMBRIDGE-AFRICA-CLIMATE-2026-27']['item']['canonical_handling'],'not a personal scholarship'),'Institution-dependent grant remains subject to routing review.');

$libyaFile='libya-personal-opportunities-reviewed-20261206.json';
$libya=array_values(array_filter($batches,static fn($b)=>$b['file']===$libyaFile));
check(count($libya)===1&&$libya[0]['items']===[]&&count($libya[0]['excluded'])===2,'Libya exclusion-only screening retained without selectable drafts.');
check(!isset(opportunity_editorial_research_programme_index($libya)[$libyaFile])&&opportunity_editorial_research_deadline_queue($libya)===[],'Libya exclusions cannot enter programme or date queues.');
foreach(['iraq'=>2,'palestine'=>2,'syria'=>1,'yemen'=>1]as$market=>$n){
    $file=$market.'-personal-opportunities-reviewed-20261206.json';
    $batch=array_values(array_filter($batches,static fn($b)=>$b['file']===$file));
    check(count($batch)===1&&$batch[0]['items']===[]&&count($batch[0]['excluded'])===$n,'Exclusion-only screening remains visible and non-selectable: '.$market);
    check(!isset(opportunity_editorial_research_programme_index($batch)[$file])&&opportunity_editorial_research_deadline_queue($batch)===[],'Excluded calls cannot become drafts or deadline candidates.');
}
$cyprusNewFile='cyprus-personal-opportunities-reviewed-20261206.json';
$cyprusNew=array_values(array_filter($batches,static fn($b)=>$b['file']===$cyprusNewFile))[0];
foreach(['CY:CYPRUSAID-UOL-SPRING-2027'=>['waithaka:cyprus:uol-cyprusaid-2026-27','cyprusaid-university-limassol-scholarships-2026-2027'],'CY:CYI-PHD-FINANCIAL-SUPPORT-2027'=>['waithaka:cyprus:cyi-graduate-merit-scholarships','cyprus-institute-graduate-merit-scholarships']]as$programme=>$identity){
    $matches=array_values(array_filter($cyprusNew['items'],static fn($item)=>opportunity_editorial_research_programme($item)===$programme));
    check(count($matches)===1,'Updated Cyprus research round is retained.');
    $selection=['file'=>$cyprusNewFile,'item'=>$matches[0],'identity'=>opportunity_editorial_research_identity($matches[0])];
    check($selection['identity']===$identity[0]&&opportunity_editorial_research_duplicate($selection,[['id'=>'older-draft','kind'=>'opportunity','research_origin'=>['identity'=>$identity[0]],'fields'=>['title'=>'Older research title']]],$index)==='older-draft','Updated Cyprus research reconciles the earlier draft identity.');
    check(opportunity_editorial_research_duplicate($selection,[['id'=>'canonical','kind'=>'opportunity','slug'=>$identity[1],'fields'=>['title'=>'Existing listing']]],$index)==='canonical','Updated Cyprus research cannot duplicate the earlier canonical slug.');
}
$jordanFile='jordan-personal-opportunities-reviewed-20261206.json';
$jordan=array_values(array_filter($batches,static fn($b)=>$b['file']===$jordanFile));
check(count($jordan)===1&&$jordan[0]['items']===[]&&count($jordan[0]['excluded'])===3,'Jordan exclusion-only screening retained with no draft candidates.');
$jordanData=json_decode((string)file_get_contents(dirname(__DIR__).'/app/content/'.$jordanFile),true,512,JSON_THROW_ON_ERROR);
check($jordan[0]['excluded']===$jordanData['excluded'],'All exact Jordan exclusion evidence preserved.');
check(!isset(opportunity_editorial_research_programme_index($jordan)[$jordanFile])&&opportunity_editorial_research_deadline_queue($jordan)===[],'Exclusions cannot enter programme or date-review selection.');
foreach([array_replace($jordanData,['excluded'=>[]]),array_replace($jordanData,['excluded'=>[['name'=>'Invalid','reason'=>'Unsafe','official_url'=>'javascript:alert(1)']]]),array_replace($jordanData,['publication_state'=>'public'])]as$invalid){
    try{opportunity_editorial_research_exclusions_only($invalid,$jordanFile);check(false,'Invalid empty batch rejected');}catch(RuntimeException){check(true,'Invalid empty batch rejected');}
}
$progressItem=['title'=>'Fixture opportunity','key'=>'fixture:opportunity','canonical_programme_id'=>'FIXTURE:2027','africa_benefit_verified'=>true];
$progressOther=['title'=>'Other fixture','key'=>'fixture:other','africa_benefit_verified'=>true];
$progressBatches=[['file'=>'fixture.json','items'=>[$progressItem,$progressOther]]];
$progressRef=opportunity_editorial_research_ref('fixture.json',$progressItem);
$progressRecord=['id'=>'fixture-record','kind'=>'opportunity','state'=>'draft','research_origin'=>['file'=>'fixture.json','identity'=>'fixture:opportunity'],'fields'=>['title'=>'Edited title','private'=>'secret-must-not-appear']];
$pr=opportunity_editorial_research_progress($progressBatches,[$progressRecord]);
check($pr['counts']===['matched'=>1,'unmatched'=>1,'snapshot_visible'=>0]&&$pr['distinct_records']===1&&$pr['matches'][$progressRef]['id']==='fixture-record','Progress matches existing draft without exposing unrelated data.');
$legacyOrigin=$progressRecord;$legacyOrigin['research_origin']['identity']='FIXTURE:OPPORTUNITY';$legacyOrigin['fields']['title']='Renamed title';
check(opportunity_editorial_research_progress($progressBatches,[$legacyOrigin])['counts']['matched']===1,'Historical mixed-case source keys reconcile to the same programme.');
$progressRecord['state']='published';$progressRecord['public_visible']=true;$progressRecord['public']=['fields'=>['private'=>'secret-must-not-appear']];
$pr=opportunity_editorial_research_progress($progressBatches,[$progressRecord]);check($pr['counts']['snapshot_visible']===1&&!str_contains(json_encode($pr),'secret-must-not-appear'),'Snapshot state is local and only safe identifiers/states are returned.');
$progressRecord['state']='withdrawn';check(opportunity_editorial_research_progress($progressBatches,[$progressRecord])['counts']['snapshot_visible']===0,'Withdrawn record is not counted as a visible snapshot.');


check(opportunity_editorial_research_review_date(['deadline'=>'2027-02-29'])===null,'Impossible dates rejected.');
check(opportunity_editorial_research_review_date(['deadline'=>'2026-12-08','deadline_date'=>'2026-12-09'])===null,'Conflicting dates are not prioritised.');
check(opportunity_editorial_research_review_date(['deadline'=>'2026-12-08','deadline_date'=>'2026-12-08'])==='2026-12-08','Identical explicit dates retained without inventing time.');
check(opportunity_editorial_research_review_date(['deadline'=>'December 8, 2026'])===null,'No inferred calendar date from prose.');
$reviewFixtures=[['file'=>'fixture.json','name'=>'Fixture','items'=>[
['name'=>'Later','africa_benefit_verified'=>true,'deadline'=>'2027-01-05'],
['name'=>'Today conditional','africa_benefit_verified'=>true,'deadline'=>'2026-12-06','status'=>'verification_hold'],
['name'=>'Yesterday','africa_benefit_verified'=>true,'deadline'=>'2026-12-05'],
['name'=>'Outside','africa_benefit_verified'=>true,'deadline'=>'2027-01-06'],
['name'=>'Excluded','africa_benefit_verified'=>false,'deadline'=>'2026-12-06'],
['name'=>'Undated','africa_benefit_verified'=>true]
]]];
$reviewQueue=opportunity_editorial_research_deadline_queue($reviewFixtures,new DateTimeImmutable('2026-12-05T22:00:00Z'));
check(array_column($reviewQueue,'title')===['Today conditional','Later'],'Nairobi today and 30-day inclusive boundary; sorted with excluded and undated records omitted.');
check($reviewQueue[0]['status']==='verification_hold','Research hold retained, not promoted to open.');
check($reviewQueue[0]['ref']===opportunity_editorial_research_ref('fixture.json',$reviewFixtures[0]['items'][1]),'Review queue points at exact private source record.');
$clockExample=['name'=>'Example deadline','deadline'=>'2026-12-17','deadline_at_utc'=>'2026-12-18T07:59:00Z','deadline_eat'=>'2026-12-18 10:59 EAT','africa_benefit_verified'=>true,'application_route_review'=>'Synthetic check'];
$dateOnlyExample=['name'=>'Example date','deadline'=>'2026-12-17','africa_benefit_verified'=>true];
$nextYearExample=['deadline'=>'2027-01-06','deadline_at_utc'=>'2027-01-07T07:59:00Z'];
$pacificRollover=opportunity_editorial_research_deadline_queue([['file'=>'pacific.json','name'=>'Time zones','items'=>[$clockExample,$dateOnlyExample]]],new DateTimeImmutable('2026-12-17T21:01:00Z'));
check(count($pacificRollover)===1&&$pacificRollover[0]['title']===$clockExample['name']&&$pacificRollover[0]['date']==='2026-12-18'&&$pacificRollover[0]['time']==='10:59 EAT','Pacific deadline remains visible in the private queue on its Nairobi closing date.');
check(opportunity_editorial_research_nairobi_hint($nextYearExample)===['date'=>'2027-01-07','time'=>'10:59 EAT'],'January Pacific rollover uses the recorded instant.');
check(opportunity_editorial_research_nairobi_hint($dateOnlyExample)===['date'=>'2026-12-17','time'=>''],'No hour guessed for a date-only fellowship.');
check(opportunity_editorial_research_nairobi_hint(['deadline'=>'2026-12-16','deadline_date'=>'bad'])===null,'Malformed aliases cannot create a queue entry.');
foreach(['2026-12-17T25:00:00Z','2026-12-16T14:00:00+03:00','2026-12-13T18:00:00Z','2026-12-17T07:59:00Z']as$invalidTime){
    check(opportunity_editorial_research_nairobi_hint(array_replace($clockExample,['deadline_at_utc'=>$invalidTime]))===null,'Malformed and conflicting timestamps stay in the ledger only.');
}
$privateSourceFields=opportunity_editorial_research_prefill(['item'=>$clockExample,'file'=>'pacific.json','checked'=>'2026-12-16']);
check($privateSourceFields['deadline_mode']==='unknown'&&$privateSourceFields['verified_on']===''&&$privateSourceFields['deadline']===''&&str_contains($privateSourceFields['verification_notes'],'application_route_review'),'Form checks and timing stay private until editorial verification.');
$usQueue=opportunity_editorial_research_deadline_queue($batches,new DateTimeImmutable('2026-12-06T00:00:00+03:00'));
check(in_array('2026-12-15',array_column($usQueue,'date'),true),'Near-term US priority dates surfaced for source verification.');

// Opening dates remain source-calendar hints and do not change lifecycle.
check(opportunity_editorial_research_opening_date(['open_date'=>'2026-12-15','opening_date'=>'2026-12-15'])==='2026-12-15','Matching opening aliases accepted.');
check(opportunity_editorial_research_opening_date(['open_date'=>'2026-12-15','opening_date'=>'2026-12-16'])===null,'Conflicting opening aliases rejected.');
check(opportunity_editorial_research_opening_date(['open_date'=>'2027-02-29'])===null,'Invalid opening date rejected.');
check(opportunity_editorial_research_opening_date(['open_date'=>'2026-12-15','opening_date'=>'15 December 2026'])===null,'Malformed explicit opening alias rejected.');
check(opportunity_editorial_research_opening_date(['open_date'=>'2026-12-15','deadline'=>'2026-12-14'])===null,'Opening after an explicit closing date rejected.');
check(opportunity_editorial_research_opening_date(['status'=>'OPENS_2026-12-15'])===null,'Never derive an opening date from a status label.');
$openingFixtures=[['file'=>'opening-fixture.json','name'=>'Fixture','items'=>[
    ['name'=>'Future boundary','africa_benefit_verified'=>true,'opening_date'=>'2027-01-05'],
    ['name'=>'Recent boundary','africa_benefit_verified'=>true,'open_date'=>'2026-11-29','status'=>'verification_hold'],
    ['name'=>'Today','africa_benefit_verified'=>true,'open_date'=>'2026-12-06','status'=>'ANNOUNCED'],
    ['name'=>'Too early','africa_benefit_verified'=>true,'open_date'=>'2026-11-28'],
    ['name'=>'Too late','africa_benefit_verified'=>true,'open_date'=>'2027-01-06'],
    ['name'=>'Unverified','africa_benefit_verified'=>'pending','open_date'=>'2026-12-06'],
    ['name'=>'Only status','africa_benefit_verified'=>true,'status'=>'OPENS_2026-12-06'],
    ['name'=>'Conflicting','africa_benefit_verified'=>true,'open_date'=>'2026-12-06','opening_date'=>'2026-12-07'],
    ['name'=>'Same day','africa_benefit_verified'=>true,'open_date'=>'2026-12-06','deadline'=>'2026-12-06'],
],'screening'=>[['name'=>'Not a selectable source','open_date'=>'2026-12-06','africa_benefit_verified'=>true]]]];
$openingBefore=$openingFixtures;
$openingQueue=opportunity_editorial_research_opening_queue($openingFixtures,new DateTimeImmutable('2026-12-05T22:00:00Z'));
check(array_column($openingQueue,'title')===['Recent boundary','Same day','Today','Future boundary'],'Nairobi opening watch inclusive past and future bounds; only eligible explicit dates.');
check(array_column($openingQueue,'timing')===['Earlier recorded date','Recorded today','Recorded today','Forthcoming recorded date'],'Opening labels are temporal only, not lifecycle statuses.');
check($openingQueue[0]['status']==='verification_hold'&&$openingQueue[2]['status']==='ANNOUNCED'&&$openingBefore===$openingFixtures,'Hold and announced status retained with no mutation.');
check($openingQueue[0]['ref']===opportunity_editorial_research_ref('opening-fixture.json',$openingFixtures[0]['items'][1]),'Opening watch points to exact source evidence.');
check(opportunity_editorial_research_opening_queue($screeningOnlyBatch)===[],'Screening records never enter the opening watch.');
$actualOpening=opportunity_editorial_research_opening_queue($batches,new DateTimeImmutable('2026-12-07T00:00:00+03:00'));
$iceOpening=array_values(array_filter($actualOpening,static fn($r)=>$r['ref']===opportunity_editorial_research_ref($iceScreen['file'],$iceScreen['items'][0])));
check(count($iceOpening)===1&&$iceOpening[0]['date']==='2026-12-15'&&$iceOpening[0]['status']==='ANNOUNCED_OPENS_2026-12-15','Iceland upcoming intake discoverable without promoting it to open.');
check(str_contains($researchView,'Opening dates to verify')&&str_contains($researchView,'not confirmation that applications are open'),'Owner interface distinguishes opening hints from verified availability.');



$changed=$post;$changed['content_html'].='<p>Changed</p>';check(count(desk_publish_errors($r,$changed))>0,'Changing text invalidates approval.');
$r2=$r;$r2['creatives']['square']=['asset'=>1,'sha256'=>'different'];check(desk_digest($r2,$post)!==$r['owner_approval'],'Changing creative invalidates approval.');
$r2=$r;$r2['fields']['deadline']=time()-1;check(desk_closed($r2),'Expiry enforced.');
$r2=$r;$r2['state']='withdrawn';check(desk_closed($r2),'Withdrawn records closed.');
$r['fields']['source_excerpt']='Public excerpt';$r['fields']['verification_notes']='Private note';$r['fields']['claims_evidence']='Private evidence';$r['fields']['asset_permissions']='Private permissions';$r['client']=['email'=>'private@example.org'];
$ai=desk_ai_material($r);check(!str_contains(json_encode($ai),'private@example.org')&&!isset($ai['facts']['verification_notes'])&&!isset($ai['facts']['claims_evidence']),'Private contact and evidence omitted from AI.');
check($ai['facts']['source_excerpt']==='Public excerpt','Explicit source excerpt available to consented AI.');
check(str_contains(desk_ai_instructions(),'untrusted')&&str_contains(desk_ai_instructions(),'Never ask for contributions'),'AI trust and commercial policy.');
$submission=desk_fields(['title'=>'Public scholarship tip','organisation'=>'Example university','summary'=>'Submitted for review.','description'=>'Submitted for review.','source_url'=>'https://example.edu/scholarship','apply_url'=>'https://apply.example.edu/form','timezone'=>'Africa/Nairobi','type'=>'scholarship','deadline_mode'=>'unknown'],'opportunity');
$flags=desk_submission_flags($submission);
check(isset($flags['official_source_unverified'])&&isset($flags['eligibility_missing'])&&isset($flags['countries_missing'])&&isset($flags['deadline_unknown'])&&isset($flags['application_domain_differs']),'Public intake receives conservative verification flags.');
$submission['eligibility']='Kenyan graduates';$submission['countries']='Kenya';$submission['deadline_mode']='fixed';$submission['deadline']=time()+86400;
$flags=desk_submission_flags($submission);
check(isset($flags['eligibility_unverified'])&&isset($flags['countries_unverified'])&&isset($flags['deadline_unverified']),'Supplied public facts remain unverified until editorial review.');
$frontController=(string)file_get_contents(dirname(__DIR__).'/index.php');
$redirectCall = strpos($frontController, 'wk_opportunity_migration_target($path, $_GET)');
$redirectExit = strpos($frontController, "if (\$opportunityTarget !== null) { header('Location: '.\$opportunityTarget, true, 301); exit; }");
$deskCall = strpos($frontController, 'if(opportunity_dispatch($path))exit;');
check($redirectCall !== false && $redirectExit !== false && $deskCall !== false && $redirectCall < $redirectExit && $redirectExit < $deskCall, 'Front controller preserves the legacy Writer redirect before dispatching the restored full Opportunities router.');
require_once dirname(__DIR__).'/app/opportunity_migration_redirect.php';
check(wk_opportunity_migration_target('/opportunities', ['type'=>'scholarship']) === null, 'Public Opportunities renders on Waithaka Ndegwa again.');
check(wk_opportunity_migration_target('/write/opportunities', ['token'=>'private']) === '/write/desk/reviews', 'Retired Writer opportunity route stays on-site without private query data.');
check(wk_opportunity_migration_target('/write/desk', []) === null, 'Sponsored Publishing Desk remains independently dispatched.');
$routeSource=(string)file_get_contents(dirname(__DIR__).'/app/publishing_desk_routes.php');
check(str_contains($routeSource,"/write/desk/opportunities")&&str_contains($routeSource,"/write/desk/(opportunity|sponsored)/new")&&str_contains($routeSource,"person_review_required")&&str_contains($routeSource,"/write/desk/research"),'Owner-only separate opportunity inbox, draft route, person approval and read-only research ledger are restored.');
$submitView=(string)file_get_contents(dirname(__DIR__).'/views/desk/submit_opportunity.php');$submitRoutes=(string)file_get_contents(dirname(__DIR__).'/app/publishing_desk_routes.php');$publicIndex=(string)file_get_contents(dirname(__DIR__).'/views/desk/index.php');$writerView=(string)file_get_contents(dirname(__DIR__).'/views/write/desk_edit.php');
check(str_contains($submitView,'public submission → person-eligibility check')&&str_contains($submitView,'organisation-only opportunities will be rejected'),'Public form explains the person-only gated catalogue workflow.');
check(str_contains($submitRoutes,"if(\$path==='/opportunities/suggest')")&&str_contains($submitRoutes,"person_eligible_ack")&&str_contains($submitRoutes,"'applicant_scope'=>'individual'")&&str_contains($submitRoutes,"'state']='submitted'")&&str_contains($submitRoutes,"'ai_review'=>'available_after_authorised_editor_consent'"),'Public intake requires direct individual eligibility, creates a private submitted record and never auto-runs AI.');
require_once dirname(__DIR__).'/app/opportunity_categories.php';
check(str_contains($publicIndex,"/opportunities/suggest")&&str_contains($publicIndex,'For individual applicants.')&&str_contains($publicIndex,'foreach(opportunity_public_categories()')&&(opportunity_public_categories()['grant']??null)==='Individual grants'&&str_contains($publicIndex,'Submit an employment role'),'Shared person-focused category catalogue retains individual grants and distinct employment submission.');
check(str_contains($writerView,'Public catalogue submission')&&str_contains($writerView,'Verification queue'),'Authorised Writer review exposes submission flags.');
$layout=(string)file_get_contents(dirname(__DIR__).'/views/layout.php');$home=(string)file_get_contents(dirname(__DIR__).'/views/home.php');
check(str_contains($layout,'href="<?=url(\'/opportunities\')?>"')&&str_contains($home,'Opportunities for people')&&str_contains($home,'Find an opportunity'),'Opportunities is integrated into primary navigation and the homepage reader journey.');

$paid=$r;$paid['kind']='sponsored';$paid['fields']['sponsored']=true;$paid['fields']['sponsor_name']='Example sponsor';$paid['owner_approval']=desk_digest($paid,$post);$paid['client_approval']=$paid['owner_approval'];
check(count(desk_publish_errors($paid,$post))>0,'No paid publication without payment.');
$order=['id'=>str_repeat('a',32),'quote'=>$q,'state'=>'paid','accepted_hash'=>$q['hash'],'merchant'=>'MERCHANT123'];
check(desk_publish_errors($paid,$post,$order)===[],'Exact owner and client approvals plus accepted paid order.');
$order['paused']=true;check(count(desk_publish_errors($paid,$post,$order))>0,'Paused order cannot publish.');unset($order['paused']);
$proof=['status'=>'completed','reference'=>$order['id'],'currency'=>'KES','minor'=>1800000,'transaction'=>'tx1','merchant'=>'MERCHANT123'];
check(desk_payment_matches($order,$proof),'Exact proof accepted.');
foreach(['status'=>'pending','reference'=>'other','currency'=>'USD','minor'=>1799999,'transaction'=>'','merchant'=>'OTHER']as$key=>$v)check(!desk_payment_matches($order,array_replace($proof,[$key=>$v])),'Reject mismatch '.$key);
$order['payment']=['remote'=>'PAYPALORDER1','fingerprint'=>'fp'];$order['quote']['currency']='USD';$order['quote']['minor']=10000;
$d=['id'=>'PAYPALORDER1','status'=>'COMPLETED','purchase_units'=>[['reference_id'=>$order['id'],'custom_id'=>$order['id'],'payee'=>['merchant_id'=>'MERCHANT123'],'amount'=>['currency_code'=>'USD','value'=>'100.00'],'payments'=>['captures'=>[['id'=>'CAPTURE1','status'=>'COMPLETED','amount'=>['currency_code'=>'USD','value'=>'100.00']]]]]]];
check(desk_paypal_proof($order,$d)['status']==='completed','PayPal authoritative complete capture.');
$d['purchase_units'][0]['payments']['captures'][0]['status']='PENDING';check(desk_paypal_proof($order,$d)['status']==='pending','PayPal pending capture not paid.');
$d['purchase_units'][0]['payee']['merchant_id']='OTHER';rejects(fn()=>desk_paypal_proof($order,$d),'PayPal merchant mismatch.');
$p=desk_pesapal_proof($order,['status_code'=>1,'merchant_reference'=>$order['id'],'currency'=>'USD','amount'=>100,'confirmation_code'=>'MPESA1']);check($p['status']==='completed'&&$p['minor']===10000,'Pesapal authoritative proof.');
check(desk_pesapal_proof($order,['status_code'=>3])['status']==='reversed','Pesapal reversals held for review.');
check(count(desk_banner_presets())===4&&desk_banner_presets()['story']===[1080,1920],'Four ready-to-use creative presets.');
echo 'Publishing desk: '.$n." pure assertions passed.\n";
