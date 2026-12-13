<?php
declare(strict_types=1);
require_once __DIR__.'/opportunity_categories.php';

/**
 * Africa opportunity discovery: structured country metadata, eligibility matching,
 * deadline-first ordering and country-page SEO helpers.
 */
function opportunity_africa_countries(): array {
    return [
        'algeria'=>['name'=>'Algeria','demonym'=>'Algerian','region'=>'North Africa','ssa'=>false,'aliases'=>['Algeria']],
        'angola'=>['name'=>'Angola','demonym'=>'Angolan','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Angola']],
        'benin'=>['name'=>'Benin','demonym'=>'Beninese','region'=>'West Africa','ssa'=>true,'aliases'=>['Benin']],
        'botswana'=>['name'=>'Botswana','demonym'=>'Botswanan','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Botswana']],
        'burkina-faso'=>['name'=>'Burkina Faso','demonym'=>'Burkinabè','region'=>'West Africa','ssa'=>true,'aliases'=>['Burkina Faso']],
        'burundi'=>['name'=>'Burundi','demonym'=>'Burundian','region'=>'East Africa','ssa'=>true,'aliases'=>['Burundi']],
        'cabo-verde'=>['name'=>'Cabo Verde','demonym'=>'Cabo Verdean','region'=>'West Africa','ssa'=>true,'aliases'=>['Cabo Verde','Cape Verde']],
        'cameroon'=>['name'=>'Cameroon','demonym'=>'Cameroonian','region'=>'Central Africa','ssa'=>true,'aliases'=>['Cameroon']],
        'central-african-republic'=>['name'=>'Central African Republic','demonym'=>'Central African','region'=>'Central Africa','ssa'=>true,'aliases'=>['Central African Republic','CAR']],
        'chad'=>['name'=>'Chad','demonym'=>'Chadian','region'=>'Central Africa','ssa'=>true,'aliases'=>['Chad']],
        'comoros'=>['name'=>'Comoros','demonym'=>'Comorian','region'=>'East Africa','ssa'=>true,'aliases'=>['Comoros']],
        'congo'=>['name'=>'Republic of the Congo','demonym'=>'Congolese','region'=>'Central Africa','ssa'=>true,'aliases'=>['Republic of the Congo','Congo-Brazzaville']],
        'cote-divoire'=>['name'=>"Côte d’Ivoire",'demonym'=>'Ivorian','region'=>'West Africa','ssa'=>true,'aliases'=>["Côte d’Ivoire","Cote d'Ivoire",'Ivory Coast']],
        'democratic-republic-of-the-congo'=>['name'=>'Democratic Republic of the Congo','demonym'=>'Congolese','region'=>'Central Africa','ssa'=>true,'aliases'=>['Democratic Republic of the Congo','DRC','Congo-Kinshasa']],
        'djibouti'=>['name'=>'Djibouti','demonym'=>'Djiboutian','region'=>'East Africa','ssa'=>true,'aliases'=>['Djibouti']],
        'egypt'=>['name'=>'Egypt','demonym'=>'Egyptian','region'=>'North Africa','ssa'=>false,'aliases'=>['Egypt']],
        'equatorial-guinea'=>['name'=>'Equatorial Guinea','demonym'=>'Equatoguinean','region'=>'Central Africa','ssa'=>true,'aliases'=>['Equatorial Guinea']],
        'eritrea'=>['name'=>'Eritrea','demonym'=>'Eritrean','region'=>'East Africa','ssa'=>true,'aliases'=>['Eritrea']],
        'eswatini'=>['name'=>'Eswatini','demonym'=>'Swazi','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Eswatini','Swaziland']],
        'ethiopia'=>['name'=>'Ethiopia','demonym'=>'Ethiopian','region'=>'East Africa','ssa'=>true,'aliases'=>['Ethiopia']],
        'gabon'=>['name'=>'Gabon','demonym'=>'Gabonese','region'=>'Central Africa','ssa'=>true,'aliases'=>['Gabon']],
        'gambia'=>['name'=>'The Gambia','demonym'=>'Gambian','region'=>'West Africa','ssa'=>true,'aliases'=>['The Gambia','Gambia']],
        'ghana'=>['name'=>'Ghana','demonym'=>'Ghanaian','region'=>'West Africa','ssa'=>true,'aliases'=>['Ghana']],
        'guinea'=>['name'=>'Guinea','demonym'=>'Guinean','region'=>'West Africa','ssa'=>true,'aliases'=>['Guinea']],
        'guinea-bissau'=>['name'=>'Guinea-Bissau','demonym'=>'Bissau-Guinean','region'=>'West Africa','ssa'=>true,'aliases'=>['Guinea-Bissau']],
        'kenya'=>['name'=>'Kenya','demonym'=>'Kenyan','region'=>'East Africa','ssa'=>true,'aliases'=>['Kenya']],
        'lesotho'=>['name'=>'Lesotho','demonym'=>'Basotho','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Lesotho']],
        'liberia'=>['name'=>'Liberia','demonym'=>'Liberian','region'=>'West Africa','ssa'=>true,'aliases'=>['Liberia']],
        'libya'=>['name'=>'Libya','demonym'=>'Libyan','region'=>'North Africa','ssa'=>false,'aliases'=>['Libya']],
        'madagascar'=>['name'=>'Madagascar','demonym'=>'Malagasy','region'=>'East Africa','ssa'=>true,'aliases'=>['Madagascar']],
        'malawi'=>['name'=>'Malawi','demonym'=>'Malawian','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Malawi']],
        'mali'=>['name'=>'Mali','demonym'=>'Malian','region'=>'West Africa','ssa'=>true,'aliases'=>['Mali']],
        'mauritania'=>['name'=>'Mauritania','demonym'=>'Mauritanian','region'=>'West Africa','ssa'=>true,'aliases'=>['Mauritania']],
        'mauritius'=>['name'=>'Mauritius','demonym'=>'Mauritian','region'=>'East Africa','ssa'=>true,'aliases'=>['Mauritius']],
        'morocco'=>['name'=>'Morocco','demonym'=>'Moroccan','region'=>'North Africa','ssa'=>false,'aliases'=>['Morocco']],
        'mozambique'=>['name'=>'Mozambique','demonym'=>'Mozambican','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Mozambique']],
        'namibia'=>['name'=>'Namibia','demonym'=>'Namibian','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Namibia']],
        'niger'=>['name'=>'Niger','demonym'=>'Nigerien','region'=>'West Africa','ssa'=>true,'aliases'=>['Niger']],
        'nigeria'=>['name'=>'Nigeria','demonym'=>'Nigerian','region'=>'West Africa','ssa'=>true,'aliases'=>['Nigeria']],
        'rwanda'=>['name'=>'Rwanda','demonym'=>'Rwandan','region'=>'East Africa','ssa'=>true,'aliases'=>['Rwanda']],
        'sao-tome-and-principe'=>['name'=>'São Tomé and Príncipe','demonym'=>'São Toméan','region'=>'Central Africa','ssa'=>true,'aliases'=>['São Tomé and Príncipe','Sao Tome and Principe']],
        'senegal'=>['name'=>'Senegal','demonym'=>'Senegalese','region'=>'West Africa','ssa'=>true,'aliases'=>['Senegal']],
        'seychelles'=>['name'=>'Seychelles','demonym'=>'Seychellois','region'=>'East Africa','ssa'=>true,'aliases'=>['Seychelles']],
        'sierra-leone'=>['name'=>'Sierra Leone','demonym'=>'Sierra Leonean','region'=>'West Africa','ssa'=>true,'aliases'=>['Sierra Leone']],
        'somalia'=>['name'=>'Somalia','demonym'=>'Somali','region'=>'East Africa','ssa'=>true,'aliases'=>['Somalia']],
        'south-africa'=>['name'=>'South Africa','demonym'=>'South African','region'=>'Southern Africa','ssa'=>true,'aliases'=>['South Africa']],
        'south-sudan'=>['name'=>'South Sudan','demonym'=>'South Sudanese','region'=>'East Africa','ssa'=>true,'aliases'=>['South Sudan']],
        'sudan'=>['name'=>'Sudan','demonym'=>'Sudanese','region'=>'North Africa','ssa'=>false,'aliases'=>['Sudan']],
        'tanzania'=>['name'=>'Tanzania','demonym'=>'Tanzanian','region'=>'East Africa','ssa'=>true,'aliases'=>['Tanzania','United Republic of Tanzania']],
        'togo'=>['name'=>'Togo','demonym'=>'Togolese','region'=>'West Africa','ssa'=>true,'aliases'=>['Togo']],
        'tunisia'=>['name'=>'Tunisia','demonym'=>'Tunisian','region'=>'North Africa','ssa'=>false,'aliases'=>['Tunisia']],
        'uganda'=>['name'=>'Uganda','demonym'=>'Ugandan','region'=>'East Africa','ssa'=>true,'aliases'=>['Uganda']],
        'zambia'=>['name'=>'Zambia','demonym'=>'Zambian','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Zambia']],
        'zimbabwe'=>['name'=>'Zimbabwe','demonym'=>'Zimbabwean','region'=>'Southern Africa','ssa'=>true,'aliases'=>['Zimbabwe']],
    ];
}
function opportunity_country(string $slug): ?array {
    $all=opportunity_africa_countries();
    return isset($all[$slug])?['slug'=>$slug]+$all[$slug]:null;
}
function opportunity_eac_slugs(): array {
    return ['burundi','democratic-republic-of-the-congo','kenya','rwanda','somalia','south-sudan','tanzania','uganda'];
}
function opportunity_country_excluded(string $text,array $country): bool {
    $hay=mb_strtolower($text);
    foreach($country['aliases'] as $alias){
        $a=preg_quote(mb_strtolower($alias),'~');
        if(preg_match('~(?:except|excluding|exclude|not open to|ineligible(?:\s+in|\s+for)?)[^.;]{0,90}\b'.$a.'\b~u',$hay))return true;
    }
    return false;
}
/** Exact source-reviewed applicant geography; study location and general text do not establish eligibility. */
function opportunity_reviewed_country_scopes(): array {
    return [
        'uwc-malawi-scholarships-2027'=>['malawi'],
        'beit-trust-postgraduate-scholarships-2027-2028'=>['malawi','zambia','zimbabwe'],
        'cega-african-research-fellowship-2027-2028'=>['djibouti','ethiopia','ghana','guinea','guinea-bissau','kenya','liberia','madagascar','mauritius','mozambique','rwanda','seychelles','uganda','benin','burkina-faso','burundi','cote-divoire','gambia','malawi','mali','mauritania','niger','nigeria','senegal','sierra-leone','tanzania','togo','zambia','zimbabwe'],
        'malawi-drsh-flexible-seed-grants'=>['malawi'],
    ];
}
/** Explicit regional/international applicant scopes are not country-specific programmes.
 * These exact reviewed rounds must not infer eligibility from study location or incidental text.
 * Geographic discovery is conditional on the published nationality/residence and academic rules.
 */
function opportunity_reviewed_broad_country_scopes(): array {
    $countries=array_keys(opportunity_africa_countries());
    return [
        'ait-scholarships-january-2027'=>$countries,
        'ejust-ticad9-african-scholarships-fall-2027'=>array_values(array_diff($countries,['egypt'])),
    ];
}
/** Exact reviewed equivalent slugs may be retained by the duplicate-safe importer. */
function opportunity_reviewed_country_aliases(): array {
    return [
        'uwc-malawi-entry-2027'=>'uwc-malawi-scholarships-2027',
        'beit-trust-scholarships-2027'=>'beit-trust-postgraduate-scholarships-2027-2028',
        'beit-munro-scholarships-2027'=>'beit-trust-postgraduate-scholarships-2027-2028',
        'cega-fellowship-programme-2027-2028'=>'cega-african-research-fellowship-2027-2028',
        'discovery-research-support-hub-flexible-seed-grants'=>'malawi-drsh-flexible-seed-grants',
        'asian-institute-of-technology-scholarship-january-2027'=>'ait-scholarships-january-2027',
        'ait-january-2027-scholarships'=>'ait-scholarships-january-2027',
        'egypt-japan-university-ticad9-scholarships-2027'=>'ejust-ticad9-african-scholarships-fall-2027',
        'ejust-ticad9-2027'=>'ejust-ticad9-african-scholarships-fall-2027',
    ];
}
function opportunity_reviewed_country_match(array $record,array $country,bool $direct=false): ?bool {
    if(($record['kind']??'opportunity')!=='opportunity')return null;
    $recordSlug=(string)($record['slug']??'');
    $canonical=opportunity_reviewed_country_aliases()[$recordSlug]??$recordSlug;
    $scope=opportunity_reviewed_country_scopes()[$canonical]??null;
    if($scope===null){
        $scope=opportunity_reviewed_broad_country_scopes()[$canonical]??null;
        if($scope===null)return null;
        if($direct)return false;
    }
    $slug=$country['slug']??array_search($country['name']??'',array_column(opportunity_africa_countries(),'name'),true);
    if(!is_string($slug)){
        foreach(opportunity_africa_countries()as$key=>$meta)if(($meta['name']??null)===($country['name']??null)){$slug=$key;break;}
    }
    return is_string($slug)&&in_array($slug,$scope,true);
}
function opportunity_country_direct_match(array $record,array $country): bool {
    $reviewed=opportunity_reviewed_country_match($record,$country,true);if($reviewed!==null)return $reviewed;
    $f=$record['public']['fields']??$record['fields']??[];$text=trim(implode(' ',array_filter([(string)($f['countries']??''),(string)($f['eligibility']??''),(string)($f['conditions']??''),(string)($f['summary']??''),(string)($f['description']??'')]))) ;
    if($text===''||opportunity_country_excluded($text,$country))return false;
    foreach($country['aliases']as$alias){$a=preg_quote($alias,'~');if(preg_match('~(?<![\\p{L}\\p{N}])'.$a.'(?![\\p{L}\\p{N}])~iu',$text))return true;}return false;
}
function opportunity_country_match(array $record,array $country): bool {
    $reviewed=opportunity_reviewed_country_match($record,$country);if($reviewed!==null)return $reviewed;
    $f=$record['public']['fields']??$record['fields']??[];
    $text=trim(implode(' ',array_filter([
        (string)($f['countries']??''),(string)($f['eligibility']??''),(string)($f['conditions']??''),
        (string)($f['summary']??''),(string)($f['description']??'')
    ])));
    if($text==='')return false;
    if(opportunity_country_excluded($text,$country))return false;
    if(opportunity_country_direct_match($record,$country))return true;
    $hay=mb_strtolower($text);
    if(preg_match('~\b(all\s+)?african\s+(countries|nationals|citizens|states|startups|entrepreneurs|applicants|businesses|enterprises)\b|\bacross\s+africa\b|\bpan[- ]african\b|\bafrica-wide\b~u',$hay))return true;
    if($country['ssa']&&preg_match('~\bsub[- ]saharan\s+africa\b|\bsub[- ]saharan\s+african\b~u',$hay))return true;
    if(in_array($country['slug'],opportunity_eac_slugs(),true)&&preg_match('~\beast\s+african\s+community\b|\beac\s+(countries|member states|region)\b~u',$hay))return true;
    return false;
}

/**
 * Public Waithaka opportunity visibility is deliberately narrower than the
 * internal grant-research catalogue: a person must be able to apply directly.
 */
function opportunity_person_public_approval(array $record): bool {
    $digest=$record['public']['digest']??'';$proof=$record['public']['person_eligibility_approval']??'';
    return is_string($digest)&&is_string($proof)&&preg_match('/^[a-f0-9]{64}$/D',$digest)===1&&hash_equals($digest,$proof);
}
/** Exact legacy rounds reviewed against the original source catalogue; no deletion or cross-site write. */
function opportunity_person_legacy_scope_holds(): array {
    return [
        'eu-arcx-africa-regional-centres-excellence-2026'=>'Institutional consortium call; no personal direct route.',
        'oceanhub-africa-accelerator-cohort-8-2027'=>'Revenue-generating blue-economy venture programme.',
        'octopus-african-energy-entrepreneurship-awards-2026'=>'Startup-company eligibility and prizes intended for winning businesses; hold any separate concept-stage personal pathway until verified.',
        'tanzania-ict-startup-wezesha-fund-2026-2027'=>'Business registration and lending eligibility required.',
        'tanzania-costech-innovation-credit-guarantee-2026'=>'Registered business entity and commercial credit assessment required.',
        'kenya-uwezo-fund-enterprise-loans-2026'=>'Registered groups and group bank accounts required.',
        'ifad-crisis-response-farmers-organisations-2026'=>'The lead applicant must be a registered qualifying non-profit farmers organisation with prior IFAD grant history.',
        'global-eba-fund-medium-grants-2026'=>'Lead applicant is a legally recognised organisation under the original medium-grant call; the deadline passed in November 2026.',
        'drk-foundation-social-enterprise-funding'=>'The grant or investment goes to an impact-first organisation or qualifying fiscally sponsored initiative rather than a personal award.',
        'malawi-ncst-ppp-research-innovation-grant-2026'=>'The reviewed call targets Malawian research institutions and a qualifying local principal investigator in a public-private partnership; not an independently accessible personal award.',
    ];
}
function opportunity_person_visible_record(array $record): bool {
    if(($record['kind']??'opportunity')!=='opportunity')return true;
    $sourceCategory=opportunity_ubunifu_category_review($record);
    if($sourceCategory!==null&&$sourceCategory['state']!=='matched')return false;
    // A documented entity-only round (or unresolved mixed route) cannot be exposed by
    // generic founder/citizen keywords or a stale legacy eligibility assertion.
    if(isset(opportunity_person_legacy_scope_holds()[(string)($record['slug']??'')]))return false;
    $explicit=(string)($record['person_eligibility']??$record['intake']['person_eligibility']??'');
    if(in_array($explicit,['rejected','organisation_only'],true))return false;
    if(opportunity_person_public_approval($record))return true;
    if(($record['intake']['source']??'')==='public_submission'||$explicit==='editor_verification_required')return false;
    // Exact proof cannot fall back to a keyword match when required or supplied.
    if(!empty($record['person_eligibility_required'])||array_key_exists('person_eligibility_approval',$record['public']??[]))return false;
    if(in_array($explicit,['verified','verified_individual'],true))return true;
    if(($record['intake']['applicant_scope']??'')==='individual'&&$explicit!=='editor_verification_required')return true;

    $f=$record['public']['fields']??$record['fields']??[];
    $type=strtolower(trim((string)($f['type']??'')));
    if(!in_array($type,['scholarship','fellowship','training','competition','conference','accelerator','research','grant','startup-capital','call'],true))return false;
    $text=mb_strtolower(trim(implode(' ',array_filter([
        (string)($f['title']??''),(string)($f['summary']??''),(string)($f['description']??''),
        (string)($f['eligibility']??''),(string)($f['conditions']??''),(string)($f['benefits']??''),
        (string)($f['audience']??'')
    ]))));
    if($text==='')return false;
    // Reject strong organisation-only language before looking for person words.
    // This prevents sentences such as "not individual applicants" from being
    // misclassified merely because they contain the word "individual".
    if(preg_match('~\b(?:organisations?|organizations?|institutions?|companies|ngos?|universities|public bodies)\s+only\b|\bonly\s+(?:registered\s+)?(?:organisations?|organizations?|institutions?|companies|ngos?|universities)\b|\bnot\s+(?:open\s+to\s+|for\s+)?individual\s+applicants?\b|\bindividuals?\s+(?:cannot|can\x{2019}t|can\x{0027}t|may\s+not)\s+apply\b|\b(?:institutional|organisation(?:al)?|organizational|consortium)\s+(?:funding|grant|call|proposal)\b|\beligible\s+(?:organisations?|organizations?|institutions?)\s+and\s+consortia\b~u',$text))return false;
    if(in_array($type,['scholarship','fellowship'],true))return true;
    return preg_match('~\b(?:individuals?|students?|scholars?|graduates?|researchers?|scientists?|artists?|founders?|entrepreneurs?|professionals?|innovators?|citizens?|nationals?|residents?|young people|young leaders?|economists?|creators?|journalists?|applicants aged)\b~u',$text)===1;
}

/** Request-local projection; load the published desk once rather than once per country. */
function opportunity_person_catalogue(bool $includeArchived=false): array {
    return array_values(array_filter(desk_public_list('opportunity',$includeArchived),'opportunity_person_visible_record'));
}
function opportunity_person_country_matches(array $country,array $catalogue): array {
    return array_values(array_filter($catalogue,static fn($r)=>opportunity_country_match($r,$country)));
}
function opportunity_person_country_records(array $country,bool $includeArchived=false): array {
    $records=opportunity_person_country_matches($country,opportunity_person_catalogue($includeArchived));
    opportunity_sort_deadline($records);
    return $records;
}
function opportunity_person_country_quality(array $country,array $records): bool {
    $current=array_values(array_filter($records,static fn($r)=>ol_directory_match(ol_public_record($r),'')));
    if(count($current)<2)return false;
    foreach($current as$r)if(opportunity_country_direct_match($r,$country))return true;
    return false;
}
/** One current, individually eligible catalogue snapshot serves all country coverage. */
function opportunity_person_country_directory(): array {
    $current=array_values(array_filter(opportunity_person_catalogue(),static fn($r)=>ol_directory_match(ol_public_record($r),'')));
    $indexed=[];$available=[];
    foreach(opportunity_africa_countries()as$slug=>$country){
        $c=['slug'=>$slug]+$country;
        $records=opportunity_person_country_matches($c,$current);
        if(!$records)continue;
        $available[$slug]=true;
        if(count($records)>=2){
            foreach($records as$r)if(opportunity_country_direct_match($r,$c)){$indexed[$slug]=$c;break;}
        }
    }
    return ['indexed'=>$indexed,'available'=>$available];
}
function opportunity_person_country_indexable(): array {
    return opportunity_person_country_directory()['indexed'];
}

function opportunity_deadline_key(array $record,?int $now=null): array {
    $now??=time();$f=$record['public']['fields']??$record['fields']??[];
    $closed=desk_closed(ol_public_record($record),$now);
    if($closed)return [3,PHP_INT_MAX,0-(int)($record['published_at']??0)];
    $ts=(int)($f['deadline']??0);
    if($ts>0)return [0,$ts,0-(int)($record['published_at']??0)];
    $date=(string)($f['deadline_date']??'');
    if($date!==''&&ol_date_valid($date)){
        $d=new DateTimeImmutable($date.' 23:59:59',new DateTimeZone('Africa/Nairobi'));
        return [0,$d->getTimestamp(),0-(int)($record['published_at']??0)];
    }
    if(($f['deadline_mode']??'')==='rolling')return [1,PHP_INT_MAX-10,0-(int)($record['published_at']??0)];
    return [2,PHP_INT_MAX-5,0-(int)($record['published_at']??0)];
}
function opportunity_sort_deadline(array &$records,?int $now=null): void {
    usort($records,static function($a,$b)use($now){return opportunity_deadline_key($a,$now)<=>opportunity_deadline_key($b,$now);});
}
function opportunity_country_records(array $country,bool $includeArchived=false): array {
    $records=desk_public_list('opportunity',$includeArchived);
    $records=array_values(array_filter($records,static fn($r)=>opportunity_country_match($r,$country)));
    opportunity_sort_deadline($records);
    return $records;
}
function opportunity_country_quality(array $country,array $records): bool {
    $current=array_values(array_filter($records,static fn($r)=>ol_directory_match(ol_public_record($r),'')));
    if(count($current)<2)return false;
    foreach($current as$r)if(opportunity_country_direct_match($r,$country))return true;
    return false;
}

function opportunity_country_coverage_rows(?int $now=null): array {
    $now??=time();$rows=[];$catalogue=opportunity_person_catalogue(true);
    foreach(opportunity_africa_countries()as$slug=>$meta){
        $country=['slug'=>$slug]+$meta;
        $all=opportunity_person_country_matches($country,$catalogue);
        $current=array_values(array_filter($all,static fn($r)=>ol_directory_match(ol_public_record($r),'',$now)));
        $upcoming=array_values(array_filter($all,static fn($r)=>ol_directory_match(ol_public_record($r),'upcoming',$now)));
        $direct=array_values(array_filter($current,static fn($r)=>opportunity_country_direct_match($r,$country)));
        $status=$direct?'direct_current':($current?'regional_current':($upcoming?'upcoming_only':($all?'historical_only':'no_verified_current')));
        $next=null;
        foreach($current as$r){
            $f=$r['public']['fields']??[];
            $ts=(int)($f['deadline']??0);
            if($ts<=0&&($f['deadline_date']??'')!==''&&ol_date_valid((string)$f['deadline_date']))$ts=(new DateTimeImmutable($f['deadline_date'].' 23:59:59',new DateTimeZone('Africa/Nairobi')))->getTimestamp();
            if($ts>$now&&($next===null||$ts<$next))$next=$ts;
        }
        $rows[]=[
            'slug'=>$slug,'name'=>$country['name'],'region'=>$country['region'],
            'status'=>$status,'current'=>count($current),'direct'=>count($direct),
            'upcoming'=>count($upcoming),'historical'=>max(0,count($all)-count($current)-count($upcoming)),'next_deadline'=>$next
        ];
    }
    usort($rows,static function($a,$b){
        if(($a['slug']??'')==='kenya')return -1;
        if(($b['slug']??'')==='kenya')return 1;
        $rank=['no_verified_current'=>0,'historical_only'=>1,'upcoming_only'=>2,'regional_current'=>3,'direct_current'=>4];
        $r=($rank[$a['status']]??9)<=>($rank[$b['status']]??9);
        return $r!==0?$r:strcmp($a['name'],$b['name']);
    });
    return $rows;
}
function opportunity_country_coverage_summary(array $rows): array {
    $out=['countries'=>count($rows),'direct_current'=>0,'regional_current'=>0,'upcoming_only'=>0,'historical_only'=>0,'no_verified_current'=>0];
    foreach($rows as$row)if(isset($out[$row['status']]))$out[$row['status']]++;
    return $out;
}
function opportunity_country_seo(array $country,int $count,bool $indexable=false): array {
    $name=$country['name'];$demonym=$country['demonym'];
    $title='Scholarships, Fellowships & Individual Opportunities for '.$demonym.' Applicants';
    $description='Explore current scholarships, fellowships, individual grants, research calls, training, competitions and founder programmes open to people from '.$name.'. Compare eligibility and upcoming deadlines from verified official sources.';
    return ['title'=>$title.' · Waithaka Ndegwa','description'=>$description,'canonical'=>url('/opportunities/country/'.$country['slug']),'robots'=>$count>0&&$indexable?'index,follow':'noindex,follow'];
}
function opportunity_country_schema(array $country,array $records,?string $canonical=null): array {
    $canonical??=url('/opportunities/country/'.$country['slug']);
    $items=[];foreach(array_slice($records,0,50)as$i=>$r)$items[]=['@type'=>'ListItem','position'=>$i+1,'url'=>url(desk_path($r)),'name'=>$r['public']['fields']['title']??$r['slug']];
    return [
        ['@context'=>'https://schema.org','@type'=>'CollectionPage','@id'=>$canonical.'#webpage','name'=>'Opportunities for '.$country['demonym'].' applicants','url'=>$canonical,'about'=>['@type'=>'Country','name'=>$country['name']],'mainEntity'=>['@type'=>'ItemList','numberOfItems'=>count($records),'itemListElement'=>$items]],
        ['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[
            ['@type'=>'ListItem','position'=>1,'name'=>'Home','item'=>url('/')],
            ['@type'=>'ListItem','position'=>2,'name'=>'Opportunities','item'=>url('/opportunities')],
            ['@type'=>'ListItem','position'=>3,'name'=>$country['name'],'item'=>url('/opportunities/country/'.$country['slug'])],
        ]],
    ];
}
function opportunity_country_indexable(): array {
    $out=[];foreach(opportunity_africa_countries()as$slug=>$country){$c=['slug'=>$slug]+$country;$records=opportunity_country_records($c);if(opportunity_country_quality($c,$records))$out[$slug]=$c;}return $out;
}
