<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/opportunity_lifecycle_policy.php';
require_once dirname(__DIR__).'/app/publishing_desk_policy.php';
require_once dirname(__DIR__).'/app/humboldt_individual_release.php';
$c=humboldt_individual_release_catalog();$e=$c['entries'][0];
$ok=static function(bool $p,string $why):void{if(!$p)throw new RuntimeException($why);};
$f=desk_fields(reviewed_individual_input($e,$c['checked_on']),'opportunity',true);
$ok($f['deadline_mode']==='unknown'&&$f['deadline']===null&&$f['deadline_date']==='2026-12-14','Date-only closing date preserved');
$ok(!reviewed_individual_expired($e,strtotime('2026-12-15T11:59:59Z'))&&reviewed_individual_expired($e,strtotime('2026-12-15T12:00:00Z')),'Conservative date-only expiry, not an asserted organizer time');
foreach($e['aliases']as$alias)$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','slug'=>$alias]])!==null,'Alias deduplication');
$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','research_origin'=>['identity'=>$e['source_key']]]])!==null,'Research identity deduplication');
$ok(reviewed_individual_existing($e,[['kind'=>'opportunity','fields'=>['apply_url'=>$e['apply_url']]]])!==null,'Application route deduplication');
$ok(!humboldt_individual_release_photo_ready(static fn()=>null),'Missing photo blocks publication');
$fixture=static fn()=>['photo_id'=>'mombasa-container-ship','real_photo'=>true,'illustration'=>false,'license'=>'CC BY 4.0','caption'=>'A container ship leaving Mombasa Port, Kenya, photographed between 2016 and 2022 (exact date unknown). Comparative ocean-economy and maritime commerce context for the Oceanic Horizons theme; not a photograph of the German residency, its venues or participants.','url'=>'https://fixture.example/assets/images/editorial-photos-maritime/mombasa-container-ship-20261206-maritime-v1.jpg','small_url'=>'https://fixture.example/assets/images/editorial-photos-maritime/mombasa-container-ship-20261206-maritime-v1-small.jpg'];
$ok(humboldt_individual_release_photo_ready($fixture),'Exact two reviewed responsive assets and contextual metadata');
foreach(['deadline_date'=>'2026-12-15','deadline_iso'=>'2026-12-14T23:59:00+01:00','routing'=>'institution_only','apply_url'=>'https://example.invalid/']as$key=>$value){$bad=$c;$bad['entries'][0][$key]=$value;$rejected=false;try{humboldt_individual_release_catalog($bad);}catch(RuntimeException $x){$rejected=true;}$ok($rejected,'Unreviewed scope or date refused');}
echo "PASS: Humboldt individual source, date, duplicate and exact photographic publication gates.\n";
