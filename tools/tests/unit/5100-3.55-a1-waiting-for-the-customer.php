<?php

declare(strict_types=1);

use Kaleta\Admin\Modules\Enquiries;
use Kaleta\Core\Clock;
use Kaleta\Core\EnquiryWaiting;
use Kaleta\Core\Language;
use Kaleta\Core\TimeZoneConversion;

/* ---------- 3.55 A1, A6: waiting for the customer – the days, the badge, the column and the status keys ---------- */

Clock::freeze('2026-11-28 09:15:00');
check('3.55 A1: days() counts calendar days on the site\'s clock – today, yesterday (also just after midnight), many days, a future date as today, NULL and an invalid date as nothing', [
    EnquiryWaiting::days('2026-11-28 08:00:00'), EnquiryWaiting::days('2026-11-27 23:59:00'), EnquiryWaiting::days('2026-11-18 10:00:00'),
    EnquiryWaiting::days('2026-11-29 10:00:00'), EnquiryWaiting::days(null), EnquiryWaiting::days(''), EnquiryWaiting::days('not a date'), EnquiryWaiting::days('0000-00-00 00:00:00')],
    [0, 1, 10, 0, null, null, null, null]);
$w355Labels = fn (string $code): array => Language::runWith($code, fn (): array => [EnquiryWaiting::label('2026-11-28 07:00:00'), EnquiryWaiting::label('2026-11-27 07:00:00'),
    EnquiryWaiting::label('2026-11-23 07:00:00'), EnquiryWaiting::label(null)], 'admin-');
check('3.55 A1: the badge in English and Czech – since today, since yesterday, for N days (a form right for every number), nothing when not waiting', [$w355Labels('en'), $w355Labels('cs')], [
    ['waiting for the customer since today', 'waiting for the customer since yesterday', 'waiting for the customer for 5 days', ''],
    ['čeká na zákazníka od dneška', 'čeká na zákazníka od včerejška', 'čeká na zákazníka · dní: 5', '']]);
Clock::freeze(null);

check('3.55 A1: waits() follows OPEN – only an open enquiry with a date waits; a resolved row never shows the mark', [
    EnquiryWaiting::waits(['stav' => 1, 'waiting_since' => '2026-11-28 08:00:00']), EnquiryWaiting::waits(['stav' => 0, 'waiting_since' => '2026-11-28 08:00:00']),
    EnquiryWaiting::waits(['stav' => 2, 'waiting_since' => '2026-11-28 08:00:00']), EnquiryWaiting::waits(['stav' => 1, 'waiting_since' => null]), EnquiryWaiting::OPEN],
    [true, true, false, false, 'stav < 2 AND waiting_since IS NOT NULL']);
check('3.55: waiting_since is a moment the change of the site\'s time zone moves with the other times of an enquiry', in_array('waiting_since', TimeZoneConversion::INSTANTS['poptavky'], true), true);

$w355Dictionaries = [];
foreach (['cs', 'de', 'es'] as $w355Code) {
    $w355Words = require KALETA_SYSTEM . '/jazyky/admin-' . $w355Code . '.php';
    foreach (Enquiries::STATUSES as $w355Key) {
        $w355Dictionaries[$w355Code][$w355Key] = isset($w355Words[$w355Key]);
    }
}
check('3.55 A6: Enquiries::STATUSES holds English keys, each translated in the Czech, German and Spanish admin', [Enquiries::STATUSES, $w355Dictionaries],
    [[0 => 'new', 1 => 'read', 2 => 'resolved'], ['cs' => ['new' => true, 'read' => true, 'resolved' => true], 'de' => ['new' => true, 'read' => true, 'resolved' => true],
        'es' => ['new' => true, 'read' => true, 'resolved' => true]]]);
