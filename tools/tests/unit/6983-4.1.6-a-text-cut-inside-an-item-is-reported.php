<?php

// 4.1.6: texts inside the items of a list (an FAQ question, a form label…), and a code field over their limit are reported too.
declare(strict_types=1);

use Kaleta\Builder\Build;

$c6983 = fn (string $type, array $content): array => array_map(fn (array $d): array => [$d['field'], $d['why'], $d['value'] ?? ''],
    Build::sanitize(['deti' => [['id' => 'n6983', 'typ' => $type, 'obsah' => $content]]], true)[2]);
$c6983Long = str_repeat('a', 400);
check('4.1.6: one note for a list, with the items that were cut', $c6983('faq', ['polozky' => [['otazka' => 'Short', 'odpoved' => 'x'], ['otazka' => $c6983Long, 'odpoved' => 'x'], ['otazka' => $c6983Long . 'b', 'odpoved' => 'x']]]),
    [['obsah.polozky', 'cut', 'item 2: 400→300, item 3: 401→300']]);
check('4.1.6: items within the limits, with spaces and mark-up, are not', $c6983('faq', ['polozky' => [['otazka' => '  <b>Káva</b> ', 'odpoved' => '<p>Ano</p>']]]), []);
check('4.1.6: items over the number of items are one note about the number', $c6983('faq', ['polozky' => array_fill(0, 32, ['otazka' => 'x', 'odpoved' => 'x'])]), [['obsah.polozky', 'cut', '32→30']]);
check('4.1.6: a label of a form field', $c6983('formular', ['pole' => [['popisek' => str_repeat('a', 5000), 'typ' => 'text']]])[0][0] ?? '', 'obsah.pole');
check('4.1.6: a code field', [$c6983('html', ['kod' => '<p>' . str_repeat('a', 20000) . '</p>']), $c6983('html', ['kod' => '<p>x</p>'])], [[['obsah.kod', 'cut', '20007→20000']], []]);

// every text field of the items of every element
$c6983Silent = [];
foreach (Build::ELEMENTS as $class) {
    foreach ($class::properties() as $key => $def) {
        foreach ($def['typ'] === 'polozky' ? $def['pole'] : [] as $sub => $field) {
            if (in_array($field['typ'], ['text', 'radky', 'inline'], true) && !in_array(['obsah.' . $key, 'cut'], array_map(fn (array $d): array => array_slice($d, 0, 2), $c6983($class::TYPE, [$key => [[$sub => str_repeat('a', 30000)]]])), true)) {
                $c6983Silent[] = $class::TYPE . '.' . $key . '.' . $sub;
            }
        }
    }
}
check('4.1.6: no text field of an item is cut in silence', $c6983Silent, []);
