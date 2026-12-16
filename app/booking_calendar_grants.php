<?php
declare(strict_types=1);

/** Saved evidence only. Never use these diagnostics to authorise a booking or refresh access. */
function booking_calendar_scope_check(string $kind, array $scopes): bool
{
    if (!array_is_list($scopes)) return false;
    foreach ($scopes as $scope) if (!is_string($scope)) return false;
    if ($kind === 'outlook' || $kind === 'workspace') return ms_has_scope($scopes, 'Calendars.Read');
    $required = $kind === 'destination' ? ['calendar.freebusy', 'calendar.events.owned'] : ['calendar.events.readonly'];
    foreach ($required as $scope) {
        if (!in_array('https://www.googleapis.com/auth/'.$scope, $scopes, true)) return false;
    }
    return true;
}

function booking_calendar_grant_state(string $kind, array $row, int $now): string
{
    if (($row['status'] ?? '') === 'disconnected') return 'missing';
    if (!empty($row['revoked_at']) || !empty($row['revoked'])) return 'reconnect';
    if (($row['status'] ?? '') === 'pending_confirmation') return 'pending';
    if (($row['status'] ?? '') !== 'connected') return 'reconnect';

    if (!booking_calendar_scope_check($kind, publishing_decode($row['scopes_json'] ?? null))) return 'scope';
    if ($kind === 'outlook') {
        if (($row['selected_resource'] ?? '') !== $row['external_id']) return 'selection';
    } else {
        $write = $kind === 'destination';
        $selected = $write ? [$row['selected_resource'] ?? null] : publishing_decode($row['selected_json'] ?? null);
        if (!$selected || !array_is_list($selected)) return 'selection';
        $roles = $write ? ['owner'] : ['owner', 'writer', 'reader'];
        $available = [];
        foreach (publishing_decode($row[$write ? 'resources_json' : 'calendars_json'] ?? null) as $item) {
            if (!is_string($item['id'] ?? null)) continue;
            if (isset($available[$item['id']])) return 'selection';
            $available[$item['id']] = in_array($item['access'] ?? null, $roles, true);
        }
        foreach ($selected as $id) {
            if (!is_string($id) || trim($id) === '' || empty($available[$id])) return 'selection';
        }
    }
    return booking_calendar_credential_state($kind, publishing_credentials($row), $now);
}

function booking_calendar_credential_state(string $kind, array $credentials, int $now): string
{
    if (!empty($credentials['error']) || !empty($credentials['revoked']) || !empty($credentials['revoked_at'])
        || !is_string($credentials['access_token'] ?? null) || trim($credentials['access_token']) === ''
        || !is_int($credentials['expires_at'] ?? null) || $credentials['expires_at'] <= 0) return 'reconnect';
    // A later refresh may have returned narrower permissions than the original grant.
    if (array_key_exists('scope', $credentials) && (!is_string($credentials['scope'])
        || !booking_calendar_scope_check($kind, preg_split('/[\\s,]+/', trim($credentials['scope']))))) return 'scope';
    if (($credentials['refresh_token_expires_at'] ?? PHP_INT_MAX) <= $now) return 'reconnect';
    if ($credentials['expires_at'] <= $now + 120) {
        return is_string($credentials['refresh_token'] ?? null) && trim($credentials['refresh_token']) !== ''
            ? 'renewal' : 'reconnect';
    }
    return 'saved';
}

/** The optional Microsoft 365 slots are independent of the Teams and Outlook connection. */
function booking_calendar_workspace_state(string $slot, array $record, int $now): string
{
    if (($record['status'] ?? '') === 'disconnected') return 'missing';
    if (!empty($record['revoked_at']) || !empty($record['revoked'])) return 'reconnect';
    $identity = $record['identity'] ?? [];
    try {
        $verified = ms_identity(['id'=>$identity['id'] ?? null, 'mail'=>$identity['email'] ?? null], $slot);
    } catch (Throwable) {
        return 'selection';
    }
    // The first connector stored the exact primary identity without a separate
    // canonical field. It did not support aliases. Never infer a missing alias
    // binding or overlook a conflicting value that was explicitly stored.
    if (array_key_exists('canonical_email', $identity)) {
        if ($identity['canonical_email'] !== $verified['canonical_email']) return 'selection';
    } elseif (($identity['email'] ?? null) !== $verified['canonical_email']) {
        return 'selection';
    }
    if (($record['status'] ?? '') === 'pending_confirmation') return 'pending';
    if (($record['status'] ?? '') !== 'connected') return 'reconnect';
    if (!booking_calendar_scope_check('workspace', $record['scopes'] ?? [])) return 'scope';
    return booking_calendar_credential_state('workspace', $record['token'] ?? [], $now);
}

/** Verify the booking owner and exact account before reading any credential or returning a label. */
function booking_calendar_grants(): array
{
    $uid = (int)(current_user()['id'] ?? 0);
    $cfg = comm_config();
    if ($uid < 1 || (int)($cfg['owner'] ?? 0) !== $uid) return [];

    $checks = [['destination', 'google_booking', 'google']];
    $required = $cfg['required_accounts'] ?? [];
    if (!is_array($required) || !$required || count($required) > 20) $checks[] = ['choose', null, null];
    else foreach ($required as $id) $checks[] = ['conflicts', (int)$id, 'google'];
    if (!empty($cfg['microsoft_required'])) $checks[] = ['outlook', 'meetings_microsoft', 'microsoft'];

    $rows = [];
    $now = time();
    foreach ($checks as [$kind, $key, $provider]) {
        $state = 'missing';
        $name = '';
        try {
            if ($kind === 'conflicts') {
                $row = google_calendar_owned($key, $uid);
                $owned = $key > 0 && (int)($row['user_id'] ?? 0) === $uid && (int)($row['id'] ?? 0) === $key;
                $subject = $row['google_sub'] ?? null;
            } elseif ($kind === 'choose') {
                $owned = false;
                $state = 'choose';
            } else {
                $row = publishing_connection($key);
                $owned = (int)($row['connected_by'] ?? 0) === $uid && ($row['service'] ?? '') === $key
                    && ($row['provider'] ?? '') === $provider;
                $subject = $row['external_id'] ?? null;
            }
            if ($owned && is_string($subject) && trim($subject) !== '' && ($row['status'] ?? '') !== 'disconnected') {
                $name = (string)($row['display_name'] ?? '');
                $state = booking_calendar_grant_state($kind, $row, $now);
            }
        } catch (InvalidArgumentException) {
            $state = 'missing';
        } catch (Throwable) {
            $state = 'unavailable';
        }
        $rows[] = ['kind'=>$kind, 'name'=>$name, 'state'=>$state];
    }
    if (function_exists('ms_booking_busy')) {
        foreach (ms_accounts() as $slot=>$expected) {
            try {
                $record = ms_record($slot, $uid);
                if ((int)($record['owner'] ?? 0) !== $uid || empty($record['booking_conflicts'])) continue;
                $state = booking_calendar_workspace_state($slot, $record, $now);
            } catch (Throwable) {
                $state = 'unavailable';
            }
            $rows[] = ['kind'=>'workspace', 'name'=>$expected, 'state'=>$state, 'slot'=>$slot];
        }
    }
    return $rows;
}
