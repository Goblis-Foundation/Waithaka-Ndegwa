<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/kra_oscu_device_catalogue.php';
if($argc!==4||$argv[1]!=='--confirm-device-sandbox-catalogue'){
    fwrite(STDERR,"Usage: php bin/kra-oscu-device-catalogue.php --confirm-device-sandbox-catalogue codes|classifications YYYYMMDDhhmmss\n");exit(2);
}
$config=['enabled'=>getenv('WN_KRA_OSCU_DEVICE_ENABLED'),'environment'=>'sandbox',
    'approval_confirmed'=>getenv('WN_KRA_OSCU_DEVICE_APPROVAL_CONFIRMED'),
    'catalogue_scope_confirmed'=>getenv('WN_KRA_OSCU_SANDBOX_SCOPE_CONFIRMED'),
    'endpoint_profile'=>getenv('WN_KRA_OSCU_SANDBOX_ENDPOINT_PROFILE'),
    'pin'=>getenv('WN_KRA_OSCU_SANDBOX_PIN'),'branch'=>getenv('WN_KRA_OSCU_SANDBOX_BRANCH'),
    'serial'=>getenv('WN_KRA_OSCU_DEVICE_SERIAL'),'vault_key'=>getenv('WN_KRA_OSCU_DEVICE_VAULT_KEY')];
try{
    $receipt=wn_oscu_device_catalogue_sync((string)getenv('WN_KRA_OSCU_DEVICE_DIR'),(string)getenv('WN_KRA_OSCU_CATALOGUE_DIR'),$argv[2],$argv[3],$config);
    echo json_encode($receipt,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable){
    fwrite(STDERR,"Device catalogue operation not accepted. Review the retained encrypted device and catalogue records privately. No retry or fiscal action.\n");exit(1);
}
