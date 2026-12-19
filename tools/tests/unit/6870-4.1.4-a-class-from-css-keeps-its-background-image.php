<?php

declare(strict_types=1);

use Kaleta\Builder\HtmlConverter;
use Kaleta\Builder\Style;

/* ---------- 4.1.4: background-image: url(own media) of a class becomes the style property, nothing else of url() is let in ---------- */

$u6870 = function (string $css): array {
    $c = HtmlConverter::convert('<style>' . $css . '</style>', true);

    return [$c['tridy_styl']['band']['zaklad'] ?? [], $c['tridy']['band'] ?? null, count($c['hlaseni'])];
};
$u6870Tile = fn (string $image): array => ['obrazek_pozadi' => $image, 'velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'top left'];
check('4.1.4: the image of a class becomes its background image; without a size it stays a tile, without a position it starts in the corner, as CSS draws it', [
    $u6870('.band { padding: 2rem; background-image: url(/media/2026/12/x.webp); background-size: cover; color: red }'),
    $u6870('.band { background-image: url("media/2026/12/x.webp") }'),
    $u6870(".band { background-image: url( '/media/x.webp' ) !important; background-position: center }"),
    $u6870('.band { background-image: url(/media/x.webp); background-size: 24px; background-repeat: no-repeat }'),
    $u6870('.band { background-image: url(/media/x.webp); background-size: contain; background-position: right top }'),
], [
    [['obrazek_pozadi' => '/media/2026/12/x.webp'], 'padding: 2rem; background-size: cover; color: red;', 0],
    [$u6870Tile('media/2026/12/x.webp'), '', 0],
    [['obrazek_pozadi' => '/media/x.webp', 'velikost_pozadi' => 'vzor'], 'background-position: center;', 0],
    [['obrazek_pozadi' => '/media/x.webp', 'poloha_pozadi' => 'top left'], 'background-size: 24px; background-repeat: no-repeat;', 0],
    [['obrazek_pozadi' => '/media/x.webp'], 'background-size: contain; background-position: right top;', 0],
]);
check('4.1.4: an outside address, a path out of Media, data:, two layers and a state are still left out and reported', array_map($u6870, [
    '.band { background-image: url(https://cdn.example/media/x.webp) }', '.band { background-image: url(//cdn.example/media/x.webp) }', '.band { background-image: url(/media/../config.php) }',
    '.band { background-image: url(/admin.php) }', '.band { background-image: url(cdn.example/media/x.webp) }', '.band { background-image: url(data:image/png;base64,AA) }',
    '.band { background-image: url(/media/a.webp), url(/media/b.webp) }', '.band { --ka-x: url(/media/a.webp) }',
]), array_map(fn (int $n): array => [[], '', $n], [1, 1, 1, 1, 1, 1, 1, 1]));
check('4.1.4: url() in own CSS, in a state and as a style value from a stylesheet stays forbidden', [Style::customCss('background-image: url(/media/x.webp)'), Style::stateCss('background-image: url(/media/x.webp)'),
    Style::fromCss('background-image', 'url(/media/x.webp)'), HtmlConverter::convert('<style>.band:hover { background-image: url(/media/x.webp) }</style>', true)['tridy_styl']], ['', '', null, []]);
check('4.1.4: the cascade holds – a colour before the image stays under it, a later background wins, a richer shorthand before it keeps the image out', [
    $u6870('.band { background: #123456; background-image: url(/media/x.webp); background-size: cover }'),
    $u6870('.band { background-image: url(/media/x.webp); background-size: cover } .band { background: #123456 }'),
    $u6870('.band { background: linear-gradient(red, blue); background-image: url(/media/x.webp) }'),
], [
    [['obrazek_pozadi' => '/media/x.webp'], 'background-color: #123456; background-size: cover;', 0],
    [['obrazek_pozadi' => '/media/x.webp'], 'background-size: cover; background: #123456;', 0],
    [[], 'background: linear-gradient(red, blue);', 1],
]);
$u6870Style = HtmlConverter::convert('<style>.band { background-image: url(media/x.webp) }</style>')['tridy_styl']['band'];
check('4.1.4: the class prints the image', str_contains(Style::css('.band', $u6870Style, '', '/sub'), 'url("/sub/media/x.webp"); background-size: auto; background-repeat: repeat; background-position: top left;'), true);
check('4.1.4: saving the CSS again keeps what the builder set beside the image and drops the old image\'s size', Style::mergeStates(['zaklad' => ['obrazek_pozadi' => 'media/new.webp']],
    ['zaklad' => ['obrazek_pozadi' => 'media/old.webp', 'velikost_pozadi' => 'vzor', 'zobrazeni' => 'flex'], 'hover' => ['barva' => 'text']]),
    ['zaklad' => ['obrazek_pozadi' => 'media/new.webp', 'zobrazeni' => 'flex'], 'hover' => ['barva' => 'text']]);
