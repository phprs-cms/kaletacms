<?php

declare(strict_types=1);

/* ---------- 4.0.11: image/ and media/ keep no language prefix – the Store locator's map loads on /en/… pages ---------- */
// the element writes data-leaflet through Context::url(StoreLocator::LEAFLET_PATH); a folder has no dot, so App::url() gave it
// /en/ and /en/image/vendor/leaflet/leaflet.js answered 404 (the page itself: smoke 6640, the map in Chrome: browser 0570)
$u4011 = new Kaleta\Core\App([]);
$u4011->languagePrefix = 'en';
$u4011Base = $u4011->request->basePath();
$u4011Leaflet = (new Kaleta\Builder\Context($u4011))->url(Kaleta\Builder\Elements\StoreLocator::LEAFLET_PATH);
check('4.0.11: the Store locator writes the Leaflet folder without the language prefix', $u4011Leaflet, $u4011Base . '/image/vendor/leaflet/');
check('4.0.11: the Leaflet folder passes the image/web.js rule and names no language', [preg_match('#/image/vendor/leaflet/$#', $u4011Leaflet), str_contains($u4011Leaflet, '/en/')], [1, false]);
check('4.0.11: folders and files under image/ and media/ stay shared by every language version',
    array_map($u4011->url(...), ['image/vendor/leaflet/', '/image/vendor/leaflet/', 'image', 'media/2026/09/file', 'image/web.js', 'media/2026/09/a.jpg']),
    array_map(fn (string $p): string => $u4011Base . $p, ['/image/vendor/leaflet/', '/image/vendor/leaflet/', '/image', '/media/2026/09/file', '/image/web.js', '/media/2026/09/a.jpg']));
check('4.0.11: pages, services and feeds keep the language prefix (the folder needs its slash: imagery is a page)',
    array_map($u4011->url(...), ['vitals', 'formular', 'kontakt', 'rss.xml', 'mcp', 'imagery', 'mediace']),
    array_map(fn (string $p): string => $u4011Base . $p, ['/en/vitals', '/en/formular', '/en/kontakt', '/en/rss.xml', '/mcp', '/en/imagery', '/en/mediace']));
// a site in a sub-folder: the base path still comes first, the language prefix still stays out
$u4011Sub = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], ['SCRIPT_NAME' => '/firma/web/index.php']));
$u4011Sub->languagePrefix = 'de';
check('4.0.11: in a sub-folder install the Leaflet folder is /firma/web/image/vendor/leaflet/, a page /firma/web/de/…',
    [(new Kaleta\Builder\Context($u4011Sub))->url(Kaleta\Builder\Elements\StoreLocator::LEAFLET_PATH), $u4011Sub->url('media/2026/09/file'), $u4011Sub->url('kontakt')],
    ['/firma/web/image/vendor/leaflet/', '/firma/web/media/2026/09/file', '/firma/web/de/kontakt']);
