<?php
declare(strict_types=1);
require_once __DIR__.'/../owner_identity_aliases.php';

require_once __DIR__.'/../meetings.php';
require_once __DIR__.'/tiktok.php';
require_once __DIR__.'/instagram_engagement.php';
require_once __DIR__.'/tiktok_business.php';
require_once __DIR__.'/social_grants.php';

/** Official endpoint references, checked 2026-10-21:
 * https://developers.google.com/identity/protocols/oauth2/web-server
 * https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2
 * https://docs.x.com/fundamentals/authentication/oauth-2-0/user-access-token
 * https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/business-login
 * https://developers.facebook.com/documentation/pages-api/getting-started
 * https://developers.facebook.com/documentation/facebook-login/guides/access-tokens/get-long-lived
 */
function publishing_services(): array {
    $identity = ['openid', 'profile', 'email'];
    return mart_services()+[
        'meetings_zoom'=>['name'=>'Zoom meetings','provider'=>'zoom','scopes'=>['user:read:user','meeting:read:list_meetings'],'description'=>'Read scheduled meetings for your own Zoom account.'],
        'meetings_microsoft'=>['name'=>'Teams & Outlook calendar','provider'=>'microsoft','scopes'=>['User.Read','Calendars.Read','offline_access'],'description'=>'Read your Outlook calendar and Teams links for your personal, work or school account.'],
        'meetings_webex'=>['name'=>'Webex meetings','provider'=>'webex','scopes'=>['spark:people_read','meeting:schedules_read'],'description'=>'Read scheduled meetings for your own Webex account.'],
        'google_search_console' => ['name'=>'Google Search Console', 'provider'=>'google', 'scopes'=>array_merge($identity,['https://www.googleapis.com/auth/webmasters.readonly']), 'description'=>'Read search performance for a site you select. This does not verify ownership or submit URLs.'],
        'google_analytics' => ['name'=>'Google Analytics', 'provider'=>'google', 'scopes'=>array_merge($identity,['https://www.googleapis.com/auth/analytics.readonly']), 'description'=>'Read an existing GA4 property. Adding the site measurement tag is a separate setting.'],
        'google_youtube_read' => ['name'=>'YouTube read access', 'provider'=>'google', 'scopes'=>array_merge($identity,['https://www.googleapis.com/auth/youtube.readonly']), 'description'=>'Read your selected channel and video information. No publishing permission.'],
        'google_youtube_manage' => ['name'=>'YouTube channel management', 'provider'=>'google', 'scopes'=>array_merge($identity,['https://www.googleapis.com/auth/youtube.force-ssl']), 'description'=>'Separate grant to manage selected captions, thumbnails, playlists and comments on your confirmed channel. Every change needs its own preview, review and apply action. No automatic posting or author bans.'],
        'google_youtube_upload' => ['name'=>'YouTube upload access', 'provider'=>'google', 'scopes'=>array_merge($identity,['https://www.googleapis.com/auth/youtube.readonly','https://www.googleapis.com/auth/youtube.upload']), 'description'=>'Separate upload grant for resumable video delivery from your media library. Confirm the channel, choose Direct API, and approve visibility, audience and altered-content disclosure for each video. Upload completion and YouTube processing are tracked separately.'],
        'google_youtube_analytics' => ['name'=>'YouTube Analytics','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/youtube.readonly','https://www.googleapis.com/auth/yt-analytics.readonly']),'description'=>'Read watch time, daily performance and country trends for your confirmed personal channel. No monetary reports or publishing grant.'],
        'google_calendar' => ['name'=>'Google Calendar accounts','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/calendar.calendarlist.readonly','https://www.googleapis.com/auth/calendar.events.readonly']),'description'=>'Connect multiple accounts in Google workspace, then select the calendars to combine privately. Read access only; no invitations or event changes.'],
        'google_booking_mail'=>['name'=>'Booking sender mailboxes','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/gmail.send']),'description'=>'Connect each booking sender independently. Send-only Gmail access; no inbox reading. Confirm its identity in Booking email identities before using a mailbox-specific booking link.'],
        'google_gmail_read'=>['name'=>'Gmail inbox read','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/gmail.readonly']),'description'=>'Read this confirmed mailbox on explicit request. No automatic inbox replication, marking as read, deletion or sending.'],
        'google_gmail_draft'=>['name'=>'Gmail private drafts','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/gmail.compose']),'description'=>'Create branded drafts in the confirmed mailbox for your review. Google grants compose and sending rights; this website only creates drafts and has no Gmail send endpoint.'],
        'google_booking'=>['name'=>'Website booking calendar','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/calendar.calendarlist.readonly','https://www.googleapis.com/auth/calendar.freebusy','https://www.googleapis.com/auth/calendar.events.owned']),'description'=>'Create, reschedule and cancel website appointments in one owned calendar you confirm. Sends invitations to booking attendees and creates Google Meet links. Google grants event access to calendars you own; this website restricts writes to the one confirmed destination. Separate from existing read-only connections.'],
        'google_drive' => ['name'=>'Google Drive selected files','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/drive.file']),'description'=>'Use Google Picker to select a Google Doc and import its plain text as a private draft. Import selected documents or explicitly review creation of new private Docs and Sheets in My Drive. Existing documents are not overwritten.'],
        'google_meet_host' => ['name'=>'Google Meet host policy','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/meetings.space.settings']),'description'=>'Separate settings grant for selected, allowlisted inactive meeting spaces. Review and explicitly apply one restriction at a time. No recording, invitations, participant removal, meeting termination or mail actions.'],
        'google_meet' => ['name'=>'Google Meet artifacts','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/meetings.space.readonly']),'description'=>'Read existing meeting artifacts for your confirmed account. Explicitly select a transcript to retain privately. No recording activation, meeting changes, broad Drive access or automatic publication.'],
        'google_tasks' => ['name'=>'Google Tasks selected list','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/tasks']),'description'=>'Separate Tasks permission. Google grants management of your tasks; this website creates only individually reviewed tasks in the single list you confirm. No automatic two-way sync or deletion.'],
        'google_postmaster' => ['name'=>'Google Postmaster Tools','provider'=>'google','scopes'=>array_merge($identity,['https://www.googleapis.com/auth/postmaster.readonly']),'description'=>'Read mail reputation and delivery statistics for a verified sender domain. Low-volume domains may have no report.'],
        'instagram' => ['name'=>'Instagram professional', 'provider'=>'instagram', 'scopes'=>['instagram_business_basic','instagram_business_content_publish'], 'description'=>'Instagram Login for a Business or Creator account. Direct delivery supports JPEG posts and reviewed owned-video Reels. Instagram Login tagging, Stories, carousels and native effects remain assisted unless their exact account/API capability is verified.'],
        'instagram_insights' => ['name'=>'Instagram Insights', 'provider'=>'instagram', 'scopes'=>['instagram_business_basic','instagram_business_manage_insights'], 'description'=>'Separate read access for professional-account reach. Publishing keeps its existing connection; confirm the same account before reading Insights.'],
        'instagram_comments' => ['name'=>'Instagram comments', 'provider'=>'instagram', 'scopes'=>['instagram_business_basic','instagram_business_manage_comments'], 'description'=>'Read comments on your own recent media in a private engagement desk. This permission can also enable moderation at Meta; this site currently reads only. Replies and moderation are completed in Instagram.'],
        'instagram_messages' => ['name'=>'Instagram messages', 'provider'=>'instagram', 'scopes'=>['instagram_business_basic','instagram_business_manage_messages'], 'description'=>'Read your professional account’s conversations and selected recent messages on explicit request. No automatic replies, AI processing or message storage. Send replies in Instagram.'],
        'facebook_profile' => ['name'=>'Facebook personal profile', 'provider'=>'facebook', 'scopes'=>['public_profile'], 'description'=>'Confirm your own Facebook identity. Professional-mode profile posting remains assisted, and analytics use native Professional Dashboard reports. A Business Login configuration can also request approved Page-list access. This does not grant automatic profile publishing.'],
        'facebook_pages' => ['name'=>'Facebook Page discovery', 'provider'=>'facebook', 'scopes'=>['pages_show_list','pages_read_engagement','pages_manage_posts'], 'description'=>'Connect eligible Pages as optional destinations for individual publications. Your personal-profile default stays unchanged.'],
        'linkedin_analytics' => ['name'=>'LinkedIn member analytics','provider'=>'linkedin','scopes'=>['openid','profile','r_member_postAnalytics'],'description'=>'Separate approved analytics product and member consent. Read aggregate post impressions, reach and reactions; this does not grant publishing permission.'],
        'linkedin' => ['name'=>'LinkedIn member', 'provider'=>'linkedin', 'scopes'=>['openid','profile','w_member_social'], 'description'=>'Requires Sign In with LinkedIn using OpenID Connect and Share on LinkedIn products. Direct delivery supports text and links; use Buffer for media.'],
        'threads'=>['name'=>'Threads profile','provider'=>'threads','scopes'=>['threads_basic','threads_content_publish'],'description'=>'Separate Threads OAuth for reviewed text/link posts and owned public photos or videos. Confirm the returned profile. Carousels and native options remain assisted.'],
        'telegram'=>['name'=>'Telegram community bot','provider'=>'telegram','scopes'=>[],'description'=>'Verify a bot and one exact channel/supergroup, then confirm the destination. Native text, owned public photos and MP4 videos. No personal inbox or member import.'],
        'discord'=>['name'=>'Discord channel webhook','provider'=>'discord','scopes'=>[],'description'=>'Verify one incoming server/channel webhook. Native text/link and owned JPEG/PNG/MP4 attachment delivery with mentions disabled, saved receipt and independent message/attachment read-back.'],
        'signal'=>['name'=>'Signal assisted destination','provider'=>'signal','scopes'=>[],'description'=>'Owner-declared private group/contact label only. Prepare approved content, finish in Signal and record a private completion reference. No automatic sending or member import.'],
        'x_media' => ['name'=>'X media publishing', 'provider'=>'x', 'scopes'=>['tweet.read','tweet.write','users.read','media.write','offline.access'], 'description'=>'Separate media-upload consent for owned MP4 videos. Your existing text connection is unchanged. X API usage can incur charges; review your X spending controls before authorizing. Confirm the same personal account.'],
        'x' => ['name'=>'X professional account', 'provider'=>'x', 'scopes'=>['tweet.read','tweet.write','users.read','offline.access'], 'description'=>'User OAuth with PKCE. Direct text/link posts use the X API and may incur usage charges. Set your spending limit in X.'],
        'tiktok_read' => ['name'=>'TikTok read access', 'provider'=>'tiktok', 'scopes'=>publishing_tiktok_scopes(), 'description'=>'Login Kit and Display API approval are required. Verify and confirm your TikTok identity, then read profile totals and up to 20 recent public videos. This grant does not permit posting or verify a Business account type.'],
        'tiktok_business' => ['name'=>'TikTok Accounts publishing', 'provider'=>'tiktok_business', 'scopes'=>publishing_tiktok_business_scopes(), 'description'=>'Separate API for Business app approval and account-holder authorization. Confirms the actual account and its current settings before native public video delivery from your verified owned media domain. Professional labeling and the read-only grant do not authorize this route.'],
        'buffer' => ['name'=>'Buffer', 'provider'=>'buffer', 'scopes'=>[], 'description'=>'Connect a personal API key, then select the returned channels. Channel features and publishing rights still depend on the platform and your plan.'],
    ];
}

function publishing_connection(string $service): ?array {
    $st = db()->prepare('SELECT * FROM publishing_connections WHERE service=?');
    $st->execute([$service]);
    return $st->fetch() ?: null;
}

function publishing_credentials(array $connection): array {
    return publishing_decode(decrypt_secret((string)($connection['credentials_encrypted'] ?? '')));
}

function publishing_client(string $provider): array {
    // Worker processes must observe credential rotations within the same invocation.
    return ['client_id'=>trim((string)setting('publishing.'.$provider.'.client_id','',true)), 'client_secret'=>trim((string)setting('publishing.'.$provider.'.client_secret','',true))];
}

/** Personal Login credentials must never fall back to a Business Login/Page app. */
function publishing_client_namespace(string $service): string {
    $definition = publishing_services()[$service] ?? null;
    if (!$definition) throw new RuntimeException('Unknown connection service.');
    return in_array($service,['facebook_profile','google_meet_host'],true)||isset(mart_services()[$service]) ? $service : $definition['provider'];
}
function publishing_service_client(string $service): array {
    return publishing_client(publishing_client_namespace($service));
}

function publishing_callback_url(string $service): string {
    // One registered Google redirect. The locked state row determines the grant.
    if($service==='google_booking_mail')$service='google_gmail_read';
    $callback = url('/write/connections/callback/'.$service.($service==='tiktok_business'?'/':''));
    $host = strtolower((string)parse_url($callback, PHP_URL_HOST));
    $local = in_array($host, ['localhost','127.0.0.1','[::1]'], true);
    if (parse_url($callback, PHP_URL_SCHEME) !== 'https' && !($local && app_config('app_env') !== 'production')) {
        throw new RuntimeException('Configure the canonical HTTPS site address before connecting a provider.');
    }
    return $callback;
}

function publishing_meta_version(): string {
    $v = (string)setting('publishing.meta.version','v24.0');
    if (!preg_match('/^v\d{2}\.0$/', $v)) throw new RuntimeException('Enter a valid Meta API version, such as v24.0.');
    return $v;
}

function publishing_oauth_start(string $service, int $userId,bool $calendarEdit=false): string {
    $definition = publishing_services()[$service] ?? null;
    if (!$definition || in_array($service,['buffer','telegram','discord','signal'],true)) throw new RuntimeException('This connection does not use this OAuth flow.');
    if($service==='google_calendar'&&$calendarEdit)$definition['scopes'][]='https://www.googleapis.com/auth/calendar.events.owned';
    $provider = $definition['provider'];
    $client = publishing_service_client($service);
    if ($client['client_id'] === '' || $client['client_secret'] === '') throw new RuntimeException('Save this provider’s client ID and client secret first.');
    $state = bin2hex(random_bytes(32));
    $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
    db()->prepare('DELETE FROM publishing_oauth_states WHERE expires_at < UTC_TIMESTAMP()')->execute();
    db()->prepare('INSERT INTO publishing_oauth_states(state_hash,service,user_id,session_hash,verifier_encrypted,expires_at) VALUES(?,?,?,?,?,?)')
        ->execute([hash('sha256',$state),$service,$userId,hash('sha256',session_id()),encrypt_secret($verifier),gmdate('Y-m-d H:i:s',time()+600)]);
    if(meetings_definition($service))return meetings_authorize($service,$state,$verifier);
    if($provider==='tiktok_business')return publishing_tiktok_business_authorization_url($state);
    $params = ['response_type'=>'code','client_id'=>$client['client_id'],'redirect_uri'=>publishing_callback_url($service),'state'=>$state,'scope'=>implode(' ',$definition['scopes'])];
    if (in_array($provider,['google','x'],true)) {
        $params['code_challenge'] = rtrim(strtr(base64_encode(hash('sha256',$verifier,true)), '+/', '-_'), '=');
        $params['code_challenge_method'] = 'S256';
    }
    $endpoint = match ($provider) {
        'google'=>'https://accounts.google.com/o/oauth2/v2/auth',
        'linkedin'=>'https://www.linkedin.com/oauth/v2/authorization',
        'x'=>'https://x.com/i/oauth2/authorize',
        'threads'=>'https://threads.net/oauth/authorize',
        'instagram'=>'https://www.instagram.com/oauth/authorize',
        'facebook'=>'https://www.facebook.com/'.publishing_meta_version().'/dialog/oauth',
        'tiktok'=>'https://www.tiktok.com/v2/auth/authorize/',
        default=>throw new RuntimeException('Unknown OAuth provider.')
    };
    if ($provider === 'google') {
        $params += ['access_type'=>'offline','prompt'=>'consent select_account','include_granted_scopes'=>'false'];
    } elseif ($provider === 'instagram') {
        $params['scope'] = implode(',',$definition['scopes']);
        $params += ['enable_fb_login'=>'0','force_authentication'=>'1'];
    } elseif ($provider === 'threads') {
        $params['scope']=implode(',',$definition['scopes']);
    } elseif ($provider === 'facebook') {
        $params['scope'] = implode(',',$definition['scopes']);
        $params['auth_type'] = 'rerequest';
        if($service==='facebook_profile'){
            $config=trim((string)setting('publishing.facebook_profile.config_id',''));
            if($config!==''){
                if(!preg_match('/^[0-9]{5,30}$/D',$config))throw new RuntimeException('Check the Facebook Login configuration ID.');
                $params['config_id']=$config;
                $params['override_default_response_type']='true';
                unset($params['scope']);
            }
        }
    } elseif ($provider === 'tiktok') {
        $callback=parse_url($params['redirect_uri']);
        if(($callback['scheme']??'')!=='https' || isset($callback['query']) || isset($callback['fragment']) || strlen($params['redirect_uri'])>=512) throw new RuntimeException('TikTok Login Kit requires a registered, static HTTPS callback address.');
        $params['client_key']=$params['client_id'];unset($params['client_id']);
        $params['scope']=implode(',',$definition['scopes']);
        $params['disable_auto_auth']=1;
    }
    return $endpoint.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}

function publishing_consume_state(string $service, string $state, int $userId, bool $sharedGoogle=false): array {
    if (!preg_match('/^[a-f0-9]{64}$/',$state)) throw new RuntimeException('This authorization link is invalid or expired. Start again.');
    db()->beginTransaction();
    try {
        $st = db()->prepare('SELECT * FROM publishing_oauth_states WHERE state_hash=? FOR UPDATE');
        $st->execute([hash('sha256',$state)]);
        $row = $st->fetch();
        if($sharedGoogle && $service==='google_gmail_read' && ($row['service']??'')==='google_booking_mail'){
            $service='google_booking_mail';
        }
        if (!$row || $row['consumed_at'] || $row['expires_at'] < gmdate('Y-m-d H:i:s') || $row['service'] !== $service || (int)$row['user_id'] !== $userId || !hash_equals($row['session_hash'],hash('sha256',session_id()))) {
            throw new RuntimeException('This authorization belongs to another session or has expired. Start again.');
        }
        db()->prepare('UPDATE publishing_oauth_states SET consumed_at=UTC_TIMESTAMP() WHERE state_hash=?')->execute([$row['state_hash']]);
        db()->commit();
        return $row;
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

function publishing_oauth_complete(string $service, string $code, array $state, int $userId): void {
    $definition = publishing_services()[$service];
    $provider = $definition['provider'];
    $client = publishing_service_client($service);
    if(meetings_definition($service)){meetings_complete($service,$code,$state,$userId);return;}
    if($provider==='tiktok_business') {
        $token=publishing_tiktok_business_token_request($client+['grant_type'=>'authorization_code','auth_code'=>$code,'redirect_uri'=>publishing_callback_url($service)]);
        $observed=publishing_tiktok_business_identity($token);
        publishing_save_observed_connection($service,$token,publishing_tiktok_business_granted_scopes($token['scope']),$observed,$userId);
        return;
    }
    if ($provider === 'tiktok') {
        $token=publishing_tiktok_token_request(['client_key'=>$client['client_id'],'client_secret'=>$client['client_secret'],
            'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>publishing_callback_url($service)]);
        $observed=publishing_tiktok_identity($token);
        publishing_save_observed_connection($service,$token,publishing_tiktok_granted_scopes($token['scope']),$observed,$userId);
        return;
    }
    $body = $client + ['grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>publishing_callback_url($service)];
    $headers = [];
    if (in_array($provider,['google','x'],true)) $body['code_verifier'] = decrypt_secret((string)$state['verifier_encrypted']);
    if ($provider === 'x') {
        $headers[] = 'Authorization: Basic '.base64_encode($client['client_id'].':'.$client['client_secret']);
        unset($body['client_secret']);
    }
    $endpoint = match ($provider) {
        'google'=>'https://oauth2.googleapis.com/token',
        'linkedin'=>'https://www.linkedin.com/oauth/v2/accessToken',
        'x'=>'https://api.x.com/2/oauth2/token',
        'threads'=>'https://graph.threads.net/oauth/access_token',
        'instagram'=>'https://api.instagram.com/oauth/access_token',
        'facebook'=>'https://graph.facebook.com/'.publishing_meta_version().'/oauth/access_token',
    };
    $token = publishing_http('POST',$endpoint,$headers,$body,true)['data'];
    if (empty($token['access_token'])) throw new RuntimeException('The provider did not grant an access token.');
    if ($provider === 'threads') {
        $long=publishing_http('GET','https://graph.threads.net/access_token?'.http_build_query(['grant_type'=>'th_exchange_token','client_secret'=>$client['client_secret'],'access_token'=>$token['access_token']],'','&',PHP_QUERY_RFC3986))['data'];
        if(empty($long['access_token']))throw new RuntimeException('Threads did not return a long-lived token.');$token=array_merge($token,$long);
    } elseif ($provider === 'instagram') {
        $long = publishing_http('GET','https://graph.instagram.com/access_token?'.http_build_query(['grant_type'=>'ig_exchange_token','client_secret'=>$client['client_secret'],'access_token'=>$token['access_token']],'','&',PHP_QUERY_RFC3986))['data'];
        if (empty($long['access_token'])) throw new RuntimeException('Instagram did not return a long-lived token.');
        $token = array_merge($token,$long);
    } elseif ($provider === 'facebook') {
        $long=publishing_http('GET','https://graph.facebook.com/'.publishing_meta_version().'/oauth/access_token?'.http_build_query($client+['grant_type'=>'fb_exchange_token','fb_exchange_token'=>$token['access_token']],'','&',PHP_QUERY_RFC3986))['data'];
        if(empty($long['access_token']))throw new RuntimeException('Facebook did not return a long-lived token.');
        $token=array_merge($token,$long);
    }
    $token['expires_at'] = !empty($token['expires_in']) ? time() + (int)$token['expires_in'] : null;
    $scopes = isset($token['scope']) ? preg_split('/[ ,]+/',trim((string)$token['scope'])) : $definition['scopes'];
    if ($provider === 'instagram' && !empty($token['permissions']) && is_array($token['permissions'])) $scopes = $token['permissions'];
    // OAuth 2.0: an omitted scope response means the requested scope is unchanged.
    // We still verify account/resource access by calling its provider below.
    $required = array_values(array_filter($definition['scopes'],static fn($s)=>!in_array($s,['openid','profile','email','offline.access'],true)));
    foreach ($required as $scope) if (!in_array($scope,$scopes,true)) throw new RuntimeException('A required permission was declined. Start the connection again when you want to enable this feature.');
    if($service==='google_meet_host')meet_host_scopes($scopes);
    $observed = publishing_provider_identity($service,$token);
    publishing_save_observed_connection($service,$token,$scopes,$observed,$userId);
}

function publishing_provider_identity(string $service, array &$token): array {
    if($service==='tiktok_read') return publishing_tiktok_identity($token);
    if($service==='tiktok_business')return publishing_tiktok_business_identity($token);
    $access = publishing_bearer((string)$token['access_token']);
    $provider = publishing_services()[$service]['provider'];
    $resources = [];
    $metadata = [];
    if ($provider === 'google') {
        $who = publishing_http('GET','https://openidconnect.googleapis.com/v1/userinfo',$access)['data'];
        owner_identity_require_primary((string)($who['email']??''));
        $id = (string)($who['sub'] ?? '');
        $name = trim((string)($who['name'] ?? '').' · '.(string)($who['email'] ?? ''));
        if ($service === 'google_booking_mail') {
            if(empty($who['email_verified'])||!filter_var($who['email']??'',FILTER_VALIDATE_EMAIL))throw new RuntimeException('Google did not verify this mailbox identity.');
            $metadata=['email'=>$who['email'],'email_verified'=>true];$resources[]=['id'=>$who['email'],'name'=>$who['email'],'type'=>'mailbox'];
        } elseif ($service === 'google_search_console') {
            $response = publishing_http('GET','https://www.googleapis.com/webmasters/v3/sites',$access)['data'];
            foreach ($response['siteEntry'] ?? [] as $site) {
                if (($site['permissionLevel'] ?? '') !== 'siteUnverifiedUser') $resources[] = ['id'=>$site['siteUrl'],'name'=>$site['siteUrl'],'type'=>'site'];
            }
        } elseif ($service === 'google_analytics') {
            $page = '';
            for ($i=0;$i<10;$i++) {
                $response = publishing_http('GET','https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200'.($page !== ''?'&pageToken='.rawurlencode($page):''),$access)['data'];
                foreach ($response['accountSummaries'] ?? [] as $account) foreach ($account['propertySummaries'] ?? [] as $property) $resources[] = ['id'=>$property['property'],'name'=>$property['displayName'] ?? $property['property'],'type'=>'ga4_property'];
                $page = (string)($response['nextPageToken'] ?? ''); if ($page === '') break;
            }
        } elseif (in_array($service,['google_calendar','google_booking','google_gmail_read','google_gmail_draft','google_drive','google_meet','google_meet_host','google_tasks','google_postmaster'],true)) {
            $resources = google_workspace_identity($service,$who,$access);
            if($service==='google_booking')$resources=array_values(array_filter($resources,static fn($r)=>($r['access']??'')==='owner'));
        } else {
            $response = publishing_http('GET','https://www.googleapis.com/youtube/v3/channels?part=id,snippet&mine=true&maxResults=50',$access)['data'];
            foreach ($response['items'] ?? [] as $channel) $resources[] = ['id'=>$channel['id'],'name'=>$channel['snippet']['title'],'type'=>'youtube_channel','url'=>'https://www.youtube.com/channel/'.$channel['id']];
        }
    } elseif ($provider === 'threads') {
        $who=publishing_http('GET','https://graph.threads.net/v1.0/me?fields=id,username',$access)['data'];$id=publishing_community_id($who['id']??null);$username=(string)($who['username']??'');if(!preg_match('/^[A-Za-z0-9._]{1,50}$/D',$username))throw new RuntimeException('Threads did not return a valid username.');$name='@'.$username;$resources[]=['id'=>$id,'name'=>$name,'type'=>'profile','url'=>'https://www.threads.net/@'.$username];
    } elseif ($provider === 'linkedin') {
        $who = publishing_http('GET','https://api.linkedin.com/v2/userinfo',$access)['data'];
        $id = (string)($who['sub'] ?? ''); $name = (string)($who['name'] ?? 'LinkedIn member');
        $resources[] = ['id'=>$id,'name'=>$name,'type'=>'member'];
    } elseif ($provider === 'x') {
        $who = publishing_http('GET','https://api.x.com/2/users/me?user.fields=name,username',$access)['data']['data'] ?? [];
        $id = (string)($who['id'] ?? ''); $name = (string)($who['name'] ?? '').' @'.(string)($who['username'] ?? '');
        $resources[] = ['id'=>$id,'name'=>$name,'type'=>'professional','url'=>'https://x.com/'.rawurlencode((string)($who['username'] ?? ''))];
    } elseif ($provider === 'instagram') {
        $who = publishing_http('GET','https://graph.instagram.com/'.publishing_meta_version().'/me?fields=id,user_id,username,account_type',$access)['data'];
        $id = (string)($who['user_id'] ?? $who['id'] ?? ''); $name = '@'.(string)($who['username'] ?? '');
        $accountType = strtoupper((string)($who['account_type'] ?? ''));
        if (!in_array($accountType,['BUSINESS','CREATOR','MEDIA_CREATOR'],true)) throw new RuntimeException('Instagram did not return a Business or Creator account. Keep this channel assisted until the correct account is authorized.');
        $metadata['account_type'] = strtolower($accountType);
        $resources[] = ['id'=>$id,'name'=>$name,'type'=>'professional','url'=>'https://www.instagram.com/'.rawurlencode((string)($who['username'] ?? ''))];
    } elseif ($provider === 'facebook') {
        $base = 'https://graph.facebook.com/'.publishing_meta_version();
        $who = publishing_http('GET',$base.'/me?fields=id,name',$access)['data'];
        $id = (string)($who['id'] ?? ''); $name = (string)($who['name'] ?? 'Facebook user');
        if($service==='facebook_profile'){$resources[]=['id'=>$id,'name'=>$name,'type'=>'profile'];$metadata['access_note']='Identity only. Professional mode is owner-declared. No profile publishing or Insights API access.';}else{
        $permissions = publishing_http('GET',$base.'/me/permissions',$access)['data']['data'] ?? [];
        $granted = array_column(array_filter($permissions,static fn($p)=>($p['status']??'')==='granted'),'permission');
        foreach (publishing_services()[$service]['scopes'] as $permission) if (!in_array($permission,$granted,true)) throw new RuntimeException('Facebook Page access is missing a required permission.');
        $pages = publishing_facebook_discover_pages(static fn(string $cursor): array => publishing_http('GET',$base.'/me/accounts?fields=id,name,access_token,tasks,link&limit=100'.($cursor!==''?'&after='.rawurlencode($cursor):''),$access)['data']);
        // Some consented Pages are omitted by /me/accounts. Verify only exact
        // targets returned for all three approved scopes by this app's token debugger.
        try {
            $client=publishing_service_client('facebook_pages');
            $debug=publishing_http('GET',$base.'/debug_token?'.http_build_query(['input_token'=>$token['access_token']],'','&',PHP_QUERY_RFC3986),publishing_bearer($client['client_id'].'|'.$client['client_secret']))['data']['data']??[];
            $targets=publishing_facebook_granted_page_ids($debug,$client['client_id'],$id);
            $pages['diagnostics']['consented_targets']=count($targets);
            $existing=array_map('strval',array_column($pages['resources'],'id'));
            $excluded=array_map('strval',array_column($pages['diagnostics']['skipped'],'id'));
            $missing=array_values(array_diff($targets,$existing,$excluded));
            if(count($missing)>50)throw new RuntimeException('Too many individually consented Pages for one refresh.');
            $pages['diagnostics']['direct_verified']=0;
            foreach($missing as $pageId){
                try {
                    $page=publishing_http('GET',$base.'/'.rawurlencode($pageId).'?fields=id,name,access_token,link',$access)['data'];
                    if((string)($page['id']??'')!==$pageId||!is_string($page['access_token']??null)||$page['access_token']==='')throw new RuntimeException('No matching Page credential.');
                    $identity=publishing_http('GET',$base.'/me?fields=id',publishing_bearer($page['access_token']))['data'];
                    if((string)($identity['id']??'')!==$pageId)throw new RuntimeException('Page credential identity differs.');
                    $pages['resources'][]=['id'=>$pageId,'name'=>mb_substr((string)($page['name']??$pageId),0,255),'type'=>'page','url'=>$page['link']??'https://www.facebook.com/'.$pageId];
                    $pages['page_tokens'][$pageId]=$page['access_token'];
                    $pages['diagnostics']['direct_verified']++;
                }catch(Throwable $e){$pages['diagnostics']['skipped'][]=['id'=>$pageId,'name'=>'Page '.$pageId,'reason'=>'Consent exists, but Facebook did not verify matching Page access.'];}
            }
            $pages['diagnostics']['eligible']=count($pages['resources']);
        }catch(Throwable $e){$pages['diagnostics']['target_check_note']='Individual consent targets could not be verified with the existing app access. The normal Page results remain available.';}
        $resources = $pages['resources'];
        $token['page_tokens'] = $pages['page_tokens'];
        $metadata['page_discovery'] = $pages['diagnostics'];
        }
    } else throw new RuntimeException('Unsupported connection provider.');
    if ($id === '' || strlen($id) > 255) throw new RuntimeException('The provider did not return a usable account identity.');
    return ['id'=>$id,'name'=>mb_substr($name,0,255),'resources'=>$resources,'metadata'=>$metadata];
}

/** Fail closed on wrong app/user, invalid tokens, or non-targeted scopes. */
function publishing_facebook_granted_page_ids(array $debug,string $appId,string $userId): array {
    if(($debug['is_valid']??false)!==true||$appId===''||$userId===''||(string)($debug['app_id']??'')!==$appId||(string)($debug['user_id']??'')!==$userId)throw new RuntimeException('Facebook consent identity could not be verified.');
    $targets=null;
    foreach(['pages_show_list','pages_read_engagement','pages_manage_posts'] as $scope){
        if(!in_array($scope,$debug['scopes']??[],true))throw new RuntimeException('A required Page permission is missing.');
        $ids=[];
        foreach($debug['granular_scopes']??[] as $grant)if(($grant['scope']??'')===$scope){
            foreach($grant['target_ids']??[] as $id){if(!is_string($id)||!preg_match('/^[0-9]{1,40}$/D',$id))throw new RuntimeException('Invalid Page consent target.');$ids[]=$id;}
        }
        $targets=$targets===null?$ids:array_intersect($targets,$ids);
    }
    return array_values(array_unique($targets??[]));
}

/** Follow opaque cursors on the fixed accounts endpoint; never follow provider URLs with tokens. */
function publishing_facebook_discover_pages(callable $fetch): array {
    $resources=[];$tokens=[];$skipped=[];$seen=[];$cursors=[];$cursor='';$responses=0;
    do {
        if (++$responses>20) throw new RuntimeException('Facebook Page discovery exceeded its safety limit. Existing access was retained; try again later.');
        $response=$fetch($cursor);
        if (!isset($response['data']) || !is_array($response['data'])) throw new RuntimeException('Facebook did not return a valid Page list. Existing access was retained.');
        foreach ($response['data'] as $page) {
            if (!is_array($page) || !is_string($page['id']??null) || !preg_match('/^[0-9]{1,40}$/D',$page['id'])) throw new RuntimeException('Facebook returned an invalid Page identity.');
            $id=$page['id'];if(isset($seen[$id]))continue;$seen[$id]=true;
            $name=mb_substr((string)($page['name']??$id),0,255);
            $tasks=is_array($page['tasks']??null)?$page['tasks']:[];
            $canPost=(bool)array_intersect(['CREATE_CONTENT','MANAGE','PROFILE_PLUS_CREATE_CONTENT','PROFILE_PLUS_FULL_CONTROL'],$tasks);
            $hasToken=is_string($page['access_token']??null)&&$page['access_token']!=='';
            if (!$hasToken || !$canPost) {
                $skipped[]=['id'=>$id,'name'=>$name,'reason'=>!$hasToken?'Facebook did not supply Page access.':'Facebook did not return a content-creation task.'];
                continue;
            }
            $resources[]=['id'=>$id,'name'=>$name,'type'=>'page','url'=>$page['link']??'https://www.facebook.com/'.$id];
            $tokens[$id]=$page['access_token'];
        }
        if (empty($response['paging']['next'])) break;
        $cursor=$response['paging']['cursors']['after']??null;
        if (!is_string($cursor)||$cursor===''||strlen($cursor)>4096||isset($cursors[$cursor])) throw new RuntimeException('Facebook returned incomplete or repeated Page pagination. Existing access was retained.');
        $cursors[$cursor]=true;
    } while (true);
    return ['resources'=>$resources,'page_tokens'=>$tokens,'diagnostics'=>['responses'=>$responses,'returned'=>count($seen),'eligible'=>count($resources),'skipped'=>$skipped,'complete'=>true]];
}

function publishing_save_observed_connection(string $service, array $credentials, array $scopes, array $observed, int $userId): void {
    $provider = publishing_services()[$service]['provider'];
    if ($service==='google_booking_mail') { booking_mailbox_observed($credentials,$scopes,$observed,$userId); return; }
    if ($service==='google_calendar') { google_calendar_observed($credentials,$scopes,$observed,$userId); return; }
    $st = db()->prepare("INSERT INTO publishing_connections(service,provider,status,external_id,display_name,credentials_encrypted,scopes_json,resources_json,metadata_json,verified_at,connected_by) VALUES(?,?,'pending_confirmation',?,?,?,?,?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE provider=VALUES(provider),status='pending_confirmation',external_id=VALUES(external_id),display_name=VALUES(display_name),credentials_encrypted=VALUES(credentials_encrypted),scopes_json=VALUES(scopes_json),resources_json=VALUES(resources_json),metadata_json=VALUES(metadata_json),selected_resource=NULL,verified_at=UTC_TIMESTAMP(),connected_by=VALUES(connected_by)");
    $st->execute([$service,$provider,$observed['id'],$observed['name'],encrypt_secret(publishing_json($credentials)),publishing_json(array_values($scopes)),publishing_json($observed['resources']),publishing_json($observed['metadata'] ?? []),$userId]);
    publishing_event(null,null,'connection_observed',publishing_services()[$service]['name'].(!empty($observed['metadata']['owner_declared'])?' saved an owner-declared assisted target. No provider identity was verified.':' returned an account. Destination confirmation is pending.'),$userId);
}

function publishing_confirm_connection(string $service, string $resource, int $userId): void {
    $connection = publishing_connection($service);
    if (!$connection || $connection['status'] !== 'pending_confirmation') throw new RuntimeException('Connect this service before choosing its destination.');
    $found = null;
    foreach (publishing_decode($connection['resources_json']) as $item) if ((string)$item['id'] === $resource) { $found = $item; break; }
    if ($service === 'facebook_pages' && $resource === '*' && publishing_decode($connection['resources_json'])) {
        foreach (publishing_decode($connection['resources_json']) as $item) if (($item['type'] ?? '') !== 'page') throw new RuntimeException('Only returned Pages can be confirmed.');
        $found = ['name'=>'All '.count(publishing_decode($connection['resources_json'])).' returned Pages (optional per publication)','type'=>'page'];
    }
    if (!$found) throw new RuntimeException('Choose a resource returned by the connected provider.');
    if ($service === 'facebook_pages') {
        if (($found['type'] ?? '') !== 'page') throw new RuntimeException('A real Facebook Page is required for this connection.');
    }
    $st=db()->prepare("UPDATE publishing_connections SET status='connected',selected_resource=?,connected_by=? WHERE id=? AND status='pending_confirmation' AND external_id=? AND verified_at=?");
    $st->execute([$resource,$userId,$connection['id'],$connection['external_id'],$connection['verified_at']]);
    if($st->rowCount()!==1)throw new RuntimeException('The observed connection changed. Reload it and review the returned destination again.');
    publishing_event(null,null,'connection_confirmed',publishing_services()[$service]['name'].' destination confirmed: '.mb_substr($found['name'],0,200),$userId);
}

/** Project a confirmed Page set onto one exact, approved publication destination. */
function publishing_facebook_page_connection(array $connection, string $pageId): array {
    if (($connection['service'] ?? '') !== 'facebook_pages' || ($connection['status'] ?? '') !== 'connected' || !preg_match('/^[0-9]+$/D', $pageId)) throw new RuntimeException('Connect and confirm the optional Facebook Pages first.');
    $selection = (string)($connection['selected_resource'] ?? '');
    if ($selection !== '*' && $selection !== $pageId) throw new RuntimeException('This Page is outside the confirmed destinations.');
    $scopes = publishing_decode($connection['scopes_json'] ?? null);
    foreach (['pages_show_list','pages_read_engagement','pages_manage_posts'] as $scope) if (!in_array($scope,$scopes,true)) throw new RuntimeException('Reconnect Facebook with the required Page permissions.');
    foreach (publishing_decode($connection['resources_json'] ?? null) as $page) {
        if ((string)($page['id'] ?? '') === $pageId && ($page['type'] ?? '') === 'page') {
            $connection['selected_resource'] = $pageId;
            return $connection;
        }
    }
    throw new RuntimeException('The selected Page is no longer available. Reconnect and review the destination.');
}

function publishing_access_token(array $connection): string {
    if(($connection['provider']??'')==='tiktok') return publishing_tiktok_access_token($connection);
    if(($connection['provider']??'')==='tiktok_business')return publishing_tiktok_business_access_token($connection);
    if ($connection['status'] !== 'connected') throw new PublishingRemoteException('Reconnect and confirm the destination before publishing.',401);
    $credentials = publishing_credentials($connection);
    if (empty($credentials['access_token'])) throw new PublishingRemoteException('Reconnect this account to restore access.',401);
    $expires = $credentials['expires_at'] ?? null;
    if ($expires && (int)$expires <= time()+120) {
        $provider = $connection['provider'];
        $client = ($connection['service']??null)==='google_meet_host'?publishing_service_client('google_meet_host'):publishing_client($provider);
        $refresh = (string)($credentials['refresh_token'] ?? '');
        if ($refresh === '' || !in_array($provider,['google','x'],true)) throw new PublishingRemoteException('This access token has expired. Reconnect this account.',401);
        $body = $client + ['grant_type'=>'refresh_token','refresh_token'=>$refresh];
        $headers = [];
        if ($provider === 'x') { $headers[]='Authorization: Basic '.base64_encode($client['client_id'].':'.$client['client_secret']); unset($body['client_secret']); }
        try {
            $updated = publishing_http('POST',$provider==='google'?'https://oauth2.googleapis.com/token':'https://api.x.com/2/oauth2/token',$headers,$body,true)['data'];
        } catch (PublishingRemoteException $e) {
            if (in_array($e->httpStatus,[400,401,403],true)) throw new PublishingRemoteException('The authorization could not be refreshed. Reconnect this account.',401);
            throw $e;
        }
        if (empty($updated['access_token'])) throw new PublishingRemoteException('The provider did not refresh access. Reconnect this account.',401);
        if(($connection['service']??null)==='google_meet_host'&&isset($updated['scope'])){
            if(!is_string($updated['scope']))throw new RuntimeException('Invalid Meet host refresh scope.');
            meet_host_scopes(preg_split('/[ ,]+/',trim($updated['scope'])));
        }
        if ($provider === 'x' && !publishing_x_refresh_matches($connection,$updated)) {
            throw new PublishingRemoteException('X account permissions changed. Reconnect and review them before publishing.',401);
        }
        $credentials = array_merge($credentials,$updated);
        $credentials['expires_at'] = time() + (int)($updated['expires_in'] ?? 3600);
        if ($provider === 'x') {
            // A disconnect or new authorization during renewal supersedes the old credentials.
            $save = db()->prepare("UPDATE publishing_connections SET credentials_encrypted=? WHERE id=? AND status='connected' AND service=? AND BINARY external_id=BINARY ? AND BINARY selected_resource=BINARY ? AND BINARY credentials_encrypted=BINARY ?");
            $save->execute([encrypt_secret(publishing_json($credentials)),$connection['id'],$connection['service'],
                $connection['external_id'],$connection['selected_resource'],$connection['credentials_encrypted']]);
            if ($save->rowCount() !== 1) throw new PublishingRemoteException('The X connection changed during renewal. Review it before retrying.',409);
        } else {
            db()->prepare('UPDATE publishing_connections SET credentials_encrypted=? WHERE id=? AND external_id=?')->execute([encrypt_secret(publishing_json($credentials)),$connection['id'],$connection['external_id']]);
        }
    }
    if ($connection['service'] === 'facebook_pages') {
        $pageToken = $credentials['page_tokens'][$connection['selected_resource']] ?? '';
        if ($pageToken === '') throw new PublishingRemoteException('Reconnect Facebook and select the Page again.',401);
        return $pageToken;
    }
    return (string)$credentials['access_token'];
}

function publishing_google_report(array $connection): array {
    if (($connection['provider']??'')!=='google'||($connection['status']??'')!=='connected'||empty($connection['selected_resource'])) throw new RuntimeException('Connect the relevant Google service and confirm its site, property or channel before loading a report.');
    $headers = publishing_bearer(publishing_access_token($connection));
    $resource = (string)$connection['selected_resource'];
    if ($resource === '') throw new RuntimeException('Choose a Google resource first.');
    return match ($connection['service']) {
        'google_search_console' => publishing_http('POST','https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query',$headers,['startDate'=>gmdate('Y-m-d',strtotime('-30 days')),'endDate'=>gmdate('Y-m-d',strtotime('-3 days')),'dimensions'=>['page'],'rowLimit'=>20])['data'],
        'google_analytics' => preg_match('~^properties/\d+$~',$resource) ? publishing_http('POST','https://analyticsdata.googleapis.com/v1beta/'.$resource.':runReport',$headers,['dateRanges'=>[['startDate'=>'28daysAgo','endDate'=>'yesterday']],'metrics'=>[['name'=>'activeUsers'],['name'=>'sessions'],['name'=>'screenPageViews']],'dimensions'=>[['name'=>'sessionDefaultChannelGroup']],'limit'=>20])['data'] : throw new RuntimeException('The selected GA4 property is invalid.'),
        'google_youtube_read','google_youtube_upload' => publishing_http('GET','https://www.googleapis.com/youtube/v3/channels?part=snippet,statistics&id='.rawurlencode($resource),$headers)['data'],
        default=>throw new RuntimeException('A report is not available for this connection.')
    };
}
