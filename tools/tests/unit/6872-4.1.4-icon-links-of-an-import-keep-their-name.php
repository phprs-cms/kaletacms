<?php

declare(strict_types=1);

use Kaleta\Builder\HtmlConverter;
use Kaleta\Core\WpContent;

/* ---------- 4.1.4: an icon link of a WordPress page keeps its name, one without a name is reported ---------- */

$u6872List = '<!-- wp:social-links --><ul class="wp-block-social-links"><li><a href="https://f.example/x" aria-label="Facebook"><svg viewBox="0 0 1 1"><path d="M0 0"/></svg></a></li>'
    . '<li><a href="https://i.example/x"><svg viewBox="0 0 1 1"><title>Instagram</title></svg></a></li></ul><!-- /wp:social-links -->';
check('4.1.4: the import writes the name of an icon link as its text; a link with a text or a photo stays', [
    preg_replace('/\s+/', ' ', strip_tags(WpContent::sanitize($u6872List), '<a>')),
    WpContent::sanitize('<p><a href="/a" aria-label="Other">Text</a></p>'),
    str_contains(WpContent::sanitize('<p><a href="/a" aria-label="Photo"><img src="/x.jpg" alt=""></a></p>'), '<img'),
    WpContent::sanitize('<p><a href="/a" aria-label="&lt;b&gt;X"><i class="fa"></i></a></p>'),
], ['<a href="https://f.example/x">Facebook</a><a href="https://i.example/x">Instagram</a>', '<p><a href="/a">Text</a></p>', true, '<p><a href="/a">&lt;b&gt;X</a></p>']);
check('4.1.4: text saved in the editor is not touched', WpContent::safeHtml('<p>a <a href="/a" aria-label="X"></a></p>'), '<p>a <a href="/a"></a></p>');
$u6872 = fn (string $html): array => HtmlConverter::convert($html)['hlaseni'];
check('4.1.4: an icon link nothing names is reported in a list and in a paragraph; a named one, an anchor and a permalink of a heading are not', [
    $u6872('<ul><li>Phone</li><li><a href="https://f.example/x"><i class="fab"></i></a></li></ul>'), count($u6872('<p><a href="/x"><i></i></a></p>')),
    $u6872('<ul><li><a href="/x" title="FB"><i></i></a></li><li><a id="top"></a></li></ul><h2>T<a href="#t"></a></h2>'),
], [['The link https://f.example/x holds only an icon and has no name, so nothing of it shows – give it a text or an aria-label.'], 1, []]);
check('4.1.4: the import preview counts them', [WpContent::namelessIconLinks('<ul><li><a href="/x"><i></i></a></li><li><a class="b" href="/y"> <svg><path d="M0 0"/></svg></a></li></ul>'),
    WpContent::namelessIconLinks($u6872List), WpContent::namelessIconLinks('<p><a href="/x">Text</a></p>')], [2, 0, 0]);
