<?php
declare(strict_types=1);
// No application bootstrap, database, credentials, source writes or response-body logging.
require_once dirname(__DIR__,2).'/app/ubunifu_events.php';
require_once dirname(__DIR__,2).'/app/ubunifu_public_catalogue.php';
function ubio_endpoints():array {
    $out=['events'=>UBI_EVENTS_ENDPOINT,'general_events'=>UBIP_ORIGIN.'/api/public/v1/events/'];
    foreach(UBIP_NAMES as $kind=>$label)$out[$kind]=UBIP_ORIGIN.'/api/public/v1/'.$kind.'/';
    return $out;
}
function ubio_read(string $kind):array {
    $url=ubio_endpoints()[$kind]??null;
    if($url===null)throw new InvalidArgumentException('Unknown public feed');
    $body='';$oversize=false;$ch=curl_init($url);
    if($ch===false)return ['transport'=>'unavailable','http'=>null,'mime'=>'','body'=>''];
    curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>['Accept: application/json','Cache-Control: no-cache'],CURLOPT_USERAGENT=>'Waithaka-Public-Source-Audit/1.0',
        CURLOPT_WRITEFUNCTION=>static function($ch,string $part)use(&$body,&$oversize):int{
            if(strlen($body)+strlen($part)>524288){$oversize=true;return 0;}$body.=$part;return strlen($part);
        }]);
    try{
        $ok=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$mime=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
        return ['transport'=>$oversize?'oversize':($ok===false?'unavailable':'ok'),'http'=>$http>=100&&$http<=599?$http:null,
            'mime'=>$mime,'body'=>$ok===false?'':$body];
    }finally{curl_close($ch);}
}
function ubio_result(string $kind,array $response,int $now):array {
    if(!isset(ubio_endpoints()[$kind]))throw new InvalidArgumentException('Unknown public feed');
    $http=$response['http']??null;
    $r=['http'=>is_int($http)&&$http>=100&&$http<=599?$http:null,'status'=>'unavailable','count'=>null,'generated_at'=>null];
    if(($response['transport']??null)==='oversize')return array_replace($r,['status'=>'response_too_large']);
    if(($response['transport']??null)!=='ok')return $r;
    if($r['http']!==200)return array_replace($r,['status'=>$r['http']===503?'source_unavailable':(in_array($r['http'],[301,302,303,307,308],true)?'redirect_rejected':'unexpected_http')]);
    if(!is_string($response['mime']??null)||!preg_match('~^application/json(?:;|$)~i',$response['mime']))return array_replace($r,['status'=>'unexpected_content_type']);
    $body=$response['body']??null;
    if(!is_string($body)||strlen($body)>524288)return array_replace($r,['status'=>'response_too_large']);
    try{
        $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data))throw new RuntimeException('Invalid snapshot');
        $key=in_array($kind,['events','general_events'],true)?'events':$kind;
        $accepted=$key==='events'?ubie_validate($data,$now):ubip_validate($key,$data,$now);
        return array_replace($r,['status'=>'validated_public_snapshot','count'=>count($accepted[$key]),'generated_at'=>$accepted['generated_at']]);
    }catch(Throwable){return array_replace($r,['status'=>'contract_rejected']);}
}
function ubio_observe(?callable $read=null,?int $clock=null):array {
    $read??='ubio_read';$results=[];
    foreach(ubio_endpoints() as $kind=>$url){
        try{$r=$read($kind);$results[$kind]=ubio_result($kind,$r,$clock??time());}
        catch(Throwable){$results[$kind]=['http'=>null,'status'=>'unavailable','count'=>null,'generated_at'=>null];}
    }
    return ['schema'=>'waithaka-ubunifu-public-feed-observation/v1','checked_at'=>gmdate('c',$clock??time()),
        'all_contracts_available'=>count(array_filter($results,static fn($r)=>$r['status']==='validated_public_snapshot'))===count($results),
        'feeds'=>$results,'runtime_delivery_verified'=>false,'private_data_retained'=>false,'mutations_performed'=>false];
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    $result=ubio_observe();
    $result['observer_revision']=getenv('UBUNIFU_PUBLIC_OBSERVER_REVISION')?:null;
    $result['triggering_release']=getenv('UBUNIFU_PUBLIC_TRIGGERING_RELEASE')?:null;
    $report=json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
    $out=getenv('UBUNIFU_PUBLIC_OBSERVATION_OUT');
    if(!is_string($out)||$out==='')throw new RuntimeException('Status report destination missing');
    if(!is_dir(dirname($out))&&!mkdir(dirname($out),0700,true))throw new RuntimeException('Could not create report directory');
    if(file_put_contents($out,$report)===false)throw new RuntimeException('Could not write status report');
    echo $report;
    // Source availability evidence is distinct from CI success. Never claim runtime delivery.
}
