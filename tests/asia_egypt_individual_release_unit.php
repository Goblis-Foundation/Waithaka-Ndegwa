<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/asia_egypt_individual_release.php';
$c=asia_egypt_individual_release_catalog();[$ait,$ejust]=$c['entries'];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
foreach($c['entries']as$e){
    $f=desk_fields(reviewed_individual_input($e,$c['checked_on']),'opportunity',true);
    $ok($f['deadline_mode']==='unknown'&&$f['deadline']===null&&$f['deadline_date']===$e['deadline_date'],'Date-only deadline preserved');
    foreach($e['aliases']as$alias)$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$alias]])!==null,'Canonical alias preserved');
    $ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>'existing','fields'=>['apply_url'=>$e['apply_url']]]])!==null,'Application route deduplicated');
}
$ok(str_contains($ait['support'],'tuition only')&&str_contains(implode(' ',$ait['conditions']),'20,000'),'AIT is not fully funded');
$ok(str_contains($ejust['summary'],'20')&&str_contains($ejust['summary'],'22')&&str_contains(implode(' ',$ejust['conditions']),'separate pathway'),'Degree and postdoctoral awards remain distinct');
$ok(!asia_egypt_individual_release_photo_ready($c['entries'],static fn()=>null),'Missing photos block publication');
$fixture=static function($slug){$id=$slug==='ait-scholarships-january-2027'?'ait-library-2018':'ejust-campus-entrance-2020';$prefix='https://fixture.example/assets/images/editorial-photos-asia-egypt/'.$id.'-20261206-campus-v1';return ['real_photo'=>true,'illustration'=>false,'url'=>$prefix.'.jpg','small_url'=>$prefix.'-small.jpg'];};
$ok(asia_egypt_individual_release_photo_ready($c['entries'],$fixture),'Both immutable image assignments required');
foreach(['deadline_date'=>'2026-12-11','deadline_iso'=>'2026-12-10T23:59:00+07:00','routing'=>'institution_only','apply_url'=>'https://example.invalid/']as$key=>$value){$bad=$c;$bad['entries'][0][$key]=$value;$rejected=false;try{asia_egypt_individual_release_catalog($bad);}catch(RuntimeException $e){$rejected=true;}$ok($rejected,'Unexpected publication change rejected');}
echo "PASS: AIT and E-JUST individual scholarship dates, provenance, funding boundaries, duplicate safeguards and reviewed images.\n";
