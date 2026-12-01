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

// the smoke section that checks migration 0089 holds the background jobs while it reads the emptied index
$f359Smoke = (string) file_get_contents(KALETA_ROOT . '/tools/tests/smoke/1320-right-to-left-an-arabic-language-version-data.sh');
$f359Hold = strpos($f359Smoke, 'background_jobs hold; background_jobs settle');
$f359Read = strpos($f359Smoke, 'SC_INDEX=$(sq ');
$f359Resume = strpos($f359Smoke, 'background_jobs resume');
check('3.59 the 0089 smoke check holds the background jobs before the admin request and resumes them only after reading the index',
    $f359Hold !== false && $f359Read !== false && $f359Resume !== false && $f359Hold < $f359Read && $f359Read < $f359Resume, true);
