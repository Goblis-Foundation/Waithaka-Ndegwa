<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/each_individual_release.php';
$c=each_individual_release_catalog();$e=$c['entries'][0];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$i=reviewed_individual_input($e,$c['checked_on']);
$ok($i['deadline_mode']==='unknown'&&$i['deadline_date']==='2027-01-05'&&$i['deadline']==='','Date-only official closing, no invented time.');
$ok(!reviewed_individual_expired($e,strtotime('2026-12-05'))&&reviewed_individual_expired($e,strtotime('2027-01-07')),'First scholarship round expires.');
$ok(str_contains(implode(' ',$e['eligibility']),'Kenya is not listed')&&str_contains(implode(' ',$e['conditions']),'not Erasmus Mundus scholarships'),'Degree completion and second-round distinction retained.');
foreach(opportunity_africa_countries()as$key=>$meta)$ok(opportunity_country_match(['kind'=>'opportunity','slug'=>$e['slug'],'fields'=>['countries'=>$e['countries']]],['slug'=>$key]+$meta),'Worldwide eligible applicant scope '.$key);
foreach($e['aliases']as$alias)$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$alias]])!==null,'Duplicate alias preserved.');
$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>'existing-each','fields'=>['source_url'=>$e['apply_url']]]])!==null,'Same official source prevents duplicate.');
foreach(['deadline_date'=>'2027-02-15','deadline_mode'=>'rolling','routing'=>'institution_only','source_key'=>'wrong']as$key=>$value){
    $bad=$c;$bad['entries'][0][$key]=$value;
    try{each_individual_release_catalog($bad);$ok(false,'Invalid EACH entry accepted');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid EACH scope'),'Incorrect route/date rejected.');}
}
echo "PASS: EACH source provenance, individual scholarship timing, worldwide applicants and duplicate guards.\n";
