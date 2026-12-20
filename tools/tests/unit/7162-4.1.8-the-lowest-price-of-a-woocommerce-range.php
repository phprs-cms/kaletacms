<?php

declare(strict_types=1);

use Kaleta\Core\WpFile;
use Kaleta\Core\WpWooCommerce;

/* ---------- 4.1.8: a WooCommerce product with variants has one _price row per price – the lowest one is imported ---------- */

$u7162Price = function (string ...$prices): string {
    $file = (string) tempnam(sys_get_temp_dir(), 'u7162');
    $meta = implode('', array_map(fn (string $p): string => '<wp:postmeta><wp:meta_key>_price</wp:meta_key><wp:meta_value><![CDATA[' . $p . ']]></wp:meta_value></wp:postmeta>', $prices));
    file_put_contents($file, '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>'
        . '<wp:wxr_version>1.2</wp:wxr_version><item><title>Variable</title><wp:post_id>1</wp:post_id><wp:post_type>product</wp:post_type>' . $meta . '</item></channel></rss>');
    $price = '?';
    foreach ((new WpFile($file))->items() as $p) {
        $price = WpWooCommerce::price($p['woo']);
    }
    unlink($file);

    return $price;
};
check('4.1.8: the lowest _price of a range is the price, whatever the order and the decimal sign; an empty row changes nothing',
    [$u7162Price('100', '250'), $u7162Price('250', '99,90', '100'), $u7162Price('100', ''), $u7162Price('', '100'), $u7162Price('250')], ['100', '99.90', '100', '100', '250']);
