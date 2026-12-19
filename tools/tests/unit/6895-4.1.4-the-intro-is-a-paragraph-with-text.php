<?php

declare(strict_types=1);

use Kaleta\Core\WpContent;

/* ---------- 4.1.4: a linked photo that opens a post stays in the text, the intro is the first paragraph with words ---------- */

$u6895Photo = '<p><a href="https://shop.example/akce"><img src="/x.jpg" alt="Akce" loading="lazy"></a></p>';
$u6895Text = fn (array $r): array => [$r[0], preg_replace('/\s+(?=<)/', '', $r[1])];
check('4.1.4: the intro of a post that opens with a linked photo is its first text, the photo keeps its place', [
    $u6895Text(WpContent::introAndText('', '<p><a href="https://shop.example/akce"><img src="/x.jpg" alt="Akce"></a></p><p>Žluté <b>léto</b> začíná.</p><p>Druhý.</p>')),
    $u6895Text(WpContent::introAndText('', '<p><a href="https://shop.example/akce"><img src="/x.jpg" alt="Akce"></a></p>')),
    $u6895Text(WpContent::introAndText('', '<p>2026</p><p>První.</p><p>Druhý.</p>')),
], [
    ['<p>Žluté <b>léto</b> začíná.</p>', $u6895Photo . '<p>Druhý.</p>'],
    ['', $u6895Photo],
    ['<p>První.</p>', '<p>2026</p><p>Druhý.</p>'],
]);
