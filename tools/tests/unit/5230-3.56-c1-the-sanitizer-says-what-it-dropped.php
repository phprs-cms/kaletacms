<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Dropped;

/* ---------- 3.56 (C1): Build::sanitize returns what it removed without refusing it ---------- */
// A third element of the return, [$build, $errors, $dropped]: one entry per removed thing, the element's id in the saved build and
// the path the errors use. Four codes (unknown_key, declaration, cut, replaced) plus html_tags of C1b (unit 5232).
$c5230Entries = fn (array $build): array => Build::sanitize($build)[2];
check('3.56 C1: an unknown key of an element, of its content and of its conditions is named', $c5230Entries(['deti' => [['id' => 'k3f9', 'typ' => 'tlacitko', 'subtitle' => 'x',
    'obsah' => ['text' => 'Go', 'subtitle' => 'Sub'], 'podminky' => ['signed' => 'ano', 'jazyky' => ['']]]]]), [
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'subtitle', 'why' => 'unknown_key'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'obsah.subtitle', 'why' => 'unknown_key'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'podminky.signed', 'why' => 'unknown_key'],
]);
check('3.56 C1: every discarded declaration is its own entry (errors keep their one slot)', [$c5230Entries(['deti' => [['id' => 'a71c', 'typ' => 'sekce',
    'css' => 'color: red; behavior: url(x); -moz-binding: url(y)']]]), array_keys(Build::sanitize(['deti' => [['id' => 'a71c', 'typ' => 'sekce', 'css' => 'behavior: url(x); -moz-binding: url(y)']]])[1])], [[
    ['id' => 'a71c', 'path' => 'deti[0]', 'field' => 'css', 'why' => 'declaration', 'value' => 'behavior: url(x)'],
    ['id' => 'a71c', 'path' => 'deti[0]', 'field' => 'css', 'why' => 'declaration', 'value' => '-moz-binding: url(y)'],
], ['deti[0].css']]);
check('3.56 C1: a text and a list shortened to their maximum are "cut" with sent→kept', $c5230Entries(['deti' => [['id' => 'b1x', 'typ' => 'tlacitko', 'obsah' => ['text' => str_repeat('a', 130)]],
    ['id' => 'b2x', 'typ' => 'zalozky', 'obsah' => ['karty' => array_fill(0, 14, ['nazev' => 'T', 'obsah' => 'x'])]]]]), [
    ['id' => 'b1x', 'path' => 'deti[0]', 'field' => 'obsah.text', 'why' => 'cut', 'value' => '130→120'],
    ['id' => 'b2x', 'path' => 'deti[1]', 'field' => 'obsah.karty', 'why' => 'cut', 'value' => '14→12'],
]);
check('3.56 C1: an invalid tag and an invalid option are "replaced", value = what was sent', $c5230Entries(['deti' => [['id' => 'c1x', 'typ' => 'nadpis', 'znacka' => 'h9', 'obsah' => ['text' => 'T']],
    ['id' => 'c2x', 'typ' => 'tlacitko', 'obsah' => ['text' => 'Go', 'varianta' => 'neon']]]]), [
    ['id' => 'c1x', 'path' => 'deti[0]', 'field' => 'znacka', 'why' => 'replaced', 'value' => 'h9'],
    ['id' => 'c2x', 'path' => 'deti[1]', 'field' => 'obsah.varianta', 'why' => 'replaced', 'value' => 'neon'],
]);
check('3.56 C1: nothing dropped for a clean build, for defaults left out and for a second pass', [$c5230Entries(['deti' => [['typ' => 'sekce', 'deti' => [['typ' => 'tlacitko',
    'obsah' => ['text' => 'Go', 'varianta' => 'sekundarni'], 'podminky' => ['prihlaseni' => 'ano', 'vyplneno' => ['telefon']], 'css' => 'color: red']]]]]),
    $c5230Entries(Build::sanitize(['deti' => [['typ' => 'nadpis', 'znacka' => 'h9', 'foo' => 1, 'obsah' => ['text' => 'T', 'x' => 1]]]])[0])], [[], []]);
check('3.56 C1: the id is the one of the saved build, the path the one of errors', (function (): array {
    [$build, , $dropped] = Build::sanitize(['deti' => [['id' => 'dup', 'typ' => 'text'], ['id' => 'dup', 'typ' => 'text', 'foo' => 1]]]);

    return [$dropped[0]['id'] === $build['deti'][1]['id'], $dropped[0]['id'] !== 'dup', $dropped[0]['path']];
})(), [true, true, 'deti[1]']);
check('3.56 C1: a key outside [A-Za-z0-9_:-]{1,40} is "(invalid name)", a value is cut to 80 characters', [array_column($c5230Entries(['deti' => [['id' => 'e1x', 'typ' => 'text',
    'bad key<script>' => 1, str_repeat('k', 41) => 1, 'ok:key-1' => 1]]]), 'field'), mb_strlen($c5230Entries(['deti' => [['typ' => 'nadpis', 'znacka' => str_repeat('z', 200)]]])[0]['value'])],
    [['(invalid name)', '(invalid name)', 'ok:key-1'], 80]);
check('3.56 C1: anything already in errors is not dropped too (unknown type, a refused link, children of a leaf)', $c5230Entries(['deti' => [['typ' => 'nic'],
    ['typ' => 'tlacitko', 'obsah' => ['text' => 'a', 'odkaz' => 'javascript:x']], ['typ' => 'text', 'deti' => [['typ' => 'text']]]]]), []);

// $errors as in 3.55 (compared over a wider corpus against the 3.55.0 tree when C1 was written – identical): the paths per case
$c5230Errors = fn (mixed $build): array => array_keys(Build::sanitize($build)[1]);
check('3.56 C1: the errors of a corpus keep their 3.55 paths', array_map($c5230Errors, [
    'x', ['deti' => [['typ' => 'nic'], ['typ' => 'text']]], ['deti' => [['typ' => 'sekce', 'css' => 'color: red; behavior: url(x); -moz-binding: url(y)']]],
    ['deti' => [['typ' => 'tlacitko', 'obsah' => ['odkaz' => 'javascript:x']], ['typ' => 'obrazek', 'obsah' => ['src' => 'ftp://x']]]],
    ['deti' => [['typ' => 'text', 'tridy' => ['ka-x'], 'kotva' => 'a', 'atributy' => ['onclick' => 'x']], ['typ' => 'text', 'kotva' => 'a']]],
    ['deti' => [['typ' => 'text', 'foo' => 1, 'obsah' => ['bar' => 2]]]],
]), [['stavba'], ['deti[0]'], ['deti[0].css'], ['deti[0].obsah.odkaz', 'deti[1].obsah.src'], ['deti[0].tridy', 'deti[0].atributy', 'deti[1].kotva'], []]);
check('3.56 C1: two-element destructuring of the return still works', (function (): array {
    [$build, $errors] = Build::sanitize(['deti' => [['typ' => 'text', 'foo' => 1]]]);

    return [$build['deti'][0]['typ'], $errors];
})(), ['text', []]);

// the result keys: dropped (at most 50) and dropped_more (the rest); nothing when nothing was dropped
$c5230Many = Build::sanitize(['deti' => array_map(fn (int $i): array => ['id' => 'm' . $i . 'xx', 'typ' => 'text', 'foo' => 1], range(1, 62))])[2];
check('3.56 C1: Dropped::result caps the list at 50 and counts the rest; an empty list adds no key', [count(Dropped::result($c5230Many)['dropped']),
    Dropped::result($c5230Many)['dropped_more'], Dropped::result([]), array_keys(Dropped::result(array_slice($c5230Many, 0, 3)))], [50, 12, [], ['dropped']]);

// save_classes: the converter lists the declarations it left out, with the class and the state
$c5230Classes = Kaleta\Builder\HtmlConverter::convert('<style>.karta { color: red; behavior: url(x) } @media (max-width: 767px) { .karta { mask: url(#m) } }</style>', true)['vynechano'];
check('3.56 C1: HtmlConverter lists the class declarations it left out (class, state where it applies)', $c5230Classes, [
    ['class' => 'karta', 'state' => 'mobil', 'why' => 'declaration', 'value' => 'mask: url(#m)'],
    ['class' => 'karta', 'why' => 'declaration', 'value' => 'behavior: url(x)'],
]);
