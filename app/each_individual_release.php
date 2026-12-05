<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
/** One exact, date-only reviewed first-round scholarship. Later tuition-only routes are not new scholarship listings. */
function each_individual_release_catalog(?array $data=null,?array $ledger=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/each-individual-publication-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    $ledger??=json_decode((string)file_get_contents(__DIR__.'/content/estonia-personal-opportunities-reviewed-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    if(($data['release']??'')!=='each-estonia-individual-scholarship-20261205'||($data['checked_on']??'')!=='2026-12-05'||($data['review_through']??'')!=='2026-12-12'||array_column($data['entries']??[],'slug')!==['each-erasmus-mundus-analytical-chemistry-2027'])throw new RuntimeException('Unexpected EACH release.');
    $e=$data['entries'][0];
    if(($e['routing']??'')!=='personal_only'||[$e['source_key'],$e['source_file'],$e['programme_id'],$e['type'],$e['deadline_mode'],$e['deadline_iso'],$e['deadline_date']]!==['waithaka:estonia:each-erasmus-mundus-masters-2027','estonia-personal-opportunities-reviewed-20261205.json','EU:EMJM:EACH-ANALYTICAL-CHEMISTRY-2027','scholarship','unknown',null,'2027-01-05']||!empty($e['opens_iso'])||isset($e['related_source_key'])||$e['aliases']!==['each-erasmus-mundus-analytical-chemistry-2027','each-erasmus-mundus-masters-2027','each-analytical-chemistry-erasmus-mundus-2027'])throw new RuntimeException('Invalid EACH scope or deadline.');
    $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$e['source_key']));
    if(count($matches)!==1||($matches[0]['africa_benefit_verified']??false)!==true||($matches[0]['canonical_programme_id']??'')!==$e['programme_id']||($matches[0]['status']??'')!=='open_until_2027-01-05'||($matches[0]['deadline']??'')!=='2027-01-05')throw new RuntimeException('EACH research provenance mismatch.');
    if($e['apply_url']!=='https://each.ut.ee/EACH/admission-requirements/'||$e['sources'][0][1]!==$e['apply_url']||$matches[0]['application_url']!==$e['apply_url']||$matches[0]['official_url']!==$e['apply_url']||$e['sources'][1][1]!=='https://each.ut.ee/EACH/tuition-fees-scholarships/')throw new RuntimeException('Unexpected EACH official source.');
    foreach(['slug','title','organisation','topic','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
    desk_fields(reviewed_individual_input($e,$data['checked_on']),'opportunity',true);
    foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
    foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Incomplete scholarship details.');
    foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guidance.');
    if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    return $data;
}
function each_individual_release_import(int $uid): array {
    return reviewed_individual_release_import($uid,each_individual_release_catalog(),'curated.release.20261205.each_individual.','reviewed_each_individual_release');
}
