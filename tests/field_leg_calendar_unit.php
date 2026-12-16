<?php
declare(strict_types=1);

require_once __DIR__.'/../app/field_operations.php';

// Exercise the save entry point with only a process-local store. Simulate a
// competing change at lock acquisition, before the protected reads begin.
function expect_leg(bool $ok, string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function comm_lock(string $key, callable $work): mixed {
    global $held, $locks, $onAcquire;
    expect_leg($key === ($locks[count($held)] ?? null), 'Unexpected lock or acquisition order');
    $held[] = $key;
    try {
        if (isset($onAcquire[$key])) {
            $hook = $onAcquire[$key];
            unset($onAcquire[$key]);
            $hook();
        }
        return $work();
    } finally {
        array_pop($held);
    }
}
function comm_get(string $key, array $default = []): array {
    global $held, $locks, $tripKey, $trip;
    expect_leg($held === $locks && $key === $tripKey, 'Read the owner journey under both locks');
    return $trip;
}
function comm_config(): array {
    global $held, $locks, $cfg;
    expect_leg($held === $locks, 'Read availability under both locks');
    return $cfg;
}
function comm_records(string $prefix, int $limit = 2000): array {
    global $held, $locks, $bookings;
    expect_leg($held === $locks && $prefix === 'booking', 'Read reservations under both locks');
    return $bookings;
}
function comm_put(string $key, array $value): void {
    global $held, $locks, $cfg, $writes;
    expect_leg($held === $locks && $key === 'config', 'Only locked availability can change');
    $cfg = json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
    ++$writes;
}
function reject_leg(array $form, string $reason, string $expected = InvalidArgumentException::class): void {
    global $uid, $tripId, $writes, $held, $onAcquire;
    $before = $writes;
    try {
        field_leg_block_save($uid, $tripId, $form);
    } catch (InvalidArgumentException | RuntimeException $error) {
        expect_leg($error::class === $expected && $before === $writes, $reason);
        expect_leg($held === [] && $onAcquire === [], 'Rejected save completes lock callbacks and unwinds');
        return;
    }
    throw new LogicException($reason);
}

$uid = random_int(100, 999);
$tripId = bin2hex(random_bytes(16));
$legId = bin2hex(random_bytes(16));
$tripKey = field_key($uid, 'trip', $tripId);
$locks = ['field.'.$uid, 'reservations'];
$held = $onAcquire = $bookings = [];
$writes = 0;
$start = intdiv(time(), 60) * 60 + 86400;
$leg = ['id'=>$legId, 'state'=>'planned', 'start'=>$start, 'end'=>$start+3600];
$trip = ['id'=>$tripId, 'owner'=>$uid, 'kind'=>'trip', 'archived'=>false, 'version'=>1, 'legs'=>[$legId=>$leg]];
$cfg = ['owner'=>$uid, 'buffer'=>10, 'travel_blocks'=>[]];
function leg_form(): array {
    global $uid, $trip, $legId, $cfg, $bookings;
    $review = field_leg_block_review($uid, $trip, $legId, $cfg, $bookings, time());
    return ['leg'=>$legId, 'version'=>(string)$trip['version'], 'confirm'=>'1', 'track'=>'1', 'review'=>$review['review']];
}

$form = leg_form();
reject_leg(array_replace($form, ['confirm'=>'']), 'Saving availability requires explicit confirmation');
$trip['owner'] = $uid + 1;
reject_leg($form, 'A record belonging to another owner cannot be saved');
$trip['owner'] = $uid;
$cfg['owner'] = $uid + 1;
reject_leg($form, 'Another host cannot receive the block');
$cfg['owner'] = $uid;

$onAcquire[$locks[0]] = static function () use (&$trip): void { ++$trip['version']; };
reject_leg($form, 'A newer itinerary invalidates the submitted version', RuntimeException::class);
$form = leg_form();
$manual = ['start'=>$start-7200, 'end'=>$start-3600, 'timezone'=>'UTC'];
$onAcquire['reservations'] = static function () use (&$cfg, $manual): void { $cfg['travel_blocks'][] = $manual; };
reject_leg($form, 'A concurrent manual block requires a fresh review');
$form = leg_form();
$onAcquire['reservations'] = static function () use (&$bookings, $start): void {
    $bookings[] = ['id'=>bin2hex(random_bytes(16)), 'status'=>'confirmed', 'start'=>$start-1200, 'end'=>$start-300];
};
reject_leg($form + ['acknowledge'=>'1'], 'Earlier approval cannot cover a newly overlapping reservation');
$form = leg_form();
reject_leg($form, 'A reservation inside the buffer needs explicit acknowledgement');
$form['acknowledge'] = '1';
field_leg_block_save($uid, $tripId, $form);
expect_leg($writes === 1 && $held === [] && $cfg['travel_blocks'][0] === $manual, 'One write preserves manual availability');
expect_leg(field_linked_block($uid, $trip, $legId, $cfg)['state'] === 'current', 'Link survives serialization');
reject_leg($form, 'A replay cannot create a second linked interval');

++$trip['version'];
$trip['legs'][$legId]['start'] += 7200;
$trip['legs'][$legId]['end'] += 7200;
$moved = field_link_review($uid, $trip, $legId, $cfg, $bookings, time());
$replace = ['action'=>'replace-block', 'version'=>(string)$trip['version'], 'leg'=>$legId,
    'confirm'=>'1', 'review'=>$moved['replacement']['review']];
$prior = $cfg;
$onAcquire['reservations'] = static function () use (&$bookings): void { $bookings[0]['status'] = 'cancelled'; };
reject_leg($replace, 'An overlap change on the old interval invalidates replacement');
expect_leg($cfg === $prior, 'A stale replacement leaves the original block intact');
$fresh = field_link_review($uid, $trip, $legId, $cfg, $bookings, time());
$replace['review'] = $fresh['replacement']['review'];
field_leg_block_save($uid, $tripId, $replace);
expect_leg(booking_blocks_busy($cfg) === [[$start-7200, $start-3600], [$start+7200, $start+10800]], 'Replace only the linked interval');
$remove = array_replace($replace, ['action'=>'remove-block', 'review'=>$fresh['remove']]);
reject_leg($remove, 'Old removal approval cannot release a replacement');
$remove['review'] = field_link_review($uid, $trip, $legId, $cfg, $bookings, time())['remove'];
field_leg_block_save($uid, $tripId, $remove);
expect_leg($writes === 3 && $held === [] && $cfg['travel_blocks'] === [$manual], 'Reviewed removal preserves manual availability');
reject_leg($remove, 'Removal cannot be replayed');
echo "PASS: journey availability save, lock order, refreshed conflicts and linked interval lifecycle.\n";
