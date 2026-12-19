<?php

declare(strict_types=1);

// 4.1.3: the description an item page prints when nobody wrote one – one function for the page and the migration report
use Kaleta\Core\ItemDescription;

$i6852Fields = [['klic' => 'kod', 'typ' => 'text'], ['klic' => 'uvod', 'typ' => 'radky'], ['klic' => 'popis', 'typ' => 'html']];
check('4.1.3: the first longer text with words in it, as plain text; short fields never', [
    ItemDescription::derived($i6852Fields, ['kod' => 'A1', 'uvod' => "Two\nlines", 'popis' => '<p>Later</p>']),
    ItemDescription::derived($i6852Fields, ['kod' => 'A1', 'uvod' => '', 'popis' => '<p>Oak <b>table</b></p>']),
    ItemDescription::derived($i6852Fields, ['uvod' => ' ', 'popis' => '<p></p>']),
    ItemDescription::derived($i6852Fields, ['kod' => 'A1']),
    mb_strwidth(ItemDescription::derived($i6852Fields, ['popis' => str_repeat('word ', 200)])),
], ['Two lines', 'Oak table', '', '', 300]);
