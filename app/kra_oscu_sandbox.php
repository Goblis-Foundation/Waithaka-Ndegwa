<?php
declare(strict_types=1);

/**
 * Initial OSCU sandbox reference-data probe. No fiscal issuance, device
 * initialization, production endpoint, credentials persistence or retry path.
 * Public specification v2.0 (April 2023), sections 1.2, 3.3.2.1 and 3.3.3.1.
 */
function wn_oscu_sandbox_operations(): array {
    return [
        'codes'=>['path'=>'selectCodeList','list'=>'clsList','id'=>'cdCls','max_id'=>2],
        'classifications'=>['path'=>'selectItemClsList','list'=>'itemClsList','id'=>'itemClsCd','max_id'=>10],
    ];
}
function wn_oscu_sandbox_date(mixed $value): bool {
    if(!is_string($value)||!preg_match('/^[0-9]{14}$/D',$value))return false;
    $d=DateTimeImmutable::createFromFormat('!YmdHis',$value,new DateTimeZone('Africa/Nairobi'));
    return $d!==false&&$d->format('YmdHis')===$value;
}
/** The two official documents differ on the path prefix. Explicitly select the
 * KRA-confirmed profile, never autodetect or fall back after a failed request. */
function wn_oscu_sandbox_url(string $operation,string $profile): string {
    $ops=wn_oscu_sandbox_operations();
    if(!isset($ops[$operation]))throw new InvalidArgumentException('Unsupported sandbox reference operation.');
    $prefix=match($profile){
        'spec-v2'=>'/etims-api/',
        'onboarding-guide'=>'/',
        default=>throw new InvalidArgumentException('Confirm the sandbox endpoint profile with KRA.'),
    };
    return 'https://etims-api-sbx.kra.go.ke'.$prefix.$ops[$operation]['path'];
}
function wn_oscu_sandbox_plan(string $operation,string $since,array $config): array {
    if(($config['enabled']??null)!=='1'||($config['environment']??null)!=='sandbox'||($config['scope_confirmed']??null)!=='1')
        throw new InvalidArgumentException('Sandbox access is disabled or the provisioned test scope is unconfirmed.');
    $pin=$config['pin']??null;$branch=$config['branch']??null;$key=$config['key']??null;
    if(!is_string($pin)||!preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$pin)||!is_string($branch)||!preg_match('/^[0-9]{2}$/D',$branch))
        throw new InvalidArgumentException('An exact provisioned sandbox taxpayer and branch are required.');
    if(!is_string($key)||strlen($key)<1||strlen($key)>255||preg_match('/[\x00-\x20\x7f]/',$key))
        throw new InvalidArgumentException('A valid injected sandbox communication key is required.');
    if(!wn_oscu_sandbox_date($since))throw new InvalidArgumentException('Use a valid fourteen-digit reference-data cursor.');
    if(!is_string($config['endpoint_profile']??null))throw new InvalidArgumentException('Confirm the sandbox endpoint profile.');
    return ['url'=>wn_oscu_sandbox_url($operation,$config['endpoint_profile']),
        'body'=>['tin'=>$pin,'bhfId'=>$branch,'cmcKey'=>$key,'lastReqDt'=>$since]];
}
/** Single TLS-verified request. Never return raw transport errors or response
 * bytes to the operator. A POST here retrieves reference data, not a sale. */
function wn_oscu_sandbox_transport(array $request): array {
    $allowed=[];
    foreach(array_keys(wn_oscu_sandbox_operations())as$op)
        foreach(['spec-v2','onboarding-guide']as$profile)$allowed[]=wn_oscu_sandbox_url($op,$profile);
    if(!in_array($request['url']??null,$allowed,true)||!is_array($request['body']??null))
        throw new InvalidArgumentException('Sandbox transport rejected the destination.');
    $ch=curl_init($request['url']);if($ch===false)throw new RuntimeException('Sandbox transport unavailable.');
    $buffer='';$limit=16*1024*1024;
    try{
        curl_setopt_array($ch,[
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request['body'],JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,
            CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_PROXY=>'',
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$buffer,$limit):int{
                if(strlen($buffer)+strlen($chunk)>$limit)return 0;
                $buffer.=$chunk;return strlen($chunk);
            },
        ]);
        if(curl_exec($ch)===false)throw new RuntimeException('Sandbox transport failed; no fallback or retry was attempted.');
        return ['http_status'=>(int)curl_getinfo($ch,CURLINFO_HTTP_CODE),'body'=>$buffer];
    }finally{curl_close($ch);}
}
/** Only allowlisted structural metadata leaves the connector. No raw messages,
 * secrets, taxpayer details or provider payloads are returned. */
function wn_oscu_sandbox_receipt(string $operation,array $response): array {
    $ops=wn_oscu_sandbox_operations();
    if(!isset($ops[$operation]))throw new InvalidArgumentException('Unsupported sandbox reference operation.');
    if(($response['http_status']??null)!==200||!is_string($response['body']??null)||strlen($response['body'])>16*1024*1024)
        throw new RuntimeException('Sandbox HTTP response was not accepted.');
    try{$data=json_decode($response['body'],true,64,JSON_THROW_ON_ERROR);}
    catch(Throwable){throw new RuntimeException('Sandbox response was not valid JSON.');}
    if(!is_array($data)||($data['resultCd']??null)!=='000'||!wn_oscu_sandbox_date($data['resultDt']??null))
        throw new RuntimeException('Sandbox result did not establish successful reference retrieval.');
    $spec=$ops[$operation];$list=$data['data'][$spec['list']]??null;
    if(!is_array($list)||!array_is_list($list)||count($list)>100000)
        throw new RuntimeException('Sandbox reference response has an unexpected structure.');
    $seen=[];
    foreach($list as$row){
        $id=is_array($row)?($row[$spec['id']]??null):null;
        if(!is_string($id)||strlen($id)<1||strlen($id)>$spec['max_id']||!preg_match('/^[A-Za-z0-9]+$/D',$id)||isset($seen[$id]))
            throw new RuntimeException('Sandbox reference response contains malformed or duplicate identifiers.');
        $seen[$id]=true;
    }
    return ['environment'=>'sandbox','operation'=>$operation,'result_code'=>'000','provider_timestamp'=>$data['resultDt'],
        'record_count'=>count($list),'state'=>'reference_response_received',
        'scope'=>'Reference-data probe only; not certification, fiscal issuance or production activation'];
}
function wn_oscu_sandbox_probe(string $operation,string $since,array $config,?callable $transport=null): array {
    $request=wn_oscu_sandbox_plan($operation,$since,$config);
    try{$result=($transport??'wn_oscu_sandbox_transport')($request);}
    catch(Throwable){throw new RuntimeException('Sandbox request failed; no automatic retry or fallback.');}
    if(!is_array($result))throw new RuntimeException('Sandbox response unavailable.');
    return wn_oscu_sandbox_receipt($operation,$result);
}
