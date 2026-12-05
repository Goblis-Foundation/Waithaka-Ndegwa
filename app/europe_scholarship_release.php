<?php
declare(strict_types=1);
require_once __DIR__.'/reviewed_individual_release.php';
/** Bounded, source-reviewed publication of nine individual scholarship rounds. */
function europe_scholarship_release_catalog(): array {
    $c=json_decode((string)file_get_contents(__DIR__.'/content/europe-scholarship-publication-20261205.json'),true,128,JSON_THROW_ON_ERROR);
    $expected=['cyprusaid-university-limassol-scholarships-2026-2027'=>'2026-12-30','emildai-erasmus-mundus-masters-2027-2029'=>'2027-01-17','aalto-masters-excellence-scholarships-2027'=>'','floodrisk-erasmus-mundus-scholarships-2027-2029'=>'','imesc-erasmus-mundus-scholarships-2027-2029'=>'','globe-erasmus-mundus-scholarships-2027-2029'=>'2027-01-04','eu4m-mechatronics-scholarships-2027-2029'=>'2027-01-15','lawgid-erasmus-mundus-scholarships-2027'=>'2027-02-15','wintour-erasmus-mundus-scholarships-2027-2029'=>''];
    if(($c['release']??null)!=='europe-scholarship-publication-20261205'||($c['checked_on']??null)!=='2026-12-05'||($c['review_through']??null)!=='2026-12-12'||array_column($c['entries'],'deadline_date','slug')!==$expected)throw new RuntimeException('Unexpected scholarship release.');
    foreach($c['entries']as$e){
        if(($e['routing']??'')!=='personal_only'||$e['type']!=='scholarship'||!europe_scholarship_timing_valid($e)||!in_array($e['slug'],$e['aliases'],true))throw new RuntimeException('Invalid individual scholarship scope or date.');
        foreach(['slug','title','organisation','topic','sectors','summary','support','countries','source_key','source_file','deadline_label','notice']as$k)if(!is_string($e[$k]??null)||trim($e[$k])==='')throw new RuntimeException('Missing reviewed field.');
        if(!in_array($e['source_file'],['cyprus-personal-opportunities-reviewed-20261205.json','europe-personal-opportunities-transfer-extension-20261205.json','europe-personal-opportunities-transfer-20261205.json','slovenia-personal-opportunities-reviewed-20261205.json','serbia-personal-opportunities-reviewed-20261205.json','bosnia-personal-opportunities-reviewed-20261205.json','montenegro-personal-opportunities-reviewed-20261205.json'],true))throw new RuntimeException('Unexpected source ledger.');
        $ledger=json_decode((string)file_get_contents(__DIR__.'/content/'.$e['source_file']),true,128,JSON_THROW_ON_ERROR);
        $matches=array_filter($ledger['items']??$ledger['entries']??[],static fn($r)=>($r['canonical_key']??$r['key']??'')===$e['source_key']);
        if(count($matches)!==1)throw new RuntimeException('Research provenance mismatch.');
        // Multiple award routes from the same programme do not become duplicate listings.
        if(isset($e['related_source_key'])){
            $primary=reset($matches);$active=$ledger['items']??[];
            // A related award may be excluded from the selectable research ledger while still
            // being required evidence for a previously reviewed canonical publication.
            $archived=array_values(array_filter($ledger['publication_provenance_only']??[],static fn($r)=>($r['provenance_only']??false)===true&&($r['editorial_selection']??null)===false&&($r['africa_benefit_verified']??null)===false));
            $related=array_values(array_filter(array_merge($active,$archived),static fn($r)=>($r['key']??'')===$e['related_source_key']));
            if(count($related)!==1||empty($primary['canonical_programme_id'])||($related[0]['canonical_programme_id']??null)!==$primary['canonical_programme_id']||($e['source_key']??'')===$e['related_source_key'])throw new RuntimeException('Related funding route provenance mismatch.');
        }
        desk_url($e['apply_url'],'application destination',true);
        foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
        foreach(['benefits','eligibility','conditions','steps']as$k)if(!is_array($e[$k]??null)||count($e[$k])<2)throw new RuntimeException('Missing scholarship details.');
        foreach(['context','fit','strategy','commitment']as$k)if(mb_strlen($e['guide'][$k]??'')<100)throw new RuntimeException('Incomplete guide.');
        if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    }
    return $c;
}
function europe_scholarship_timing_valid(array $e): bool {
    if($e['deadline_mode']==='unknown')return $e['deadline_iso']===null&&ol_date_valid($e['deadline_date'])&&empty($e['opens_iso']);
    $reviewed=[
        'aalto-masters-excellence-scholarships-2027'=>['2027-01-05T23:59:00+02:00','2026-12-07T09:00:00+02:00'],
        'floodrisk-erasmus-mundus-scholarships-2027-2029'=>['2027-01-03T23:59:00+01:00',''],
        'imesc-erasmus-mundus-scholarships-2027-2029'=>['2027-01-26T12:00:00+01:00','2026-11-09T15:00:00+01:00'],
        'wintour-erasmus-mundus-scholarships-2027-2029'=>['2026-12-17T23:59:00+01:00',''],
    ];
    return isset($reviewed[$e['slug']])&&$e['deadline_mode']==='fixed'&&$e['deadline_date']===''&&[$e['deadline_iso'],$e['opens_iso']??'']===$reviewed[$e['slug']];
}
// Backward-compatible entry points; the existing release markers and public records are unchanged.
function europe_scholarship_expired(array $e,?int $now=null): bool {return reviewed_individual_expired($e,$now);}
function europe_scholarship_input(array $e,string $checked): array {return reviewed_individual_input($e,$checked);}
function europe_scholarship_result(array $r): array {return reviewed_individual_result($r);}
function europe_scholarship_existing(array $entry,array $records): ?array {return reviewed_individual_existing($entry,$records);}
function europe_scholarship_release_import(int $uid): array {
    return reviewed_individual_release_import($uid,europe_scholarship_release_catalog(),'curated.release.20261205.europe_scholarship.','reviewed_europe_individual_release');
}
