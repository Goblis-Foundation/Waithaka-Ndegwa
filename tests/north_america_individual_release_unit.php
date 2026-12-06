<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/north_america_individual_release.php';
$c=north_america_individual_release_catalog();[$sfu,$nd]=$c['entries'];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$s=desk_fields(reviewed_individual_input($sfu,$c['checked_on']),'opportunity',true);
$n=desk_fields(reviewed_individual_input($nd,$c['checked_on']),'opportunity',true);
$instant=(new DateTimeImmutable('2026-12-16T10:59:00+03:00'))->getTimestamp();
$ok(str_contains($s['asset_permissions'],'CC BY 2.0')&&str_contains($n['asset_permissions'],'CC BY-SA 3.0'),'Exact reviewed photographic permissions retained in private editorial record.');
$ok($s['deadline']===$instant&&$s['deadline_date']===''&&!reviewed_individual_expired($sfu,$instant-1)&&reviewed_individual_expired($sfu,$instant),'SFU exact Pacific deadline retained.');
$ok(str_contains($sfu['support'],'CAD 140,000')&&str_contains($sfu['notice'],'conflicting 20 December'),'SFU amount and conflicting older deadline explicitly retained.');
$ok($n['deadline']===null&&$n['deadline_date']==='2026-12-15'&&$n['deadline_mode']==='unknown'&&str_contains($nd['notice'],'No official closing hour'),'Notre Dame date-only deadline never invents a cutoff.');
$ok(str_contains($nd['support'],'Competitive')&&str_contains(implode(' ',$nd['conditions']),'USD 75'),'Merit award and application cost are conditional.');
foreach($c['entries']as$e){
    foreach($e['aliases']as$alias)$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$alias]])!==null,'Duplicate slug alias preserved.');
    $ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>'existing','fields'=>['apply_url'=>$e['apply_url']]]])!==null,'Exact application route deduplication.');
}
$ok(!north_america_individual_release_photo_ready($c['entries'],static fn($slug)=>null),'Unreviewed photographs cannot be published.');
$fixture=static function($slug){$id=$slug==='sfu-international-undergraduate-scholars-entrance-2027'?'sfu-burnaby-campus':'notre-dame-golden-dome';$prefix='https://fixture.example/assets/images/editorial-photos-north-america/'.$id.'-20261206-north-america-v1';return ['real_photo'=>true,'illustration'=>false,'url'=>$prefix.'.jpg','small_url'=>$prefix.'-small.jpg'];};
$ok(north_america_individual_release_photo_ready($c['entries'],$fixture),'Both exact reviewed responsive image paths required.');
$ok(!north_america_individual_release_photo_ready($c['entries'],static fn($slug)=>array_replace($fixture($slug),['illustration'=>true])),'Illustration cannot pass the photographic gate.');
foreach([['entry'=>0,'field'=>'deadline_iso','value'=>'2026-12-20T23:59:00-08:00'],['entry'=>1,'field'=>'deadline_iso','value'=>'2026-12-15T23:59:00-05:00'],['entry'=>0,'field'=>'routing','value'=>'institution_only'],['entry'=>1,'field'=>'apply_url','value'=>'https://example.invalid/']]as$change){
    $bad=$c;$bad['entries'][$change['entry']][$change['field']]=$change['value'];
    $rejected=false;try{north_america_individual_release_catalog($bad);}catch(RuntimeException $e){$rejected=true;}$ok($rejected,'Changed deadline, routing or source rejected.');
}
echo "PASS: two reviewed current-cycle individual awards, exact/date-only deadline distinction, source and duplicate safeguards, and photographic publication gate.\n";
