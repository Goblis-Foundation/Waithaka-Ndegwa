<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/kra_oscu_sandbox.php';
function kra_check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function kra_reject(callable $fn,string $message):void{
    try{$fn();}catch(InvalidArgumentException|RuntimeException){return;}
    throw new RuntimeException($message);
}
$config=['enabled'=>'1','environment'=>'sandbox','scope_confirmed'=>'1','endpoint_profile'=>'spec-v2',
    'pin'=>'A000000000Z','branch'=>'00','key'=>'SYNTHETIC_TEST_KEY_ONLY'];
$since='20260101000000';$calls=0;
$mock=static function(array $request)use(&$calls,$config,$since):array{
    $calls++;
    kra_check($request['url']==='https://etims-api-sbx.kra.go.ke/etims-api/selectCodeList','Exact sandbox URL');
    kra_check($request['body']===['tin'=>$config['pin'],'bhfId'=>'00','cmcKey'=>$config['key'],'lastReqDt'=>$since],'Exact scoped request');
    return ['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>'20261212090000',
        'resultMsg'=>'DO_NOT_RENDER','data'=>['clsList'=>[['cdCls'=>'04','extra'=>'DO_NOT_RENDER']],'secret'=>'SYNTHETIC_TEST_KEY_ONLY']])];
};
foreach([['enabled'=>'0'],['environment'=>'production'],['scope_confirmed'=>'0'],['endpoint_profile'=>'https://evil.invalid/'],
    ['pin'=>'INVALID'],['branch'=>'000'],['key'=>''],['key'=>"header\r\nvalue"]]as$change)
    kra_reject(fn()=>wn_oscu_sandbox_probe('codes',$since,array_replace($config,$change),$mock),'Invalid scope must not call transport');
kra_reject(fn()=>wn_oscu_sandbox_probe('saveSales',$since,$config,$mock),'No fiscal write operation');
kra_reject(fn()=>wn_oscu_sandbox_probe('codes','20260230000000',$config,$mock),'Impossible cursor rejected');
kra_check($calls===0,'All rejected before transport');
$r=wn_oscu_sandbox_probe('codes',$since,$config,$mock);
kra_check($calls===1&&$r['record_count']===1&&$r['environment']==='sandbox','One reference request only');
$encoded=json_encode($r);
foreach(['SYNTHETIC_TEST_KEY_ONLY','A000000000Z','DO_NOT_RENDER','clsList']as$forbidden)
    kra_check(!str_contains($encoded,$forbidden),'Safe receipt omits raw data and secret');
kra_check(wn_oscu_sandbox_url('classifications','onboarding-guide')==='https://etims-api-sbx.kra.go.ke/selectItemClsList','Alternate documented profile requires exact explicit choice');
foreach([['http_status'=>302,'body'=>'{}'],['http_status'=>200,'body'=>'{'],
    ['http_status'=>200,'body'=>json_encode(['resultCd'=>'999','resultDt'=>$since,'data'=>['clsList'=>[]]])],
    ['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>$since,'data'=>['clsList'=>[['cdCls'=>'04'],['cdCls'=>'04']]]])],
    ['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>$since,'data'=>['clsList'=>[['cdCls'=>'<script>']]]])]]as$bad)
    kra_reject(fn()=>wn_oscu_sandbox_receipt('codes',$bad),'Malformed, unsuccessful or redirected response rejected');
$empty=wn_oscu_sandbox_receipt('classifications',['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>$since,'data'=>['itemClsList'=>[]]])]);
kra_check($empty['record_count']===0&&$empty['state']==='reference_response_received','Empty successful retrieval does not infer catalog completeness');
$failureCalls=0;
$fail=static function(array $req)use(&$failureCalls):array{$failureCalls++;throw new RuntimeException('SECRET_TRANSPORT_ERROR');};
try{wn_oscu_sandbox_probe('codes',$since,$config,$fail);throw new LogicException('Expected rejection');}
catch(RuntimeException $e){kra_check($failureCalls===1&&!str_contains($e->getMessage(),'SECRET_TRANSPORT_ERROR'),'No retry and no raw transport message');}
kra_reject(fn()=>wn_oscu_sandbox_transport(['url'=>'https://etims-api.kra.go.ke/etims-api/selectCodeList','body'=>[]]),'Production host rejected before curl');
echo "PASS: sandbox-only OSCU reference scope, exact destination, no replay, structural receipt and secret minimisation.\n";
