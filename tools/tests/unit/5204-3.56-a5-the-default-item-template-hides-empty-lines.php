<?php

declare(strict_types=1);

/* ---------- 3.56 A5: the generated item template shows a line only when its field is filled ---------- */
$a565Collection = ['idk' => 0, 'seo_link' => 'kontakty', 'detail' => 1, 'preset' => '', 'pole' => [
    ['klic' => 'telefon', 'popisek' => 'Telefon', 'typ' => 'text'], ['klic' => 'bio', 'popisek' => 'O mně', 'typ' => 'html'],
    ['klic' => 'adresa', 'popisek' => 'Adresa', 'typ' => 'radky'], ['klic' => 'foto', 'popisek' => 'Foto', 'typ' => 'obrazek'],
    ['klic' => 'web', 'popisek' => 'Web', 'typ' => 'odkaz'], ['klic' => 'cena', 'popisek' => 'Cena', 'typ' => 'cislo'],
]];
$a565Template = Kaleta\Builder\Collections::defaultTemplate($a565Collection);
$a565Lines = $a565Template['deti'][0]['deti'][0]['deti'];
check('3.56 A5: the default template – the text lines and the longer texts carry vyplneno of their field (it survived sanitize), the heading, image and button none', [
    array_map(fn (array $e): array => [$e['typ'], $e['podminky'] ?? []], $a565Lines),
    Kaleta\Builder\Build::sanitize($a565Template)[0] == $a565Template,
], [[
    ['nadpis', []], ['text', ['vyplneno' => ['telefon']]], ['text', ['vyplneno' => ['bio']]], ['text', ['vyplneno' => ['adresa']]],
    ['obrazek', []], ['tlacitko', []], ['text', ['vyplneno' => ['cena']]],
], true]);
// an item with every field filled renders as on 3.55 (the same template without the conditions); ids are normalised
$a565Item = ['nazev' => 'Anna', 'seo_link' => 'anna', 'datum' => '2026-01-15 10:00:00', 'obrazek' => '', 'data' => ['telefon' => '123 456', 'bio' => '<p>Ahoj</p>',
    'adresa' => "Ulice 1\nMěsto", 'foto' => 'media/anna.jpg', 'web' => 'https://example.com/', 'cena' => '1490']];
$a565Html = function (array $template, array $item) use ($a565Collection): string {
    $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
    $k = new Kaleta\Builder\Context($app);
    $k->item = Kaleta\Builder\Collections::values($a565Collection, $item, fn (string $path): string => '/' . $path);
    $ids = [];

    return (string) preg_replace_callback('/\b[a-z0-9]{7}\b/', function (array $m) use (&$ids): string {
        return $ids[$m[0]] ??= 'id' . count($ids);
    }, Kaleta\Builder\Build::html($template, $k));
};
$a565Without = $a565Template;
foreach ($a565Without['deti'][0]['deti'][0]['deti'] as $a565I => $a565Line) {
    unset($a565Without['deti'][0]['deti'][0]['deti'][$a565I]['podminky']);
}
$a565Empty = ['data' => ['foto' => 'media/anna.jpg']] + $a565Item;
check('3.56 A5: every field filled – the page is as on 3.55.0; empty fields – no "Telefon:" label, no empty text block, the image stays', [
    $a565Html($a565Template, $a565Item) === $a565Html($a565Without, $a565Item),
    str_contains($a565Html($a565Template, $a565Item), '<strong>Telefon:</strong> 123 456'),
    str_contains($a565Html($a565Template, $a565Empty), 'Telefon:'), str_contains($a565Html($a565Without, $a565Empty), 'Telefon:'),
    substr_count($a565Html($a565Template, $a565Empty), 'ka-text'), substr_count($a565Html($a565Without, $a565Empty), 'ka-text') > 0,
    str_contains($a565Html($a565Template, $a565Empty), 'media/anna.jpg'),
], [true, true, false, true, 0, true, true]);
