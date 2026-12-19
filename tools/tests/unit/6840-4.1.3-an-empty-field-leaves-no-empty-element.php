<?php

declare(strict_types=1);

use Kaleta\Builder\Build;

/* ---------- 4.1.3: an empty {{field}} leaves no empty heading, list, quote, counter or false rating ---------- */
if (($u6840 = unit_people_collection()) === null) {
    return; // no pdo_sqlite
}
$u6840App = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
(new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($u6840App, $u6840['db']);
(new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($u6840App, unit_settings_over_defaults([]));
// "a" and "b" are fields of the item; $where: item = a collection item, page = no item
$u6840Html = function (array $node, array $values = [], bool $editor = false, string $where = 'item') use ($u6840App): string {
    $k = new Kaleta\Builder\Context($u6840App, $editor);
    $k->item = $where === 'item' ? array_map(fn (string $v): array => [$v, 'text'], $values + ['a' => '', 'b' => '']) : null;

    return Build::html(Build::sanitize(['deti' => [$node]])[0], $k);
};
$u6840Nodes = [
    'heading' => ['typ' => 'nadpis', 'obsah' => ['text' => '<strong>{{a}}</strong> {{b}}']],
    'list' => ['typ' => 'seznam', 'obsah' => ['polozky' => "{{a}}\n{{b}}"]],
    'quote' => ['typ' => 'citat', 'obsah' => ['text' => '{{a}}', 'autor' => 'Jana']],
    'rating' => ['typ' => 'hodnoceni', 'obsah' => ['hodnota' => '{{a}}', 'text' => 'reviews']],
    'counter' => ['typ' => 'pocitadlo', 'obsah' => ['cislo' => '{{a}}', 'popisek' => 'projects']],
];
check('4.1.3: the five types print nothing when their key field is blank after filling (white space and a no-break space count as blank)', [
    array_map(fn (array $n): string => $u6840Html($n), $u6840Nodes), array_map(fn (array $n): string => $u6840Html($n, ['a' => " \u{00A0}"]), $u6840Nodes)],
    array_fill(0, 2, array_fill_keys(array_keys($u6840Nodes), '')));
check('4.1.3: a filled field prints as before, also the value 0', array_map(fn (array $n): array => [$u6840Html($n, ['a' => '4']) !== '', $u6840Html($n, ['a' => '0']) !== ''], $u6840Nodes),
    array_fill_keys(array_keys($u6840Nodes), [true, true]));
check('4.1.3: one filled field of two is enough for a heading and a list', [$u6840Html($u6840Nodes['heading'], ['b' => 'x']), str_contains($u6840Html($u6840Nodes['list'], ['b' => 'x']), '<li>x</li>')],
    ['<h2><strong></strong> x</h2>', true]);
check('4.1.3: the editor canvas keeps the empty elements', array_map(fn (array $n): bool => $u6840Html($n, [], true) !== '', $u6840Nodes), array_fill_keys(array_keys($u6840Nodes), true));
check('4.1.3: unchanged – a field left empty by hand, a text, a list item that is a typed tag, a fact token, a page without an item', [
    $u6840Html(['typ' => 'nadpis', 'obsah' => ['text' => '']]), $u6840Html(['typ' => 'text', 'obsah' => ['html' => '<p>{{a}}</p>']]) !== '',
    str_contains($u6840Html($u6840Nodes['list'], ['a' => '<br>']), '<li>&lt;br&gt;</li>'),
    Build::leftEmpty('nadpis', ['text' => '{{fact.motto}}'], ['text' => '']), $u6840Html($u6840Nodes['quote'], [], false, 'page') !== '',
], ['<h2></h2>', true, true, false, true]);
// a rating takes its number from a field: the {{key}} survives the save whole (4 characters are allowed for a typed number)
$u6840Rating = ['typ' => 'hodnoceni', 'obsah' => ['hodnota' => '{{a}}', 'text' => '']];
check('4.1.3: a rating keeps its {{key}} on save and shows the value; a typed text is cut as before; a {{key}} an older save cut off never says 0 out of 5', [
    Build::sanitize(['deti' => [$u6840Rating]])[0]['deti'][0]['obsah']['hodnota'], str_contains($u6840Html($u6840Rating, ['a' => '4.5']), '<strong aria-hidden="true">' . format_number(4.5)),
    Build::sanitize(['deti' => [['typ' => 'hodnoceni', 'obsah' => ['hodnota' => '4.8 of 5']]]])[0]['deti'][0]['obsah']['hodnota'],
    Build::leftEmpty('hodnoceni', ['hodnota' => '{{st'], ['hodnota' => '{{st']), Build::leftEmpty('hodnoceni', ['hodnota' => ''], ['hodnota' => '']),
], ['{{a}}', true, '4.8 ', true, false]);
// the CSS of an element left out is not on the page either
$u6840K = new Kaleta\Builder\Context($u6840App);
$u6840K->item = ['a' => ['', 'text']];
Build::html(Build::sanitize(['deti' => [$u6840Nodes['rating'] + ['styl' => ['zaklad' => ['velikost_pisma' => '1']], 'tridy' => ['karta']]]])[0], $u6840K);
check('4.1.3: what is left out brings no CSS', [$u6840K->types, $u6840K->classes, $u6840K->css], [[], [], '']);

// the text of a page (Front\PageText): a component with an empty property leaves the same elements out
$u6840['pdo']->prepare("INSERT INTO ka_komponenty VALUES (1, 'K', ?, NULL, ?)")->execute([
    (string) json_encode(Build::sanitize(['deti' => [...array_values($u6840Nodes), ['typ' => 'nadpis', 'obsah' => ['text' => 'Stays']]]])[0]),
    (string) json_encode([['klic' => 'a', 'popisek' => 'A', 'typ' => 'text', 'vychozi' => ''], ['klic' => 'b', 'popisek' => 'B', 'typ' => 'text', 'vychozi' => '']])]);
$u6840Text = fn (string $a): ?string => (new Kaleta\Front\PageText($u6840App))->html(Build::sanitize(['deti' => [['typ' => 'komponenta', 'obsah' => ['komponenta' => '1', 'hodnoty' => ['a' => $a]]]]])[0], '');
$u6840Full = (string) $u6840Text('4');
check('4.1.3: the Markdown text of a page leaves the same elements of a component out', [trim((string) $u6840Text('')), str_contains($u6840Full, 'Jana'), str_contains($u6840Full, 'projects')], ['<h2>Stays</h2>', true, true]);
// the canvas of a page shows a component used on it whole, as before: an empty one could not be seen or clicked
$u6840Page = Build::sanitize(['deti' => [['typ' => 'komponenta', 'obsah' => ['komponenta' => '1', 'hodnoty' => ['a' => '']]]]])[0];
$u6840K = new Kaleta\Builder\Context($u6840App, true);
$u6840Canvas = Build::html($u6840Page, $u6840K);
$u6840K->editor = false; // the same context goes on with the next part of the site (Front\Kernel)
$u6840Site = Build::html($u6840Page, $u6840K);
check('4.1.3: the canvas keeps the empty elements inside a component, the site does not, also after the canvas in one context', [
    array_map(fn (string $s): bool => str_contains($u6840Canvas, $s), ['<blockquote', 'ka-hodnoceni', 'projects']), str_contains($u6840Canvas, 'data-ka-typ="nadpis"'),
    array_map(fn (string $s): bool => str_contains($u6840Site, $s), ['<blockquote', 'ka-hodnoceni', 'projects', 'Stays']),
], [[true, true, true], false, [false, false, false, true]]);
