<?php
declare(strict_types=1);
require dirname(__DIR__).'/deploy/aws/observe_ubunifu_public_feeds.php';
function verify(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$now=strtotime('2026-12-06T12:00:00Z');
$events=['schema'=>'ubunifu-public-events/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$now,'events'=>[]];
$programmes=['schema'=>'ubunifu-public-programmes/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$now,'count'=>1,'programmes'=>[['id'=>'foundation-course','title'=>'Foundation Course','url'=>UBIP_ORIGIN.'/courses/foundation']]];
$reply=static fn($payload,$http=200,$mime='application/json; charset=utf-8')=>['transport'=>'ok','http'=>$http,'mime'=>$mime,'body'=>json_encode($payload,JSON_THROW_ON_ERROR)];
$r=ubio_result('events',$reply($events),$now);
verify($r['status']==='validated_public_snapshot'&&$r['count']===0,'Authoritative complete empty differs from unavailable.');
verify(ubio_result('general_events',$reply($events),$now)===$r,'General event API uses the same exact public contract.');
$r=ubio_result('programmes',$reply($programmes),$now);
verify($r['status']==='validated_public_snapshot'&&$r['count']===1,'Accepted programme count only.');
$private=$programmes;$private['programmes'][0]['member_email']='PRIVATE_FIXTURE@example.invalid';
$r=ubio_result('programmes',$reply($private),$now);
verify($r['status']==='contract_rejected'&&$r['count']===null&&!str_contains(json_encode($r),'PRIVATE_FIXTURE'),'Reject unexpected fields without retaining source data.');
verify(ubio_result('events',$reply($events,503),$now)['status']==='source_unavailable','503 is unavailable, not zero.');
verify(ubio_result('events',$reply($events,302),$now)['status']==='redirect_rejected','Never treat redirects as feed acceptance.');
verify(ubio_result('events',$reply($events,200,'text/html'),$now)['status']==='unexpected_content_type','HTML is not a successful feed.');
verify(ubio_result('events',$reply(array_replace($events,['generated_at'=>$now-601])),$now)['status']==='contract_rejected','Reject stale snapshot.');
verify(ubio_result('events',array_replace($reply($events),['body'=>str_repeat('x',524289)]),$now)['status']==='response_too_large','Bound source payload.');
$seen=[];$report=ubio_observe(static function($kind)use(&$seen,$reply,$events,$programmes){$seen[]=$kind;if($kind==='partners')throw new RuntimeException('PRIVATE_FIXTURE');if($kind==='cohorts')return $reply([],503);return $reply($kind==='programmes'?$programmes:$events);},$now);
verify($seen===['events','general_events','cohorts','partners','programmes']&&!$report['all_contracts_available'],'Independent fixed sources remain observed even after failure.');
verify($report['feeds']['events']['count']===0&&$report['feeds']['cohorts']['count']===null&&$report['feeds']['partners']['http']===null,'No unavailable count inferred.');
verify(!$report['runtime_delivery_verified']&&!$report['mutations_performed']&&!$report['private_data_retained']&&!str_contains(json_encode($report),'PRIVATE_FIXTURE'),'No receiving runtime claim, raw fields or side effects.');
echo "PASS: fixed anonymous public feed scope, independent checks, exact shared validators, bounded status-only evidence and no runtime-delivery inference.\n";
