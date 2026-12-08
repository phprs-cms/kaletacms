<?php

declare(strict_types=1);

use Kaleta\Builder\Style;
use Kaleta\Core\Language;
use Kaleta\Core\Quotes;

/* ---------- 4.0.7: the background image of a page's first section starts loading with the stylesheets ---------- */
$u6430 = static fn (array $style, string $css = '', string $base = ''): string => Style::backgroundPreload($style, $css, $base);
$u6430Link = static fn (string $file, string $media = ''): string => '<link rel="preload" as="image" href="' . $file . '"' . ($media !== '' ? ' media="' . $media . '"' : '') . ' fetchpriority="high">';
[$u6430Img, $u6430Phone] = ['media/2026/12/hero.jpg', 'media/2026/12/phone.jpg'];
check('4.0.7: one image for every width is one link without media, with the address the CSS has (also in a subfolder)', [
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img, 'prekryv' => 'cerna'], 'mobil' => ['poloha_pozadi' => 'top', 'odsazeni_y' => 'l']]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img]], '', '/web'), str_contains(Style::css('#a', ['zaklad' => ['obrazek_pozadi' => $u6430Img]], '', '/web'), 'url("/web/' . $u6430Img . '")'),
    $u6430(['zaklad' => ['obrazek_pozadi' => '/web/' . $u6430Img]], '', '/web'),
], [$u6430Link('/' . $u6430Img), $u6430Link('/web/' . $u6430Img), true, $u6430Link('/web/' . $u6430Img)]);
[$u6430Wide, $u6430Mid, $u6430Small] = ['(min-width: 1024px)', '(min-width: 768px) and (max-width: 1023px)', '(max-width: 767px)'];
check('4.0.7: a phone or a tablet with its own image, hidden or with a gradient gets only what it shows', [
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img], 'mobil' => ['obrazek_pozadi' => $u6430Phone]]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img], 'tablet' => ['obrazek_pozadi' => $u6430Phone]]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img], 'mobil' => ['zobrazeni' => 'none']]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img], 'tablet' => ['zobrazeni' => 'none'], 'mobil' => ['zobrazeni' => 'revert-layer']]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img], 'mobil' => ['prechod' => 'linear-gradient(180deg, var(--ka-barva-pozadi), var(--ka-barva-plocha))']]),
    $u6430(['mobil' => ['obrazek_pozadi' => $u6430Phone]]),
], [
    $u6430Link('/' . $u6430Img, $u6430Wide) . "\n" . $u6430Link('/' . $u6430Img, $u6430Mid) . "\n" . $u6430Link('/' . $u6430Phone, $u6430Small),
    $u6430Link('/' . $u6430Img, $u6430Wide) . "\n" . $u6430Link('/' . $u6430Phone, $u6430Mid) . "\n" . $u6430Link('/' . $u6430Phone, $u6430Small),
    $u6430Link('/' . $u6430Img, $u6430Wide) . "\n" . $u6430Link('/' . $u6430Img, $u6430Mid),
    $u6430Link('/' . $u6430Img, $u6430Wide) . "\n" . $u6430Link('/' . $u6430Img, $u6430Small),
    $u6430Link('/' . $u6430Img, $u6430Wide) . "\n" . $u6430Link('/' . $u6430Img, $u6430Mid),
    $u6430Link('/' . $u6430Phone, $u6430Small),
]);
check('4.0.7: nothing for no image, a foreign one, a pattern, a hidden section or own CSS about the background or the display', [
    $u6430([]), $u6430(['zaklad' => ['pozadi' => 'plocha']]), $u6430(['zaklad' => ['obrazek_pozadi' => 'https://example.com/a.jpg']]), $u6430(['zaklad' => ['obrazek_pozadi' => 'media/a".jpg']]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img, 'velikost_pozadi' => 'vzor']]), $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img, 'zobrazeni' => 'none']]),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img]], 'background: red;'), $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img]], 'color: red; display:none;'),
    $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img], 'css' => ['mobil' => 'background: none;']]), $u6430(['zaklad' => ['obrazek_pozadi' => $u6430Img]], 'letter-spacing: 1px;') !== '',
], ['', '', '', '', '', '', '', '', '', true]);

/* ---------- 4.0.7: a count sentence is right for one ---------- */
check('4.0.7: a quote with one line without a price says so in words right for one', array_map(
    fn (string $code): ?string => Language::runWith($code, fn (): ?string => Quotes::sendRefusal(['status' => 'draft', 'lines' => [[]], 'totals' => ['unpriced' => 1]]), 'admin-'),
    ['en', 'cs', 'de', 'es'],
), ['Fill the price of every line first – lines without a price: 1.', 'Nejdřív vyplňte cenu každého řádku – řádky bez ceny: 1.',
    'Füllen Sie zuerst den Preis jeder Zeile aus – Zeilen ohne Preis: 1.', 'Primero complete el precio de cada línea; líneas sin precio: 1.']);
