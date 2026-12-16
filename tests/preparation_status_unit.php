<?php
declare(strict_types=1);
require_once __DIR__.'/../app/preparation_status.php';
$store=[];function comm_lock(string $k,callable $fn):mixed{return $fn();}function comm_get(string $k,array $default=[]):array{return $GLOBALS['store'][$k]??$default;}function comm_put(string $k,array $v):void{$GLOBALS['store'][$k]=$v;}
$result=preparation_stage('editorial',static fn()=>['enabled'=>true,'prepared'=>true,'private_content'=>'never record','token'=>'never record']);
$saved=$store['preparation.status.editorial'];if($saved['state']!=='completed'||isset($saved['private_content'],$saved['token'])||isset($saved['counts']['token'])||$result['token']!=='never record')throw new RuntimeException('Monitoring must sanitize storage without changing return values.');
preparation_stage('calendars',static fn()=>['enabled'=>false,'checked'=>0]);if($store['preparation.status.calendars']['state']!=='disabled')throw new RuntimeException('Disabled is distinct from failure.');
preparation_stage('impact',static fn()=>['failed'=>2,'checked'=>1]);if($store['preparation.status.impact']['state']!=='attention')throw new RuntimeException('Incomplete stage needs attention.');
try{preparation_stage('audience',static function(){throw new RuntimeException('secret provider body');});throw new LogicException('Expected failure');}catch(RuntimeException $e){if($e->getMessage()!=='secret provider body'||$store['preparation.status.audience']['state']!=='attention'||str_contains(json_encode($store),'secret provider body'))throw new LogicException('Failure monitoring preserves behavior without logging bodies.');}
if(count(preparation_status())!==10)throw new RuntimeException('Every monitored stage retained.');
echo "PASS: private preparation observability, disabled states and payload privacy.\n";

background_stage('contact',static fn()=>['processed'=>2,'sent'=>1,'recipient'=>'private@example.invalid']);
if(isset($store['preparation.status.contact']['counts']['recipient']))throw new RuntimeException('No private recipient in monitoring.');
$store['preparation.status.cleanup']=['state'=>'running','started'=>100];$rows=array_column(background_status(2000),null,'key');if($rows['cleanup']['state']!=='interrupted')throw new RuntimeException('Stalled invocation hidden.');
$store['preparation.status.cleanup']=['state'=>'secret raw state','started'=>3000];$rows=array_column(background_status(2000),null,'key');if($rows['cleanup']['state']!=='not_recorded'||$rows['cleanup']['at']!==0)throw new RuntimeException('Invalid or future evidence trusted.');
background_stage('planner',static function(){background_stage('planner',static fn()=>['checked'=>7]);return ['checked'=>1];});if($store['preparation.status.planner']['counts']['checked']!==7)throw new RuntimeException('Older overlapping completion overwrote new evidence.');
try{background_stage('unknown',static fn()=>throw new LogicException('must not run'));throw new LogicException('Unknown stage accepted');}catch(InvalidArgumentException){}
if(count(background_names())!==28||!isset(background_names()['opportunity_review'],background_names()['ubunifu_events'],background_names()['ubunifu_catalogue'],background_names()['jikimu_access'],background_names()['meeting_artifacts'],background_names()['meeting_retention']))throw new RuntimeException('All previous timer and delivery stages and the independent Jikimu source check are covered.');
preparation_stage('jikimu_access',static fn()=>['checked'=>1,'attention'=>1,'capacity'=>['reserved'=>1500],'member_email'=>'private@example.invalid']);
$jikimu=$store['preparation.status.jikimu_access'];if($jikimu['state']!=='attention'||$jikimu['counts']!==['checked'=>1,'attention'=>1]||str_contains(json_encode($jikimu),'private@example.invalid'))throw new RuntimeException('Jikimu monitoring retains fixed counts and review status, not source records.');
background_stage('opportunity_review',static fn()=>['enabled'=>true,'checked'=>2,'source_text'=>'private source evidence','proposal'=>'unreviewed private suggestion']);
$review=$store['preparation.status.opportunity_review'];if(($review['counts']['checked']??null)!==2||str_contains(json_encode($review),'private source evidence')||str_contains(json_encode($review),'unreviewed private suggestion'))throw new RuntimeException('Review observability retains counts, never source or AI payloads.');

require_once __DIR__.'/../app/worker_invocation.php';
foreach([[],['1'],['10'],['50'],['--monthly-roundup']] as $allowed){
    if(!worker_arguments_valid($allowed))throw new RuntimeException('Valid worker command rejected.');
}
foreach([['--status'],['--dry-run'],['--monthly-roundup','5'],['0'],['-5'],['51'],['+1'],[''],['1.5'],["4\n"],['10','extra'],[10]] as $invalid){
    if(worker_arguments_valid($invalid))throw new RuntimeException('Unsupported worker command could execute work.');
}
foreach(['bin/worker.php'=>'/app/bootstrap.php','deploy/aws/worker-launcher.php'=>'/app/environment.php'] as $file=>$bootstrap){
    $code=file_get_contents(__DIR__.'/../'.$file);
    $guard=strpos($code,'worker_require_command($argv??[])');
    if($guard===false||$guard>=strpos($code,$bootstrap))throw new RuntimeException('Reject invalid commands before loading the application or AWS settings.');
}
if(!str_contains(file_get_contents(__DIR__.'/../deploy/aws/run-worker.sh'),'worker-launcher.php "$@"'))throw new RuntimeException('AWS wrapper must preserve all command arguments.');

$store=[];
background_stage('ubunifu_events',static fn()=>['retired'=>true]);
background_stage('communication',static fn()=>['bookkeeping_pending'=>1,'sent'=>2,'private'=>'never display']);
$now=time();
$store['preparation.status.cleanup']=['state'=>'completed','finished'=>$now-901,'counts'=>['token'=>'never display','checked'=>-1,'sent'=>'private','prepared'=>true,'failed'=>5000000]];
$paused=background_stage_groups(false,$now);
if(array_map(static fn($g)=>count($g['stages']),$paused)!==['independent'=>13,'preparation'=>8,'general'=>5,'retired'=>2])throw new RuntimeException('Worker coverage or scope changed.');
if($paused['general']['missing']||$paused['retired']['missing']||background_stage_groups(true,$now)['general']['missing']!==5)throw new RuntimeException('Only expected missing reports require attention.');
if($paused['independent']['review']!==1||$paused['independent']['stale']!==1||$paused['independent']['stages'][0]['key']!=='communication')throw new RuntimeException('Exceptions must stay visible while the general queue is paused.');
$independent=array_column($paused['independent']['stages'],null,'key');
if($independent['cleanup']['counts']!==['failed'=>1000000,'prepared'=>true]||str_contains(json_encode($paused),'never display'))throw new RuntimeException('Legacy counts were not filtered.');
if(array_column($paused['retired']['stages'],'state','key')['ubunifu_events']!=='retired')throw new RuntimeException('Retired markers must remain distinct from a completed refresh.');
$store['preparation.status.email']=['state'=>'running','started'=>$now-901];
if(background_stage_groups(false,$now)['general']['review']!==1)throw new RuntimeException('A paused queue must retain previous incidents.');
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function url(string $path):string{return $path;}
$readiness=['worker'=>['enabled'=>false]];
ob_start();
require __DIR__.'/../views/write/background_stages.php';
$markup=ob_get_clean();
if(!str_contains($markup,'General queue paused')||!str_contains($markup,'Bookkeeping pending 1')||str_contains($markup,'never display')||substr_count($markup,'scope="row"')!==28)throw new RuntimeException('Operational evidence rendered incorrectly.');
