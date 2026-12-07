<?php
declare(strict_types=1);
/** Read-only comparison of the source-owned catalogue with its public mirror.
 * Only fixed routes, bounded responses and status/count evidence. */
require_once __DIR__.'/observe_ubunifu_event_readback.php';
function ubcr_texts(DOMXPath $xpath,DOMNode $node,string $query):array {
    $nodes=$xpath->query($query,$node);if($nodes===false)throw new RuntimeException('Invalid readback selector');
    return array_map(static fn($n)=>trim($n->textContent),iterator_to_array($nodes));
}
function ubcr_card_matches(string $kind,DOMXPath $xpath,DOMNode $card,array $row):bool {
    $links=$xpath->query('.//h3/a',$card);
    if($links===false||$links->length!==1||$links->item(0)->getAttribute('href')!==$row['url']||trim($links->item(0)->textContent)!==($row['title']??$row['name']))return false;
    $cta=$xpath->query('.//a[contains(concat(" ",normalize-space(@class)," ")," desk-text-link ")]',$card);
    if($cta===false||$cta->length!==1||$cta->item(0)->getAttribute('href')!==$row['url'])return false;
    if($kind==='partners'){
        return ubcr_texts($xpath,$card,'.//div[contains(concat(" ",normalize-space(@class)," ")," opportunity-card-copy ")]/p')===[$row['category'],$row['public_role']];
    }
    if($kind==='cohorts'){
        $statuses=['published'=>'Published','registration_closed'=>'Registration closed','completed'=>'Completed'];
        if(ubcr_texts($xpath,$card,'.//span[contains(concat(" ",normalize-space(@class)," ")," opportunity-card-status ")]')!==[$statuses[$row['status']]])return false;
        if(ubcr_texts($xpath,$card,'.//dl[contains(concat(" ",normalize-space(@class)," ")," opportunity-card-dates ")]/div/dd')!==[$row['start_date'],$row['end_date']])return false;
        $detail=implode(' · ',array_filter([$row['location'],$row['sector'],$row['cohort_type']],static fn($v)=>$v!==''));
        $expected=[$detail];if($row['published_capacity']!==null)$expected[]='Published capacity: '.$row['published_capacity'].' (not actual attendance).';
        return ubcr_texts($xpath,$card,'.//div[contains(concat(" ",normalize-space(@class)," ")," opportunity-card-copy ")]/p')===$expected;
    }
    return true;
}
function ubcr_status(array $sources,array $receiver,int $now,?string $expectedRelease=null):array {
    if($expectedRelease!==null&&!preg_match('/\A[a-f0-9]{40}\z/D',$expectedRelease))throw new InvalidArgumentException('Invalid expected release');
    $release=$receiver['headers']['x-waithaka-release']??[];
    $release=is_array($release)&&count($release)===1&&is_string($release[0])&&preg_match('/\A[a-f0-9]{40}\z/D',$release[0])?$release[0]:null;
    $cache=$receiver['headers']['cache-control']??[];
    $noStore=is_array($cache)&&in_array('no-store',array_map('trim',explode(',',strtolower(implode(',',$cache)))),true);
    $http=$receiver['http']??null;$html=$receiver['body']??null;$mime=$receiver['mime']??null;
    $r=['receiver_http'=>is_int($http)&&$http>=100&&$http<=599?$http:null,'observed_release'=>$release,
        'expected_release'=>$expectedRelease,'exact_release_verified'=>$expectedRelease!==null&&$release===$expectedRelease,
        'receiver_no_store'=>$noStore,'receiver_contract_valid'=>false,'all_visible_collections_match'=>false,
        'collections'=>[],'private_worker_receipt_verified'=>false];
    $accepted=[];
    foreach(UBIP_NAMES as $kind=>$label){
        $source=$sources[$kind]??[];$s=ubio_result($kind,$source,$now);$accepted[$kind]=null;
        if($s['status']==='validated_public_snapshot')$accepted[$kind]=ubip_validate($kind,json_decode($source['body'],true,32,JSON_THROW_ON_ERROR),$now)[$kind];
        $r['collections'][$kind]=['source_http'=>$s['http'],'source_status'=>$s['status'],'source_count'=>$s['count'],
            'receiver_state'=>'unverified','receiver_count'=>null,'visible_parity_confirmed'=>false,'status'=>'receiver_unavailable'];
    }
    if(($receiver['transport']??null)!=='ok'||$r['receiver_http']!==200)return $r;
    $blocked=null;
    if(!is_string($html)||$html===''||strlen($html)>1048576||!is_string($mime)||!preg_match('~^text/html(?:;|$)~i',$mime))$blocked='receiver_contract_rejected';
    elseif($release===null||($expectedRelease!==null&&$release!==$expectedRelease)||!$noStore)$blocked='receiver_identity_or_cache_rejected';
    if($blocked!==null){foreach($r['collections'] as &$c)$c['status']=$blocked;unset($c);return $r;}
    $dom=new DOMDocument();
    if(!@$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return $r;
    $xp=new DOMXPath($dom);$roots=$xp->query('//section[@data-ubunifu-public-catalogue]');
    if($roots===false||$roots->length!==1)return $r;
    $root=$roots->item(0);$sections=$xp->query('.//section[@data-ubip-section]',$root);
    if($sections===false||$sections->length!==count(UBIP_NAMES))return $r;
    foreach(UBIP_NAMES as $kind=>$label){
        $nodes=$xp->query('.//section[@data-ubip-section="'.$kind.'"]',$root);
        if($nodes===false||$nodes->length!==1)return $r;
    }
    $r['receiver_contract_valid']=true;
    foreach(UBIP_NAMES as $kind=>$label){
        $c=&$r['collections'][$kind];$section=$xp->query('.//section[@data-ubip-section="'.$kind.'"]',$root)->item(0);
        $cards=$xp->query('.//article[@data-ubip-card]',$section);
        $empty=$xp->query('.//div[contains(concat(" ",normalize-space(@class)," ")," desk-empty ")]/p[normalize-space(.)="No published '.$kind.' returned by the source."]',$section);
        $unavailable=$xp->query('.//div[contains(concat(" ",normalize-space(@class)," ")," desk-empty ")]/p[normalize-space(.)="Source information is temporarily unavailable. Confirm current details with Ubunifu Institute."]',$section);
        $max=$kind==='cohorts'?6:($kind==='partners'?count(UBIP_PARTNERS):count(UBIP_PROGRAMMES));
        $c['status']='receiver_contract_rejected';
        if($cards===false||$empty===false||$unavailable===false||$cards->length>$max){unset($c);continue;}
        if($unavailable->length===1&&$empty->length===0&&$cards->length===0){
            $c['receiver_state']='source_unavailable';$c['status']=$accepted[$kind]===null?'source_unavailable_receiver_suppressed':'receiver_refresh_not_confirmed';unset($c);continue;
        }
        if($unavailable->length!==0||$empty->length>1||($empty->length===1&&$cards->length!==0)||($empty->length===0&&$cards->length===0)){unset($c);continue;}
        $c['receiver_state']=$empty->length===1?'confirmed_empty':'published_records';$c['receiver_count']=$cards->length;
        $c['status']='source_unavailable_comparison_not_possible';
        if($accepted[$kind]===null){unset($c);continue;}
        $expected=array_slice($accepted[$kind],0,$max);
        $c['status']='source_receiver_difference_or_refresh_pending';
        if(count($expected)!==$cards->length){unset($c);continue;}
        $match=true;
        foreach($cards as $i=>$card)if(!ubcr_card_matches($kind,$xp,$card,$expected[$i])){$match=false;break;}
        if($match&&$kind==='cohorts'&&count($accepted[$kind])>6){
            $summary='Showing the six most recent published cohorts of '.count($accepted[$kind]).' returned by Ubunifu Institute.';
            $match=str_contains($section->textContent,$summary);
        }
        if($match){$c['visible_parity_confirmed']=true;$c['status']=$r['exact_release_verified']?'exact_release_public_parity':'current_site_public_parity';}
        unset($c);
    }
    $r['all_visible_collections_match']=count(array_filter($r['collections'],static fn($c)=>$c['visible_parity_confirmed']))===count(UBIP_NAMES);
    return $r;
}
function ubcr_observe(?callable $read=null,?callable $receiver=null,?int $clock=null,?string $expectedRelease=null):array {
    $read??='ubio_read';$receiver??=static fn()=>ubir_fetch_receiver('/ubunifu');$sources=[];
    foreach(UBIP_NAMES as $kind=>$label){try{$sources[$kind]=$read($kind);}catch(Throwable){$sources[$kind]=[];}}
    try{$page=$receiver();}catch(Throwable){$page=[];}
    $now=$clock??time();
    return ['schema'=>'waithaka-ubunifu-catalogue-public-readback/v1','checked_at'=>gmdate('c',$now),
        'result'=>ubcr_status($sources,$page,$now,$expectedRelease),'private_data_retained'=>false,'mutations_performed'=>false];
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    $report=ubcr_observe(null,null,null,getenv('UBUNIFU_PUBLIC_TRIGGERING_RELEASE')?:null);
    $revision=getenv('UBUNIFU_PUBLIC_OBSERVER_REVISION')?:null;
    if($revision!==null&&!preg_match('/\A[a-f0-9]{40}\z/D',$revision))throw new RuntimeException('Invalid observer revision');
    $report['observer_revision']=$revision;$out=getenv('UBUNIFU_CATALOGUE_READBACK_OUT');
    if(!is_string($out)||$out==='')throw new RuntimeException('Readback report destination missing');
    if(!is_dir(dirname($out))&&!mkdir(dirname($out),0700,true))throw new RuntimeException('Could not create report directory');
    $json=json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
    if(file_put_contents($out,$json)===false)throw new RuntimeException('Could not write readback report');
    echo $json;
}
