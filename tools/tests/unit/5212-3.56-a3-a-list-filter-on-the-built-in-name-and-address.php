<?php

declare(strict_types=1);

/* ---------- 3.56 A3: a Collection list can filter by the built-in name (nazev) and address (seo) ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$a5610 = unit_people_collection();
['pdo' => $a5610Pdo, 'db' => $a5610Db, 'list' => $a5610List, 'render' => $a5610Render] = $a5610 ?? ['pdo' => null, 'db' => null, 'list' => null, 'render' => null];
// Uses the SQLite collection of unit_people_collection() (Anna, Bob, Cyril, Dana).
$a5612Result = ['pdo_sqlite is not loaded – the check did not run'];
if ($a5610Db !== null) {
    $a5612Items = fn (array $filter): array => array_column(Kaleta\Builder\Collections::items($a5610Db, 1, '', 10, 'poradi', $filter)[0], 'nazev');
    $a5612Result = [
        $a5612Items(['nazev', 'Bob']), $a5612Items(['seo', 'cyril']), $a5612Items(['skupina', 'a']), $a5612Items(['nazev', 'Nikdo']),
        $a5610Render($a5610List(['filtr_pole' => 'nazev', 'filtr_hodnota' => 'Dana']), 'page')[0],
        $a5610Render($a5610List(['filtr_pole' => 'seo', 'filtr_hodnota' => '{{seo}}']), 'item', 2)[0],
    ];
}
check('3.56 A3: Collections::items – nazev and seo filter by their columns, a custom field as before; through a list on a page and on an item page ({{seo}})', $a5612Result, [
    ['Bob'], ['Cyril'], ['Anna', 'Bob'], [], ['Dana'], ['Bob']]);
check('3.56 A3: the SQL of a custom field filter is the same string as on 3.55; only nazev and seo are columns', [
    Kaleta\Builder\Collections::jsonField('skupina'), Kaleta\Builder\Collections::FILTER_COLUMNS, array_diff(array_keys(Kaleta\Builder\Collections::FILTER_COLUMNS), Kaleta\Builder\Collections::BUILT_IN),
], ["JSON_UNQUOTE(JSON_EXTRACT(data, '$.skupina'))", ['nazev' => 'nazev', 'seo' => 'seo_link'], []]);
