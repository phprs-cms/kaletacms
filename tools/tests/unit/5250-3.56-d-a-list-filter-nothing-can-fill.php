<?php

declare(strict_types=1);

use Kaleta\Builder\Check;
use Kaleta\Builder\ListFilters;

/* ---------- 3.56 D: a Collection list filter {{key}} nothing can fill – the rule, the build check, the stored result ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$a5610 = unit_people_collection();
['pdo' => $a5610Pdo, 'db' => $a5610Db, 'list' => $a5610List, 'render' => $a5610Render] = $a5610 ?? ['pdo' => null, 'db' => null, 'list' => null, 'render' => null];
// D1: ListFilters::unfillable over the kinds of place (no item, an item template's keys), nested lists, buttons, a list of categories
$d5250List = fn (string $id, array $content, array $children = []): array => ['id' => $id, 'typ' => 'kolekce', 'obsah' => $content + ['kolekce' => 'lide'], 'deti' => $children];
$d5250Related = fn (string $id, string $value = '{{skupina}}', array $extra = []): array => $d5250List($id, ['filtr_pole' => 'skupina', 'filtr_hodnota' => $value] + $extra);
$d5250Build = fn (array ...$nodes): array => ['v' => 1, 'deti' => [['id' => 'sec', 'typ' => 'sekce', 'deti' => $nodes]]];
check('3.56 D1: a page (no item) – a {{field}} filter is reported once per list (no_item), also with two keys; a correct template filter is not; an unknown key is (unknown_field)', [
    ListFilters::unfillable($d5250Build($d5250Related('l1'), $d5250Related('l2', '{{skupina}}-{{telefon}}')), null),
    ListFilters::unfillable($d5250Build($d5250Related('l1')), ['nazev', 'skupina']),
    ListFilters::unfillable($d5250Build($d5250Related('l1', '{{oddeleni}}')), ['nazev', 'skupina']),
    ListFilters::unfillable($d5250Build($d5250Related('l1', '{{skupina}} {{oddeleni}}')), ['skupina']),
], [
    [['id' => 'l1', 'key' => 'skupina', 'why' => 'no_item'], ['id' => 'l2', 'key' => 'skupina', 'why' => 'no_item']],
    [],
    [['id' => 'l1', 'key' => 'oddeleni', 'why' => 'unknown_field']],
    [['id' => 'l1', 'key' => 'oddeleni', 'why' => 'unknown_field']],
]);
check('3.56 D1: not judged – visitor buttons, a list of categories, no filter field, a plain value, a list nested in another list, a list inside a component', [
    ListFilters::unfillable($d5250Build($d5250Related('b', '{{skupina}}', ['filtry' => true])), null),
    ListFilters::unfillable($d5250Build($d5250Related('c', '{{skupina}}', ['zdroj' => 'kategorie'])), null),
    ListFilters::unfillable($d5250Build($d5250List('f', ['filtr_hodnota' => '{{skupina}}'])), null),
    ListFilters::unfillable($d5250Build($d5250Related('v', 'a')), null),
    ListFilters::unfillable($d5250Build($d5250List('outer', [], [$d5250Related('inner')])), null),
    ListFilters::unfillable($d5250Build(['id' => 'cmp', 'typ' => 'komponenta', 'obsah' => [], 'deti' => [$d5250Related('in-cmp')]]), null),
    ListFilters::unfillable(['v' => 1], null),
], [[], [], [], [], [], [], []]);

// D2: Check::collections over the SQLite collection of 5210 ("lide": skupina, telefon) – the four findings by place
if ($a5610Db instanceof Kaleta\Core\Db) {
    $d5250Texts = fn (array $findings): array => array_map(fn (array $f): string => $f['id'] . ': ' . $f['zprava'], $findings);
    $d5250Lide = Kaleta\Builder\Collections::bySlug($a5610Db, 'lide');
    $d5250Filled = fn (string $id, array $keys, array $node = ['typ' => 'nadpis', 'obsah' => ['text' => 'x']]): array => ['id' => $id, 'podminky' => ['vyplneno' => $keys]] + $node;
    check('3.56 D2: a page – the {{field}} filter has nothing to read; a "filled" condition never shows; inside a list row the row\'s fields count', $d5250Texts(Check::collections($a5610Db,
        $d5250Build($d5250Related('l1'), $d5250Filled('h1', ['telefon']), $d5250List('l2', [], [$d5250Filled('h2', ['telefon']), $d5250Filled('h3', ['fax'])])), null)), [
        'l1: ' . t('The filter {{%s}} has nothing to read here – the list shows every item. Use it in an item template or inside another list.', 'skupina'),
        'h1: ' . t('The element shows only when “%s” is filled, but this place has no such field – it will never show.', 'telefon'),
        'h3: ' . t('The element shows only when “%s” is filled, but this place has no such field – it will never show.', 'fax'),
    ]);
    check('3.56 D2: an item template of "lide" – a correct filter and condition say nothing; an unknown filter key, a filter field the listed collection lacks, an unknown condition key (any of: one known key is enough)', $d5250Texts(Check::collections($a5610Db,
        $d5250Build($d5250Related('ok'), $d5250Filled('okh', ['fax', 'telefon']), $d5250Related('l1', '{{oddeleni}}'), $d5250List('l2', ['filtr_pole' => 'oddeleni', 'filtr_hodnota' => 'x']),
            $d5250List('l3', ['filtr_pole' => 'nazev', 'filtr_hodnota' => 'Anna']), $d5250Filled('h1', ['fax', 'mobil'])), $d5250Lide)), [
        'l1: ' . t('{{%s}} in the list’s filter is not a field of “%s” – the list will stay empty on item pages.', 'oddeleni', 'Lidé'),
        'l2: ' . t('The list filters by “%s”, which the collection “%s” does not have – it will stay empty.', 'oddeleni', 'Lidé'),
        'h1: ' . t('The element shows only when “%s” is filled, but this place has no such field – it will never show.', 'fax”, “mobil'),
    ]);
    check('3.56 D2: a category template (the category\'s keys) and a component (its properties) – a filter they cannot fill shows every item; their own keys are fine', [
        $d5250Texts(Check::collections($a5610Db, $d5250Build($d5250Related('l1'), $d5250Related('l2', '{{nazev}}'), $d5250Filled('h1', ['popis'])), null, Check::MAX, array_keys(Kaleta\Builder\CollectionCategories::sample()))),
        $d5250Texts(Check::collections($a5610Db, $d5250Build($d5250Related('l1', '{{tym}}'), $d5250Filled('h1', ['tym']), $d5250Filled('h2', ['jine'])), null, Check::MAX, ['tym'])),
    ], [
        ['l1: ' . t('{{%s}} in the list’s filter has no value here – the list shows every item.', 'skupina')],
        ['h2: ' . t('The element shows only when “%s” is filled, but this place has no such field – it will never show.', 'jine')],
    ]);
    check('3.56 D2: the keys of an item template come from the collection – its fields and the built-in ones (nazev, url)', array_values(array_intersect(['nazev', 'url', 'skupina', 'telefon', 'oddeleni'], Check::collectionKeys($a5610Db, $d5250Lide))), ['nazev', 'url', 'skupina', 'telefon']);
} else {
    check('3.56 D2: Check::collections over SQLite', 'pdo_sqlite is not loaded – the check did not run', 'pdo_sqlite is not loaded – the check did not run');
}

// D3: the stored result – encode() and what Core\Health reads back (a broken or foreign value reads as nothing found)
$d5250Places = array_map(fn (int $i): array => ['kind' => 'page', 'title' => 'Page ' . $i, 'link' => 'module=pages&action=builder&id=' . $i], range(1, 12));
$d5250State = Kaleta\Core\Health::listFilterState(ListFilters::encode(['count' => 14, 'places' => $d5250Places], 1764400000));
check('3.56 D3: the stored result keeps the time, the count and at most 10 places; Health reads it back', [$d5250State['at'], $d5250State['count'], count($d5250State['places']), $d5250State['places'][0]], [1764400000, 14, 10, $d5250Places[0]]);
check('3.56 D3: Health ignores what is not a stored result – an empty or broken value, an unknown kind, a link that is no builder link', [
    Kaleta\Core\Health::listFilterState(''),
    Kaleta\Core\Health::listFilterState('{"at":"x","count":-3,"places":"no"}'),
    Kaleta\Core\Health::listFilterState('{"at":5,"count":2,"places":[{"kind":"evil","title":"a","link":"module=pages&action=builder&id=1"},{"kind":"page","title":"b","link":"https://evil.example/"},{"kind":"item","title":"Tým","link":"module=collections&action=builder&id=3&language=en"}]}'),
], [
    ['at' => 0, 'count' => 0, 'places' => []],
    ['at' => 0, 'count' => 0, 'places' => []],
    ['at' => 5, 'count' => 2, 'places' => [['kind' => 'item', 'title' => 'Tým', 'link' => 'module=collections&action=builder&id=3&language=en']]],
]);
check('3.56 D3: the internal setting is declared lazy, in no settings form, MCP or export', [
    Kaleta\Core\Settings::DEFAULTS[ListFilters::SETTING] ?? null, in_array(ListFilters::SETTING, Kaleta\Core\Settings::keysWith('lazy'), true),
    in_array(ListFilters::SETTING, Kaleta\Core\Settings::keysWith('export'), true), in_array(ListFilters::SETTING, Kaleta\Core\Settings::keysWith('mcp'), true),
], ['', true, false, false]);
