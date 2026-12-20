<?php

declare(strict_types=1);

use Kaleta\Builder\BackgroundShorthand;
use Kaleta\Builder\HtmlConverter;

/* ---------- 4.1.7: "background: … url(own media) …" of a class is read like its longhands, the site's own full address like a path ---------- */

$u7004 = function (string $css, string $site = ''): array {
    $c = HtmlConverter::convert('<style>' . BackgroundShorthand::ownMediaAddresses($css, $site) . '</style>', true);

    return [$c['tridy_styl']['band']['zaklad'] ?? [], $c['tridy']['band'] ?? null, count($c['hlaseni'])];
};
$u7004Same = [];
foreach ([
    'url(/media/x.webp)' => 'background-image: url(/media/x.webp)',
    '#123456 url("/media/x.webp") no-repeat center / cover' => 'background-image: url(/media/x.webp); background-color: #123456; background-repeat: no-repeat; background-position: center; background-size: cover',
    "url('/media/x.webp') right 10px top 2rem/24px auto repeat-x fixed" => 'background-image: url(/media/x.webp); background-repeat: repeat-x; background-position: right 10px top 2rem; background-size: 24px auto; background-attachment: fixed',
    'center/contain no-repeat url(/media/x.webp) var(--ka-barva-povrch)' => 'background-image: url(/media/x.webp); background-color: var(--ka-barva-povrch); background-repeat: no-repeat; background-position: center; background-size: contain',
    'rgb(0 0 0 / 40%) url(/media/x.webp) 50% 50%' => 'background-image: url(/media/x.webp); background-color: rgb(0 0 0 / 40%); background-position: 50% 50%',
] as $u7004Short => $u7004Long) {
    $u7004Same[] = [$u7004('.band { color: red; background: ' . $u7004Short . ' }') === $u7004('.band { color: red; ' . $u7004Long . ' }'), isset($u7004('.band { background: ' . $u7004Short . ' }')[0]['obrazek_pozadi'])];
}
check('4.1.7: the shorthand gives the class the same image and layout as the longhands', $u7004Same, array_fill(0, 5, [true, true]));
check('4.1.7: the shorthand resets what the rule said about the background before it, a later one takes its image away', [
    $u7004('.band { background-size: cover; background-color: red; padding: 1rem; background: url(/media/x.webp) center }'),
    $u7004('.band { background: url(/media/x.webp) center / cover; background: #123456 }'),
], [[['obrazek_pozadi' => '/media/x.webp', 'velikost_pozadi' => 'vzor'], 'padding: 1rem; background-position: center;', 0], $u7004('.band { background-image: url(/media/x.webp); background-position: center; background-size: cover; background: #123456 }')]);
check('4.1.7: layers, an overlay, an outside address, two images and a word the shorthand does not know are left out and reported as before', array_map(fn (string $v): array => $u7004('.band { background: ' . $v . ' }'), [
    'url(/media/a.webp), url(/media/b.webp)', 'linear-gradient(red, blue), url(/media/a.webp)', 'url(https://cdn.example/media/x.webp) center', 'url(/media/../config.php)', 'url(/media/a.webp) url(/media/b.webp)',
    'url(/media/a.webp) nonsense', 'url(/media/a.webp) center / cover / 2px', 'url(/media/a.webp) red blue',
]), array_fill(0, 8, [[], '', 1]));
check('4.1.7: the site\'s own full address is its path – http or https, with or without www, in a subfolder; another site stays out', [
    $u7004('.band { background-image: url(https://www.example.test/media/x.webp); background-size: cover }', 'https://www.example.test'),
    $u7004('.band { background: url("http://example.test/media/x.webp") center / cover }', 'https://www.example.test')[0],
    $u7004('.band { background: url(//example.test/sub/media/x.webp) center / cover }', 'https://example.test/sub')[0],
    $u7004('.band { background: url(/sub/media/x.webp) center / cover }', 'https://example.test/sub')[0],
    $u7004('.band { background: url(https://example.test.evil.test/media/x.webp) center / cover }', 'https://example.test'),
    $u7004('.band { background: url(https://example.test/media/../x.webp) center / cover }', 'https://example.test'),
], [[['obrazek_pozadi' => '/media/x.webp'], 'background-size: cover;', 0], ['obrazek_pozadi' => '/media/x.webp'], ['obrazek_pozadi' => '/media/x.webp'], ['obrazek_pozadi' => '/media/x.webp'], [[], '', 1], [[], '', 1]]);
