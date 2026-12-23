<?php

declare(strict_types=1);

// 4.3.1: a card whose opening hours are empty is left out only when nothing but headings and icons is left in it.
use Kaleta\Builder\Elements\CompanyDetails;
use Kaleta\Builder\Elements\Container;

$c7360 = fn (string $inside): string => Container::withoutEmptyHours('<h2>Our shop</h2>' . $inside . CompanyDetails::EMPTY_HOURS) === null ? 'left out' : 'stays';
check('4.3.1: a photo, a map, a video, a form or social network icons keep the card without its opening hours', array_map($c7360, [
    '<figure><img src="/media/a.jpg" alt=""></figure>', '<picture><source srcset="/a.webp"></picture>', '<iframe src="https://maps.example/"></iframe>', '<video src="/a.mp4"></video>',
    '<form action="/form"><input name="q"></form>', '<ul><li><a href="https://social.example/x" rel="me" aria-label="Network"><svg></svg></a></li></ul>', '<p>Ring the bell.</p>',
]), array_fill(0, 7, 'stays'));
check('4.3.1: … a heading alone, with a decorative icon or with an empty box is left out as before', array_map($c7360, [
    '', '<span class="ka-ikona" aria-hidden="true"><svg><path d="M0 0"/></svg></span>', '<div class="x"> </div>',
]), array_fill(0, 3, 'left out'));
check('4.3.1: … and what stays loses only the mark of the empty hours', Container::withoutEmptyHours('<h2>A</h2><img src="a.jpg">' . CompanyDetails::EMPTY_HOURS), '<h2>A</h2><img src="a.jpg">');
