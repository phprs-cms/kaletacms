<?php

declare(strict_types=1);

use Kaleta\Core\Backup;
use Kaleta\Core\Migration;
use Kaleta\Core\SiteImport;

/* ---------- 4.0 (BASE): a 3.61 backup made while 3.x work was unfinished is refused; a restore forgets the baseline verdict ---------- */

$u5840Done = implode(',', Migration::BASELINE_DATA);
check('4.0 BASE: Backup::settingsValues reads the baseline settings from the rows create() writes – several rows, other columns ignored, PDO::quote escapes and doubled quotes undone, NULL and numbers, only the settings table of this prefix', [
    Backup::settingsValues("INSERT INTO `ka_nastaveni` VALUES\n('site_name','O\\'Neil, (a) \\\\ b'),\n('db_version','145'),\n('data_migrations','{$u5840Done}'),\n('imported_recheck','{\\\"after\\\":null,\\\"done\\\":false}'),\n('data_migrations_unfinished','');", 'ka_'),
    Backup::settingsValues("INSERT INTO `ka_nastaveni` VALUES\n('x','it''s'),('db_version',NULL),('data_migrations_unfinished','0134-seal-private-files\\n');", 'ka_'),
    Backup::settingsValues("INSERT INTO `ka_nastaveni` VALUES ('site_name','Trh'),('db_version','144');", 'ka_', ['site_name']),
    Backup::settingsValues("INSERT INTO `ka_novinky` VALUES\n(1,'db_version','200');", 'ka_'),
    Backup::settingsValues("INSERT INTO `ka_nastaveni` VALUES\n('db_version','145');", 'x_'),
    Backup::settingsValues("CREATE TABLE `ka_nastaveni` (promenna VARCHAR(60));", 'ka_'),
], [
    ['db_version' => '145', 'data_migrations' => $u5840Done, 'imported_recheck' => '{"after":null,"done":false}', 'data_migrations_unfinished' => ''],
    ['db_version' => '', 'data_migrations_unfinished' => "0134-seal-private-files\n"],
    ['site_name' => 'Trh'],
    [], [], [],
]);

// a whole backup file, refused (or not) by the check pass before a connection is needed
$u5840Folder = KALETA_ROOT . '/storage/zalohy';
$u5840Made = is_dir($u5840Folder) ? false : mkdir($u5840Folder, 0775, true);
$u5840Restore = static function (array $settings) use ($u5840Folder): string {
    $file = 'kaleta-unit5840-' . bin2hex(random_bytes(4)) . '.sql';
    $rows = implode(",\n", array_map(static fn (string $k, string $v): string => "('" . addslashes($k) . "','" . addslashes($v) . "')", array_keys($settings), $settings));
    file_put_contents($u5840Folder . '/' . $file, "-- Kaleta 3.61.0 - database backup 2026-11-20T10:00:00+01:00\nSET NAMES utf8mb4;\n\n"
        . "DROP TABLE IF EXISTS `ka_nastaveni`;\nCREATE TABLE `ka_nastaveni` (promenna VARCHAR(60));\nINSERT INTO `ka_nastaveni` VALUES\n('site_name','Trh'),\n{$rows};\n");
    try {
        Backup::restore(new Kaleta\Core\Db('mysql:host=127.0.0.1;port=1;dbname=none', '', ''), $file);
    } catch (Throwable $e) {
        return ($e instanceof RuntimeException && $e->getCode() === Backup::UNTOUCHED ? 'untouched: ' : 'other: ') . $e->getMessage();
    } finally {
        @unlink($u5840Folder . '/' . $file);
    }

    return 'restored';
};
$u5840Ready = ['db_version' => (string) Migration::BASELINE, 'data_migrations' => $u5840Done, 'data_migrations_unfinished' => '', 'imported_recheck' => '{"after":null,"checked":3,"changed":0,"done":true}'];
$u5840Unfinished = 'untouched: This backup was made while Kaleta 3.x was still finishing work on the site. Restore it in Kaleta 3.61, let that work finish, then update to 4.0. Nothing was restored.';
$u5840Results = [
    $u5840Restore(['data_migrations_unfinished' => '0134-seal-private-files'] + $u5840Ready),
    $u5840Restore(['imported_recheck' => '{"after":["web:x","clanek","9"],"checked":100,"changed":0,"done":false}'] + $u5840Ready),
    $u5840Restore(['data_migrations' => str_replace(',0145-brand-into-design-system', '', $u5840Done)] + $u5840Ready),
    $u5840Restore(['db_version' => '132'] + $u5840Ready),
    $u5840Restore($u5840Ready),
];
if ($u5840Made) {
    @rmdir($u5840Folder);
}
check('4.0 BASE: a backup at the baseline with a 3.x data migration unfinished or missing, or the recheck of imported content running, is refused untouched with what to do; an older one keeps its own message; a finished one passes the check (and only then needs the database)', [
    ...array_slice($u5840Results, 0, 3),
    str_starts_with($u5840Results[3], 'untouched: This backup comes from an older Kaleta than 4.0 can restore.'),
    str_starts_with($u5840Results[4], 'other: '),
], [$u5840Unfinished, $u5840Unfinished, $u5840Unfinished, true, true]);

// the verdict of belowBaseline() is read once per request – a restore makes the next migrations read it again
$u5840Cache = new ReflectionProperty(Migration::class, 'belowBaseline');
$u5840Before = $u5840Cache->getValue();
$u5840Cache->setValue(null, ['ka_' => 'data', 'x_' => null]);
Migration::forgetBaseline();
$u5840After = $u5840Cache->getValue();
$u5840Cache->setValue(null, $u5840Before);
$u5840Backup = (string) file_get_contents(KALETA_SYSTEM . '/src/Core/Backup.php');
$u5840Ledger = new ReflectionMethod(Kaleta\Core\RestoreLedger::class, 'migrate');
$u5840LedgerCode = implode('', array_slice(file((string) $u5840Ledger->getFileName()) ?: [], $u5840Ledger->getStartLine() - 1, 4));
check('[source-pin] 4.0 BASE: forgetBaseline() empties the per-request verdicts; every restore forgets them when it ends, and RestoreLedger::migrate before it migrates', [
    $u5840After,
    str_contains($u5840Backup, "\$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');\n            Migration::forgetBaseline();"),
    str_contains($u5840LedgerCode, "{\n        Migration::forgetBaseline();"),
], [[], true, true]);

// an export from before 3.2 with booking services: Bookings is not switched on by itself – the result says how
$u5840Note = ['The export comes from Kaleta older than 3.2, where Bookings was always on. Its booking services were imported; to use them, switch Bookings on in Extensions.'];
check('4.0: an export older than 3.2 that brings booking services into a site with Bookings off gets a note of the result; nothing else does', [
    SiteImport::bookingsNote('3.1.4', true, false), SiteImport::bookingsNote('3.0.0', true, false),
    SiteImport::bookingsNote('3.1.4', true, true), SiteImport::bookingsNote('3.1.4', false, false),
    SiteImport::bookingsNote('3.2.0', true, false), SiteImport::bookingsNote('', true, false),
], [$u5840Note, $u5840Note, null, null, null, null]);
$u5840Cs = require KALETA_SYSTEM . '/jazyky/admin-cs.php';
$u5840De = require KALETA_SYSTEM . '/jazyky/admin-de.php';
$u5840Es = require KALETA_SYSTEM . '/jazyky/admin-es.php';
check('4.0 BASE: the refusal and the bookings note are translated (cs, de, es)', array_map(
    static fn (string $key): bool => isset($u5840Cs[$key], $u5840De[$key], $u5840Es[$key]),
    [substr($u5840Unfinished, strlen('untouched: ')), $u5840Note[0]]), [true, true]);
