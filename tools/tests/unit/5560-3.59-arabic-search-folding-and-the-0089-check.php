<?php
/**
 * 3.59: the daily check on PHP 8.5.13 failed once on "migration 0089 empties an old Arabic news index" – the index it read
 * right after the admin request was already filled again, with ة written as ه. Not a PHP, ICU or PCRE change: the folding
 * is plain strtr() and preg with /u (no intl), and the refilled text was correct. The admin request that ran the data
 * migration also ran the light background jobs after its answer (Notifications::afterAdminResponse, once a minute – so only
 * when the section reached it a minute after the previous pass), and their search_index job filled the emptied row before
 * the section read it. The section now holds the background jobs around the migration (background_jobs hold/settle/resume).
 */

declare(strict_types=1);

use Kaleta\Core\Search;

// the folding of the section's post, as the search_index job writes it and a query reads it
check('3.59 Arabic folding: taa marbuta as ha, one alef, no harakat or tatweel – the same tokens for the stored post and the typed query',
    [Search::normalize('نصيحة التمرين رقم 1'), Search::normalize('نَصِيحَـــة'), Search::normalize('ٱلجودة إلى أعلى')],
    ['نصيحه التمرين رقم 1', 'نصيحه', 'الجوده الي اعلي']);

// 4.0: migration 0089 is part of the baseline, so the smoke section no longer runs it – it empties the Arabic news index
// itself and only then lets the search_index job fill it, before the search that must find the post
$f359Smoke = (string) file_get_contents(KALETA_ROOT . '/tools/tests/smoke/1320-right-to-left-an-arabic-language-version-data.sh');
$f359Empty = strpos($f359Smoke, "hledani = NULL WHERE idc = \$SC_NEWS");
$f359Fill = $f359Empty === false ? false : strpos($f359Smoke, 'fill_search_index', $f359Empty);
$f359Search = $f359Fill === false ? false : strpos($f359Smoke, '--data-urlencode "q=نصيحه"', $f359Fill);
check('4.0 the Arabic index check empties the news index, fills it through the search_index job and only then searches (no 0089 data migration)',
    $f359Empty !== false && $f359Fill !== false && $f359Search !== false && !str_contains($f359Smoke, '0089-arabic-search-index'), true);
