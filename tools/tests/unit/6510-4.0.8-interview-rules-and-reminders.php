<?php

declare(strict_types=1);

/* ---------- 4.0.8 lane A: interviews – counting an invitation, the reminder's window, the week, what the applicant knows, the bell ---------- */
use Kaleta\Core\ApplicationCounts;
use Kaleta\Core\Inbox;
use Kaleta\Core\Interviews;

$i408aHistory = fn (array $moves): string => (string) json_encode(array_map(fn (array $m): array => ['at' => $m[0], 'by' => 1, 'from' => '', 'to' => $m[1]], $moves));
check('4.0.8 counting: invited counts in interview once per application; interview only when never invited (once per month as before); offer, hired and rejected as before', [
    ApplicationCounts::column('invited', null, '2027-01-12 10:00:00'),
    ApplicationCounts::column('interview', $i408aHistory([['2027-01-12 10:00:00', 'invited']]), '2027-02-03 10:00:00'),
    ApplicationCounts::column('invited', $i408aHistory([['2026-11-02 10:00:00', 'invited'], ['2026-11-05 10:00:00', 'reviewed']]), '2027-01-12 10:00:00'),
    ApplicationCounts::column('interview', null, '2027-01-12 10:00:00'),
    ApplicationCounts::column('interview', $i408aHistory([['2027-01-05 10:00:00', 'interview']]), '2027-01-12 10:00:00'),
    ApplicationCounts::column('interview', $i408aHistory([['2026-12-05 10:00:00', 'interview']]), '2027-01-12 10:00:00'),
    ApplicationCounts::column('invited', $i408aHistory([['2027-01-05 10:00:00', 'interview']]), '2027-01-12 10:00:00'),
    ApplicationCounts::column('hired', $i408aHistory([['2027-01-05 10:00:00', 'invited']]), '2027-01-12 10:00:00'),
    ApplicationCounts::column('reviewed', null, '2027-01-12 10:00:00'), ApplicationCounts::column('new', '', '2027-01-12 10:00:00')],
    ['interview', null, null, 'interview', null, 'interview', null, 'hired', null, null]);
$i408aMixed = $i408aHistory([['2027-01-12 10:00:00', 'reviewed'], ['2027-01-20 10:00:00', 'invited'], ['2027-02-03 10:00:00', 'interview'], ['2027-02-10 10:00:00', 'rejected']]);
$i408aOld = $i408aHistory([['2027-01-05 10:00:00', 'interview'], ['2027-01-07 10:00:00', 'invited'], ['2027-02-02 10:00:00', 'interview']]);
check('4.0.8 counting from the history (the monthly report without stored counts): invited in January and interviewed in February is one, in January; interview, then invited adds nothing; without an invitation each month as before', [
    ApplicationCounts::columnsIn($i408aMixed, '2027-01-01 00:00:00', '2027-02-01 00:00:00'), ApplicationCounts::columnsIn($i408aMixed, '2027-02-01 00:00:00', '2027-03-01 00:00:00'),
    ApplicationCounts::columnsIn($i408aOld, '2027-01-01 00:00:00', '2027-02-01 00:00:00'), ApplicationCounts::columnsIn($i408aOld, '2027-02-01 00:00:00', '2027-03-01 00:00:00'),
    ApplicationCounts::columnsIn('', '2027-01-01 00:00:00', '2027-02-01 00:00:00')],
    [['interview'], ['rejected'], ['interview'], [], []]);

check('4.0.8 reminder: from 07:00 of the day before – over a month, a year and the night the clocks change', [
    Interviews::reminderFrom('2027-01-12 10:00:00'), Interviews::reminderFrom('2027-03-01 06:30:00'), Interviews::reminderFrom('2027-01-01 08:00:00'),
    Interviews::reminderFrom('2027-03-28 09:00:00'), Interviews::reminderFrom('2027-10-31 00:15:00')],
    ['2027-01-11 07:00:00', '2027-02-28 07:00:00', '2026-12-31 07:00:00', '2027-03-27 07:00:00', '2027-10-30 07:00:00']);

$i408aWeek = Interviews::week([['id' => 5, 'date' => '2027-01-01'], ['id' => 6, 'date' => '2026-12-28'], ['id' => 7, 'date' => '2027-01-04']], '2027-01-01', '2026-12-31');
$i408aWrong = Interviews::week([], '2027-02-30', '2027-01-13');
check('4.0.8 week: from Monday over New Year, today marked, the events on their days, the weeks before and after; a wrong day falls back to the week of today', [
    $i408aWeek['from'], $i408aWeek['to'], $i408aWeek['previous'], $i408aWeek['next'], count($i408aWeek['weeks']), array_column($i408aWeek['weeks'][0], 'day'),
    array_keys(array_filter(array_column($i408aWeek['weeks'][0], 'today'))), array_map(fn (array $d): array => array_column($d['events'], 'id'), $i408aWeek['weeks'][0]),
    [$i408aWrong['from'], $i408aWrong['to']], Interviews::week([], 'next monday', '2027-01-13')['from']],
    ['2026-12-28', '2027-01-03', '2026-12-21', '2027-01-04', 1, [28, 29, 30, 31, 1, 2, 3], [3], [[6], [], [], [], [5], [], []], ['2027-01-11', '2027-01-17'], '2027-01-11']);

$i408aState = fn (string $status, int $sequence, ?int $known, ?string $told, ?int $toldSequence = null): string
    => Interviews::applicantState(['status' => $status, 'sequence' => $sequence, 'known_sequence' => $known, 'told_state' => $told, 'told_sequence' => $toldSequence]);
check('4.0.8 what the applicant knows: never told, waiting, sent, marked as known, an older state, the invitation failed, the change failed after a delivered invitation, a first e-mail withdrawn by a move', [
    $i408aState('planned', 0, null, null), $i408aState('planned', 0, null, 'queued', 0), $i408aState('planned', 0, 0, 'sent', 0), $i408aState('planned', 1, 1, 'known', 1),
    $i408aState('planned', 2, 0, 'sent', 0), $i408aState('planned', 0, null, 'failed', 0), $i408aState('planned', 1, 0, 'failed', 1), $i408aState('planned', 1, null, null, 0)],
    ['no', 'queued', 'sent', 'known', 'outdated', 'failed', 'failed', 'no']);
check('4.0.8 what the applicant knows of a cancelled interview: never heard of it, does not know it was cancelled, told of the cancellation, the cancellation failed; the label says nothing of one they never heard of', [
    $i408aState('cancelled', 1, null, null), $i408aState('cancelled', 1, 0, 'sent', 0), $i408aState('cancelled', 1, 1, 'sent', 1), $i408aState('cancelled', 1, 0, 'failed', 1),
    Interviews::applicantLabel(['status' => 'cancelled', 'sequence' => 1, 'known_sequence' => null, 'told_state' => null]),
    Interviews::applicantLabel(['status' => 'cancelled', 'sequence' => 1, 'known_sequence' => 0, 'told_state' => 'sent', 'told_sequence' => 0]),
    Interviews::applicantLabel(['status' => 'planned', 'sequence' => 0, 'known_sequence' => null, 'told_state' => null]),
    Interviews::applicantLabel(['status' => 'planned', 'sequence' => 1, 'known_sequence' => 0, 'told_state' => 'sent', 'told_sequence' => 0])],
    ['no', 'outdated', 'sent', 'failed', '', 'The applicant does not know it was cancelled yet', 'The applicant has not been invited yet', 'The applicant does not know about the change yet']);

$i408aPlace = ['kind' => 'interview', 'id' => 5, 'title' => 'Welder', 'starts_at' => '2027-01-12 10:00:00', 'path' => 'admin.php?module=my_work#interview-5'];
$i408aWhere = Inbox::where($i408aPlace);
[$i408aSubject, $i408aText] = Inbox::mail(unit_settings(['site_language' => 'en']), ['jazyk' => 'en'], ['kind' => 'interview_due', 'actor_name' => '', 'excerpt' => ''], $i408aPlace, 'https://example.com/n', 'https://example.com/a');
check('4.0.8 bell: an interview is a target of its own; its place names the start and the position (no position too), the reminder its subject – never more; a colleague added, moved or cancelled', [
    Inbox::parse('interview:12'), Inbox::parse('interview:0'), str_contains($i408aWhere, 'Welder') && str_contains($i408aWhere, '10:00') && str_contains($i408aWhere, '2027'),
    str_contains(Inbox::where(['title' => ''] + $i408aPlace), t('no position')), str_contains($i408aSubject, 'Welder') && str_contains($i408aSubject, '10:00'),
    str_contains($i408aText, 'admin.php') || str_contains($i408aText, 'https://example.com/n'), Inbox::what('interview_due', ''), Inbox::what('interview_added', 'Jana'),
    Inbox::what('interview_moved', 'Jana'), Inbox::what('interview_cancelled', 'Jana'), Inbox::what('reply_failed', ''),
    array_values(array_intersect(Interviews::NOTICES, Inbox::KINDS)) === Interviews::NOTICES, array_intersect(Interviews::NOTICES, Inbox::STAND_IN_KINDS)],
    [['interview', 12], null, true, true, true, true, 'An interview is coming up', 'Jana added you to an interview', 'Jana moved an interview you take part in',
        'Jana cancelled an interview you take part in', 'An e-mail could not be delivered', true, []]);
