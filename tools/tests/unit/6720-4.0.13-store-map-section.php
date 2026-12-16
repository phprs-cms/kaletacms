<?php

declare(strict_types=1);

use Kaleta\Builder\Collections;
use Kaleta\Builder\Elements\CollectionList;
use Kaleta\Builder\Library;
use Kaleta\Builder\Presets;
use Kaleta\Builder\SampleContent;

/* ---------- 4.0.13: the ready-made "Store map" section (the locator with a side panel, then the stores by region) and the Branches preset's Region field ---------- */
// binding to the site's collection, the published page and the locator without locations: smoke 6670; the builder, phone, dark and keyboard: browser 0590
/** @return list<array<string, mixed>> every element of the type in the tree, in order */
$u6720Find = static function (array $p, string $type) use (&$u6720Find): array {
    $out = ($p['typ'] ?? '') === $type ? [$p] : [];
    foreach ($p['deti'] ?? [] as $d) {
        array_push($out, ...(is_array($d) ? $u6720Find($d, $type) : []));
    }

    return $out;
};
$u6720Section = Library::section('mapa-pobocek', 'en');
$u6720Locators = $u6720Find($u6720Section['prvek'] ?? [], 'pobocky');
$u6720Lists = $u6720Find($u6720Section['prvek'] ?? [], 'kolekce');
check('4.0.13: the section is one section element: an h2 with the library class, a Store locator with the side panel, a Collection list; unbound (no collection yet) and only the class nadpis-sekce', [
    $u6720Section['prvek']['typ'] ?? null, count($u6720Locators), $u6720Locators[0]['obsah']['rozlozeni'] ?? null, $u6720Locators[0]['obsah']['kolekce'] ?? null,
    $u6720Locators[0]['obsah']['mapa_hned'] ?? null, count($u6720Lists), $u6720Lists[0]['obsah']['kolekce'] ?? null, $u6720Section['tridy'] ?? null,
    $u6720Section['prvek']['deti'][0]['typ'] ?? null, $u6720Section['prvek']['deti'][0]['znacka'] ?? null, $u6720Section['prvek']['deti'][0]['obsah']['text'] ?? null,
], ['sekce', 1, 'panel', '', false, 1, '', ['nadpis-sekce'], 'nadpis', 'h2', 'Where to find us']);
check('4.0.13: the list holds as many stores as a list may (Collections::MAX_ITEMS once the limit is raised), sorted by the region field then the name, in a grid of cards', [
    $u6720Lists[0]['obsah']['pocet'] ?? null, $u6720Lists[0]['obsah']['razeni'] ?? null, $u6720Lists[0]['obsah']['razeni_pole'] ?? null,
    $u6720Lists[0]['styl']['zaklad']['zobrazeni'] ?? null, $u6720Lists[0]['styl']['zaklad']['sloupce'] ?? null,
], [min(Collections::MAX_ITEMS, CollectionList::properties()['pocet']['max']), 'pole', 'region', 'grid', 'auto:16rem']);
$u6720Card = array_column($u6720Find($u6720Lists[0] ?? [], 'text'), 'obsah');
check('4.0.13: a card is the name in bold and the address in muted small text – no heading per store (150 headings would wreck the outline)', [
    array_column($u6720Card, 'html'), $u6720Find($u6720Lists[0] ?? [], 'nadpis'),
], [['<p><strong>{{nazev}}</strong></p>', '<p>{{address}}</p>'], []]);
check('4.0.13 (grouped list): the section groups by region with h3 headings under its h2 and lists up to 500 stores', [
    $u6720Lists[0]['obsah']['skupina_pole'] ?? null, $u6720Lists[0]['obsah']['skupina_znacka'] ?? null, $u6720Lists[0]['obsah']['pocet'] ?? null,
], ['region', 'h3', Collections::MAX_ITEMS]);
$u6720Listed = array_column(Library::listAll(), 'kategorie', 'klic');
check('4.0.13: the library offers "Store map" under About the company, next to the old static Branches section', [
    $u6720Listed['mapa-pobocek'] ?? null, $u6720Listed['pobocky'] ?? null, array_search('mapa-pobocek', array_keys($u6720Listed), true) === array_search('pobocky', array_keys($u6720Listed), true) + 1,
], ['firma', 'firma', true]);
check('4.0.13: nothing in the section counts as sample content (the check before publishing would nag about it)', SampleContent::find(['v' => 1, 'deti' => [$u6720Section['prvek'] ?? []]]), []);
check('4.0.13: the section in Czech is the same build with the Czech heading (the binding needs a database: section() without one leaves it unbound)', [
    Library::section('mapa-pobocek', 'cs')['prvek']['deti'][0]['obsah']['text'] ?? null, count($u6720Find(Library::section('mapa-pobocek', 'cs')['prvek'] ?? [], 'kolekce')),
], ['Kde nás najdete', 1]);

/* the Branches preset: the Region field and the store map as its list page */
$u6720Preset = Presets::get('branches');
$u6720Fields = array_map(static fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $u6720Preset['fields'] ?? []);
check('4.0.13: the Branches preset ends with the text field region "Region"; location keeps its place (smoke 0840 pins it) and schema.org does not map the region', [
    end($u6720Preset['fields']), $u6720Preset['fields'][1][0] ?? null, in_array('region', (array) ($u6720Preset['schema']['pole'] ?? []), true),
], [['region', 'Region', 'text'], 'location', false]);
check('4.0.13: the preset tells Claude that the hidden list page already is the store map (publish it, no second one) and which section adds the map elsewhere; no card fields (the page has no card list)', [
    str_contains((string) $u6720Preset['claude'], 'insert_section {"section":"mapa-pobocek"}'), str_contains((string) $u6720Preset['claude'], 'publish that page'),
    str_contains((string) $u6720Preset['claude'], 'Put the store_locator element on a page'), $u6720Preset['card'],
], [true, true, false, []]);
$u6720Page = Presets::listPage($u6720Preset, 'Branches', 'branches-6720', $u6720Fields);
$u6720PageLists = $u6720Find($u6720Page['deti'][0] ?? [], 'kolekce');
$u6720PageLocators = $u6720Find($u6720Page['deti'][0] ?? [], 'pobocky');
check('4.0.13: the list page of a new Branches collection is the store map bound to it: the h1, the locator with the side panel, the list sorted by region with the address', [
    $u6720Find($u6720Page['deti'][0] ?? [], 'nadpis')[0]['znacka'] ?? null, count($u6720PageLocators), $u6720PageLocators[0]['obsah']['kolekce'] ?? null, $u6720PageLocators[0]['obsah']['rozlozeni'] ?? null,
    count($u6720PageLists), $u6720PageLists[0]['obsah']['kolekce'] ?? null, $u6720PageLists[0]['obsah']['razeni_pole'] ?? null,
    array_column(array_column($u6720Find($u6720PageLists[0] ?? [], 'text'), 'obsah'), 'html'),
], ['h1', 1, 'branches-6720', 'panel', 1, 'branches-6720', 'region', ['<p><strong>{{nazev}}</strong></p>', '<p>{{address}}</p>']]);
check('4.0.13 (grouped list): the list page groups by region with h2 headings under its h1', [$u6720PageLists[0]['obsah']['skupina_pole'] ?? null, $u6720PageLists[0]['obsah']['skupina_znacka'] ?? null], ['region', 'h2']);
$u6720Team = Presets::listPage(Presets::get('people') ?? [], 'Team', 'team-6720', []);
check('4.0.13: a preset without its own page keeps the card list (people)', [count($u6720Find($u6720Team['deti'][0] ?? [], 'pobocky')), $u6720Find($u6720Team['deti'][0] ?? [], 'kolekce')[0]['obsah']['pocet'] ?? null], [0, 24]);

/* the keys of a collection made by hand (Farma: adresa, poloha, okres) */
check('4.0.13: storeMapKeys – the preset keys; the Czech adresa of a hand-made collection; no address field; region only when it heads a group (text or choice – not longer text, an image or a location); the Czech/Slovak key oblast of a hand-made Region field', [
    Library::storeMapKeys($u6720Fields),
    Library::storeMapKeys([['klic' => 'adresa', 'typ' => 'text'], ['klic' => 'poloha', 'typ' => 'poloha'], ['klic' => 'okres', 'typ' => 'text']]),
    Library::storeMapKeys([['klic' => 'address', 'typ' => 'obrazek'], ['klic' => 'region', 'typ' => 'volba']]),
    Library::storeMapKeys([['klic' => 'address', 'typ' => 'radky'], ['klic' => 'region', 'typ' => 'radky']]),
    Library::storeMapKeys([['klic' => 'address', 'typ' => 'text'], ['klic' => 'region', 'typ' => 'obrazek']]),
    Library::storeMapKeys([['klic' => 'adresa', 'typ' => 'text'], ['klic' => 'region', 'typ' => 'poloha']]),
    Library::storeMapKeys([['klic' => 'adresa', 'typ' => 'text'], ['klic' => 'oblast', 'typ' => 'volba']]),
    Library::storeMapKeys([['klic' => 'oblast', 'typ' => 'text'], ['klic' => 'region', 'typ' => 'text']]),
], [['address', 'region'], ['adresa', ''], ['', 'region'], ['address', ''], ['address', ''], ['adresa', ''], ['adresa', 'oblast'], ['', 'region']]);
$u6720Oblast = $u6720Find(['deti' => Library::storeMap('pobocky-cz', [['klic' => 'adresa', 'typ' => 'text'], ['klic' => 'oblast', 'typ' => 'text']])], 'kolekce')[0] ?? [];
check('4.0.13 (review): a hand-made Region field typed as "Oblast" groups the store map by oblast', [
    $u6720Oblast['obsah']['razeni'] ?? null, $u6720Oblast['obsah']['razeni_pole'] ?? null, $u6720Oblast['obsah']['skupina_pole'] ?? null,
], ['pole', 'oblast', 'oblast']);
check('4.0.13 (review): the space between the map and the list is the locator\'s bottom margin – the list has no top margin (its style goes on every group\'s grid, between a region heading and its cards), in the section and on the list page', [
    $u6720Locators[0]['styl']['zaklad']['okraj_dole'] ?? null, $u6720Lists[0]['styl']['zaklad']['okraj_nahore'] ?? null,
    $u6720PageLocators[0]['styl']['zaklad']['okraj_dole'] ?? null, $u6720PageLists[0]['styl']['zaklad']['okraj_nahore'] ?? null,
    str_contains(Kaleta\Builder\Style::css('.s-x', $u6720Lists[0]['styl'] ?? []), 'margin-block-start'),
], ['2xl', null, '2xl', null, false]);
check('4.0.13: only the sections that show a preset\'s collection skip the browser cache of the hover preview', [
    Library::showsCollection('mapa-pobocek'), Library::showsCollection('pobocky'), Library::showsCollection('no-such-section'),
], [true, false, false]);
$u6720Hand = Kaleta\Builder\Build::sanitize(['v' => 1, 'deti' => Library::storeMap('odberatelia', [['klic' => 'adresa', 'typ' => 'text'], ['klic' => 'okres', 'typ' => 'text']])])[0];
$u6720HandList = $u6720Find(['deti' => $u6720Hand['deti']], 'kolekce')[0] ?? [];
check('4.0.13: the store map of a hand-made collection without region: a flat list by name with {{adresa}}', [
    $u6720HandList['obsah']['kolekce'] ?? null, $u6720HandList['obsah']['razeni'] ?? null, $u6720HandList['obsah']['razeni_pole'] ?? null, $u6720HandList['obsah']['skupina_pole'] ?? '',
    array_column(array_column($u6720Find($u6720HandList, 'text'), 'obsah'), 'html'),
], ['odberatelia', 'nazev', '', '', ['<p><strong>{{nazev}}</strong></p>', '<p>{{adresa}}</p>']]);
