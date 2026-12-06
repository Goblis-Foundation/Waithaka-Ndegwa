<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/choreomundus_individual_release.php';
$c=choreomundus_individual_release_catalog();$e=$c['entries'][0];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$i=reviewed_individual_input($e,$c['checked_on']);$fields=desk_fields($i,'opportunity',true);
$guard=(new DateTimeImmutable($e['deadline_iso']))->getTimestamp();$exact=(new DateTimeImmutable($e['official_deadline_iso']))->getTimestamp();
$ok($fields['deadline']===$guard&&$exact-$guard===59&&str_contains($e['deadline_label'],'23:59:59 EET'),'Minute storage cannot extend exact organiser cutoff; disclose precision.');
$ok(!reviewed_individual_expired($e,$guard-1)&&reviewed_individual_expired($e,$guard),'Conservative deadline boundary.');
$ok(str_contains($e['support'],'17 selected')&&str_contains($e['support'],'EUR 1,400')&&str_contains($e['notice'],'2026/27'),'Current-year funding distinguished from outdated source.');
foreach(opportunity_africa_countries()as$key=>$meta)$ok(opportunity_country_match(['kind'=>'opportunity','slug'=>$e['slug'],'fields'=>['countries'=>$e['countries']]],['slug'=>$key]+$meta),'Worldwide eligible applicant scope '.$key);
foreach($e['aliases']as$alias)$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$alias]])!==null,'Duplicate alias preserved.');
$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>'existing-choreomundus','fields'=>['source_url'=>$e['apply_url']]]])!==null,'Exact source prevents duplicate.');
foreach(['deadline_iso'=>$e['official_deadline_iso'],'routing'=>'institution_only','source_key'=>'wrong','deadline_mode'=>'rolling']as$key=>$value){
    $bad=$c;$bad['entries'][0][$key]=$value;
    try{choreomundus_individual_release_catalog($bad);$ok(false,'Invalid entry accepted');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid Choreomundus scope'),'Incorrect route/time rejected.');}
}
echo "PASS: Choreomundus current funding, worldwide eligibility, immutable source and conservative closing guard.\n";
