<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/personal_applications.php';
$store=[];
function comm_get(string $key,array $default=[]):array{return $GLOBALS['store'][$key]??$default;}
function comm_put(string $key,array $v):void{$GLOBALS['store'][$key]=$v;}
function comm_lock(string $key,callable $fn):mixed{return $fn();}
function comm_config():array{return ['owner'=>1];}
function is_post():bool{return false;}
function comm_records(string $prefix,int $limit):array{
    if($prefix!=='personal.application'||$limit!==2000||!isset($GLOBALS['registerFixture']))throw new RuntimeException('An unrelated record cannot be read');
    return $GLOBALS['registerFixture'];
}
function not_found():void{$GLOBALS['view']='not_found';}
function render_write(string $name,array $context):void{$GLOBALS['view']=$context;}
function ok(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected rejection');}
$in=['title'=>'Fixture scholarship','provider'=>'Fixture university','round'=>'2027','official_source'=>'https://example.invalid/scholarships','submitted_on'=>'2026-12-01','reference'=>'FIXTURE-1','submission_evidence'=>'Fixture receipt reference','personal_ack'=>'1','requested_amount'=>'1000','requested_currency'=>'USD'];
reject(fn()=>wpa_submission($in,9,1));
reject(fn()=>wpa_submission(array_replace($in,['personal_ack'=>'0']),1,1));
reject(fn()=>wpa_submission(array_replace($in,['submission_evidence'=>'']),1,1));
reject(fn()=>wpa_submission(array_replace($in,['submission_evidence'=>"\u{00a0}\u{200b}"]),1,1));
reject(fn()=>wpa_submission(array_replace($in,['official_source'=>'https://example.invalid/?token=secret']),1,1));
$r=wpa_submission($in,1,1);
ok($r['capacity']==='individual'&&$r['status']==='submitted'&&$r['received']['amount']===''&&count($store)===1,'Actual personal submission does not imply an award or receipt');
reject(fn()=>wpa_submission($in,1,1));
reject(fn()=>wpa_submission(array_replace($in,['provider'=>"\u{00a0}Fixture university\u{00a0}",'title'=>"FIXTURE\tSCHOLARSHIP"]),1,1));
reject(fn()=>wpa_submission(array_replace($in,['title'=>"FIXTURE\tSCHOLARSHIP",'reference'=>'DIFFERENT']),1,1));
$update=['id'=>$r['id'],'version'=>'1','status'=>'shortlisted','outcome_date'=>'2026-12-02','outcome_evidence'=>'Fixture selection receipt'];
reject(fn()=>wpa_outcome($update,9,1));
reject(fn()=>wpa_outcome(array_replace($update,['outcome_evidence'=>'']),1,1));
reject(fn()=>wpa_outcome(array_replace($update,['outcome_evidence'=>"\u{200b}"]),1,1));
reject(fn()=>wpa_outcome(array_replace($update,['award_amount'=>'1000','award_currency'=>'USD']),1,1));
$s=wpa_outcome($update,1,1);
ok($s['status']==='shortlisted'&&$s['version']===2&&$s['award']['amount']==='','Shortlist is not award');
reject(fn()=>wpa_outcome($update,1,1));
$a=wpa_outcome(array_replace($update,['version'=>'2','status'=>'awarded','award_amount'=>'1000','award_currency'=>'USD','outcome_evidence'=>'Fixture award notice']),1,1);
ok($a['received']['amount']===''&&$a['status']==='awarded','Award is not actual receipt');
$receipt=array_replace($update,['version'=>'3','status'=>'awarded','award_amount'=>'1000','award_currency'=>'USD','received_amount'=>'500','received_currency'=>'USD','receipt_date'=>'2026-12-03','receipt_evidence'=>'Fixture settlement reference']);
reject(fn()=>wpa_outcome(array_replace($receipt,['receipt_evidence'=>'']),1,1));
reject(fn()=>wpa_outcome(array_replace($receipt,['receipt_evidence'=>"\u{00a0}"]),1,1));
$p=wpa_outcome($receipt,1,1);
ok($p['received']['amount']==='500'&&count($p['history'])===4,'Receipt is a distinct evidenced record, prior versions retained');
reject(fn()=>wpa_outcome(array_replace($update,['version'=>'4','status'=>'awarded','award_amount'=>'1000','award_currency'=>'USD']),1,1));
$noRef=array_replace($in,['title'=>'Fixture acknowledgement without a reference','reference'=>'','submission_evidence'=>'Provider acknowledgement confirms submission; no reference number supplied.']);
reject(fn()=>wpa_submission(array_replace($noRef,['submission_evidence'=>'']),1,1));
$nr=wpa_submission($noRef,1,1);
ok($nr['reference']===''&&$nr['status']==='submitted'&&$nr['submission_evidence']===$noRef['submission_evidence']&&$nr['award']['amount']===''&&$nr['received']['amount']==='','Acknowledgement without reference is a valid evidenced submission, not an award or receipt');
reject(fn()=>wpa_submission(array_replace($noRef,['reference'=>'LATER-REFERENCE']),1,1));
$omitted=$noRef;unset($omitted['reference']);$omitted['title']='Fixture omitted reference';
ok(wpa_submission($omitted,1,1)['reference']==='','Omitted reference is stored as unknown rather than invented');
$_GET=['id'=>$r['id']];
reject(fn()=>wpa_owner_dispatch(9));
ok(wpa_owner_dispatch(1)&&$view['applicationRows']===[$p]&&$view['applicationTotal']===1,'Exact record links work independently of the rest of the private register');
foreach([['owner'=>9],['capacity'=>'institution'],['id'=>$nr['id']]]as$change){
    $store[WPA_PREFIX.$r['id']]=array_replace($p,$change);
    $view=null;
    ok(wpa_owner_dispatch(1)&&$view==='not_found','A direct lookup must enforce owner, capacity and exact record identity');
}
$store[WPA_PREFIX.$r['id']]=$p;
foreach([['bad'],str_repeat('0',64),'bad']as$id){
    $_GET=['id'=>$id];
    $view=null;
    ok(wpa_owner_dispatch(1)&&$view==='not_found','An invalid or unknown identifier cannot fall back to the whole register');
}
echo "PASS: owner-only actual personal applications, optional reference with required evidence, duplicate guard, exact evidence states and independent receipt history.\n";

$plan=['id'=>$p['id'],'version'=>'4','next_review'=>'2026-12-17','next_action'=>'Review <private> reference'];
reject(fn()=>wpa_plan_review($plan,9,1));
reject(fn()=>wpa_plan_review(array_replace($plan,['next_review'=>'2026-11-30']),1,1));
reject(fn()=>wpa_plan_review(array_replace($plan,['next_action'=>[]]),1,1));
reject(fn()=>wpa_plan_review(array_diff_key($plan,['next_action'=>true]),1,1));
foreach([['owner'=>9],['capacity'=>'institution'],['id'=>$nr['id']]] as $change){
    $store[WPA_PREFIX.$p['id']]=array_replace($p,$change);
    reject(fn()=>wpa_plan_review($plan,1,1));
}
$store[WPA_PREFIX.$p['id']]=$p;
$planned=wpa_plan_review($plan+['status'=>'declined','received_amount'=>'0','receipt_evidence'=>'changed'],1,1);
foreach(['status','submission_evidence','award','received','receipt_date','receipt_evidence','outcome_date','outcome_evidence','conditions']as$key){
    ok($planned[$key]===$p[$key],'Planning must preserve saved evidence and decisions.');
}
ok($planned['version']===5&&$planned['next_review']==='2026-12-17'&&$planned['history'][4]['kind']==='review_plan'&&!isset($planned['history'][4]['evidence']),'Review plans have separate history.');
reject(fn()=>wpa_plan_review($plan,1,1));
reject(fn()=>wpa_outcome(array_replace($receipt,['version'=>'4']),1,1));
ok(wpa_plan_review(array_replace($plan,['version'=>'5']),1,1)===$planned,'An unchanged plan adds no revision.');

$midnight=strtotime('2026-12-16T21:00:00Z');
$row=static fn(string $key,string $review,array $extra=[])=>array_replace($nr,['id'=>hash('sha256',$key),'title'=>$key,'next_review'=>$review],$extra);
$entries=[
    $row('Overdue B','2026-12-16'),$row('Overdue A','2026-12-15'),$row('Seven days','2026-12-24'),
    $row('Eight days','2026-12-25'),$row('No date',''),$row('Closed','',['status'=>'declined']),
    $row('Other owner','2026-12-17',['owner'=>2]),$row('Other capacity','',['capacity'=>'institution']),
    $planned
];
reject(fn()=>wpa_review_register($entries,2,1,'all',$midnight));
reject(fn()=>wpa_review_register($entries,1,1,'unknown',$midnight));
$due=wpa_review_register($entries,1,1,'overdue',$midnight);
ok($due['today']==='2026-12-17'&&array_column($due['rows'],'title')===['Overdue A','Overdue B'],'Sort overdue reviews before pagination by Nairobi day.');
ok($due['counts']===['all'=>7,'overdue'=>2,'today'=>1,'week'=>1,'unscheduled'=>1,'check'=>1,'recorded'=>0],'Only owner records count. Due dates and receipts are separate filters.');
ok(wpa_review_register($entries,1,1,'today',$midnight-1)['rows'][0]['title']==='Overdue B','Respect the local midnight boundary.');
ok(wpa_review_register($entries,1,1,'week',$midnight)['rows'][0]['title']==='Seven days','Seven-day review window has an inclusive endpoint.');

$money=static fn(string $a,string $c='USD')=>['amount'=>$a,'currency'=>$c];
$compare=static fn(array $override)=>wpa_receipt_review(array_replace($p,$override));
ok($compare(['received'=>$money('1000.0000')])[0]==='recorded','Equivalent decimal strings match exactly.');
ok($compare(['received'=>$money('1000.0000','KES')])[0]==='check','No cross-currency receipt inference.');
ok($compare(['received'=>$money('1000'),'receipt_evidence'=>''])[0]==='check','A matching amount requires receipt evidence.');
ok($compare(['received'=>$money('1000'),'outcome_evidence'=>''])[0]==='check','A matching amount requires award evidence.');
ok($compare(['receipt_date'=>'2026-12-01'])[0]==='check','A receipt before the award requires review.');
ok($compare(['received'=>$money('0'),'award'=>$money('0')])[0]==='check','Zero cannot be evidence of payment.');
ok(str_contains($compare(['award'=>$money('999999999999999.9999'),'received'=>$money('999999999999999.9998')])[1],'below'),'Compare all 19 digits without floating point rounding.');
ok(str_contains($compare(['received'=>$money('1000.0001')])[1],'above'),'Excess amount needs separate review.');
ok(wpa_receipt_review($a)[0]==='check'&&wpa_receipt_review($s)===['',''],'An award is neither a receipt nor a shortlist.');

function e(string $text):string{return htmlspecialchars($text,ENT_QUOTES,'UTF-8');}
function url(string $path):string{return $path;}
function asset(string $path):string{return '/assets/'.$path;}
function csrf_field():string{return '<input name="csrf" type="hidden">';}
function flashes():array{return [];}
function wpa_render_fixture(array $ctx):string{
    extract($ctx,EXTR_SKIP);
    ob_start();
    try{require dirname(__DIR__).'/views/write/personal_applications.php';return (string)ob_get_contents();}
    finally{ob_end_clean();}
}
$registerFixture=[$row('Wrong owner','2000-12-03',['owner'=>7]),array_replace($planned,['next_review'=>''])];
for($i=1;$i<=16;$i++)$registerFixture[]=$row('Item '.$i,'2000-12-05',['submitted_on'=>'2000-11-15']);
$before=$store;
$_GET=['review'=>'overdue','page'=>'2'];
wpa_owner_dispatch(1);
ok($view['applicationTotal']===16&&count($view['applicationRows'])===1&&$view['applicationRegister']['counts']['all']===17,'Filter before pagination.');
$markup=wpa_render_fixture($view);
ok(str_contains($markup,'?review=overdue&amp;page=1')&&!str_contains($markup,'Wrong owner'),'Preserve the view on pagination and omit other owners.');
ok(str_contains($markup,'?id='.$view['applicationRows'][0]['id']),'Filtered records link to an independent exact lookup.');
$_GET=['review'=>'check'];
wpa_owner_dispatch(1);
$markup=wpa_render_fixture($view);
ok(str_contains($markup,'name="action" value="plan_review"')&&str_contains($markup,'Review &lt;private&gt; reference')&&!str_contains($markup,'Review <private>'),'Plan controls escape owner text and preserve evidence.');
ok(str_contains($markup,'Recorded receipt below the award.')&&str_contains($markup,'target="_blank" rel="noopener noreferrer"'),'Review prompts and isolated official links.');
$_GET=['review'=>['all']];
wpa_owner_dispatch(1);
ok($view==='not_found'&&$store===$before,'Malformed filters never expand the selection or mutate records.');
echo "PASS: owner review planning, version guards, Nairobi dates, receipt evidence, exact currency comparisons and scoped pagination.\n";
