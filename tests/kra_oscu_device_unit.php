<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/kra_oscu_device.php';
function kd_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function kd_reject(callable $fn,string $label):void{
    try{$fn();}catch(InvalidArgumentException|RuntimeException|JsonException){return;}
    throw new RuntimeException($label);
}
$config=['enabled'=>'1','environment'=>'sandbox','approval_confirmed'=>'1','endpoint_profile'=>'onboarding-guide',
    'pin'=>'A000000000Z','branch'=>'00','serial'=>'SYNTHETIC-DEVICE','vault_key'=>base64_encode(random_bytes(32))];
$info=['tin'=>$config['pin'],'bhfId'=>$config['branch'],'dvcSrlNo'=>$config['serial'],'dvcId'=>'FIXTUREDEVICE',
    'sdcId'=>'FIXTURESDC','mrcNo'=>'FIXTUREMRC','cmcKey'=>'SYNTHETIC/COMMUNICATION_KEY','mgrEmail'=>'NOT_RETAINED@example.invalid'];
function kd_response(array $info):array{return ['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>'20261212090000',
    'resultMsg'=>'NOT_RETAINED','data'=>['info'=>$info]],JSON_THROW_ON_ERROR)];}
$plan=wn_oscu_device_plan($config);
kd_check($plan['url']==='https://etims-api-sbx.kra.go.ke/selectInitOsdcInfo'&&$plan['body']===['tin'=>$config['pin'],'bhfId'=>'00','dvcSrlNo'=>$config['serial']],'Exact approved initialization request');
kd_check($plan['scope']===wn_oscu_device_plan(array_replace($config,['endpoint_profile'=>'spec-v2']))['scope'],'Changing prefix does not create a new attempt scope');
foreach([['tin'=>'B000000000Z'],['bhfId'=>'01'],['dvcSrlNo'=>'OTHER'],['sdicId'=>'CONFLICT'],['cmcKey'=>''],['mrcNo'=>null]]as$bad)
    kd_reject(fn()=>wn_oscu_device_credentials($plan,kd_response(array_replace($info,$bad))),'Reject mismatched or incomplete initialization response');
$dir=sys_get_temp_dir().'/wn-oscu-device-fixture-'.bin2hex(random_bytes(12));mkdir($dir,0700);$dir=realpath($dir);$calls=0;
try{
    $mock=static function(array $p)use(&$calls,$info,$dir):array{
        $calls++;kd_check(is_file($dir.'/oscu-device-'.$p['scope'].'.attempt.json'),'Attempt is reserved before contact');
        return kd_response($info);
    };
    foreach([['enabled'=>'0'],['approval_confirmed'=>'0'],['environment'=>'production'],['endpoint_profile'=>'https://example.invalid'],['vault_key'=>'invalid']]as$change)
        kd_reject(fn()=>wn_oscu_device_initialize($dir,array_replace($config,$change),$mock),'Invalid provisioning rejected before contact');
    kd_check($calls===0&&glob($dir.'/*')===[],'No request or attempt for unapproved configuration');
    $r=wn_oscu_device_initialize($dir,$config,$mock);
    kd_check($calls===1&&$r['state']==='device_response_encrypted','One sandbox result retained');
    $stem=$dir.'/oscu-device-'.$plan['scope'];$raw=file_get_contents($stem.'.sealed.json');$envelope=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    foreach([$info['cmcKey'],$info['tin'],$info['dvcId'],$config['vault_key'],'NOT_RETAINED']as$secret)
        kd_check(!str_contains($raw,$secret)&&!str_contains(json_encode($r),$secret)&&!str_contains(file_get_contents($stem.'.attempt.json'),$secret),'No plaintext credential in output or file');
    $plain=openssl_decrypt(base64_decode($envelope['ciphertext']),'aes-256-gcm',base64_decode($config['vault_key']),OPENSSL_RAW_DATA,
        base64_decode($envelope['iv']),base64_decode($envelope['tag']),'oscu-device-v1:'.$plan['scope']);
    $opened=json_decode($plain,true,32,JSON_THROW_ON_ERROR);
    kd_check($opened['cmcKey']===$info['cmcKey']&&$opened['tin']===$config['pin']&&!isset($opened['mgrEmail']),'Authenticated scoped ciphertext holds only required fields');
    clearstatcache();kd_check((fileperms($stem.'.sealed.json')&0777)===0600&&(fileperms($stem.'.attempt.json')&0777)===0600,'Private files');
    kd_reject(fn()=>wn_oscu_device_initialize($dir,$config,$mock),'Repeated initialization blocked');
    kd_reject(fn()=>wn_oscu_device_initialize($dir,array_replace($config,['endpoint_profile'=>'spec-v2']),$mock),'Alternate route does not bypass original attempt');
    kd_check($calls===1,'No duplicate request');
    $next=array_replace($config,['serial'=>'SYNTHETIC-DEVICE-2']);$fail=static function(array $p)use(&$calls):array{$calls++;throw new RuntimeException('SECRET ERROR');};
    kd_reject(fn()=>wn_oscu_device_initialize($dir,$next,$fail),'Uncertain attempt is held');
    kd_reject(fn()=>wn_oscu_device_initialize($dir,$next,$mock),'Uncertain attempt cannot retry');
    kd_check($calls===2&&is_file($dir.'/oscu-device-'.wn_oscu_device_plan($next)['scope'].'.attempt.json'),'Failed attempt retained');
    kd_reject(fn()=>wn_oscu_device_transport(['url'=>'https://etims-api.kra.go.ke/selectInitOsdcInfo','body'=>$plan['body']]),'No production endpoint');
}finally{foreach(glob($dir.'/*')?:[]as$f)unlink($f);rmdir($dir);}
echo "PASS: approved sandbox device scope, pre-contact attempt, encrypted credential envelope and no automatic retry.\n";
