<?php

declare(strict_types=1);

// 4.7.0: the page's own pictures in "Texts of this page" (Builder\PageTexts) – which ones are offered, only the address of a
// replaced picture changes, a sample text is found in its field.

use Kaleta\Builder\Build;
use Kaleta\Builder\Edits;
use Kaleta\Builder\PageTexts;

(static function (): void {
$image = fn (string $id, array $content): array => ['id' => $id, 'typ' => 'obrazek', 'obsah' => $content];
[$build] = Build::sanitize(['deti' => [['id' => 'sek', 'typ' => 'sekce', 'styl' => ['zaklad' => ['pozadi_obrazek' => '/media/2026/12/back.jpg']], 'deti' => [
    ['styl' => ['zaklad' => ['pomer_stran' => '4/3']]] + $image('prvni', ['src' => '/media/2026/12/yard.jpg', 'alt' => 'Our yard', 'popisek' => 'Yard', 'odkaz' => '/contact']),
    $image('prazdny', ['src' => '', 'alt' => 'Team']), $image('ozdoba', ['src' => 'media/2026/12/line.png', 'dekorativni' => true]), $image('pole', ['src' => '{{foto}}', 'alt' => 'Item']),
    ['id' => 'gal', 'typ' => 'galerie', 'obsah' => ['fotky' => [['src' => '/media/2026/12/a.jpg']]]],
    ['id' => 'kol', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'references'], 'deti' => [$image('vkol', ['src' => '/media/2026/12/b.jpg'])]],
    ['id' => 'otazky', 'typ' => 'faq', 'obsah' => ['polozky' => [['otazka' => 'One?', 'odpoved' => '<p>Yes.</p>'], ['otazka' => 'Two?', 'odpoved' => '<p>Call [your <strong>number</strong>] now.</p>']]]],
]]]]);
$sections = PageTexts::sections($build);
$fields = array_column($sections[0]['fields'], null, 'key');
check('4.7.0 photos: an own picture with its description, an empty one too; none of a token, a gallery, a collection list or a background; a decorative one has no description',
    array_values(array_filter(array_keys($fields), fn (string $key): bool => !str_starts_with($key, 'otazky'))), ['prvni.src', 'prvni.alt', 'prvni.popisek', 'prazdny.src', 'prazdny.alt', 'ozdoba.src']);
[$new] = Build::sanitize(Edits::apply($build, PageTexts::operations($build, ['prvni.src' => '/media/2026/12/new.webp'])), false, $build);
$expected = $build;
$expected['deti'][0]['deti'][0]['obsah']['src'] = '/media/2026/12/new.webp';
check('4.7.0 photos: a new photo changes only the address – size, link, description and caption stay', $new, $expected);
check('4.7.0 photos: the address of a picture is never taken for a typed text', PageTexts::edited(['prvni.src' => 'x'], ['prvni.src' => PageTexts::mark('photo', 'y')]), []);
check('4.7.0 sample texts: the field that holds the text, else the first one of the element; none for an element without a field',
    [PageTexts::fieldOf($sections, 'otazky', '[your number]'), PageTexts::fieldOf($sections, 'otazky', 'not there'), PageTexts::fieldOf($sections, 'kol', 'x'), PageTexts::fieldOf($sections, '', 'x')],
    ['otazky.polozky.1.odpoved', 'otazky.polozky.0.otazka', null, null]);
$named = Build::sanitize(['deti' => [['id' => 'sek', 'typ' => 'sekce', 'deti' => [$image('clen', ['src' => '/media/2026/12/eva.jpg', 'alt' => '[Name]']), $image('bezfotky', ['src' => '', 'alt' => '[Name]']),
    $image('hotovy', ['src' => '/media/2026/12/jan.jpg', 'alt' => 'Jan']), $image('okrasa', ['src' => '/media/2026/12/line.png', 'alt' => '[Name]', 'dekorativni' => true])]]]])[0];
$whole = Build::sanitize(['deti' => [['id' => 'ohlas', 'typ' => 'citat', 'obsah' => ['text' => '[A short review from a real customer]', 'autor' => '[Customer’s name]', 'pozice' => '[Role, company]']],
    ['id' => 'dotazy', 'typ' => 'faq', 'obsah' => ['polozky' => [['otazka' => 'One?', 'odpoved' => '<p>At [address].</p>'], ['otazka' => 'Two?', 'odpoved' => '<p>At [address], [town].</p>']]]]]])[0];
$texts = Kaleta\Builder\SampleContent::all($whole);
check('4.7.0 sample texts: every one of an element for the form, the strongest one of it for the audit and MCP as before',
    [array_map(fn (array $element): array => array_column($element, 'text'), $texts), Kaleta\Builder\SampleContent::find($whole)],
    [[['[A short review from a real customer]', '[Customer’s name]', '[Role, company]'], ['[address]', '[address]', '[town]']],
        [['id' => 'ohlas', 'kind' => 'testimonial', 'text' => '[A short review from a real customer]'], ['id' => 'dotazy', 'kind' => 'text', 'text' => '[address]']]]);
$fields = PageTexts::sections($whole);
check('4.7.0 sample texts: the same words in two answers – the next field first, then the last one again', [PageTexts::fieldOf($fields, 'dotazy', '[address]', ['dotazy.polozky.0.odpoved']),
    PageTexts::fieldOf($fields, 'dotazy', '[address]', ['dotazy.polozky.0.odpoved', 'dotazy.polozky.1.odpoved'])], ['dotazy.polozky.1.odpoved', 'dotazy.polozky.1.odpoved']);
check('4.7.0 sample texts: a placeholder left as the description of a photo is one, at its field; not without a photo or at a decorative one; what MCP reports stays the same',
    [PageTexts::placeholders(PageTexts::sections($named)), PageTexts::fieldOf(PageTexts::sections($named), 'clen', '[Name]'), Kaleta\Builder\SampleContent::find($named)], [[['key' => 'clen.alt', 'text' => '[Name]']], 'clen.alt', []]);
$other = Build::sanitize(['deti' => [['id' => 'tla', 'typ' => 'tlacitko', 'obsah' => ['text' => '[Call us]', 'odkaz' => '/kontakt']], ['id' => 'cen', 'typ' => 'cenik', 'obsah' => ['plany' => [['nazev' => '[Plan]', 'cena' => '[price]', 'funkce' => "One\n[Two]\n[Two]"]]]],
    ['id' => 'osa', 'typ' => 'casova_osa', 'obsah' => ['udalosti' => [['datum' => '[year]', 'nazev' => 'Opened', 'obsah' => '<p>With <a href="/a?b[]=c" title="[no]"><strong>[who]</strong></a>.</p>']]]]]])[0];
check('4.7.0 sample texts: placeholders in a button, a price table and a timeline are at their fields, once in a field, no address of a link; the audit and MCP report what they did',
    [array_map(fn (array $f): string => $f['key'] . ' ' . $f['text'], PageTexts::placeholders(PageTexts::sections($other))), Kaleta\Builder\SampleContent::find($other)],
    [['tla.text [Call us]', 'cen.plany.0.nazev [Plan]', 'cen.plany.0.cena [price]', 'cen.plany.0.funkce [Two]', 'osa.udalosti.0.datum [year]', 'osa.udalosti.0.obsah [who]'], []]);
})();
