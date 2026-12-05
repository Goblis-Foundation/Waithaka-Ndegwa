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
        'editorial-photos-aurora-each'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-aurora-each-20261205.json'),true,64,JSON_THROW_ON_ERROR)
    ];
}
function ep_photo(string $slug,string $scope): ?array {
    if(!in_array($scope,['articles','opportunities'],true))return null;
    foreach(ep_catalogues()as$directory=>$catalog)foreach($catalog['photos']as$p){
        // Retire the historical campus assignment without rewriting immutable photo provenance.
        $directoryHero=$scope==='opportunities'&&$slug==='opportunities-directory';
        if($directoryHero?$p['id']!=='climate-learning':!in_array($slug,$p[$scope],true))continue;
        if(!preg_match('/^[a-z0-9-]+$/D',$p['id']))return null;
        $path='/assets/images/'.$directory.'/'.$p['id'].'-'.$catalog['revision'];
        // Development fixtures can run without the optional compiled asset bundle.
        // The immutable release builder requires every reviewed file.
        if(!is_file(dirname(__DIR__).$path.'.jpg')||!is_file(dirname(__DIR__).$path.'-small.jpg'))return null;
        return ['url'=>url($path.'.jpg'),'small_url'=>url($path.'-small.jpg'),'alt'=>$p['alt'],
            'caption'=>$directoryHero?'Practical learning in Kenya, Kisumu, 2013. A contextual photograph; no programme, provider or award affiliation is implied.':$p['caption'],'credit'=>$p['credit'],'license'=>$p['license'],'license_url'=>$p['license_url'],'source'=>$p['source'],
            'width'=>1200,'height'=>630,'illustration'=>false,'real_photo'=>true,'article_banner'=>true,'policy'=>'reviewed-photograph'];
    }
    return null;
}
function ep_attrs(array $image,string $sizes='100vw'): string {
    return 'src="'.e($image['url']).'" srcset="'.e($image['small_url']).' 640w, '.e($image['url']).' 1200w" sizes="'.e($sizes).'" width="1200" height="630" data-editorial-photo';
}
function ep_credit(array $image): string {
    if(empty($image['real_photo']))return '';
    return '<span class="editorial-photo-credit">Photo: <a href="'.e($image['source']).'" rel="noopener noreferrer">'.e($image['credit']).'</a> · <a href="'.e($image['license_url']).'" rel="noopener noreferrer">'.e($image['license']).'</a> · Resized and fitted without cropping.</span>';
}
