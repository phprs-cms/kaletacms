<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\HtmlConverter;

/* ---------- 4.1.3: a link card keeps its texts apart, a list keeps its links, a sentence stays one paragraph ---------- */

// the converted tree in short: type(link)[children] or type:text
$c6831Short = function (array $nodes) use (&$c6831Short): string {
    return implode(' ', array_map(function (array $n) use (&$c6831Short): string {
        $o = $n['obsah'];
        $text = $o['html'] ?? $o['text'] ?? $o['polozky'] ?? $o['src'] ?? '';

        return $n['typ'] . (($o['odkaz'] ?? '') !== '' ? '(' . $o['odkaz'] . ')' : '') . ($text !== '' ? ':' . $text : '') . (($n['deti'] ?? []) !== [] ? '[' . $c6831Short($n['deti']) . ']' : '');
    }, $nodes));
};
$c6831 = fn (string $html): string => $c6831Short(Build::sanitize(HtmlConverter::convert('<section><div>' . $html . '</div></section>')['stavba'], false)[0]['deti'][0]['deti'] ?? []);

check('4.1.3: a link with several texts is a card with separate texts, also without a class, behind one wrapper and with a line break', [
    $c6831('<a href="/z"><strong>Client</strong><span>2024</span></a>'),
    $c6831('<a href="/z"><span><b>Client</b> <small>2024</small></span></a>'),
    $c6831('<a href="/z"><p>One</p><p>Two</p></a>'),
    $c6831('<a href="/z">Line one<br>line two</a>'),
], [
    'kontejner(/z)[text:<p><strong>Client</strong></p> text:<p>2024</p>]',
    'kontejner(/z)[kontejner[text:<p><b>Client</b></p> text:<p>2024</p>]]',
    'kontejner(/z)[text:<p>One</p>' . "\n" . '<p>Two</p>]',
    'kontejner(/z)[text:<p>Line one<br>line two</p>]',
]);

check('4.1.3: one label stays a button – with an icon, with emphasis in the phrase, marked as a button', [
    $c6831('<a href="/z"><svg viewBox="0 0 1 1"></svg><span>More</span></a>'),
    $c6831('<a href="/z"><i class="fa-icon">x</i><span>More</span></a>'),
    $c6831('<a href="/z">Read <em>more</em></a>'),
    $c6831('<a class="my-btn" href="/z"><span>Call</span><span>now</span></a>'),
    $c6831('<a href="/z">More</a>'),
    $c6831('<a href="/a">A</a> <a href="/b">B</a>'),
], ['tlacitko(/z):More', 'tlacitko(/z):x More', 'tlacitko(/z):Read more', 'tlacitko(/z):Call now', 'tlacitko(/z):More', 'tlacitko(/a):A tlacitko(/b):B']);

check('4.1.3: bare text and the inline tags beside it are one paragraph', [
    $c6831('We are <strong>the best</strong> in <a href="/t">town</a>.'),
    $c6831('Street 1 &amp; 2<br>Town, <a href="tel:1">123</a>'),
    $c6831('<strong>Phone:</strong> <a href="tel:1">123</a><br><strong>E-mail:</strong> <a href="mailto:a@b.example">a@b.example</a>'),
    $c6831('Before <a href="/t">link</a><h2>Title</h2>After <em>it</em>'),
], [
    'text:<p>We are <strong>the best</strong> in <a href="/t">town</a>.</p>',
    'text:<p>Street 1 &amp; 2<br>Town, <a href="tel:1">123</a></p>',
    'text:<p><strong>Phone:</strong> <a href="tel:1">123</a><br><strong>E-mail:</strong> <a href="mailto:a@b.example">a@b.example</a></p>',
    'text:<p>Before <a href="/t">link</a></p> nadpis:Title text:<p>After <em>it</em></p>',
]);

check('4.1.3: what is not a sentence stays apart – a tag with a class, separate inline tags, items of a flex', [
    $c6831('Text <a class="cta" href="/t">link</a>'),
    $c6831('<strong>Client</strong><span>2024</span>'),
    $c6831Short(HtmlConverter::convert('<style>.row{display:flex}</style><div class="row">Text <a href="/t">link</a></div>')['stavba']['deti'][0]['deti'][0]['deti'] ?? []),
], ['text:<p>Text</p> tlacitko(/t):link', 'text:<p><strong>Client</strong></p> text:<p>2024</p>', 'text:<p>Text</p> tlacitko(/t):link']);

check('4.1.3: a list with a class keeps links, formatting and lists inside it as a Text; a plain one stays a List with an item per line', [
    $c6831('<ul class="l"><li><a href="/a">A</a></li><li>B</li></ul>'),
    $c6831('<ol class="l"><li>A<ul><li>B</li></ul></li></ol>'),
    $c6831("<ul class=\"l\"><li>A\n   wrapped</li><li><i></i>B</li></ul>"),
], ['text:<ul><li><a href="/a">A</a></li><li>B</li></ul>', 'text:<ol><li>A<ul><li>B</li></ul></li></ol>', "seznam:A wrapped\nB"]);

/* a link with nothing but an icon in it has its name only in an attribute or in the drawing: it becomes the text */
check('4.1.3: an icon link is named by its aria-label, else its title, else the title of its drawing – in a sentence, on its own and in a list', [
    $c6831('Follow us: <a href="https://f.example/x" aria-label="Facebook" title="FB"><svg viewBox="0 0 1 1"><path d="M0 0"/></svg></a> <a href="https://i.example/x" title="IG"><i class="fab"></i></a>'),
    $c6831('Follow us: <a href="https://f.example/x"><svg viewBox="0 0 1 1"><title>Facebook</title></svg></a>'),
    $c6831('<a href="https://f.example/x" aria-label="Facebook"><svg viewBox="0 0 1 1"></svg></a>'),
    $c6831("<ul class=\"social\"><li><a href=\"https://f.example/x\" aria-label=\"Facebook\"><svg viewBox=\"0 0 1 1\"></svg></a></li><li><a href=\"https://i.example/x\" aria-label=\"IG\"><i class=\"fab\">\u{F16D}</i></a></li></ul>"),
], [
    'text:<p>Follow us: <a href="https://f.example/x" title="FB">Facebook</a> <a href="https://i.example/x" title="IG">IG</a></p>',
    'text:<p>Follow us: <a href="https://f.example/x">Facebook</a></p>',
    'tlacitko(https://f.example/x):Facebook',
    'text:<ul><li><a href="https://f.example/x">Facebook</a></li><li><a href="https://i.example/x">IG</a></li></ul>',
]);
check('4.1.3: an icon link nothing names stays an element of its own, not an invisible link in a sentence', $c6831('Follow us: <a href="https://f.example/x"><i class="fab"></i></a>'), 'text:<p>Follow us:</p> tlacitko(https://f.example/x)');
check('4.1.3: no name for an anchor target, a link with an image, with a visible sign or with blocks, a permalink of a heading, a link inside a drawing', [
    $c6831('<a name="x" title="X"></a>Text <b>b</b>'), $c6831('<p><a id="x" title="X"></a>Text</p>'),
    $c6831('<a href="/z" title="Photo"><img src="/media/a.jpg" alt=""></a>'),
    $c6831('More <a href="/z" aria-label="Next">→</a>'),
    $c6831('<a href="/z" aria-label="Card"><div><svg viewBox="0 0 1 1"></svg></div></a>'),
    $c6831('<h2>Title<a href="#title" aria-label="Permalink"></a></h2>'),
    str_contains((string) json_encode(HtmlConverter::convert('<svg viewBox="0 0 1 1"><a href="/z" aria-label="Zoom"><path d="M0 0"/></a></svg>', true)['stavba']), 'path d='),
], ['text:<p>Text <b>b</b></p>', 'text:<p>Text</p>', 'kontejner(/z)[obrazek:/media/a.jpg]', 'text:<p>More <a href="/z">→</a></p>', 'kontejner(/z)[kontejner]', 'nadpis:Title<a href="#title"></a>', true]);
check('4.1.3: an icon written as a word (Material Symbols) beside one label is still a button', [
    $c6831('<a href="/z"><i class="material-symbols-outlined">phone</i><span>Call</span></a>'),
    $c6831('<a class="cta" href="/z"><span class="material-symbols-rounded">arrow_forward</span><span>Next</span></a>'),
], ['tlacitko(/z):phone Call', 'tlacitko(/z):arrow_forward Next']);
check('4.1.3: an icon link beside the words of a heading does not join its name to them, whatever its address; alone in a heading it is the heading', [
    $c6831('<h2>Our services <a href="https://o.example/page/#services" title="Permalink"><svg><title>Link</title></svg></a></h2>'),
    $c6831('<h3><a href="/service" title="Service"><svg></svg></a>Service</h3>'),
    str_contains($c6831('<h3><a href="/service" title="Our service"><svg></svg></a></h3>'), 'Our service'),
], ['nadpis:Our services <a href="https://o.example/page/#services" title="Permalink"></a>', 'nadpis:<a href="/service" title="Service"></a>Service', true]);
