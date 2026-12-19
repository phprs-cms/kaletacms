<?php

declare(strict_types=1);

use Kaleta\Builder\HtmlConverter;
use Kaleta\Core\WpContent;

/* ---------- 4.1.3: a figure with several photos becomes a Gallery, a photo keeps its link and its caption ---------- */

$c6830Find = function (array $tree, string $type) use (&$c6830Find): array {
    $found = [];
    foreach ($tree['deti'] ?? [] as $child) {
        $found = [...$found, ...($child['typ'] === $type ? [$child['obsah']] : []), ...$c6830Find($child, $type)];
    }

    return $found;
};
$c6830Photos = fn (array $gallery): array => array_map(fn (array $f): string => $f['src'] . '=' . $f['alt'], $gallery['fotky']);
$c6830Up = 'https://old.example/wp-content/uploads/';
$c6830Img = fn (string $name, string $alt = ''): string => '<img src="' . $c6830Up . $name . '" alt="' . $alt . '">';

// the shape WpContent makes of a WordPress gallery
$c6830 = HtmlConverter::convert('<figure class="galerie">' . $c6830Img('1.jpg', 'One') . $c6830Img('2.jpg') . $c6830Img('3.jpg', 'Three') . '<figcaption>Our hall</figcaption></figure>');
$c6830Gallery = $c6830Find($c6830['stavba'], 'galerie');
check('4.1.3: a figure with three photos is one Gallery with all of them and the caption, nothing is reported', [
    count($c6830Gallery), $c6830Photos($c6830Gallery[0] ?? ['fotky' => []]), $c6830Gallery[0]['popisek'] ?? '', $c6830Find($c6830['stavba'], 'obrazek'), $c6830['hlaseni'],
], [1, [$c6830Up . '1.jpg=One', $c6830Up . '2.jpg=', $c6830Up . '3.jpg=Three'], 'Our hall', [], []]);

// nested figures with links and captions of their own
$c6830 = HtmlConverter::convert('<figure class="wp-block-gallery">'
    . '<figure><a href="' . $c6830Up . '1-scaled.jpg">' . $c6830Img('1-300x200.jpg') . '</a><figcaption>Front <b>gate</b></figcaption></figure>'
    . '<figure><a href="https://old.example/shop">' . $c6830Img('2.jpg', 'Shop') . '</a><figcaption>Our shop</figcaption></figure></figure>');
$c6830Gallery = $c6830Find($c6830['stavba'], 'galerie');
check('4.1.3: a photo\'s own caption fills an empty description; a link elsewhere and a second caption are reported, a link to the full size is not', [
    $c6830Photos($c6830Gallery[0] ?? ['fotky' => []]), $c6830Gallery[0]['popisek'] ?? null, $c6830['hlaseni'],
], [[$c6830Up . '1-300x200.jpg=Front gate', $c6830Up . '2.jpg=Shop'], '', [
    'Links of gallery photos were left out (1) – a photo in a Gallery opens full screen.',
    'Captions of gallery photos that have their own description were left out (1).',
]]);

$c6830 = HtmlConverter::convert('<figure>' . implode('', array_map(fn (int $i): string => $c6830Img($i . '.jpg'), range(1, 130))) . '<figcaption>All</figcaption></figure>');
$c6830Gallery = $c6830Find($c6830['stavba'], 'galerie');
check('4.1.3: a gallery over the limit of one element continues in further ones, no photo is lost', [
    array_map(fn (array $g): array => [count($g['fotky']), $g['popisek']], $c6830Gallery), count($c6830['hlaseni']),
], [[[60, ''], [60, ''], [10, 'All']], 1]);

$c6830Link = fn (string $html): string => $c6830Find(HtmlConverter::convert($html)['stavba'], 'obrazek')[0]['odkaz'] ?? 'no image';
check('4.1.3: one photo in a link stays an Image with the link; a link to its own full size is not carried', [
    $c6830Link('<figure><a href="/reference">' . $c6830Img('a.jpg') . '</a></figure>'),
    $c6830Link('<figure><a href="' . $c6830Up . 'a.jpg">' . $c6830Img('a-1024x768.jpg') . '</a></figure>'),
    $c6830Link('<figure><a href="/price-list.pdf">' . $c6830Img('a.jpg') . '</a></figure>'),
    $c6830Link('<figure>' . $c6830Img('a.jpg') . '</figure>'),
], ['/reference', '', '/price-list.pdf', '']);

$c6830 = HtmlConverter::convert('<figure>' . $c6830Img('a.jpg') . '<p>Text</p>' . $c6830Img('b.jpg') . '</figure>');
check('4.1.3: a figure with more than photos converts as before, but says that a photo is missing', [
    count($c6830Find($c6830['stavba'], 'obrazek')), count($c6830Find($c6830['stavba'], 'galerie')), $c6830['hlaseni'],
], [1, 0, ['A figure with more than images and captions kept only its first image – images left out: 1.']]);

// lazy loading: the photo stands in <img> and once more in <noscript>
$c6830Lazy = fn (string ...$src): array => array_map(fn (string $s): string => '<img src="' . $s . '" alt="A">', $src);
$c6830Shape = function (string $html) use ($c6830Find, $c6830Photos): array {
    $tree = HtmlConverter::convert($html)['stavba'];

    return [array_map(fn (array $i): string => $i['src'] . '=' . $i['popisek'], $c6830Find($tree, 'obrazek')), array_map($c6830Photos, $c6830Find($tree, 'galerie'))];
};
[$c6830A, $c6830B, $c6830Small, $c6830Blank] = $c6830Lazy($c6830Up . 'a.jpg', $c6830Up . 'b.jpg', $c6830Up . 'a-300x200.jpg', 'data:image/gif;base64,R0lGOD');
check('4.1.3: a lazy photo with its copy in <noscript> is one Image, not a Gallery of the same photo twice; the copy counts where the photo itself is only a placeholder', [
    $c6830Shape('<figure>' . $c6830Small . '<noscript>' . $c6830A . '</noscript><figcaption>Cap</figcaption></figure>'),
    $c6830Shape('<figure>' . $c6830Blank . '<noscript>' . $c6830A . '</noscript><figcaption>Cap</figcaption></figure>'),
    $c6830Shape('<figure><noscript>' . $c6830A . '</noscript></figure>'),
    $c6830Shape('<figure>' . $c6830A . $c6830Blank . '<noscript>' . $c6830B . '</noscript></figure>'),
], [
    [[$c6830Up . 'a-300x200.jpg=Cap'], []], [[$c6830Up . 'a.jpg=Cap'], []], [[$c6830Up . 'a.jpg='], []], [[], [[$c6830Up . 'a.jpg=A', $c6830Up . 'b.jpg=A']]],
]);

/* ---------- the WordPress side ---------- */

$c6830Block = '<!-- wp:gallery {"ids":[1,2]} --><figure class="wp-block-gallery"><ul><li><figure>' . $c6830Img('1.jpg') . '<figcaption class="blocks-gallery-item__caption">Front gate</figcaption></figure></li>'
    . '<li><figure><a href="https://old.example/shop">' . $c6830Img('2.jpg', 'Shop') . '</a><figcaption>Our shop</figcaption></figure></li></ul><figcaption class="blocks-gallery-caption">The hall</figcaption></figure><!-- /wp:gallery -->';
$c6830Html = WpContent::sanitize($c6830Block, []);
check('4.1.3: a gallery block keeps the caption of a photo as its description and the caption of the gallery', [
    substr_count($c6830Html, '<img'), str_contains($c6830Html, 'alt="Front gate"'), str_contains($c6830Html, 'alt="Shop"'), str_contains($c6830Html, '<figcaption>The hall</figcaption>'),
], [2, true, true, true]);

check('4.1.3: what a post loses of its galleries: photo numbers, a gallery without them, a link, a second caption – never of code samples', [
    WpContent::galleryLosses('[gallery ids="7, 8" columns="2"] [gallery include=\'9\'] [gallery] <code>[gallery ids="99"]</code>' . $c6830Block),
    WpContent::galleryLosses('<p>Nothing here</p>'),
], [['ids' => [7, 8, 9], 'without_ids' => 1, 'links' => 1, 'captions' => 1], ['ids' => [], 'without_ids' => 0, 'links' => 0, 'captions' => 0]]);
check('4.1.3: [gallery] with single quotes or include finds its photos', substr_count(WpContent::sanitize("[gallery ids='7'] [gallery include=\"8\"]", [7 => $c6830Up . '7.jpg', 8 => $c6830Up . '8.jpg']), '<img'), 2);
