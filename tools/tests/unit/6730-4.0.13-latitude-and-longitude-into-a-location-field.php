<?php

declare(strict_types=1);

use Kaleta\Builder\Collections;
use Kaleta\Builder\ItemBatch;
use Kaleta\Builder\ItemImport;
use Kaleta\Core\WpImport;
use Kaleta\Core\WpTypes;

/* ---------- 4.0.13: latitude and longitude columns (CSV import) and meta (WordPress import) into one location field ---------- */
$i6730Fields = [['klic' => 'address', 'popisek' => 'Address', 'typ' => 'text'], ['klic' => 'location', 'popisek' => 'Location', 'typ' => 'poloha']];
check('4.0.13 ItemImport::automap – latitude and longitude columns go to the halves of the one location field, a whole "GPS" column to the field, each half once',
    [ItemImport::automap(['Name', 'Zeměpisná šířka', 'Longitude', 'Latitude', 'Address'], $i6730Fields), ItemImport::automap(['Name', 'wpsl_lat', 'wpsl_lng'], $i6730Fields), ItemImport::automap(['Name', 'GPS'], $i6730Fields)],
    [['_name', 'location:lat', 'location:lng', '', 'address'], ['_name', 'location:lat', 'location:lng'], ['_name', 'location']]);
check('4.0.13 ItemImport::automap – two location fields or none: no guessing; a field named lat keeps its column',
    [ItemImport::automap(['lat', 'lng'], [...$i6730Fields, ['klic' => 'depot', 'popisek' => 'Depot', 'typ' => 'poloha']]), ItemImport::automap(['lat', 'lng'], [['klic' => 'price', 'popisek' => 'Price', 'typ' => 'cislo']]),
        ItemImport::automap(['lat', 'lng'], [...$i6730Fields, ['klic' => 'lat', 'popisek' => 'Lat', 'typ' => 'cislo']])],
    [['', ''], ['', ''], ['lat', 'location:lng']]);
check('4.0.13 ItemImport::automap – no halves without both a latitude and a longitude column; width, length and a "Location" town column are never guessed',
    [ItemImport::automap(['Name', 'Šířka', 'Délka'], $i6730Fields), ItemImport::automap(['Name', 'Longitude'], $i6730Fields), ItemImport::automap(['Name', 'Breite', 'Länge', 'Long'], $i6730Fields),
        ItemImport::automap(['Name', 'Location', 'Poloha'], [['klic' => 'pos', 'popisek' => 'Position', 'typ' => 'poloha']])],
    [['_name', '', ''], ['_name', ''], ['_name', '', '', ''], ['_name', '', '']]);
check('4.0.13 ItemImport::cleanMapping – the halves of a location field are targets, of another field or an unknown half never',
    ItemImport::cleanMapping(['a', 'b', 'c', 'd', 'e'], ['location:lat', 'location:lng', 'address:lat', 'location:alt', 'location:lat'], $i6730Fields), ['location:lat', 'location:lng', '', '', '']);
check('4.0.13 WpTypes::joinLocation – a decimal comma reads as a dot, both empty = nothing, one half = null',
    [WpTypes::joinLocation('48,997', '18,16'), WpTypes::joinLocation(' 48.1 ', '-0,5'), WpTypes::joinLocation('', ''), WpTypes::joinLocation('48.1', ''), WpTypes::joinLocation('', '18'),
        WpTypes::joinLocation('0', '0.0'), WpTypes::joinLocation('0', '18')],
    ['48.997, 18.16', '48.1, -0.5', '', null, null, '', '0, 18']);
$i6730Halves = null;
$i6730Unreadable = null;
$i6730Rows = ItemImport::toRows(['pole' => $i6730Fields], [
    ['Trenčín', '48,8945', '18,0444', ''],    // a decimal comma from Excel
    ['Nitra', '48.3069', '', ''],             // only the latitude: the location stays as it is, the row is listed
    ['Košice', '', '', ''],                   // neither: nothing changes
    ['Žilina', '49.22', '18.74', '49.2, 18.7'], // a whole "lat, lng" column of the same field wins
    ['Sea', '95', '18', ''],                  // out of range: not a position, the stored one stays, the row is listed apart
    ['Zlín', '', '', 'Zlín'],                 // a town in the whole column: the same
    ['Brno', '', '', '49,195; 16,608'],       // a decimal comma in a whole column, the halves split by a semicolon
], ['_name', 'location:lat', 'location:lng', 'location'], '', $i6730Halves, $i6730Unreadable);
check('4.0.13 ItemImport::toRows – both halves joined, one half reported and not merged, a whole column wins, nothing for empty halves, no position never wipes one',
    [array_column($i6730Rows[0], 'values'), $i6730Halves, $i6730Unreadable, $i6730Rows[1]],
    [[['location' => '48.8945, 18.0444'], [], [], ['location' => '49.2, 18.7'], [], [], ['location' => '49.195, 16.608']], [1 => ['Location']], [4 => ['Location'], 5 => ['Location']], []]);
$i6730Errors = [];
check('4.0.13 the joined value goes through Collections::sanitizeData: six decimals kept, out of range refused like any invalid value',
    [Collections::sanitizeData($i6730Fields, ['location' => WpTypes::joinLocation('48,12345678', '17,1')])['location'], Collections::sanitizeData($i6730Fields, ['location' => '95, 18'], $i6730Errors)['location'], $i6730Errors],
    ['48.123457, 17.1', '', ['location' => 'Location']]);
$i6730None = null;
$i6730NoneBad = null;
check('4.0.13 ItemImport::toRows – a file without coordinate columns gives exactly what it did before (no halves)',
    [ItemImport::toRows(['pole' => $i6730Fields], [['Oak', 'Main 1']], ['_name', 'address'], 'en', $i6730None, $i6730NoneBad), $i6730None, $i6730NoneBad],
    [[[array_replace(ItemBatch::emptyRow(), ['name' => 'Oak', 'values' => ['address' => 'Main 1'], 'language' => 'en'])], []], [], []]);

check('4.0.13 WpTypes::coordinate – "lat" only as the whole key or a whole word after _ or -, never flat or plat',
    array_map(WpTypes::coordinate(...), ['lat', 'Latitude', 'wpsl_lat', 'Store-Lat', 'gps_latitude', 'lng', 'lon', 'wpsl_long', 'longitude', 'flat', 'plat', 'flng', 'latitude_x', 'lat_2']),
    [['lat', ''], ['lat', ''], ['lat', 'wpsl_'], ['lat', 'store-'], ['lat', 'gps_'], ['lng', ''], ['lng', ''], ['lng', 'wpsl_'], ['lng', ''], null, null, null, null, null]);
check('4.0.13 WpTypes::outOfRange – latitude beyond ±90, longitude beyond ±180, a decimal comma read; other keys never',
    [WpTypes::outOfRange('lat', '95'), WpTypes::outOfRange('wpsl_lat', '-90'), WpTypes::outOfRange('lng', '-179,9'), WpTypes::outOfRange('lng', '181'), WpTypes::outOfRange('flat', '95'), WpTypes::outOfRange('lat', 'x')],
    [true, false, false, true, false, false]);
check('4.0.13 WpTypes::guessType – a latitude with seven decimals is a number; the same value under another key stays text',
    [WpTypes::guessType('wpsl_lat', '48.1485965'), WpTypes::guessType('price', '48.1485965'), WpTypes::guessType('lng', '17,1077478')], ['cislo', 'text', 'cislo']);
check('4.0.13 WpTypes::locationPairs – the same prefix, both numbers, nothing out of range, the same spelling first; flat and plat are not paired',
    [WpTypes::locationPairs(['wpsl_lat' => ['cislo' => 3], 'wpsl_lng' => ['cislo' => 3], 'flat' => ['cislo' => 2], 'flng' => ['cislo' => 2], 'plat' => ['cislo' => 1], 'lon' => ['cislo' => 1]]),
        WpTypes::locationPairs(['lat' => ['cislo' => 2], 'lon' => ['cislo' => 2], 'long' => ['cislo' => 2]]),
        WpTypes::locationPairs(['lat' => ['text' => 2], 'lng' => ['cislo' => 2]]),
        WpTypes::locationPairs(['x_lat' => ['cislo' => 2], 'x_lng' => ['cislo' => 2]], ['x_lat']),
        WpTypes::locationPairs(['shop_lat' => ['cislo' => 1], 'depot_lng' => ['cislo' => 1]]),
        WpTypes::locationPairs(['lat' => ['cislo' => 1], 'longitude' => ['cislo' => 1], 'lng' => ['cislo' => 1]]),
        WpTypes::locationPairs(['latitude' => ['cislo' => 1], 'lat' => ['cislo' => 1], 'lng' => ['cislo' => 1], 'longitude' => ['cislo' => 1]])],
    [['wpsl_lat' => 'wpsl_lng'], ['lat' => 'lon'], [], [], [], ['lat' => 'lng'], ['latitude' => 'longitude', 'lat' => 'lng']]);

// the preview of a WordPress export: an out-of-range value is remembered, so that pair stays two numbers
$i6730Meta = fn (array $meta): string => implode('', array_map(fn (string $k, string $v): string => '<wp:postmeta><wp:meta_key><![CDATA[' . $k . ']]></wp:meta_key><wp:meta_value><![CDATA[' . $v . ']]></wp:meta_value></wp:postmeta>', array_keys($meta), $meta));
$i6730Item = fn (int $id, string $title, array $values): string => '<item><title><![CDATA[' . $title . ']]></title><link>https://stores.example/store/s' . $id . '/</link><content:encoded><![CDATA[]]></content:encoded><excerpt:encoded><![CDATA[]]></excerpt:encoded>'
    . '<wp:post_id>' . $id . '</wp:post_id><wp:post_date><![CDATA[2026-01-01 10:00:00]]></wp:post_date><wp:post_name><![CDATA[s' . $id . ']]></wp:post_name><wp:status><![CDATA[publish]]></wp:status><wp:post_type><![CDATA[store]]></wp:post_type>' . $i6730Meta($values) . '</item>';
$i6730Path = tempnam(sys_get_temp_dir(), 'wxr') . '.xml';
file_put_contents($i6730Path, '<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Stores</title><link>https://stores.example</link><language>sk</language><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://stores.example</wp:base_site_url>'
    . $i6730Item(1, 'Trenčín', ['wpsl_lat' => '48.8945123', 'wpsl_lng' => '18.0444', 'flat' => '3', 'x_lat' => '48.1', 'x_lng' => '17.1'])
    . $i6730Item(2, 'Nitra', ['wpsl_lat' => '48,3069', 'wpsl_lng' => '18,0866', 'flat' => '5', 'x_lat' => '95', 'x_lng' => '17.2'])
    . '</channel></rss>');
$i6730State = WpImport::newState('stores.xml');
WpImport::analyze($i6730State, 30, $i6730Path);
@unlink($i6730Path);
$i6730Type = $i6730State['prehled']['typy']['store'] ?? ['pole' => []];
check('4.0.13 WpImport preview: coordinate meta are numbers, a latitude out of range is remembered; only the wpsl pair becomes one location',
    [$i6730Type['pole'], $i6730Type['mimo_rozsah'] ?? [], WpTypes::locationPairs($i6730Type['pole'], array_keys($i6730Type['mimo_rozsah'] ?? []))],
    [['wpsl_lat' => ['cislo' => 2], 'wpsl_lng' => ['cislo' => 2], 'flat' => ['cislo' => 2], 'x_lat' => ['cislo' => 2], 'x_lng' => ['cislo' => 2]], ['x_lat' => true], ['wpsl_lat' => 'wpsl_lng']]);
