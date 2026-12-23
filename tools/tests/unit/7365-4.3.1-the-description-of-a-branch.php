<?php

declare(strict_types=1);

// 4.3.1: the opening hours are not the description of a branch; its note and address are, when it has no longer text.
use Kaleta\Core\ItemDescription;

$d7365Fields = [['klic' => 'address', 'typ' => 'text'], ['klic' => 'hours', 'typ' => 'radky'], ['klic' => 'note', 'typ' => 'text'], ['klic' => 'about', 'typ' => 'html']];
$d7365Schema = '{"typ":"LocalBusiness","pole":{"address":"address","openingHours":"hours"},"mena":""}';
$d7365 = fn (array $data, string $schema): string => ItemDescription::derived($d7365Fields, $data + ['hours' => 'Mo-Fr 9-17'], $schema);
check('4.3.1: a branch with its hours only, with an address, with a note and with a longer text', [
    $d7365([], $d7365Schema), $d7365(['address' => 'Main Street 1, London'], $d7365Schema),
    $d7365(['address' => 'Main Street 1, London', 'note' => 'Parking behind the house'], $d7365Schema), $d7365(['address' => 'Main Street 1', 'about' => '<p>Tools and <b>paint</b>.</p>'], $d7365Schema),
], ['', 'Main Street 1, London', 'Parking behind the house – Main Street 1, London', 'Tools and paint.']);
check('4.3.1: … a collection without that data reads its texts as before', [
    $d7365(['address' => 'Main Street 1'], ''), $d7365(['address' => 'Main Street 1', 'hours' => ''], '{"typ":"Person","pole":{"jobTitle":"note"}}'),
], ['Mo-Fr 9-17', '']);
