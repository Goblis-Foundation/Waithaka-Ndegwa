<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/environment.php';
require dirname(__DIR__).'/app/readiness.php';
$checks=0;
function readiness_test(bool $ok,string $message): void { $GLOBALS['checks']++;if(!$ok)throw new RuntimeException($message); }
$secret='PRIVATE_READINESS_SECRET_VALUE_2026';
$counts=readiness_counts(['publishing'=>['processed'=>3,'published'=>1,'busy'=>false,'token'=>$secret,'failed'=>-1,'checked'=>'2'],
    'email'=>['sent'=>2,'enabled'=>true,'message'=>$secret,'pending'=>PHP_INT_MAX],'password'=>$secret,'provider_response'=>['sent'=>3]]);
readiness_test($counts['publishing']===['processed'=>3,'published'=>1,'busy'=>false],'Worker metrics must retain only allowlisted typed counts.');
readiness_test($counts['email']['pending']===1000000000,'Worker counts must be bounded.');
readiness_test(!str_contains(json_encode($counts),$secret),'Worker metadata must discard secrets and provider responses.');
readiness_test(readiness_stage($secret)==='working'&&readiness_error_code($secret)==='worker_failed','Unknown stage/error text must not enter monitoring records.');
readiness_test(readiness_error_code(null)===null,'Successful records may have no error code.');
readiness_test(readiness_stage('discovery')==='discovery','The discovery worker stage must remain identifiable in its heartbeat.');
$discoveryCounts=readiness_counts(['discovery'=>['enabled'=>true,'added'=>2,'attempted'=>2,'accepted'=>1,'verification_pending'=>1,'key'=>$secret,'url'=>$secret]]);
readiness_test($discoveryCounts===['discovery'=>['enabled'=>true,'added'=>2,'attempted'=>2,'accepted'=>1,'verification_pending'=>1]],'Discovery receipts retain safe counts without keys or notification URLs.');
foreach(['10.0.0.0/16','192.0.2.1','2001:db8::/64']as$range)readiness_test(readiness_proxy_valid($range),'Valid explicit proxy boundary should pass.');
foreach(['0.0.0.0/0','::/0','10.0.0.0/000','10.0.0.0/','10.0.0.0/not-a-prefix','10.0.0.0/33',[],null]as$range)readiness_test(!readiness_proxy_valid($range),'Missing, malformed or trust-all proxy ranges must need review.');
readiness_test(readiness_https_url('https://www.waithakandegwa.com'),'Public HTTPS canonical configuration should pass.');
foreach(['http://www.waithakandegwa.com','https://secret@example.com','https://user:password@example.com','https://example.com/?token=private','https://example.com/#private']as$value)readiness_test(!readiness_https_url($value),'Private or non-HTTPS URL must not be marked configured.');
$config=['app_key'=>$secret,'base_url'=>'https://www.waithakandegwa.com','force_canonical'=>true,'trusted_proxies'=>['10.2.0.0/16'],
    'session_driver'=>'database','db'=>['host'=>$secret,'user'=>$secret,'pass'=>$secret,'ssl_ca'=>$secret],
    'aws_region'=>'eu-west-1','media'=>['driver'=>'s3','bucket'=>$secret.'-public','private_bucket'=>$secret.'-private','public_url'=>'https://www.waithakandegwa.com'],
    'mail'=>['transport'=>'ses','from'=>$secret,'smtp_password'=>$secret,'sns_topic_arn'=>'arn:aws:sns:eu-west-1:111122223333:fixture-feedback']];
$caps=['php_version_id'=>80300,'missing_extensions'=>[],'session_table'=>true,'db_ca_readable'=>true,'s3_sdk'=>true,'mail_ready'=>true];
$output=readiness_config_checks($config,$caps);
readiness_test(count($output)===9,'Expected local readiness checks should be present.');
readiness_test(!str_contains(json_encode($output),$secret),'Configuration diagnostics must not expose key, host, credentials, buckets or mail identity.');
readiness_test(count(array_filter($output,fn($check)=>$check['state']==='ok'))===9,'Locally complete configuration should pass without claiming provider verification.');
$defaultRouting=$config;unset($defaultRouting['force_canonical']);
$byId=array_column(readiness_config_checks($defaultRouting,$caps),null,'id');
readiness_test($byId['canonical']['state']==='ok','Omitted canonical flag uses the production bootstrap default.');
$defaultRouting['force_canonical']=false;
$byId=array_column(readiness_config_checks($defaultRouting,$caps),null,'id');
readiness_test($byId['canonical']['state']==='attention','Explicitly disabled canonical enforcement still needs review.');
readiness_test(str_contains($byId['canonical']['summary'],'disabled; verify edge redirects'),'A disabled app flag must identify the next edge check, not claim HTTPS is broken.');
$defaultRouting['force_canonical']=true;$defaultRouting['app_env']='staging';
$byId=array_column(readiness_config_checks($defaultRouting,$caps),null,'id');
readiness_test($byId['canonical']['state']==='attention','Non-production bootstrap does not enforce canonical routing.');
readiness_test(str_contains($byId['canonical']['summary'],'outside production'),'Non-production routing must identify the environment limitation.');
$defaultRouting['base_url']='http://example.com';
$byId=array_column(readiness_config_checks($defaultRouting,$caps),null,'id');
readiness_test(str_contains($byId['canonical']['summary'],'valid HTTPS URL'),'An insecure configured origin must remain a distinct actionable finding.');
$config['media']['private_bucket']=$config['media']['bucket'];$config['mail']['transport']='disabled';
$byId=array_column(readiness_config_checks($config,$caps),null,'id');
readiness_test($byId['media']['state']==='attention','Public and private media must not share a bucket.');
readiness_test($byId['mail']['state']==='disabled','Paused mail must not be described as broken or live.');
readiness_test($byId['mail_feedback']['title']==='Email delivery feedback','Paused mail does not imply SES is selected');
$config['app_key']='';$byId=array_column(readiness_config_checks($config,$caps),null,'id');
readiness_test($byId['key']['state']==='blocked','Missing application key should block readiness.');
$now=(new DateTimeImmutable('2026-10-21 12:00:00',new DateTimeZone('UTC')))->getTimestamp();
readiness_test(readiness_age('2026-10-21 14:59:00',$now,'Africa/Nairobi')===60,'Legacy Nairobi times need an explicit source timezone.');
readiness_test(readiness_age('2026-10-21 11:59:00',$now)===60,'Worker timestamps are UTC.');
readiness_test(readiness_age('2026-13-21 11:59:00',$now)===null,'Malformed timestamps must not normalize silently.');
readiness_test(readiness_worker_health(['state'=>'disabled','heartbeat_at'=>'2026-10-21 11:54:00'],false,$now)['state']==='attention','A paused general queue cannot hide missing timer reports.');
readiness_test(readiness_worker_health(['state'=>'failed','heartbeat_at'=>'2026-10-21 11:59:00'],false,$now)['state']==='blocked','Pausing the general queue must not hide a failure.');
readiness_test(readiness_worker_health(['state'=>'completed','heartbeat_at'=>'2026-10-21 11:59:00'],false,$now)['state']==='attention','A different worker setting must be visible.');
readiness_test(readiness_worker_health(null,true,$now)['state']==='attention','Enabled worker without any report must need review.');
readiness_test(readiness_worker_health(['state'=>'completed','heartbeat_at'=>'2026-10-21 11:59:00'],true,$now)['state']==='ok','A recently completed invocation should be visible.');
readiness_test(readiness_worker_health(['state'=>'completed','heartbeat_at'=>'2026-10-21 11:54:00'],true,$now)['state']==='attention','A missing timer report should need attention.');
readiness_test(readiness_worker_health(['state'=>'running','heartbeat_at'=>'2026-10-21 11:40:00'],true,$now)['state']==='blocked','A stale running invocation must not look healthy.');
readiness_test(readiness_worker_health(['state'=>'failed','heartbeat_at'=>'2026-10-21 11:59:00'],true,$now)['state']==='blocked','Recent failure is not readiness.');
readiness_test(readiness_worker_health(['state'=>'disabled','heartbeat_at'=>'2026-10-21 11:59:00'],false,$now)['state']==='disabled','Intentionally paused work remains distinct from timer failure.');
readiness_test(readiness_worker_health(['state'=>'disabled','heartbeat_at'=>'2026-10-21 11:59:00'],true,$now)['state']==='attention','Enabled web config with a paused worker must show disagreement.');
foreach(['newsletter-confirm:abc'=>'Subscription confirmation','contact:WK-123'=>'Contact notification','contact-receipt:WK-123'=>'Contact acknowledgement','notify:abc'=>'Writer notification','reader-link:abc'=>'Private reader access link']as$key=>$category){
    $origin=readiness_email_origin(['dedupe_key'=>$key,'to'=>$secret,'html'=>$secret,'subject'=>$secret],hash('sha256',$key));
    readiness_test($origin['category']===$category,'Known origins must produce their fixed category.');
    readiness_test(!str_contains(json_encode($origin),$secret)&&!str_contains(json_encode($origin),$key),'Payload values and original keys must never leave the classifier.');
}
readiness_test(readiness_email_origin(['dedupe_key'=>'notify:abc'],hash('sha256','different'))['category']==='Message origin could not be verified','Mismatched storage keys must fail closed.');
readiness_test(readiness_email_origin(['dedupe_key'=>['notify:abc']],str_repeat('a',64))['category']==='Message origin could not be verified','Malformed keys must fail closed.');
readiness_test(readiness_email_origin(['dedupe_key'=>'new-unsafe:secret'],hash('sha256','new-unsafe:secret'))['category']==='Unrecognized message origin','Unknown categories must never echo their key.');
function require_auth():void{$GLOBALS['origin_auth']=true;}
function comm_config():array{return ['owner'=>42];}
function current_user():array{return ['id'=>$GLOBALS['origin_actor']??9];}
require dirname(__DIR__).'/app/readiness_routes.php';
$_SERVER['REQUEST_METHOD']='GET';ob_start();readiness_dispatch('/write/operations/email/1');$denied=ob_get_clean();
readiness_test(http_response_code()===403&&$denied==='Owner access required.'&&!empty($GLOBALS['origin_auth']),'Other authenticated Writers must be rejected before reading or decrypting an email.');
$GLOBALS['origin_actor']=42;$_SERVER['REQUEST_METHOD']='POST';ob_start();readiness_dispatch('/write/operations/email/1');ob_end_clean();
readiness_test(http_response_code()===405,'Origin diagnostics cannot mutate queue records.');
http_response_code(200);$_SERVER['REQUEST_METHOD']='HEAD';
readiness_test(readiness_dispatch('/write/operations/email/1')&&http_response_code()===200,'Owner HEAD must not read a payload or render a view.');
readiness_test(!readiness_dispatch('/write/operations/email/0')&&!readiness_dispatch('/write/operations/email/999999999999999999999999'),'Invalid and overflowing queue IDs are rejected.');
echo "Readiness unit checks passed: $checks\n";
