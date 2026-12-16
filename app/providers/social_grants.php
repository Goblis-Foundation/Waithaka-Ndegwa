<?php
declare(strict_types=1);

/** Owner card only. Summarise saved evidence without reading a token or contacting a provider. */
function publishing_social_grant_card(string $service, ?array $connection, ?array $textAccount = null): ?array {
    $types = [
        'facebook_profile'=>['facebook','profile'],
        'linkedin'=>['linkedin','member'],
        'linkedin_analytics'=>['linkedin','member'],
        'x'=>['x','professional'],
        'x_media'=>['x','professional'],
        'tiktok_read'=>['tiktok','tiktok_profile'],
        'tiktok_business'=>['tiktok_business','tiktok_account'],
    ];
    if (!isset($types[$service])) return null;
    [$provider,$type] = $types[$service];
    $status = $connection['status'] ?? 'disconnected';
    if ($status === 'disconnected') return ['Connect account','Connect and confirm the account to use this feature.'];
    if ($status === 'pending_confirmation') return ['Review account','Review the returned destination before using this grant.'];
    $id = $connection['external_id'] ?? null;
    if ($status !== 'connected' || ($connection['service'] ?? '') !== $service || ($connection['provider'] ?? '') !== $provider
        || !is_string($id) || trim($id) === '' || $id !== ($connection['selected_resource'] ?? null)
        || empty($connection['credentials_encrypted']) || empty($connection['verified_at'])) {
        return ['Reconnect required','Reconnect and confirm the intended personal account.'];
    }
    $resources = publishing_decode($connection['resources_json'] ?? null);
    $found = false;
    foreach ($resources as $row) {
        if (($row['id'] ?? null) === $id && ($row['type'] ?? null) === $type) $found = true;
    }
    if (!$found) return ['Review identity','Reconnect to check the selected account against the returned destinations.'];
    $scopes = publishing_decode($connection['scopes_json'] ?? null);
    if (!array_is_list($scopes) || array_filter($scopes,static fn($s)=>!is_string($s))) $scopes = [];
    $scopeReady = match ($service) {
        'facebook_profile'=>in_array('public_profile',$scopes,true),
        'linkedin_analytics'=>in_array('r_member_postAnalytics',$scopes,true),
        'tiktok_read'=>!array_diff(publishing_tiktok_scopes(),$scopes),
        'tiktok_business'=>!array_diff(publishing_tiktok_business_scopes(),$scopes),
        default=>$scopes && publishing_personal_post_ready($service,$connection),
    };
    if (!$scopeReady) return ['Review permissions','Reconnect to review the permissions required for this feature.'];
    if ($service === 'x_media' && ($textAccount['status'] ?? '') === 'connected'
        && ($textAccount['selected_resource'] ?? null) !== $id) {
        return ['Review X accounts','Confirm the same X account for text and video before approving a video.'];
    }
    if ($service === 'tiktok_business' && !publishing_tiktok_business_connection_ready($connection)) {
        return ['Review video access','Recheck the Accounts API app, account settings and public video eligibility.'];
    }
    return match ($service) {
        'facebook_profile'=>['Identity only','Complete personal posts in Facebook. Page publishing requires a separate Page connection.'],
        'linkedin_analytics','tiktok_read'=>['Read only','This grant covers reports. Publishing requires separate permission.'],
        'x_media'=>['Video permission saved','Review the owned MP4 and approve the destination before delivery.'],
        'tiktok_business'=>['Video permission saved','Public video delivery requires an approved revision, a verified media domain and a live settings check.'],
        default=>['Text permission saved','Review and approve the text or link and the destination before delivery.'],
    };
}

/** An explicit refresh scope must preserve the confirmed X grant. Order is immaterial. */
function publishing_x_refresh_matches(array $connection, array $updated): bool {
    $service = $connection['service'] ?? '';
    if (($connection['provider'] ?? '') !== 'x' || !in_array($service,['x','x_media'],true)
        || !publishing_personal_post_ready($service,$connection)) return false;
    $saved = publishing_decode($connection['scopes_json'] ?? null);
    if (!array_is_list($saved) || array_filter($saved,static fn($s)=>!is_string($s) || $s==='')) return false;
    if (!array_key_exists('scope',$updated)) return true;
    if (!is_string($updated['scope'])) return false;
    $renewed = preg_split('/[ ,]+/',trim($updated['scope']),-1,PREG_SPLIT_NO_EMPTY);
    return $renewed && !array_diff($saved,$renewed) && !array_diff($renewed,$saved);
}
