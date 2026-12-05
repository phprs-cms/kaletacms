<?php

declare(strict_types=1);

use Kaleta\Core\Migration;

/*
 * 4.0 (NEW-2): the updaters of 3.15 to 3.60 must never bring a site onto 4.0 – Updater::majorBlocker of each sends it to the
 * newest 3.x release first (tools/test-update.sh REFUSAL=1 FROM=v3.15.0 | v3.31.1 | v3.60.0 plays it with the old code), and
 * when the 4.0 files land on such a site anyway (an FTP upload), the 4.0 code refuses its database and changes nothing
 * (CORE-13; the HTTP side in smoke 5800 and REFUSAL=1, the real v3.60.0 schema in tools/test-migrations.sh). This is the part
 * every test.sh run checks: what the installer and the migrations of those releases leave in the settings (db_version and the
 * data migrations their own installer records – the .php files of the tag) is below the floor; only the final 3.x passes.
 */

$u5830Below = [
    // release => [its KALETA_DB_VERSION, the data migrations it ships]
    '3.15.0' => [98, ['0034-modal-popups', '0073-feature-defaults', '0074-imported-content-recheck', '0084-media-htaccess', '0089-arabic-search-index', '0098-media-htaccess-case']],
    '3.31.1' => [117, ['0034-modal-popups', '0073-feature-defaults', '0074-imported-content-recheck', '0084-media-htaccess', '0089-arabic-search-index', '0098-media-htaccess-case',
        '0106-addresses-per-language']],
    '3.60.0' => [144, array_values(array_diff(Migration::BASELINE_DATA, ['0145-brand-into-design-system']))],
];
$u5830Refused = [];
foreach ($u5830Below as $u5830Release => [$u5830Version, $u5830Data]) {
    $u5830Refused[$u5830Release] = Migration::baselineProblem(['db_version' => (string) $u5830Version, 'data_migrations' => implode(',', $u5830Data),
        'data_migrations_unfinished' => '', 'imported_recheck' => '']);
}
check('4.0 NEW-2: a database left by 3.15.0, 3.31.1 or 3.60.0 – every data migration of its own release done – is below the floor; the final 3.x one is not', [
    $u5830Refused,
    Migration::baselineProblem(['db_version' => (string) Migration::BASELINE, 'data_migrations' => implode(',', Migration::BASELINE_DATA), 'data_migrations_unfinished' => '', 'imported_recheck' => '']),
], [['3.15.0' => 'database', '3.31.1' => 'database', '3.60.0' => 'database'], null]);
check('4.0 NEW-2: … and a 3.60.0 database whose version was raised by hand still misses the data migration of 3.61 (0145)',
    Migration::baselineProblem(['db_version' => (string) Migration::BASELINE, 'data_migrations' => implode(',', $u5830Below['3.60.0'][1]), 'data_migrations_unfinished' => '', 'imported_recheck' => '']),
    'data');
check('4.0 NEW-2: the three releases are all below the floor and their data migrations are a part of the baseline\'s', [
    array_filter(array_map(static fn (array $r): bool => $r[0] < Migration::BASELINE, $u5830Below), static fn (bool $below): bool => !$below),
    array_merge(...array_map(static fn (array $r): array => array_values(array_diff($r[1], Migration::BASELINE_DATA)), array_values($u5830Below))),
], [[], []]);
