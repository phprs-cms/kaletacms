<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Check;
use Kaleta\Builder\Collections;

/* ---------- 4.1.3: the check names a label over an empty field and an anchor inside a component ---------- */
if (($u6843 = unit_people_collection()) === null) {
    return; // no pdo_sqlite
}
['pdo' => $u6843Pdo, 'db' => $u6843Db, 'list' => $u6843List] = $u6843;
// Anna and Bob have group a, Cyril b, Dana none; Anna alone has a phone; a hidden item has nothing
$u6843Pdo->exec("UPDATE ka_kolekce_polozky SET data = '{\"skupina\":\"a\",\"telefon\":\"123\"}' WHERE idp = 1");
$u6843Pdo->exec("INSERT INTO ka_kolekce_polozky VALUES (5, 1, 'Eva', 'eva', '{}', '2026-01-15 10:00:00', 5, 0, '', NULL, '')");
$u6843People = Collections::bySlug($u6843Db, 'lide');
$u6843Text = fn (string $html, array $filled = []): array => ['typ' => 'text', 'obsah' => ['html' => $html]] + ($filled !== [] ? ['podminky' => ['vyplneno' => $filled]] : []);
// the numbers of items in the findings
$u6843Counts = function (array $nodes, ?array $collection) use ($u6843Db): array {
    return array_map(fn (array $f): int => (int) (preg_match('/items: (\d+)/', $f['zprava'], $m) ? $m[1] : -1), Check::emptyLabels($u6843Db, Build::sanitize(['deti' => $nodes])[0], $collection));
};
$u6843Found = Check::emptyLabels($u6843Db, Build::sanitize(['deti' => [['id' => 'tel01', 'typ' => 'text', 'obsah' => ['html' => '<p><strong>Phone:</strong> {{telefon}}</p>']]]])[0], $u6843People);
check('4.1.3: a label over an empty field – the element, the number of visible items and the exact fix', [count($u6843Found), $u6843Found[0]['id'] ?? null, str_contains($u6843Found[0]['zprava'] ?? '', 'Phone:'),
    str_contains($u6843Found[0]['zprava'] ?? '', 'items: 3'), str_contains($u6843Found[0]['zprava'] ?? '', 'conditions.filled'), str_contains($u6843Found[0]['zprava'] ?? '', 'telefon')], [1, 'tel01', true, true, true, true]);
$u6843Phone = $u6843Text('<p>Phone: {{telefon}}</p>');
check('4.1.3: a heading counts too, and two fields only where both are empty', [$u6843Counts([['typ' => 'nadpis', 'obsah' => ['text' => 'Phone {{telefon}}']]], $u6843People),
    $u6843Counts([$u6843Text('<p>Contact: {{telefon}} {{skupina}}</p>')], $u6843People)], [[3], [1]]);
check('4.1.3: the condition of the element or of a parent silences it; a condition on another field only where it hides', [
    $u6843Counts([$u6843Text('<p>Phone: {{telefon}}</p>', ['telefon'])], $u6843People),
    $u6843Counts([['typ' => 'kontejner', 'podminky' => ['vyplneno' => ['telefon']], 'deti' => [$u6843Phone]]], $u6843People),
    $u6843Counts([['typ' => 'kontejner', 'podminky' => ['vyplneno' => ['skupina']], 'deti' => [$u6843Phone]]], $u6843People),
], [[], [], [2]]);
check('4.1.3: rows of a Collection list on an ordinary page, with their own items; a condition around the list is about another item', [
    $u6843Counts([$u6843List([], [$u6843Phone])], null), $u6843Counts([$u6843List([], [$u6843Phone]) + ['podminky' => ['vyplneno' => ['telefon']]]], $u6843People)], [[3], [3]]);
check('4.1.3: nothing to say – a field every item has, no field, no label, a long text, an unknown field, no item, a category list, a fact', [
    $u6843Counts([$u6843Text('<p>Name: {{nazev}}</p>'), $u6843Text('<p>Phone</p>'), $u6843Text('<p>– {{telefon}}</p>'), $u6843Text('<p>' . str_repeat('A sentence of its own. ', 4) . '{{telefon}}</p>'), $u6843Text('<p>Fax: {{fax}}</p>'),
        $u6843Text('<p>Call {{fact.phone}} or {{telefon}}</p>')], $u6843People),
    $u6843Counts([$u6843Phone], null), $u6843Counts([$u6843List(['zdroj' => 'kategorie'], [$u6843Phone])], null),
], [[], [], []]);

$u6843Anchor = fn (string $id, string $type): array => ['id' => $id, 'typ' => $type, 'kotva' => 'a-' . $id];
check('4.1.3: an anchor inside a component is named at any depth; a form writes its own', array_column(Check::componentAnchors(['deti' => [
    $u6843Anchor('one', 'sekce') + ['deti' => [$u6843Anchor('two', 'nadpis'), ['id' => 'three', 'typ' => 'nadpis']]], $u6843Anchor('form', 'formular')]]), 'id'), ['one', 'two']);

// events with a capacity: the check runs on every autosave of the builder, so it must not count the registrations of each event
$u6843Pdo->exec("INSERT INTO ka_kolekce VALUES (2, 'Events', 'events', '[{\"klic\":\"start\",\"popisek\":\"Start\",\"typ\":\"termin\"},{\"klic\":\"capacity\",\"popisek\":\"Capacity\",\"typ\":\"cislo\"},{\"klic\":\"price\",\"popisek\":\"Price\",\"typ\":\"text\"}]', 1, 'events')");
$u6843Pdo->exec("CREATE TABLE ka_poptavky (zdroj TEXT, stranka TEXT, datum TEXT, kategorie TEXT DEFAULT '')");
foreach (range(11, 30) as $u6843Id) {
    $u6843Pdo->exec("INSERT INTO ka_kolekce_polozky VALUES ($u6843Id, 2, 'Event $u6843Id', 'event-$u6843Id', '{\"start\":\"2099-01-01 10:00\",\"capacity\":\"20\"}', '2026-01-15 10:00:00', $u6843Id, 1, '', NULL, '')");
}
$u6843Events = Collections::bySlug($u6843Db, 'events');
$u6843Before = $u6843Db->queryCount;
$u6843Found = $u6843Counts([$u6843Text('<p>Price: {{price}}</p>'), $u6843Text('<p>Places: {{places_left}}</p>')], $u6843Events);
check('4.1.3: labels of 20 events are checked without a query per event', [$u6843Found, $u6843Db->queryCount - $u6843Before < 10], [[20], true]);
check('4.1.3: whether an event with a capacity is full is not counted here, so its {{event_status}} is not called empty', $u6843Counts([$u6843Text('<p>Status: {{event_status}}</p>')], $u6843Events), []);
