<?php

declare(strict_types=1);

use Kaleta\Core\Attention;
use Kaleta\Core\EnquiryReply;
use Kaleta\Core\EnquiryWaiting;

/* ---------- 4.3.3: read enquiries without an answer are a row of their own on the dashboard (Core\Attention) ---------- */
$a433Now = strtotime('2026-12-21 12:00:00');
$a433Row = fn (array $facts): array => array_map(fn (array $r): array => [$r['state'], $r['kind'], $r['count'] ?? 0, $r['details'] ?? '', $r['url']], Attention::of($facts, $a433Now)['rows']);
check('4.3.3: the row stands right after the new enquiries, is neutral, says how long the oldest waits and leads to the list with exactly these',
    $a433Row(['enquiries' => 1, 'oldest' => '2026-12-21 11:00:00', 'unanswered' => 6, 'unanswered_oldest' => '2026-12-12 11:00:00', 'not_found' => 2]), [
        ['warning', 'not_found', 2, '', 'admin.php?module=redirects#nenalezeno'],
        ['neutral', 'enquiries', 1, '', 'admin.php?module=enquiries'],
        ['neutral', 'unanswered', 6, t('the oldest has waited %d days', 9), 'admin.php?module=enquiries&status=unanswered']]);
check('4.3.3: with it there is no "Everything is all right"; without it or for a person without Enquiries there is', [
    Attention::of(['enquiries' => 0, 'unanswered' => 1, 'unanswered_oldest' => '2026-12-21 11:00:00'], $a433Now)['calm'],
    Attention::of(['enquiries' => 0, 'unanswered' => 0, 'unanswered_oldest' => null], $a433Now)['calm'], Attention::of([], $a433Now)['calm']],
    [[], [t('Everything is all right.')], [t('Everything is all right.')]]);

$a433Replies = '[{"at":"2026-12-20 10:00:00","by":"Jana","text":"Hello [\"2026"}]';
$a433Back = EnquiryWaiting::withReturned($a433Replies, '2026-12-21 09:00:00');
check('4.3.3: the moment our turn came back stands before the replies – written again it is replaced, null takes it away, nobody reads it as a reply', [
    $a433Back, EnquiryWaiting::withReturned($a433Back, '2026-12-22 09:00:00'), EnquiryWaiting::withReturned($a433Back, null), EnquiryWaiting::withReturned(null, '2026-12-21 09:00:00'),
    EnquiryWaiting::withReturned('["2026-12-21 09:00:00"]', null), EnquiryReply::decode($a433Back) === EnquiryReply::decode($a433Replies), EnquiryReply::decode('["2026-12-21 09:00:00"]')], [
    '["2026-12-21 09:00:00",' . substr($a433Replies, 1), '["2026-12-22 09:00:00",' . substr($a433Replies, 1), $a433Replies, '["2026-12-21 09:00:00"]', null, true, []]);
