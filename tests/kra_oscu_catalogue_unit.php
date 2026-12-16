<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/kra_oscu_catalogue.php';
function kc_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function kc_reject(callable $fn,string $label):void{
    try{$fn();}catch(InvalidArgumentException|RuntimeException|JsonException){return;}
    throw new RuntimeException($label);
}
$config=['enabled'=>'1','environment'=>'sandbox','scope_confirmed'=>'1','endpoint_profile'=>'spec-v2',
    'pin'=>'A000000000Z','branch'=>'00','key'=>'SYNTHETIC_KEY_NEVER_RETAIN'];
$since='20260101000000';$t1='20261212090000';$t2='20261212100000';
function kc_response(string $op,string $result,string $date,array $rows):array{
    return ['http_status'=>200,'body'=>json_encode(['resultCd'=>$result,'resultDt'=>$date,
        'resultMsg'=>'NOT_RETAINED','data'=>[wn_oscu_sandbox_operations()[$op]['list']=>$rows,'cmcKey'=>'SYNTHETIC_KEY_NEVER_RETAIN']],JSON_THROW_ON_ERROR)];
}
$row=['itemClsCd'=>'00000100','itemClsNm'=>'Fixture service','itemClsLvl'=>4,'taxTyCd'=>null,'mjrTgYn'=>null,'useYn'=>'Y'];
$row2=array_replace($row,['itemClsCd'=>'00000200','itemClsNm'=>'Second fixture']);
$scope=wn_kra_catalogue_scope($config);
$b=wn_kra_catalogue_batch('classifications',kc_response('classifications','000',$t1,[$row,$row2]));
$c=wn_kra_catalogue_apply(wn_kra_catalogue_empty($scope),$scope,'classifications',$since,$b);
kc_check(count($c['streams']['classifications']['rows'])===2&&$c['streams']['classifications']['cursor']===$t1,'Retain both exact identifiers and cursor');
$encoded=json_encode($c);kc_check(!str_contains($encoded,'SYNTHETIC_KEY_NEVER_RETAIN')&&!str_contains($encoded,'NOT_RETAINED')&&!str_contains($encoded,$config['pin']),'No raw secrets or messages');
$b=wn_kra_catalogue_batch('classifications',kc_response('classifications','000',$t2,[array_replace($row,['useYn'=>'N'])]));
$d=wn_kra_catalogue_apply($c,$scope,'classifications',$t1,$b);
kc_check(count($d['streams']['classifications']['rows'])===2&&$d['streams']['classifications']['rows']['k:00000100']['active']==='N'&&$d['streams']['classifications']['rows']['k:00000200']['active']==='Y','Retire explicitly, preserve omitted row');
$empty=wn_kra_catalogue_batch('classifications',kc_response('classifications','001',$t2,[]));
kc_check(wn_kra_catalogue_apply($c,$scope,'classifications',$t1,$empty)===$c,'No search result does not delete or advance');
kc_reject(fn()=>wn_kra_catalogue_apply($c,$scope,'codes',$since,$b),'Classification rows cannot advance a code cursor.');
kc_reject(fn()=>wn_kra_catalogue_apply($c,$scope,'codes',$since,$empty),'An empty batch still belongs to one stream.');
kc_reject(fn()=>wn_kra_catalogue_apply($c,$scope,'classifications',$t1,array_replace($b,['result'=>'001'])),'Rows contradicting an empty result require review.');
foreach(['000','001'] as $result){
    $mixed=['http_status'=>200,'body'=>json_encode(['resultCd'=>$result,'resultDt'=>$t2,
        'data'=>['itemClsList'=>[],'clsList'=>[['cdCls'=>'A1']]]],JSON_THROW_ON_ERROR)];
    kc_reject(fn()=>wn_kra_catalogue_batch('classifications',$mixed),'Mixed reference streams require review.');
}
kc_reject(fn()=>wn_kra_catalogue_apply($c,$scope,'classifications',$since,$b),'Stale cursor rejected');
kc_reject(fn()=>wn_kra_catalogue_apply($c,str_repeat('0',64),'classifications',$t1,$b),'Scope mismatch rejected');
kc_reject(fn()=>wn_kra_catalogue_batch('classifications',kc_response('classifications','000',$t1,[$row,$row])),'Duplicate row rejected');
kc_reject(fn()=>wn_kra_catalogue_batch('classifications',kc_response('classifications','001',$t1,[$row])),'Contradictory no-result rejected');
foreach([['useYn'=>'?'],['itemClsLvl'=>'4'],['itemClsNm'=>'<script>']]as$invalid)
    kc_reject(fn()=>wn_kra_catalogue_batch('classifications',kc_response('classifications','000',$t1,[array_replace($row,$invalid)])),'Invalid classification rejected');
$group=['cdCls'=>'Q1','cdClsNm'=>'Fixture units','useYn'=>'Y','dtlList'=>[['cd'=>'U1','cdNm'=>'Fixture one','useYn'=>'Y'],['cd'=>'U2','cdNm'=>'Fixture two','useYn'=>'Y']]];
$g=wn_kra_catalogue_apply(wn_kra_catalogue_empty($scope),$scope,'codes',$since,wn_kra_catalogue_batch('codes',kc_response('codes','000',$t1,[$group])));
$update=array_replace($group,['dtlList'=>[['cd'=>'U1','cdNm'=>'Fixture one','useYn'=>'N']]]);
$g=wn_kra_catalogue_apply($g,$scope,'codes',$t1,wn_kra_catalogue_batch('codes',kc_response('codes','000',$t2,[$update])));
kc_check(count($g['streams']['codes']['rows']['k:Q1']['details'])===2&&$g['streams']['codes']['rows']['k:Q1']['details']['k:U1']['active']==='N','Nested details merge without implicit deletion');
$combined=$g;
$combined['streams']['classifications']=$c['streams']['classifications'];
wn_kra_catalogue_validate($combined,$scope);
foreach(['wrong_key','missing_nullable','hidden_label','unknown_data','unverified_coverage','lost_rows'] as $case){
    $broken=$combined;
    switch($case){
        case 'wrong_key':$broken['streams']['codes']['rows']['k:Q1']['details']['k:U1']['code']='U3';break;
        case 'missing_nullable':unset($broken['streams']['classifications']['rows']['k:00000100']['tax_code']);break;
        case 'hidden_label':$broken['streams']['codes']['rows']['k:Q1']['label']="\u{200b}";break;
        case 'unknown_data':$broken['streams']['classifications']['rows']['k:00000100']['raw']='discard';break;
        case 'unverified_coverage':$broken['streams']['codes']['coverage']='complete';break;
        case 'lost_rows':$broken['streams']['classifications']['rows']=[];break;
    }
    kc_reject(fn()=>wn_kra_catalogue_validate($broken,$scope),'Retained catalogue rejected for '.$case);
}
kc_check($scope!==wn_kra_catalogue_scope(array_replace($config,['branch'=>'01'])),'Branch scope isolated');
$dir=sys_get_temp_dir().'/wn-kra-fixture-'.bin2hex(random_bytes(12));mkdir($dir,0700);
$dir=realpath($dir);$calls=0;
try{
    $mock=static function(array $request)use(&$calls,$row,$t1,$since):array{
        $calls++;kc_check($request['body']['lastReqDt']===$since,'Initial reviewed cursor sent once');
        return kc_response('classifications','000',$t1,[$row]);
    };
    $receipt=wn_kra_catalogue_sync($dir,'classifications',$since,$config,$mock);
    kc_check($calls===1&&$receipt['retained']===1&&$receipt['cursor']===$t1&&$receipt['coverage']==='partial_or_unverified','Local catalogue committed, no full coverage claim');
    $path=$dir.'/oscu-'.$scope.'.json';clearstatcache(true,$path);kc_check((fileperms($path)&0777)===0600,'Private file mode');
    $before=file_get_contents($path);
    // A damaged code stream must also prevent an unrelated classification delta.
    $corrupt=$combined;
    $corrupt['streams']['codes']['rows']['k:Q1']['details']['k:U2']['active']='?';
    kc_reject(fn()=>wn_kra_catalogue_write($path,$corrupt,$config),'Do not overwrite a valid catalogue with a damaged snapshot.');
    kc_check(file_get_contents($path)===$before,'A rejected staged cache preserves the last good bytes.');
    $damaged=json_encode($corrupt,JSON_THROW_ON_ERROR);
    file_put_contents($path,$damaged);
    clearstatcache(true,$path);
    $spy=static function(array $request)use(&$calls,$row,$t2):array{
        $calls++;
        return kc_response('classifications','000',$t2,[$row]);
    };
    kc_reject(fn()=>wn_kra_catalogue_sync($dir,'classifications',$t1,$config,$spy),'Review damaged retained data before a new query.');
    kc_check($calls===1&&file_get_contents($path)===$damaged,'Corrupt cache triggers neither a provider read nor a rewrite.');
    file_put_contents($path,$before);
    clearstatcache(true,$path);
    kc_reject(fn()=>wn_kra_catalogue_sync($dir,'classifications',$since,$config,$mock),'Stale cursor rejected before transport');
    kc_check($calls===1&&file_get_contents($path)===$before,'Stale sync leaves original bytes');
    $fail=static function(array $request)use(&$calls):array{$calls++;throw new RuntimeException('SECRET ERROR');};
    kc_reject(fn()=>wn_kra_catalogue_sync($dir,'classifications',$t1,$config,$fail),'Transport failure held');
    kc_check($calls===2&&file_get_contents($path)===$before,'Failure is not retried or committed');
    $noResult=static fn(array $request):array=>kc_response('classifications','001',$t2,[]);
    $receipt=wn_kra_catalogue_sync($dir,'classifications',$t1,$config,$noResult);
    kc_check($receipt['cursor']===$t1&&file_get_contents($path)===$before,'No-result preserves bytes and cursor');
    $echoSecret=static fn(array $request):array=>kc_response('classifications','000',$t2,[array_replace($row,['itemClsNm'=>'SYNTHETIC_KEY_NEVER_RETAIN'])]);
    kc_reject(fn()=>wn_kra_catalogue_sync($dir,'classifications',$t1,$config,$echoSecret),'Secret echo must not be retained');
    kc_check(file_get_contents($path)===$before,'Secret echo leaves prior catalogue intact');
    $slashConfig=array_replace($config,['key'=>'SYNTHETIC/KEY"QUOTED']);
    $slashEcho=static fn(array $request):array=>kc_response('classifications','000',$t2,[array_replace($row,['itemClsNm'=>'SYNTHETIC/KEY"QUOTED'])]);
    kc_reject(fn()=>wn_kra_catalogue_sync($dir,'classifications',$t1,$slashConfig,$slashEcho),'Secret escaping cannot bypass normalization-time check');
    kc_check(file_get_contents($path)===$before,'Escaped secret rejected without modifying original bytes');
}finally{foreach(glob($dir.'/*')?:[]as$f)unlink($f);rmdir($dir);}
echo "PASS: isolated sandbox classification and code deltas, retirement, cursor, atomic retention and no retry.\n";
