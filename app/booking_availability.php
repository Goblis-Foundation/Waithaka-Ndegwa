<?php
declare(strict_types=1);

/** No calendar snapshots. Credentials are resolved using the same owner and
 * token refresh checks as a reservation. Every request must finish in time. */
function booking_preview_google(array $cfg, string $min, string $max, int $deadline): array {
    $writer = comm_writer_connection($cfg);
    $reads = [[
        'kind'=>'destination', 'id'=>$writer['selected_resource'],
        'token'=>publishing_access_token($writer)
    ]];
    foreach ($cfg['required_accounts'] as $id) {
        publishing_read_timeout_ms($deadline, hrtime(true));
        $account = google_calendar_owned((int)$id, (int)$cfg['owner']);
        $selected = publishing_decode($account['selected_json']);
        if ($account['status'] !== 'connected' || !is_array($selected) || !$selected) {
            throw new RuntimeException('A required calendar needs reconnection.');
        }
        $token = google_calendar_token($account);
        $zones = [];
        foreach (publishing_decode($account['calendars_json']) as $meta) {
            $zones[$meta['id']] = $meta['timezone'] ?? 'UTC';
        }
        foreach ($selected as $cal) {
            if (!is_string($cal) || $cal === '') throw new RuntimeException('Invalid calendar selection.');
            $reads[] = ['kind'=>'events','token'=>$token,'id'=>$cal,'zone'=>$zones[$cal] ?? 'UTC'];
        }
    }
    return booking_preview_collect($reads, $deadline,
        static fn(array $batch, int $until): array => booking_preview_batch($batch, $min, $max, $until));
}

/** Parallelise independent calendars, never consecutive pages of one calendar.
 * Pair results by request index even when transfers finish out of order. */
function booking_preview_collect(array $reads, int $deadline, callable $fetch): array {
    $busy = [];
    while ($reads) {
        publishing_read_timeout_ms($deadline, hrtime(true));
        $batch = array_splice($reads, 0, 4);
        $results = $fetch($batch, $deadline);
        publishing_read_timeout_ms($deadline, hrtime(true));
        foreach ($batch as $key=>$read) {
            $data = $results[$key] ?? null;
            if (!is_array($data) || isset($data['error'])) throw new RuntimeException('Calendar check failed.');
            if ($read['kind'] === 'destination') {
                $calendar = $data['calendars'][$read['id']] ?? null;
                if (!empty($calendar['errors']) || !is_array($calendar['busy'] ?? null) || !array_is_list($calendar['busy'])) {
                    throw new RuntimeException('Destination calendar is unavailable.');
                }
                foreach ($calendar['busy'] as $interval) {
                    $busy[] = booking_preview_interval(['dateTime'=>$interval['start'] ?? null], ['dateTime'=>$interval['end'] ?? null], 'UTC');
                }
                continue;
            }
            if (!is_array($data['items'] ?? null) || !array_is_list($data['items'])) {
                throw new RuntimeException('Calendar availability is incomplete.');
            }
            foreach ($data['items'] as $event) {
                if (!is_array($event)) throw new RuntimeException('Invalid calendar event.');
                if (($event['status'] ?? '') === 'cancelled' || ($event['transparency'] ?? '') === 'transparent') continue;
                $attendees = $event['attendees'] ?? [];
                if (!is_array($attendees)) throw new RuntimeException('Invalid calendar participants.');
                foreach ($attendees as $person) {
                    if (!empty($person['self']) && ($person['responseStatus'] ?? '') === 'declined') continue 2;
                }
                $busy[] = booking_preview_interval($event['start'] ?? [], $event['end'] ?? [], $read['zone']);
            }
            $page = $data['nextPageToken'] ?? '';
            if ($page !== '') {
                if (!is_string($page) || in_array($page, $read['seen'] ?? [], true) || count($read['seen'] ?? []) >= 9) {
                    throw new RuntimeException('Calendar paging could not be verified.');
                }
                $read['seen'][] = $page;
                $read['page'] = $page;
                $reads[] = $read;
            }
        }
    }
    return $busy;
}

function booking_preview_interval(array $start, array $end, string $zone): array {
    $allDay = isset($start['date']);
    $timestamps = [];
    foreach ([$start, $end] as $point) {
        $value = $point[$allDay ? 'date' : 'dateTime'] ?? null;
        $pattern = $allDay ? '/^\d{4}-\d{2}-\d{2}$/D' : '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?$/D';
        if (!is_string($value) || !preg_match($pattern, $value)) throw new RuntimeException('Invalid calendar interval.');
        $time = new DateTimeImmutable($value, new DateTimeZone($allDay ? $zone : ($point['timeZone'] ?? 'UTC')));
        if (DateTimeImmutable::getLastErrors()) throw new RuntimeException('Invalid calendar date.');
        $timestamps[] = $time->getTimestamp();
    }
    if ($timestamps[1] <= $timestamps[0]) throw new RuntimeException('Invalid calendar duration.');
    return $timestamps;
}

/** Read only the existing Google Calendar events and freeBusy endpoints.
 * No caller-provided URLs, redirects, retries, provider bodies in exceptions
 * or visitor information. Discard every result on any error. */
function booking_preview_batch(array $batch, string $min, string $max, int $deadline): array {
    if (!$batch || count($batch) > 4) throw new RuntimeException('Invalid calendar batch.');
    $multi = curl_multi_init();
    $handles = $raw = $headerBytes = $results = [];
    try {
        foreach ($batch as $key=>$read) {
            $remaining = publishing_read_timeout_ms($deadline, hrtime(true));
            $base = 'https://www.googleapis.com/calendar/v3/';
            $params = ['timeMin'=>$min,'timeMax'=>$max];
            $headers = ['Authorization: Bearer '.$read['token'], 'Accept: application/json'];
            $options = [];
            if ($read['kind'] === 'destination') {
                $url = $base.'freeBusy';
                $headers[] = 'Content-Type: application/json';
                $options[CURLOPT_POSTFIELDS] = json_encode($params + ['items'=>[['id'=>$read['id']]]], JSON_THROW_ON_ERROR);
            } else {
                $params += ['singleEvents'=>'true','maxResults'=>2500,'timeZone'=>'UTC',
                    'fields'=>'nextPageToken,items(status,transparency,attendees(self,responseStatus),start,end)'];
                if (isset($read['page'])) $params['pageToken'] = $read['page'];
                $url = $base.'calendars/'.rawurlencode($read['id']).'/events?'.http_build_query($params);
            }
            $raw[$key] = '';
            $headerBytes[$key] = 0;
            $ch = curl_init($url);
            if (!$ch || !curl_setopt_array($ch, $options + [
                CURLOPT_HTTPHEADER=>$headers, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_ENCODING=>'',
                CURLOPT_CONNECTTIMEOUT_MS=>min(10000, $remaining), CURLOPT_TIMEOUT_MS=>$remaining,
                CURLOPT_WRITEFUNCTION=>static function($handle, string $chunk) use (&$raw, $key): int {
                    return response_append_bounded($raw[$key], $chunk, 16*1024*1024);
                },
                CURLOPT_HEADERFUNCTION=>static function($handle, string $line) use (&$headerBytes, $key): int {
                    $headerBytes[$key] += strlen($line);
                    return $headerBytes[$key] > 65536 ? 0 : strlen($line);
                }
            ]) || curl_multi_add_handle($multi, $ch) !== CURLM_OK) throw new RuntimeException('Calendar check could not start.');
            $handles[$key] = $ch;
        }
        do {
            if (curl_multi_exec($multi, $running) !== CURLM_OK) throw new RuntimeException('Calendar check failed.');
            while ($info = curl_multi_info_read($multi)) {
                $ch = $info['handle'];
                $key = array_search($ch, $handles, true);
                if ($key === false || $info['result'] !== CURLE_OK || curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) {
                    throw new RuntimeException('Calendar check failed.');
                }
                $results[$key] = json_decode($raw[$key], true, 32, JSON_THROW_ON_ERROR);
                unset($raw[$key]);
            }
            if ($running) {
                $remaining = publishing_read_timeout_ms($deadline, hrtime(true));
                if (curl_multi_select($multi, min(0.25, $remaining / 1000)) === -1) usleep(1000);
            }
        } while ($running);
        return $results;
    } finally {
        foreach ($handles as $handle) curl_multi_remove_handle($multi, $handle);
        curl_multi_close($multi);
    }
}
