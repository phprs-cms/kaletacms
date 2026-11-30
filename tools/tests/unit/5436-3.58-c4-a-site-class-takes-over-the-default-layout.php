<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\HtmlConverter;

/* ---------- 3.58 C4: build_from_html – a class the site already styles takes over the type's untouched default layout ---------- */

$c5436Container = Kaleta\Builder\Elements\Container::defaultStyle();
$c5436Left = [];
$c5436Tree = HtmlConverter::withoutDefaultStyle(['deti' => [
    ['typ' => 'kontejner', 'tridy' => ['karta'], 'styl' => $c5436Container, 'deti' => [['typ' => 'kontejner', 'tridy' => ['karta'], 'styl' => ['zaklad' => ['mezera' => 'xs']]]]],
    ['typ' => 'kontejner', 'tridy' => ['jina'], 'styl' => $c5436Container],
    ['typ' => 'nadpis', 'tridy' => ['karta'], 'styl' => []]]], ['karta'], $c5436Left);
check('3.58 C4: an element with a styled site class loses only the untouched default; a style it set stays; another class keeps the default', [
    $c5436Tree['deti'][0]['styl'], $c5436Tree['deti'][0]['deti'][0]['styl'], $c5436Tree['deti'][1]['styl'], $c5436Tree['deti'][2]['styl'], $c5436Left, $c5436Container !== [],
], [[], ['zaklad' => ['mezera' => 'xs']], $c5436Container, [], ['karta'], true]);

if (extension_loaded('pdo_sqlite')) {
    $c5436Pdo = class_exists(Pdo\Sqlite::class) ? Pdo\Sqlite::connect('sqlite::memory:') : new PDO('sqlite::memory:');
    $c5436Pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $c5436Pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $c5436Pdo->exec('CREATE TABLE ka_tridy (nazev TEXT PRIMARY KEY, styl TEXT, css TEXT, zmeneno TEXT)');
    $c5436Pdo->exec("INSERT INTO ka_tridy VALUES ('karta', '{\"zaklad\":{\"zobrazeni\":\"grid\"}}', '', ''), ('obal', '{}', 'padding: 1rem;', ''), ('prazdna', '{}', '', '')");
    $c5436Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    (new ReflectionProperty(Kaleta\Core\Db::class, 'pdo'))->setValue($c5436Db, $c5436Pdo);
    (new ReflectionProperty(Kaleta\Core\Db::class, 'english'))->setValue($c5436Db, false);
    $c5436Saved = HtmlConverter::saveToSite($c5436Db, '<section><div class="karta"><p>a</p><p>b</p></div><div class="obal"><p>c</p></div><div class="prazdna"><p>d</p></div></section>', false);
    $c5436Inner = $c5436Saved['stavba']['deti'][0]['deti'] ?? [];
    check('3.58 C4: saveToSite – .karta (style) and .obal (custom CSS) give the layout, the unstyled .prazdna keeps the container default; said once', [
        array_map(fn (array $p): array => [$p['tridy'] ?? [], $p['styl'] ?? []], $c5436Inner),
        array_values(array_filter($c5436Saved['hlaseni'], fn (string $m): bool => str_starts_with($m, 'Default layout'))),
    ], [[[['karta'], []], [['obal'], []], [['prazdna'], $c5436Container]], ['Default layout left to the class .karta, .obal.']]);
} else {
    check('3.58 C4: saveToSite over SQLite', 'pdo_sqlite is not loaded – the check did not run', 'pdo_sqlite is not loaded – the check did not run');
}
