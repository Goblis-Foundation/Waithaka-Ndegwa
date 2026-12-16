<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/impact.php';
$now=strtotime('2026-10-23T10:00:00Z');
$valid=['schema_version'=>1,'source'=>'ubunifu','period_start'=>'2026-07-01','period_end'=>'2030-06-30','definition_version'=>'2030-v1','approved_for_publication'=>true,'as_of'=>'2026-10-23T09:00:00Z','metrics'=>['social_enterprises'=>0,'ubunifu_permanent_staff'=>12],'names'=>['PRIVATE']];
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
check(impact_writer_access(9,9),'The reporting owner can manage source endpoints.');
foreach([[0,0],[9,0],[0,9],[8,9]]as[$actor,$owner])check(!impact_writer_access($actor,$owner),'Other Writers and unconfigured owners cannot edit approved reporting sources.');
$clean=impact_validate($valid,'ubunifu',$now);check($clean['metrics']['social_enterprises']===0,'A reported zero must be preserved.');check(!isset($clean['names']),'Private fields must be stripped.');
foreach([
    ['source'=>'afritrace'],['approved_for_publication'=>false],['schema_version'=>2],['definition_version'=>'other'],['period_start'=>'2025-07-01'],['period_end'=>'2031-06-30'],['as_of'=>'2030-01-01T00:00:00Z'],['as_of'=>'2026-06-30T00:00:00Z'],['as_of'=>'invalid'],['metrics'=>['social_enterprises'=>-1,'ubunifu_permanent_staff'=>0]],['metrics'=>['social_enterprises'=>1.5,'ubunifu_permanent_staff'=>0]],['metrics'=>['social_enterprises'=>'2','ubunifu_permanent_staff'=>0]],['metrics'=>[]],
]as$patch){$rejected=false;try{impact_validate(array_replace($valid,$patch),'ubunifu',$now);}catch(InvalidArgumentException $e){$rejected=true;}check($rejected,'Invalid contract was accepted.');}
$absent=impact_display([],'social_enterprises',$now);check($absent['value']===null,'Missing data is not zero.');
$good=impact_display(['status'=>'available','data'=>$clean],'social_enterprises',$now);check($good['value']===0&&$good['status']==='Source-reported progress','Fresh source data should be visible.');
$stale=impact_display(['status'=>'available','data'=>$clean],'social_enterprises',$now+172801);check(str_contains($stale['status'],'pending'),'Old data must be labelled.');
$offline=impact_display(['status'=>'unavailable','data'=>$clean],'social_enterprises',$now);check($offline['value']===0&&$offline['status']==='Source-reported progress'&&$offline['connection_status']==='Source check pending','Failed refresh must retain and label last accepted data.');
check(impact_metrics()['market_access']['source']==='afritrace','AfriTrace is the sole market count.');
foreach(['http://example.com/report','https://127.0.0.1/report','https://example.com:8443/report','https://user:pass@example.com/report','https://example.com/report?token=secret','https://example.com/report#fragment']as$url){$rejected=false;try{impact_endpoint($url);}catch(InvalidArgumentException $e){$rejected=true;}check($rejected,'Unsafe feed URL was accepted.');}
$default=impact_connection_resolve('ubunifu',null,'must-not-leave-existing-setting');
check($default===['url'=>'https://www.ubunifuinstitute.com/api/public/impact/waithaka/','token'=>'','default_public'=>true],'Unset Ubunifu connection uses exact anonymous public source and never forwards an unbound token');
check(impact_connection_resolve('ubunifu','','unused')['url']===''&&impact_connection_resolve('ubunifu','','unused')['token']==='','An explicitly disabled connection is respected');
check(impact_connection_resolve('ubunifu','https://example.org/approved','owner-bound-token')===['url'=>'https://example.org/approved','token'=>'owner-bound-token','default_public'=>false],'Existing owner configuration is preserved');
check(impact_connection_resolve('afritrace',null,'unused')===['url'=>'','token'=>'','default_public'=>false],'The separate AfriTrace connection is not silently reconfigured');
$explicit=impact_connection_resolve('ubunifu','https://example.org/approved','fixture-only');
check(impact_token_update($explicit,$explicit['url'],'',false)===null,'An unchanged explicit URL keeps its existing token');
check(impact_token_update($default,$default['url'],'',false)==='','An implicit public URL cannot inherit any old token');
foreach(['https://example.org/other','https://example.net/approved',''] as $destination){
    check(impact_token_update($explicit,$destination,'',false)==='','A changed or disabled URL clears old credentials');
}
check(impact_token_update($explicit,'https://example.net/new','replacement',false)==='replacement','A newly supplied token follows the selected destination');
check(impact_token_update($explicit,'','replacement',false)==='','A disabled feed retains no token');
check(impact_token_update($explicit,$explicit['url'],'replacement',true)==='','Explicit removal overrides replacement');
$sourceContracts=impact_source_exchange();
check($sourceContracts['afritrace']['route']==='/api/public/impact/waithaka','AfriTrace candidate route matches the exact registered non-slash publisher route');
check(array_keys($sourceContracts)===['ubunifu','afritrace']&&$sourceContracts['ubunifu']['metric_keys'][0]==='social_enterprises','Exactly two source-owned reporting contracts');
check(array_keys(impact_organisations())===['ubunifu','afritrace']&&array_keys(impact_indirect_groups())===['ubunifu','afritrace'],'Organisation and indirect-benefit registries match the two retained sources');
check(!isset(impact_metrics()['startups'])&&!isset(impact_metrics()['permanent_staff']),'Retired standalone metrics cannot be returned');
foreach(['goblis_group','goblis_foundation']as$retired){$old=$valid;$old['source']=$retired;$bad=false;try{impact_validate($old,$retired,$now);}catch(InvalidArgumentException){$bad=true;}check($bad&&impact_snapshot($retired)===[]&&impact_display(['status'=>'available','data'=>['source'=>$retired,'approved_for_publication'=>true,'metrics'=>['market_access'=>17,'startups'=>4]]],'market_access',$now)['value']===null,'Retired data cannot be validated, read or displayed');}
foreach(impact_sources()as$source=>$label){
 check(impact_source_readiness($source,'',[])['label']==='Endpoint not configured','Absent endpoints show no fabricated published data for '.$source);
}
check(impact_source_readiness('ubunifu','https://www.example.org/approved',[])['label']==='Configured · verification pending','Configured URL is not a provider-verified public feed');
check(impact_source_readiness('afritrace','https://www.example.org/approved',['status'=>'unavailable'])['label']==='Connection check unavailable','Connection failure is not zero');
check(impact_source_readiness('ubunifu','https://www.example.org/approved',['status'=>'available','data'=>['approved_for_publication'=>true]])['label']==='Approved report accepted','Actual stored source confirmation has a distinct state');
echo "PASS: reporting contracts, source authority, privacy, zero versus missing, stale snapshots and endpoint boundaries.\n";

$ubunifu=$valid;$ubunifu['source']='ubunifu';$ubunifu['metrics']=['social_enterprises'=>2030];
check(!isset(impact_validate($ubunifu,'ubunifu',$now)['metrics']['ubunifu_permanent_staff']),'Existing Ubunifu feeds remain compatible.');
$ubunifu['metrics']['ubunifu_permanent_staff']=10150;check(impact_validate($ubunifu,'ubunifu',$now)['metrics']['ubunifu_permanent_staff']===10150,'Employment actuals must come from source, not a computed proxy.');
check(impact_metrics()['ubunifu_permanent_staff']['target']===2030*5,'Ubunifu employment target uses five permanent staff per enterprise.');
$indirect=$valid;$indirect['metrics']['indirect_beneficiaries']=0;$indirect['beneficiary_basis']='Approved sampled household survey, direct participants excluded.';$indirect['beneficiary_deduplicated']=true;
check(impact_validate($indirect,'ubunifu',$now)['metrics']['indirect_beneficiaries']===0,'A verified indirect zero is valid.');
foreach(['<br>',"<span>\u{00a0}\u{200b}</span>"] as $blankBasis){
    $rejected=false;
    try{impact_validate(array_replace($indirect,['beneficiary_basis'=>$blankBasis]),'ubunifu',$now);}
    catch(InvalidArgumentException){$rejected=true;}
    check($rejected,'Markup and invisible characters do not describe a public methodology.');
}
unset($indirect['beneficiary_basis']);$rejected=false;try{impact_validate($indirect,'ubunifu',$now);}catch(InvalidArgumentException){$rejected=true;}check($rejected,'Indirect counts require a public methodology.');

$monthly=['schema_version'=>2,'source'=>'ubunifu','period_start'=>'2026-07-01','period_end'=>'2030-06-30','definition_version'=>'2030-v1','approved_for_publication'=>true,'publication_status'=>'approved','report_id'=>'ubunifu-2026-09','revision'=>1,'reporting_frequency'=>'monthly','measurement_period_start'=>'2026-09-01','measurement_period_end'=>'2026-09-30','measurement_timezone'=>'Africa/Nairobi','approved_at'=>'2026-10-14T09:00:00+03:00','published_at'=>'2026-10-15T09:00:00+03:00','metrics'=>['social_enterprises'=>3,'ubunifu_permanent_staff'=>20]];
$m=impact_validate($monthly,'ubunifu',$now);$snapshot=impact_accept_report([],$m,$now);$display=impact_display($snapshot,'social_enterprises',$now);
check($display['value']===3&&$display['status']==='Source-reported progress','Monthly measurements stay current after 48 hours');
$due=strtotime('2026-11-15T23:59:59+03:00');check(strtotime($m['next_report_due_at'])===$due,'September report due after October closes plus 15-day publication window');
check(impact_display($snapshot,'social_enterprises',$due)['status']==='Source-reported progress','Deadline inclusive');
check(str_contains(impact_display($snapshot,'social_enterprises',$due+1)['status'],'overdue'),'Monthly report becomes overdue only after its deadline');
$offlineMonthly=$snapshot;$offlineMonthly['status']='unavailable';$offlineMonthly['attempted_at']=gmdate('c',$now+60);
check(impact_display($offlineMonthly,'social_enterprises',$now)['status']==='Source-reported progress','Connection failure does not stale monthly measurements');
check($m['as_of']!==$m['published_at']&&$m['received_at']!==$m['published_at'],'Measurement, publication and delivery are separate dates');
$late=$monthly;$late['published_at']='2026-11-17T09:00:00+03:00';$late['approved_at']='2026-11-17T08:00:00+03:00';$lateClean=impact_validate($late,'ubunifu',strtotime('2026-11-18T00:00:00Z'));
check(impact_display(impact_accept_report([],$lateClean),'social_enterprises',strtotime('2026-11-18T00:00:00Z'))['status']==='Last reported · monthly update overdue','Late publication cannot reset measurement freshness');
foreach([['names'=>['private']],['metrics'=>['social_enterprises'=>1,'ubunifu_permanent_staff'=>2,'payroll'=>[]]],['publication_status'=>'draft'],['approved_for_publication'=>false],['measurement_period_end'=>'2026-09-29'],['measurement_period_start'=>'2026-09-02'],['measurement_period_start'=>'2026-02-01','measurement_period_end'=>'2026-02-30'],['approved_at'=>'2026-09-29T09:00:00Z'],['published_at'=>'2026-10-13T09:00:00Z'],['published_at'=>'2026-10-23T10:00:00+99:00'],['published_at'=>'2026-02-30T09:00:00Z'],['revision'=>0],['revision'=>'2'],['reporting_frequency'=>'daily']]as$patch){$bad=false;try{impact_validate(array_replace($monthly,$patch),'ubunifu',$now);}catch(InvalidArgumentException){$bad=true;}check($bad,'Reject malformed or non-aggregate monthly reports');}
check(impact_accept_report($snapshot,impact_validate($monthly,'ubunifu',$now+60),$now+60)['data']['published_at']===$m['published_at'],'Polling does not republish a monthly report');
$recheck=impact_accept_report($offlineMonthly,impact_validate($monthly,'ubunifu',$now+120),$now+120);
check($recheck['data']['received_at']===$m['received_at'],'An identical revision keeps the original receipt after a failed connection');
check($recheck['attempted_at']===gmdate('c',$now+120)&&$recheck['last_success_at']===$recheck['attempted_at'],'Connection and successful delivery times still advance');
check(impact_display($recheck,'social_enterprises',$due+1)['status']==='Last reported · monthly update overdue','Polling leaves the measurement deadline unchanged');
$correction=$monthly;$correction['metrics']['social_enterprises']=4;$bad=false;try{impact_accept_report($snapshot,impact_validate($correction,'ubunifu',$now));}catch(RuntimeException){$bad=true;}check($bad,'Changed same revision rejected');
$correction['revision']=2;$correction['approved_at']='2026-10-16T08:00:00Z';$correction['published_at']='2026-10-16T09:00:00Z';$corrected=impact_accept_report($snapshot,impact_validate($correction,'ubunifu',$now),$now);check($corrected['data']['metrics']['social_enterprises']===4,'Approved higher revision correction accepted');
foreach([$m,$clean]as$older){$bad=false;try{impact_accept_report($corrected,$older);}catch(RuntimeException){$bad=true;}check($bad,'Revision rollback and schema downgrade rejected');}
$withdraw=$correction;$withdraw['revision']=3;$withdraw['approved_for_publication']=false;$withdraw['publication_status']='withdrawn';$withdraw['published_at']='2026-10-17T09:00:00Z';unset($withdraw['metrics'],$withdraw['approved_at']);
$withheld=impact_accept_report($corrected,impact_validate($withdraw,'ubunifu',$now),$now);check($withheld['data']===null&&impact_display($withheld,'social_enterprises',$now)['value']===null,'Explicit withdrawal removes public figures');
$laterCorrection=impact_accept_report($recheck,impact_validate($correction,'ubunifu',$now+180),$now+180);
check($laterCorrection['data']['received_at']===gmdate('c',$now+180),'A higher revision gets its own receipt');
$laterWithdrawal=impact_accept_report($laterCorrection,impact_validate($withdraw,'ubunifu',$now+240),$now+240);
$repeatWithdrawal=impact_accept_report($laterWithdrawal,impact_validate($withdraw,'ubunifu',$now+300),$now+300);
check($repeatWithdrawal['data']===null&&$repeatWithdrawal['withdrawn_report']['received_at']===gmdate('c',$now+240),'A repeated withdrawal keeps the first withdrawal receipt and no public values');
check($repeatWithdrawal['attempted_at']===gmdate('c',$now+300),'Repeated withdrawals still update the connection check');
$withdrawnDisplay=impact_display($repeatWithdrawal,'social_enterprises',$now+300);
check($withdrawnDisplay['value']===null&&$withdrawnDisplay['status']==='Source withdrew the report · 17 Oct 2026 UTC'&&$withdrawnDisplay['connection_status']==='Source reachable','Show the original withdrawal date independently of a successful recheck');
$offlineWithdrawal=array_replace($repeatWithdrawal,['status'=>'unavailable','data'=>$corrected['data']]);
$offlineDisplay=impact_display($offlineWithdrawal,'social_enterprises',$now+360);
check($offlineDisplay['value']===null&&$offlineDisplay['status']===$withdrawnDisplay['status']&&$offlineDisplay['connection_status']==='Source check pending','An outage cannot revive cached figures or change the withdrawal date');
check(impact_display($offlineWithdrawal,'market_access',$now)['status']==='Awaiting source data','A withdrawal cannot be attributed to a different source');
check(impact_source_readiness('ubunifu','https://example.org/approved',array_replace($offlineWithdrawal,['status'=>'available']))['label']==='Source withdrew publication','Conflicting cache evidence must not claim approval');
$bad=false;try{impact_accept_report($offlineWithdrawal,$corrected['data']);}catch(RuntimeException){$bad=true;}check($bad,'The withdrawal revision still blocks an older cached approval');
$republished=array_replace($correction,['revision'=>4,'approved_at'=>'2026-10-18T09:00:00Z','published_at'=>'2026-10-18T10:00:00Z']);
$restored=impact_accept_report($offlineWithdrawal,impact_validate($republished,'ubunifu',$now+420),$now+420);
check($restored['withdrawn_report']===null&&impact_display($restored,'social_enterprises',$now+420)['value']===4,'A later approved revision can restore reporting');
$bad=false;try{impact_accept_report($withheld,$corrected['data']);}catch(RuntimeException){$bad=true;}check($bad,'Withdrawn figures cannot reappear from replay');
$legacyCache=$clean;unset($legacyCache['approved_for_publication']);check(impact_display(['status'=>'available','data'=>$legacyCache],'social_enterprises',$now)['value']===null,'Unmarked cached approval is not inferred');
$leap=$monthly;$leap['measurement_period_start']='2028-02-01';$leap['measurement_period_end']='2028-02-29';$leap['approved_at']='2028-03-10T09:00:00Z';$leap['published_at']='2028-03-11T09:00:00Z';$leapClean=impact_validate($leap,'ubunifu',strtotime('2028-03-12T00:00:00Z'));check(strtotime($leapClean['next_report_due_at'])===strtotime('2028-04-15T23:59:59+03:00'),'Leap month reporting deadline');
$final=$monthly;$final['measurement_period_start']='2030-06-01';$final['measurement_period_end']='2030-06-30';$final['approved_at']='2030-07-10T09:00:00Z';$final['published_at']='2030-07-11T09:00:00Z';check(impact_validate($final,'ubunifu',strtotime('2030-07-12T00:00:00Z'))['next_report_due_at']===null,'Final measurement month does not demand reports beyond target period');
echo "PASS: monthly freshness, temporal boundaries, aggregate approval, revisions, withdrawals and independent connection checks.\\n";

$withdrawWithMetrics=$withdraw;$withdrawWithMetrics['metrics']=[];$bad=false;try{impact_validate($withdrawWithMetrics,'ubunifu',$now);}catch(InvalidArgumentException){$bad=true;}check($bad,'Withdrawal carries no aggregates, even an empty metrics field');
$newMonth=$monthly;$newMonth['report_id']='ubunifu-2026-10';$newMonth['measurement_period_start']='2026-10-01';$newMonth['measurement_period_end']='2026-10-31';$newMonth['approved_at']='2026-11-10T09:00:00Z';$newMonth['published_at']='2026-11-11T09:00:00Z';$newMonth['metrics']['ubunifu_permanent_staff']=15;$newer=impact_accept_report($snapshot,impact_validate($newMonth,'ubunifu',strtotime('2026-11-12T00:00:00Z')));check($newer['data']['metrics']['ubunifu_permanent_staff']===15,'Monthly employment is point-in-time and may decrease');
$bad=false;try{impact_accept_report($newer,$m);}catch(RuntimeException){$bad=true;}check($bad,'Older measurement cannot replace newer even if published again');
