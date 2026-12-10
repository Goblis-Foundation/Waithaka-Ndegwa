<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
require_once __DIR__.'/editorial_photos.php';
function humboldt_individual_release_catalog(?array $data=null):array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/humboldt-individual-publication-20261210.json'),true,64,JSON_THROW_ON_ERROR);
    if(($data['release']??'')!=='humboldt-individual-residency-20261210'||($data['checked_on']??'')!=='2026-12-10'||($data['review_through']??'')!=='2026-12-13'||array_column($data['entries']??[],'slug')!==['humboldt-residency-oceanic-horizons-2027'])throw new RuntimeException('Unexpected Humboldt release scope');
    $e=$data['entries'][0];
    $expected=['fellowship','innovation','personal_only','global-personal-opportunities-reviewed-20261209.json','humboldt:residency:oceanic-horizons:2027','DE:AVH:HUMBOLDT-RESIDENCY:2027','unknown','2026-12-14','https://www.humboldt-foundation.de/en/apply/sponsorship-programmes/humboldt-residency-programme/humboldt-residency-programme-call-for-applications'];
    if([$e['type']??null,$e['topic']??null,$e['routing']??null,$e['source_file']??null,$e['source_key']??null,$e['programme_id']??null,$e['deadline_mode']??null,$e['deadline_date']??null,$e['apply_url']??null]!==$expected||!array_key_exists('deadline_iso',$e)||$e['deadline_iso']!==null||!empty($e['opens_iso'])||isset($e['related_source_key'])||array_column($e['sources']??[],1)!==['https://www.humboldt-foundation.de/en/apply/sponsorship-programmes/humboldt-residency-programme/humboldt-residency-programme-call-for-applications','https://www.humboldt-foundation.de/en/apply/sponsorship-programmes/humboldt-residency-programme']||($e['aliases']??null)!==['humboldt-residency-oceanic-horizons-2027','humboldt-residency-programme-2027','humboldt-residency-programme-oceanic-horizons-2027']||($e['asset_permissions']??null)!=='Reviewed photograph: Ian Kiptoo; CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/); https://commons.wikimedia.org/wiki/File:Container_ship_exiting_Mombasa_port.jpg. Resized and fitted without cropping; comparative thematic context only.')throw new RuntimeException('Humboldt source, attribution, routing or deadline differs');
    $ledger=json_decode((string)file_get_contents(__DIR__.'/content/global-personal-opportunities-reviewed-20261209.json'),true,64,JSON_THROW_ON_ERROR);
    $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')==='humboldt:residency:oceanic-horizons:2027'));
    if(count($matches)!==1)throw new RuntimeException('Humboldt provenance unavailable');
    $row=$matches[0];
    if(($row['canonical_programme_id']??'')!=='DE:AVH:HUMBOLDT-RESIDENCY:2027'||($row['status']??'')!=='OPEN_OFFICIAL_CIVIL_SOCIETY_PRACTITIONER'||($row['deadline']??'')!=='2026-12-14'||($row['application_url']??'')!==$e['apply_url']||($row['africa_benefit_verified']??false)!==true||($row['research_only_not_public']??false)!==true||($row['application_status']??'')!=='not_submitted')throw new RuntimeException('Humboldt research provenance differs');
    foreach(['title','organisation','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
    foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Malformed source');desk_url($s[1],'official source',true);}
    foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Incomplete individual guide');
    foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete preparation guidance');
    if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Missing preparation checklist');
    desk_fields(reviewed_individual_input($e,$data['checked_on']),'opportunity',true);
    return $data;
}
function humboldt_individual_release_photo_ready(?callable $photo=null):bool {
    $photo??=static fn(string $slug)=>ep_photo($slug,'opportunities');
    $image=$photo('humboldt-residency-oceanic-horizons-2027');
    $prefix='/assets/images/editorial-photos-maritime/mombasa-container-ship-20261206-maritime-v1';
    if(!$image||($image['photo_id']??'')!=='mombasa-container-ship'||($image['real_photo']??false)!==true||!empty($image['illustration'])||($image['license']??'')!=='CC BY 4.0'||!str_contains($image['caption']??'','not a photograph of the German residency')||parse_url((string)($image['url']??''),PHP_URL_PATH)!==$prefix.'.jpg'||parse_url((string)($image['small_url']??''),PHP_URL_PATH)!==$prefix.'-small.jpg')return false;
    foreach(['.jpg'=>'2068d692c7005694786ec99218650ded7a701f5f03197636043b92f61ebf3ff6','-small.jpg'=>'7694cfa996ac76feb16cc5b4bd20ddc84381801e294b0524d2be541200e7b191']as$suffix=>$digest){
        $file=dirname(__DIR__).$prefix.$suffix;
        if(!is_file($file)||hash_file('sha256',$file)!==$digest)return false;
    }
    return true;
}
function humboldt_individual_release_import(int $uid):array {
    $c=humboldt_individual_release_catalog();
    if(!humboldt_individual_release_photo_ready())throw new RuntimeException('Reviewed maritime photograph must be present before publication');
    return reviewed_individual_release_import($uid,$c,'curated.release.20261210.humboldt.','reviewed_humboldt_individual_release');
}
