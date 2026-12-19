<?php

declare(strict_types=1);

use Kaleta\Core\Clock;
use Kaleta\Core\PreorderUndo;

/* ---------- 4.1.2: which pre-orders may be taken back (smoke 6771 does it against a database) ---------- */

$u6771Settings = unit_settings(['preorder_slot_minutes' => '30', 'preorder_no_show_minutes' => '30']);
$u6771May = fn (string $status, string $day, string $time, ?string $anonymised = null): bool => PreorderUndo::refusal($u6771Settings,
    ['status' => $status, 'pickup_day' => $day, 'pickup_time' => $time, 'anonymised_at' => $anonymised]) === null;
Clock::freeze('2026-12-18 12:00:00');
check('4.1.2 PreorderUndo::refusal – a hand-out at any time, "not collected" until the hourly job would mark it again (slot + 30 minutes), no other status, nothing anonymised', [
    $u6771May('handed', '2026-12-18', '11:30'), $u6771May('handed', '2026-11-01', '11:30'), $u6771May('no_show', '2026-12-18', '11:30'), $u6771May('no_show', '2026-12-18', '11:00'),
    $u6771May('no_show', '2026-12-17', '18:00'), $u6771May('new', '2026-12-19', '11:00'), $u6771May('ready', '2026-12-19', '11:00'), $u6771May('cancelled', '2026-12-19', '11:00'),
    $u6771May('handed', '2026-11-01', '11:30', '2026-12-01 00:00:00'), $u6771May('no_show', '2026-12-19', '11:30', '2026-12-18 00:00:00')],
    [true, true, true, false, false, false, false, false, false, false]);
Clock::freeze(null);
