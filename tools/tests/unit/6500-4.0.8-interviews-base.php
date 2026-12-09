<?php

declare(strict_types=1);

/* ---------- 4.0.8: interviews – which e-mail is due, what it does to the status, who reads what ---------- */
use Kaleta\Core\Applications;
use Kaleta\Core\Clock;
use Kaleta\Core\InterviewMail;
use Kaleta\Core\Interviews;

$i408Kind = fn (string $status, int $sequence, ?int $known, ?string $told): ?string => InterviewMail::kind(['status' => $status, 'sequence' => $sequence, 'known_sequence' => $known, 'told_state' => $told]);
check('4.0.8 kind: a planned interview – never told, told, marked as known, moved after that, the first e-mail withdrawn (and moved), failed, a change failed after a delivered invitation', [
    $i408Kind('planned', 0, null, null), $i408Kind('planned', 0, 0, 'sent'), $i408Kind('planned', 2, 2, 'known'), $i408Kind('planned', 1, 0, 'sent'),
    $i408Kind('planned', 1, null, null), $i408Kind('planned', 0, null, 'failed'), $i408Kind('planned', 1, 0, 'failed')],
    ['invitation', null, null, 'change', 'invitation', 'invitation', 'change']);
check('4.0.8 kind: a cancelled interview – never told, told before, the invitation failed (it may have arrived), the cancellation told, the cancellation failed', [
    $i408Kind('cancelled', 1, null, null), $i408Kind('cancelled', 1, 0, 'sent'), $i408Kind('cancelled', 1, null, 'failed'), $i408Kind('cancelled', 1, 1, 'sent'), $i408Kind('cancelled', 1, 0, 'failed')],
    [null, 'cancellation', 'cancellation', null, 'cancellation']);
$i408After = [];
foreach (InterviewMail::KINDS as $i408K) {
    $i408After[$i408K] = array_filter(array_combine(Applications::STATUSES, array_map(fn (string $s): ?string => InterviewMail::statusAfter($i408K, $s), Applications::STATUSES)));
}
check('4.0.8 statusAfter: only an invitation moves, and only a new or reviewed application', $i408After,
    ['invitation' => ['new' => 'invited', 'reviewed' => 'invited'], 'change' => [], 'cancellation' => []]);

// the reads, on the columns of schema.sql they name (the real databases: smoke 6500)
$i408Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
$i408Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
(new ReflectionProperty($i408Db, 'pdo'))->setValue($i408Db, $i408Pdo);
$i408Pdo->exec('CREATE TABLE ka_applications (id INTEGER, status TEXT, assignee_id INTEGER, job_item_id INTEGER, job_title TEXT, language TEXT, name TEXT, email TEXT)');
$i408Pdo->exec('CREATE TABLE ka_interviews (id INTEGER, application_id INTEGER, starts_at TEXT, ends_at TEXT, place TEXT, video_url TEXT, status TEXT, sequence INTEGER, known_sequence INTEGER, told_sequence INTEGER, told_state TEXT, told_at TEXT)');
$i408Pdo->exec('CREATE TABLE ka_interview_people (id INTEGER, interview_id INTEGER, user_id INTEGER)');
$i408Pdo->exec("INSERT INTO ka_applications VALUES (1, 'new', NULL, 7, 'Welder', 'en', 'Olivia Hart', 'olivia@example.com'), (2, 'rejected', 5, NULL, '', '', 'Tom Reed', ''), (3, 'invited', NULL, 8, 'Driver', '', 'Ann Lee', '')");
$i408Pdo->exec("INSERT INTO ka_interviews VALUES (11, 1, '2027-01-13 10:00:00', '2027-01-13 11:00:00', 'Office', '', 'planned', 1, 0, 0, 'sent', NULL), (12, 1, '2027-01-12 09:00:00', '2027-01-12 10:00:00', 'Office', '', 'planned', 0, NULL, NULL, NULL, NULL),
    (13, 1, '2027-01-14 09:00:00', '2027-01-14 10:00:00', '', '', 'cancelled', 1, NULL, NULL, NULL, NULL), (14, 2, '2027-01-12 14:00:00', '2027-01-12 15:00:00', '', '', 'planned', 0, NULL, NULL, NULL, NULL),
    (15, 3, '2027-01-18 00:00:00', '2027-01-18 01:00:00', '', '', 'planned', 0, NULL, NULL, NULL, NULL)");
$i408Pdo->exec('INSERT INTO ka_interview_people VALUES (1, 11, 9), (2, 11, 5), (3, 12, 5), (4, 13, 5), (5, 14, 5), (6, 15, 6)');
$i408Ids = fn (array $rows): array => array_column($rows, 'id');
$i408One = Interviews::find($i408Db, 11);
check('4.0.8 reads: an interview comes with its application, its day and the people in the order they were added; NULL stays NULL; a wrong number is null', [
    $i408One['name'] ?? null, $i408One['job_title'] ?? null, $i408One['status'] ?? null, $i408One['application_status'] ?? null, $i408One['date'] ?? null, $i408One['people'] ?? null,
    Interviews::find($i408Db, 12)['known_sequence'] ?? 'null', InterviewMail::kind($i408One ?? []), Interviews::find($i408Db, 99), $i408Ids(Interviews::of($i408Db, 1)), Interviews::of($i408Db, 99)],
    ['Olivia Hart', 'Welder', 'planned', 'new', '2027-01-13', [9, 5], 'null', 'change', null, [12, 11, 13], []]);
check('4.0.8 reads: between takes the first moment and not the last, leaves cancelled ones out unless asked, and filters by position, no position and person', [
    $i408Ids(Interviews::between($i408Db, '2027-01-11', '2027-01-18 00:00:00')), $i408Ids(Interviews::between($i408Db, '2027-01-12 09:00:00', '2027-01-19', cancelled: true)),
    $i408Ids(Interviews::between($i408Db, '2027-01-11', '2027-01-25', '7')), $i408Ids(Interviews::between($i408Db, '2027-01-11', '2027-01-25', 'none')),
    $i408Ids(Interviews::between($i408Db, '2027-01-11', '2027-01-25', '', 9)), $i408Ids(Interviews::between($i408Db, '2027-01-11', '2027-01-25', '8', 5))],
    [[12, 14, 11], [12, 14, 11, 13, 15], [12, 11], [14], [11], []]);
Clock::freeze('2027-01-12 09:30:00');
$i408Mine = [$i408Ids(Interviews::forUser($i408Db, 5, true)), Interviews::forUser($i408Db, 5, true)[1]['name'] ?? null];
$i408Blind = Interviews::forUser($i408Db, 5, false);
Clock::freeze('2027-01-12 10:00:00');
$i408Later = $i408Ids(Interviews::forUser($i408Db, 5, true));
Clock::freeze(null);
check('4.0.8 reads: My work has the planned ones of undecided applications until they end, the soonest first; without the section a row holds the time, place and position and nothing of the applicant',
    [$i408Mine, $i408Ids($i408Blind), array_keys($i408Blind[1] ?? []), $i408Later],
    [[[12, 11], 'Olivia Hart'], [12, 11], ['id', 'application_id', 'starts_at', 'ends_at', 'place', 'video_url', 'job_title', 'date'], [11]]);
