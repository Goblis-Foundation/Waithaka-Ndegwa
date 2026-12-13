<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/kra_oscu_sandbox.php';
// Inject dedicated sandbox secrets from a restricted operator environment.
// No credentials in arguments, output, repository, production PHP or worker.
if($argc!==4||$argv[1]!=='--confirm-sandbox-reference-only'){
    fwrite(STDERR,"Usage: php bin/kra-oscu-sandbox.php --confirm-sandbox-reference-only codes|classifications YYYYMMDDhhmmss\n");
    exit(2);
}
$config=[
    'enabled'=>getenv('WN_KRA_OSCU_SANDBOX_ENABLED'),
    'environment'=>'sandbox',
    'scope_confirmed'=>getenv('WN_KRA_OSCU_SANDBOX_SCOPE_CONFIRMED'),
    'endpoint_profile'=>getenv('WN_KRA_OSCU_SANDBOX_ENDPOINT_PROFILE'),
    'pin'=>getenv('WN_KRA_OSCU_SANDBOX_PIN'),
    'branch'=>getenv('WN_KRA_OSCU_SANDBOX_BRANCH'),
    'key'=>getenv('WN_KRA_OSCU_SANDBOX_KEY'),
];
try{
    $receipt=wn_oscu_sandbox_probe($argv[2],$argv[3],$config);
    echo json_encode($receipt,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable){
    fwrite(STDERR,"Sandbox reference probe not accepted. Review the authorized test scope, endpoint and provider status privately. No retry, production or invoice action.\n");
    exit(1);
}
