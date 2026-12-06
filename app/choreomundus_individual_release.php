<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
/** Single current, source-reviewed multinational individual award. */
function choreomundus_individual_release_catalog(?array $data=null,?array $ledger=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/choreomundus-individual-publication-20261206.json'),true,64,JSON_THROW_ON_ERROR);
    $ledger??=json_decode((string)file_get_contents(__DIR__.'/content/lithuania-personal-opportunities-reviewed-20261206.json'),true,64,JSON_THROW_ON_ERROR);
    if(($data['release']??'')!=='choreomundus-lithuania-individual-scholarship-20261206'||($data['checked_on']??'')!=='2026-12-06'||($data['review_through']??'')!=='2026-12-13'||array_column($data['entries']??[],'slug')!==['choreomundus-erasmus-mundus-scholarships-2027'])throw new RuntimeException('Unexpected Choreomundus release.');
    $e=$data['entries'][0];
    if(($e['routing']??'')!=='personal_only'||[$e['source_key'],$e['source_file'],$e['programme_id'],$e['type'],$e['deadline_mode'],$e['deadline_iso'],$e['deadline_date'],$e['official_deadline_iso']]!==['waithaka:lithuania:choreomundus-emjm-2027','lithuania-personal-opportunities-reviewed-20261206.json','EU:EMJM:CHOREOMUNDUS-2027','scholarship','fixed','2027-01-15T23:59:00+02:00','','2027-01-15T23:59:59+02:00']||!empty($e['opens_iso'])||isset($e['related_source_key'])||$e['aliases']!==['choreomundus-erasmus-mundus-scholarships-2027','choreomundus-emjm-2027','choreomundus-erasmus-mundus-2027-2028'])throw new RuntimeException('Invalid Choreomundus scope or deadline.');
    $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$e['source_key']));
    if(count($matches)!==1||($matches[0]['africa_benefit_verified']??false)!==true||($matches[0]['canonical_programme_id']??'')!==$e['programme_id']||($matches[0]['status']??'')!=='open_until_2027-01-15_current_award_terms_verified'||($matches[0]['official_deadline_iso']??'')!==$e['official_deadline_iso']||($matches[0]['catalogue_guard_iso']??'')!==$e['deadline_iso']||($matches[0]['current_funding_source']??'')!=='https://studyin.lt/programs/choreomundus-erasmus-mundus-master-in-dance-and-movement-as-practical-knowledge-and-heritage/')throw new RuntimeException('Choreomundus research provenance mismatch.');
    if($e['apply_url']!=='https://choreomundus.org/for-applicants/how-to-apply'||$e['sources'][0][1]!==$e['apply_url']||$matches[0]['application_url']!==$e['apply_url']||$matches[0]['official_url']!==$e['apply_url']||array_column($e['sources'],1)!==['https://choreomundus.org/for-applicants/how-to-apply','https://choreomundus.org/for-applicants/deadlines','https://studyin.lt/programs/choreomundus-erasmus-mundus-master-in-dance-and-movement-as-practical-knowledge-and-heritage/','https://choreomundus.org/for-applicants/admission-requirements','https://choreomundus.org/for-applicants/funding'])throw new RuntimeException('Unexpected Choreomundus official sources.');
    foreach(['slug','title','organisation','topic','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
    desk_fields(reviewed_individual_input($e,$data['checked_on']),'opportunity',true);
    foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
    foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Incomplete scholarship details.');
    foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guidance.');
    if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    return $data;
}
function choreomundus_individual_release_import(int $uid): array {
    return reviewed_individual_release_import($uid,choreomundus_individual_release_catalog(),'curated.release.20261206.choreomundus.','reviewed_choreomundus_individual_release');
}
