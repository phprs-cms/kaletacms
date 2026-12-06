<?php

declare(strict_types=1);

use Kaleta\Builder\Context;
use Kaleta\Builder\Elements\BeforeAfter;
use Kaleta\Builder\Elements\Gallery;
use Kaleta\Builder\Elements\Hotspots;
use Kaleta\Builder\Elements\ItemNavigation;
use Kaleta\Builder\Elements\News;
use Kaleta\Builder\Elements\Timeline;
use Kaleta\Core\App;
use Kaleta\Core\Images;
use Kaleta\Core\Request;

/* ---------- 4.0.2: no color behind a transparent WebP, the news list without the item being read, srcset of element images ---------- */

$u6030Image = function (int $alpha, int $width = 60, int $height = 40): GdImage {
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 200, 30, 60, $alpha));
    imagefilledrectangle($image, 5, 5, 20, 20, (int) imagecolorallocatealpha($image, 200, 30, 60, 0));

    return $image;
};
$u6030File = (string) tempnam(sys_get_temp_dir(), 'u6030');
$u6030Results = [];
foreach (['lossy, opaque' => [0, 85], 'lossless, opaque' => [0, IMG_WEBP_LOSSLESS], 'lossy, transparent' => [127, 85], 'lossless, transparent' => [127, IMG_WEBP_LOSSLESS], 'lossy, half transparent' => [60, 85]] as $u6030Name => [$u6030Alpha, $u6030Quality]) {
    imagewebp($u6030Image($u6030Alpha), $u6030File, $u6030Quality);
    $u6030Results[$u6030Name] = [Images::transparentWebp($u6030File), Images::color($u6030File) !== null];
}
check('4.0.2 a WebP with transparency is told from its header and has no placeholder color; an opaque one keeps its color', $u6030Results, [
    'lossy, opaque' => [false, true], 'lossless, opaque' => [false, true], 'lossy, transparent' => [true, false], 'lossless, transparent' => [true, false], 'lossy, half transparent' => [true, false]]);
$u6030Results = [];
foreach (['', 'RIFF', 'RIFF1234WEBPVP8X', str_repeat('x', 40)] as $u6030Bytes) {
    file_put_contents($u6030File, $u6030Bytes);
    $u6030Results[] = Images::transparentWebp($u6030File);
}
unlink($u6030File);
check('4.0.2 a cut, foreign or missing file is not a transparent WebP', [...$u6030Results, Images::transparentWebp($u6030File)], [false, false, false, false, false]);

check('4.0.2 the News element knows the item being read: the same path, with or without a trailing slash', [
    News::isShown('/novinky/nova-hala', '/novinky/nova-hala'), News::isShown('/web/en/news/x/', '/web/en/news/x'),
    News::isShown('/novinky/nova-hala', '/novinky/nova'), News::isShown('/novinky/nova-hala', '/en/novinky/nova-hala'), News::isShown('/novinky/nova-hala', ''), News::isShown('/novinky/nova-hala', '/')],
    [true, true, false, false, false, false]);

$u6030Folder = KALETA_ROOT . '/media/1999/01';
$u6030Made = !is_dir(dirname($u6030Folder));
is_dir($u6030Folder) || mkdir($u6030Folder, 0775, true);
foreach (['u6030.jpg' => [1500, 1000], 'u6030-1200.jpg' => [1200, 800], 'u6030-nahled.jpg' => [640, 427], 'u6030-small.jpg' => [300, 200]] as $u6030Name => [$u6030Width, $u6030Height]) {
    imagejpeg($u6030Image(0, $u6030Width, $u6030Height), $u6030Folder . '/' . $u6030Name);
}
foreach (['' => '/index.php', '/web' => '/web/index.php'] as $u6030Base => $u6030Script) {
    $u6030Context = new Context(new App([], new Request([], [], ['SCRIPT_NAME' => $u6030Script, 'REQUEST_URI' => $u6030Base . '/'])));
    $u6030Src = 'media/1999/01/u6030.jpg';
    $u6030Set = fn (string $sizes): string => '<img src="' . $u6030Base . '/media/1999/01/u6030.jpg" srcset="' . $u6030Base . '/media/1999/01/u6030-nahled.jpg 640w, ' . $u6030Base . '/media/1999/01/u6030-1200.jpg 1200w, '
        . $u6030Base . '/media/1999/01/u6030.jpg 1500w" sizes="auto, ' . $sizes . '" width="1500" height="1000" alt="';
    $u6030Neighbour = ['nazev' => 'Next', 'seo_link' => 'next'];
    $u6030Link = (string) (new ReflectionMethod(ItemNavigation::class, 'html'))->invoke(null, '', ['nazvy' => true, 'popisek_predchozi' => 'P', 'popisek_dalsi' => 'N'], null, $u6030Neighbour, '', '/next', '', $u6030Src, $u6030Context);
    check('4.0.2 timeline, hotspots, before and after and the item navigation offer the variants of the image, with the proportions that sizes="auto" needs' . ($u6030Base === '' ? '' : ' (installed in a subfolder)'), [
        substr_count(Timeline::render(['id' => 't', 'obsah' => ['udalosti' => [['datum' => '2020', 'nazev' => 'A', 'obsah' => '', 'src' => $u6030Src, 'alt' => 'Hall']]]], '', '', $u6030Context), $u6030Set('(max-width: 767px) 100vw, 600px') . 'Hall" loading="lazy">'),
        substr_count(Hotspots::render(['id' => 'h', 'obsah' => ['src' => $u6030Src, 'alt' => 'Plan', 'body' => []]], '', '', $u6030Context), $u6030Set('(max-width: 900px) 100vw, 900px') . 'Plan" loading="lazy">'),
        substr_count(BeforeAfter::render(['id' => 'b', 'obsah' => ['obrazek_pred' => $u6030Src, 'obrazek_po' => $u6030Base . '/' . $u6030Src, 'alt_pred' => '', 'alt_po' => '', 'popisek_pred' => '', 'popisek_po' => '', 'delic' => 50]], '', '', $u6030Context), $u6030Set('(max-width: 900px) 100vw, 900px') . '" loading="lazy">'),
        substr_count($u6030Link, $u6030Set('72px') . '" loading="lazy" decoding="async">'),
    ], [1, 1, 2, 1]);
    check('4.0.2 an image without variants, a missing one and a foreign one keep only their address' . ($u6030Base === '' ? '' : ' (installed in a subfolder)'), [
        $u6030Context->lazySource('media/1999/01/u6030-small.jpg', '1px'), $u6030Context->lazySource('media/1999/01/u6030-missing.jpg', '1px'), $u6030Context->lazySource('https://example.com/media/1999/01/u6030.jpg?a=1&b="', '1px')],
        [' src="' . $u6030Base . '/media/1999/01/u6030-small.jpg"', ' src="' . $u6030Base . '/media/1999/01/u6030-missing.jpg"', ' src="https://example.com/media/1999/01/u6030.jpg?a=1&amp;b=&quot;"']);
    check('4.0.2 the gallery renders as before' . ($u6030Base === '' ? '' : ' (installed in a subfolder)'),
        Gallery::render(['id' => 'g', 'znacka' => 'div', 'obsah' => ['pomer' => '1 / 1', 'popisek' => '', 'fotky' => [['src' => $u6030Src, 'alt' => 'A']]]], '', '', $u6030Context),
        '<div class="ka-galerie">' . str_replace(' width="1500" height="1000"', '', $u6030Set('(max-width: 700px) 50vw, 400px')) . 'A" loading="lazy" style="aspect-ratio:1 / 1"></div>');
}
array_map(unlink(...), glob($u6030Folder . '/u6030*') ?: []);
if ($u6030Made) {
    rmdir($u6030Folder);
    rmdir(dirname($u6030Folder));
}
