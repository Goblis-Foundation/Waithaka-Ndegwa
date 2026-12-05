<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
/** Four exact, independently reviewed personal routes serving Malawian applicants. */
function malawi_individual_release_catalog(?array $data=null,?array $ledger=null): array {
    $data??=json_decode((string)file_get_contents(__DIR__.'/content/malawi-individual-publication-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    $ledger??=json_decode((string)file_get_contents(__DIR__.'/content/malawi-personal-opportunities-reviewed-20261205.json'),true,64,JSON_THROW_ON_ERROR);
    $expected=[
        'uwc-malawi-scholarships-2027'=>['waithaka:malawi:uwc-entry-2027','UWC:MW-ENTRY-2027','scholarship','fixed','2027-01-05T23:59:00+02:00',''],
        'beit-trust-postgraduate-scholarships-2027-2028'=>['waithaka:malawi:beit-postgraduate-2027-2028','BEIT:POSTGRADUATE-2027-2028','scholarship','unknown',null,'2027-02-12'],
        'cega-african-research-fellowship-2027-2028'=>['waithaka:malawi:cega-fellowship-2027-2028','CEGA:FELLOWSHIP-2027-2028','fellowship','fixed','2027-01-17T17:00:00+00:00',''],
        'malawi-drsh-flexible-seed-grants'=>['waithaka:malawi:drsh-flexible-seed-grants','DRSH:MW-FLEXIBLE-SEED-ROLLING','research','rolling',null,''],
    ];
    if(($data['release']??'')!=='malawi-individual-opportunities-20261205'||($data['checked_on']??'')!=='2026-12-05'||($data['review_through']??'')!=='2026-12-12'||array_column($data['entries']??[],'slug')!==array_keys($expected))throw new RuntimeException('Unexpected Malawi individual release.');
    $scopes=opportunity_reviewed_country_scopes();
    $seen=[];
    foreach($data['entries']as$e){
        if(($e['routing']??'')!=='personal_only'||$e['source_file']!=='malawi-personal-opportunities-reviewed-20261205.json'||[$e['source_key'],$e['programme_id'],$e['type'],$e['deadline_mode'],$e['deadline_iso'],$e['deadline_date']]!==$expected[$e['slug']]||!empty($e['opens_iso'])||isset($e['related_source_key'])||!in_array($e['slug'],$e['aliases'],true)||($scopes[$e['slug']]??null)!==$e['eligible_country_slugs'])throw new RuntimeException('Invalid individual route, geography or deadline.');
        foreach($e['aliases']as$alias){if(!is_string($alias)||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)+$/D',$alias)||isset($seen[$alias]))throw new RuntimeException('Duplicate or invalid alias.');$seen[$alias]=true;}
        $matches=array_values(array_filter($ledger['items']??[],static fn($r)=>($r['key']??'')===$e['source_key']));
        if(count($matches)!==1||($matches[0]['africa_benefit_verified']??false)!==true||($matches[0]['canonical_programme_id']??'')!==$e['programme_id']||($matches[0]['eligible_country_slugs']??null)!==$e['eligible_country_slugs']||($matches[0]['deadline']??null)!==($e['deadline_iso']??($e['deadline_date']?:'rolling')))throw new RuntimeException('Individual research provenance mismatch.');
        if($e['sources'][0][1]!==$matches[0]['official_url']||$e['apply_url']!==$matches[0]['application_url'])throw new RuntimeException('Unexpected official route.');
        foreach(['slug','title','organisation','topic','sectors','summary','support','countries','deadline_label','notice']as$key)desk_text($e[$key]??null,$key,2000,true);
        desk_url($e['apply_url'],'application destination',true);
        foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
        foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($e[$key]??null)||count($e[$key])<2)throw new RuntimeException('Missing programme details.');
        foreach(['context','fit','strategy','commitment']as$key)if(mb_strlen($e['guide'][$key]??'')<100)throw new RuntimeException('Incomplete independent guidance.');
        if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    }
    return $data;
}
function malawi_individual_release_import(int $uid): array {
    return reviewed_individual_release_import($uid,malawi_individual_release_catalog(),'curated.release.20261205.malawi_individual.','reviewed_malawi_individual_release');
}
