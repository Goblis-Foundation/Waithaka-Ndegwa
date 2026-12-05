<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/malawi_individual_release.php';
$c=malawi_individual_release_catalog();[$uwc,$beit,$cega,$drsh]=$c['entries'];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$u=reviewed_individual_input($uwc,$c['checked_on']);$ok($u['deadline']==='2027-01-06T00:59'&&str_contains($uwc['notice'],'disagree'),'Earlier UWC cutoff in Nairobi with disclosed conflict');
$ok(reviewed_individual_expired($uwc,strtotime('2027-01-05T21:59:00Z')),'UWC closes at earlier published deadline');
$b=reviewed_individual_input($beit,$c['checked_on']);$ok($b['deadline_mode']==='unknown'&&$b['deadline_date']==='2027-02-12'&&$b['deadline']==='','Beit date only; partner cutoff not generalized');
$g=reviewed_individual_input($cega,$c['checked_on']);$ok($g['deadline']==='2027-01-17T20:00'&&str_contains(implode(' ',$cega['conditions']),'prohibits generative AI'),'CEGA exact cutoff and application writing restriction');
$d=reviewed_individual_input($drsh,$c['checked_on']);$ok($d['deadline_mode']==='rolling'&&$d['deadline']===''&&$d['deadline_date']===''&&!reviewed_individual_expired($drsh,strtotime('2030-01-01')),'Rolling call has no invented deadline');
$ok(str_contains(implode(' ',$drsh['conditions']),'while another overview page refers to USD'),'Currency discrepancy preserved');
foreach($c['entries']as$e){
    desk_fields(reviewed_individual_input($e,$c['checked_on']),'opportunity',true);
    $ok(opportunity_country_match(['kind'=>'opportunity','slug'=>$e['slug']],opportunity_country('malawi')),'Malawi country coverage retained');
    $ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$e['slug']]])!==null,'Known publication retained');
}
$wrong=$c;$wrong['entries'][1]['eligible_country_slugs'][]='south-africa';
try{malawi_individual_release_catalog($wrong);$ok(false,'Reject host-country eligibility');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid individual route'),'Host-country eligibility rejected');}
$wrong=$c;$wrong['entries'][0]['deadline_iso']='2027-01-06T23:59:00+01:00';
try{malawi_individual_release_catalog($wrong);$ok(false,'Reject later contradictory portal cutoff');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid individual route'),'Later contradictory cutoff rejected');}
echo "PASS: four Malawi individual releases, exact geography, conflicting source disclosure and duplicate safeguards.\n";
