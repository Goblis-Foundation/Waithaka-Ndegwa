<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
require_once __DIR__.'/editorial_photos.php';

/** Exact, current-cycle editorial review; never general-import the private ledger. */
function north_america_individual_release_catalog(?array $data=null,?array $ledgers=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/north-america-individual-publication-20261206.json'),true,64,JSON_THROW_ON_ERROR);
    $expected=[
        'sfu-international-undergraduate-scholars-entrance-2027'=>[
            'file'=>'canada-personal-opportunities-reviewed-20261206.json','identity'=>'waithaka:canada:SFU-USES-2027','programme'=>'CA:SFU-USES-2027','status'=>'open_deadline_2026-12-15',
            'mode'=>'fixed','instant'=>'2026-12-15T23:59:00-08:00','date'=>'','apply'=>'https://www.sfu.ca/students/financial-aid/entrance/highschool/uses.html',
            'sources'=>['https://www.sfu.ca/students/financial-aid/entrance/highschool/uses.html','https://www.sfu.ca/students/admission/apply/dates-deadlines/high-school/fall-term.html','https://www.sfu.ca/students/financial-aid/entrance/regulations/uses.html','https://www.sfu.ca/students/financial-aid/entrance/highschool/uses/uses-timeline.html'],
            'aliases'=>['sfu-international-undergraduate-scholars-entrance-2027','sfu-uses-2027','simon-fraser-university-undergraduate-scholars-entrance-2027']],
        'notre-dame-master-global-affairs-funding-2027'=>[
            'file'=>'us-states-12-16-personal-opportunities-reviewed-20261206.json','identity'=>'waithaka:us:indiana:notre-dame-mga-2027','programme'=>'US:NOTRE-DAME:MGA-FALL-2027','status'=>'applications_open_conditional_admission',
            'mode'=>'unknown','instant'=>null,'date'=>'2026-12-15','apply'=>'https://keough.nd.edu/academics/master-of-global-affairs/admissions/',
            'sources'=>['https://keough.nd.edu/academics/master-of-global-affairs/admissions/','https://keough.nd.edu/academics/master-of-global-affairs/funding-opportunities/','https://keough.nd.edu/academics/master-of-global-affairs/'],
            'aliases'=>['notre-dame-master-global-affairs-funding-2027','notre-dame-mga-2027','keough-master-global-affairs-scholarships-2027']]
    ];
    if(($data['release']??'')!=='north-america-individual-scholarships-20261206'||($data['checked_on']??'')!=='2026-12-06'||($data['review_through']??'')!=='2026-12-13'||array_column($data['entries']??[],'slug')!==array_keys($expected))throw new RuntimeException('Unexpected North American release scope.');
    foreach($data['entries']as$e){
        $p=$expected[$e['slug']];
        if([$e['type']??null,$e['topic']??null,$e['routing']??null,$e['source_file']??null,$e['source_key']??null,$e['programme_id']??null,$e['deadline_mode']??null,$e['deadline_iso']??null,$e['deadline_date']??null,$e['apply_url']??null]!==['scholarship','innovation','personal_only',$p['file'],$p['identity'],$p['programme'],$p['mode'],$p['instant'],$p['date'],$p['apply']]||!array_key_exists('deadline_iso',$e)||!empty($e['opens_iso'])||isset($e['related_source_key'])||($e['aliases']??[])!==$p['aliases']||array_column($e['sources']??[],1)!==$p['sources'])throw new RuntimeException('Invalid North American route, source or deadline.');
        $ledger=$ledgers===null?json_decode((string)file_get_contents(__DIR__.'/content/'.$p['file']),true,64,JSON_THROW_ON_ERROR):($ledgers[$p['file']]??[]);
        $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$p['identity']));
        if(count($matches)!==1||($matches[0]['canonical_programme_id']??'')!==$p['programme']||($matches[0]['status']??'')!==$p['status']||($matches[0]['deadline']??'')!=='2026-12-15'||($matches[0]['africa_benefit_verified']??false)!==true||($matches[0]['research_only_not_public']??false)!==true||($matches[0]['application_status']??'')!=='not_submitted'||($matches[0]['application_url']??'')!==$p['apply'])throw new RuntimeException('North American research provenance mismatch.');
        foreach(['title','organisation','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
        foreach($e['sources']as$source){if(count($source)!==2)throw new RuntimeException('Invalid source pair.');desk_url($source[1],'official source',true);}
        foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Incomplete scholarship guide.');
        foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guide.');
        if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
        $rights=[$expected['sfu-international-undergraduate-scholars-entrance-2027']['programme']=>"Reviewed photograph: Simon Fraser University - Communications & Marketing; CC BY 2.0 (https://creativecommons.org/licenses/by/2.0/); https://commons.wikimedia.org/wiki/File:SFU_Burnaby_Campus_%2849803652411%29.jpg. Resized and fitted without cropping; contextual institution image only.",$expected['notre-dame-master-global-affairs-funding-2027']['programme']=>"Reviewed photograph: Michael Fernandes; CC BY-SA 3.0 (https://creativecommons.org/licenses/by-sa/3.0/); https://commons.wikimedia.org/wiki/File:University_of_Notre_Dame_Golden_Dome.JPG. Resized and fitted without cropping; contextual institution image only."];
        if(($e['asset_permissions']??'')!==$rights[$p['programme']])throw new RuntimeException('Reviewed photo rights changed.');
        desk_fields(reviewed_individual_input($e,$data['checked_on']),'opportunity',true);
    }
    return $data;
}

/** Publication cannot start until each expected immutable photograph is available. */
function north_america_individual_release_photo_ready(array $entries,?callable $photo=null): bool {
    $photo??=static fn(string $slug)=>ep_photo($slug,'opportunities');
    $expected=['sfu-international-undergraduate-scholars-entrance-2027'=>'sfu-burnaby-campus','notre-dame-master-global-affairs-funding-2027'=>'notre-dame-golden-dome'];
    if(array_column($entries,'slug')!==array_keys($expected))return false;
    foreach($entries as$e){
        $image=$photo($e['slug']);
        $prefix='/assets/images/editorial-photos-north-america/'.$expected[$e['slug']].'-20261206-north-america-v1';
        if(!$image||($image['real_photo']??false)!==true||!empty($image['illustration'])||parse_url((string)($image['url']??''),PHP_URL_PATH)!==$prefix.'.jpg'||parse_url((string)($image['small_url']??''),PHP_URL_PATH)!==$prefix.'-small.jpg')return false;
    }
    return true;
}
function north_america_individual_release_import(int $uid): array {
    $c=north_america_individual_release_catalog();
    if(!north_america_individual_release_photo_ready($c['entries']))throw new RuntimeException('Both reviewed North American photographs must be imported before publication.');
    return reviewed_individual_release_import($uid,$c,'curated.release.20261206.north-america.','reviewed_north_america_individual_release');
}
