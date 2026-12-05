<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/functions.php';
require dirname(__DIR__).'/app/providers/http.php';
require dirname(__DIR__).'/app/media_centre.php';
function publishing_access_token(array $c):string{return 'synthetic-unit-token';}
function publishing_meta_version():string{return 'v24.0';}
function mc_check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function mc_reject(callable $fn):void{$rejected=false;try{$fn();}catch(InvalidArgumentException){$rejected=true;}mc_check($rejected,'Invalid report accepted.');}
foreach([-1,1.5,'-1','1e3','1.2',[],str_repeat('9',20)]as$value)mc_check(media_centre_count($value)===null,'Unsafe metric accepted.');
mc_check(media_centre_count(0)===0&&media_centre_count('1234')===1234,'Zeros and numeric API strings survive.');
$input=['platform'=>'facebook','account'=>'@fixture','basis'=>'Native analytics export','start'=>'2026-01-01','end'=>'2026-01-28','followers'=>'0'];
$r=media_centre_manual($input);mc_check($r['metrics']['Followers at period end']===0&&!isset($r['metrics']['Views'])&&$r['source']==='Owner-recorded native report','Missing is not zero; provenance is explicit.');
foreach([['platform'=>'unknown'],['account'=>''],['basis'=>''],['start'=>'2026-02-30'],['end'=>'2025-01-01'],['views'=>'-1']]as$patch)mc_reject(fn()=>media_centre_manual(array_replace($input,$patch)));
mc_reject(fn()=>media_centre_api_report('x',[]));
$c=['service'=>'x','status'=>'connected','selected_resource'=>'123','display_name'=>'Test account'];$calls=[];
$r=media_centre_api_report('x',$c,static function($url,$h)use(&$calls){$calls[]=$url;return ['data'=>['id'=>'123','public_metrics'=>['followers_count'=>0,'tweet_count'=>12]]];});
mc_check($r['metrics']['Followers']===0&&$r['metrics']['Posts']===12&&!isset($r['metrics']['Following'])&&count($calls)===1,'Only returned account metrics are retained.');
mc_reject(fn()=>media_centre_api_report('x',$c,static fn()=>['data'=>['id'=>'different','public_metrics'=>['followers_count'=>99]]]));
mc_reject(fn()=>media_centre_api_report('linkedin',['service'=>'linkedin','status'=>'connected','selected_resource'=>'member']));
mc_check(count(media_centre_platforms())===10,'Every social account has a reporting route.');
echo "PASS: social analytics input, zero/missing, identity, source and grant boundaries.\n";

mc_check(array_keys(media_centre_connect_services())===array_keys(media_centre_platforms()),'Every platform has one primary Connect action.');
mc_check(media_centre_connect_services()['linkedin']==='linkedin'&&media_centre_connect_services()['youtube']==='google_youtube_upload','Primary grants support posting without silently adding separate analytics products.');

mc_check(media_centre_connect_services()['facebook']==='facebook_profile','A Page grant is never the primary personal Facebook connection.');
mc_reject(fn()=>media_centre_api_report('facebook',['service'=>'facebook_pages','status'=>'connected','selected_resource'=>'123']));
$ig=['service'=>'instagram_insights','status'=>'connected','selected_resource'=>'123','display_name'=>'@fixture','scopes_json'=>'["instagram_business_basic","instagram_business_manage_insights"]'];
$end=new DateTimeImmutable('today',new DateTimeZone('UTC'));$calls=[];
$igTransport=static function($url,$headers)use(&$calls,$end){$calls[]=$url;if(str_contains($url,'/insights?'))return ['data'=>[['name'=>'reach','period'=>'day','values'=>[['value'=>0,'end_time'=>$end->modify('-1 day')->format('c')],['value'=>50,'end_time'=>$end->format('c')],['value'=>999,'end_time'=>$end->modify('+1 day')->format('c')]]]]];return ['user_id'=>'123'];};
$r=media_centre_api_report('instagram',$ig,$igTransport);
mc_check(count($r['series']['points'])===2&&$r['series']['points'][0]['value']===0&&$r['metrics']['Latest daily accounts reached']===50,'Daily reach preserves zero, ignores outside dates and never sums unique audiences.');
$calls=[];mc_reject(fn()=>media_centre_api_report('instagram',array_replace($ig,['scopes_json'=>'[]']),$igTransport));mc_check(!$calls,'Insights without permission makes no remote requests.');
mc_reject(fn()=>media_centre_api_report('instagram',$ig,static fn()=>['user_id'=>'other']));
$a=['account'=>'@fixture','source'=>'Connected provider API','basis'=>'snapshot','period'=>'cumulative','observed_at'=>'2026-01-01','metrics'=>['Followers'=>0]];$b=array_replace($a,['observed_at'=>'2026-01-02','metrics'=>['Followers'=>10]]);
mc_check(count(media_centre_trend([$b,$a])['points'])===2,'Comparable observations produce a graph.');
mc_check(media_centre_trend([$b,array_replace($a,['account'=>'other'])])===[],'Different accounts never share a graph.');
mc_check(media_centre_trend([$b,array_replace($a,['source'=>'Owner-recorded native report'])])===[],'Manual and API reports never share a graph.');

$xTarget=['x'=>['service'=>'x','status'=>'connected','selected_resource'=>'123','display_name'=>'Fixture']];
$target=media_centre_reporting_target('x',$xTarget);
mc_check($target['refreshable']&&!$target['mismatch'],'Confirmed X account has a read route.');
$bound=['source'=>'Connected provider API','account_id'=>'123','connection_service'=>'x'];
mc_check(media_centre_report_relation($bound,$target)==='Saved report for current confirmed account','Structured account and grant match.');
mc_check(str_contains(media_centre_report_relation(array_replace($bound,['account_id'=>'456']),$target),'different connected account'),'Old account metrics are historical.');
mc_check(str_contains(media_centre_report_relation(['source'=>'Connected provider API'],$target),'not recorded'),'Legacy display labels do not establish account identity.');
mc_check(str_contains(media_centre_report_relation($bound,media_centre_reporting_target('x',[])),'no confirmed'),'Disconnected reports stay historical.');
mc_check(str_contains(media_centre_report_relation(['source'=>'Owner-recorded native report'],$target),'not account-verified'),'Manual provenance remains distinct.');
$read=['service'=>'google_youtube_read','status'=>'connected','selected_resource'=>'UCfixture'];
$upload=['service'=>'google_youtube_upload','status'=>'connected','selected_resource'=>'UCdifferent'];
$yt=media_centre_reporting_target('youtube',['google_youtube_read'=>$read,'google_youtube_upload'=>$upload]);
mc_check($yt['mismatch']&&!$yt['refreshable'],'Different read and publishing YouTube channels block refresh.');
$yt=media_centre_reporting_target('youtube',['google_youtube_upload'=>$upload]);
mc_check($yt['refreshable']&&$yt['connection']===$upload,'Confirmed upload grant remains an eligible existing reporting route.');
$igA=['service'=>'instagram','status'=>'connected','selected_resource'=>'123'];$igB=['service'=>'instagram_insights','status'=>'connected','selected_resource'=>'456'];
mc_check(media_centre_reporting_target('instagram',['instagram'=>$igA,'instagram_insights'=>$igB])['mismatch'],'Instagram account mismatch remains guarded.');
mc_check(!media_centre_reporting_target('facebook',['facebook_profile'=>['status'=>'connected','selected_resource'=>'123']])['refreshable'],'Personal Facebook remains manual analytics.');
$older=array_replace($a,['account_id'=>'other','connection_service'=>'x']);$newer=array_replace($b,['account_id'=>'current','connection_service'=>'x']);
mc_check(media_centre_trend([$newer,$older])===[]&&media_centre_trend([$newer,$a])===[],'Structured snapshots never merge accounts or unbound history.');
echo "PASS: reporting target and historical account provenance checks.\n";
