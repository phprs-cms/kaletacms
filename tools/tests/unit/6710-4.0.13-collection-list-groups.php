<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Check;
use Kaleta\Builder\Collections;
use Kaleta\Builder\Context;
use Kaleta\Builder\Elements\CollectionList;
use Kaleta\Core\App;
use Kaleta\Core\Request;
use Kaleta\Mcp\Vocabulary;

/* ---------- 4.0.13: a Collection list in groups by a field's value – a heading per group, each group its own grid ---------- */

check('4.0.13: the items in groups – groups in order of first appearance, the items without a value last, a number stays text; pure', [
    array_column(CollectionList::inGroups([['nazev' => 'A', 'data' => ['g' => 'b']], ['nazev' => 'B', 'data' => []], ['nazev' => 'C', 'data' => ['g' => 'a']],
        ['nazev' => 'D', 'data' => ['g' => ' b ']], ['nazev' => 'E', 'data' => ['g' => 2024]], ['nazev' => 'F', 'data' => ['g' => '2024']]], 'g'), 'nazev'),
    CollectionList::inGroups([], 'g'),
], [['A', 'D', 'C', 'E', 'F', 'B'], []]);

check('4.0.13: a group heading – a number as stored, a linked item by its name, the stored value when the shown one is empty; pure', [
    CollectionList::groupLabel('cislo', '2024', "2\u{a0}024"), CollectionList::groupLabel('polozka', 'anna', 'Anna'), CollectionList::groupLabel('polozka', 'anna', ''),
    CollectionList::groupLabel('volba', 'red', 'Červená'), CollectionList::groupLabel('text', 'Trenčín', 'Trenčín'),
], ['2024', 'Anna', 'anna', 'Červená', 'Trenčín']);

$g6710Properties = CollectionList::properties();
[$g6710Clean, $g6710Errors] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'pocet' => 150,
    'skupina_trida' => 'Velka ka-x okres', 'skupina_trida_nadpisu' => 'a b c d', 'skupina_trida_stitku' => 'drobne']]]]);
check('4.0.13: "Maximum items" up to 500; the group classes keep up to three user classes, a reserved or invalid name is dropped and reported', [
    $g6710Properties['pocet']['max'], $g6710Clean['deti'][0]['obsah']['pocet'], $g6710Clean['deti'][0]['obsah']['skupina_trida'], $g6710Clean['deti'][0]['obsah']['skupina_trida_nadpisu'],
    $g6710Clean['deti'][0]['obsah']['skupina_trida_stitku'], array_keys($g6710Errors),
    Kaleta\Mcp\Translator::message($g6710Errors['deti[0].obsah.skupina_trida'] ?? ''),
], [Collections::MAX_ITEMS, 150, 'okres', 'a b c', 'drobne', ['deti[0].obsah.skupina_trida', 'deti[0].obsah.skupina_trida_nadpisu'],
    'Group class: lower-case letters, digits and hyphens, never "ka-", at most three – left out: Velka ka-x']);

$g6710Czech = ['skupina_pole' => 'okres', 'skupina_znacka' => 'h3', 'skupina_stitek' => 'Okres', 'skupina_ostatni' => 'Ostatní', 'skupina_trida' => 'karta',
    'skupina_trida_nadpisu' => 'titulok velky', 'skupina_trida_stitku' => 'kicker'];
$g6710English = Vocabulary::elementToEnglish(['typ' => 'kolekce', 'obsah' => $g6710Czech])['content'] ?? [];
[$g6710Compact] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'skupina', 'skupina_znacka' => 'h2']]]]);
$g6710Texts = Build::texts(['deti' => [['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => $g6710Czech + ['kolekce' => 'lide', 'trida_pole' => 'skupina']]]]);
check('4.0.13: MCP names the seven fields in English both ways; translation offers the small text and the "other" heading, never a field key or a class; compact drops the default h2', [
    array_keys($g6710English), Vocabulary::elementToCzech(['type' => 'collection_list', 'content' => $g6710English])['obsah'] ?? null,
    array_keys($g6710Texts[0]['obsah'] ?? []), array_key_exists('skupina_znacka', Build::compact($g6710Compact)['deti'][0]['obsah'] ?? []),
], [['group_field', 'group_tag', 'group_kicker', 'group_other', 'group_class', 'group_heading_class', 'group_kicker_class'], $g6710Czech, ['skupina_stitek', 'skupina_ostatni'], false]);

$g6710Node = ['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => ['skupina_trida' => 'okres karta', 'skupina_trida_nadpisu' => 'karta', 'skupina_trida_stitku' => 'ka-x',
    'tridy_hodnot' => "sold = sedy\nkarta = karta\nbad"]];
$g6710Renamed = CollectionList::renameContentClass($g6710Node, 'karta', 'karta-nova');
check('4.0.13 (review M1): the classes a Collection list names in its content – the group classes and the value = class map; renamed there and only there; other elements none', [
    CollectionList::contentClasses($g6710Node), CollectionList::contentClasses(['typ' => 'nadpis', 'obsah' => ['skupina_trida' => 'okres']]),
    array_intersect_key($g6710Renamed['obsah'], array_flip(['skupina_trida', 'skupina_trida_nadpisu', 'skupina_trida_stitku', 'tridy_hodnot'])),
    Build::usedClasses((string) json_encode(['deti' => [['id' => 'x', 'typ' => 'sekce', 'tridy' => ['obal'], 'deti' => [$g6710Node]]]])),
], [['okres', 'karta', 'sedy'], [], ['skupina_trida' => 'okres karta-nova', 'skupina_trida_nadpisu' => 'karta-nova', 'skupina_trida_stitku' => 'ka-x',
    'tridy_hodnot' => "sold = sedy\nkarta = karta-nova\nbad"], ['obal', 'okres', 'karta', 'sedy']]);
$g6710Rename = new ReflectionMethod(Kaleta\Admin\Modules\Pages::class, 'renameClass');
check('4.0.13 (review M1): renaming a class in the admin rewrites the group class fields of a stored build', json_decode($g6710Rename->invoke(null, (string) json_encode(['v' => 1, 'deti' => [$g6710Node]]), 'okres', 'kraj'), true)['deti'][0]['obsah']['skupina_trida'] ?? null,
    'kraj karta');

$g6710Outline = fn (string $groupTag, string $cardTag, string $groupField = 'skupina'): array => array_column(Check::builds(['deti' => [
    ['id' => 'h6710', 'typ' => 'nadpis', 'znacka' => 'h1', 'obsah' => ['text' => 'Pobočky']],
    ['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => $groupField, 'skupina_znacka' => $groupTag],
        'deti' => [['id' => 'n6710', 'typ' => 'nadpis', 'znacka' => $cardTag, 'obsah' => ['text' => '{{nazev}}']]]],
]], true), 'id');
check('4.0.13: the group heading is in the page outline – h1 → group h3 skips a level, group h2 → card h3 is right, without a group field the card h3 skips', [
    $g6710Outline('h3', 'h3'), $g6710Outline('h2', 'h3'), $g6710Outline('p', 'h2'), $g6710Outline('h2', 'h3', ''),
], [['k6710'], [], [], ['n6710']]);

// over the SQLite collection of 5210 (Anna and Bob in group a, Cyril in b, Dana in none), with a long-text field and site classes
$g6710 = unit_people_collection();
if ($g6710 !== null) {
    ['pdo' => $g6710Pdo, 'db' => $g6710Db] = $g6710;
    $g6710Pdo->exec("UPDATE ka_kolekce SET pole = '" . json_encode([['klic' => 'skupina', 'popisek' => 'Skupina', 'typ' => 'text'], ['klic' => 'telefon', 'popisek' => 'Telefon', 'typ' => 'text'],
        ['klic' => 'popis', 'popisek' => 'Popis', 'typ' => 'radky']]) . "' WHERE idk = 1");
    $g6710Pdo->exec('CREATE TABLE ka_tridy (nazev TEXT, styl TEXT, css TEXT)');
    $g6710Pdo->exec("INSERT INTO ka_tridy VALUES ('okres', '{\"zaklad\":{\"barva\":\"primarni\"}}', ''), ('drobne', '{}', 'font-size: 0.8rem;')");
    $g6710Pdo->exec('CREATE TABLE ka_collection_categories (id INTEGER PRIMARY KEY, idk INTEGER, parent_id INTEGER, visible INTEGER, sort_order INTEGER)');
    $g6710Pdo->exec('CREATE TABLE ka_collection_item_categories (idp INTEGER, category_id INTEGER)');
    $g6710Pdo->exec('INSERT INTO ka_collection_categories VALUES (7, 1, NULL, 1, 1)');
    $g6710Pdo->exec('INSERT INTO ka_collection_item_categories VALUES (1, 7), (2, 7), (3, 7), (4, 7)');
    /** where: page (no item), item (the item page of $idp), category (the page of category 7) */
    $g6710Render = function (array $content, array $query = [], bool $editor = false, string $where = 'page', int $idp = 1, array $node = []) use ($g6710Db): array {
        $app = new App([], new Request($query, [], []));
        (new ReflectionProperty(App::class, 'db'))->setValue($app, $g6710Db);
        $k = new Context($app, $editor);
        $collection = Collections::bySlug($g6710Db, 'lide');
        if ($where === 'item') {
            $item = (array) $g6710Db->one('SELECT * FROM ka_kolekce_polozky WHERE idp = ?', [$idp]);
            $item['data'] = json_decode((string) $item['data'], true) ?: [];
            $k->item = Collections::values($collection, $item, $k->url(...), $g6710Db);
            $k->itemPage = ['kolekce' => $collection, 'polozka' => $item];
        }
        if ($where === 'category') {
            $k->category = ['idk' => 1, 'id' => 7, 'ids' => [7]];
        }
        [$build] = Build::sanitize(['deti' => [$node + ['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => $content + ['kolekce' => 'lide', 'razeni' => 'poradi'],
            'deti' => [['id' => 'n6710', 'typ' => 'nadpis', 'znacka' => 'h3', 'obsah' => ['text' => '[{{nazev}}]']]]]]]);
        $html = Build::html($build, $k);

        return ['html' => $html, 'k' => $k, 'css' => Build::css($g6710Db, $k)];
    };
    // [heading or null, [names]] per group
    $g6710Groups = function (string $html): array {
        $groups = [];
        foreach (array_slice(preg_split('/<(?:section|div) class="ka-skupina[ "]/', $html) ?: [], 1) as $part) {
            preg_match_all('/\[([^\]{]+)\]/', $part, $names);
            $groups[] = [preg_match('/class="ka-skupina-nadpis[^"]*">([^<]*)</', $part, $m) === 1 ? html_entity_decode($m[1]) : null, $names[1]];
        }

        return $groups;
    };

    $g6710Out = $g6710Render(['skupina_pole' => 'skupina', 'skupina_ostatni' => 'Ostatní']);
    check('4.0.13: grouped by a field – headings in the order a, b, then the "other" group, the cards under each; a section per group, h2 headings by default', [
        $g6710Groups($g6710Out['html']), substr_count($g6710Out['html'], '<section class="ka-skupina">'), substr_count($g6710Out['html'], '<h2 class="ka-skupina-nadpis">'),
        str_starts_with($g6710Out['html'], '<div class="ka-skupiny">'), $g6710Out['k']->withoutCache,
    ], [[['a', ['Anna', 'Bob']], ['b', ['Cyril']], ['Ostatní', ['Dana']]], 3, 3, true, false]);
    check('4.0.13: without an "other" heading the items without a value are still listed, last, under no heading', $g6710Groups($g6710Render(['skupina_pole' => 'skupina'])['html']),
        [['a', ['Anna', 'Bob']], ['b', ['Cyril']], [null, ['Dana']]]);
    check('4.0.13: the groups follow the list\'s sort – newest first gives b, a; by the group field gives the groups A–Z; empty always last', [
        $g6710Groups($g6710Render(['skupina_pole' => 'skupina', 'razeni' => 'nejnovejsi'])['html']),
        $g6710Groups($g6710Render(['skupina_pole' => 'skupina', 'razeni' => 'pole_sestupne', 'razeni_pole' => 'skupina'])['html']),
    ], [[['b', ['Cyril']], ['a', ['Bob', 'Anna']], [null, ['Dana']]], [['b', ['Cyril']], ['a', ['Anna', 'Bob']], [null, ['Dana']]]]);

    $g6710Page1 = $g6710Render(['skupina_pole' => 'skupina', 'pocet' => 2, 'strankovani' => true]);
    $g6710Page2 = $g6710Render(['skupina_pole' => 'skupina', 'pocet' => 2, 'strankovani' => true], ['s-k6710' => '2']);
    check('4.0.13: "Maximum items" and the page apply to the grouped sequence – page 1 is group a, page 2 continues with b and the rest; two page links', [
        $g6710Groups($g6710Page1['html']), $g6710Groups($g6710Page2['html']), substr_count($g6710Page1['html'], '<li><a href='), str_contains($g6710Page1['html'], 'data-kolekce="k6710"'),
    ], [[['a', ['Anna', 'Bob']]], [['b', ['Cyril']], [null, ['Dana']]], 2, true]);

    $g6710Plain = $g6710Render([])['html'];
    check('4.0.13: an unknown field or one of another type (long text) – the list renders exactly as without a group field', [
        $g6710Render(['skupina_pole' => 'neni'])['html'] === $g6710Plain, $g6710Render(['skupina_pole' => 'popis'])['html'] === $g6710Plain,
        $g6710Render(['skupina_pole' => 'Skupina; x'])['html'] === $g6710Plain, str_contains($g6710Plain, 'ka-skupin'),
    ], [true, true, true, false]);

    $g6710H3 = $g6710Render(['skupina_pole' => 'skupina', 'skupina_znacka' => 'h3', 'skupina_stitek' => 'Okres & "kraj"'])['html'];
    $g6710P = $g6710Render(['skupina_pole' => 'skupina', 'skupina_znacka' => 'p', 'skupina_ostatni' => 'Bez <skupiny>'])['html'];
    check('4.0.13: the heading as h3 or a text line (a div per group then); the small text above a heading, never above a group without one; texts escaped', [
        substr_count($g6710H3, '<h3 class="ka-skupina-nadpis">'), substr_count($g6710H3, '<p class="ka-skupina-stitek">Okres &amp; &quot;kraj&quot;</p>'),
        substr_count($g6710P, '<div class="ka-skupina">'), substr_count($g6710P, '<p class="ka-skupina-nadpis">'), str_contains($g6710P, '"kraj"') || str_contains($g6710P, '<skupiny>'),
    ], [2, 2, 3, 3, false]);

    $g6710Classes = $g6710Render(['skupina_pole' => 'skupina', 'skupina_trida' => 'okres', 'skupina_trida_nadpisu' => 'drobne neni', 'skupina_trida_stitku' => 'drobne', 'skupina_stitek' => 'Skupina']);
    check('4.0.13: the group classes go on the group, the heading and the small text; they are on the page CSS like an element\'s own classes', [
        substr_count($g6710Classes['html'], '<section class="ka-skupina okres">'), substr_count($g6710Classes['html'], 'class="ka-skupina-nadpis drobne neni"'),
        substr_count($g6710Classes['html'], '<p class="ka-skupina-stitek drobne">'), array_keys($g6710Classes['k']->classes),
        str_contains($g6710Classes['css'], '.okres {') && str_contains($g6710Classes['css'], '.drobne {'),
    ], [3, 2, 2, ['okres', 'drobne', 'neni'], true]);

    $g6710Styled = $g6710Render(['skupina_pole' => 'skupina'], [], false, 'page', 1, ['styl' => ['zaklad' => ['zobrazeni' => 'grid', 'sloupce' => '3']], 'kotva' => 'pobocky', 'tridy' => ['karty'],
        'atributy' => ['aria-label' => 'Pobočky']]);
    check('4.0.13: a styled grouped list – the rule is .s-<id> on every group\'s list (never an id), the anchor and the custom attributes once, on the wrapper', [
        substr_count($g6710Styled['html'], '<div class="s-k6710 karty">'), str_contains($g6710Styled['html'], 'id="s-k6710"'), str_contains($g6710Styled['css'], '.s-k6710 {'),
        str_contains($g6710Styled['css'], '#s-k6710'), substr_count($g6710Styled['html'], 'id="pobocky"'), str_starts_with($g6710Styled['html'], '<div id="pobocky" class="ka-skupiny" aria-label="Pobočky">'),
    ], [3, false, true, false, 1, true]);

    $g6710Editor = $g6710Render(['skupina_pole' => 'skupina'], [], true)['html'];
    $g6710Sample = $g6710Render(['skupina_pole' => 'skupina', 'filtr_pole' => 'skupina', 'filtr_hodnota' => 'zzz'], [], true)['html'];
    check('4.0.13: in the editor the whole grouped list is one element (one data-ka-id); an empty collection shows one sample group under the field\'s label', [
        substr_count($g6710Editor, 'data-ka-id="k6710"'), substr_count($g6710Editor, 'data-ka-id="n6710"'), $g6710Groups($g6710Sample),
    ], [1, 4, [['[Skupina]', ['Skupina', '[Název']]]]); // the heading, then the card's "[{{nazev}}]" filled with "[Název]"

    check('4.0.13: the group rules are on the page CSS only when a grouped list rendered', [str_contains($g6710Out['css'], ':where(.ka-skupiny)'), str_contains($g6710Render([])['css'], 'ka-skupin')], [true, false]);

    check('4.0.13: "Leave out the item being shown" drops the current item before the groups are made', $g6710Groups($g6710Render(['skupina_pole' => 'skupina', 'bez_aktualni' => true], [], false, 'item', 1)['html']),
        [['a', ['Bob']], ['b', ['Cyril']], [null, ['Dana']]]);

    $g6710Category = fn (int $page): array => [$g6710Groups(($r = $g6710Render(['skupina_pole' => 'skupina', 'kategorie' => '*', 'pocet' => 2, 'strankovani' => true], ['page' => (string) $page], false, 'category'))['html']), $r['k']->pastEnd];
    check('4.0.13: a category page pages its grouped list with ?page=; a page past the last one is a 404 (after the groups are cut into pages)', [$g6710Category(2), $g6710Category(3)],
        [[[['b', ['Cyril']], [null, ['Dana']]], false], [[], true]]);

    check('4.0.13: the build check reports a group field the collection lacks or that is no heading (long text) – not one it has', array_column(Check::collections($g6710Db, ['deti' => [
        ['id' => 'a6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'okres']],
        ['id' => 'b6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'popis']],
        ['id' => 'c6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'skupina']],
    ]], null), 'zprava', 'id'), [
        'a6710' => 'The list groups by “okres”, which the collection “Lidé” does not have as a short text, choice, number, date or item link – it shows the items without groups.',
        'b6710' => 'The list groups by “popis”, which the collection “Lidé” does not have as a short text, choice, number, date or item link – it shows the items without groups.',
    ]);


    $g6710Attr = $g6710Render(['skupina_pole' => 'skupina'], [], false, 'page', 1, ['atributy' => ['title' => 'a class=', 'aria-label' => 'b']])['html'];
    $g6710Far = $g6710Render(['skupina_pole' => 'skupina', 'pocet' => 10, 'strankovani' => true], ['s-k6710' => '999999999999999999']);
    check('4.0.13 (review L1, L2): " class=" inside a custom attribute is never taken for the class; an 18-digit page number gives an empty page, no error', [
        str_starts_with($g6710Attr, '<div class="ka-skupiny" title="a class=" aria-label="b">'), substr_count($g6710Attr, '<div>'), $g6710Groups($g6710Far['html']),
    ], [true, 3, []]);

    $g6710Export = Kaleta\Builder\PagePackage::collect($g6710Db, ['deti' => [['id' => 'k6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'skupina',
        'skupina_trida' => 'okres', 'skupina_trida_stitku' => 'drobne']]]]);
    check('4.0.13 (review M1): a page export carries the classes named in a list\'s group class fields', array_column($g6710Export['tridy'], 'nazev'), ['drobne', 'okres']);

    // the Store locator (4.0.13): no collection, or branches of which none has a location
    $g6710Locator = fn (array $content): array => array_column(Check::collections($g6710Db, ['deti' => [['id' => 'p6710', 'typ' => 'pobocky', 'obsah' => $content]]], null), 'zprava');
    $g6710NoCollection = 'The store locator has no collection to show – create a Branches collection or choose one.';
    $g6710NoLocation = 'No branch has a location yet – the map and “Nearest to me” stay hidden until one does.';
    $g6710Before = [$g6710Locator([]), $g6710Locator(['kolekce' => 'neni']), $g6710Locator(['kolekce' => 'lide']), $g6710Locator(['kolekce' => 'lide', 'mapa' => false, 'nejblizsi' => false])];
    $g6710Pdo->exec("UPDATE ka_kolekce SET pole = '" . json_encode([['klic' => 'skupina', 'popisek' => 'Skupina', 'typ' => 'text'], ['klic' => 'location', 'popisek' => 'Poloha', 'typ' => 'poloha']]) . "' WHERE idk = 1");
    $g6710Empty = $g6710Locator(['kolekce' => 'lide']);
    $g6710Pdo->exec("UPDATE ka_kolekce_polozky SET data = '{\"skupina\":\"b\",\"location\":\"48.99, 18.16\"}' WHERE idp = 3");
    $g6710Pdo->exec("UPDATE ka_kolekce SET preset = 'branches' WHERE idk = 1");
    check('4.0.13: the build check of a Store locator – no collection; no branch with a location while the map or "Nearest to me" is on; quiet once one has a location', [
        ...$g6710Before, $g6710Empty, $g6710Locator(['kolekce' => 'lide']), $g6710Locator([]),
    ], [[$g6710NoCollection], [$g6710NoCollection], [$g6710NoLocation], [], [$g6710NoLocation], [], []]);

    // more items than a grouped list groups (review L3): the build check says so; a list without groups is quiet
    $g6710Insert = $g6710Pdo->prepare("INSERT INTO ka_kolekce_polozky VALUES (?, 1, ?, ?, '{}', '2026-01-15 10:00:00', ?, 1, '', NULL, '')");
    for ($i = 10; $i < 10 + Collections::MAX_ITEMS; $i++) {
        $g6710Insert->execute([$i, 'P' . $i, 'p' . $i, $i]);
    }
    check('4.0.13 (review L3): a grouped list over more than 500 items is reported – only the first 500 are grouped', array_column(Check::collections($g6710Db, ['deti' => [
        ['id' => 'm6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'skupina']], ['id' => 'f6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide']],
    ]], null), 'zprava', 'id'), ['m6710' => 'The collection “Lidé” has more than 500 items – a list in groups shows only the first 500 in its order. Filter the list or split it.']);
    $g6710Pdo->exec("UPDATE ka_kolekce_polozky SET jazyk = 'en' WHERE idp >= 300");
    check('4.0.13 (release review 4): the items are counted per language version – 290 Czech and 213 English stores in a grouped list are no finding', Check::collections($g6710Db, ['deti' => [
        ['id' => 'm6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide', 'skupina_pole' => 'skupina']],
    ]], null), []);
    $g6710Pdo->exec("UPDATE ka_kolekce_polozky SET jazyk = '' WHERE idp >= 300");
    // a list with no collection chosen (the Store map section inserted before the site had a Branches collection) shows nothing
    check('4.0.13: the build check reports a Collection list with no collection chosen; one with a collection is quiet about it', array_column(Check::collections($g6710Db, ['deti' => [
        ['id' => 'e6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => '']], ['id' => 'f6710', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'lide']],
    ]], null), 'zprava', 'id'), ['e6710' => 'The Collection list has no collection chosen – it shows nothing on the site.']);
} else {
    check('4.0.13: Build::html over SQLite', 'pdo_sqlite is not loaded – the check did not run', 'pdo_sqlite is not loaded – the check did not run');
}
