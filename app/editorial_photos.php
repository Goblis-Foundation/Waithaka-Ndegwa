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
        'editorial-photos-north-america'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-north-america-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-maritime'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-maritime-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-asia-egypt'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-asia-egypt-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-berkeley'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-berkeley-20261206.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-sector'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-sector-20261207.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-uwc'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-uwc-20261207.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-campus'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-campus-20261207.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-policy'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-policy-20261207.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-journalism-innovation'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-journalism-innovation-20261208.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-malawi-sorghum'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-malawi-sorghum-20261208.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-nairobi-city-context'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-nairobi-city-context-20261209.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-limassol'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-limassol-20261209.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-frontline'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-frontline-20261209.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-saspol'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-saspol-20261209.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-usip-youth'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-usip-youth-20261209.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-au-ecosocc'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-au-ecosocc-20261209.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-final-context'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-final-context-20261210.json'),true,64,JSON_THROW_ON_ERROR),
        'editorial-photos-delivery-article'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-delivery-article-20261210.json'),true,64,JSON_THROW_ON_ERROR),
    ];
}
/** Explicit contextual assignments retain the original immutable assets and source rights. */
function ep_context_assignments(): array {
    static $assignments=null;
    if($assignments!==null)return $assignments;
    $assignments=[];
    $sources=[
        ['editorial-photo-context-assignments-20261206.json','20261206-context-v1'],
        ['editorial-photo-context-assignments-20261209b.json','20261209-context-v1'],
        ['editorial-photo-context-assignments-20261210.json','20261210-context-v1'],
        ['editorial-photo-delivery-article-assignment-20261210.json','20261210-delivery-article-context-v1'],
        ['editorial-photo-humboldt-context-20261210.json','20261210-humboldt-context-v1'],
    ];
    foreach($sources as[$filename,$revision]){
        $data=json_decode((string)file_get_contents(__DIR__.'/content/'.$filename),true,32,JSON_THROW_ON_ERROR);
        if(($data['revision']??'')!==$revision)throw new RuntimeException('Unexpected contextual photo revision');
        foreach($data['assignments']as$row){
            $scope=$row['scope']??'';$slug=$row['slug']??'';$id=$row['photo_id']??'';$caption=$row['caption']??'';
            if(!in_array($scope,['articles','opportunities'],true)||!is_string($slug)||!preg_match('/^[a-z0-9-]+$/D',$slug)||!is_string($id)||!preg_match('/^[a-z0-9-]+$/D',$id)||$slug==='opportunities-directory'||isset($assignments[$scope][$slug])||!is_string($caption)||trim($caption)==='')throw new RuntimeException('Invalid contextual photo assignment');
            $assignments[$scope][$slug]=$row;
        }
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
        $selected=['photo_id'=>$p['id'],'url'=>url($path.'.jpg'),'small_url'=>url($path.'-small.jpg'),'alt'=>$p['alt'],
            'caption'=>$direct?$p['caption']:$context['caption'],'credit'=>$p['credit'],'license'=>$p['license'],'license_url'=>$p['license_url'],'source'=>$p['source'],
            'width'=>1200,'height'=>630,'illustration'=>false,'real_photo'=>true,'article_banner'=>true,'policy'=>'reviewed-photograph'];
    }
    return $selected;
}
function ep_attrs(array $image,string $sizes='100vw'): string {
    $id=$image['photo_id']??'';
    if(!is_string($id)||!preg_match('/^[a-z0-9-]+$/D',$id))throw new RuntimeException('Missing reviewed photographic credit identity.');
    return 'src="'.e($image['url']).'" srcset="'.e($image['small_url']).' 640w, '.e($image['url']).' 1200w" sizes="'.e($sizes).'" width="1200" height="630" data-editorial-photo data-editorial-photo-id="'.e($id).'"';
}
/** Public editorial pages stay uncluttered; detailed attribution is one local click away. */
function ep_credit(array $image): string {
    if(empty($image['real_photo']))return '';
    $id=$image['photo_id']??'';
    if(!is_string($id)||!preg_match('/^[a-z0-9-]+$/D',$id))throw new RuntimeException('Missing reviewed photographic credit identity.');
    return '<span class="editorial-photo-credit"><a href="'.e(url('/photo-credits#photo-'.$id)).'" aria-label="'.e('Photo credit: '.$image['alt']).'">Photo credit</a></span>';
}
/** Only fixed, published photo catalogue metadata; never private submissions or permissions notes. */
function ep_credit_entries(): array {
    $entries=[];
    foreach(ep_catalogues()as$directory=>$catalog)foreach($catalog['photos']as$p){
        $id=$p['id'];
        if(!is_string($id)||!preg_match('/^[a-z0-9-]+$/D',$id)||isset($entries[$id]))throw new RuntimeException('Invalid photo credit identity.');
        if(!array_filter($p['articles'])&&!array_filter(array_diff($p['opportunities'],['opportunities-directory']))) {
            $assigned=false;
            foreach(ep_context_assignments()as$rows)foreach($rows as$row)if($row['photo_id']===$id)$assigned=true;
            if(!$assigned)continue;
        }
        foreach(['file','credit','license','source','license_url']as$key)if(!is_string($p[$key]??null)||trim($p[$key])==='')throw new RuntimeException('Incomplete photographic attribution.');
        foreach(['source','license_url']as$key)if(parse_url($p[$key],PHP_URL_SCHEME)!=='https'||!parse_url($p[$key],PHP_URL_HOST))throw new RuntimeException('Invalid photographic attribution URL.');
        $p['thumbnail']=url('/assets/images/'.$directory.'/'.$id.'-'.$catalog['revision'].'-small.jpg');
        $entries[$id]=$p;
    }
    return $entries;
}
function ep_credit_page(): string {
    $html='<p>Third-party photographs used on this website retain their original attribution and reuse terms. They are resized and fitted without cropping. Their use does not imply endorsement by the photographer or organisation shown. The original source provides any additional attribution notices and reuse information.</p>';
    foreach(ep_credit_entries()as$id=>$p){
        $title=preg_replace('/\\.(?:jpe?g|png|webp)$/i','',$p['file']);
        $html.='<section id="photo-'.e($id).'" class="photo-credit-entry"><h2>'.e($title).'</h2><img src="'.e($p['thumbnail']).'" alt="'.e($p['alt']).'" width="320" height="168" loading="lazy" decoding="async"><p>Photographer / source: '.e($p['credit']).'. <a href="'.e($p['source']).'" rel="noopener noreferrer">Original photograph</a> · <a href="'.e($p['license_url']).'" rel="noopener noreferrer">'.e($p['license']).'</a>.</p><p>Resized and fitted without cropping. '.e($p['caption']).'</p></section>';
    }
    return $html;
}
