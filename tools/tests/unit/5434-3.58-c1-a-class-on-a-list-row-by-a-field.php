<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Elements\CollectionList;

/* ---------- 3.58 C1: a Collection list row gets a class by a field's exact value – never the value itself ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$a5610 = unit_people_collection();
['pdo' => $a5610Pdo, 'db' => $a5610Db, 'list' => $a5610List, 'render' => $a5610Render] = $a5610 ?? ['pdo' => null, 'db' => null, 'list' => null, 'render' => null];

check('3.58 C1: "value = class" lines – the value before the last "=", only user classes (never ka-), at most 20, the rest refused', [
    CollectionList::classMap("a = cervena\nb=modra\n\nx = ka-zla\ny = Velka\nbez rovnitka\n = prazdna\nc=d = zelena"),
    count(CollectionList::classMap(implode("\n", array_map(fn (int $i): string => "v$i = t$i", range(1, 25))))[0]),
    CollectionList::classLines(['a' => 'cervena', 'c=d' => 'zelena']),
], [[['a' => 'cervena', 'b' => 'modra', 'c=d' => 'zelena'], ['x = ka-zla', 'y = Velka', 'bez rovnitka', '= prazdna']], 20, "a = cervena\nc=d = zelena"]);

[$c5434Build, $c5434Errors] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'k5434', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'trida_pole' => 'skupina', 'tridy_hodnot' => "a=skupina-a\nb = ka-x"]]]]);
check('3.58 C1: the sanitizer stores the clean lines and reports what it dropped; MCP calls them class_field and class_by_value', [
    $c5434Build['deti'][0]['obsah']['tridy_hodnot'], array_keys($c5434Errors),
    Kaleta\Mcp\Vocabulary::elementToEnglish(['typ' => 'kolekce', 'obsah' => ['trida_pole' => 'skupina', 'tridy_hodnot' => 'a = x']])['content'] ?? null,
], ['a = skupina-a', ['deti[0].obsah.tridy_hodnot'], ['class_field' => 'skupina', 'class_by_value' => 'a = x']]);

// over the SQLite collection of 5210 (Anna and Bob in group a, Cyril in b, Dana in none) with the site classes skupina-a and skupina-b
if (isset($a5610Pdo, $a5610Db) && $a5610Db !== null) {
    $a5610Pdo->exec('CREATE TABLE IF NOT EXISTS ka_tridy (nazev TEXT, styl TEXT, css TEXT)');
    $a5610Pdo->exec("DELETE FROM ka_tridy; INSERT INTO ka_tridy VALUES ('skupina-a', '{\"zaklad\":{\"barva\":\"primarni\"}}', ''), ('skupina-b', '{}', 'color: red;')");
    $c5434Render = function (array $content, bool $editor = false) use ($a5610Db): array {
        $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
        (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($app, $a5610Db);
        $k = new Kaleta\Builder\Context($app, $editor);
        [$build] = Build::sanitize(['deti' => [['id' => 'k5434', 'typ' => 'kolekce', 'obsah' => $content + ['kolekce' => 'lide', 'razeni' => 'poradi'],
            'deti' => [['id' => 'n5434', 'typ' => 'nadpis', 'obsah' => ['text' => '[{{nazev}}]']]]]]]);
        $html = Build::html($build, $k);
        $rows = [];
        preg_match_all('/<h2([^>]*)>\[([^\]]+)\]/', $html, $all, PREG_SET_ORDER);
        foreach ($all as [, $attributes, $name]) {
            $rows[$name] = preg_match('/class="([^"]*)"/', $attributes, $c) ? $c[1] : '';
        }

        return [$rows, array_keys($k->classes), Build::css($a5610Db, $k)];
    };
    [$c5434Rows, $c5434Classes, $c5434Css] = $c5434Render(['trida_pole' => 'skupina', 'tridy_hodnot' => "a = skupina-a\nb = skupina-b\nc = skupina-c\n\" onmouseover=\"x = skupina-b"]);
    check('3.58 C1: a row whose field has a mapped value gets the class on the template\'s top element; another value, no class; an unknown class is never added', [
        $c5434Rows, $c5434Classes, str_contains($c5434Css, '.skupina-a {') && str_contains($c5434Css, '.skupina-b {'), str_contains(json_encode($c5434Rows) ?: '', 'onmouseover'),
    ], [['Anna' => 'skupina-a', 'Bob' => 'skupina-a', 'Cyril' => 'skupina-b', 'Dana' => ''], ['skupina-a', 'skupina-b'], true, false]);
    check('3.58 C1: no field, a field the collection lacks or a reserved class – the rows render as before', [
        $c5434Render(['tridy_hodnot' => 'a = skupina-a'])[0], $c5434Render(['trida_pole' => 'neni', 'tridy_hodnot' => 'a = skupina-a'])[0],
        $c5434Render(['trida_pole' => 'skupina', 'tridy_hodnot' => 'a = ka-text'])[0],
    ], array_fill(0, 3, ['Anna' => '', 'Bob' => '', 'Cyril' => '', 'Dana' => '']));
} else {
    check('3.58 C1: Build::html over SQLite', 'pdo_sqlite is not loaded – the check did not run', 'pdo_sqlite is not loaded – the check did not run');
}
