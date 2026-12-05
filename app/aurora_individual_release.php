<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
/** Exact source-reviewed individual research assignment; nomination-only prizes remain in the research ledger. */
function aurora_individual_release_catalog(?array $data=null,?array $ledger=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/aurora-individual-publication-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    $ledger??=json_decode((string)file_get_contents(__DIR__.'/content/armenia-personal-opportunities-reviewed-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    if(($data['release']??'')!=='aurora-individual-research-20261205'||($data['checked_on']??'')!=='2026-12-05'||($data['review_through']??'')!=='2026-12-12'||array_column($data['entries']??[],'slug')!==['aurora-humanitarian-research-grants'])throw new RuntimeException('Unexpected Aurora individual release.');
    $e=$data['entries'][0];
    if(($e['routing']??'')!=='personal_only'||[$e['source_key'],$e['source_file'],$e['programme_id'],$e['type'],$e['deadline_mode'],$e['deadline_iso'],$e['deadline_date']]!==['waithaka:armenia:aurora-research-grants-2026-rolling','armenia-personal-opportunities-reviewed-20261205.json','AM:AURORA-RESEARCH-GRANTS-2026-ROLLING','research','unknown',null,'']||!empty($e['opens_iso'])||isset($e['related_source_key'])||$e['aliases']!==['aurora-humanitarian-research-grants','aurora-research-grants','aurora-research-grants-2026-rolling'])throw new RuntimeException('Invalid Aurora individual route or unverified deadline.');
    $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$e['source_key']));
    if(count($matches)!==1||($matches[0]['africa_benefit_verified']??false)!==true||($matches[0]['canonical_programme_id']??'')!==$e['programme_id']||($matches[0]['type']??'')!=='individual_research_assignment_stipend_not_project_cash'||($matches[0]['status']??'')!=='official_application_invitation_available_no_fixed_deadline_published'||($matches[0]['deadline']??null)!==null)throw new RuntimeException('Aurora research provenance mismatch.');
    if($e['sources'][0][1]!=='https://aurorahumanitarian.org/en/researchgrants'||$e['apply_url']!==$matches[0]['application_url']||$e['sources'][0][1]!==$matches[0]['official_url'])throw new RuntimeException('Unexpected official application route.');
    foreach(['slug','title','organisation','topic','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
    desk_fields(reviewed_individual_input($e,$data['checked_on']),'opportunity',true);
    foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
    foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Missing programme details.');
    foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guidance.');
    if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    return $data;
}
function aurora_individual_release_import(int $uid): array {
    return reviewed_individual_release_import($uid,aurora_individual_release_catalog(),'curated.release.20261205.aurora_individual.','reviewed_aurora_individual_release');
}
