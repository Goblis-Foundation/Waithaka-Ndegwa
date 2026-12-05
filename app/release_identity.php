<?php
declare(strict_types=1);
/** Read only the immutable build-generated, nonsecret public revision identifier. */
function wn_release_identity(string $path): ?string {
    if(!is_file($path)||is_link($path))return null;
    $size=filesize($path);if($size===false||$size<1||$size>256)return null;
    $raw=file_get_contents($path,false,null,0,257);
    if(!is_string($raw)||strlen($raw)>256)return null;
    $data=json_decode($raw,true,4);
    if(!is_array($data)||array_keys($data)!==['schema','revision']||$data['schema']!==1||!is_string($data['revision'])||!preg_match('/^[a-f0-9]{40}$/D',$data['revision']))return null;
    return $data['revision'];
}
