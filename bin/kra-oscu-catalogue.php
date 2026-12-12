<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/kra_oscu_catalogue.php';
if($argc!==4||$argv[1]!=='--confirm-sandbox-catalogue'){
    fwrite(STDERR,"Usage: php bin/kra-oscu-catalogue.php --confirm-sandbox-catalogue codes|classifications YYYYMMDDhhmmss\n");exit(2);
}
$config=['enabled'=>getenv('WN_KRA_OSCU_SANDBOX_ENABLED'),'environment'=>'sandbox',
    'scope_confirmed'=>getenv('WN_KRA_OSCU_SANDBOX_SCOPE_CONFIRMED'),'endpoint_profile'=>getenv('WN_KRA_OSCU_SANDBOX_ENDPOINT_PROFILE'),
    'pin'=>getenv('WN_KRA_OSCU_SANDBOX_PIN'),'branch'=>getenv('WN_KRA_OSCU_SANDBOX_BRANCH'),'key'=>getenv('WN_KRA_OSCU_SANDBOX_KEY')];
try{
    $receipt=wn_kra_catalogue_sync((string)getenv('WN_KRA_OSCU_CATALOGUE_DIR'),$argv[2],$argv[3],$config);
    echo json_encode($receipt,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable){
    fwrite(STDERR,"Sandbox catalogue sync not accepted. Existing records preserved; check private directory, cursor and authorized test scope. No automatic retry or fiscal action.\n");exit(1);
}
