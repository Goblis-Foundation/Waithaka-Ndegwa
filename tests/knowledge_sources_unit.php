<?php
declare(strict_types=1);
// Synthetic in-memory storage. This suite never opens the workspace database.
require_once dirname(__DIR__).'/app/field_operations.php';
require_once dirname(__DIR__).'/app/executive_projects.php';
require_once dirname(__DIR__).'/app/organisation_instructions.php';
require_once dirname(__DIR__).'/app/knowledge.php';
function comm_config():array{return ['owner'=>7];}
function comm_records(string $prefix,int $limit):array{
 if($prefix!=='executive.project.7')throw new LogicException('Unexpected collection.');
 return array_slice($GLOBALS['projectFixtures'],0,$limit);
}
function comm_get(string $key,array $default=[]):array{
 $GLOBALS['readKeys'][]=$key;
 return $GLOBALS['instructionFixtures'][$key]??$default;
}
function comm_date(string $date):string{return $date;}
function ks_check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function ks_reject(callable $operation):void{
 try{$operation();}catch(InvalidArgumentException){return;}
 throw new RuntimeException('Expected a rejected search.');
}
function ks_guide(string $entity,string $task,array $revisions):void{
 $history=[];
 foreach($revisions as$i=>$text){
  $entry=['version'=>$i+1,'text'=>$text,'at'=>1700000000+$i,'reason'=>'hidden reason'];
  $history[]=$entry+['digest'=>orgguide_digest($entry)];
 }
 $GLOBALS['instructionFixtures'][orgguide_key(7,$entity,$task)]=[
  'owner'=>7,'entity'=>$entity,'task'=>$task,'text'=>$text,'version'=>count($history),'history'=>$history
 ];
}

$pid=str_repeat('a',32);$mid=str_repeat('b',32);
$m=['id'=>$mid,'title'=>'Prepare launch','state'=>'open','responsible'=>'hidden name','history'=>[['reason'=>'hidden decision']],
 'updated'=>strtotime('2026-01-01 22:00:00 UTC')];
$p=['user'=>7,'id'=>$pid,'title'=>'Spring programme','entity'=>'personal','milestones'=>[$mid=>$m],'version'=>2,'updated'=>$m['updated']];
$projectFixtures=[$p,array_replace($p,['user'=>8,'title'=>'hidden workspace']),array_replace($p,['entity'=>'ubunifu-institute','title'=>'hidden context'])];
$f=knowledge_filters(['project'=>' SPRING ','query'=>'launch','from'=>'2026-01-02','to'=>'2026-01-02']);
$result=knowledge_search(7,$f);
ks_check(array_keys($result['coverage'])===['project','milestone']&&$result['total']===1,'Project filter and Nairobi calendar day');
ks_check($result['rows'][0]['path']==='/write/projects?id='.$pid.'#milestone-'.$mid,'Exact milestone destination');
ks_check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'hidden'),'Only labels in the selected owner context');
ks_check(knowledge_search(7,array_replace($f,['project'=>'launch']))['total']===0,'Project title is separate from milestone title');
ks_check(knowledge_search(7,array_replace($f,['query'=>'hidden']))['total']===0,'Do not search milestone evidence');
ks_check(knowledge_search(7,array_replace($f,['query'=>'']))['total']===2,'Include the project and matching milestones');
ks_check(knowledge_search(7,array_replace($f,['query'=>'']),true)['total']===1,'Link mode only exposes the parent project');
$projectFixtures[0]['archived']=true;
ks_check(knowledge_search(7,$f)['total']===0&&knowledge_search(7,array_replace($f,['archived'=>true]))['total']===1,'Inherit parent archive status');
$projectFixtures=[$p];$projectFixtures[0]['milestones'][$mid]['id']=str_repeat('c',32);
$result=knowledge_search(7,array_replace($f,['query'=>'']));
ks_check($result['coverage']['milestone']['state']==='unavailable'&&$result['total']===1&&$result['rows'][0]['kind']==='project','Stale milestone cannot mask an available project');

$readKeys=[];$instructionFixtures=[];
ks_guide('personal','articles',['hidden previous','hidden current']);
ks_guide('personal','email',['hidden withdrawn','']);
ks_guide('goblis-foundation','articles',['hidden other organisation']);
$f=knowledge_filters(['kind'=>'instruction']);
$result=knowledge_search(7,$f);
ks_check($result['total']===1&&$result['rows'][0]['path']==='/write/instructions?entity=personal&task=articles','Only current nonempty instructions');
ks_check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'hidden'),'Exclude text and revision evidence');
foreach($readKeys as$key)ks_check(str_starts_with($key,'organisation.guidance.7.personal.'),'Never read other instruction contexts');
ks_check(knowledge_search(7,array_replace($f,['query'=>'editorial']))['total']===1,'Search instruction labels');
ks_check(knowledge_search(7,array_replace($f,['query'=>'hidden']))['total']===0,'Never search instruction text');
ks_check(knowledge_search(7,array_replace($f,['entity'=>'all']))['total']===2,'Explicit all-context search');
ks_guide('personal','operations',['hidden damaged']);
$instructionFixtures[orgguide_key(7,'personal','operations')]['history'][0]['digest']='invalid';
$result=knowledge_search(7,$f);
ks_check(!$result['rows']&&$result['total']===0&&$result['coverage']['instruction']['state']==='unavailable','Discard incomplete source on failed revision validation');
ks_reject(fn()=>knowledge_search(8,$f));
ks_reject(fn()=>knowledge_search(7,$f,true));
foreach(['instruction','milestone']as$kind)ks_reject(fn()=>knowledge_filters(['kind'=>$kind],true));
foreach(['query','recipient','project']as$key){
 ks_reject(fn()=>knowledge_filters([$key=>['x']]));
 ks_reject(fn()=>knowledge_filters([$key=>str_repeat('a',161)]));
 ks_reject(fn()=>knowledge_filters([$key=>"a\nb"]));
}
ks_reject(fn()=>knowledge_search(7,knowledge_filters(['project'=>'one','recipient'=>'two'])));
$agreement=knowledge_row('agreement',['id'=>$pid,'entity'=>'personal','title'=>'Annual plan','counterparty'=>'Sample Partner']);
ks_check(knowledge_matches($agreement,knowledge_filters(['recipient'=>'partner','query'=>'plan'])),'Combine recipient and title');
ks_check(!knowledge_matches($agreement,knowledge_filters(['recipient'=>'plan'])),'Recipient filter must ignore title');
echo "Private search sources and filters passed.\n";
