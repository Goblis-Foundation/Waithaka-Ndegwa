<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/booking_calendar_grants.php';

function expect_grant(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function current_user(): array { return ['id'=>$GLOBALS['viewer']]; }
function comm_config(): array { return $GLOBALS['cfg']; }
function publishing_connection(string $key): ?array {
    $GLOBALS['lookups'][] = $key;
    return $GLOBALS['connections'][$key] ?? null;
}
function google_calendar_owned(int $id, int $owner): array {
    $GLOBALS['lookups'][] = $id;
    if ($id === 2) throw new InvalidArgumentException('missing');
    if ($id === 3) throw new RuntimeException('unavailable');
    return $GLOBALS['reader'];
}
function publishing_decode(?string $value): array { return json_decode((string)$value, true) ?: []; }
function publishing_credentials(array $row): array {
    $GLOBALS['opened'][] = $row['display_name'];
    return $GLOBALS['evidence'];
}
function ms_booking_busy(): array { throw new LogicException('Live availability must never be called'); }
function ms_accounts(): array { return ['alpha'=>'A','beta'=>'B']; }
function ms_record(string $slot, int $uid): array { return $GLOBALS['workspace'][$slot] ?? []; }
function ms_has_scope(array $scopes, string $required): bool { return in_array($required, $scopes, true); }
function ms_identity(array $identity, string $slot): array {
    if (!empty($identity['id']) && $slot==='alpha' && $identity['mail']==='A-secondary') return ['canonical_email'=>'A'];
    if (empty($identity['id']) || $identity['mail'] !== ms_accounts()[$slot]) throw new RuntimeException('Wrong identity');
    return ['canonical_email'=>$identity['mail']];
}

$viewer = 1;
$lookups = $opened = [];
$cfg = ['owner'=>2, 'required_accounts'=>[1]];
expect_grant(booking_calendar_grants() === [] && !$lookups, 'No reads for a different owner');
$cfg['owner'] = 1;
$prefix = 'https://www.googleapis.com/auth/calendar.';
$marker = bin2hex(random_bytes(16));
$evidence = ['access_token'=>$marker, 'expires_at'=>time()+3600];
$subject = 'fixture';
$common = ['status'=>'connected'];
$account = $common + ['connected_by'=>1, 'external_id'=>$subject, 'selected_resource'=>$subject];
$connections = [
    'google_booking'=>$account + [
        'service'=>'google_booking', 'provider'=>'google', 'display_name'=>'Destination',
        'scopes_json'=>json_encode([$prefix.'events.owned',$prefix.'freebusy']),
        'resources_json'=>json_encode([['id'=>$subject,'access'=>'owner']]),
    ],
    'meetings_microsoft'=>$account + [
        'service'=>'meetings_microsoft', 'provider'=>'microsoft', 'display_name'=>'Optional',
        'scopes_json'=>json_encode(['Calendars.Read']),
    ],
];
$reader = $common + [
    'id'=>1, 'user_id'=>1, 'google_sub'=>$subject, 'display_name'=>'Read',
    'scopes_json'=>json_encode([$prefix.'events.readonly']),
    'selected_json'=>json_encode([$subject]),
    'calendars_json'=>json_encode([['id'=>$subject,'access'=>'reader']]),
];
$rows = booking_calendar_grants();
expect_grant(array_column($rows,'state') === ['saved','saved'] && $lookups === ['google_booking',1],
    'Only required connections checked');
expect_grant(!str_contains(json_encode($rows),$marker) && !str_contains(json_encode($rows),$subject),
    'Credential and provider subject omitted');
$cfg['required_accounts'] = [2,3,1];
$cfg['microsoft_required'] = true;
$rows = booking_calendar_grants();
expect_grant(array_column($rows,'state') === ['saved','missing','unavailable','saved','saved'],
    'Missing or unavailable calendar does not hide independent results');
$connections['meetings_microsoft']['selected_resource'] = 'other';
$connections['google_booking']['connected_by'] = 2;
$reader['user_id'] = 2;
$opened = [];
$rows = booking_calendar_grants();
expect_grant(!$opened && $rows[0]['name'] === '' && $rows[3]['name'] === '' && $rows[4]['state'] === 'selection',
    'Wrong owner and changed Microsoft identity stop before credentials');
$cfg['required_accounts'] = [];
expect_grant(booking_calendar_grants()[1]['state'] === 'choose', 'No conflict selection');
$workspace = [
    'alpha'=>['owner'=>1, 'status'=>'connected', 'identity'=>['id'=>$subject,'email'=>'A','canonical_email'=>'A'],
        'booking_conflicts'=>true, 'token'=>$evidence, 'scopes'=>['Calendars.Read']],
    'beta'=>['owner'=>1,'booking_conflicts'=>false],
];
$rows = booking_calendar_grants();
expect_grant(count($rows) === 4 && $rows[3]['slot'] === 'alpha' && $rows[3]['state'] === 'saved',
    'Only the selected Microsoft 365 slot contributes a separate check');
$old = $workspace['alpha'];
unset($old['identity']['canonical_email']);
$checkTime=time();
expect_grant(booking_calendar_workspace_state('alpha',$old,$checkTime)==='saved',
    'An original primary record still matches the verified account');
foreach ([['id'=>''],['email'=>'A-secondary'],['canonical_email'=>'B'],['canonical_email'=>null]] as $change) {
    $invalid=$old;
    $invalid['identity']=$change+$old['identity'];
    expect_grant(booking_calendar_workspace_state('alpha',$invalid,$checkTime)==='selection',
        'Reject a missing subject, unbound alias or conflicting saved identity');
}
expect_grant(booking_calendar_workspace_state('alpha',['scopes'=>[]]+$old,$checkTime)==='scope',
    'The original format must still grant calendar reads');
expect_grant(booking_calendar_workspace_state('alpha',['revoked'=>true]+$old,$checkTime)==='reconnect',
    'The original format cannot override revocation');
$workspace['beta'] = $workspace['alpha'];
$workspace['alpha']['scopes'] = [];
$rows = booking_calendar_grants();
expect_grant($rows[3]['state'] === 'scope' && $rows[4]['state'] === 'selection',
    'Every Microsoft 365 slot requires its own identity and read scope');
$workspace['beta']['owner'] = 2;
expect_grant(count(booking_calendar_grants()) === 4, 'No slot for a different owner');
$reader['user_id'] = 1;
$now = time();
$check = static fn(array $changes=[]) => booking_calendar_grant_state('conflicts', array_replace($reader,$changes), $now);
expect_grant($check(['status'=>'disconnected']) === 'missing' && $check(['status'=>'pending_confirmation']) === 'pending',
    'Disconnected and pending are distinct');
expect_grant($check(['selected_json'=>json_encode([$subject,'removed'])]) === 'selection', 'All selections required');
expect_grant($check(['scopes_json'=>json_encode([$prefix.'events.owned'])]) === 'scope', 'Writing is not read access');
$writer = $connections['google_booking'];
$writer['resources_json'] = $reader['calendars_json'];
expect_grant(booking_calendar_grant_state('destination',$writer,$now) === 'selection', 'Destination must be owned');
$evidence['scope'] = $prefix.'freebusy';
expect_grant($check() === 'scope', 'Reduced permissions after refresh');
unset($evidence['scope']);
$evidence['expires_at'] = $now+120;
expect_grant($check() === 'reconnect', 'Expiry inside renewal window');
$evidence['refresh_token'] = $marker;
expect_grant($check() === 'renewal', 'Renewal still needs provider evidence');
$evidence['revoked'] = true;
expect_grant($check() === 'reconnect', 'Revocation takes priority');

function e(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function url(string $path): string { return $path; }
function asset(string $path): string { return $path; }
function flashes(): array { return []; }
function csrf_field(): string { return ''; }
function publishing_callback_url(string $key): string { return $key; }
function grant_view(bool $bookingOwner): string {
    $error = '';
    $bookingEnabled = true;
    $links = $mailboxes = [];
    ob_start();
    require dirname(__DIR__).'/views/write/booking_mailboxes.php';
    return (string)ob_get_clean();
}
$lookups = [];
expect_grant(!str_contains(grant_view(false),'Shared booking calendars') && !$lookups, 'No checks outside owner view');
$cfg['required_accounts'] = [1];
$reader['display_name'] = '<Fixture>';
$html = grant_view(true);
expect_grant(str_contains($html,'&lt;Fixture&gt;') && !str_contains($html,'<Fixture>') && !str_contains($html,$marker),
    'Escaped owner labels and no credential output');
foreach (['/write/connections#google_booking','/write/google#calendars','/write/meetings#microsoft','/write/microsoft#alpha'] as $path) {
    expect_grant(str_contains($html,$path), 'Review links available to owner');
}
echo "PASS: booking calendar grants are owner-specific, checked independently and never renewed by diagnostics.\n";
