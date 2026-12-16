<?php
declare(strict_types=1);

// Synthetic records only. No provider, database or saved credentials are needed.
require_once __DIR__.'/../app/publishing.php';

function grant_assert(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function grant_fixture(string $service,string $provider,string $type,array $scopes): array {
    return [
        'service'=>$service,'provider'=>$provider,'status'=>'connected',
        'external_id'=>'fixture-subject','selected_resource'=>'fixture-subject',
        'resources_json'=>publishing_json([['id'=>'fixture-subject','type'=>$type]]),
        'scopes_json'=>publishing_json($scopes),'credentials_encrypted'=>'fixture-marker',
        'verified_at'=>'2026-01-01 00:00:00',
    ];
}
function grant_label(array $record, ?array $text = null): string {
    $card = publishing_social_grant_card($record['service'],$record,$text);
    grant_assert($card !== null && !str_contains(publishing_json($card),'fixture-'),'Card must not echo identifiers or stored material');
    return $card[0];
}
$profile = grant_fixture('facebook_profile','facebook','profile',['public_profile']);
$analytics = grant_fixture('linkedin_analytics','linkedin','member',['r_member_postAnalytics']);
$member = grant_fixture('linkedin','linkedin','member',['w_member_social']);
$read = grant_fixture('tiktok_read','tiktok','tiktok_profile',publishing_tiktok_scopes());
$video = grant_fixture('tiktok_business','tiktok_business','tiktok_account',publishing_tiktok_business_scopes());
$text = grant_fixture('x','x','professional',['users.read','tweet.read','tweet.write']);
$media = grant_fixture('x_media','x','professional',['users.read','tweet.read','tweet.write','media.write']);
grant_assert(grant_label($profile)==='Identity only','Profile login gives no Page rights');
grant_assert(grant_label($analytics)==='Read only' && grant_label($read)==='Read only','Reports are distinct from publishing grants');
grant_assert(grant_label($member)==='Text permission saved','Member posting grant');
grant_assert(grant_label(array_replace($member,['scopes_json'=>$analytics['scopes_json']]))==='Review permissions','Analytics cannot replace posting');
grant_assert(grant_label($video)==='Review video access','No public video claim without TikTok settings');
$video['metadata_json'] = publishing_json([
    'accounts_api'=>true,'app_id'=>'fixture-app','settings'=>[
        'privacy_level_options'=>['PUBLIC_TO_EVERYONE'],'max_video_post_duration_sec'=>60,
        'comment_disabled'=>false,'duet_disabled'=>false,'stitch_disabled'=>false,
    ],
]);
grant_assert(grant_label($video)==='Video permission saved','Confirmed Accounts API settings');
grant_assert(grant_label($media,$text)==='Video permission saved','X video consent saved');
grant_assert(grant_label($media,array_replace($text,['selected_resource'=>'other']))==='Review X accounts','Different X destinations need review');
grant_assert(grant_label(array_replace($media,['scopes_json'=>$text['scopes_json']]))==='Review permissions','X text cannot substitute for media consent');
foreach ([$profile,$member,$analytics,$read,$video,$text,$media] as $record) {
    foreach (['pending_confirmation'=>'Review account','disconnected'=>'Connect account','reconnect'=>'Reconnect required'] as $state=>$label) {
        grant_assert(grant_label(array_replace($record,['status'=>$state]))===$label,'Stale account is not current evidence');
    }
    foreach (['provider'=>'other','selected_resource'=>'other','verified_at'=>null,'credentials_encrypted'=>''] as $key=>$value) {
        grant_assert(grant_label(array_replace($record,[$key=>$value]))==='Reconnect required','Unconfirmed identity must be reviewed');
    }
    grant_assert(grant_label(array_replace($record,['resources_json'=>'[]']))==='Review identity','Returned resource must match');
    grant_assert(grant_label(array_replace($record,['scopes_json'=>'[{}]']))==='Review permissions','Invalid scopes require review');
}
grant_assert(publishing_social_grant_card('google_calendar',null)===null,'Unrelated cards stay unchanged');
grant_assert(publishing_x_refresh_matches($text,[]),'Omitted scope preserves the existing grant');
grant_assert(publishing_x_refresh_matches($media,['scope'=>'media.write tweet.read tweet.write users.read']),'Unchanged X scopes may be reordered');
foreach ([null,[],false,'','users.read tweet.read','users.read tweet.read tweet.write media.write'] as $scope) {
    grant_assert(!publishing_x_refresh_matches($text,['scope'=>$scope]),'Reject malformed or changed renewal permissions');
}
grant_assert(!publishing_x_refresh_matches($media,['scope'=>'users.read tweet.read tweet.write']),'Reject a lost media grant');
grant_assert(!publishing_x_refresh_matches(array_replace($text,['status'=>'disconnected']),[]),'Disconnect supersedes renewal');
grant_assert(!publishing_x_refresh_matches($member,[]),'Renewal checks apply only to X');
// Render the owner card with local view helpers and no configured provider.
function e(string $value): string {return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function url(string $path=''): string {return 'https://example.invalid'.$path;}
function app_config(?string $key=null,mixed $fallback=null): mixed {return $fallback;}
function setting(string $key,mixed $fallback='',bool $fresh=false): mixed {return $fallback;}
function csrf_field(): string {return '';}
function grant_markup(array $connection): string {
    $service = $connection['service'];
    $status = $connection['status'];
    $definition = publishing_services()[$service];
    $connections = [$service=>$connection];
    $connection['display_name'] = 'fixture-display';
    $resources = publishing_decode($connection['resources_json']);
    $metadata = [];
    ob_start();
    include __DIR__.'/../views/write/integration_provider.php';
    return (string)ob_get_clean();
}
foreach (['disconnected','reconnect'] as $status) {
    $markup = grant_markup(array_replace($text,['status'=>$status]));
    grant_assert(!str_contains($markup,'fixture-') && !str_contains($markup,'Last verified'),'Retired account evidence stays off the card');
}
$markup = grant_markup($text);
grant_assert(str_contains($markup,'Text permission saved') && str_contains($markup,'fixture-display') && !str_contains($markup,'fixture-marker'),'Active card displays identity and format without secrets');
echo "Personal social grant review tests passed.\n";
