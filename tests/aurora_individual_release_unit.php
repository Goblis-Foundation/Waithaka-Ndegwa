<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/aurora_individual_release.php';
$c=aurora_individual_release_catalog();$e=$c['entries'][0];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$i=reviewed_individual_input($e,$c['checked_on']);
$ok($i['deadline_mode']==='unknown'&&$i['deadline_date']===''&&$i['deadline']==='','No invented deadline or rolling promise.');
$ok(!reviewed_individual_expired($e,strtotime('2026-12-05')),'No synthetic closing date.');
$ok(str_contains($e['support'],'amount not published')&&str_contains($e['support'],'not funding for an independent'),'Stipend not misrepresented as grant capital.');
foreach(opportunity_africa_countries()as$key=>$meta)$ok(opportunity_country_match(['kind'=>'opportunity','slug'=>$e['slug'],'fields'=>['countries'=>$e['countries']]],['slug'=>$key]+$meta),'Worldwide research route includes '.$key);
foreach($e['aliases']as$alias)$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$alias]])!==null,'Existing exact alias preserved.');
$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>'unrelated-existing','fields'=>['source_url'=>$e['sources'][0][1]]]])!==null,'Identical source prevents duplicate publication.');
foreach(['deadline_mode'=>'rolling','deadline_date'=>'2026-12-31','source_key'=>'waithaka:armenia:aurora-prize-2027','routing'=>'institution_only']as$key=>$value){
    $bad=$c;$bad['entries'][0][$key]=$value;
    try{aurora_individual_release_catalog($bad);$ok(false,'Invalid release accepted');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid Aurora individual route'),'Incorrect route or deadline rejected.');}
}
echo "PASS: reviewed personal Aurora assignment, precise deadline, worldwide eligibility, and duplicate safeguards.\n";
