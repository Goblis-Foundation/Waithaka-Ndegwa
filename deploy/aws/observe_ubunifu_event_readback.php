<?php
declare(strict_types=1);
/** Read-only public event source/receiver parity. No application bootstrap, authentication,
 * raw payload retention, private worker state, or external destination traversal. */
require_once __DIR__.'/observe_ubunifu_public_feeds.php';
const UBI_EVENT_READBACK_URL='https://www.waithakandegwa.com/events';
const UBI_CATALOGUE_READBACK_URL='https://www.waithakandegwa.com/ubunifu';
function ubir_fetch_receiver(string $route='/events'):array {
    $url=match($route){'/events'=>UBI_EVENT_READBACK_URL,'/ubunifu'=>UBI_CATALOGUE_READBACK_URL,default=>throw new InvalidArgumentException('Unknown fixed receiving route')};
    $body='';$oversize=false;$headers=[];$ch=curl_init($url);
    if($ch===false)return ['transport'=>'unavailable','http'=>null,'mime'=>'','body'=>'','headers'=>[]];
    curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>['Accept: text/html','Cache-Control: no-cache'],CURLOPT_USERAGENT=>'Waithaka-Public-Event-Readback/1.0',
        CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$headers):int{
            if(str_starts_with($line,'HTTP/'))$headers=[];
            elseif(str_contains($line,':')){
                [$name,$value]=explode(':',$line,2);$name=strtolower(trim($name));
                if(in_array($name,['cache-control','x-waithaka-release'],true)){
                    if(count($headers[$name]??[])<3)$headers[$name][]=substr(trim($value),0,512);
                }
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION=>static function($ch,string $part)use(&$body,&$oversize):int{
            if(strlen($body)+strlen($part)>1048576){$oversize=true;return 0;}
            $body.=$part;return strlen($part);
        }]);
    try{
        $ok=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        return ['transport'=>$oversize?'oversize':($ok===false?'unavailable':'ok'),
            'http'=>$http>=100&&$http<=599?$http:null,'mime'=>(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE),
            'body'=>$ok===false?'':$body,'headers'=>$headers];
    }finally{curl_close($ch);}
}
function ubir_status(array $source,array $receiver,int $now,?string $expectedRelease=null):array {
    if($expectedRelease!==null&&!preg_match('/\A[a-f0-9]{40}\z/D',$expectedRelease))throw new InvalidArgumentException('Invalid expected release');
    $src=ubio_result('events',$source,$now);
    $http=$receiver['http']??null;
    $release=$receiver['headers']['x-waithaka-release']??[];
    $release=is_array($release)&&count($release)===1&&is_string($release[0])&&preg_match('/\A[a-f0-9]{40}\z/D',$release[0])?$release[0]:null;
    $cache=$receiver['headers']['cache-control']??[];
    $directives=is_array($cache)?strtolower(implode(',',$cache)):'';
    $noStore=in_array('no-store',array_map('trim',explode(',',$directives)),true);
    $r=['source_http'=>$src['http'],'source_status'=>$src['status'],'source_current_count'=>null,
        'receiver_http'=>is_int($http)&&$http>=100&&$http<=599?$http:null,'receiver_state'=>'unavailable',
        'receiver_first_page_count'=>null,'receiver_page_count'=>null,'observed_release'=>$release,'expected_release'=>$expectedRelease,
        'exact_release_verified'=>$expectedRelease!==null&&$release===$expectedRelease,
        'receiver_no_store'=>$noStore,'first_page_parity_confirmed'=>false,
        'status'=>'receiver_unavailable','private_worker_receipt_verified'=>false];
    $current=null;
    if($src['status']==='validated_public_snapshot'){
        $accepted=ubie_validate(json_decode($source['body'],true,32,JSON_THROW_ON_ERROR),$now);
        $current=array_values(array_filter($accepted['events'],static fn($row)=>ubie_current_event($row,$now)));
        $r['source_current_count']=count($current);
    }
    if(($receiver['transport']??null)!=='ok'||$r['receiver_http']!==200)return $r;
    $html=$receiver['body']??null;$mime=$receiver['mime']??null;
    if(!is_string($html)||$html===''||strlen($html)>1048576||!is_string($mime)||!preg_match('~^text/html(?:;|$)~i',$mime))return array_replace($r,['status'=>'receiver_contract_rejected']);
    if($release===null||($expectedRelease!==null&&$release!==$expectedRelease)||!$noStore)return array_replace($r,['status'=>'receiver_identity_or_cache_rejected']);
    $dom=new DOMDocument();
    if(!@$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return array_replace($r,['status'=>'receiver_contract_rejected']);
    $xpath=new DOMXPath($dom);$sections=$xpath->query('//section[@data-ubunifu-events]');
    if($sections===false||$sections->length!==1)return array_replace($r,['status'=>'receiver_contract_rejected']);
    $section=$sections->item(0);
    $cards=$xpath->query('.//article[@data-ubunifu-event-card]',$section);
    $empty=$xpath->query('.//h2[normalize-space(.)="No current published events."]',$section);
    $unavailable=$xpath->query('.//h2[normalize-space(.)="Event information is temporarily unavailable."]',$section);
    $paging=$xpath->query('.//nav[@aria-label="Event pages"]/a',$section);
    if($cards===false||$empty===false||$unavailable===false||$paging===false||$cards->length>18||$paging->length>28)return array_replace($r,['status'=>'receiver_contract_rejected']);
    if($unavailable->length===1&&$empty->length===0&&$cards->length===0&&$paging->length===0){
        return array_replace($r,['receiver_state'=>'source_unavailable','status'=>$current===null?'source_unavailable_receiver_suppressed':'receiver_refresh_not_confirmed']);
    }
    if($unavailable->length!==0||$empty->length>1||($empty->length===1&&($cards->length!==0||$paging->length!==0))||($empty->length===0&&$cards->length===0))return array_replace($r,['status'=>'receiver_contract_rejected']);
    $r['receiver_state']=$empty->length===1?'confirmed_empty':'published_events';
    $r['receiver_first_page_count']=$cards->length;$r['receiver_page_count']=max(1,$paging->length);
    $r['status']='source_unavailable_comparison_not_possible';
    if($current===null)return $r;
    $expectedCards=array_slice($current,0,18);
    $r['status']='source_receiver_difference_or_refresh_pending';
    if(count($expectedCards)!==$cards->length||max(1,(int)ceil(count($current)/18))!==$r['receiver_page_count'])return $r;
    foreach($cards as$i=>$card){
        $links=$xpath->query('.//h2/a',$card);
        if($links===false||$links->length!==1)return array_replace($r,['status'=>'receiver_contract_rejected']);
        $link=$links->item(0);
        if($link->getAttribute('href')!==$expectedCards[$i]['url']||trim($link->textContent)!==$expectedCards[$i]['title'])return $r;
    }
    $r['first_page_parity_confirmed']=true;
    $r['status']=$r['exact_release_verified']?'exact_release_public_parity':'current_site_public_parity';
    return $r;
}
function ubir_observe(?callable $source=null,?callable $receiver=null,?int $clock=null,?string $expectedRelease=null):array {
    $source??=static fn()=>ubio_read('events');$receiver??='ubir_fetch_receiver';
    try{$s=$source();}catch(Throwable){$s=['transport'=>'unavailable','http'=>null];}
    try{$r=$receiver();}catch(Throwable){$r=['transport'=>'unavailable','http'=>null];}
    $now=$clock??time();
    return ['schema'=>'waithaka-ubunifu-event-public-readback/v1','checked_at'=>gmdate('c',$now),
        'result'=>ubir_status($s,$r,$now,$expectedRelease),'private_data_retained'=>false,'mutations_performed'=>false];
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    $report=ubir_observe(null,null,null,getenv('UBUNIFU_PUBLIC_TRIGGERING_RELEASE')?:null);
    $revision=getenv('UBUNIFU_PUBLIC_OBSERVER_REVISION')?:null;
    if($revision!==null&&!preg_match('/\A[a-f0-9]{40}\z/D',$revision))throw new RuntimeException('Invalid observer revision');
    $report['observer_revision']=$revision;
    $out=getenv('UBUNIFU_EVENT_READBACK_OUT');
    if(!is_string($out)||$out==='')throw new RuntimeException('Readback report destination missing');
    if(!is_dir(dirname($out))&&!mkdir(dirname($out),0700,true))throw new RuntimeException('Could not create report directory');
    $json=json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
    if(file_put_contents($out,$json)===false)throw new RuntimeException('Could not write readback report');
    echo $json;
    // Observations can report a pending refresh without failing the observer's own tests.
    // Never describe first-page public parity as a private worker receipt.
}
