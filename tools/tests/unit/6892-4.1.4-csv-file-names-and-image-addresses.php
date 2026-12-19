<?php

declare(strict_types=1);

// 4.1.4: small hardening – a CSV file name cannot leave its header value, the smaller file of an image is never looked for outside the site
use Kaleta\Builder\Style;
use Kaleta\Core\Response;

check('4.1.4: a CSV file name keeps no quotes, backslashes, slashes or line breaks; a usual name is untouched', array_map(
    fn (string $name): string => Response::csv('a', $name)->headers['Content-Disposition'],
    ['customers-2026-12-20.csv', "a\"; x=\"b\\c/d\r\nSet-Cookie: e.csv", 'ceník.csv']),
    ['attachment; filename="customers-2026-12-20.csv"', 'attachment; filename="a; x=bcdSet-Cookie: e.csv"', 'attachment; filename="ceník.csv"']);
check('4.1.4: the 1200 px file of a background image is not looked for above the site; a subfolder and a name with dots work as before', array_map(Style::mediumVariant(...), [
    '../media/2026/12/hero.jpg', '/../media/2026/12/hero.jpg', 'web/../media/2026/12/hero.jpg', './media/2026/12/hero.jpg', 'a/../../media/2026/12/hero.jpg',
    '/web/media/2026/12/hero.jpg', '/my..site/v1.2/media/2026/12/hero.jpg', '/.web/media/2026/12/hero.jpg', 'media/2026/12/hero.jpg']),
    [null, null, null, null, null, '/web/media/2026/12/hero-1200.jpg', '/my..site/v1.2/media/2026/12/hero-1200.jpg', '/.web/media/2026/12/hero-1200.jpg', 'media/2026/12/hero-1200.jpg']);
check('4.1.4: a stored image address with ../ is kept as it was', Style::value('obrazek_pozadi', '../media/2026/12/hero.jpg'), '../media/2026/12/hero.jpg');
