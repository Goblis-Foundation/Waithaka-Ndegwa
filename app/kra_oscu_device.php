<?php
declare(strict_types=1);
require_once __DIR__.'/kra_oscu_sandbox.php';

/** Deliberately separate from the reference-only connector and web application.
 * Sandbox initialization changes device state; never call from a worker. */
function wn_oscu_device_plan(array $config):array {
    if(($config['enabled']??null)!=='1'||($config['environment']??null)!=='sandbox'||($config['approval_confirmed']??null)!=='1')
        throw new InvalidArgumentException('Confirm approved sandbox device scope.');
    $pin=$config['pin']??null;$branch=$config['branch']??null;$serial=$config['serial']??null;
    if(!is_string($pin)||!preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$pin)||!is_string($branch)||!preg_match('/^[0-9]{2}$/D',$branch)||
        !is_string($serial)||!preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$serial))
        throw new InvalidArgumentException('Use the exact approved taxpayer, branch and device serial.');
    $prefix=match($config['endpoint_profile']??null){
        'spec-v2'=>'/etims-api/',
        'onboarding-guide'=>'/',
        default=>throw new InvalidArgumentException('Confirm the sandbox endpoint profile with KRA.'),
    };
    $scope=hash('sha256',json_encode(['oscu-sandbox-device-v1',$pin,$branch,$serial],JSON_THROW_ON_ERROR));
    return ['scope'=>$scope,'url'=>'https://etims-api-sbx.kra.go.ke'.$prefix.'selectInitOsdcInfo',
        'body'=>['tin'=>$pin,'bhfId'=>$branch,'dvcSrlNo'=>$serial]];
}
function wn_oscu_device_master(array $config):string {
    $encoded=$config['vault_key']??null;
    if(!is_string($encoded)||($key=base64_decode($encoded,true))===false||strlen($key)!==32||base64_encode($key)!==$encoded)
        throw new InvalidArgumentException('Inject a dedicated 256-bit sandbox vault key securely.');
    return $key;
}
function wn_oscu_device_dir(string $dir):string {
    if($dir===''||!str_starts_with($dir,'/')||is_link($dir)||realpath($dir)!==$dir||!is_dir($dir)||!is_writable($dir))
        throw new RuntimeException('Use an existing private device directory.');
    $repo=realpath(dirname(__DIR__));$mode=fileperms($dir);
    if($mode===false||($mode&0077)!==0||($repo!==false&&($dir===$repo||str_starts_with($dir,$repo.'/')))||
        (function_exists('posix_geteuid')&&fileowner($dir)!==posix_geteuid()))
        throw new RuntimeException('Device directory must be operator-owned and private, outside the repository.');
    return $dir;
}
/** Exclusive creation. Any partial attempt or credential file requires review;
 * never truncate, replace, delete, or automatically clear an attempt marker. */
function wn_oscu_device_create(string $path,string $data):void {
    $mask=umask(0077);
    try{$h=@fopen($path,'x+b');}finally{umask($mask);}
    if($h===false)throw new RuntimeException('Existing or unavailable device record. Reconcile privately; do not retry.');
    try{
        if(!chmod($path,0600)||fwrite($h,$data)!==strlen($data)||!fflush($h)||!fsync($h))
            throw new RuntimeException('Device record could not be confirmed. Preserve it for review.');
    }finally{fclose($h);}
}
function wn_oscu_device_transport(array $plan):array {
    if(!in_array($plan['url']??null,['https://etims-api-sbx.kra.go.ke/etims-api/selectInitOsdcInfo','https://etims-api-sbx.kra.go.ke/selectInitOsdcInfo'],true)||
        !is_array($plan['body']??null)||array_keys($plan['body'])!==['tin','bhfId','dvcSrlNo'])
        throw new InvalidArgumentException('Sandbox initialization route or payload not accepted.');
    $ch=curl_init($plan['url']);if($ch===false)throw new RuntimeException('Device transport unavailable.');
    $buffer='';
    try{
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($plan['body'],JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,
            CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_PROXY=>'',
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$buffer):int{
                if(strlen($buffer)+strlen($chunk)>1048576)return 0;
                $buffer.=$chunk;return strlen($chunk);
            }]);
        if(curl_exec($ch)===false)throw new RuntimeException('Device outcome unconfirmed.');
        return ['http_status'=>(int)curl_getinfo($ch,CURLINFO_HTTP_CODE),'body'=>$buffer];
    }finally{curl_close($ch);}
}
function wn_oscu_device_identifier(mixed $v,int $max):string{
    if(!is_string($v)||strlen($v)<1||strlen($v)>$max||!preg_match('/^[A-Za-z0-9._-]+$/D',$v))
        throw new RuntimeException('Device response identifier invalid.');
    return $v;
}
/** Secret-bearing response is for the encrypted vault only, never a receipt. */
function wn_oscu_device_credentials(array $plan,array $response):array {
    if(($response['http_status']??null)!==200||!is_string($response['body']??null)||strlen($response['body'])>1048576)
        throw new RuntimeException('Device outcome unconfirmed.');
    $d=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);
    $i=$d['data']['info']??null;
    if(($d['resultCd']??null)!=='000'||!wn_oscu_sandbox_date($d['resultDt']??null)||!is_array($i)||
        ($i['tin']??null)!==$plan['body']['tin']||($i['bhfId']??null)!==$plan['body']['bhfId']||
        (isset($i['dvcSrlNo'])&&$i['dvcSrlNo']!==$plan['body']['dvcSrlNo']))
        throw new RuntimeException('Device response scope or success could not be established.');
    // Published v2 table and example differ on this single field spelling.
    if(isset($i['sdcId'],$i['sdicId'])&&$i['sdcId']!==$i['sdicId'])throw new RuntimeException('Conflicting sales control unit identifiers.');
    $key=$i['cmcKey']??null;
    if(!is_string($key)||strlen($key)<1||strlen($key)>255||preg_match('/[\x00-\x20\x7f]/',$key))
        throw new RuntimeException('Device response did not contain a usable communication key.');
    return ['environment'=>'sandbox','scope'=>$plan['scope'],'tin'=>$i['tin'],'bhfId'=>$i['bhfId'],
        'dvcSrlNo'=>$plan['body']['dvcSrlNo'],'dvcId'=>wn_oscu_device_identifier($i['dvcId']??null,20),
        'sdcId'=>wn_oscu_device_identifier($i['sdcId']??$i['sdicId']??null,18),
        'mrcNo'=>wn_oscu_device_identifier($i['mrcNo']??null,11),
        'cmcKey'=>$key,'provider_timestamp'=>$d['resultDt']];
}
function wn_oscu_device_seal(array $credentials,string $key,string $scope):string{
    $iv=random_bytes(12);$tag='';
    $cipher=openssl_encrypt(json_encode($credentials,JSON_THROW_ON_ERROR),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'oscu-device-v1:'.$scope,16);
    if($cipher===false||strlen($tag)!==16)throw new RuntimeException('Credential encryption failed.');
    return json_encode(['schema'=>1,'environment'=>'sandbox','scope'=>$scope,'iv'=>base64_encode($iv),
        'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)],JSON_THROW_ON_ERROR);
}
/** Write the attempt marker before contact. Do not retry even if no successful
 * response or persistence receipt is available. Scope is local to this one
 * canonical operator directory, not a claim of global provider idempotency. */
function wn_oscu_device_initialize(string $dir,array $config,?callable $transport=null):array{
    $plan=wn_oscu_device_plan($config);$key=wn_oscu_device_master($config);$dir=wn_oscu_device_dir($dir);
    $stem=$dir.'/oscu-device-'.$plan['scope'];$vault=$stem.'.sealed.json';
    if(file_exists($vault)||is_link($vault))throw new RuntimeException('Device credential record already exists. Do not initialize again.');
    wn_oscu_device_create($stem.'.attempt.json',json_encode(['schema'=>1,'environment'=>'sandbox','scope'=>$plan['scope'],
        'state'=>'attempt_reserved','reserved_at'=>gmdate('c')],JSON_THROW_ON_ERROR));
    try{
        $response=($transport??'wn_oscu_device_transport')($plan);
        if(!is_array($response))throw new RuntimeException('Device response unavailable.');
        $credentials=wn_oscu_device_credentials($plan,$response);
        wn_oscu_device_create($vault,wn_oscu_device_seal($credentials,$key,$plan['scope']));
    }catch(Throwable){
        throw new RuntimeException('Device outcome or local storage unconfirmed. Attempt retained; independently reconcile with KRA before any recovery.');
    }
    return ['environment'=>'sandbox','state'=>'device_response_encrypted','provider_timestamp'=>$credentials['provider_timestamp'],
        'scope'=>'Approved sandbox device response only; not fiscal certification or production activation'];
}
