<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Mcp\Translator;
use Kaleta\Mcp\Untrusted;

/* ---------- 3.56 (C1): "dropped" in the English vocabulary, the untrusted marker, (C1b) the tags an HTML field lost ---------- */
$c5232Result = Translator::result('save_build', ['chyby' => [], 'dropped' => [
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'obsah.subtitle', 'why' => 'unknown_key'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'obsah.odkaz', 'why' => 'cut', 'value' => '600→500'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'znacka', 'why' => 'replaced', 'value' => 'h9'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'podminky.vyplneno', 'why' => 'unknown_key'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'podminky.signed', 'why' => 'unknown_key'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'css', 'why' => 'declaration', 'value' => 'behavior: url(x)'],
    ['id' => 'k3f9', 'path' => 'deti[0]', 'field' => 'subtitle', 'why' => 'unknown_key'],
], 'dropped_more' => 3] + Untrusted::mark(['dropped']));
check('3.56 C1: the Translator turns stored field names into English and leaves an unknown key as sent', array_column($c5232Result['dropped'], 'field'),
    ['content.subtitle', 'content.link', 'tag', 'conditions.filled', 'conditions.signed', 'css', 'subtitle']);
check('3.56 C1: the entry keys and the rest of the result stay as they are (path in the stored vocabulary, like errors)', [array_keys($c5232Result),
    array_keys($c5232Result['dropped'][1]), $c5232Result['dropped'][1]['path'], $c5232Result['dropped'][1]['value'], $c5232Result['untrusted']],
    [['errors', 'dropped', 'dropped_more', 'untrusted'], ['id', 'path', 'field', 'why', 'value'], 'deti[0]', '600→500', ['dropped']]);
check('3.56 C1: save_classes entries keep the class and get the state in English', Translator::result('save_classes', ['dropped' => [
    ['class' => 'karta', 'state' => 'mobil', 'why' => 'declaration', 'value' => 'mask: url(#m)']]])['dropped'],
    [['class' => 'karta', 'state' => 'mobile', 'why' => 'declaration', 'value' => 'mask: url(#m)']]);
check('3.56 C1: the six tools that may return dropped declare it as untrusted', array_map(fn (string $tool): ?array => Untrusted::TOOLS[$tool] ?? null,
    ['save_build', 'edit_build', 'build_from_html', 'insert_section', 'restore_build_version', 'save_classes']), array_fill(0, 6, ['dropped']));

// C1b: the tag names an HTML or inline field lost – names only; expected renames (h1 → h2, div → p) and the paragraph of an inline field are not listed
$c5232Census = fn (array $content, string $type = 'text'): array => array_values(array_filter(Build::sanitize(['deti' => [['id' => 'h1x', 'typ' => $type, 'obsah' => $content]]])[2],
    fn (array $d): bool => $d['why'] === 'html_tags'));
check('3.56 C1b: an HTML field names the tags it lost', $c5232Census(['html' => '<h1>T</h1><div>x <span style="color:red">y</span></div><iframe src="https://x/"></iframe><p><font>z</font></p>']),
    [['id' => 'h1x', 'path' => 'deti[0]', 'field' => 'obsah.html', 'why' => 'html_tags', 'value' => 'span, iframe, font']]);
check('3.56 C1b: renames and allowed tags are no loss; an inline field does not list its paragraph', [$c5232Census(['html' => '<h1>A</h1><h5>B</h5><div>C</div><p><strong>D</strong> <a href="/x">E</a></p>']),
    $c5232Census(['text' => '<p>A <mark>b</mark></p>'], 'nadpis'), $c5232Census(['text' => 'A <u>b</u>'], 'nadpis')[0]['value'] ?? null], [[], [], 'u']);
check('3.56 C1b: a field emptied over a limit is only in errors', (function (): array {
    [, $errors, $dropped] = Build::sanitize(['deti' => [['typ' => 'text', 'obsah' => ['html' => str_repeat('<span>', 600) . 'x']]]]);

    return [$errors !== [], array_column($dropped, 'why')];
})(), [true, []]);
