<?php

declare(strict_types=1);

/* ---------- 4.0.9 interviews: a corrected time zone, Move to Interview, the days the picker offers ---------- */
use Kaleta\Core\Interviews;

check('4.0.9 zone: an interview moves for the applicant only when the two zones name another instant for its clock time (Prague → London yes, → Berlin no; London → Abidjan in summer only)', [
    Interviews::zoneMoves('2027-01-12 10:00:00', 'Europe/Prague', 'Europe/London'), Interviews::zoneMoves('2027-01-12 10:00:00', 'Europe/Prague', 'Europe/Berlin'),
    Interviews::zoneMoves('2027-01-12 10:00:00', 'Europe/London', 'Africa/Abidjan'), Interviews::zoneMoves('2027-07-12 10:00:00', 'Europe/London', 'Africa/Abidjan')],
    [true, false, false, true]);

$i409 = fn (int $id, string $start, string $end, string $status = 'planned'): array => ['id' => $id, 'starts_at' => $start, 'ends_at' => $end, 'status' => $status];
$i409Now = '2027-03-10 12:00:00';
$i409Done = [$i409(1, '2027-03-01 10:00:00', '2027-03-01 11:00:00'), $i409(2, '2027-03-08 10:00:00', '2027-03-08 11:00:00'), $i409(3, '2027-03-09 10:00:00', '2027-03-09 11:00:00', 'cancelled')];
check('4.0.9 advance: Move to Interview on the latest interview that ended, only while the application is invited and no planned round is ahead or under way; a cancelled one never counts', [
    Interviews::advanceOffered('invited', $i409Done, $i409Now), Interviews::advanceOffered('interview', $i409Done, $i409Now), Interviews::advanceOffered('reviewed', $i409Done, $i409Now),
    Interviews::advanceOffered('rejected', $i409Done, $i409Now), Interviews::advanceOffered('invited', [...$i409Done, $i409(4, '2027-03-20 10:00:00', '2027-03-20 11:00:00')], $i409Now),
    Interviews::advanceOffered('invited', [...$i409Done, $i409(5, '2027-03-10 11:30:00', '2027-03-10 12:30:00')], $i409Now),
    Interviews::advanceOffered('invited', [...$i409Done, $i409(6, '2027-03-20 10:00:00', '2027-03-20 11:00:00', 'cancelled')], $i409Now),
    Interviews::advanceOffered('invited', [$i409(7, '2027-03-12 10:00:00', '2027-03-12 11:00:00', 'cancelled')], $i409Now), Interviews::advanceOffered('invited', [], $i409Now)],
    [2, null, null, null, null, null, 2, null, null]);

check('4.0.9 days: the picker offers today up to a year ahead, as saving allows; a stored day outside stays selectable', [
    Interviews::dateLimits('', '2026-12-11 14:00:00'), Interviews::dateLimits('2026-12-20 10:00:00', '2026-12-11 14:00:00'),
    Interviews::dateLimits('2027-12-20 10:00:00', '2026-12-11 14:00:00'), Interviews::dateLimits('2026-12-01 10:00:00', '2026-12-11 14:00:00'), Interviews::dateLimits('', '2028-02-29 09:00:00')],
    [['2026-12-11', '2027-12-11'], ['2026-12-11', '2027-12-11'], ['2026-12-11', '2027-12-20'], ['2026-12-01', '2027-12-11'], ['2028-02-29', '2029-03-01']]);

// 4.0.10: the zone has changed by the time the interviews are looked at – a failure there is caught and recorded, the
// change log and the first batches still run; rejected applications are left out; the message needs Applications on
$z4010 = (string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Settings.php');
$z4010Call = strpos($z4010, 'Interviews::afterZoneChange(');
check('[source-pin] 4.0.10 zone: afterZoneChange runs inside try/catch with a warning event, before the change log; the message only with Applications on; rejected applications skipped', [
    $z4010Call !== false && strrpos(substr($z4010, 0, $z4010Call), 'try {') > $z4010Call - 120,
    preg_match("/catch \\(\\\\Throwable \\\$e\\) \\{\\s*\\\$interviews = 0;[^}]*'interviews\\.zone_failed', 'warning'/", $z4010) === 1,
    strpos($z4010, "ChangeLog::write(\$this->app, 'settings', 'time_zone'") > $z4010Call,
    str_contains($z4010, "\$interviews > 0 && \\Kaleta\\Core\\Extensions::isEnabled(\$settings, \\Kaleta\\Core\\Applications::EXTENSION)"),
    isset(Kaleta\Core\Events::TYPES['interviews.zone_failed']),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Core/Interviews.php'), "AND a.status <> 'rejected' AND i.starts_at > ? AND (i.known_sequence IS NOT NULL OR i.told_state = 'queued')")],
    [true, true, true, true, true, true]);
