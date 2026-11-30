<?php

declare(strict_types=1);

use Kaleta\Builder\ItemBatch;

/* ---------- 3.58 review: save_collection_items categories – a repeated slug once, {} (decoded as []) clears, an object with keys refuses ---------- */

check('3.58 review: categories of save_collection_items – a slug sent twice is listed once, [] clears, an object with keys refuses the row', [
    ItemBatch::fromMcp(['name' => 'X', 'categories' => ['stoly', 'stoly', ' zidle ', '']])['categories'],
    ItemBatch::fromMcp(['name' => 'X', 'categories' => 'stoly, stoly,zidle'])['categories'],
    ItemBatch::fromMcp(['name' => 'X', 'categories' => []])['categories'],
    ItemBatch::fromMcp(['name' => 'X'])['categories'],
    str_starts_with(ItemBatch::fromMcp(['name' => 'X', 'categories' => ['a' => 'stoly']])['error'], 'categories must be a list'),
], [['stoly', 'zidle'], ['stoly', 'zidle'], [], null, true]);
