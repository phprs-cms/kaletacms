<?php

declare(strict_types=1);

/* ---------- 4.0.8 review: an interview cancelled with its deleted application, an MCP reply as it goes ---------- */
use Kaleta\Core\ApplicationReplies;
use Kaleta\Core\EnquiryReply;
use Kaleta\Core\Inbox;

$r408Place = Inbox::accountPlace('interview_removed', Inbox::excerpt('2027-01-12 10:00 Welder M'));
[$r408Subject, $r408Text] = Inbox::mail(unit_settings(['site_language' => 'en']), ['jazyk' => 'en'], ['kind' => 'interview_removed', 'actor_name' => 'Jana', 'excerpt' => '2027-01-12 10:00 Welder M'], $r408Place, 'https://example.com/n', 'https://example.com/a');
[, $r408Digest] = Inbox::digest(unit_settings(['site_language' => 'en']), ['jazyk' => 'en'], [['kind' => 'interview_removed', 'actor_name' => '', 'excerpt' => '2027-01-12 10:00 Welder M', 'url' => 'https://example.com/n', 'place' => $r408Place]], 'https://example.com/i', 'https://example.com/a');
check('4.0.8 review: an interview cancelled with its deleted application – a kind of its own (fits the column), its place from the notice itself (start and position, My work), never quoted raw; nothing else gets such a place', [
    in_array('interview_removed', Inbox::KINDS, true) && strlen('interview_removed') <= 20, $r408Place,
    Inbox::accountPlace('interview_removed', '2027-01-12 10:00')['title'] ?? null, Inbox::accountPlace('interview_removed', 'Welder'), Inbox::accountPlace('interview_cancelled', '2027-01-12 10:00 Welder'),
    Inbox::what('interview_removed', 'Jana'), str_contains($r408Subject, '10:00') && str_contains($r408Subject, 'Welder M') && str_contains($r408Subject, '2027'),
    str_contains($r408Text, '“2027-01-12'), str_contains($r408Digest, '“2027-01-12'), str_contains($r408Digest, 'Welder M'),
    Inbox::quotes('interview_removed'), Inbox::quotes('assigned'), Inbox::quotes('comment'), str_contains(Inbox::where(Inbox::accountPlace('interview_removed', '2027-01-12 10:00')), t('no position'))],
    [true, ['kind' => 'interview', 'id' => 0, 'title' => 'Welder M', 'starts_at' => '2027-01-12 10:00:00', 'path' => 'admin.php?module=my_work'],
        '', null, null, 'An interview you take part in is cancelled – the application was removed', true, false, false, true, false, false, true, true]);

$r408Refused = function (string $subject, string $text): string {
    try {
        ApplicationReplies::cleanForSending($subject, $text);
        return 'sent';
    } catch (\InvalidArgumentException $e) {
        return $e->getMessage();
    }
};
check('4.0.8 review: an MCP reply is cleaned as it will go (one-line subject, \n line ends, trimmed) and refused when too long, never cut after the yes', [
    ApplicationReplies::cleanForSending("  Interview\x01\x02on Monday \r\n", "\r\n Dear Olivia,\r\nsee you.  \r\n"),
    $r408Refused(str_repeat('s', EnquiryReply::MAX_SUBJECT), str_repeat('t', EnquiryReply::MAX_TEXT)),
    $r408Refused(str_repeat('s', EnquiryReply::MAX_SUBJECT + 1), 'Hello'), $r408Refused('Hi', str_repeat('t', EnquiryReply::MAX_TEXT + 1)),
    $r408Refused('Hi', '   ' . str_repeat('t', EnquiryReply::MAX_TEXT) . "\n\n")],
    [['Interview on Monday', "Dear Olivia,\nsee you."], 'sent', 'The subject is 201 characters long – at most 200 go out. Shorten it.',
        'The text is 10001 characters long – at most 10000 go out. Shorten it.', 'sent']);
