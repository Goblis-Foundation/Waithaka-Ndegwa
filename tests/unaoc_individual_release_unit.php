<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/unaoc_individual_release.php';
$c=unaoc_individual_release_catalog();$e=$c['entries'][0];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$in=reviewed_individual_input($e,$c['checked_on']);
$ok($in['deadline_mode']==='unknown'&&$in['deadline']===''&&$in['deadline_date']==='2027-01-15','Date-only source must not acquire a fabricated closing time');
$ok(!reviewed_individual_expired($e,strtotime('2027-01-16T11:59:59Z'))&&reviewed_individual_expired($e,strtotime('2027-01-16T12:00:00Z')),'Worldwide date-only editorial boundary');
$ok(str_contains($e['support'],'up to USD 2,000')&&str_contains($e['support'],'No guaranteed grant'),'Conditional individual maximum is not a guaranteed award');
$ok(str_contains(implode(' ',$e['conditions']),'not require personal expenditure'),'Core action must not require personal expenditure');
$existing=['kind'=>'opportunity','slug'=>'other','research_origin'=>['identity'=>$e['source_key']]];
$ok(reviewed_individual_existing($e,[$existing])===$existing,'Exact originating individual programme identity prevents duplicate');
$ok(reviewed_individual_existing($e,[['kind'=>'sponsored','slug'=>$e['slug']]])===null,'Sponsored record does not impersonate individual call');
$wrong=$c;$wrong['entries'][0]['routing']='organisation_only';
try{unaoc_individual_release_catalog($wrong);$ok(false,'Reject organization-only pathway');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid individual route'),'Reject organization-only pathway');}
$wrong=$c;$wrong['entries'][0]['deadline_iso']='2027-01-15T23:59:00+03:00';
try{unaoc_individual_release_catalog($wrong);$ok(false,'Reject invented exact cutoff');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'Invalid individual route'),'Reject invented exact cutoff');}
$ledger=json_decode((string)file_get_contents(dirname(__DIR__).'/app/content/kenya-unaoc-generation-dialogue-reviewed-20261205.json'),true,64,JSON_THROW_ON_ERROR);
$ledger['items'][0]['africa_benefit_verified']=false;
try{unaoc_individual_release_catalog($c,$ledger);$ok(false,'Unverified geography must fail');}catch(RuntimeException $x){$ok(str_contains($x->getMessage(),'provenance mismatch'),'Reject unverified geography');}
echo "PASS: individual UNAOC pathway, source identity, conditional award, date precision and duplicate protection.\n";
