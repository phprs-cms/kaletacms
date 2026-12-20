<?php

declare(strict_types=1);

use Kaleta\Core\SiteSearch;

/* ---------- 4.1.8: the snippet of a very long text reads no more of it than the search index does ---------- */

$u7164Text = 'Začátek ' . str_repeat('slovo příklad ', 40000) . 'konec';
$u7164Words = SiteSearch::words('zacatek', 'cs');
memory_reset_peak_usage();
$u7164Before = memory_get_usage();
$u7164Snippet = SiteSearch::snippetHtml(SiteSearch::snippet($u7164Text, $u7164Words));
$u7164Used = memory_get_peak_usage() - $u7164Before;
check('4.1.8: a 640 kB text costs a bounded amount of memory and keeps its snippet, a short text is read whole',
    [$u7164Used < 16 * 1048576, str_starts_with($u7164Snippet, '<mark>Začátek</mark> slovo příklad'), str_ends_with($u7164Snippet, '…'), SiteSearch::snippetText(SiteSearch::snippet('Krátký text začátek.', $u7164Words))],
    [true, true, true, 'Krátký text začátek.']);
