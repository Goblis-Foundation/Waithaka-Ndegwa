<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
/** Bounded publication of the independently reviewed individual pathway only. */
function unaoc_individual_release_catalog(?array $data=null,?array $ledger=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/unaoc-individual-publication-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    $ledger??=json_decode((string)file_get_contents(__DIR__.'/content/kenya-unaoc-generation-dialogue-reviewed-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    if(($data['release']??'')!=='unaoc-individual-peacebuilders-20261205'||($data['checked_on']??'')!=='2026-12-05'||($data['review_through']??'')!=='2026-12-12'||array_column($data['entries']??[],'slug')!==['unaoc-generation-dialogue-young-peacebuilders-2027'])throw new RuntimeException('Unexpected individual release.');
    $e=$data['entries'][0];
    if(($e['routing']??'')!=='personal_only'||$e['type']!=='training'||$e['source_file']!=='kenya-unaoc-generation-dialogue-reviewed-20261205.json'||$e['source_key']!=='waithaka:kenya:unaoc-generation-dialogue-pathway-a-2027'||$e['deadline_mode']!=='unknown'||$e['deadline_iso']!==null||$e['deadline_date']!=='2027-01-15'||!empty($e['opens_iso'])||isset($e['related_source_key'])||!in_array($e['slug'],$e['aliases'],true))throw new RuntimeException('Invalid individual route or deadline.');
    $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$e['source_key']));
    if(count($matches)!==1||($matches[0]['africa_benefit_verified']??false)!==true||($matches[0]['canonical_programme_id']??'')!=='UN:UNAOC-GENERATION-DIALOGUE-2027-PATHWAY-A'||($matches[0]['deadline']??'')!==$e['deadline_date'])throw new RuntimeException('Individual research provenance mismatch.');
    if($e['apply_url']!=='https://apply.unaoc.org/gendialogue/'||$e['sources'][0][1]!==$matches[0]['official_url']||$e['apply_url']!==$matches[0]['application_url'])throw new RuntimeException('Unexpected official route.');
    foreach(['slug','title','organisation','topic','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
    desk_url($e['apply_url'],'application destination',true);
    foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
    foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Missing individual programme details.');
    foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guidance.');
    if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    return $data;
}
function unaoc_individual_release_import(int $uid): array {
    return reviewed_individual_release_import($uid,unaoc_individual_release_catalog(),'curated.release.20261205.unaoc_individual.','reviewed_unaoc_individual_release');
}
