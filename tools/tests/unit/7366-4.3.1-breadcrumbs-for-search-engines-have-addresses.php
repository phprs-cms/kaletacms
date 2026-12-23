<?php

declare(strict_types=1);

// 4.3.1: every level of BreadcrumbList but the last has an address; a level without one is left out and the rest renumbered.
use Kaleta\Front\Seo;

$b7366 = function (array $levels): ?string {
    $list = Seo::breadcrumbList($levels, 'https://x.example');

    return $list === null ? null : implode(' ', array_map(fn (array $i): string => $i['position'] . ':' . $i['name'] . '=' . ($i['item'] ?? '-'), $list['itemListElement']));
};
check('4.3.1: breadcrumbs of an item with a list page, without one, of a category and of a page with nothing left', [
    $b7366([['Home', '/'], ['Events', '/events'], ['Delta', '']]), $b7366([['Home', '/'], ['Events', ''], ['Delta', '']]),
    $b7366([['Home', '/'], ['Products', ''], ['Shoes', '/products/shoes'], ['Red', '']]), $b7366([['Events', ''], ['Delta', '']]), $b7366([['Home', '/']]), $b7366([]),
], ['1:Home=https://x.example/ 2:Events=https://x.example/events 3:Delta=-', '1:Home=https://x.example/ 2:Delta=-', '1:Home=https://x.example/ 2:Shoes=https://x.example/products/shoes 3:Red=-', null, null, null]);
