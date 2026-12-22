<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\HtmlConverter;

/* ---------- 4.2.0: build_from_html – the children of a grid or flex stay its items (texts too, and in a top-level section) ---------- */

// type.class{full width}[children] of a converted build
$s421Short = function (array $nodes) use (&$s421Short): string {
    return implode(' ', array_map(fn (array $n): string => $n['typ'] . implode('', array_map(fn (string $c): string => '.' . $c, $n['tridy'] ?? [])) . (($n['obsah']['sirka'] ?? '') === 'plna' ? '{full}' : '')
        . ($n['typ'] === 'text' ? ':' . strip_tags($n['obsah']['html']) : '') . (($n['deti'] ?? []) !== [] ? '[' . $s421Short($n['deti']) . ']' : ''), $nodes));
};
$s421 = fn (string $html, array $layout = []): string => $s421Short(HtmlConverter::convert($html, false, [], $layout)['stavba']['deti']);
$s421Css = '<style>.split{display:grid;grid-template-columns:1fr 1fr}.row{display:flex;gap:1rem}.box{padding:1rem}</style>';

check('4.2.0: the paragraphs of a flex row are one element each, elsewhere they flow in one text', [
    $s421($s421Css . '<section><div class="row"><p>One</p><p>Two</p></div></section>'),
    $s421($s421Css . '<section><div class="row">Bare<p>Two</p><ul><li>a</li></ul></div></section>'),
    $s421($s421Css . '<section><div class="box"><p>One</p><p>Two</p></div></section>'),
], ['sekce[kontejner.row[text:One text:Two]]', 'sekce[kontejner.row[text:Bare text:Two text:a]]', 'sekce[kontejner.box[text:OneTwo]]']);

$s421Split = HtmlConverter::convert($s421Css . '<section class="split"><div><h2>A</h2></div><div><p>B</p></div></section>');
check('4.2.0: a top-level section whose class is a grid has the columns as direct children (full width)', $s421Short($s421Split['stavba']['deti']), 'sekce.split{full}[kontejner[nadpis] kontejner[text:B]]');
check('4.2.0: and the note says who gives the width now', $s421Split['hlaseni'], ['The section .split lays out its children itself (grid or flex), so it has no inner wrapper of the site width – give the class its width and side padding, e.g. padding-inline and max-width.']);
check('4.2.0: the width stays with one child (a centring wrapper), without a layout and in a plain section', [
    $s421($s421Css . '<section class="split"><div class="container"><h2>A</h2><p>B</p></div></section>'),
    $s421($s421Css . '<section class="box"><h2>A</h2><p>B</p></section>'),
], ['sekce.split[nadpis text:B]', 'sekce.box[nadpis text:B]']);
check('4.2.0: a layout class the site already has counts like one from <style>', [
    $s421('<section class="split"><p>A</p><p>B</p></section>', ['split']), $s421('<section class="split"><p>A</p><p>B</p></section>'),
], ['sekce.split{full}[text:A text:B]', 'sekce.split[text:AB]']);
check('4.2.0: which classes of the site lay out their children – by the style or by own CSS',
    HtmlConverter::layoutClasses(['a' => ['styl' => ['zaklad' => ['zobrazeni' => 'grid']], 'css' => ''], 'b' => ['styl' => [], 'css' => 'gap: 1rem; display: inline-flex;'],
        'c' => ['styl' => ['zaklad' => ['zobrazeni' => 'block']], 'css' => 'color: red;'], 'd' => ['styl' => ['tablet' => ['zobrazeni' => 'flex']], 'css' => '']]), ['a', 'b']);
