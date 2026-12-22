<?php

declare(strict_types=1);

use Kaleta\Core\Attention;
use Kaleta\Core\RecordTitle;

/* ---------- 4.2: what needs attention on the dashboard (Core\Attention) and the two lines of an enquiry (Core\RecordTitle) ---------- */
$a42Now = strtotime('2026-12-21 12:00:00');
$a42Row = fn (string $name, string $state): array => ['skupina' => 'x', 'nazev' => t($name), 'stav' => $state, 'info' => ''];
$a42Kinds = fn (array $facts): array => array_map(fn (array $r): string => $r['state'] . ':' . $r['kind'], Attention::of($facts, $a42Now)['rows']);
$a42Pending = ['kind' => 'page_drafts', 'label' => 'Pages with unpublished changes', 'count' => 7, 'url' => 'admin.php?module=pages', 'examples' => ['Home', 'About'],
    'drafted_by' => [['title' => 'Home', 'by' => null, 'at' => null], ['title' => 'About', 'by' => null, 'at' => null]]];
$a42All = ['restore_failed' => true, 'health' => [$a42Row('HTTPS', 'varovani'), $a42Row('Update rollback', 'chyba'), $a42Row('Errors in the last 24 hours', 'chyba')],
    'enquiries' => 3, 'oldest' => '2026-12-18 11:00:00', 'pending' => [$a42Pending], 'not_found' => 3, 'backup' => 0, 'update' => ['version' => '9.9.9', 'days' => 21], 'instructions' => 'Changed by Jana.'];
check('4.2: the attention list – a failed update first, then the problems, the enquiries, the drafts, and the reminders last', $a42Kinds($a42All),
    ['error:update_failed', 'error:health', 'neutral:enquiries', 'neutral:page_drafts', 'warning:not_found', 'warning:backup', 'warning:update_age', 'warning:claude_instructions']);

$a42Of = Attention::of($a42All, $a42Now);
$a42By = array_column($a42Of['rows'], null, 'kind');
check('4.2: the failed update is not counted once more among the problems; warnings of System status make no row; with rows there is no calm line', [$a42By['health']['count'], $a42Of['calm'], $a42Of['recommendations']], [1, [], 0]);
check('4.2: only Ignore all and Dismiss are buttons, each with its address; every other row is just a link', array_map(fn (array $r): ?string => $r['action'] ?? null, array_values($a42By)),
    [null, null, null, null, 'admin.php?module=redirects&action=ignore_all', null, null, 'admin.php?module=claude_settings&action=instructions_seen']);
check('4.2: the drafts keep their examples ("…" when there are more) and lead to the tab with exactly these pages', [$a42By['page_drafts']['count'], $a42By['page_drafts']['details'], $a42By['page_drafts']['url']],
    [7, 'Home · About …', 'admin.php?module=pages&status=draft']);
$a42Wait = fn (string $oldest): string => Attention::of(['enquiries' => 1, 'oldest' => $oldest], $a42Now)['rows'][0]['text'];
check('4.2: how long the oldest new enquiry has waited is said from the second full day on', [$a42Wait('2026-12-18 11:00:00'), $a42Wait('2026-12-19 12:00:00'), $a42Wait('2026-12-19 12:00:01')],
    [t('New enquiries – the oldest has waited %d days', 3), t('New enquiries – the oldest has waited %d days', 2), t('New enquiries')]);

// nothing waits: one calm line with what is known, and the warnings of System status as recommendations
$a42Fine = ['health' => [$a42Row('HTTPS', 'varovani'), $a42Row('Database backup', 'varovani'), $a42Row('Updates', 'varovani'), $a42Row('Cron', 'ok')],
    'backup' => $a42Now - 86400, 'up_to_date' => true, 'visits' => 1234, 'pending' => [], 'not_found' => 0, 'enquiries' => 0];
$a42Calm = Attention::of($a42Fine, $a42Now);
check('4.2: the calm line has the backup, the version and the visits; recommendations leave out the backup and the update, which have their own words', [$a42Calm['rows'], count($a42Calm['calm']), $a42Calm['calm'][0], $a42Calm['recommendations']],
    [[], 4, t('Everything is all right.'), 1]);
check('4.2: what is not known is not said – a person without the administration gets the sentence only', Attention::of(['enquiries' => 0, 'pending' => []], $a42Now), ['rows' => [], 'calm' => [t('Everything is all right.')], 'recommendations' => 0]);
check('4.2: nothing is "all right" while a security release waits – the message above the page says so', Attention::of(['security_update' => true] + $a42Fine, $a42Now)['calm'], []);
check('4.2: a backup eight days old is fine, an older one is a reminder', [$a42Kinds(['backup' => $a42Now - 8 * 86400]), $a42Kinds(['backup' => $a42Now - 8 * 86400 - 1])], [[], ['warning:backup']]);

$a42Fields = (string) json_encode([['Name', 'Olivia Hart'], ['Message', "We need forty brackets\nfor a warehouse by March, please send a price."]]);
check('4.2: an enquiry in two parts – the person and the whole message on one line', RecordTitle::enquiryParts(['formular' => 'Contact', 'email' => 'o@example.com', 'data' => $a42Fields, 'tema' => 'Contact']),
    ['who' => 'Olivia Hart', 'message' => 'We need forty brackets for a warehouse by March, please send a price.']);
check('4.2: … the product it is about leads the message', RecordTitle::enquiryParts(['email' => 'o@example.com', 'data' => $a42Fields, 'tema' => 'Steel gate', 'zdroj' => 'kolekce:1:2'])['message'],
    'Steel gate – We need forty brackets for a warehouse by March, please send a price.');
check('4.2: … an anonymised enquiry shows no person and no text, one without a message only who wrote', [
    RecordTitle::enquiryParts(['formular' => 'Contact', 'email' => 'o@example.com', 'data' => $a42Fields, 'anonymizovano' => '2026-12-01 00:00:00']),
    RecordTitle::enquiryParts(['formular' => 'Contact', 'email' => 'o@example.com', 'data' => '[]'])], [['who' => 'Contact', 'message' => ''], ['who' => 'o@example.com', 'message' => '']]);
