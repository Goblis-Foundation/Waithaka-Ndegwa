<?php
declare(strict_types=1);
function url(string $path): string {return 'https://example.test'.$path;}
function desk_path(array $r): string {return '/opportunities/'.$r['slug'];}
function ol_public_record(array $r): array {return $r;}
function ol_directory_match(array $r,string $status,?int $now=null): bool {$now??=time();$f=$r['public']['fields']??$r['fields']??[];$upcoming=(int)($f['opens_at']??0)>$now&&!desk_closed($r,$now);return $status==='upcoming'?$upcoming:(!$upcoming&&!desk_closed($r,$now));}
function desk_public_list(string $kind,bool $includeArchived=false): array {
    $GLOBALS['countryCatalogueReads']=($GLOBALS['countryCatalogueReads']??0)+1;
    return $GLOBALS['countryCatalogueFixture']??[];
}
function desk_closed(array $r,?int $now=null): bool {
    $now??=time();$f=$r['public']['fields']??[];
    if(($f['deadline']??0)>0)return (int)$f['deadline']<=$now;
    if(!empty($f['deadline_date']))return $f['deadline_date']<date('Y-m-d',$now);
    return ($r['state']??'')==='closed';
}
function ol_date_valid(string $date): bool {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);return $d!==false&&$d->format('Y-m-d')===$date;
}
require dirname(__DIR__).'/app/opportunity_countries.php';
$fail=[];
$ok=function(bool $condition,string $label)use(&$fail){if(!$condition)$fail[]=$label;};
$record=function(string $countries,string $eligibility='',array $extra=[]):array{
    return ['slug'=>'fixture','state'=>'published','published_at'=>100,'public'=>['fields'=>array_merge(['countries'=>$countries,'eligibility'=>$eligibility,'conditions'=>'','summary'=>'','description'=>'','deadline'=>null,'deadline_date'=>'','deadline_mode'=>'unknown','title'=>'Fixture'],$extra)]];
};
$kenya=opportunity_country('kenya');$egypt=opportunity_country('egypt');$southSudan=opportunity_country('south-sudan');
$ok($kenya!==null&&$kenya['ssa']===true,'Kenya registry metadata');
$ok(opportunity_country_match($record('Kenya'),$kenya),'Direct Kenya eligibility');
$ok(opportunity_country_match($record('African countries','Open to African startups'),$kenya),'Africa-wide eligibility includes Kenya');
$ok(opportunity_country_match($record('Sub-Saharan Africa'),$kenya),'Sub-Saharan Africa includes Kenya');
$ok(!opportunity_country_match($record('Sub-Saharan Africa'),$egypt),'Sub-Saharan Africa does not automatically include Egypt');
$ok(!opportunity_country_match($record('Africa','Open across Africa except South Sudan'),$southSudan),'Explicit country exclusion wins');
$records=[
    $record('Kenya','',['deadline'=>strtotime('2026-12-15T12:00:00+03:00'),'deadline_mode'=>'fixed','title'=>'Later']),
    $record('Kenya','',['deadline'=>null,'deadline_mode'=>'rolling','title'=>'Rolling']),
    $record('Kenya','',['deadline'=>strtotime('2026-11-20T12:00:00+03:00'),'deadline_mode'=>'fixed','title'=>'Sooner']),
];
opportunity_sort_deadline($records,strtotime('2026-11-05T12:00:00+03:00'));
$ok(array_column(array_column($records,'public'),'fields')[0]['title']==='Sooner','Nearest deadline sorts first');
$ok(array_column(array_column($records,'public'),'fields')[1]['title']==='Later','Later dated opportunity follows');
$ok(array_column(array_column($records,'public'),'fields')[2]['title']==='Rolling','Rolling opportunity follows dated opportunities');
$ok(opportunity_country_seo($kenya,3,true)['robots']==='index,follow','Substantive country page with current listings is indexable');
$ok(opportunity_country_seo($kenya,3,false)['robots']==='noindex,follow','Broad-only country page is not indexed');
$ok(opportunity_country_seo($kenya,0,false)['robots']==='noindex,follow','Empty country page is not indexed');
$niger=opportunity_country('niger');$ok(!opportunity_country_direct_match($record('Nigeria'),$niger),'Niger does not falsely match Nigeria');
$personScholarship=$record('Kenya','Kenyan graduates may apply',['type'=>'scholarship','summary'=>'Funded study for graduates']);
$personScholarship['kind']='opportunity';
$ok(opportunity_person_visible_record($personScholarship),'Scholarship is visible to individual applicants');
$required=$personScholarship;$required['person_eligibility_required']=true;
$required['public']['digest']=str_repeat('a',64);
$ok(!opportunity_person_visible_record($required),'Required individual proof cannot fall back to a keyword match.');
$required['public']['person_eligibility_approval']=str_repeat('b',64);
$ok(!opportunity_person_visible_record($required),'Mismatched proof cannot fall back to legacy heuristic.');
$required['public']['person_eligibility_approval']=$required['public']['digest'];
$ok(opportunity_person_visible_record($required),'Matching exact public proof permits personal discovery.');
$invalidCategory=$required;$invalidCategory['public']['fields']['type']='unknown';
$ok(!opportunity_person_visible_record($invalidCategory),'An invalid stored category cannot be exposed through a legacy or exact eligibility approval.');

$tip=$personScholarship;$tip['intake']=['source'=>'public_submission','person_eligibility'=>'editor_verification_required'];$tip['person_eligibility_approval']=str_repeat('a',64);
$ok(!opportunity_person_visible_record($tip),'Private approval cannot expose an unapproved public submission snapshot');
$tip['public']['digest']=str_repeat('a',64);$tip['public']['person_eligibility_approval']=str_repeat('b',64);
$ok(!opportunity_person_visible_record($tip),'Mismatched public snapshot proof is rejected');
$tip['public']['person_eligibility_approval']=$tip['public']['digest'];
$ok(opportunity_person_visible_record($tip),'Exact approved individual public snapshot is visible');
$tip['person_eligibility_approval']=str_repeat('c',64);
$ok(opportunity_person_visible_record($tip),'A changed private draft does not replace the approved public snapshot');
$personResearch=$record('Africa','Early-career African researchers and scientists may apply',['type'=>'research','summary'=>'Individual research call']);
$personResearch['kind']='opportunity';
$ok(opportunity_person_visible_record($personResearch),'Individual researcher call is visible');
$orgGrant=$record('Kenya','Registered organisations only',['type'=>'grant','summary'=>'NGOs only']);
$orgGrant['kind']='opportunity';
$ok(!opportunity_person_visible_record($orgGrant),'Organisation-only grant is hidden from the public personal directory');
$institutionalCall=$record('Sub-Saharan Africa','This is for eligible organisations and consortia under the call documents, not individual applicants.',['type'=>'call','summary'=>'Institutional consortium funding call for regional centres of excellence']);
$institutionalCall['kind']='opportunity';
$ok(!opportunity_person_visible_record($institutionalCall),'Institutional consortium call cannot leak through a negative individual-applicant sentence');
$founderGrant=$record('Kenya','Individual founders and entrepreneurs may apply',['type'=>'startup-capital','summary'=>'Founder programme']);
$founderGrant['kind']='opportunity';
$ok(opportunity_person_visible_record($founderGrant),'Founder funding remains visible when a person can apply directly');

// Previously curated entity-only rounds retain their records but must not enter
// discovery, country indexes, detail routes or sitemap/search via this shared gate.
$expectedHolds=[
    'eu-arcx-africa-regional-centres-excellence-2026',
    'oceanhub-africa-accelerator-cohort-8-2027',
    'octopus-african-energy-entrepreneurship-awards-2026',
    'tanzania-ict-startup-wezesha-fund-2026-2027',
    'tanzania-costech-innovation-credit-guarantee-2026',
    'kenya-uwezo-fund-enterprise-loans-2026',
    'ifad-crisis-response-farmers-organisations-2026',
    'global-eba-fund-medium-grants-2026',
    'drk-foundation-social-enterprise-funding',
    'malawi-ncst-ppp-research-innovation-grant-2026',
];
$ok(array_keys(opportunity_person_legacy_scope_holds())===$expectedHolds,'Exact reviewed round inventory is stable');
foreach($expectedHolds as $heldSlug){
    $legacy=$founderGrant;$legacy['slug']=$heldSlug;
    $ok(!opportunity_person_visible_record($legacy),'Reviewed scope overrides founder keyword: '.$heldSlug);
    $legacy['person_eligibility']='verified_individual';
    $legacy['public']['digest']=str_repeat('a',64);
    $legacy['public']['person_eligibility_approval']=$legacy['public']['digest'];
    $ok(!opportunity_person_visible_record($legacy),'Reviewed scope overrides stale legacy proof: '.$heldSlug);
}
$newRound=$founderGrant;$newRound['slug']='octopus-african-energy-entrepreneurship-awards-2027';
$ok(opportunity_person_visible_record($newRound),'A different round is not blocked by the exact-round ledger');
$unrelated=$founderGrant;$unrelated['slug']=$expectedHolds[0];$unrelated['kind']='sponsored';
$ok(opportunity_person_visible_record($unrelated),'Opportunity scope does not affect sponsored stories');

$coverageFixtureRows=[
 ['status'=>'direct_current'],['status'=>'regional_current'],['status'=>'historical_only'],['status'=>'no_verified_current'],['status'=>'upcoming_only']
];
$summary=opportunity_country_coverage_summary($coverageFixtureRows);
$ok(($summary['countries']??0)===5,'Coverage summary counts countries');
$ok(($summary['direct_current']??0)===1&&($summary['regional_current']??0)===1&&($summary['historical_only']??0)===1&&($summary['no_verified_current']??0)===1&&($summary['upcoming_only']??0)===1,'Coverage summary separates direct, regional, historical and research-gap states');
$allCountries=opportunity_africa_countries();
$ok(count($allCountries)>=54,'African country registry retains continental coverage');
$malawi=opportunity_country('malawi');$ok($malawi!==null,'Malawi country registry must remain available');
foreach(opportunity_reviewed_country_scopes()as$slug=>$scope){
    $sample=$personScholarship;$sample['slug']=$slug;$sample['public']['fields']['countries']='African countries, study in South Africa and Tanzania';
    foreach(opportunity_africa_countries()as$key=>$meta){
        $expected=in_array($key,$scope,true);
        $ok(opportunity_country_match($sample,['slug'=>$key]+$meta)===$expected,'Exact applicant scope '.$slug.' '.$key);
        $ok(opportunity_country_direct_match($sample,['slug'=>$key]+$meta)===$expected,'Exact direct applicant scope '.$slug.' '.$key);
    }
    $ok(opportunity_country_match($sample,$malawi)&&opportunity_person_visible_record($sample),'Malawi personal programme remains eligible: '.$slug);
}
$reviewedMalawi=json_decode((string)file_get_contents(dirname(__DIR__).'/app/content/malawi-individual-publication-20261205.json'),true,512,JSON_THROW_ON_ERROR);
$expectedAliases=[];
foreach($reviewedMalawi['entries']as$entry){
    $scope=opportunity_reviewed_country_scopes()[$entry['slug']]??null;
    $ok($scope===$entry['eligible_country_slugs'],'Reviewed country scope remains consistent with publication manifest: '.$entry['slug']);
    foreach($entry['aliases']as$alias){
        if($alias===$entry['slug'])continue;
        $expectedAliases[$alias]=$entry['slug'];
        $sample=$personScholarship;$sample['slug']=$alias;$sample['public']['fields']['countries']='African applicants studying in South Africa and Tanzania';
        foreach(opportunity_africa_countries()as$key=>$meta){
            $expected=in_array($key,$entry['eligible_country_slugs'],true);
            $ok(opportunity_country_match($sample,['slug'=>$key]+$meta)===$expected,'Equivalent slug applicant scope '.$alias.' '.$key);
            $ok(opportunity_country_direct_match($sample,['slug'=>$key]+$meta)===$expected,'Equivalent slug direct scope '.$alias.' '.$key);
        }
    }
}
$reviewedAsiaEgypt=json_decode((string)file_get_contents(dirname(__DIR__).'/app/content/asia-egypt-individual-publication-20261206.json'),true,512,JSON_THROW_ON_ERROR);
$broadScopes=opportunity_reviewed_broad_country_scopes();
$ok(array_keys($broadScopes)===['ait-scholarships-january-2027','ejust-ticad9-african-scholarships-fall-2027'],'Exact broad scholarship rounds retained');
$ok($broadScopes['ait-scholarships-january-2027']===array_keys($allCountries),'AIT accepts all nationalities: every represented African country is covered');
$ok($broadScopes['ejust-ticad9-african-scholarships-fall-2027']===array_values(array_diff(array_keys($allCountries),['egypt'])),'E-JUST African applicant scope excludes Egyptian nationality');
$broadFixtures=[];
foreach($reviewedAsiaEgypt['entries']as$entry){
    $slug=$entry['slug'];$scope=$broadScopes[$slug]??[];
    $ok($scope!==[],'Reviewed broad country scope exists: '.$slug);
    foreach($entry['aliases']as$alias){
        if($alias!==$slug)$expectedAliases[$alias]=$slug;
        $sample=$personScholarship;$sample['slug']=$alias;
        $sample['public']['fields']['countries']='Kenya and Egypt, study in Egypt';
        foreach($allCountries as$key=>$meta){
            $country=['slug'=>$key]+$meta;
            $ok(opportunity_country_match($sample,$country)===in_array($key,$scope,true),'Exact reviewed broad applicant scope '.$alias.' '.$key);
            $ok(!opportunity_country_direct_match($sample,$country),'Broad scholarship is not country-specific '.$alias.' '.$key);
        }
        if($alias===$slug)$broadFixtures[]=$sample;
    }
}
$ok(count($broadFixtures)===2,'Both reviewed scholarship rounds covered');
$GLOBALS['countryCatalogueFixture']=$broadFixtures;
$broadsOnly=opportunity_person_country_directory();
$ok(count($broadsOnly['available'])===count($allCountries)&&$broadsOnly['indexed']===[],'International scholarships make eligible country discovery available without pretending there is country-specific coverage');
$ok(opportunity_reviewed_country_aliases()===$expectedAliases,'Reviewed alias map matches both exact published source manifests');
$otherMalawi=$personScholarship;$otherMalawi['slug']='malawi-new-individual-fellowship';$otherMalawi['public']['fields']['countries']='Malawi';
$ok(opportunity_person_visible_record($otherMalawi)&&opportunity_country_match($otherMalawi,$malawi),'Unrelated eligible Malawi rounds are not excluded');
$closedFixture=$personScholarship;$closedFixture['state']='closed';
$broadFixture=$personResearch;$broadFixture['public']['fields']['countries']='African applicants';
$ok(opportunity_country_match($broadFixture,$kenya)&&opportunity_country_match($broadFixture,$egypt),'Explicit Africa-wide applicant wording covers both countries');
$GLOBALS['countryCatalogueFixture']=[$personScholarship,$broadFixture,$orgGrant,$closedFixture];
$GLOBALS['countryCatalogueReads']=0;
$directory=opportunity_person_country_directory();
$ok($GLOBALS['countryCatalogueReads']===1,'Country directory reads the published catalogue once');
$ok(isset($directory['available']['kenya'],$directory['indexed']['kenya']),'Kenya retains substantive direct and broad eligible coverage');
$ok(isset($directory['available']['egypt'])&&!isset($directory['indexed']['egypt']),'Broad-only coverage is browseable but not indexed');
$GLOBALS['countryCatalogueFixture']=[$orgGrant,$closedFixture];
$directory=opportunity_person_country_directory();
$ok($directory['available']===[]&&$directory['indexed']===[],'Institutional and expired listings never create current country availability');
$GLOBALS['countryCatalogueFixture']=[];
$css=(string)file_get_contents(dirname(__DIR__).'/assets/css/publishing-desk.css');
$ok(str_contains($css,'.desk-hero>div:last-child:not(:first-child){flex-shrink:0}')&&str_contains($css,'.desk-hero>div:only-child{max-width:min(830px,100%)}'),'Single-column country hero can shrink at tablet width');
$view=(string)file_get_contents(dirname(__DIR__).'/views/write/opportunity_reviews.php');
$ok(str_contains($view,'African country research coverage')&&str_contains($view,'No verified current listing'),'Private review workspace exposes honest country research gaps');
$ok(str_contains($view,"/opportunities/country/"),'Coverage ledger links to public country pages without exposing a new public data endpoint');

$manifest=json_decode((string)file_get_contents(dirname(__DIR__).'/app/content/ubunifu-personal-opportunities-20261205.json'),true,64,JSON_THROW_ON_ERROR);
$reviewed=opportunity_ubunifu_reviewed_categories();
$ok(count($manifest['classifications'])===73&&count($reviewed)===10,'Reviewed source transfer and complete historical inventory retained');
$fixtureTransfers=[];
foreach($manifest['entries']as$entry){
    $ok($reviewed[$entry['slug']]===['source'=>$entry['source_slug'],'type'=>$entry['type']],'Correct reviewed category for '.$entry['slug']);
    $r=['id'=>str_repeat('a',32),'kind'=>'opportunity','slug'=>$entry['slug'],'state'=>'published','public_visible'=>true,'person_eligibility'=>'verified_individual','curated_release'=>$manifest['release'],'research_origin'=>['file'=>'ubunifu-personal-opportunities-20261205.json','identity'=>$entry['source_slug']],'public'=>['fields'=>['type'=>$entry['type'],'title'=>$entry['title'],'sponsored'=>false]]];
    $ok(opportunity_ubunifu_category_review($r)['state']==='matched'&&opportunity_person_visible_record($r),'Correct source-bound category remains eligible subject to existing gates');
    $wrong=$r;$wrong['public']['fields']['type']=$entry['type']==='grant'?'training':'grant';
    $ok(opportunity_ubunifu_category_review($wrong)['state']==='review_required'&&!opportunity_person_visible_record($wrong),'Incorrect imported category held even with legacy eligibility');
    $wrong=$r;$wrong['research_origin']['identity']='another-source';
    $ok(!opportunity_person_visible_record($wrong),'Source identity mismatch held');
    $fixtureTransfers[]=$r;
}
$unknownTransfer=$fixtureTransfers[0];$unknownTransfer['slug']='unreviewed-institutional-call';$unknownTransfer['research_origin']['identity']='acumen-social-entrepreneurship';
$ok(!opportunity_person_visible_record($unknownTransfer),'Unreviewed source transfer cannot appear as personal listing');
$independent=$unknownTransfer;unset($independent['curated_release'],$independent['research_origin']);
$ok(opportunity_ubunifu_category_review($independent)===null&&opportunity_person_visible_record($independent),'Independent reviewed records are not classified by name or source keywords');
$invalidCategory['id']=str_repeat('b',32);$invalidCategory['public_visible']=true;$invalidCategory['public']['fields']['sponsored']=false;
$futureTransfer=$fixtureTransfers[0];$futureTransfer['public']['fields']['opens_at']=time()+86400;
$historicalTransfer=$fixtureTransfers[1];$historicalTransfer['state']='closed';
$categoryAudit=opportunity_category_audit(array_merge($fixtureTransfers,[$unknownTransfer,$invalidCategory,$futureTransfer,$historicalTransfer]));
$ok($categoryAudit['counts']['scholarship']===2&&$categoryAudit['counts']['grant']===6&&$categoryAudit['counts']['fellowship']===1&&$categoryAudit['counts']['training']===3&&$categoryAudit['ubunifu_review_required']===1,'Private audit uses the visible approved category and distinguishes holds');
$ok($categoryAudit['current']['scholarship']===1&&$categoryAudit['upcoming']['scholarship']===1&&$categoryAudit['current']['grant']===5&&$categoryAudit['counts']['grant']===6,'Audit separates current, upcoming and historical snapshots');
$ok($categoryAudit['unknown']===1&&$categoryAudit['unknown_records'][0]['id']===$invalidCategory['id'],'Unclassified snapshot remains available to authorised editorial review');
$ok(array_keys(opportunity_public_categories())===['scholarship','fellowship','research','grant','training','competition','accelerator','startup-capital','conference','call'],'Stable person-focused category taxonomy');
$nav=(string)file_get_contents(dirname(__DIR__).'/views/desk/index.php');
$ok(str_contains($nav,'foreach(opportunity_public_categories()')&&str_contains($nav,'aria-label="Employment and institutional resources"')&&str_contains($nav,"opportunity_public_category_label"),'Directory uses common category labels and separates source resources');

if($fail){fwrite(STDERR,"FAIL: ".implode('; ',$fail)."\n");exit(1);}echo "PASS: African country eligibility, exclusions, SEO and deadline ordering.\n";
