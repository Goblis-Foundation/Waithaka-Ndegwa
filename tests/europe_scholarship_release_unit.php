<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/europe_scholarship_release.php';
$c=europe_scholarship_release_catalog();
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$ok(count($c['entries'])===2,'exact source-checked batch');
foreach($c['entries']as$e){
    $ok($e['deadline_iso']===null&&$e['deadline_mode']==='unknown','no invented deadline time');
    $ok(!ubunifu_personal_expired($e,strtotime('2026-12-05T12:00:00Z')),'future date at source review');
    $ok(ubunifu_personal_expired($e,strtotime('2027-01-20T00:00:00Z')),'date-only expiry');
    $r=['kind'=>'opportunity','slug'=>'old-alias','research_origin'=>['identity'=>$e['source_key']]];
    $ok(europe_scholarship_existing($e,[$r])===$r,'exact research identity duplicate');
    $r=['kind'=>'opportunity','fields'=>['source_url'=>$e['sources'][0][1]]];
    $ok(europe_scholarship_existing($e,[$r])===$r,'source duplicate held for review');
    $ok(europe_scholarship_existing($e,[['kind'=>'sponsored','slug'=>$e['slug']]])===null,'unrelated sponsored record excluded');
}
echo "PASS: reviewed scholarship manifest, source provenance, date precision and duplicate protection.\n";
