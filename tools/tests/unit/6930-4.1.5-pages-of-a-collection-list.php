<?php

/* 4.1.5: every order of a collection list is complete – equal rows keep one order, so that no item falls between two pages */

declare(strict_types=1);

if (($u6930 = unit_people_collection()) !== null) {
    $u6930['pdo']->exec('DELETE FROM ka_kolekce_polozky');
    // the index makes SQLite read equal rows against their numbers – the way MySQL may return them in any order
    $u6930['pdo']->exec('CREATE INDEX u6930 ON ka_kolekce_polozky (idk, zobrazit, jazyk, seo_link)');
    $u6930Insert = $u6930['pdo']->prepare("INSERT INTO ka_kolekce_polozky VALUES (?, 1, 'Operator', ?, '{\"skupina\":\"a\"}', '2026-01-15 10:00:00', 0, 1, '', NULL, '')");
    for ($u6930Id = 1; $u6930Id <= 7; $u6930Id++) {
        $u6930Insert->execute([$u6930Id, 'misto-' . (9 - $u6930Id)]);
    }
    foreach (['poradi', 'nazev', 'pole', 'pole_sestupne'] as $u6930Sort) {
        $u6930Ids = [];
        foreach ([1, 2, 3] as $u6930Page) {
            $u6930Ids = [...$u6930Ids, ...array_column(Kaleta\Builder\Collections::items($u6930['db'], 1, '', 3, $u6930Sort, null, $u6930Page, 'skupina')[0], 'idp')];
        }
        check('4.1.5 items(): equal rows come by their number over all pages – ' . $u6930Sort, array_map(intval(...), $u6930Ids), range(1, 7));
    }
    [$u6930Rows, $u6930Total] = Kaleta\Builder\Collections::items($u6930['db'], 1, '', 3, 'poradi', null, 2, '', null, null, 2);
    check('4.1.5 items(): an item left out is missing from the pages and from the total', [array_map(intval(...), array_column($u6930Rows, 'idp')), $u6930Total], [[5, 6, 7], 6]);
}
