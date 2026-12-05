<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/europe_scholarship_release.php';
$c=europe_scholarship_release_catalog();
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$ok(count($c['entries'])===9,'exact source-checked batch');
foreach($c['entries']as$e){
    $ok(europe_scholarship_timing_valid($e),'reviewed exact or date-only timing');
    $ok(!europe_scholarship_expired($e,strtotime('2026-12-05T12:00:00Z')),'future at source review');
    $ok(europe_scholarship_expired($e,strtotime('2027-03-01T00:00:00Z')),'expiry');
    if($e['slug']==='aalto-masters-excellence-scholarships-2027'){
        $input=europe_scholarship_input($e,$c['checked_on']);
        $ok($input['opens_at']==='2026-12-07T10:00'&&$input['deadline']==='2027-01-06T00:59','exact Nairobi equivalent of Helsinki times');
        $ok(!europe_scholarship_expired($e,strtotime('2027-01-05T21:58:59Z'))&&europe_scholarship_expired($e,strtotime('2027-01-05T21:59:00Z')),'exact cutoff');
    }elseif($e['slug']==='floodrisk-erasmus-mundus-scholarships-2027-2029'){
        $input=europe_scholarship_input($e,$c['checked_on']);
        $ok($input['deadline']==='2027-01-04T01:59','partner-country CET deadline in Nairobi');
        $ok(!europe_scholarship_expired($e,strtotime('2027-01-03T22:58:59Z'))&&europe_scholarship_expired($e,strtotime('2027-01-03T22:59:00Z')),'FloodRISK exact cutoff');
    }elseif($e['slug']==='imesc-erasmus-mundus-scholarships-2027-2029'){
        $input=europe_scholarship_input($e,$c['checked_on']);
        $ok($input['opens_at']==='2026-11-09T17:00'&&$input['deadline']==='2027-01-26T14:00','indicative Paris dates retain published time conversion');
        $ok(str_contains($e['deadline_label'],'indicative'),'i-MESC timetable qualification retained');
    }elseif($e['slug']==='wintour-erasmus-mundus-scholarships-2027-2029'){
        $input=europe_scholarship_input($e,$c['checked_on']);
        $ok($input['deadline']==='2026-12-18T01:59','WINTOUR exact CET cutoff converted to Nairobi');
        $ok(!europe_scholarship_expired($e,strtotime('2026-12-17T22:58:59Z'))&&europe_scholarship_expired($e,strtotime('2026-12-17T22:59:00Z')),'WINTOUR scholarship cutoff; later self-funded call does not extend it');
    }else {
        $ok($e['deadline_iso']===null&&$e['deadline_mode']==='unknown','date-only sources remain date-only');
        $dateOnly=['globe-erasmus-mundus-scholarships-2027-2029'=>'2027-01-04','eu4m-mechatronics-scholarships-2027-2029'=>'2027-01-15','lawgid-erasmus-mundus-scholarships-2027'=>'2027-02-15'];
        if(isset($dateOnly[$e['slug']]))$ok($e['deadline_date']===$dateOnly[$e['slug']]&&empty($e['opens_iso'])&&str_contains($e['deadline_label'],'exact time not specified'),'New reviewed dates retain published precision');
    }
    $r=['kind'=>'opportunity','slug'=>'old-alias','research_origin'=>['identity'=>$e['source_key']]];
    $ok(europe_scholarship_existing($e,[$r])===$r,'exact research identity duplicate');
    if(isset($e['related_source_key'])){
        $ledger=json_decode((string)file_get_contents(dirname(__DIR__).'/app/content/'.$e['source_file']),true,128,JSON_THROW_ON_ERROR);
        $archive=array_values(array_filter($ledger['publication_provenance_only']??[],static fn($r)=>($r['key']??'')===$e['related_source_key']));
        $ok(count($archive)===1&&($archive[0]['provenance_only']??false)===true&&($archive[0]['editorial_selection']??null)===false&&($archive[0]['africa_benefit_verified']??null)===false,'Related evidence is retained outside selectable opportunities');
        $ok(!in_array($e['related_source_key'],array_column($ledger['items']??[],'key'),true),'Excluded alternate route not restored to selectable research');
        $alternative=['kind'=>'opportunity','research_origin'=>['identity'=>$e['related_source_key']]];
        $ok(europe_scholarship_existing($e,[$alternative])===$alternative,'related funding route is not published as a duplicate');
    }
    $r=['kind'=>'opportunity','fields'=>['source_url'=>$e['sources'][0][1]]];
    $ok(europe_scholarship_existing($e,[$r])===$r,'source duplicate held for review');
    $ok(europe_scholarship_existing($e,[['kind'=>'sponsored','slug'=>$e['slug']]])===null,'unrelated sponsored record excluded');
}
echo "PASS: reviewed scholarship manifest, source provenance, date precision and duplicate protection.\n";
