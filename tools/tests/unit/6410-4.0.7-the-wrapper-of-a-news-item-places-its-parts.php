<?php

declare(strict_types=1);

use Kaleta\Builder\{Build, Check, Collections, NewsWrapper};
use Kaleta\Mcp\Vocabulary;

/* ---------- 4.0.7: {{title}}, {{date}}, {{category}} and {{image}} in the News item wrapper ---------- */

$w6410Item = ['titulek' => 'Tom & <b>Jerry</b> {{date}}', 'datum' => '2026-11-05 10:00:00', 'tema_jm' => 'Zprávy', 'tema_seo' => 'zpravy', 'obrazek' => '/media/a.jpg', 'obrazek_alt' => 'Dva psi',
    'obrazek_popisek_html' => '<figcaption>Psi &amp; kočky <span>Foto: Jan</span></figcaption>'];
$w6410Values = NewsWrapper::values($w6410Item, fn (string $path): string => '/' . $path);
check('4.0.7 wrapper: every value under its English and Czech key, the caption as plain text', [array_map(fn (string $k): string => $w6410Values[$k][0], array_keys(NewsWrapper::KEYS)),
    array_map(fn (string $k): string => $w6410Values[$k][0], array_values(NewsWrapper::KEYS))],
    array_fill(0, 2, ['Tom & <b>Jerry</b> {{date}}', format_date('2026-11-05 10:00:00'), 'Zprávy', '/novinky/kategorie/zpravy', '/media/a.jpg', 'Psi & kočky · Foto: Jan']));
check('4.0.7 wrapper: a formatted field gets the title escaped, a {{key}} inside the title is not filled again, unknown tokens stay', [
    Collections::fill('<em>{{title}}</em> {{phone}}', 'inline', $w6410Values, true), Collections::fill('{{nazev}} {{phone}} {{author}}', 'text', $w6410Values, true)],
    ['<em>Tom &amp; &lt;b&gt;Jerry&lt;/b&gt; {{date}}</em> {{phone}}', 'Tom & <b>Jerry</b> {{date}} {{phone}} {{author}}']);

$w6410Build = fn (array ...$children): array => Build::sanitize(['v' => 1, 'deti' => $children])[0];
$w6410Content = fn (bool $without = true): array => ['id' => 'cont', 'typ' => 'obsah', 'obsah' => ['bez_zahlavi' => $without]];
$w6410Heading = fn (string $id, string $tag, string $text): array => ['id' => $id, 'typ' => 'nadpis', 'znacka' => $tag, 'obsah' => ['text' => $text]];
$w6410Cover = fn (string $id, string $src = '{{image}}', string $priority = ''): array => ['id' => $id, 'typ' => 'obrazek', 'obsah' => ['src' => $src, 'priorita' => $priority]];
$w6410When = fn (string $key): array => $w6410Heading('when', 'h2', 'Photo') + ['podminky' => ['vyplneno' => [$key]]];
$w6410List = ['id' => 'list', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'tym'], 'deti' => [$w6410Heading('inlist', 'h3', '{{nazev}}'), $w6410Cover('inpict', '{{obrazek}}')]];

check('4.0.7 wrapper: used with a placeholder of either language, the switch or a filled condition on its keys; not with the tokens and conditions of a list inside, another key, a fact or the content alone', array_map(NewsWrapper::isUsed(...), [
    $w6410Build($w6410Heading('h', 'h2', '{{title}}'), $w6410Content(false)), $w6410Build($w6410Heading('h', 'h2', '{{datum}}'), $w6410Content(false)), $w6410Build($w6410Content()),
    $w6410Build($w6410List, $w6410Content(false)), $w6410Build($w6410Heading('h', 'h2', '{{phone}} {{titles}}'), $w6410Content(false)), [],
    $w6410Build($w6410When('image'), $w6410Content(false)), $w6410Build(['id' => 'sect', 'typ' => 'sekce', 'deti' => [$w6410When('kategorie')]], $w6410Content(false)), $w6410Build($w6410When('phone'), $w6410Content(false)),
    $w6410Build(['deti' => [$w6410When('image')]] + $w6410List, $w6410Content(false))]), [true, true, true, false, false, false, true, true, false, false]);
check('4.0.7 wrapper: covers on the page – the item and the images of the wrapper, not the ones of a list', array_map(NewsWrapper::covers(...), [
    $w6410Build($w6410Content(false)), $w6410Build($w6410Cover('i'), $w6410Content()), $w6410Build($w6410Cover('i'), $w6410Content(false)), $w6410Build($w6410List, $w6410Content())]), [[1, 0], [1, 1], [2, 1], [0, 0]]);
check('4.0.7 wrapper: the cover above the content loads at once, unless its loading is chosen or it is below', array_map(NewsWrapper::leadImage(...), [
    $w6410Build($w6410Cover('pict', '{{obrazek}}'), $w6410Content()), $w6410Build($w6410Cover('pict', '{{image}}', '0'), $w6410Content()), $w6410Build($w6410Content(), $w6410Cover('pict')), $w6410Build($w6410Cover('pict', '/media/x.jpg'), $w6410Content())]), ['pict', '', '', '']);

$w6410Ids = fn (array $build): array => array_column(Check::newsWrapper($build), 'id');
check('4.0.7 check: the title in an h1 and nothing else is right, in both languages, inside a section and through a component', array_map($w6410Ids, [
    $w6410Build(['id' => 'sect', 'typ' => 'sekce', 'deti' => [$w6410Heading('head', 'h1', '{{title}}')]], $w6410Content()), $w6410Build($w6410Heading('head', 'h1', '{{nazev}}'), $w6410Content()),
    ['deti' => [['id' => 'comp', 'typ' => 'komponenta', 'obsah' => ['komponenta' => 1, 'hodnoty' => ['headline' => '{{title}}']]], $w6410Content()]]]), [[], [], []]);
check('4.0.7 check: no title, the title in an h2 only or in a list – a warning at the content; two h1 – at the second one', array_map($w6410Ids, [
    $w6410Build($w6410Content()), $w6410Build($w6410Heading('head', 'h2', '{{title}}'), $w6410Content()), $w6410Build($w6410List, $w6410Content()), $w6410Build($w6410Heading('head', 'h1', '{{title}}'), $w6410Heading('more', 'h1', 'More'), $w6410Content())]),
    [['cont'], ['cont'], ['cont'], ['more']]);
check('4.0.7 check: with the header of the item kept, {{title}} in an h1 is a second main heading; other wrappers are not judged', array_map($w6410Ids, [
    $w6410Build($w6410Heading('head', 'h1', '{{title}}'), $w6410Content(false)), $w6410Build($w6410Heading('head', 'h2', '{{title}}'), $w6410Content(false)), $w6410Build($w6410Content(false))]), [['head'], [], []]);
check('4.0.7 MCP: the switch is called without_header and comes back as it was stored', [Vocabulary::buildToEnglish($w6410Build($w6410Content()))['children'][0]['content'] ?? null,
    Build::sanitize(Vocabulary::buildToCzech(['v' => 1, 'children' => [['id' => 'cont', 'type' => 'page_content', 'content' => ['without_header' => true]]]]))[0]['deti'][0]['obsah']['bez_zahlavi'] ?? null], [['without_header' => true], true]);
