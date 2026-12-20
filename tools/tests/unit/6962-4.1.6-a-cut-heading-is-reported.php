<?php

// 4.1.6: an inline field (a heading) over its limit is among what the sanitizer dropped – one within it is not.
declare(strict_types=1);

use Kaleta\Builder\Build;

$c6962 = fn (string $text): array => Build::sanitize(['deti' => [['id' => 'n6962', 'typ' => 'nadpis', 'znacka' => 'h2', 'obsah' => ['text' => $text]]]])[2];
$c6962Cut = $c6962(str_repeat('slovo ', 200) . 'KONEC');
check('4.1.6: a heading cut to the limit is reported', [count($c6962Cut), $c6962Cut[0]['path'] ?? '', $c6962Cut[0]['field'] ?? '', $c6962Cut[0]['why'] ?? '', $c6962Cut[0]['value'] ?? ''],
    [1, 'deti[0]', 'obsah.text', 'cut', '1205→800']);
check('4.1.6: a short heading with mark-up, entities and spaces is not', $c6962("  <strong>Káva</strong> &amp;  čaj<br>tečka<mark>.</mark> "), []);
check('4.1.6: long mark-up around a short text that all fits is not', $c6962('Text <a href="https://example.com/' . str_repeat('a', 300) . '">odkaz</a>'), []);
