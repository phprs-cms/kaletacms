<?php

// Branches (2.11): a page for each branch or store with LocalBusiness structured data; the Store locator element lists them
// with a search box, "Nearest to me" and a map. Created before the team, a team then gets a field linking a person to a branch.
return [
    'name' => 'Branches',
    'button' => 'New branches (store locator)',
    'description' => 'Address, location, phone, e-mail, opening hours, photo and a page for each branch or store; the Store locator element lists them with search, the nearest one and a map.',
    'order' => 15,
    'detail' => true,
    'redirect_hidden' => true,
    'fields' => [
        ['address', 'Address', 'text'],
        ['location', 'Location', 'poloha'],
        ['phone', 'Phone', 'text'],
        ['email', 'E-mail', 'text'],
        ['hours', 'Opening hours', 'radky'],
        ['photo', 'Photo', 'obrazek'],
        ['note', 'Note', 'text'],
        // 4.0.13: the store map groups the stores by it (last, so the keys before it keep their places)
        ['region', 'Region', 'text'],
    ],
    'schema' => ['typ' => 'LocalBusiness', 'pole' => ['address' => 'address', 'telephone' => 'phone', 'email' => 'email', 'geo' => 'location', 'openingHours' => 'hours']],
    'claude' => 'One item per branch or store; location is "latitude, longitude", opening hours one rule per line like Business details (Mo-Fr 9-17). '
        . 'Since 4.0.13 the hidden list page made with a new collection is already the store map – the store_locator element (a list with tel: links and directions, '
        . 'a search box, "Nearest to me" and a map that loads after a click) and below it the stores grouped by Region; publish that page '
        . 'rather than building another. insert_section {"section":"mapa-pobocek"} adds the same map to a different page, and to this one '
        . 'when the collection has no list page (address taken) or an older one (a plain card list). '
        . 'Item pages carry LocalBusiness structured data with the geo and the hours. '
        . 'Create the branches before the team – a team created afterwards gets a field linking a person to a branch. '
        . 'Items with an address and no location: geocode_collection_items (a full connection; one call per batch until left is 0).',
    // 4.0.13: the list page is the store map (the locator with a side panel, then the stores by region)
    'page' => fn (string $seo, array $fields): array => \Kaleta\Builder\Library::storeMap($seo, $fields, 'h2'),
    'template' => function (array $fields): array {
        $n = \Kaleta\Builder\Build::fresh(...);
        $labels = array_column($fields, 'popisek', 'klic');
        $has = fn (string $key): bool => isset($labels[$key]);
        $line = fn (string $key, string $inner): string => $has($key) ? '<p><strong>' . e($labels[$key]) . ':</strong> ' . $inner . '</p>' : '';
        $children = [['znacka' => 'h1'] + $n('nadpis', ['text' => '{{nazev}}'])];
        if ($has('photo')) {
            $children[] = $n('obrazek', ['src' => '{{photo}}', 'alt' => '{{nazev}}']);
        }
        $children[] = $n('text', ['html' => $line('address', '{{address}}') . $line('phone', '<a href="tel:{{phone}}">{{phone}}</a>') . $line('email', '<a href="mailto:{{email}}">{{email}}</a>')
            . ($has('hours') ? '<p><strong>' . e($labels['hours']) . '</strong></p><p>{{hours}}</p>' : '') . ($has('note') ? '<p>{{note}}</p>' : '')]);
        if ($has('address')) {
            $children[] = $n('mapa', ['adresa' => '{{address}}']); // the Map element loads only after a click
        }

        return $children;
    },
];
