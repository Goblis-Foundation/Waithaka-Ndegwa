<?php
declare(strict_types=1);
require_once __DIR__.'/kra_oscu_sandbox.php';

/** Restricted sandbox reference cache. No fiscal mapping, invoice, or production action. */
function wn_kra_catalogue_scope(array $config): string {
    wn_oscu_sandbox_plan('codes','20000101000000',$config);
    return hash('sha256',json_encode(['oscu-sandbox-catalogue-v1',$config['pin'],$config['branch'],$config['endpoint_profile']],JSON_THROW_ON_ERROR));
}
function wn_kra_catalogue_code(mixed $v,int $max,bool $nullable=false): ?string {
    if($v===null&&$nullable)return null;
    if(!is_string($v)||strlen($v)>$max||!preg_match('/^[A-Za-z0-9]+$/D',$v))throw new RuntimeException('Invalid reference code.');
    return $v;
}
function wn_kra_catalogue_name(mixed $v,int $max): string {
    if(!is_string($v)||mb_strlen($v,'UTF-8')>$max||preg_match('/[\x00-\x1f\x7f<>]/u',$v)!==0||
        preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u',$v)!==1)
        throw new RuntimeException('Invalid reference label.');
    return $v;
}
function wn_kra_catalogue_flag(mixed $v,bool $nullable=false): ?string {
    if($v===null&&$nullable)return null;
    if($v!=='Y'&&$v!=='N')throw new RuntimeException('Unrecognised reference status.');
    return $v;
}
/** Only the documented identifiers, labels, status and classification fields are retained.
 * Tax percentages, free-form descriptions and unknown metadata are not inferred or cached. */
function wn_kra_catalogue_rows(string $operation,array $list): array {
    if(!isset(wn_oscu_sandbox_operations()[$operation])||!array_is_list($list)||count($list)>100000)
        throw new RuntimeException('Unexpected reference list.');
    $rows=[];$totalDetails=0;
    foreach($list as$row){
        if(!is_array($row))throw new RuntimeException('Malformed reference row.');
        if($operation==='classifications'){
            $id=wn_kra_catalogue_code($row['itemClsCd']??null,10);
            $level=$row['itemClsLvl']??null;
            if(!is_int($level)||$level<1||$level>99)throw new RuntimeException('Unrecognised classification level.');
            $clean=['code'=>$id,'label'=>wn_kra_catalogue_name($row['itemClsNm']??null,200),
                'level'=>$level,'tax_code'=>wn_kra_catalogue_code($row['taxTyCd']??null,5,true),
                'major_target'=>wn_kra_catalogue_flag($row['mjrTgYn']??null,true),'active'=>wn_kra_catalogue_flag($row['useYn']??null)];
        }else{
            $id=wn_kra_catalogue_code($row['cdCls']??null,2);
            $details=$row['dtlList']??null;
            if(!is_array($details)||!array_is_list($details)||count($details)>100000||($totalDetails+=count($details))>100000)
                throw new RuntimeException('Unexpected code details.');
            $children=[];
            foreach($details as$detail){
                if(!is_array($detail))throw new RuntimeException('Malformed code detail.');
                $code=wn_kra_catalogue_code($detail['cd']??null,5);
                $key='k:'.$code;
                if(isset($children[$key]))throw new RuntimeException('Duplicate code detail.');
                $children[$key]=['code'=>$code,'label'=>wn_kra_catalogue_name($detail['cdNm']??null,60),'active'=>wn_kra_catalogue_flag($detail['useYn']??null)];
            }
            ksort($children,SORT_STRING);
            $clean=['code'=>$id,'label'=>wn_kra_catalogue_name($row['cdClsNm']??null,60),
                'active'=>wn_kra_catalogue_flag($row['useYn']??null),'details'=>$children];
        }
        $key='k:'.$id;if(isset($rows[$key]))throw new RuntimeException('Duplicate reference row.');
        $rows[$key]=$clean;
    }
    ksort($rows,SORT_STRING);
    return $rows;
}
function wn_kra_catalogue_batch(string $operation,array $response): array {
    $ops=wn_oscu_sandbox_operations();
    if(!isset($ops[$operation])||($response['http_status']??null)!==200||!is_string($response['body']??null)||strlen($response['body'])>16*1024*1024)
        throw new RuntimeException('Sandbox catalogue response not accepted.');
    $data=json_decode($response['body'],true,64,JSON_THROW_ON_ERROR);
    if(!is_array($data)||!wn_oscu_sandbox_date($data['resultDt']??null))throw new RuntimeException('Catalogue timestamp missing.');
    $result=$data['resultCd']??null;
    foreach($ops as $name=>$spec){
        if($name!==$operation&&isset($data['data'][$spec['list']]))
            throw new RuntimeException('Mixed reference streams require review.');
    }
    $list=$data['data'][$ops[$operation]['list']]??null;
    if($result==='001'){
        if($list!==null&&$list!==[])throw new RuntimeException('Conflicting empty-result response.');
        // No result is not a complete catalogue and does not authorize deletion or cursor advancement.
        return ['operation'=>$operation,'result'=>'001','timestamp'=>$data['resultDt'],'rows'=>[]];
    }
    if($result!=='000'||!is_array($list))throw new RuntimeException('Catalogue reference retrieval not accepted.');
    wn_oscu_sandbox_receipt($operation,$response);
    return ['operation'=>$operation,'result'=>'000','timestamp'=>$data['resultDt'],'rows'=>wn_kra_catalogue_rows($operation,$list)];
}
function wn_kra_catalogue_empty(string $scope): array {
    return ['schema'=>1,'scope'=>$scope,'environment'=>'sandbox','streams'=>[]];
}
/** A retained cursor is meaningful only with its matching normalized rows.
 * Validate each stream before another delta, including the unrequested one.
 * Do not repair a partial or corrupt local file by overwriting it. */
function wn_kra_catalogue_validate(array $cache,string $scope): void {
    if(count($cache)!==4||($cache['schema']??null)!==1||($cache['scope']??null)!==$scope||
        ($cache['environment']??null)!=='sandbox'||!is_array($cache['streams']??null))
        throw new RuntimeException('Catalogue identity mismatch.');
    foreach($cache['streams'] as $operation=>$stream){
        if(!isset(wn_oscu_sandbox_operations()[$operation])||!is_array($stream)||count($stream)!==3||
            !wn_oscu_sandbox_date($stream['cursor']??null)||($stream['coverage']??null)!=='partial_or_unverified'||
            !is_array($stream['rows']??null)||!$stream['rows']||count($stream['rows'])>100000)
            throw new RuntimeException('Retained reference stream needs review.');
        foreach($stream['rows'] as $key=>$row){
            if(!is_array($row)||$key!=='k:'.wn_kra_catalogue_code($row['code']??null,$operation==='codes'?2:10))
                throw new RuntimeException('Retained reference identity mismatch.');
            wn_kra_catalogue_flag($row['active']??null);
            wn_kra_catalogue_name($row['label']??null,$operation==='codes'?60:200);
            if($operation==='classifications'){
                if(count($row)!==6||!is_int($row['level']??null)||$row['level']<1||$row['level']>99||
                    !array_key_exists('tax_code',$row)||!array_key_exists('major_target',$row))
                    throw new RuntimeException('Retained classification needs review.');
                wn_kra_catalogue_code($row['tax_code'],5,true);
                wn_kra_catalogue_flag($row['major_target'],true);
                continue;
            }
            if(count($row)!==4||!is_array($row['details']??null)||count($row['details'])>100000)
                throw new RuntimeException('Retained reference group needs review.');
            foreach($row['details'] as $detailKey=>$detail){
                if(!is_array($detail)||count($detail)!==3||$detailKey!=='k:'.wn_kra_catalogue_code($detail['code']??null,5))
                    throw new RuntimeException('Retained detail identity mismatch.');
                wn_kra_catalogue_name($detail['label']??null,60);
                wn_kra_catalogue_flag($detail['active']??null);
            }
        }
    }
}
/** The exact prior cursor is required. Omitted rows are not deletions. Preserve
 * inactive entries for review, and do not assert full coverage from a delta. */
function wn_kra_catalogue_apply(array $cache,string $scope,string $operation,string $since,array $batch): array {
    if(($cache['schema']??null)!==1||($cache['environment']??null)!=='sandbox'||($cache['scope']??null)!==$scope||
        !is_array($cache['streams']??null)||!isset(wn_oscu_sandbox_operations()[$operation])||!wn_oscu_sandbox_date($since))
        throw new RuntimeException('Catalogue scope or format mismatch.');
    $prior=$cache['streams'][$operation]??null;
    if($prior!==null&&(!is_array($prior)||($prior['cursor']??null)!==$since||!is_array($prior['rows']??null)))
        throw new RuntimeException('Catalogue cursor changed; inspect the retained state before another request.');
    if(($batch['operation']??null)!==$operation||!is_array($batch['rows']??null)||
        !in_array($batch['result']??null,['000','001'],true)||($batch['result']==='001'&&$batch['rows']!==[]))
        throw new RuntimeException('Reference batch does not match the requested stream or result.');
    if(!wn_oscu_sandbox_date($batch['timestamp']??null)||strcmp($batch['timestamp'],$since)<0)
        throw new RuntimeException('Provider timestamp precedes the request cursor.');
    $rows=$prior['rows']??[];
    if($batch['result']==='001'||$batch['rows']===[]){
        // Keep both the original rows and cursor unchanged. A later deliberate
        // request may use this same cursor; this function never retries.
        return $cache;
    }
    if($batch['result']!=='000'||strcmp($batch['timestamp'],$since)<=0)
        throw new RuntimeException('Non-advancing reference update requires independent review.');
    foreach($batch['rows']as$key=>$row){
        if($operation==='codes'&&isset($rows[$key]))$row['details']=array_replace($rows[$key]['details'],$row['details']);
        if(isset($row['details']))ksort($row['details'],SORT_STRING);
        $rows[$key]=$row;
    }
    if(count($rows)>100000)throw new RuntimeException('Catalogue capacity exceeded; preserve the existing state.');
    ksort($rows,SORT_STRING);
    $cache['streams'][$operation]=['cursor'=>$batch['timestamp'],'rows'=>$rows,'coverage'=>'partial_or_unverified'];
    return $cache;
}
/** The cache location is deliberately operator-provisioned, private, and
 * outside the repository. The CLI never creates or uses a public directory. */
function wn_kra_catalogue_directory(string $dir): string {
    if($dir===''||!str_starts_with($dir,'/')||is_link($dir)||($real=realpath($dir))===false||$real!==$dir||!is_dir($real))
        throw new RuntimeException('Use an existing absolute private catalogue directory.');
    $repo=realpath(dirname(__DIR__));
    if(($repo!==false&&($real===$repo||str_starts_with($real,$repo.'/')))||($mode=fileperms($real))===false||($mode&0077)!==0||
        !is_writable($real)||(function_exists('posix_geteuid')&&fileowner($real)!==posix_geteuid()))
        throw new RuntimeException('Catalogue directory must be operator-owned and private, outside the repository.');
    return $real;
}
function wn_kra_catalogue_private_file(string $path): void {
    if(is_link($path)||!is_file($path)||($mode=fileperms($path))===false||($mode&0077)!==0||
        (function_exists('posix_geteuid')&&fileowner($path)!==posix_geteuid()))
        throw new RuntimeException('Unsafe catalogue file.');
}
function wn_kra_catalogue_load(string $path,string $scope): array {
    if(!file_exists($path)&&!is_link($path))return wn_kra_catalogue_empty($scope);
    wn_kra_catalogue_private_file($path);
    if(($size=filesize($path))===false||$size>32*1024*1024)throw new RuntimeException('Catalogue capacity exceeded.');
    $raw=file_get_contents($path);
    if($raw===false)throw new RuntimeException('Catalogue read failed.');
    $cache=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($cache))throw new RuntimeException('Catalogue identity mismatch.');
    wn_kra_catalogue_validate($cache,$scope);
    return $cache;
}
/** Check normalized values before JSON escaping, including slash or quote-bearing keys. */
function wn_kra_catalogue_contains_secret(mixed $value,array $secrets): bool {
    if(is_array($value)){
        foreach($value as$key=>$item)if(wn_kra_catalogue_contains_secret($key,$secrets)||wn_kra_catalogue_contains_secret($item,$secrets))return true;
        return false;
    }
    if(!is_string($value))return false;
    foreach($secrets as$secret)if(is_string($secret)&&$secret!==''&&str_contains($value,$secret))return true;
    return false;
}
function wn_kra_catalogue_write(string $path,array $cache,array $config): void {
    wn_kra_catalogue_validate($cache,wn_kra_catalogue_scope($config));
    $raw=json_encode($cache,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if(strlen($raw)>32*1024*1024||wn_kra_catalogue_contains_secret($cache,[$config['key'],$config['pin']]))
        throw new RuntimeException('Catalogue cannot be retained safely.');
    $tmp=tempnam(dirname($path),'.oscu-');
    if($tmp===false)throw new RuntimeException('Catalogue staging unavailable.');
    try{
        if(dirname($tmp)!==dirname($path)||!chmod($tmp,0600)||file_put_contents($tmp,$raw)!==strlen($raw))throw new RuntimeException('Catalogue staging failed.');
        if(!rename($tmp,$path))throw new RuntimeException('Catalogue commit failed.');
    }finally{if(is_file($tmp))unlink($tmp);}
}
/** One approved sandbox request under a private nonblocking lock. On any
 * error or empty response the previous cache stays in place. */
function wn_kra_catalogue_sync(string $dir,string $operation,string $since,array $config,?callable $transport=null): array {
    $request=wn_oscu_sandbox_plan($operation,$since,$config);
    $scope=wn_kra_catalogue_scope($config);$dir=wn_kra_catalogue_directory($dir);
    $path=$dir.'/oscu-'.$scope.'.json';$lockPath=$path.'.lock';
    if(file_exists($lockPath)||is_link($lockPath))wn_kra_catalogue_private_file($lockPath);
    $oldMask=umask(0077);try{$lock=fopen($lockPath,'c+b');}finally{umask($oldMask);}
    if($lock===false)throw new RuntimeException('Catalogue lock unavailable.');
    try{
        wn_kra_catalogue_private_file($lockPath);
        if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Catalogue sync is already in progress.');
        $prior=wn_kra_catalogue_load($path,$scope);
        // Validate the retained cursor before any network call.
        $stream=$prior['streams'][$operation]??null;
        if($stream!==null&&(!is_array($stream)||($stream['cursor']??null)!==$since||!is_array($stream['rows']??null)))
            throw new RuntimeException('Use the exact retained catalogue cursor.');
        try{$response=($transport??'wn_oscu_sandbox_transport')($request);}
        catch(Throwable){throw new RuntimeException('Sandbox reference request failed. No retry was attempted.');}
        $batch=wn_kra_catalogue_batch($operation,$response);
        $next=wn_kra_catalogue_apply($prior,$scope,$operation,$since,$batch);
        if($next!==$prior)wn_kra_catalogue_write($path,$next,$config);
        return ['environment'=>'sandbox','operation'=>$operation,'result_code'=>$batch['result'],
            'received'=>count($batch['rows']),'retained'=>count($next['streams'][$operation]['rows']??[]),
            'cursor'=>$next['streams'][$operation]['cursor']??$since,
            'state'=>$next!==$prior?'catalogue_delta_retained':'no_change_retained',
            'coverage'=>'partial_or_unverified'];
    }finally{fclose($lock);}
}
