<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/kra_oscu_device_catalogue.php';
function kdc_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function kdc_reject(callable $fn,string $label):void{
    try{$fn();}catch(InvalidArgumentException|RuntimeException|JsonException){return;}
    throw new RuntimeException($label);
}
$cfg=['enabled'=>'1','environment'=>'sandbox','approval_confirmed'=>'1','catalogue_scope_confirmed'=>'1','endpoint_profile'=>'spec-v2',
    'pin'=>'A000000000Z','branch'=>'00','serial'=>'SYNTHETIC-DEVICE','vault_key'=>base64_encode(random_bytes(32))];
$timestamp='20261212090000';$since='20260101000000';$secret='SYNTHETIC_DEVICE_KEY';
$dir=sys_get_temp_dir().'/wn-oscu-bridge-fixture-'.bin2hex(random_bytes(12));mkdir($dir,0700);$dir=realpath($dir);
$cat=$dir.'/catalogue';mkdir($cat,0700);$calls=0;
try{
    $mockInit=static fn(array $p):array=>['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>$timestamp,
        'data'=>['info'=>['tin'=>$p['body']['tin'],'bhfId'=>$p['body']['bhfId'],'dvcSrlNo'=>$p['body']['dvcSrlNo'],
        'dvcId'=>'FIXTUREDEVICE','sdcId'=>'FIXTURESDC','mrcNo'=>'FIXTUREMRC','cmcKey'=>$secret]]],JSON_THROW_ON_ERROR)];
    wn_oscu_device_initialize($dir,$cfg,$mockInit);
    $row=['itemClsCd'=>'00000100','itemClsNm'=>'Fixture service','itemClsLvl'=>4,'taxTyCd'=>'T1','mjrTgYn'=>null,'useYn'=>'Y'];
    $mock=static function(array $p)use(&$calls,$secret,$timestamp,$row):array{
        $calls++;kdc_check($p['body']['cmcKey']===$secret&&$p['body']['bhfId']==='00','Only exact decrypted credential reaches transport');
        return ['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>$timestamp,'data'=>['itemClsList'=>[$row]]],JSON_THROW_ON_ERROR)];
    };
    foreach([['catalogue_scope_confirmed'=>'0'],['vault_key'=>base64_encode(random_bytes(32))],['serial'=>'OTHER'],['branch'=>'01']]as$bad)
        kdc_reject(fn()=>wn_oscu_device_catalogue_sync($dir,$cat,'classifications',$since,array_replace($cfg,$bad),$mock),'Wrong or unapproved scope rejected before transport');
    kdc_check($calls===0,'No request before envelope authorization');
    $receipt=wn_oscu_device_catalogue_sync($dir,$cat,'classifications',$since,$cfg,$mock);
    kdc_check($calls===1&&$receipt['retained']===1&&!str_contains(json_encode($receipt),$secret),'One reference call and safe receipt');
    $ref=wn_oscu_device_open($dir,$cfg);$scope=wn_kra_catalogue_scope($ref);$path=$cat.'/oscu-'.$scope.'.json';
    $cache=wn_kra_catalogue_load($path,$scope);
    kdc_check(!str_contains(file_get_contents($path),$secret),'Catalogue does not retain communication key');
    $groups=[];foreach(['I1'=>'IT','Q1'=>'QU','P1'=>'PK','T1'=>'T1']as$group=>$code)$groups[]=['cdCls'=>$group,'cdClsNm'=>'Fixture group '.$group,'useYn'=>'Y',
        'dtlList'=>[['cd'=>$code,'cdNm'=>'Fixture code '.$code,'useYn'=>'Y']]];
    $codes=wn_kra_catalogue_batch('codes',['http_status'=>200,'body'=>json_encode(['resultCd'=>'000','resultDt'=>$timestamp,'data'=>['clsList'=>$groups]],JSON_THROW_ON_ERROR)]);
    $cache=wn_kra_catalogue_apply($cache,$scope,'codes',$since,$codes);
    $selection=['review_confirmed'=>'1','line_digest'=>str_repeat('a',64),'evidence'=>'Fixture independent review','classification'=>'00000100','confirmed_level'=>4,
        'item_type'=>['group'=>'I1','code'=>'IT'],'quantity_unit'=>['group'=>'Q1','code'=>'QU'],'package_unit'=>['group'=>'P1','code'=>'PK'],'tax_type'=>['group'=>'T1','code'=>'T1']];
    $m=wn_oscu_review_mapping($cache,$scope,$selection);
    kdc_check($m['state']==='reviewed_sandbox_mapping_only'&&wn_oscu_mapping_current($cache,$scope,$selection,$m)&&!isset($m['vat_rate']),'Exact mapping remains sandbox-only; no inferred rate');
    // The accepted review cannot survive missing classification data or changed evidence.
    $missing=$cache;
    unset($missing['streams']['classifications']['rows']['k:00000100']);
    kdc_reject(fn()=>wn_oscu_review_mapping($missing,$scope,$selection),'Missing official classification cannot be reviewed');
    kdc_check(!wn_oscu_mapping_current($missing,$scope,$selection,$m),'Missing classification invalidates previous review');
    foreach(['active'=>'N','tax_code'=>'T2','level'=>5,'label'=>'Renamed service','major_target'=>'Y'] as $field=>$value){
        $revised=$cache;
        $revised['streams']['classifications']['rows']['k:00000100'][$field]=$value;
        kdc_check(!wn_oscu_mapping_current($revised,$scope,$selection,$m),'Changed classification invalidates review for '.$field);
    }
    $renamed=$cache;
    $renamed['streams']['codes']['rows']['k:P1']['label']='Renamed package group';
    $updated=wn_oscu_review_mapping($renamed,$scope,$selection);
    kdc_check($updated['digest']!==$m['digest']&&!wn_oscu_mapping_current($renamed,$scope,$selection,$m),'Changed group meaning requires a fresh review even at the same cursor.');
    $incomplete=$cache;
    unset($incomplete['streams']['classifications']['rows']['k:00000100']['major_target']);
    kdc_check(!wn_oscu_mapping_current($incomplete,$scope,$selection,$m),'Omitted metadata cannot replace an explicit null.');
    kdc_reject(fn()=>wn_oscu_review_mapping($cache,$scope,array_replace($selection,['evidence'=>"\u{00a0}\u{200b}"])),'A review needs visible evidence.');
    $other=$cache;
    $other['streams']['codes']['rows']['k:Q1']['details']['k:QQ']=['code'=>'QQ','active'=>'N','label'=>'Unselected'];
    kdc_check(wn_oscu_mapping_current($other,$scope,$selection,$m),'A different detail at the same cursor is outside the selected snapshot.');
    foreach(['item_type','quantity_unit','package_unit','tax_type'] as $field){
        $incomplete=$selection;
        unset($incomplete[$field]);
        kdc_reject(fn()=>wn_oscu_review_mapping($cache,$scope,$incomplete),'Missing official group accepted for '.$field);
    }
    $wrongScope=hash('sha256','unrelated fixture scope');
    kdc_check(!wn_oscu_mapping_current($cache,$wrongScope,$selection,$m),'A mapping cannot transfer between scopes');
    $missingCursor=$cache;
    unset($missingCursor['streams']['classifications']['cursor']);
    kdc_check(!wn_oscu_mapping_current($missingCursor,$scope,$selection,$m),'Incomplete reference history invalidates review');
    foreach([['review_confirmed'=>'0'],['confirmed_level'=>3],['classification'=>'OTHER'],['tax_type'=>['group'=>'Q1','code'=>'QU']]]as$bad)
        kdc_reject(fn()=>wn_oscu_review_mapping($cache,$scope,array_replace($selection,$bad)),'Unreviewed or incompatible selection rejected');
    $changed=$cache;$changed['streams']['codes']['rows']['k:Q1']['details']['k:QU']['active']='N';
    kdc_check(!wn_oscu_mapping_current($changed,$scope,$selection,$m),'Retired code invalidates review');
    $advanced=$cache;$advanced['streams']['codes']['cursor']='20261212100000';
    kdc_check(!wn_oscu_mapping_current($advanced,$scope,$selection,$m),'New cursor requires mapping review');
    kdc_check(!wn_oscu_mapping_current($cache,$scope,array_replace($selection,['line_digest'=>str_repeat('b',64)]),$m),'Changed service line invalidates mapping');
    $vault=$dir.'/oscu-device-'.wn_oscu_device_plan($cfg)['scope'].'.sealed.json';
    $envelope=json_decode(file_get_contents($vault),true);$envelope['tag']=base64_encode(random_bytes(16));file_put_contents($vault,json_encode($envelope));
    kdc_reject(fn()=>wn_oscu_device_catalogue_sync($dir,$cat,'classifications',$timestamp,$cfg,$mock),'Tampered envelope rejected');
    kdc_check($calls===1,'Tampering did not contact provider');
}finally{foreach(glob($cat.'/*')?:[]as$f)unlink($f);rmdir($cat);foreach(glob($dir.'/*')?:[]as$f)unlink($f);rmdir($dir);}
echo "PASS: device-bound reference retrieval, authenticated key custody, exact sandbox mapping and review invalidation.\n";
