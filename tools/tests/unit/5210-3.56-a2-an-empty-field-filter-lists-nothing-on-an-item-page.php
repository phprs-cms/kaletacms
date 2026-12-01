<?php

declare(strict_types=1);

/* ---------- 3.56 A2: a list filtered by an empty {{field}} lists nothing on an item page – through Build::html ---------- */
// The SQLite collection "lide" of fixtures.php (unit_people_collection): Anna and Bob in group a, Cyril in b, Dana in none.
$a5610Result = ['pdo_sqlite is not loaded – the check did not run'];
$a5610Db = null;
if (($a5610 = unit_people_collection()) !== null) {
    ['pdo' => $a5610Pdo, 'db' => $a5610Db, 'list' => $a5610List, 'render' => $a5610Render] = $a5610;
    $a5610Related = $a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}']);
    $a5610Everyone = [['Anna', 'Bob', 'Cyril', 'Dana'], false, false];
    $a5610Result = [
        'filled' => $a5610Render($a5610Related, 'item', 1),
        'empty field' => $a5610Render($a5610Related),
        'no such field' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{neni}}'])),
        'empty, without the empty text' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}', 'prazdne' => ''])),
        'visitor buttons' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}', 'filtry' => true])),
        'ordinary page' => $a5610Render($a5610Related, 'page'),
        'category page' => $a5610Render($a5610Related, 'category'),
        'plainly empty value' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => ''])),
        'no filter field' => $a5610Render($a5610List(['filtr_hodnota' => '{{skupina}}'])),
    ];
}
check('3.56 A2: Build::html – the related list of an item page: filled → the group; an empty or unknown field → the empty text (or nothing), never everyone; the page stays cacheable', array_slice($a5610Result, 0, 4), [
    'filled' => [['Anna', 'Bob'], false, false], 'empty field' => [[], true, false], 'no such field' => [[], true, false], 'empty, without the empty text' => [[], false, false]]);
check('3.56 A2: Build::html – unchanged as on 3.55: with visitor buttons, on an ordinary page, on a category page, with a plainly empty value, without a filter field, inside a row of another list', array_slice($a5610Result, 4), [
    'visitor buttons' => $a5610Everyone, 'ordinary page' => $a5610Everyone, 'category page' => $a5610Everyone, 'plainly empty value' => $a5610Everyone, 'no filter field' => $a5610Everyone]);
if ($a5610Db !== null) {
    // inside a row of another list: the row (Dana, newest, no group) fills the inner filter with '' – unchanged, the inner list lists everyone
    $a5610Row = $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '', 'pocet' => 1, 'razeni' => 'nejnovejsi'], [
        ['typ' => 'kontejner', 'deti' => [$a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}'], [['typ' => 'nadpis', 'obsah' => ['text' => '[in:{{nazev}}]']]])]]]));
    $a5610Pdo->exec("INSERT INTO ka_komponenty VALUES (1, 'K', '" . json_encode(Kaleta\Builder\Build::sanitize(['deti' => [$a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}'])]])[0]) . "', NULL, '[]')");
    $a5610Component = $a5610Render(['typ' => 'komponenta', 'obsah' => ['komponenta' => 1]]);
    $a5610Editor = $a5610Render($a5610Related, 'item', 4, true);
    $a5610Result = [$a5610Row[0], $a5610Component[0], count($a5610Editor[0]), Kaleta\Builder\Elements\CollectionList::unfilledFilter('{{a}}', '', 'a', false, new Kaleta\Builder\Context(new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []))))];
}
check('3.56 A2: a list in a row of another list and a list inside a component list everyone as before; the editor shows the sample row; without an item page the rule never fires', $a5610Result, [
    ['in:Anna', 'in:Bob', 'in:Cyril', 'in:Dana'], ['Anna', 'Bob', 'Cyril', 'Dana'], 1, false]);
