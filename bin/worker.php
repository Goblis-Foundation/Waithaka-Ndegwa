<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/worker_invocation.php';
worker_require_command($argv??[]);
require dirname(__DIR__).'/app/bootstrap.php';
// The calendar trigger executes only the owner-authorised monthly work.
if(($argv[1]??'')==='--monthly-roundup'){
    if(!$APP_INSTALLED||app_config('app_env')!=='production'){echo "{\"enabled\":false}\n";exit;}
    reconciliation_preferences();$result=background_stage('roundup',static fn()=>roundup_work());$cfg=roundup_config();$sender=newsletter_sender();
    $ready=filter_var($sender['from']??'',FILTER_VALIDATE_EMAIL)&&trim((string)($sender['name']??''))!==''&&trim((string)($sender['postal_address']??''))!==''&&email_transport_ready();
    $next=(new DateTimeImmutable('first day of next month',roundup_zone()))->setTime(0,0);
    $result['readiness']=['policy_enabled'=>!empty($cfg['enabled']),'email_enabled'=>!empty($cfg['email_enabled']),'sender_complete_and_transport_ready'=>(bool)$ready,'sender_binding_current'=>hash_equals((string)$cfg['sender_hash'],roundup_sender_hash()),'owner_configured'=>(int)(comm_config()['owner']??0)>0,'next_release'=>$next->format(DATE_ATOM),'timezone'=>'Africa/Nairobi'];
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;exit;
}
if($APP_INSTALLED&&app_config('app_env')==='production'){
    try{reconciliation_preferences();background_stage('roundup',static fn()=>roundup_work());}catch(Throwable $e){error_log('Monthly roundup needs review: '.get_class($e));}
}
if($APP_INSTALLED && app_config('app_env')==='production'){try{background_stage('cleanup',static fn()=>wa_cleanup());}catch(Throwable){error_log('Expired sign-in challenge cleanup unavailable.');}}
if ($APP_INSTALLED && app_config('app_env')==='production') {
    try { preparation_stage('impact',static fn()=>impact_sync()); } catch (Throwable $e) { error_log('Impact reporting refresh unavailable.'); }
    try { preparation_stage('ubunifu_events',static fn()=>['retired'=>true,'reason'=>'source_owned']); } catch (Throwable $e) { error_log('Public Ubunifu event refresh unavailable.'); }
    try { preparation_stage('ubunifu_catalogue',static fn()=>['retired'=>true,'reason'=>'source_owned']); } catch (Throwable $e) { error_log('Public Ubunifu catalogue refresh unavailable.'); }
    try { preparation_stage('jikimu_access',static fn()=>ubij_sync()); } catch (Throwable $e) { error_log('Public Jikimu status refresh unavailable.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { preparation_stage('editorial',static fn()=>communications_cycle_work()); } catch(Throwable $e) { error_log('Editorial calendar or safe newsletter draft requires review: '.get_class($e)); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { preparation_stage('audience',static fn()=>visitor_statistics_refresh()); } catch(Throwable $e) { error_log('Footer visitor statistics unavailable.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { wn_watch_tick(); } catch(Throwable) { error_log('Meeting inbox check unavailable.'); }
    try { background_stage('communication',static fn()=>communication_work()); } catch(Throwable $e) { error_log('Communication worker needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { live_voice_worker(); } catch(Throwable $e) { error_log('Expired live voice session requires reconciliation.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('planner',static fn()=>planner_work()); } catch(Throwable $e) { error_log('Daily program worker needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('contact',static fn()=>contact_delivery_work()); } catch(Throwable $e) { error_log('Contact delivery needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('founder',static fn()=>founder_story_work()); } catch(Throwable $e) { error_log('Founder story delivery or expiry needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('desk',static fn()=>desk_work()); } catch(Throwable $e) { error_log('Publishing desk needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('opportunity_review',static fn()=>ol_work()); } catch(Throwable $e) { error_log('Opportunity source review needs attention.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('weekly',static fn()=>desk_delivery_gate(static fn()=>publishing_weekly_work())); } catch(Throwable $e) { error_log('Weekly publishing queue needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('paypal',static fn()=>paypal_notifications_work()); } catch(Throwable $e) { error_log('PayPal reconciliation needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('monthly',static fn()=>monthly_work()); } catch(Throwable $e) { error_log('Monthly support status needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('opportunity',static fn()=>opportunity_automation_work()); } catch(Throwable $e) { error_log('Opportunity automation needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { preparation_stage('meeting_retention',static fn()=>mart_retention_worker()); } catch(Throwable) { error_log('Selected transcript retention needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { preparation_stage('meeting_artifacts',static fn()=>mart_watch_worker()); } catch(Throwable) { error_log('Private meeting artifact availability checks need review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { preparation_stage('calendars',static fn()=>calendar_refresh_work()); } catch(Throwable $e) { error_log('Private calendar refresh needs review.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { preparation_stage('search',static fn()=>srs_work()); } catch(Throwable) { error_log('Scheduled search review needs attention.'); }
}
if($APP_INSTALLED && app_config('app_env')==='production'){
    try { background_stage('direct',static fn()=>publishing_scoped_work()); } catch(Throwable) { error_log('Approved direct social delivery needs review.'); }
}
$enabled=$APP_INSTALLED && (bool)app_config('worker_enabled',false);
$run=$APP_INSTALLED && function_exists('readiness_worker_begin')?readiness_worker_begin($enabled):null;
if (!$enabled) { echo "{\"enabled\":false}\n"; exit; }
$limit=(int)($argv[1]??10);$stats=[];$success=false;
try {
    foreach(['publishing'=>'publishing_work','payments'=>'payment_reconcile_due','newsletter'=>'newsletter_work','email'=>'email_work','discovery'=>'discovery_work']as$stage=>$handler){
        if(!function_exists($handler))continue;
        if(function_exists('readiness_worker_touch'))readiness_worker_touch($run,$stage,$stats);
        $stats[$stage]=background_stage($stage,static fn()=>$stage==='publishing'?desk_delivery_gate(static fn()=>$handler($limit)):$handler($limit));
    }
    $success=true;echo json_encode($stats,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    if(function_exists('readiness_worker_finish'))readiness_worker_finish($run,$success,$stats,$success?null:'stage_failed');
}
