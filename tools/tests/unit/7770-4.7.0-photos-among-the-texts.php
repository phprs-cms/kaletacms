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
check('4.7.0 sample texts: a placeholder left as the description of a photo is one, at its field; not without a photo or at a decorative one; what MCP reports stays the same',
    [PageTexts::samplePhotos($named), PageTexts::fieldOf(PageTexts::sections($named), 'clen', '[Name]'), Kaleta\Builder\SampleContent::find($named)], [[['id' => 'clen', 'text' => '[Name]']], 'clen.alt', []]);
})();
