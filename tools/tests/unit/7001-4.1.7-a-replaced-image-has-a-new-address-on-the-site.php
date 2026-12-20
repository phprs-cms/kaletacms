<?php

declare(strict_types=1);

use Kaleta\Core\ReplacedImages;

/* ---------- 4.1.7: the pages print a replaced image with ?v=, so a browser does not show the old one for a month ---------- */

$u7001 = unit_settings(['media_replaced' => '{"2026/12/photo-ab12cd":1700000000}']);
check('4.1.7: every form of the replaced image gets the version – src, srcset, CSS, a full address, structured data; nothing else changes', ReplacedImages::mark($u7001,
    '<img src="/media/2026/12/photo-ab12cd.jpg" srcset="/media/2026/12/photo-ab12cd-nahled.jpg 480w, /media/2026/12/photo-ab12cd-1200.jpg 1200w, /media/2026/12/photo-ab12cd.jpg 2000w">'
    . '<style>.a{background-image:url("/media/2026/12/photo-ab12cd.jpg")}.b{background:url(/media/2026/12/photo-ab12cd.jpg)}</style><script type="application/ld+json">{"image":"https://x.test/media/2026/12/photo-ab12cd.jpg"}</script>'
    . '<img src="/media/2026/12/photo-ab12ce.jpg"><img src="/media/2026/12/photo-ab12cd.jpg?v=5"><a href="/media/2026/12/photo-ab12cd.jpg.webp">x</a><code>media/2026/12/photo-ab12cd.jpg</code>'),
    '<img src="/media/2026/12/photo-ab12cd.jpg?v=1700000000" srcset="/media/2026/12/photo-ab12cd-nahled.jpg?v=1700000000 480w, /media/2026/12/photo-ab12cd-1200.jpg?v=1700000000 1200w, /media/2026/12/photo-ab12cd.jpg?v=1700000000 2000w">'
    . '<style>.a{background-image:url("/media/2026/12/photo-ab12cd.jpg?v=1700000000")}.b{background:url(/media/2026/12/photo-ab12cd.jpg?v=1700000000)}</style><script type="application/ld+json">{"image":"https://x.test/media/2026/12/photo-ab12cd.jpg?v=1700000000"}</script>'
    . '<img src="/media/2026/12/photo-ab12ce.jpg"><img src="/media/2026/12/photo-ab12cd.jpg?v=5"><a href="/media/2026/12/photo-ab12cd.jpg.webp">x</a><code>media/2026/12/photo-ab12cd.jpg</code>');
check('4.1.7: a site without a replaced image, and a damaged record, print the page as it is', [ReplacedImages::mark(unit_settings([]), '<img src="/media/2026/12/a-1.jpg">'), ReplacedImages::mark(unit_settings(['media_replaced' => '{']), '<img src="/media/2026/12/a-1.jpg">')],
    array_fill(0, 2, '<img src="/media/2026/12/a-1.jpg">'));
check('4.1.7: the record keeps the images browsers may still hold – older ones go, a second replacement has a new version, and it is no use of the file', [
    ReplacedImages::with('{"2026/12/old-1":1000,"2026/12/b-1":1699999000,"2026/12/c-1":1699999500}', 'media/2026/12/b-1.jpg', 1700000000), ReplacedImages::with('', 'media/2026/12/b-1.jpg', 1700000000),
    count((array) json_decode(ReplacedImages::with((string) json_encode(array_combine(array_map(fn (int $i): string => '2026/12/p-' . $i, range(1, 600)), array_fill(0, 600, 1699999000))), 'media/2026/12/b-1.jpg', 1700000000), true)),
], ['{"2026/12/c-1":1699999500,"2026/12/b-1":1700000000}', '{"2026/12/b-1":1700000000}', 500]);
