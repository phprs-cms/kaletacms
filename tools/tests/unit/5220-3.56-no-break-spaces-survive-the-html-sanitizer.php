<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Collections;
use Kaleta\Core\WpContent;

/* ---------- 3.56 (B1): a deliberate no-break space survives the HTML sanitizer, typing debris does not ---------- */
$nb5220 = fn (string $html): string => WpContent::safeHtml($html);
$nb5220Cases = [
    'the entity between two words' => ['<p>v&nbsp;Praze a 10&nbsp;kg</p>', '<p>v&nbsp;Praze a 10&nbsp;kg</p>'],
    'the raw character between two words (stored as the entity)' => ["<p>v\u{00A0}Praze</p>", '<p>v&nbsp;Praze</p>'],
    'through <strong>' => ['<p>v&nbsp;<strong>Praze</strong></p>', '<p>v&nbsp;<strong>Praze</strong></p>'],
    'through <a>' => ['<p><a href="/x">v</a>&nbsp;Praze</p>', '<p><a href="/x">v</a>&nbsp;Praze</p>'],
    'through an unwrapped <span> (Word and WordPress markup)' => ['<p>v&nbsp;<span style="color:red">Praze</span></p>', '<p>v&nbsp;Praze</p>'],
    'through unwrapped <font> on both sides' => ['<p><font>v</font>&nbsp;<font>Praze</font></p>', '<p>v&nbsp;Praze</p>'],
    'next to a space (WordPress junk)' => ['<p>text.&nbsp; Next</p>', '<p>text.  Next</p>'],
    'in a run' => ['<p>a&nbsp;&nbsp;b</p>', '<p>a  b</p>'],
    'at the start and the end of a block' => ['<p>&nbsp;start and end&nbsp;</p>', '<p> start and end </p>'],
    'at the edge of a list item' => ['<ul><li>&nbsp;v&nbsp;Praze</li></ul>', '<ul><li> v&nbsp;Praze</li></ul>'],
    'beside <br>' => ['<p>line&nbsp;<br>&nbsp;next</p>', '<p>line <br> next</p>'],
    'beside an image' => ['<p><img src="/media/a.jpg" alt="x">&nbsp;caption</p>', '<p><img src="/media/a.jpg" alt="x" loading="lazy"> caption</p>'],
    'in attribute values, as before (no stored alt or title changes)' => ['<p><a href="/x" title="a&nbsp;b">x</a> <img src="/media/a.jpg" alt="c&nbsp;d"></p>',
        '<p><a href="/x" title="a b">x</a> <img src="/media/a.jpg" alt="c d" loading="lazy"></p>'],
    'inside <pre> every one becomes a space, as before' => ['<pre>a&nbsp;b</pre>', '<pre>a b</pre>'],
    'the Word guard: five that outnumber the spaces all go' => ['<p>a&nbsp;b&nbsp;c&nbsp;d&nbsp;e&nbsp;f</p>', '<p>a b c d e f</p>'],
    'five that do not outnumber the spaces stay' => ['<p>a&nbsp;b&nbsp;c&nbsp;d&nbsp;e&nbsp;f g h i j k l</p>', '<p>a&nbsp;b&nbsp;c&nbsp;d&nbsp;e&nbsp;f g h i j k l</p>'],
    'four between words stay (under the guard)' => ['<p>1&nbsp;kg 2&nbsp;kg 3&nbsp;kg 4&nbsp;kg</p>', '<p>1&nbsp;kg 2&nbsp;kg 3&nbsp;kg 4&nbsp;kg</p>'],
    'a paragraph of only no-break spaces is removed, as before' => ['<p>&nbsp;</p><p>x</p>', '<p>x</p>'],
    'another block keeps its own count (the guard is per block)' => ['<p>a&nbsp;b&nbsp;c&nbsp;d&nbsp;e&nbsp;f</p><p>v&nbsp;Praze</p>', "<p>a b c d e f</p>\n<p>v&nbsp;Praze</p>"],
];
$nb5220Out = [];
$nb5220Want = [];
$nb5220Twice = [];
foreach ($nb5220Cases as $label => [$input, $expected]) {
    $nb5220Out[$label] = $nb5220($input);
    $nb5220Want[$label] = $expected;
    if ($nb5220($nb5220Out[$label]) !== $nb5220Out[$label]) {
        $nb5220Twice[] = $label;
    }
}
check('3.56: no-break spaces through WpContent::safeHtml, case by case', $nb5220Out, $nb5220Want);
check('3.56: a second pass through the sanitizer changes nothing', $nb5220Twice, []);
check('3.56: the WordPress import keeps a no-break space between words and drops the junk', WpContent::sanitize("Hotel v&nbsp;Praze.&nbsp; Next line"), '<p>Hotel v&nbsp;Praze.  Next line</p>');

// the builder: html and inline fields, a collection HTML field
[$nb5220Build] = Build::sanitize(['v' => 1, 'deti' => [
    ['typ' => 'text', 'obsah' => ['html' => '<p>Sklad v&nbsp;Brně, 10&nbsp;kg.&nbsp;</p>']],
    ['typ' => 'nadpis', 'obsah' => ['text' => 'Pobočka v&nbsp;<mark>Praze</mark>&nbsp;&nbsp;']],
]]);
check('3.56: a builder html field keeps v&nbsp;Brně and 10&nbsp;kg, the trailing one goes', $nb5220Build['deti'][0]['obsah']['html'], '<p>Sklad v&nbsp;Brně, 10&nbsp;kg. </p>');
check('3.56: a builder inline field keeps it through <mark>', $nb5220Build['deti'][1]['obsah']['text'], 'Pobočka v&nbsp;<mark>Praze</mark>');
check('3.56: a collection HTML field keeps it', Collections::sanitizeData([['klic' => 'popis', 'popisek' => 'Popis', 'typ' => 'html']], ['popis' => '<p>Dodání do 2&nbsp;dnů</p>'])['popis'], '<p>Dodání do 2&nbsp;dnů</p>');
check('3.56: a plain text field keeps a raw no-break space as it did', Collections::sanitizeData([['klic' => 'm', 'popisek' => 'M', 'typ' => 'text']], ['m' => "10\u{00A0}kg"])['m'], "10\u{00A0}kg");

// ImportRecheck re-sanitizes risky imported texts and compares them with the stored text: a text stored before 3.56 has no
// no-break spaces left, so the new sanitizer gives the same string and nothing is rewritten
$nb5220Stored = WpContent::safeHtml(str_replace('&nbsp;', ' ', '<p>Hotel v&nbsp;Praze, <strong>10&nbsp;kg</strong></p><ul><li>a&nbsp;&nbsp;b</li></ul>'));
check('3.56: a text stored before 3.56 re-sanitizes to itself (ImportRecheck finds nothing to change)', WpContent::safeHtml($nb5220Stored), $nb5220Stored);
