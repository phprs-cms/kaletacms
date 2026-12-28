<?php

declare(strict_types=1);

// 4.0.7: the texts of a page as a form for a phone (Builder\PageTexts) – what was not edited is never written, formatting,
// tokens and no-break spaces survive, a line break becomes what the element expects.

use Kaleta\Builder\Build;
use Kaleta\Builder\Edits;
use Kaleta\Builder\PageTexts;

(static function (): void {
$nbsp = "\u{00A0}";
[$build] = Build::sanitize(['deti' => [
    ['id' => 'sekcea', 'typ' => 'sekce', 'deti' => [
        ['id' => 'nadpisa', 'typ' => 'nadpis', 'obsah' => ['text' => 'Our<br>work<mark>.</mark>']],
        ['id' => 'texta', 'typ' => 'text', 'obsah' => ['html' => '<p>First &amp; best in&nbsp;Prague.</p><p>Line one<br>line two</p>']],
        ['id' => 'textb', 'typ' => 'text', 'obsah' => ['html' => '<p>Call <a href="/contact">us</a> in&nbsp;Brno today</p><ul><li>one</li></ul>']],
        ['id' => 'textc', 'typ' => 'text', 'obsah' => ['html' => '<p>Prices</p><table><tbody><tr><td>1</td></tr></tbody></table>']],
        ['id' => 'tlac', 'typ' => 'tlacitko', 'obsah' => ['text' => 'Write to us', 'odkaz' => '/contact']],
        ['id' => 'obra', 'typ' => 'obrazek', 'obsah' => ['src' => 'media/a.webp', 'popisek' => '']],
    ]],
    ['id' => 'sekceb', 'typ' => 'sekce', 'popis' => 'Questions', 'deti' => [
        ['id' => 'faqa', 'typ' => 'faq', 'obsah' => ['polozky' => [['otazka' => 'How much?', 'odpoved' => '<p>A little.</p>'], ['otazka' => 'When?', 'odpoved' => '<p>Soon.</p>']]]],
        ['id' => 'pocet', 'typ' => 'pocitadlo', 'obsah' => ['cislo' => '{{count:reference}}', 'za' => '', 'popisek' => 'projects']],
        ['id' => 'sez', 'typ' => 'seznam', 'obsah' => ['polozky' => "One\nTwo"]],
        ['id' => 'kol', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'reference'], 'deti' => [['id' => 'vkol', 'typ' => 'nadpis', 'obsah' => ['text' => '{{title}} of ours']]]],
        ['id' => 'forma', 'typ' => 'formular'],
    ]],
    ['id' => 'sekcec', 'typ' => 'sekce', 'deti' => [['id' => 'carka', 'typ' => 'oddelovac']]],
]]);
$sections = PageTexts::sections($build);
$fields = array_column(array_merge(...array_column($sections, 'fields')), null, 'key');

check('page texts: sections by their heading or their name, without empty ones', array_column($sections, 'name'), ['Our work.', 'Questions']);
check('page texts: the texts in page order – no token, no empty caption, a picture with its description (4.7.0), nothing of a collection list or a form', array_keys($fields),
    ['nadpisa.text', 'texta.html', 'textb.html', 'textc.html', 'tlac.text', 'obra.src', 'obra.alt', 'faqa.polozky.0.otazka', 'faqa.polozky.0.odpoved', 'faqa.polozky.1.otazka', 'faqa.polozky.1.odpoved', 'pocet.pred', 'pocet.za', 'pocet.popisek', 'sez.polozky']);
check('page texts: formatting goes to the editor, a table is left to the builder', array_column($fields, 'kind', 'key'),
    ['nadpisa.text' => 'rich', 'texta.html' => 'plain', 'textb.html' => 'rich', 'textc.html' => 'locked', 'tlac.text' => 'plain', 'obra.src' => 'photo'] + array_fill_keys(array_keys($fields), 'plain'));
check('page texts: paragraphs and line breaks as typed text', $fields['texta.html']['value'], "First & best in{$nbsp}Prague.\n\nLine one\nline two");

// every text of the form, written back as it was shown, gives the same build
foreach ($fields as $key => $f) {
    if (!in_array($f['kind'], ['locked', 'photo'], true)) {
        $stored = PageTexts::stored($build, $key);
        check('page texts: there and back – ' . $key, PageTexts::toStored($f['type'], $f['kind'], $f['value'], $stored), $stored);
    }
}

$save = function (array $changes) use ($build, $fields): array {
    $values = [];
    foreach ($changes as $key => $typed) {
        $values[$key] = PageTexts::toStored($fields[$key]['type'], $fields[$key]['kind'], $typed, PageTexts::stored($build, $key));
    }
    [$new] = Build::sanitize(Edits::apply($build, PageTexts::operations($build, $values)), true, $build);

    return $new;
};
$new = $save(['texta.html' => "First & best in{$nbsp}Prague.\r\n\r\nA < B\r\nnew line\r\n\r\n\r\nThird", 'faqa.polozky.1.otazka' => 'When exactly?', 'sez.polozky' => "One\r\nTwo\r\nThree"]);
check('page texts: typed lines and paragraphs, < is a character', PageTexts::stored($new, 'texta.html'), "<p>First &amp; best in&nbsp;Prague.</p>\n<p>A &lt; B<br>new line</p>\n<p>Third</p>");
check('page texts: one item of a list changes, the others stay', array_column($new['deti'][1]['deti'][0]['obsah']['polozky'], 'otazka'), ['How much?', 'When exactly?']);
check('page texts: a list by lines', PageTexts::stored($new, 'sez.polozky'), "One\nTwo\nThree");
check('page texts: nothing else of the build changes', $save(['tlac.text' => 'Write']), (function () use ($build): array { $build['deti'][0]['deti'][4]['obsah']['text'] = 'Write'; return $build; })());
check('page texts: an emptied text is empty, not the sample text', array_map(fn (string $k): string => PageTexts::stored($save([$k => '']), $k), ['nadpisa.text', 'texta.html', 'tlac.text']), ['', '', '']);

check('page texts: a heading from the editor – Enter is a line break', PageTexts::toStored('inline', 'rich', 'Our<p>work<mark>.</mark></p><p>Now</p>', ''), 'Our<br>work<mark>.</mark><br>Now');
check('page texts: a no-break space between the same words returns after the editor', PageTexts::toStored('html', 'rich', '<p>Call <a href="/contact">us</a> in Brno on Monday</p>', PageTexts::stored($build, 'textb.html')), '<p>Call <a href="/contact">us</a> in&nbsp;Brno on Monday</p>');
check('page texts: … also next to bold, a link or a highlight, on both sides, with & and $ in a word', array_map(fn (array $t): string => PageTexts::toStored('html', 'rich', $t[0], $t[1]), [
    ['<p>Jsme tu v <strong>Praze</strong> a Brně</p>', '<p>Jsme v&nbsp;<strong>Praze</strong> a&nbsp;Brně</p>'],
    ['<p>About 10 <a href="/v Praze" title="v Praze">kg</a> <em>v</em> Praze</p>', '<p>10&nbsp;<a href="/v Praze" title="v Praze">kg</a> <em>v</em>&nbsp;Praze</p>'],
    ['<p>New: <strong>Smith &amp; Co</strong> for $1 now</p>', '<p><strong>Smith&nbsp;&amp;&nbsp;Co</strong> for&nbsp;$1 now</p>'],
]), ['<p>Jsme tu v&nbsp;<strong>Praze</strong> a&nbsp;Brně</p>', '<p>About 10&nbsp;<a href="/v Praze" title="v Praze">kg</a> <em>v</em>&nbsp;Praze</p>', '<p>New: <strong>Smith&nbsp;&amp;&nbsp;Co</strong> for&nbsp;$1 now</p>']);
check('page texts: no no-break space across paragraphs or between other words', PageTexts::toStored('html', 'rich', '<p>ends v </p><p>Praze, live Praze</p>', '<p>v&nbsp;Praze</p>'), '<p>ends v </p><p>Praze, live Praze</p>');
check('page texts: a text without a paragraph stays without one', PageTexts::toStored('html', 'plain', "a\nb", 'a'), 'a<br>b');
check('page texts: a cut text is noticed', [PageTexts::survived('plain', 'text', 'under <5 kg', 'under '), PageTexts::survived('plain', 'inline', 'a < b', 'a &lt; b'), PageTexts::survived('rich', 'html', '<p>a&nbsp;b</p>', '<p>a b</p>')], [false, true, true]);

$seen = array_map(fn (array $f): string => PageTexts::mark($f['kind'], $f['value']), $fields);
$typed = array_map(fn (array $f): string => str_replace("\n", "\r\n", $f['value']), $fields);
check('page texts: the form sent back unchanged edits nothing', PageTexts::edited($typed, $seen), []);
check('page texts: only the edited field, never an unknown or a locked one', PageTexts::edited(['tlac.text' => 'Go', 'textc.html' => 'x', 'other.text' => 'y'] + $typed, $seen), ['tlac.text' => ['plain', 'Go']]);
check('page texts: broken input edits nothing', [PageTexts::edited('x', $seen), PageTexts::edited(['tlac.text' => ['a']], $seen), PageTexts::edited($typed, null)], [[], [], []]);
// an emptied text can be filled in again: the form still has it – but the caption of a picture, which says so while it is empty
[$filled] = Build::sanitize(['deti' => [['id' => 's', 'typ' => 'sekce', 'deti' => [['id' => 'cit', 'typ' => 'citat', 'obsah' => ['text' => 'Good', 'autor' => 'Jana', 'pozice' => 'Boss']],
    ['id' => 'poc', 'typ' => 'pocitadlo', 'obsah' => ['cislo' => '5', 'pred' => 'x', 'za' => '%', 'popisek' => 'y']], ['id' => 'odp', 'typ' => 'odpocet', 'obsah' => ['konec' => 'Over']], ['id' => 'hod', 'typ' => 'hodnoceni', 'obsah' => ['text' => 'of 5']],
    ['id' => 'fa', 'typ' => 'faq', 'obsah' => ['polozky' => [['otazka' => 'Q', 'odpoved' => '<p>A</p>']]]], ['id' => 'obr', 'typ' => 'obrazek', 'obsah' => ['src' => 'media/a.webp', 'popisek' => 'Yard']]]]]]);
$keys = fn (array $b): array => array_column(array_merge(...array_column(PageTexts::sections($b), 'fields')), 'key');
[$emptied] = Build::sanitize(Edits::apply($filled, PageTexts::operations($filled, array_fill_keys($keys($filled), ''))), true, $filled);
check('page texts: an emptied text stays in the form, only the caption of a picture leaves it', array_values(array_diff($keys($filled), $keys($emptied))), ['obr.popisek']);
check('page texts: the form knows which text leaves it', array_column(array_filter(PageTexts::sections($filled)[0]['fields'], fn (array $f): bool => $f['optional']), 'key'), ['obr.popisek']);
check('page texts: only a heading, a text, a button and a picture itself need no label besides their name', array_column(array_filter([...PageTexts::sections($filled)[0]['fields'], ...$fields], fn (array $f): bool => $f['label'] === ''), 'element', 'element'), ['Image' => 'Image', 'Heading' => 'Heading', 'Text' => 'Text', 'Button' => 'Button']);
check('page texts: a long label of the builder is a short one with a hint, without the builder’s tokens', array_map(PageTexts::label(...), ['Label', 'Period (e.g. / month)', 'Features – one per line; a line starting with "-" is not included', 'Number – or a token ({{fact.x}}, {{count:y}})', 'Za číslem (např. „ %“)', '']),
    [['Label', ''], ['Period', 'E.g. / month'], ['Features', 'One per line; a line starting with "-" is not included'], ['Number', ''], ['Za číslem', 'Např. „ %“'], ['', '']]);
check('[source-pin] page texts: pasting lets in exactly the formatting the form opens again', str_contains((string) file_get_contents(KALETA_ROOT . '/image/editor.js'), 'texty: /<(?!\/?(?:' . implode('|', (new ReflectionClassConstant(PageTexts::class, 'RICH_TAGS'))->getValue()) . ')\b)/i'), true);
// the list of texts follows the elements: a renamed property or element would otherwise disappear without a word
$wrong = [];
foreach ((new ReflectionClassConstant(PageTexts::class, 'TEXTS'))->getValue() as $type => $texts) {
    $properties = Build::className($type)::properties();
    foreach ($texts as $property => $text) {
        foreach (is_array($text) ? $text : [$text] as $key) {
            $definition = is_array($text) ? $properties[$property]['pole'][$key] ?? null : $properties[$key] ?? null;
            in_array($definition['typ'] ?? '', ['text', 'inline', 'html', 'radky'], true) || $wrong[] = $type . '.' . $key;
        }
    }
}
check('page texts: every listed text is a text property of its element', $wrong, []);
})();
