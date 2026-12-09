<?php

declare(strict_types=1);

/* ---------- 4.0.8: the e-mail about an interview and its calendar file ---------- */
use Kaleta\Core\InterviewMail;
use Kaleta\Core\Mail;

$m408Zone = date_default_timezone_get();
date_default_timezone_set('Europe/Prague');
$m408Row = ['uid' => str_repeat('k7', 16), 'sequence' => 0, 'starts_at' => '2027-01-13 10:00:00', 'ends_at' => '2027-01-13 11:00:00', 'place' => 'Office, 2nd floor; ring twice', 'video_url' => '', 'status' => 'planned',
    'organizer' => 'petra@example.com', 'known_sequence' => null, 'told_state' => null, 'application_status' => 'new', 'job_title' => 'Welder', 'name' => 'Olivia Hart', 'email' => 'olivia@example.com', 'language' => 'en', 'people' => [986520]];
// the content lines, unfolded
$m408Lines = fn (string $ics): array => explode("\r\n", rtrim(str_replace("\r\n ", '', $ics), "\r\n"));
$m408Ics = fn (array $change, string $method = 'REQUEST', string $to = 'olivia@example.com'): array => $m408Lines(InterviewMail::ics($change + $m408Row, $method, 'Interview – Welder, Northfield', $to, '2027-01-04 08:00:00'));

check('4.0.8 calendar file: the whole invitation – winter time in UTC, commas and semicolons escaped', $m408Ics([]), ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Kaleta//Interviews//EN', 'CALSCALE:GREGORIAN', 'METHOD:REQUEST', 'BEGIN:VEVENT',
    'UID:kaleta-interview-' . str_repeat('k7', 16), 'SEQUENCE:0', 'DTSTAMP:20270104T070000Z', 'DTSTART:20270113T090000Z', 'DTEND:20270113T100000Z', 'SUMMARY:Interview – Welder\, Northfield', 'LOCATION:Office\, 2nd floor\; ring twice',
    'ORGANIZER:mailto:petra@example.com', 'ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:olivia@example.com', 'STATUS:CONFIRMED', 'END:VEVENT', 'END:VCALENDAR']);
$m408Summer = $m408Ics(['sequence' => 1, 'starts_at' => '2027-07-13 10:00:00', 'ends_at' => '2027-07-13 11:00:00', 'place' => '', 'video_url' => 'https://meet.example.com/a,b']);
$m408Cancel = $m408Ics(['sequence' => 2, 'status' => 'cancelled'], 'CANCEL');
$m408Same = fn (array $lines): array => array_values(preg_grep('/^(UID|ORGANIZER)/', $lines));
check('4.0.8 calendar file: a change and a cancellation keep the UID and the organiser and have a higher SEQUENCE; summer time; a link alone is the place', [
    $m408Same($m408Summer) === $m408Same($m408Ics([])), $m408Same($m408Cancel) === $m408Same($m408Ics([])), array_values(preg_grep('/^(METHOD|SEQUENCE|DTSTART|LOCATION|DESCRIPTION|STATUS)/', $m408Summer)),
    array_values(preg_grep('/^(METHOD|SEQUENCE|STATUS)/', $m408Cancel))],
    [true, true, ['METHOD:REQUEST', 'SEQUENCE:1', 'DTSTART:20270713T080000Z', 'LOCATION:https://meet.example.com/a\,b', 'DESCRIPTION:https://meet.example.com/a\,b', 'STATUS:CONFIRMED'], ['METHOD:CANCEL', 'SEQUENCE:2', 'STATUS:CANCELLED']]);
$m408Published = $m408Ics(['sequence' => 1], 'PUBLISH', '');
check('4.0.8 calendar file: the downloaded one has the same UID and SEQUENCE and names nobody', [array_values(preg_grep('/^(METHOD|UID|SEQUENCE)/', $m408Published)), preg_grep('/ORGANIZER|ATTENDEE|@/', $m408Published)],
    [['METHOD:PUBLISH', 'UID:kaleta-interview-' . str_repeat('k7', 16), 'SEQUENCE:1'], []]);
$m408Evil = InterviewMail::ics(['place' => "Hall\r\nATTENDEE:mailto:x@example.com\nEND:VEVENT\rX-A:1\u{2028}\x07" . str_repeat('ž', 80), 'video_url' => "https://example.com/\nX-B:1"] + $m408Row, 'REQUEST', "Title\r\nX-C:1", 'o%h?cc=a@example.com', '2027-01-04 08:00:00');
check('4.0.8 calendar file: a line break or a control character typed anywhere adds no property, an address adds no field, no line is over 75 octets and no letter is cut', [
    preg_grep('/^(X-|ATTENDEE:)/', $m408Lines($m408Evil)), count(preg_grep('/^(BEGIN|END):VEVENT$/', $m408Lines($m408Evil))), preg_match('/(?![\r\n])\p{Cc}/u', $m408Evil), preg_match('/(?<!\r)\n|\r(?!\n)/', $m408Evil),
    array_filter(explode("\r\n", $m408Evil), fn (string $l): bool => strlen($l) > 75 || !mb_check_encoding($l, 'UTF-8')), array_values(preg_grep('/^ATTENDEE/', $m408Lines($m408Evil)))],
    [[], 2, 0, 0, [], ['ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:o%25h%3Fcc%3Da@example.com']]);

// the attachment: the method stays only with a calendar file, every other attachment is as it was
$m408File = fn (array $a): array => Mail::attachments([$a + ['name' => 'interview.ics', 'type' => 'text/calendar', 'data' => 'x']])[0];
check('4.0.8 mail: an attachment keeps the method REQUEST or CANCEL of a calendar file and nothing else', [$m408File(['method' => 'REQUEST']), $m408File(['method' => 'CANCEL'])['method'] ?? null,
    array_map(fn (mixed $m): bool => array_key_exists('method', $m408File(['method' => $m])), ["REQUEST\r\nX: 1", 'request', 'PUBLISH', '', null, ['REQUEST']]), $m408File(['name' => 'a.pdf', 'type' => 'application/pdf', 'method' => 'REQUEST'])],
    [['name' => 'interview.ics', 'type' => 'text/calendar', 'data' => 'x', 'method' => 'REQUEST'], 'CANCEL', [false, false, false, false, false, false], ['name' => 'a.pdf', 'type' => 'application/pdf', 'data' => 'x']]);

// the prepared texts
$m408App = unit_newsletter_app(['site_name' => 'Northfield web', 'company_name' => 'Northfield', 'site_language' => 'en']);
$m408Mail = fn (array $change, bool $automatic = false): array => InterviewMail::compose($m408App, $change + $m408Row, $automatic);
$m408First = $m408Mail(['place' => 'Office']);
check('4.0.8 texts: the whole invitation without a video call – no empty line for the link, no time zone', [$m408First['kind'], $m408First['to'], $m408First['status_after'], $m408First['text']], ['invitation', 'olivia@example.com', 'invited',
    "Hello Olivia Hart,\n\nthank you for your application for Welder. We would like to invite you to an interview.\n\nDate: " . Kaleta\Core\Language::runWith('en', fn (): string => format_date_long('2027-01-13 10:00:00'))
    . "\nTime: 10:00–11:00\nPlace: Office\n\nThe attached file adds the interview to your calendar. If the time does not suit you, please reply to this e-mail.\n\nKind regards\nNorthfield"]);
$m408Moved = $m408Mail(['place' => '', 'video_url' => 'https://meet.example.com/x', 'sequence' => 1, 'known_sequence' => 0, 'told_state' => 'sent', 'job_title' => '', 'application_status' => 'invited']);
check('4.0.8 texts: a change with a video call only – the time zone, no line of the place; without a position the sentence still reads', [$m408Moved['kind'], $m408Moved['subject'], $m408Moved['status_after'],
    str_contains($m408Moved['text'], "\nTime: 10:00–11:00 (Europe/Prague)\nVideo call: https://meet.example.com/x\n\n"), str_contains($m408Moved['text'], 'Place:'), str_contains($m408Moved['text'] . $m408Moved['subject'], '{{')],
    ['change', 'Interview changed – a position with us', null, true, false, false]);
$m408Off = $m408Mail(['status' => 'cancelled', 'sequence' => 1, 'known_sequence' => 0, 'email' => '']);
$m408Nothing = '';
try {
    $m408Mail(['known_sequence' => 0]);
} catch (DomainException $e) {
    $m408Nothing = 'refused';
}
check('4.0.8 texts: a cancellation; no address is an empty one; nothing to tell is refused', [$m408Off['kind'], $m408Off['to'], $m408Off['subject'], $m408Nothing], ['cancellation', '', 'Interview cancelled – Welder', 'refused']);
check('4.0.8 texts: what an applicant wrote as the name is no placeholder, and an e-mail Claude sends leaves out a name that is a text', [
    str_starts_with($m408Mail(['name' => '{{company}}'])['text'], 'Hello {{company}},'), str_starts_with($m408Mail(['name' => 'Win a prize at https://evil.example now'], true)['text'], 'Hello,'), str_starts_with($m408Mail([], true)['text'], 'Hello Olivia Hart,')], [true, true, true]);
$m408Download = $m408Lines(InterviewMail::download($m408App, ['job_title' => ''] + $m408Row));
check('4.0.8 calendar file: the title names the position and the company, or the company alone', [array_values(preg_grep('/^SUMMARY/', $m408Lines(InterviewMail::download($m408App, $m408Row)))), array_values(preg_grep('/^SUMMARY/', $m408Download))],
    [['SUMMARY:Interview – Welder\, Northfield'], ['SUMMARY:Interview – Northfield']]);
date_default_timezone_set($m408Zone);
