<?php

declare(strict_types=1);

use Kaleta\Core\Attention;

/* ---------- 4.5.0: one list "Waiting for you" on the dashboard and the line about visits (Front\Stats::lastWeek) ---------- */
$a450Now = strtotime('2026-12-23 12:00:00');
$a450Request = fn (int $id): array => ['id' => $id, 'title' => 'Request ' . $id, 'state' => 'review', 'words' => 'Ready for review', 'updated_at' => '2026-12-22 09:30:00'];
$a450Pending = fn (string $kind, int $count, array $examples = []): array => ['kind' => $kind, 'label' => $kind === 'news_drafts' ? 'News drafts to publish' : 'Pages with unpublished changes', 'count' => $count, 'url' => 'admin.php?x=' . $kind, 'examples' => $examples];
$a450Rows = fn (array $facts): array => Attention::of($facts, $a450Now)['rows'];
$a450Kinds = fn (array $facts): array => array_column($a450Rows($facts), 'kind');

$a450All = ['health' => [['skupina' => 'x', 'nazev' => 'x', 'stav' => 'chyba', 'info' => '']], 'not_found' => 2, 'backup' => 0, 'requests' => array_map($a450Request, range(1, 7)),
    'enquiries' => 3, 'oldest' => '2026-12-18 11:00:00', 'unanswered' => 2, 'unanswered_oldest' => '2026-12-23 11:00:00', 'assigned' => ['new' => 1, 'unanswered' => 2, 'other' => 4],
    'pending' => [$a450Pending('requests_done', 9), $a450Pending('page_drafts', 1, ['Home']), $a450Pending('news_drafts', 3, ['A', 'B', 'C'])], 'news_awaiting' => 2,
    'preorders' => 5, 'bookings' => 6, 'whistleblowing' => 1, 'my_work' => 7];
check('4.5.0: the order – problems and warnings, five requests by name, enquiries, drafts, the other counts, then the rest of the requests', $a450Kinds($a450All),
    ['health', 'not_found', 'backup', 'request', 'request', 'request', 'request', 'request', 'enquiries', 'unanswered', 'page_drafts', 'news_drafts', 'assigned_other', 'bookings', 'preorders', 'whistleblowing', 'my_work', 'request', 'request']);
$a450By = array_column($a450Rows($a450All), null, 'kind');
check('4.5.0: a request is a row with its name, its state in words and a link to it; the kind of the list for Claude is not counted once more', [$a450By['request']['text'], $a450By['request']['chip'], $a450By['request']['url'], $a450By['request']['details'], isset($a450By['request']['count'])],
    ['Request 7', ['state' => 'review', 'words' => 'Ready for review'], 'admin.php?module=requests&action=detail&id=7', t('Request #%d', 7) . ' · ' . format_date('2026-12-22 09:30:00', true), false]);
check('4.5.0: when the requests could not be read, their number from the list for Claude stays', $a450Kinds(['pending' => [$a450Pending('requests_done', 9)]]), ['requests_done']);
check('4.5.0: enquiries of mine are said in the rows that count them; only the others have a row, which leads to Mine', [$a450By['enquiries']['details'], $a450By['unanswered']['details'], $a450By['assigned_other']['count'], $a450By['assigned_other']['url']],
    [t('the oldest has waited %d days', 5) . ' · ' . t('%d assigned to you', 1), t('%d assigned to you', 2), 4, 'admin.php?module=enquiries&status=moje']);
check('4.5.0: news of authors is part of the drafts to publish – said there, and the row leads to it when there is nothing else', [$a450By['news_drafts']['details'], $a450By['news_drafts']['url'],
    $a450Rows(['pending' => [$a450Pending('news_drafts', 2, ['A', 'B'])], 'news_awaiting' => 2])[0]['url'], $a450Rows(['news_drafts' => 4])[0]['url']],
    ['A · B · C · ' . t('from authors, awaiting publication: %d', 2), 'admin.php?x=news_drafts', 'admin.php?module=news&status=ke_vydani', 'admin.php?module=news&status=koncepty']);
check('4.5.0: "Everything is all right" only when no count waits either', array_map(fn (array $f): int => count(Attention::of($f, $a450Now)['calm']), [['requests' => []], ['assigned' => ['new' => 0, 'unanswered' => 0, 'other' => 0]], ['bookings' => 1], ['my_work' => 1], ['news_drafts' => 1], ['requests' => [$a450Request(1)]]]),
    [1, 1, 0, 0, 0, 0]);

// the line about visits: seven days with today, against the seven before
$a450Days = fn (int $last, int $before): array => ['2026-12-23' => $last, '2026-12-17' => 1, '2026-12-16' => $before, '2026-12-10' => 1];
$a450Visits = fn (array $days, ?string $first = '2026-01-01', ?string $confirmed = null): string => Kaleta\Front\Stats::lastWeek($days, '2026-12-23', $first, $confirmed);
$a450Week = t('%s visits in the last 7 days', '412');
check('4.5.0: the visits of a week and how they differ from the week before', [$a450Visits($a450Days(411, 373)), $a450Visits($a450Days(411, 431)), $a450Visits($a450Days(411, 411))],
    [$a450Week . ', ' . t('%s more than the 7 days before', '38'), $a450Week . ', ' . t('%s fewer than the 7 days before', '20'), $a450Week . ', ' . t('as many as the 7 days before')]);
check('4.5.0: nothing is compared when the older week is empty or was not counted whole, or when browser-confirmed counting started inside the 14 days', [
    $a450Visits(['2026-12-23' => 412]), $a450Visits($a450Days(411, 373), '2026-12-11'), $a450Visits($a450Days(411, 373), '2026-12-10') !== $a450Week,
    $a450Visits($a450Days(411, 373), '2026-01-01', '2026-12-20'), $a450Visits($a450Days(411, 373), '2026-01-01', '2026-12-10') !== $a450Week, $a450Visits([]), $a450Visits(['2026-12-23' => 1])],
    [$a450Week, $a450Week, true, $a450Week, true, '', t('1 visit in the last 7 days')]);
