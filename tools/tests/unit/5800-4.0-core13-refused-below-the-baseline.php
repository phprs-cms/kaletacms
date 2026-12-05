<?php

declare(strict_types=1);

use Kaleta\Core\Backup;
use Kaleta\Core\Migration;

/* ---------- 4.0 (CORE-13, BASE): the code refuses a database below the baseline; schema.sql is the baseline ---------- */

// what a fully updated 3.61 site has stored – and every way it can fall short
$u5800Done = implode(',', Migration::BASELINE_DATA);
$u5800Ready = ['db_version' => (string) Migration::BASELINE, 'data_migrations' => $u5800Done, 'data_migrations_unfinished' => '', 'imported_recheck' => ''];
check('4.0 CORE-13: a database at the baseline with every 3.x data migration done and nothing running may run – also with 4.x migrations past it, an old finished recheck or a running 4.x migration', [
    Migration::baselineProblem($u5800Ready),
    Migration::baselineProblem(['db_version' => '147', 'data_migrations' => $u5800Done . ',0146-something'] + $u5800Ready),
    Migration::baselineProblem(['imported_recheck' => '{"after":null,"checked":12,"changed":1,"done":true}'] + $u5800Ready),
    Migration::baselineProblem(['data_migrations_unfinished' => '0146-something'] + $u5800Ready),
], [null, null, null, null]);
check('4.0 CORE-13: refused – a database below the baseline (or with no version at all, or only the key of 1.4), a 3.x data migration missing or unfinished, the 3.x check of imported content still running', [
    Migration::baselineProblem(['db_version' => '144'] + $u5800Ready),
    Migration::baselineProblem(['db_version' => ''] + $u5800Ready),
    Migration::baselineProblem(['verze_db' => '145', 'data_migrations' => $u5800Done]),
    Migration::baselineProblem(['data_migrations' => str_replace(',0120-applications-move', '', $u5800Done)] + $u5800Ready),
    Migration::baselineProblem(['data_migrations_unfinished' => '0134-seal-private-files'] + $u5800Ready),
    Migration::baselineProblem(['data_migrations_unfinished' => 'something-unnamed'] + $u5800Ready),
    Migration::baselineProblem(['imported_recheck' => '{"after":["web:x","clanek","9"],"checked":100,"changed":0,"done":false}'] + $u5800Ready),
], ['database', 'database', 'database', 'data', 'data', 'data', 'recheck']);

// BASE: the folder starts after the baseline; a new installation records the 3.x data migrations as done
$u5800Installer = (string) file_get_contents(KALETA_SYSTEM . '/src/Install/Installer.php');
check('4.0 BASE: the baseline is the final 3.x database version, the folder holds no migration at or below it, the latest is never below it, the 3.x data migrations are not run again', [
    Migration::BASELINE, array_filter(array_keys(Migration::files()), static fn (int $n): bool => $n <= Migration::BASELINE),
    Migration::latest() >= Migration::BASELINE, KALETA_DB_VERSION === Migration::latest(), array_intersect(Migration::DATA, Migration::BASELINE_DATA),
    count(Migration::BASELINE_DATA), Migration::baselineProblem(['db_version' => (string) Migration::latest(), 'data_migrations' => implode(',', [...Migration::BASELINE_DATA, ...Migration::DATA])]),
], [145, [], true, true, [], 13, null]);
check('[source-pin] 4.0 BASE: both installation paths record the 3.x data migrations with the 4.x ones (schema.sql holds what they did)',
    substr_count($u5800Installer, "'data_migrations' => implode(',', [...Migration::BASELINE_DATA, ...Migration::DATA])"), 2);

// the restore refuses a backup older than the baseline before it touches the database
check('4.0 BASE: Backup::databaseVersion reads db_version from the settings rows of a backup, nothing from any other statement', [
    Backup::databaseVersion("INSERT INTO `ka_nastaveni` VALUES\n('site_name','Trh'),\n('db_version','145'),\n('x','y');", 'ka_'),
    Backup::databaseVersion("INSERT INTO `ka_nastaveni` VALUES\n('db_version','132');", 'ka_'),
    Backup::databaseVersion("INSERT INTO `ka_nastaveni` VALUES\n('site_name','Trh');", 'ka_'),
    Backup::databaseVersion("INSERT INTO `ka_novinky` VALUES\n(1,'db_version','200');", 'ka_'),
    Backup::databaseVersion("INSERT INTO `ka_nastaveni` VALUES\n('db_version','145');", 'x_'),
], [145, 132, null, null, null]);
$u5800Folder = KALETA_ROOT . '/storage/zalohy';
$u5800Made = is_dir($u5800Folder) ? false : mkdir($u5800Folder, 0775, true);
$u5800File = 'kaleta-unit5800-' . bin2hex(random_bytes(4)) . '.sql';
$u5800Backup = static function (string $version) use ($u5800Folder, $u5800File): ?string {
    file_put_contents($u5800Folder . '/' . $u5800File, "-- Kaleta 3.40.0 - database backup 2026-01-01T10:00:00+01:00\nSET NAMES utf8mb4;\n\n"
        . "DROP TABLE IF EXISTS `ka_nastaveni`;\nCREATE TABLE `ka_nastaveni` (promenna VARCHAR(100));\nINSERT INTO `ka_nastaveni` VALUES\n('db_version','{$version}');\n");
    try {
        Backup::restore(new Kaleta\Core\Db('mysql:host=127.0.0.1;dbname=none', '', ''), $u5800File); // refused before a connection is needed
    } catch (RuntimeException $e) {
        return $e->getCode() . ' ' . $e->getMessage();
    } finally {
        @unlink($u5800Folder . '/' . $u5800File);
    }

    return null;
};
$u5800Old = $u5800Backup('132');
if ($u5800Made) {
    @rmdir($u5800Folder);
}
check('4.0 BASE: a backup older than the baseline is refused untouched, with what to do', [
    str_starts_with((string) $u5800Old, Backup::UNTOUCHED . ' '), str_contains((string) $u5800Old, 'Restore it in Kaleta 3.61, then update to 4.0.')], [true, true]);

// the floor is applied where 4.0 code runs: the site, the administration, MCP, the after-response work, and Migration::apply itself
$u5800Front = (string) file_get_contents(KALETA_SYSTEM . '/src/Front/Kernel.php');
$u5800Apply = (new ReflectionMethod(Migration::class, 'apply'));
$u5800ApplyCode = implode('', array_slice(file((string) $u5800Apply->getFileName()) ?: [], $u5800Apply->getStartLine() - 1, 12));
check('[source-pin] 4.0 CORE-13: the site shows the maintenance page (200 for the update\'s own check), MCP gets a JSON-RPC error, the administration one page, nothing runs after the response, apply() migrates nothing', [
    str_contains($u5800Front, "if (\\Kaleta\\Core\\Migration::belowBaseline(\$app->db()) !== null) {"), str_contains($u5800Front, 'return $this->routeMaintenance();'),
    str_contains($u5800Front, "'error' => ['code' => -32000, 'message' => \$text]"),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Kernel.php'), "if (Migration::belowBaseline(\$app->db()) !== null) {\n            return \$this->belowBaseline();"),
    str_contains((string) file_get_contents(KALETA_ROOT . '/index.php'), 'if (Kaleta\Core\Migration::belowBaseline($app->db()) === null) {'),
    str_contains((string) file_get_contents(KALETA_ROOT . '/admin.php'), '$belowBaseline = Kaleta\Core\Migration::belowBaseline($app->db()) !== null;'),
    str_contains($u5800ApplyCode, 'if (self::belowBaseline($db) !== null) {'),
], [true, true, true, true, true, true, true]);
$u5800Cs = require KALETA_SYSTEM . '/jazyky/admin-cs.php';
$u5800De = require KALETA_SYSTEM . '/jazyky/admin-de.php';
$u5800Es = require KALETA_SYSTEM . '/jazyky/admin-es.php';
check('4.0 CORE-13: the page of the administration and the refused restore are translated (cs, de, es)', array_map(
    static fn (string $key): bool => isset($u5800Cs[$key], $u5800De[$key], $u5800Es[$key]),
    ['Kaleta 4.0 cannot run on this database yet. Install the newest Kaleta 3.x first, let it finish updating the database, then 4.0.',
        'This backup comes from an older Kaleta than 4.0 can restore. Restore it in Kaleta 3.61, then update to 4.0. Nothing was restored.']), [true, true]);
