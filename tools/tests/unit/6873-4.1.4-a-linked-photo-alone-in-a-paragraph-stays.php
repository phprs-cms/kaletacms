<?php

declare(strict_types=1);

use Kaleta\Core\WpContent;

/* ---------- 4.1.4: a paragraph with nothing but a photo linked elsewhere used to disappear as empty ---------- */

$u6873Photo = '<img src="/x.jpg" alt="Shop" loading="lazy">';
check('4.1.4: a linked photo alone in a paragraph stays; a photo linked to itself is a figure and an empty paragraph goes, as before', [
    WpContent::sanitize('<p><a href="/shop"><img src="/x.jpg" alt="Shop"></a></p>'), WpContent::safeHtml('<p><a href="/shop"><img src="/x.jpg" alt="Shop"></a></p>'),
    WpContent::sanitize('<p><a href="/x.jpg"><img src="/x.jpg" alt="Shop"></a></p>'), WpContent::sanitize('<p><a href="/shop"></a></p><p>&nbsp;</p>'),
], ['<p><a href="/shop">' . $u6873Photo . '</a></p>', '<p><a href="/shop">' . $u6873Photo . '</a></p>', '<figure>' . $u6873Photo . '</figure>', '']);
