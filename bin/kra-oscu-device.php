<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/kra_oscu_device.php';
if($argc!==2||$argv[1]!=='--confirm-approved-sandbox-device-initialization'){
    fwrite(STDERR,"Usage: php bin/kra-oscu-device.php --confirm-approved-sandbox-device-initialization\n");exit(2);
}
$config=['enabled'=>getenv('WN_KRA_OSCU_DEVICE_ENABLED'),'environment'=>'sandbox',
    'approval_confirmed'=>getenv('WN_KRA_OSCU_DEVICE_APPROVAL_CONFIRMED'),
    'endpoint_profile'=>getenv('WN_KRA_OSCU_SANDBOX_ENDPOINT_PROFILE'),
    'pin'=>getenv('WN_KRA_OSCU_SANDBOX_PIN'),'branch'=>getenv('WN_KRA_OSCU_SANDBOX_BRANCH'),
    'serial'=>getenv('WN_KRA_OSCU_DEVICE_SERIAL'),'vault_key'=>getenv('WN_KRA_OSCU_DEVICE_VAULT_KEY')];
try{
    $receipt=wn_oscu_device_initialize((string)getenv('WN_KRA_OSCU_DEVICE_DIR'),$config);
    echo json_encode($receipt,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable){
    fwrite(STDERR,"Sandbox device initialization not confirmed. Preserve the attempt record; reconcile with KRA privately. No retry or production action.\n");exit(1);
}
