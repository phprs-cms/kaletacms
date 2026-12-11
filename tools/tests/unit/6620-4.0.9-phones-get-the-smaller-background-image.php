<?php

declare(strict_types=1);

use Kaleta\Builder\Style;

/* ---------- 4.0.9: a phone gets the 1200 px file of an element's background image; its preload names the same file ---------- */
[$u6620Img, $u6620Mid] = ['media/2026/12/hero.jpg', 'media/2026/12/hero-1200.jpg'];
check('4.0.9: the 1200 px variant keeps the stored address\'s prefix; a variant, a foreign or an odd address has none', array_map(Style::mediumVariant(...), [
    $u6620Img, '/web/media/2026/12/hero.png', 'media/2026/12/a-b.webp', $u6620Mid, 'media/2026/12/hero-nahled.jpg', 'https://example.com/media/2026/12/hero.jpg', 'media/hero.jpg', 'media/2026/12/hero.gif', 'image/a/b/c/media/2026/12/x.jpg',
]), [$u6620Mid, '/web/media/2026/12/hero-1200.png', 'media/2026/12/a-b-1200.webp', null, null, null, null, null, null]);

// the file check is the caller's (Context::phoneImage); here a callable that knows which variants exist
$u6620Phone = static fn (string $image): ?string => Style::mediumVariant($image);
$u6620None = static fn (string $image): ?string => null;
$u6620Url = static fn (string $css): array => preg_match_all('/url\("([^"]+)"\)/', $css, $m) ? $m[1] : [];
$u6620Mobile = static function (string $css): string {
    preg_match('/@media \(max-width: 767px\) \{ (.*) \}\n/', $css, $m);

    return $m[1] ?? '';
};
$u6620Href = static function (string $links, string $media): string {
    preg_match('/href="([^"]+)" media="' . preg_quote($media, '/') . '"/', $links, $m);

    return $m[1] ?? '';
};
$u6620Base = ['zaklad' => ['obrazek_pozadi' => $u6620Img, 'prekryv' => 'cerna', 'velikost_pozadi' => 'contain', 'poloha_pozadi' => 'top']];
$u6620Css = Style::css('#s-a', $u6620Base, '', '/web', null, $u6620Phone);
$u6620Links = Style::backgroundPreload($u6620Base, '', '/web', $u6620Phone);
check('4.0.9: the phone\'s rule swaps only the file – the overlay, size and position stay those of the base state', [
    $u6620Url($u6620Css), $u6620Mobile($u6620Css), str_contains($u6620Css, 'background-size: contain') && str_contains($u6620Css, 'background-position: top'),
], [['/web/' . $u6620Img, '/web/' . $u6620Mid],
    '#s-a { background-image: linear-gradient(var(--ka-prekryv, transparent), var(--ka-prekryv, transparent)), url("/web/' . $u6620Mid . '"); }', true]);
check('4.0.9: the preloaded phone file is exactly the address the phone\'s CSS has; wider screens keep the original', [
    $u6620Href($u6620Links, '(max-width: 767px)'), $u6620Href($u6620Links, '(max-width: 767px)') === $u6620Url($u6620Mobile($u6620Css))[0],
    $u6620Href($u6620Links, '(min-width: 1024px)'), $u6620Href($u6620Links, '(min-width: 768px) and (max-width: 1023px)'), substr_count($u6620Links, '<link '),
], ['/web/' . $u6620Mid, true, '/web/' . $u6620Img, '/web/' . $u6620Img, 3]);
$u6620Slash = ['zaklad' => ['obrazek_pozadi' => '/web/' . $u6620Img]];
check('4.0.9: a stored address with the installation path keeps it, in the CSS and in the preload alike', [
    $u6620Url($u6620Mobile(Style::css('#s-a', $u6620Slash, '', '/web', null, $u6620Phone))), $u6620Href(Style::backgroundPreload($u6620Slash, '', '/web', $u6620Phone), '(max-width: 767px)'),
], [['/web/' . $u6620Mid], '/web/' . $u6620Mid]);
$u6620Merged = Style::css('#s-a', ['zaklad' => ['obrazek_pozadi' => $u6620Img], 'mobil' => ['odsazeni_y' => 'l'], 'hover_mobil' => ['pruhlednost' => '0.9']], '', '', null, $u6620Phone);
check('4.0.9: the phone\'s own properties and the smaller file share one rule in one media block', [
    substr_count($u6620Merged, '@media (max-width: 767px)'), preg_match('/@media \(max-width: 767px\) \{ #s-a \{ padding-block: [^;]+; background-image: [^}]+-1200\.jpg"\); \}/', $u6620Merged),
], [1, 1]);

// when the phone shows the original: no variant, no own decision of the base image, a class (no $phone) – the CSS and the preload stay as 4.0.8 wrote them
$u6620Same = static fn (array $style, string $custom = ''): array => [
    Style::css('#s-a', $style, $custom, '', null, $u6620Phone) === Style::css('#s-a', $style, $custom),
    Style::backgroundPreload($style, $custom, '', $u6620Phone) === Style::backgroundPreload($style, $custom),
];
check('4.0.9: the original stays on a phone without a variant, with an image or gradient of the tablet or the phone, a pattern, a foreign image or own CSS about the background', [
    Style::css('#s-a', $u6620Base, '', '', null, $u6620None) === Style::css('#s-a', $u6620Base),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img], 'mobil' => ['obrazek_pozadi' => 'media/2026/12/phone.jpg']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img], 'tablet' => ['obrazek_pozadi' => 'media/2026/12/tablet.jpg']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img], 'mobil' => ['prechod' => 'linear-gradient(180deg, var(--ka-barva-pozadi), var(--ka-barva-plocha))']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img, 'velikost_pozadi' => 'vzor']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img], 'css' => ['mobil' => 'float: none;']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => 'https://example.com/media/2026/12/hero.jpg']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img]], 'background-position: left;'),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Mid]]),
    $u6620Same(['mobil' => ['obrazek_pozadi' => $u6620Img]]),
], [true, [true, true], [true, true], [true, true], [true, true], [true, true], [true, true], [true, true], [true, true], [true, true]]);
check('4.0.9: a variant that would not pass as a background image is not used', [
    Style::phoneImage(['zaklad' => ['obrazek_pozadi' => $u6620Img]], '', fn (string $i): string => 'media/a".jpg'),
    Style::phoneImage(['zaklad' => ['obrazek_pozadi' => $u6620Img]], '', fn (string $i): string => $i),
    Style::phoneImage(['zaklad' => ['obrazek_pozadi' => $u6620Img]], '', $u6620Phone),
], [null, null, $u6620Mid]);
check('4.0.9: the original size (auto) in any state keeps the original on a phone – the 1200 px file would draw a smaller picture', [
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img, 'velikost_pozadi' => 'auto']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img], 'tablet' => ['velikost_pozadi' => 'auto']]),
    $u6620Same(['zaklad' => ['obrazek_pozadi' => $u6620Img], 'mobil' => ['velikost_pozadi' => 'auto']]),
    Style::phoneImage(['zaklad' => ['obrazek_pozadi' => $u6620Img, 'velikost_pozadi' => 'cover']], '', $u6620Phone),
], [[true, true], [true, true], [true, true], $u6620Mid]);
