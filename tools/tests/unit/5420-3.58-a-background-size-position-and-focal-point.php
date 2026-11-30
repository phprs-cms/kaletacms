<?php

declare(strict_types=1);

use Kaleta\Builder\Style;
use Kaleta\Mcp\Vocabulary;

/* ---------- 3.58 A1–A3, A6: background size and position, the focal point of the image from Media ---------- */

$a5420Img = 'media/2026/11/hero.jpg';
$a5420Focal = fn (string $src): ?string => match ($src) {
    'media/2026/11/hero.jpg' => '30% 20%',
    'media/2026/11/mobil.jpg' => '70% 10%',
    'media/2026/11/zlo.jpg' => '30% 20%; color: red',
    default => null,
};
$a5420Bg = 'background-image: linear-gradient(var(--ka-prekryv, transparent), var(--ka-prekryv, transparent)), url("/media/2026/11/hero.jpg")';

// without a focal resolver (Library classes, Kernel) and without a focal point the output is what 3.57 wrote
check('3.58 A2: an image without size or position: cover and the centre, byte for byte as before (no resolver, or an image without a focal point)', [
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img]]),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => 'media/2026/11/jiny.jpg']], '', '', $a5420Focal),
], ['#a { ' . $a5420Bg . '; background-size: cover; background-position: center; }' . "\n",
    '#a { ' . str_replace('hero', 'jiny', $a5420Bg) . '; background-size: cover; background-position: center; }' . "\n"]);

check('3.58 A2: unset position and "focal point" both take the image\'s focal point; an explicit position wins', [
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img]], '', '', $a5420Focal),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'poloha_pozadi' => 'ohnisko']], '', '', $a5420Focal),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'poloha_pozadi' => 'top right']], '', '', $a5420Focal),
], ['#a { ' . $a5420Bg . '; background-size: cover; background-position: 30% 20%; }' . "\n",
    '#a { ' . $a5420Bg . '; background-size: cover; background-position: 30% 20%; }' . "\n",
    '#a { ' . $a5420Bg . '; background-size: cover; background-position: top right; }' . "\n"]);

check('3.58 A2: contain and original size do not repeat, a pattern repeats at its own size', [
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'velikost_pozadi' => 'contain']]),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'velikost_pozadi' => 'auto', 'poloha_pozadi' => 'bottom']]),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'top left']]),
], ['#a { ' . $a5420Bg . '; background-size: contain; background-repeat: no-repeat; background-position: center; }' . "\n",
    '#a { ' . $a5420Bg . '; background-size: auto; background-repeat: no-repeat; background-position: bottom; }' . "\n",
    '#a { ' . $a5420Bg . '; background-size: auto; background-repeat: repeat; background-position: top left; }' . "\n"]);

// per state: a smaller screen sets only what it changes; "focal point" without its own image resolves against the base image
check('3.58 A2: a tablet override without its own image writes only what it sets; its "focal point" is the base image\'s', [
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img], 'tablet' => ['velikost_pozadi' => 'contain']], '', '', $a5420Focal),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'poloha_pozadi' => 'top'], 'mobil' => ['poloha_pozadi' => 'ohnisko']], '', '', $a5420Focal),
    Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $a5420Img], 'mobil' => ['obrazek_pozadi' => 'media/2026/11/mobil.jpg']], '', '', $a5420Focal),
    Style::css('#a', ['zaklad' => ['pozadi' => 'plocha'], 'mobil' => ['poloha_pozadi' => 'ohnisko']], '', '', $a5420Focal),
], ['#a { ' . $a5420Bg . '; background-size: cover; background-position: 30% 20%; }' . "\n" . '@media (max-width: 1023px) { #a { background-size: contain; background-repeat: no-repeat; } }' . "\n",
    '#a { ' . $a5420Bg . '; background-size: cover; background-position: top; }' . "\n" . '@media (max-width: 767px) { #a { background-position: 30% 20%; } }' . "\n",
    '#a { ' . $a5420Bg . '; background-size: cover; background-position: 30% 20%; }' . "\n" . '@media (max-width: 767px) { #a { ' . str_replace('hero', 'mobil', $a5420Bg) . '; background-size: cover; background-position: 70% 10%; } }' . "\n",
    '#a { background-color: var(--ka-barva-plocha); }' . "\n" . '@media (max-width: 767px) { #a { background-position: center; } }' . "\n"]);

check('3.58 A2: an https image and a focal point that is not "x% y%" fall back to the centre; the resolver gets the stored path', [
    str_contains(Style::css('#a', ['zaklad' => ['obrazek_pozadi' => 'https://example.com/a.jpg']], '', '', fn (string $s): string => '10% 10%'), 'background-position: 10% 10%'),
    str_contains(Style::css('#a', ['zaklad' => ['obrazek_pozadi' => 'media/2026/11/zlo.jpg']], '', '', $a5420Focal), 'background-position: center;'),
    str_contains(Style::css('#a', ['zaklad' => ['obrazek_pozadi' => 'media/2026/11/zlo.jpg']], '', '', $a5420Focal), 'red'),
    [Style::focalValue('30% 40%'), Style::focalValue('100% 0%'), Style::focalValue('101% 0%'), Style::focalValue('30%  40%'), Style::focalValue(''), Style::focalValue(null), Style::focalValue("30% 40%\n")],
], [true, true, false, ['30% 40%', '100% 0%', null, null, null, null, null]]);

$a5420Errors = [];
check('3.58 A1: the two properties take only their choices (per state); junk values are refused', [
    Style::sanitize(['zaklad' => ['velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'ohnisko'], 'tablet' => ['poloha_pozadi' => 'bottom left'],
        'mobil' => ['velikost_pozadi' => '100% auto', 'poloha_pozadi' => 'center; color: red']], 'styl', $a5420Errors),
    array_keys($a5420Errors),
    array_keys(Style::PROPERTIES['velikost_pozadi'][4]), Style::PROPERTIES['poloha_pozadi'][0], Style::PROPERTIES['velikost_pozadi'][2],
], [['zaklad' => ['velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'ohnisko'], 'tablet' => ['poloha_pozadi' => 'bottom left']],
    ['styl.mobil.velikost_pozadi', 'styl.mobil.poloha_pozadi'], ['cover', 'contain', 'auto', 'vzor'], 'background-position', 'pozadi']);

check('3.58 A6: a <style> maps background-size and -position to the new properties, never the builder\'s own "pattern" or "focal point"', [
    Style::fromCss('background-size', 'contain'), Style::fromCss('background-position', 'top right'), Style::fromCss('background-position', 'center'),
    Style::fromCss('background-size', 'vzor'), Style::fromCss('background-position', 'ohnisko'), Style::fromCss('background-position', '20% 30%'),
], [['velikost_pozadi' => 'contain'], ['poloha_pozadi' => 'top right'], ['poloha_pozadi' => 'center'], null, null, null]);

$a5420Style = ['zaklad' => ['obrazek_pozadi' => $a5420Img, 'velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'ohnisko'], 'mobil' => ['velikost_pozadi' => 'cover', 'poloha_pozadi' => 'top']];
$a5420En = Vocabulary::elementToEnglish(['typ' => 'sekce', 'styl' => $a5420Style]);
check('3.58 A6: MCP names them background_size and background_position, pattern and focal_point; the round trip is exact', [
    $a5420En['style']['base'] ?? null, $a5420En['style']['mobile'] ?? null,
    Vocabulary::elementToCzech($a5420En)['styl'] === $a5420Style,
    Vocabulary::elementToCzech(['type' => 'section', 'style' => ['base' => ['velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'ohnisko']]])['styl'],
], [['background_image' => $a5420Img, 'background_size' => 'pattern', 'background_position' => 'focal_point'], ['background_size' => 'cover', 'background_position' => 'top'], true,
    ['zaklad' => ['velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'ohnisko']]]);

// the per-request resolver of the page: only the site's media (a variant counts as its original), https never asks the database;
// an SQLite ka_media (as 5210 does) – a row removed after the first look-up is still answered from the request's memory
if (extension_loaded('pdo_sqlite')) {
    $a5420Pdo = class_exists(Pdo\Sqlite::class) ? Pdo\Sqlite::connect('sqlite::memory:') : new PDO('sqlite::memory:');
    $a5420Pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $a5420Pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $a5420Pdo->exec('CREATE TABLE ka_media (ido INTEGER PRIMARY KEY, obr_poloha TEXT, ohnisko TEXT)');
    $a5420Pdo->exec("INSERT INTO ka_media (obr_poloha, ohnisko) VALUES ('media/2026/11/hero.jpg', '30% 20%'), ('media/2026/11/zlo.jpg', '1% 1%;x'), ('media/2026/11/stred.jpg', '')");
    $a5420Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    (new ReflectionProperty(Kaleta\Core\Db::class, 'pdo'))->setValue($a5420Db, $a5420Pdo);
    (new ReflectionProperty(Kaleta\Core\Db::class, 'english'))->setValue($a5420Db, false);
    $a5420App = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
    (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($a5420App, $a5420Db);
    $a5420Context = new Kaleta\Builder\Context($a5420App);
    $a5420First = $a5420Context->focalPoint('media/2026/11/hero.jpg');
    $a5420Pdo->exec('DELETE FROM ka_media WHERE ido = 1');
    check('3.58 A3: Context::focalPoint – site media only, variants map to the original, remembered per request, a bad stored value is refused', [
        $a5420First, $a5420Context->focalPoint('/kaleta/media/2026/11/hero-1200.jpg'), $a5420Context->focalPoint('media/2026/11/hero-nahled.jpg'),
        $a5420Context->focalPoint('https://example.com/media/2026/11/hero.jpg'), $a5420Context->focalPoint('media/2026/11/zlo.jpg'),
        $a5420Context->focalPoint('media/2026/11/stred.jpg'), $a5420Context->focalPoint('media/2026/11/x.svg'),
        (new Kaleta\Builder\Context($a5420App))->focalPoint('media/2026/11/hero.jpg'),
    ], ['30% 20%', '30% 20%', '30% 20%', null, null, null, null, null]);
} else {
    check('3.58 A3: Context::focalPoint over SQLite', 'pdo_sqlite is not loaded – the check did not run', 'pdo_sqlite is not loaded – the check did not run');
}
