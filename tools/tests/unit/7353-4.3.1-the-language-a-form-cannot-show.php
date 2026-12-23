<?php

declare(strict_types=1);

// 4.3.1: Language::columnFromForm – the language of a record saved while its version is switched off (Pages, Categories, collection items).
use Kaleta\Core\Language;

$s7353 = function (string $additional, string $extensions = 'jazyky'): Kaleta\Core\Settings {
    return unit_settings(['site_language' => 'cs', 'additional_languages' => $additional, 'extensions' => $extensions]);
};
$l7353 = fn (Kaleta\Core\Settings $s, array $cases): array => array_map(fn (array $c): string => Language::columnFromForm($s, $c[0], $c[1]), $cases);
// [sent by the form (null = no field), stored (null = a new record)]
check('4.3.1: the version is switched off – the stored language stays, with and without the field', [
    $l7353($s7353(''), [[null, 'de'], ['', 'de'], ['de', 'de']]), $l7353($s7353('de', '-'), [[null, 'de']]), $l7353($s7353('en'), [[null, 'de'], ['', 'de'], ['fr', 'de']]),
], [['de', 'de', 'de'], ['de'], ['de', 'de', 'de']]);
check('4.3.1: the version is on – what the form sends counts; without the field the record keeps its language', $l7353($s7353('en,de'), [['', 'de'], ['en', 'de'], ['de', ''], [null, 'de'], [null, '']]), ['', 'en', 'de', 'de', '']);
check('4.3.1: another version chosen for a record of a switched-off one counts', $l7353($s7353('en'), [['en', 'de']]), ['en']);
check('4.3.1: a new record as before', $l7353($s7353('de'), [['de', null], ['fr', null], ['', null], [null, null]]), ['de', '', '', '']);
check('4.3.1: a language that became the default one is saved as the default', $l7353($s7353('de'), [['', 'cs'], [null, 'cs']]), ['', '']);
