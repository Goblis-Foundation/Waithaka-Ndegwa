<?php
declare(strict_types=1);
/** A reviewed, local photographic asset catalogue. No external requests at render time. */
function ep_catalog(): array {
    static $catalog=null;
    return $catalog??=json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-catalogue-20261205.json'),true,64,JSON_THROW_ON_ERROR);
}
/** Only explicitly reviewed, versioned local catalogues; no user-controlled paths. */
function ep_catalogues(): array {
    static $catalogues=null;
    return $catalogues??=[
        'editorial-photos'=>ep_catalog(),
        'editorial-photos-supplement'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-supplement-20261205.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-aurora-each'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-aurora-each-20261205.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-choreomundus'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-choreomundus-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-institutional'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-institutional-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-ev'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-ev-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-north-america'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-north-america-20261206.json'),true,64,JSON_THROW_ON_ERROR)
    ];
}
/** Explicit contextual assignments retain the original immutable assets and source rights. */
function ep_context_assignments(): array {
    static $assignments=null;
    if($assignments!==null)return $assignments;
    $data=json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-context-assignments-20261206.json'),true,32,JSON_THROW_ON_ERROR);
    if(($data['revision']??'')!=='20261206-context-v1')throw new RuntimeException('Unexpected contextual photo revision');
    $assignments=[];
    foreach($data['assignments']as$row){
        $scope=$row['scope'];$slug=$row['slug'];$id=$row['photo_id'];
        if(!in_array($scope,['articles','opportunities'],true)||!preg_match('/^[a-z0-9-]+$/D',$slug)||!preg_match('/^[a-z0-9-]+$/D',$id)||$slug==='opportunities-directory'||isset($assignments[$scope][$slug])||trim($row['caption'])==='')throw new RuntimeException('Invalid contextual photo assignment');
        $assignments[$scope][$slug]=$row;
    }
    return $assignments;
}
/** No automatic illustrations or graphic-based thumbnails in public editorial imagery. */
function ep_is_graphic(string $source,string $description=''): bool {
    $path=strtolower((string)parse_url($source,PHP_URL_PATH));
    return preg_match('~(?:^|/)(?:article|editorial)-banner\\.php$|\\.svg$~i',$path)===1
        ||preg_match('~(?:ai[- ]generated|editorial (?:illustration|composite)|illustrative composite|vector (?:art|graphic)|infographic|logo-only)~i',$description)===1;
}
function ep_photo(string $slug,string $scope): ?array {
    if(!in_array($scope,['articles','opportunities'],true))return null;
    if($scope==='opportunities'&&$slug==='opportunities-directory')return null;
    $context=ep_context_assignments()[$scope][$slug]??null;$selected=null;
    foreach(ep_catalogues()as$directory=>$catalog)foreach($catalog['photos']as$p){
        $direct=in_array($slug,$p[$scope],true);
        if(!$direct&&(!$context||$p['id']!==$context['photo_id']))continue;
        if($selected!==null)throw new RuntimeException('Ambiguous photo assignment: '.$slug);
        if(!preg_match('/^[a-z0-9-]+$/D',$p['id']))return null;
        $path='/assets/images/'.$directory.'/'.$p['id'].'-'.$catalog['revision'];
        if(!is_file(dirname(__DIR__).$path.'.jpg')||!is_file(dirname(__DIR__).$path.'-small.jpg'))return null;
        $selected=['url'=>url($path.'.jpg'),'small_url'=>url($path.'-small.jpg'),'alt'=>$p['alt'],
            'caption'=>$direct?$p['caption']:$context['caption'],'credit'=>$p['credit'],'license'=>$p['license'],'license_url'=>$p['license_url'],'source'=>$p['source'],
            'width'=>1200,'height'=>630,'illustration'=>false,'real_photo'=>true,'article_banner'=>true,'policy'=>'reviewed-photograph'];
    }
    return $selected;
}
function ep_attrs(array $image,string $sizes='100vw'): string {
    return 'src="'.e($image['url']).'" srcset="'.e($image['small_url']).' 640w, '.e($image['url']).' 1200w" sizes="'.e($sizes).'" width="1200" height="630" data-editorial-photo';
}
function ep_credit(array $image): string {
    if(empty($image['real_photo']))return '';
    return '<span class="editorial-photo-credit">Photo: <a href="'.e($image['source']).'" rel="noopener noreferrer">'.e($image['credit']).'</a> · <a href="'.e($image['license_url']).'" rel="noopener noreferrer">'.e($image['license']).'</a> · Resized and fitted without cropping.</span>';
}
