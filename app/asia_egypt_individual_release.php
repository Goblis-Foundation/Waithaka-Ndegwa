<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
require_once __DIR__.'/editorial_photos.php';
function asia_egypt_individual_release_catalog(?array $data=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/asia-egypt-individual-publication-20261206.json'),true,64,JSON_THROW_ON_ERROR);
    $expected=json_decode('[["ait-scholarships-january-2027","thailand-personal-opportunities-reviewed-20261206.json","waithaka:thailand:ait-jan-2027","TH:AIT-SCHOLARSHIP-JAN-2027","OPEN_until_2026_12_10","2026-12-10","https://ait.ac.th/financial/ait-scholarships/",["https://ait.ac.th/financial/ait-scholarships/","https://ait.ac.th/financial-aid/"],["ait-scholarships-january-2027","asian-institute-of-technology-scholarship-january-2027","ait-january-2027-scholarships"],"Reviewed photograph: gorlapraveen; CC BY-SA 4.0 (https://creativecommons.org/licenses/by-sa/4.0/); https://commons.wikimedia.org/wiki/File:Asian_Institute_of_Technology_-_Library_backyard_view.jpg. Resized and fitted without cropping; contextual institution image only.","ait-library-2018"],["ejust-ticad9-african-scholarships-fall-2027","egypt-personal-opportunities-reviewed-20261206.json","waithaka:egypt:ejust-ticad9-2027","EG:EJUST-TICAD9-2027","OPEN_2026_11_08_TO_2027_01_10","2027-01-10","https://ejust.edu.eg/international-scholarships",["https://ejust.edu.eg/international-scholarships","https://www.ejust.edu.eg/international-deadlines","https://webinar.ejust.edu.eg/international-admission-webinar","https://ejust.edu.eg/int-post"],["ejust-ticad9-african-scholarships-fall-2027","egypt-japan-university-ticad9-scholarships-2027","ejust-ticad9-2027"],"Reviewed photograph: Abdelrhman 1990; CC BY-SA 4.0 (https://creativecommons.org/licenses/by-sa/4.0/); https://commons.wikimedia.org/wiki/File:E-JUST_1.jpg. Resized and fitted without cropping; contextual institution image only.","ejust-campus-entrance-2020"]]',true,64,JSON_THROW_ON_ERROR);
    if(($data['release']??'')!=='asia-egypt-individual-scholarships-20261206'||($data['checked_on']??'')!=='2026-12-06'||($data['review_through']??'')!=='2026-12-09'||array_column($data['entries']??[],'slug')!==array_column($expected,0))throw new RuntimeException('Unexpected campus publication scope');
    foreach($data['entries']as$i=>$e){
        [$slug,$file,$identity,$programme,$status,$date,$url,$sources,$aliases,$rights,$photo]=$expected[$i];
        if([$e['type']??null,$e['topic']??null,$e['routing']??null,$e['source_file']??null,$e['source_key']??null,$e['programme_id']??null,$e['deadline_mode']??null,$e['deadline_date']??null,$e['apply_url']??null]!==['scholarship','innovation','personal_only',$file,$identity,$programme,'unknown',$date,$url]||!array_key_exists('deadline_iso',$e)||$e['deadline_iso']!==null||!empty($e['opens_iso'])||isset($e['related_source_key'])||array_column($e['sources']??[],1)!==$sources||($e['aliases']??null)!==$aliases||($e['asset_permissions']??null)!==$rights)throw new RuntimeException('Campus source, routing, attribution or deadline differs');
        $ledger=json_decode((string)file_get_contents(__DIR__.'/content/'.$file),true,64,JSON_THROW_ON_ERROR);
        $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$identity));
        if(count($matches)!==1)throw new RuntimeException('Research identity unavailable');
        $r=$matches[0];
        if(($r['canonical_programme_id']??'')!==$programme||($r['status']??'')!==$status||($r['deadline']??'')!==$date||($r['application_url']??'')!==$url||($r['africa_benefit_verified']??false)!==true||($r['research_only_not_public']??false)!==true||($r['application_status']??'')!=='not_submitted')throw new RuntimeException('Research provenance differs');
        foreach(['title','organisation','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
        foreach($e['sources']as$source){if(count($source)!==2)throw new RuntimeException('Malformed source');desk_url($source[1],'official source',true);}
        foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Incomplete opportunity guide');
        foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guidance');
        if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist');
        desk_fields(reviewed_individual_input($e,$data['checked_on']),'opportunity',true);
    }
    return $data;
}
function asia_egypt_individual_release_photo_ready(array $entries,?callable $photo=null):bool {
    $photo??=static fn(string $slug)=>ep_photo($slug,'opportunities');
    $expected=['ait-scholarships-january-2027'=>'ait-library-2018','ejust-ticad9-african-scholarships-fall-2027'=>'ejust-campus-entrance-2020'];
    if(array_column($entries,'slug')!==array_keys($expected))return false;
    foreach($entries as$e){$image=$photo($e['slug']);$prefix='/assets/images/editorial-photos-asia-egypt/'.$expected[$e['slug']].'-20261206-campus-v1';
        if(!$image||($image['real_photo']??false)!==true||!empty($image['illustration'])||parse_url((string)($image['url']??''),PHP_URL_PATH)!==$prefix.'.jpg'||parse_url((string)($image['small_url']??''),PHP_URL_PATH)!==$prefix.'-small.jpg')return false;}
    return true;
}
function asia_egypt_individual_release_import(int $uid):array {
    $c=asia_egypt_individual_release_catalog();
    if(!asia_egypt_individual_release_photo_ready($c['entries']))throw new RuntimeException('Both campus photographs must be verified before publication');
    return reviewed_individual_release_import($uid,$c,'curated.release.20261206.asia-egypt.','reviewed_asia_egypt_individual_release');
}
