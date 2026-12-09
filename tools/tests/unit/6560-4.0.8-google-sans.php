<?php

declare(strict_types=1);

/* ---------- 4.0.8: Google Sans – the admin font, a bundled site font, the default of new sites; old sites render as before ---------- */
use Kaleta\Builder\DesignSystem;
use Kaleta\Builder\Library;

$gsLatin = 'image/pisma/google-sans-latin.woff2';
$gsLatinExt = 'image/pisma/google-sans-latin-ext.woff2';

// a site that never saved a design system, and one saved by 4.0.7 with its defaults: no Google Sans, no @font-face, no preload
$gsOld = [DesignSystem::sanitize([]), DesignSystem::sanitize(json_decode('{"barvy":{"primarni":"#2b5be3"},"pismo_titulky":"moderni","pismo_text":"moderni"}', true))];
check('4.0.8 Google Sans: the defaults keep the system font, so a site without a design system or with the old default renders no Google Sans, no @font-face and no preload', array_map(fn (array $ds): array => [
    $ds['pismo_text'], $ds['pismo_titulky'], str_contains(DesignSystem::css($ds, '/web'), 'Google Sans'), str_contains(DesignSystem::css($ds, '/web'), '@font-face'), DesignSystem::fontPreloads($ds, '/web')], $gsOld),
    [['moderni', 'moderni', false, false, ''], ['moderni', 'moderni', false, false, '']]);
check('4.0.8 Google Sans: the CSS of an old design system opens with the cascade layers and the tokens, as 4.0.7 wrote it – nothing in front of them',
    array_map(fn (array $ds): bool => str_starts_with(DesignSystem::css($ds, '/web'), DesignSystem::LAYERS . "\n@layer tokeny {\n:root {\n"), $gsOld), [true, true]);

// new sites: every style and every starter site has Google Sans for text, and for headings where the style had the system sans-serif
check('4.0.8 Google Sans: every style sets it for the text; Business for the headings too; the serif, rounded and grotesque headings stay',
    array_map(fn (string $key): array => [DesignSystem::preset($key)['pismo_text'], DesignSystem::preset($key)['pismo_titulky']], array_combine(array_keys(DesignSystem::PRESETS), array_keys(DesignSystem::PRESETS))),
    ['firemni' => ['google-sans', 'google-sans'], 'remeslo' => ['google-sans', 'klasicke'], 'pratelsky' => ['google-sans', 'zaoblene'], 'elegantni' => ['google-sans', 'elegantni'], 'technologie' => ['google-sans', 'grotesk']]);
check('4.0.8 Google Sans: the installer starts every starter site (and the empty site for a move, which takes the business style) from a style with it',
    array_values(array_unique(array_map(fn (array $site): string => (string) DesignSystem::preset($site['predvolba'])['pismo_text'], Library::SITES))), ['google-sans']);
check('4.0.8 Google Sans: Site appearance and MCP offer it for headings and text, and sanitize() keeps it', [
    isset(Kaleta\Front\SiteIdentity::TITLE_FONTS['google-sans'], Kaleta\Front\SiteIdentity::TEXT_FONTS['google-sans']),
    DesignSystem::sanitize(['pismo_titulky' => 'google-sans', 'pismo_text' => 'google-sans'])['pismo_titulky'], DesignSystem::fontFamily(DesignSystem::sanitize(['pismo_text' => 'google-sans']), 'google-sans', false)],
    [true, 'google-sans', '"Google Sans", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif']);

// the @font-face only on a site that uses it: its nine faces (the subsets) once, Latin last, from the site's own server, swapping
$gsFaces = fn (array $ds): array => [substr_count($css = DesignSystem::css(DesignSystem::sanitize($ds), '/web'), '@font-face { font-family: "Google Sans"'),
    str_contains($css, 'src: url("/web/' . $gsLatin . '") format("woff2"); font-weight: 400 700; font-display: swap; unicode-range: U+0000-00FF'),
    str_contains($css, 'src: url("/web/' . $gsLatinExt . '") format("woff2"); font-weight: 400 700; font-display: swap; unicode-range: U+0100-02BA'),
    str_ends_with(trim(explode("\n@layer tokeny {", $css)[0]), 'src: url("/web/' . $gsLatin . '") format("woff2"); font-weight: 400 700; font-display: swap; unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD; }'),
    str_contains($css, '--ka-pismo-text: "Google Sans"'), str_contains($css, '--ka-pismo-titulky: "Google Sans"'), preg_match('#https?://#', $css)];
check('4.0.8 Google Sans: its @font-face comes only with the choice – for headings, for text or both, always the nine faces with Latin last, never twice, never from another server', [
    $gsFaces(['pismo_titulky' => 'google-sans', 'pismo_text' => 'moderni']), $gsFaces(['pismo_titulky' => 'klasicke', 'pismo_text' => 'google-sans']), $gsFaces(['pismo_titulky' => 'google-sans', 'pismo_text' => 'google-sans'])],
    [[9, true, true, true, false, true, 0], [9, true, true, true, true, false, 0], [9, true, true, true, true, true, 0]]);

// preloading: the Latin file only, once, next to a custom font's file
$gsCustom = ['vlastni_pisma' => [['nazev' => 'Firma Serif', 'soubor' => 'media/pisma/firma-serif.woff2', 'tucny' => '']]];
check('4.0.8 Google Sans: the head preloads its Latin file once (never Latin Extended), with a custom heading font both files', [
    DesignSystem::fontPreloads(['pismo_text' => 'google-sans', 'pismo_titulky' => 'google-sans'], '/web'),
    DesignSystem::fontPreloads(['pismo_text' => 'google-sans', 'pismo_titulky' => 'vlastni-1'] + $gsCustom),
    DesignSystem::fontPreloads(['pismo_text' => 'moderni', 'pismo_titulky' => 'google-sans'])],
    ['<link rel="preload" href="/web/' . $gsLatin . '" as="font" type="font/woff2" crossorigin>',
        '<link rel="preload" href="/' . $gsLatin . '" as="font" type="font/woff2" crossorigin>' . "\n" . '<link rel="preload" href="/media/pisma/firma-serif.woff2" as="font" type="font/woff2" crossorigin>',
        '<link rel="preload" href="/' . $gsLatin . '" as="font" type="font/woff2" crossorigin>']);

// the files: WOFF2, within the budget the owner was given, with the licence; the admin and the site use the same files and ranges
$gsSizes = array_map(fn (string $f): int => (int) @filesize(KALETA_ROOT . '/' . $f), [$gsLatin, $gsLatinExt]);
$gsAdminCss = (string) file_get_contents(KALETA_ROOT . '/image/pismo.css');
check('4.0.8 Google Sans: the Latin and Latin Extended WOFF2 files exist, together under 300 KB, with the SIL OFL next to them; Bricolage is gone from image/pisma', [
    array_map(fn (string $f): string => (string) file_get_contents(KALETA_ROOT . '/' . $f, false, null, 0, 4), [$gsLatin, $gsLatinExt]),
    min($gsSizes) > 10000 && array_sum($gsSizes) < 300 * 1024, str_contains((string) @file_get_contents(KALETA_ROOT . '/image/pisma/OFL-google-sans.txt'), 'SIL OPEN FONT LICENSE Version 1.1'),
    glob(KALETA_ROOT . '/image/pisma/bricolage*') ?: []],
    [['wOF2', 'wOF2'], true, true, []]);
check('[source-pin] 4.0.8 Google Sans: image/pismo.css declares the same files and unicode-ranges as DesignSystem::BUNDLED', array_map(fn (string $file, string $range): bool => str_contains($gsAdminCss, 'url("' . substr($file, strlen('image/')) . '")') && str_contains($gsAdminCss, 'unicode-range: ' . $range . ';'),
    array_keys(DesignSystem::BUNDLED['google-sans'][2]), DesignSystem::BUNDLED['google-sans'][2]), array_fill(0, count(DesignSystem::BUNDLED['google-sans'][2]), true));
// review: the faces must reach a browser that cached the 4.0.7 files – pismo.css is linked with ?v= next to admin.css and
// install.css in every page that has them, never @imported (an @import url has no version, and .htaccess caches CSS for a year)
$gsViews = array_filter([...glob(KALETA_ROOT . '/system/views/admin/*.php') ?: [], ...glob(KALETA_ROOT . '/system/views/admin/*/*.php') ?: [], ...glob(KALETA_ROOT . '/system/views/install/*.php') ?: []],
    fn (string $f): bool => preg_match('#<link rel="stylesheet" href="[^"]*image/(admin|install)\.css#', (string) file_get_contents($f)) === 1);
check('4.0.8 Google Sans: every page with the admin or installer stylesheet links image/pismo.css with the version, just before it; no stylesheet @imports it (a structural rule over the views)', [
    count($gsViews) >= 7,
    array_values(array_map(fn (string $f): string => substr($f, strlen(KALETA_ROOT) + 1), array_filter($gsViews, fn (string $f): bool => preg_match('#<link rel="stylesheet" href="[^"]*image/pismo\.css(\'\)\) \?>)?\?v=<\?= [^>]+\?>">\s*\n<link rel="stylesheet" href="[^"]*image/(admin|install)\.css#', (string) file_get_contents($f)) !== 1))),
    array_values(array_map('basename', array_filter(glob(KALETA_ROOT . '/image/*.css') ?: [], fn (string $f): bool => preg_match('/@import[^;]*pismo/', (string) file_get_contents($f)) === 1)))],
    [true, [], []]);
check('4.0.8 Google Sans: the admin, the builder and the installer name Google Sans first and Bricolage nowhere', [
    str_contains((string) file_get_contents(KALETA_ROOT . '/image/admin.css'), '--pismo: "Google Sans", system-ui'),
    str_contains((string) file_get_contents(KALETA_ROOT . '/image/install.css'), '"Google Sans", system-ui'),
    array_values(array_filter(glob(KALETA_ROOT . '/image/*.css') ?: [], fn (string $f): bool => stripos((string) file_get_contents($f), 'bricolage') !== false))],
    [true, true, []]);

// review: Google Sans is the text font of every new site, whatever its language – the bundled files must have the letters
// of every script FontScripts knows and of Vietnamese (its own subset), so a fresh Cyrillic, Greek, Arabic, Hebrew or
// Vietnamese site renders in one font and starts without a font warning
$gsRanges = array_merge(...array_map(fn (string $range): array => array_map(function (string $part): array {
    [$from, $to] = array_pad(explode('-', substr(trim($part), 2)), 2, null);

    return [hexdec($from), hexdec($to ?? $from)];
}, explode(',', $range)), array_values(DesignSystem::BUNDLED['google-sans'][2])));
$gsUncovered = fn (string $text): string => implode('', array_filter(mb_str_split($text), fn (string $c): bool => array_filter($gsRanges, fn (array $r): bool => mb_ord($c) >= $r[0] && mb_ord($c) <= $r[1]) === []));
check('4.0.8 Google Sans: a fresh Business site in a Cyrillic, Greek, Arabic or Hebrew language has no font warning', array_map(fn (string $lang): array => Kaleta\Builder\FontScripts::problems(DesignSystem::preset('firemni'), [$lang]),
    $gsLangs = ['uk' => 'uk', 'ru' => 'ru', 'bg' => 'bg', 'sr' => 'sr', 'mk' => 'mk', 'el' => 'el', 'ar' => 'ar', 'he' => 'he']), array_map(fn (): array => [], $gsLangs));
check('4.0.8 Google Sans: its faces declare every letter of Ukrainian, Greek, Arabic, Hebrew and Vietnamese text', array_map($gsUncovered, [
    'Привіт, ґанок, їжак, Єва, №', 'Ελληνικά ἀρχή ῥῆμα', 'مرحبا بالعالم ١٢٣ ؟', 'שלום עולם ₪', 'Tiếng Việt: ạ ả ấ ầ ẩ ẫ ậ ắ ằ ẳ ẵ ặ ẹ ẻ ẽ ế ề ể ễ ệ ỉ ị ọ ỏ ố ồ ổ ỗ ộ ớ ờ ở ỡ ợ ụ ủ ứ ừ ử ữ ự ỳ ỵ ỷ ỹ đ ơ ư ₫']), ['', '', '', '', '']);
$gsFiles = array_keys(DesignSystem::BUNDLED['google-sans'][2]);
check('4.0.8 Google Sans: every declared file is a WOFF2 next to the licence, all of them under 300 KB together; Latin is the one preloaded', [
    array_values(array_unique(array_map(fn (string $f): string => (string) @file_get_contents(KALETA_ROOT . '/' . $f, false, null, 0, 4), $gsFiles))),
    array_sum(array_map(fn (string $f): int => (int) @filesize(KALETA_ROOT . '/' . $f), $gsFiles)) < 300 * 1024, count($gsFiles), DesignSystem::BUNDLED['google-sans'][3]],
    [['wOF2'], true, 9, $gsLatin]);
