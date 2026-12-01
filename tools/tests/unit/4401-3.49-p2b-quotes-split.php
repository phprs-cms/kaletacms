<?php

declare(strict_types=1);

use Kaleta\Core\QuoteIntake;
use Kaleta\Core\QuoteLines;
use Kaleta\Core\QuoteNumbers;
use Kaleta\Core\Quotes;

/* ---------- 3.49 pre-step P2b: Core\Quotes split into QuoteLines, QuoteNumbers and QuoteIntake ---------- */
// 3.60 (CORE-5): the forwards the split left on Core\Quotes are gone – callers name the class that does the work (index.php
// calls QuoteIntake::afterResponse). One stays until 4.1: Quotes::afterResponse, which the index.php of 3.42–3.59 calls after
// the response – also after the cron job "updates" installed the new files in that request (unit 5522). Compared through reflection.

/** @var array<class-string, list<string>> target class => the methods that moved to it */
$p349Methods = [
    QuoteLines::class => ['computeTotals', 'impliedDiscount', 'combinedDiscount'],
    QuoteNumbers::class => ['formatRefusal', 'formatNumber', 'numberFormat', 'assignNumber', 'nextNumber', 'raiseCounter'],
    QuoteIntake::class => ['prepareLater', 'afterResponse', 'preparing', 'prepareDraft', 'dropPreparedDraft', 'parseBasket', 'linesFromEnquiry'],
];
/** @var array<class-string, list<string>> target class => the constants that moved to it */
$p349Constants = [
    QuoteLines::class => ['NAME_MAX', 'DESCRIPTION_MAX'],
    QuoteNumbers::class => ['NUMBER_MAX', 'NUMBER_FORMAT'],
    QuoteIntake::class => ['LOOKUPS_MAX', 'PARTS_MAX', 'AUTO_DRAFT_SETTING', 'AUTO_DRAFT_DAILY_MAX'],
];

$p349Wrong = [];
foreach ($p349Methods as $p349Class => $p349Names) {
    foreach ($p349Names as $p349Name) {
        if (!method_exists($p349Class, $p349Name)) {
            $p349Wrong[] = $p349Class . '::' . $p349Name . ' missing';
        }
        if (method_exists(Quotes::class, $p349Name) && $p349Name !== 'afterResponse') {
            $p349Wrong[] = 'Quotes::' . $p349Name . ' came back';
        }
    }
}
foreach ($p349Constants as $p349Class => $p349Names) {
    foreach ($p349Names as $p349Name) {
        if (!defined($p349Class . '::' . $p349Name) || defined(Quotes::class . '::' . $p349Name)) {
            $p349Wrong[] = $p349Name;
        }
    }
}
check('3.60 CORE-5: the members that moved out of Core\\Quotes in 3.49 live only in their new classes', $p349Wrong, []);

// a public method of a new class is one of the moved ones or a helper Core\Quotes itself calls (marked @internal)
$p349Left = [];
$p349Internal = [];
foreach (array_keys($p349Methods) as $p349Class) {
    foreach ((new ReflectionClass($p349Class))->getMethods(ReflectionMethod::IS_PUBLIC) as $p349Method) {
        if (in_array($p349Method->getName(), $p349Methods[$p349Class], true)) {
            continue;
        }
        if (str_contains((string) $p349Method->getDocComment(), '@internal')) {
            $p349Internal[] = $p349Method->getName();
        } else {
            $p349Left[] = $p349Class . '::' . $p349Method->getName();
        }
    }
}
sort($p349Internal);
check('3.49 P2b: every public method of the three new classes is a moved one, or an @internal helper of Core\\Quotes',
    [$p349Left, $p349Internal], [[], ['checkDiscount', 'isManual', 'line', 'prepareLine', 'text']]);

// the arithmetic and the numbering in their new classes (pure methods)
$p349Lines = [['unit_price' => '10.10', 'quantity' => '3', 'discount_percent' => '7.5', 'vat_rate' => '21'], ['unit_price' => null, 'quantity' => '1', 'discount_percent' => '0', 'vat_rate' => '12']];
check('3.49 P2b: the moved code answers in its new class (pure methods)', [
    QuoteLines::computeTotals($p349Lines, '2', 'standard'), QuoteLines::combinedDiscount(2000, 2000), QuoteLines::impliedDiscount(7999, 10000),
    QuoteNumbers::formatNumber('Q-{YY}/{NNN}', 2031, 7), QuoteIntake::parseBasket("3 × Laser – Modrý (L-M)\nhello")],
    [
        ['net' => '27.47', 'vat' => '5.77', 'gross' => '33.24', 'rates' => [['rate' => '21.00', 'net' => '27.47', 'vat' => '5.77']], 'unpriced' => 1], 3600, 2001,
        'Q-31/007', [['quantity' => 3, 'name' => 'Laser', 'variant' => 'Modrý', 'code' => 'L-M']]]);
