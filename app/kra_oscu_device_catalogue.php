<?php
declare(strict_types=1);
require_once __DIR__.'/kra_oscu_device.php';
require_once __DIR__.'/kra_oscu_catalogue.php';

/** Read an existing sandbox envelope, without printing or exporting its key.
 * A local authenticated envelope is not proof of continuing provider authority. */
function wn_oscu_device_read_json(string $path,int $limit):array{
    wn_kra_catalogue_private_file($path);
    $size=filesize($path);
    if($size===false||$size<1||$size>$limit)throw new RuntimeException('Device record unavailable.');
    $raw=file_get_contents($path);
    if($raw===false||strlen($raw)>$limit)throw new RuntimeException('Device record unavailable.');
    $d=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($d))throw new RuntimeException('Device record malformed.');
    return $d;
}
function wn_oscu_device_decode_field(array $d,string $field,int $length):string{
    $v=$d[$field]??null;
    if(!is_string($v)||($raw=base64_decode($v,true))===false||base64_encode($raw)!==$v||strlen($raw)!==$length)
        throw new RuntimeException('Device envelope malformed.');
    return $raw;
}
function wn_oscu_device_open(string $dir,array $config):array{
    if(($config['catalogue_scope_confirmed']??null)!=='1')throw new InvalidArgumentException('Confirm current sandbox reference access.');
    $plan=wn_oscu_device_plan($config);$master=wn_oscu_device_master($config);$dir=wn_oscu_device_dir($dir);
    $scope=$plan['scope'];$stem=$dir.'/oscu-device-'.$scope;
    $attempt=wn_oscu_device_read_json($stem.'.attempt.json',4096);
    if(($attempt['schema']??null)!==1||($attempt['environment']??null)!=='sandbox'||($attempt['scope']??null)!==$scope||($attempt['state']??null)!=='attempt_reserved')
        throw new RuntimeException('Device attempt must be reconciled.');
    $envelope=wn_oscu_device_read_json($stem.'.sealed.json',32768);
    if(($envelope['schema']??null)!==1||($envelope['environment']??null)!=='sandbox'||($envelope['scope']??null)!==$scope)
        throw new RuntimeException('Device envelope scope mismatch.');
    $iv=wn_oscu_device_decode_field($envelope,'iv',12);$tag=wn_oscu_device_decode_field($envelope,'tag',16);
    $encoded=$envelope['ciphertext']??null;
    if(!is_string($encoded)||($cipher=base64_decode($encoded,true))===false||base64_encode($cipher)!==$encoded||strlen($cipher)<1||strlen($cipher)>16384)
        throw new RuntimeException('Device envelope ciphertext invalid.');
    $plain=openssl_decrypt($cipher,'aes-256-gcm',$master,OPENSSL_RAW_DATA,$iv,$tag,'oscu-device-v1:'.$scope);
    if($plain===false)throw new RuntimeException('Device envelope authentication failed.');
    $credentials=json_decode($plain,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($credentials)||($credentials['environment']??null)!=='sandbox'||($credentials['scope']??null)!==$scope||
        ($credentials['tin']??null)!==$plan['body']['tin']||($credentials['bhfId']??null)!==$plan['body']['bhfId']||
        ($credentials['dvcSrlNo']??null)!==$plan['body']['dvcSrlNo']||!wn_oscu_sandbox_date($credentials['provider_timestamp']??null))
        throw new RuntimeException('Device credentials do not match the reviewed scope.');
    $ref=['enabled'=>'1','environment'=>'sandbox','scope_confirmed'=>'1','endpoint_profile'=>$config['endpoint_profile'],
        'pin'=>$credentials['tin'],'branch'=>$credentials['bhfId'],'key'=>$credentials['cmcKey']??null];
    wn_oscu_sandbox_plan('codes','20000101000000',$ref);
    return $ref;
}
/** One approved read-only catalogue operation. The plaintext key is never an
 * argument, CLI output, persistent catalogue field or automatic worker input. */
function wn_oscu_device_catalogue_sync(string $deviceDir,string $catalogueDir,string $operation,string $since,array $config,?callable $transport=null):array{
    $ref=wn_oscu_device_open($deviceDir,$config);
    return wn_kra_catalogue_sync($catalogueDir,$operation,$since,$ref,$transport);
}

/** Check explicitly selected sandbox codes; never infer fiscal rates, code
 * groups, required classification depth or production applicability. */
function wn_oscu_mapping_code(array $cache,string $group,string $code):array{
    $g=$cache['streams']['codes']['rows']['k:'.$group]??null;
    $d=is_array($g)?($g['details']['k:'.$code]??null):null;
    if(!is_array($g)||($g['code']??null)!==$group||($g['active']??null)!=='Y'||
        !is_array($d)||($d['code']??null)!==$code||($d['active']??null)!=='Y')
        throw new InvalidArgumentException('Selected reference code is absent or inactive.');
    return ['group'=>$group,'group_label'=>wn_kra_catalogue_name($g['label']??null,60),
        'code'=>$code,'label'=>wn_kra_catalogue_name($d['label']??null,60)];
}
function wn_oscu_review_mapping(array $cache,string $scope,array $selection):array{
    if(($cache['schema']??null)!==1||($cache['environment']??null)!=='sandbox'||($cache['scope']??null)!==$scope||
        ($selection['review_confirmed']??null)!=='1')
        throw new InvalidArgumentException('Review the exact sandbox catalogue and selected codes.');
    $source=$selection['line_digest']??null;
    if(!is_string($source)||!preg_match('/^[a-f0-9]{64}$/D',$source))throw new InvalidArgumentException('Exact reviewed service line digest required.');
    $evidence=wn_kra_catalogue_name($selection['evidence']??null,200);
    $item=wn_kra_catalogue_code($selection['classification']??null,10);
    $row=$cache['streams']['classifications']['rows']['k:'.$item]??null;
    if(!is_array($row)||($row['code']??null)!==$item||($row['active']??null)!=='Y')
        throw new InvalidArgumentException('Selected classification is absent or inactive.');
    $level=$selection['confirmed_level']??null;
    if(!is_int($level)||$level<1||$level>99||($row['level']??null)!==$level)
        throw new InvalidArgumentException('Confirm the applicable official classification level.');
    $taxonomy=[];
    foreach(['item_type','quantity_unit','package_unit','tax_type']as$kind){
        $choice=$selection[$kind]??null;
        if(!is_array($choice))throw new InvalidArgumentException('Select and review each official code.');
        $group=wn_kra_catalogue_code($choice['group']??null,2);$code=wn_kra_catalogue_code($choice['code']??null,5);
        $taxonomy[$kind]=wn_oscu_mapping_code($cache,$group,$code);
    }
    $groups=array_column($taxonomy,'group');
    if(count(array_unique($groups))!==4)throw new InvalidArgumentException('Review distinct reference code groups for their intended roles.');
    // A missing field does not establish an explicitly retained null value.
    if(!array_key_exists('tax_code',$row)||!array_key_exists('major_target',$row))
        throw new InvalidArgumentException('Review the complete retained classification.');
    $catalogueTax=wn_kra_catalogue_code($row['tax_code'],5,true);
    $majorTarget=wn_kra_catalogue_flag($row['major_target'],true);
    if($catalogueTax!==null&&$catalogueTax!==$taxonomy['tax_type']['code'])
        throw new InvalidArgumentException('Selected tax code conflicts with the retained classification. Review independently.');
    $cursors=[];
    foreach(['codes','classifications']as$stream){
        $cursor=$cache['streams'][$stream]['cursor']??null;
        if(!wn_oscu_sandbox_date($cursor))throw new InvalidArgumentException('Both reference streams require retained cursors.');
        $cursors[$stream]=$cursor;
    }
    $snapshot=['environment'=>'sandbox','scope'=>$scope,'line_digest'=>$source,'cursors'=>$cursors,
        'classification'=>['code'=>$item,'label'=>wn_kra_catalogue_name($row['label']??null,200),
            'level'=>$level,'tax_code'=>$catalogueTax,'major_target'=>$majorTarget],
        'selection'=>$taxonomy,'evidence'=>$evidence,'state'=>'reviewed_sandbox_mapping_only'];
    $snapshot['digest']=hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    return $snapshot;
}
/** A changed catalogue, code, service line or review is a new decision.
 * Do not silently treat a historical sandbox mapping as ready for issuance. */
function wn_oscu_mapping_current(array $cache,string $scope,array $selection,array $prior):bool{
    try{$current=wn_oscu_review_mapping($cache,$scope,$selection);}
    catch(Throwable){return false;}
    return $current===$prior;
}
