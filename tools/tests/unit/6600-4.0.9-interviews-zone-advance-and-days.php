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

// 4.0.10: a failure after a time zone change is recorded under a known event type (the behaviour: smoke 6600)
check('4.0.10 zone: the interview step\'s failure has a known event type', isset(Kaleta\Core\Events::TYPES['interviews.zone_failed']), true);
