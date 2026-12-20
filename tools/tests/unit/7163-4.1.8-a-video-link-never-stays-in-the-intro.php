<?php

declare(strict_types=1);

use Kaleta\Core\WpContent;

/* ---------- 4.1.8: a paragraph with only a video address belongs to the text, where it becomes a player ---------- */

$u7163Yt = '<p>https://www.youtube.com/watch?v=CLSYT000001</p>';
$u7163 = fn (string $content): array => array_map(fn (string $h): string => (string) preg_replace('/\s+(?=<|$)/', '', $h), WpContent::introAndText('', $content));
check('4.1.8: video addresses before "Read more" open the text, the rest stays the intro', [
    $u7163('<p>První.</p>' . $u7163Yt . '<p><a href="https://vimeo.com/123456789">Film</a></p><p>Druhý.</p><!--more--><p>Text.</p>'),
    $u7163("První.\n\nhttps://www.youtube.com/watch?v=CLSYT000001\n\n<!--more-->\n\nText."),
], [
    ['<p>První.</p><p>Druhý.</p>', $u7163Yt . '<p><a href="https://vimeo.com/123456789">Film</a></p><p>Text.</p>'],
    ['<p>První.</p>', $u7163Yt . '<p>Text.</p>'],
]);
check('4.1.8: with nothing but a video there, the intro is the first paragraph with words – also without "Read more"', [
    $u7163($u7163Yt . '<!--more--><p>První.</p><p>Druhý.</p>'), $u7163($u7163Yt . '<p>První.</p><p>Druhý.</p>'), $u7163($u7163Yt),
], [['<p>První.</p>', $u7163Yt . '<p>Druhý.</p>'], ['<p>První.</p>', $u7163Yt . '<p>Druhý.</p>'], ['', $u7163Yt]]);
check('4.1.8: a link in a sentence and the address of another site stay where they were', [
    $u7163('<p>Viz https://youtu.be/CLSYT000001 dnes.</p><!--more--><p>Text.</p>'), $u7163('<p>https://example.com/clanek</p><p>Druhý.</p>'),
], [['<p>Viz https://youtu.be/CLSYT000001 dnes.</p>', '<p>Text.</p>'], ['<p>https://example.com/clanek</p>', '<p>Druhý.</p>']]);
