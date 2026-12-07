<?php

declare(strict_types=1);

use Kaleta\Core\Mailing;
use Kaleta\Core\Notifications;
use Kaleta\Core\RemoteBackup;
use Kaleta\Core\Scheduler;
use Kaleta\Fleet\Heartbeat;

/* ---------- 4.0.4 REL-3, REL-6: a file that cannot be copied off the server, and hosts where the visitor waits for the background jobs ---------- */

$u6120Note = fn (string $signature, int $tries): array => ['podpis' => $signature, 'pokusu' => $tries, 'kdy' => 1_800_000_000];
$u6120Pending = ['media/a' => '1:1', 'media/b' => '2:2', 'media/c' => '3:3', 'media/d' => '4:4'];
$u6120Notes = RemoteBackup::failedNotes(['nezkopirovano' => ['media/gone' => $u6120Note('9:9', 3), 'media/c' => $u6120Note('3:3', 1), 'media/a' => $u6120Note('1:1', 0),
    'media/b' => $u6120Note('2:2', 3), 'media/d' => $u6120Note('4:old', 3), 'media/x' => 'broken']], $u6120Pending);
check('4.0.4 REL-3: a failure is remembered only for the same size and time of a file still waiting', array_map(fn (array $n): int => $n['pokusu'], $u6120Notes), ['media/c' => 1, 'media/a' => 0, 'media/b' => 3]);
check('4.0.4 REL-3: the order – new and changed files, then the failed ones (longest waiting first); a given-up one is left out for a day after its last try', [
    array_keys(RemoteBackup::copyOrder($u6120Pending, $u6120Notes, 1_800_000_000 + 86399)), array_keys(RemoteBackup::copyOrder($u6120Pending, $u6120Notes, 1_800_000_000 + 86400))],
    [['media/d', 'media/c', 'media/a'], ['media/d', 'media/c', 'media/a', 'media/b']]);
check('4.0.4 REL-3: a manifest of 4.0.3 (no such key) has no failures', RemoteBackup::failedNotes(['cil' => 'x', 'soubory' => []], $u6120Pending), []);

$u6120State = fn (string $status): array => [RemoteBackup::copyState($status)['result'], RemoteBackup::copyState($status)['waiting'], RemoteBackup::copyState($status)['skipped'], RemoteBackup::pause($status)];
check('4.0.4 REL-3: the status – result, files waiting, files given up, seconds to the next background run', array_map($u6120State, [
    '', '2026-12-07 10:00|ok|0', '2026-12-07 10:00|ok|12', '2026-12-07 10:00|ok, 2 file(s) could not be copied|0', '2026-12-07 10:00|ok, 2 file(s) could not be copied|5',
    '2026-12-07 10:00|paused|7', '2026-12-07 10:00|The storage refused the upload (code 503).|7']), [
    ['', 0, 0, 3600], ['ok', 0, 0, 3600], ['ok', 12, 0, 0], ['skipped', 0, 2, 3600], ['skipped', 5, 2, 0], ['paused', 7, 0, 3600], ['failed', 7, 0, 300]]);

check('4.0.4 REL-3: S3 – a refusal (400, 403, 500) or a transfer broken midway may be the file; no connection, slow down, overload, a redirect and a full storage are the target', [
    RemoteBackup::s3FileRefused(400, 'KeyTooLongError', 0, true), RemoteBackup::s3FileRefused(403, 'AccessDenied', 0, true), RemoteBackup::s3FileRefused(500, '', 0, true), RemoteBackup::s3FileRefused(0, '', 28, true),
    RemoteBackup::s3FileRefused(0, '', 7, false), RemoteBackup::s3FileRefused(0, '', 28, false), RemoteBackup::s3FileRefused(0, '', 60, false), RemoteBackup::s3FileRefused(429, '', 0, true),
    RemoteBackup::s3FileRefused(503, 'SlowDown', 0, true), RemoteBackup::s3FileRefused(507, '', 0, true), RemoteBackup::s3FileRefused(301, '', 0, true), RemoteBackup::s3FileRefused(403, 'QuotaExceeded', 0, true)],
    [true, true, true, true, false, false, false, false, false, false, false, false]);
check('4.0.4 REL-3: FTPS – a refused name or folder or a transfer broken midway may be the file; the connection, sign-in, certificate, quota and a closing server are the target', [
    RemoteBackup::ftpsFileRefused(25, 553, true), RemoteBackup::ftpsFileRefused(9, 550, true), RemoteBackup::ftpsFileRefused(28, 150, true),
    RemoteBackup::ftpsFileRefused(28, 0, false), RemoteBackup::ftpsFileRefused(7, 0, false), RemoteBackup::ftpsFileRefused(67, 530, false), RemoteBackup::ftpsFileRefused(60, 234, false),
    RemoteBackup::ftpsFileRefused(25, 552, true), RemoteBackup::ftpsFileRefused(25, 452, true), RemoteBackup::ftpsFileRefused(55, 421, true)],
    [true, true, true, false, false, false, false, false, false, false]);

// what the fleet console hears: never green while files are missing from the copy
$u6120Offsite = fn (array $values): string => Heartbeat::offsite(unit_settings_over_defaults($values + ['remote_backup' => 's3', 'backup_host' => 's3.example.com', 'remote_backup_status' => '2026-12-07 03:00|ok']), 'confirmed')['status'];
check('4.0.4 REL-3: the heartbeat – files that could not be copied, or a failed copy of them, are "failing"; a media copy switched off does not count', [
    $u6120Offsite(['remote_media_status' => '2026-12-07 10:00|ok|3', 'remote_private_status' => '2026-12-07 10:00|paused|3']),
    $u6120Offsite(['remote_media_status' => '2026-12-07 10:00|ok, 1 file(s) could not be copied|0']),
    $u6120Offsite(['remote_private_status' => '2026-12-07 10:00|ok, 1 file(s) could not be copied|0']),
    $u6120Offsite(['remote_private_status' => '2026-12-07 10:00|The storage refused the upload (code 503).|4']),
    $u6120Offsite(['remote_media_status' => '2026-12-07 10:00|ok, 1 file(s) could not be copied|0', 'backup_media' => '0'])],
    ['ok', 'failing', 'failing', 'failing', 'ok']);

// REL-6
check('4.0.4 REL-6: a visit gets 8 s as before where the answer is sent first, 2 s where the visitor waits', [Notifications::visitBudget(true), Notifications::visitBudget(false)], [8.0, 2.0]);
check('4.0.4 REL-6: only the copy of the files is left to cron, and only where the visitor would wait',
    [Scheduler::leftToCron('media_sync', true), Scheduler::leftToCron('media_sync', false), array_values(array_filter(array_keys(Scheduler::JOBS), fn (string $job): bool => Scheduler::leftToCron($job, false)))], [false, true, ['media_sync']]);
check('4.0.4 REL-6: cron is asked for only where the visitor waits and no cron ran lately', [
    Notifications::cronNeeded(true, 0, 1_800_000_000), Notifications::cronNeeded(false, 0, 1_800_000_000),
    Notifications::cronNeeded(false, 1_800_000_000 - Mailing::CRON_MINUTES * 60 + 5, 1_800_000_000), Notifications::cronNeeded(false, 1_800_000_000 - Mailing::CRON_MINUTES * 60 - 5, 1_800_000_000)],
    [false, true, false, true]);
