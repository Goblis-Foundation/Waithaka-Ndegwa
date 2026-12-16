<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing')exit(2);
require __DIR__.'/prepare.php';$settings=wk_test_database_settings();$database=(string)(getenv('DB_DATABASE')?:getenv('WK_TEST_DB_NAME'));wk_test_assert_database_name($database);
$CONFIG=['app_env'=>'testing','base_url'=>'https://www.waithakandegwa.com','app_key'=>'local-test-key-not-for-production-use','db'=>$settings+['name'=>$database]];
$APP_INSTALLED=true;
require dirname(__DIR__).'/app/functions.php';require dirname(__DIR__).'/app/communication.php';require dirname(__DIR__).'/app/communication_notifications.php';
function cd(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
require_once dirname(__DIR__).'/app/field_operations.php';
(static function():void {
    $owner=71;
    $id=bin2hex(random_bytes(16));
    $legId=bin2hex(random_bytes(16));
    $key=field_key($owner,'trip',$id);
    $start=intdiv(time(),60)*60+86400;
    $leg=['id'=>$legId,'start'=>$start,'end'=>$start+3600,'state'=>'operator_confirmed','operator'=>'PRIVATE_OPERATOR'];
    $trip=['owner'=>$owner,'kind'=>'trip','id'=>$id,'version'=>1,'archived'=>false,'legs'=>[$legId=>$leg]];
    $old=comm_get('config');
    $cfg=['owner'=>$owner,'buffer'=>15,'timezone'=>'Africa/Nairobi','enabled'=>false];
    try{
        comm_put($key,$trip);
        comm_put('config',$cfg);
        $bookings=comm_records('booking');
        $review=field_leg_block_review($owner,$trip,$legId,$cfg,$bookings,time());
        $input=['leg'=>$legId,'version'=>'1','confirm'=>'1','acknowledge'=>'1','review'=>$review['review']];
        field_leg_block_save($owner,$id,$input);
        $saved=comm_config();
        cd($saved===$cfg+['travel_blocks'=>[['start'=>$start,'end'=>$start+3600,'timezone'=>'UTC']]],'Save only exact times in the encrypted availability config');
        cd(comm_get($key)===$trip&&comm_records('booking')===$bookings,'Import leaves itinerary and bookings untouched');
        try{field_leg_block_save($owner,$id,$input);throw new LogicException('Duplicate block accepted');}catch(InvalidArgumentException){}
        comm_lock('reservations',static function()use($saved,$cfg){
            comm_require_current_booking_config($saved);
            try{comm_require_current_booking_config($cfg);throw new LogicException('Pre-lock availability accepted');}catch(RuntimeException){}
        });
        cd(comm_config()===$saved,'Replaying the form cannot duplicate a block');
    }finally{
        db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$key]);
        if($old)comm_put('config',$old);
        else db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.config']);
    }
})();
$b=['id'=>str_repeat('a',32),'nonce'=>str_repeat('b',48),'email'=>'fixture@example.invalid','first'=>'Synthetic','last'=>'Person','status'=>'requested','end'=>time()+3600,'version'=>1];comm_put('booking.'.$b['id'],$b);
$raw=db()->query("SELECT setting_value FROM settings WHERE setting_key LIKE 'communication.booking.%'")->fetchColumn();cd(!str_contains($raw,'fixture@example.invalid'),'PII encrypted at rest');cd(comm_records('booking')[0]['email']===$b['email'],'Record round trip');
cd(comm_booking_by_cap($b['id'],comm_capability($b))['id']===$b['id'],'Valid private capability');try{comm_booking_by_cap($b['id'],str_repeat('0',64));throw new LogicException('Foreign capability accepted');}catch(InvalidArgumentException){}
comm_lock('fixture',function(){comm_put('signal',['id'=>'fixture']);});cd(comm_get('signal')['id']==='fixture','Locked mutation persists');
$v=comm_vapid();cd(strlen(base64_decode(strtr($v['public'],'-_','+/')))===65,'P-256 public key');cd(comm_vapid()['public']===$v['public'],'Key stable across reads');
$raw=json_encode(['endpoint'=>'https://fcm.googleapis.com/fcm/send/fixture']);comm_save_subscription(1,$raw);cd(count(comm_user_devices(1))===1&&count(comm_user_devices(2))===0,'Device ownership');$d=comm_user_devices(1)[0];try{comm_remove_subscription(2,$d['id']);throw new LogicException('Foreign device removed');}catch(InvalidArgumentException){}comm_remove_subscription(1,$d['id']);cd(comm_user_devices(1)===[],'Owner revocation');
comm_queue_mail($b,'requested');cd(count(comm_records('mail'))===1,'Durable scoped mail');cd(communication_work()===['enabled'=>false],'No delivery without explicit booking-worker opt-in');
cd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Does not drain or fill legacy newsletter/mail queues');
// Protected institutional identities remain manual even when a worker or existing grant is present.
foreach(['isaac@ubunifuinstitute.com','ISAAC@GOBLISFOUNDATION.ORG']as$i=>$sender){
 $restricted=array_replace($b,['id'=>str_repeat($i===0?'c':'d',32),'host_mailbox'=>['id'=>str_repeat('e',32),'email'=>$sender]]);
 comm_put('booking.'.$restricted['id'],$restricted);comm_queue_mail($restricted,'requested');$key=$restricted['id'].'.1.requested';$held=comm_get('mail.'.$key);
 cd($held['status']==='manual_review'&&$held['reason']==='institutional_mailbox_manual_only','New institutional booking mail is held');
 $legacy=array_replace($held,['status'=>'pending']);comm_put('mail.'.$key,$legacy);comm_mail_job($legacy,[]);
 cd(comm_get('mail.'.$key)['status']==='manual_review','Historical pending institutional booking mail is held before provider access');
 try{booking_mailbox_deliver($restricted,[],[],'fixture');throw new LogicException('Protected mailbox delivery was attempted');}catch(RuntimeException $e){cd(str_contains($e->getMessage(),'handle personally'),'Direct provider delivery is blocked before token access');}
}
cd(!booking_mailbox_manual_delivery(['host_mailbox'=>['email'=>'fixture@example.invalid']]),'Unrelated verified sender retains existing policy');
cd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Manual hold cannot enqueue legacy email');
require dirname(__DIR__).'/app/publishing_automation.php';
$oldConfig=comm_get('config');$oldPolicy=comm_get('publishing.direct.policy');
// Exact private busy intervals persist encrypted; no calendar/email mutation occurs.
$travelConfig=['owner'=>1,'travel_blocks'=>booking_blocks_parse([['start'=>'2026-11-05T09:00','end'=>'2026-11-05T12:00','timezone'=>'Africa/Nairobi']])];
try{
 comm_lock('reservations',static fn()=>comm_put('config',$travelConfig));
 cd(comm_get('config')===$travelConfig,'Private blocks survive encrypted persistence');
 $stored=db()->query("SELECT setting_value,is_secret FROM settings WHERE setting_key='communication.config'")->fetch();
 cd((int)$stored['is_secret']===1&&!str_contains($stored['setting_value'],'Africa/Nairobi'),'Travel intervals stay encrypted at rest');
 cd(booking_blocks_busy(comm_get('config'))===[[strtotime('2026-11-05T06:00Z'),strtotime('2026-11-05T09:00Z')]],'Persisted blocks supply only exact intervals');
}finally{if($oldConfig)comm_put('config',$oldConfig);else db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.config']);}

try {
 comm_put('config',['owner'=>1]);
 try{publishing_scoped_save(2,['direct_enabled'=>'1','direct_start'=>'2026-11-05','direct_ack'=>'1']);throw new LogicException('Non-owner enabled direct delivery');}catch(InvalidArgumentException){}
 try{publishing_scoped_save(1,['direct_enabled'=>'1','direct_start'=>'2026-11-05']);throw new LogicException('Missing scope acknowledgement accepted');}catch(InvalidArgumentException){}
 publishing_scoped_save(1,['direct_enabled'=>'1','direct_start'=>'2026-11-05','direct_ack'=>'1']);$p=publishing_scoped_policy();
 cd($p['enabled']===true&&$p['owner']===1&&$p['start_date']==='2026-11-05','Exact owner policy persists in encrypted settings.');
 cd($p['after_job']===(int)db()->query('SELECT COALESCE(MAX(id),0) FROM publishing_jobs')->fetchColumn()&&$p['after_revision']===(int)db()->query('SELECT COALESCE(MAX(id),0) FROM publishing_revisions')->fetchColumn(),'Existing jobs and approvals are excluded at save time.');
 publishing_scoped_save(1,['direct_start'=>'2026-11-05']);cd(publishing_scoped_policy()['enabled']===false,'Disabling is persisted without consent to send.');
 cd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Configuring independent social delivery never enqueues or releases email.');
}finally{foreach(['config'=>$oldConfig,'publishing.direct.policy'=>$oldPolicy]as$key=>$value){if($value)comm_put($key,$value);else db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$key]);}}
echo "PASS: encrypted records, capability authorization, locks, stable notification identity and no unapproved delivery.\n";

// Retirement is a deliberately scoped and idempotent database operation.
require_once dirname(__DIR__).'/app/goal_retirement.php';
require_once dirname(__DIR__).'/app/impact.php';
require_once dirname(__DIR__).'/app/communications_cycle.php';
cd(db()->query('SELECT DATABASE()')->fetchColumn()===$database,'Retirement uses only the isolated fixture database');
$removedKeys=retired_goal_setting_keys();
foreach($removedKeys as $key)set_setting($key,'obsolete fixture value',true);
$kept=['impact.snapshot.ubunifu'=>'retained incubation fixture','impact.token.afritrace'=>'retained market-access fixture','goal.retirement.unrelated'=>'unrelated fixture'];
foreach($kept as$key=>$value)set_setting($key,$value,true);
$legacyPlan=['prepared_at'=>'fixture','digest'=>'old-scope','rows'=>[['kind'=>'daily','source'=>'goblis_group'],['kind'=>'daily','source'=>'ubunifu'],['kind'=>'daily','source'=>'goblis_foundation'],['kind'=>'daily','source'=>'afritrace'],['kind'=>'article','source'=>'personal']]];
comm_put('editorial.cycle.latest',$legacyPlan);
comm_put('retirement.fixture.archive',['kind'=>'article','title'=>'Original unrelated archive fixture']);
$archive=comm_get('retirement.fixture.archive');
$report=retired_goal_cleanup();
cd($report===['retired_settings_removed'=>6,'retired_plan_rows_removed'=>2,'retained_sources'=>['ubunifu','afritrace']],'Cleanup removes only both retired consumers and their old cached daily briefs');
$check=db()->prepare('SELECT COUNT(*) FROM settings WHERE setting_key=?');
foreach($removedKeys as$key){$check->execute([$key]);cd((int)$check->fetchColumn()===0,'Retired key is absent');}
foreach($kept as$key=>$value)cd(setting($key)===$value,'Retained or unrelated setting is unchanged');
$plan=comm_get('editorial.cycle.latest');
cd(array_column($plan['rows'],'source')===['ubunifu','afritrace','personal']&&!isset($plan['digest']),'Only current-source and unrelated plan rows survive');
cd(comm_get('retirement.fixture.archive')===$archive,'Unrelated archive is preserved');
cd(retired_goal_cleanup()===['retired_settings_removed'=>0,'retired_plan_rows_removed'=>0,'retained_sources'=>['ubunifu','afritrace']],'Repeated deployment is safe');
echo "PASS: scoped Goal 2030 retirement and preserved archive/settings.\n";

// Exercise the same save transaction as Writer with disposable, offline destinations.
$keys=['impact.url.ubunifu','impact.token.ubunifu','impact.snapshot.ubunifu'];
$before=db()->query("SELECT setting_key,setting_value,is_secret FROM settings WHERE setting_key IN ('impact.url.ubunifu','impact.token.ubunifu','impact.snapshot.ubunifu')")->fetchAll();
try{
    $first='https://one.example.invalid/approved';
    $second='https://two.example.invalid/approved';
    impact_save_connections(['ubunifu'=>[$first,'fixture-first',false]]);
    set_setting('impact.snapshot.ubunifu','{"status":"fixture"}');
    impact_save_connections(['ubunifu'=>[$first,'',false]]);
    cd(impact_connection('ubunifu',true)['token']==='fixture-first'&&impact_snapshot('ubunifu',true)===['status'=>'fixture'],'Unchanged endpoint keeps its token and receipt');
    impact_save_connections(['ubunifu'=>[$second,'',false]]);
    cd(impact_connection('ubunifu',true)['token']===''&&impact_snapshot('ubunifu',true)===[],'Changing the destination drops its prior credential and snapshot');
    impact_save_connections(['ubunifu'=>[$first,'fixture-second',false]]);
    $rawToken=db()->query("SELECT setting_value,is_secret FROM settings WHERE setting_key='impact.token.ubunifu'")->fetch();
    cd((int)$rawToken['is_secret']===1&&!str_contains($rawToken['setting_value'],'fixture-second'),'Replacement token remains encrypted');
    try{
        impact_save_connections(['ubunifu'=>[$second,'',false],'unknown'=>[$first,'',false]]);
        throw new LogicException('Invalid source was saved');
    }catch(InvalidArgumentException){}
    $saved=impact_connection('ubunifu',true);
    cd($saved['url']===$first&&$saved['token']==='fixture-second','A rejected batch rolls back the destination and credential together');
    impact_save_connections(['ubunifu'=>['','',false]]);
    cd(setting('impact.token.ubunifu',null,true)===''&&impact_connection('ubunifu',true)['url']==='','Disabling clears the credential from storage');
    cd(setting('impact.token.afritrace','',true)===$kept['impact.token.afritrace'],'The other feed remains unchanged');
}finally{
    db()->prepare('DELETE FROM settings WHERE setting_key IN (?,?,?)')->execute($keys);
    $restore=db()->prepare('INSERT INTO settings(setting_key,setting_value,is_secret) VALUES(?,?,?)');
    foreach($before as $row)$restore->execute([$row['setting_key'],$row['setting_value'],$row['is_secret']]);
    foreach($keys as $key)setting($key,null,true);
}
echo "PASS: exact reporting destinations, encrypted token rotation and atomic rollback.\n";
