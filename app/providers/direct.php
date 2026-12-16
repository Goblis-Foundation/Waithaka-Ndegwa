<?php
declare(strict_types=1);

/** Direct adapters intentionally expose only formats implemented end-to-end here.
 * LinkedIn Posts API: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api
 * X: https://docs.x.com/x-api/posts/create-post
 * Instagram: https://developers.facebook.com/documentation/instagram-platform/content-publishing
 * Pages: https://developers.facebook.com/documentation/pages-api/posts
 */
/** Official LinkedIn Posts API (versioned), not legacy /v2/ugcPosts. */
function publishing_linkedin_posts_headers(): array {
 return ['X-Restli-Protocol-Version: 2.0.0','Linkedin-Version: 202608'];
}
function publishing_linkedin_posts_payload(string $member,string $text): array {
 if(!preg_match('/^[a-zA-Z0-9_-]{1,120}$/D',$member))
  throw new InvalidArgumentException('The confirmed LinkedIn member identifier is invalid. Reconnect this account.');
 if(trim($text)===''||mb_strlen($text)>3000)
  throw new InvalidArgumentException('LinkedIn requires reviewed text of 1–3,000 characters.');
 return ['author'=>'urn:li:person:'.$member,
  'commentary'=>$text,
  'visibility'=>'PUBLIC',
  'distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],
  'lifecycleState'=>'PUBLISHED',
  'isReshareDisabledByAuthor'=>false];
}
/** Successful 201 response alone cannot establish the post permalink without x-restli-id. */
function publishing_linkedin_posts_receipt(array $response): array {
 $id=(string)($response['headers']['x-restli-id']??'');
 if(($response['status']??0)!==201||!preg_match('/^urn:li:(?:share|ugcPost):[0-9]{5,25}$/D',$id))
  throw new PublishingRemoteException('LinkedIn did not confirm a valid post ID. Check your personal profile before another attempt.',0,true);
 return ['status'=>'published','remote_id'=>$id,'external_url'=>'https://www.linkedin.com/feed/update/'.rawurlencode($id).'/'];
}

/** The service, selected person and consent must still agree at dispatch. */
function publishing_personal_post_ready(string $service, array $connection): bool {
    $required=match($service){
        'linkedin'=>['w_member_social'],
        'x'=>['tweet.read','tweet.write','users.read'],
        'x_media'=>['tweet.read','tweet.write','users.read','media.write'],
        default=>[],
    };
    $id=$connection['external_id']??null;
    if(!$required||($connection['service']??null)!==$service||($connection['status']??null)!=='connected'
       ||!is_string($id)||$id===''||$id!==($connection['selected_resource']??null))return false;
    $grants=publishing_decode($connection['scopes_json']??null);
    foreach($required as $scope)if(!in_array($scope,$grants,true))return false;
    return true;
}

function publishing_require_text_destination(array $d, array $snapshot, array $connection): void {
    $slug=$d['slug']??'';
    $service=publishing_service_for_channel($slug);
    if(!in_array($slug,['linkedin','x','facebook'],true)||($d['method']??null)!=='direct'
       ||($snapshot['destinations'][$slug]??null)!==$d
       ||($d['service']??null)!==$service||($connection['service']??null)!==$service
       ||empty($connection['id'])||(int)($d['connection_id']??0)!==(int)$connection['id']
       ||($d['connection_external_id']??null)!==($connection['external_id']??null)
       ||($d['resource']??null)!==($connection['selected_resource']??null))
        throw new PublishingRemoteException('The approved text destination changed. Review a new revision before publishing.',422);
    if($slug==='facebook'){
        if(($d['account_type']??'')!=='page')throw new PublishingRemoteException('Direct Facebook publishing requires a confirmed Page.',422);
        publishing_facebook_page_connection($connection,(string)$d['resource']);
    }elseif(!publishing_personal_post_ready($service,$connection)){
        throw new PublishingRemoteException('Reconnect the approved personal account and confirm posting permissions.',401);
    }
}

/** Unexpected results are uncertain mutations. Never replay them automatically. */
function publishing_text_post_receipt(string $slug,string $target,array $response): array {
    $body=$response['data']??[];
    $id=$slug==='x'?($body['data']['id']??null):($body['id']??null);
    $url='';
    if(in_array($response['status']??0,[200,201],true)&&is_string($id)&&empty($body['error'])&&empty($body['errors'])){
        if($slug==='x'&&preg_match('/^[0-9]{1,40}$/D',$id)){
            $url='https://x.com/i/web/status/'.$id;
        }elseif($slug==='facebook'&&preg_match('/^[0-9]+$/D',$target)){
            if(preg_match('/^([0-9]+)_[0-9]+$/D',$id,$parts)&&$parts[1]===$target)$url='https://www.facebook.com/'.$id;
            elseif(preg_match('/^[0-9]+$/D',$id))$url='https://www.facebook.com/'.$target.'/posts/'.$id;
        }
    }
    if($url===''||!publishing_job_url_valid($url,$slug))
        throw new PublishingRemoteException('The provider did not confirm a valid post for the approved destination. Check the account before retrying.',0,true);
    return ['status'=>'published','remote_id'=>$id,'external_url'=>$url];
}

function publishing_direct_deliver(array $job, array $snapshot, array $connection): array {
    $destination = publishing_decode($job['destination_json']);
    if(in_array($destination['slug']??'',['threads','telegram','discord'],true))return publishing_community_deliver($job,$snapshot,$connection);
    if ($destination['slug'] === 'youtube') return publishing_youtube_deliver($job,$snapshot,$connection);
    if ($destination['slug'] === 'tiktok') return publishing_tiktok_business_deliver($job,$snapshot,$connection);
    if ($destination['slug'] === 'instagram') return publishing_instagram_native_deliver($job,$snapshot,$connection);
    $variant = $snapshot['variants'][$destination['slug']];
    if(in_array($destination['slug'],['facebook','x'],true)&&(!empty($variant['media_url'])||!empty($variant['media_asset_id'])))return publishing_social_video_deliver($job,$snapshot,$connection);
    publishing_require_text_destination($destination,$snapshot,$connection);
    $headers = publishing_bearer(publishing_access_token($connection));
    $target = (string)$destination['resource'];
    if ($destination['slug'] === 'x') {
        $response = publishing_http('POST','https://api.x.com/2/tweets',$headers,(['text'=>$variant['text']]+(!empty($variant['platform_options']['location_id'])?['geo'=>['place_id'=>$variant['platform_options']['location_id']]]:[])),false,true);
        return publishing_text_post_receipt('x',$target,$response);
    }
    if ($destination['slug'] === 'linkedin') {
        $headers=array_merge($headers,publishing_linkedin_posts_headers());
        $response=publishing_http('POST','https://api.linkedin.com/rest/posts',$headers,
            publishing_linkedin_posts_payload($target,$variant['text']),false,true);
        return publishing_linkedin_posts_receipt($response);
    }
    if ($destination['slug'] === 'facebook') {
        $response = publishing_http('POST','https://graph.facebook.com/'.publishing_meta_version().'/'.rawurlencode($target).'/feed',$headers,(['message'=>$variant['text']]+(!empty($variant['platform_options']['location_id'])?['place'=>$variant['platform_options']['location_id']]:[])),true,true);
        return publishing_text_post_receipt('facebook',$target,$response);
    }
    throw new RuntimeException('Choose Buffer or assisted publishing for this channel.');
}

function publishing_direct_check(array $job, array $connection): array {
    $destination=publishing_decode($job['destination_json']);
    return match($destination['slug']??'') {
        'youtube'=>publishing_youtube_check($job,$connection),
        'tiktok'=>publishing_tiktok_business_check($job,$connection),
        'instagram'=>publishing_instagram_check($job,$connection),
        'facebook','x'=>publishing_social_video_check($job,$connection),
        'threads','discord'=>publishing_community_check($job,$connection),
        default=>throw new PublishingRemoteException('This direct delivery has no pending provider status to check. Review its existing remote post.',422),
    };
}

function publishing_instagram_check(array $job, array $connection): array {
    if(publishing_instagram_native_state($job))return publishing_instagram_native_check($job,$connection);
    return publishing_instagram_legacy_check($job,$connection);
}

/** Preserve existing approved JPEG container receipts; never recreate legacy containers. */
function publishing_instagram_legacy_check(array $job, array $connection): array {
    $state = publishing_decode($job['provider_state_json']);
    if (empty($state['container_id']) || ($state['phase'] ?? '') !== 'container_ready') throw new PublishingRemoteException('Review the Instagram post before another publish attempt.',0,true);
    $headers = publishing_bearer(publishing_access_token($connection));
    $base = 'https://graph.instagram.com/'.publishing_meta_version();
    if((int)($state['checks']??0)>=5)return ['status'=>'failed','provider_state_json'=>publishing_json($state),'next_check_at'=>null,'last_error'=>'The legacy Instagram container needs review after five checks. No replacement was created.'];
    $state['checks']=(int)($state['checks']??0)+1;
    publishing_job_update((int)$job['id'],['provider_state_json'=>publishing_json($state)]);
    $status = publishing_http('GET',$base.'/'.rawurlencode($state['container_id']).'?fields=status_code',$headers)['data']['status_code'] ?? '';
    if($status==='PUBLISHED')return ['status'=>'ambiguous','provider_state_json'=>publishing_json($state),'next_check_at'=>null,'last_error'=>'Instagram reports this legacy container already published. Check the profile; no publish request was repeated.'];
    if (in_array($status,['ERROR','EXPIRED'],true)) return ['status'=>'failed','last_error'=>'Instagram could not prepare the image. Check its format and public availability.'];
    if ($status !== 'FINISHED') return ['status'=>'delivered','provider_state_json'=>publishing_json($state),'next_check_at'=>gmdate('Y-m-d H:i:s',time()+60)];
    $destination = publishing_decode($job['destination_json']);
    $state['phase'] = 'publish_attempted';
    publishing_job_update((int)$job['id'],['status'=>'processing','locked_at'=>gmdate('Y-m-d H:i:s'),'provider_state_json'=>publishing_json($state)]);
    $result = publishing_http('POST',$base.'/'.rawurlencode($destination['resource']).'/media_publish',$headers,['creation_id'=>$state['container_id']],true,true)['data'];
    $id = (string)($result['id'] ?? '');
    if ($id === '') throw new PublishingRemoteException('Instagram did not confirm the published media ID. Check your profile.',0,true);
    $url = '';
    try { $url = (string)(publishing_http('GET',$base.'/'.rawurlencode($id).'?fields=permalink',$headers)['data']['permalink'] ?? ''); } catch (Throwable $e) { /* Publication ID is already confirmed. A later read error must not cause a duplicate. */ }
    return ['status'=>'published','remote_id'=>$id,'external_url'=>$url,'provider_state_json'=>publishing_json(['container_id'=>$state['container_id'],'phase'=>'published'])];
}
