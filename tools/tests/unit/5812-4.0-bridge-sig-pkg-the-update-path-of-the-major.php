<?php

declare(strict_types=1);

/* ---------- 4.0 BRIDGE, SIG, PKG: no English-table bridge, manifest v2 required, a major's package walks only from the final 3.x ---------- */

use Kaleta\Core\Updater;

// BRIDGE: the placeholders and Db::tableName name today's table, with or without an English alias; nothing asks the database
// which names its tables have any more (no marker file, no retry on a missing table)
$b5812Db = new Kaleta\Core\Db('mysql:host=127.0.0.1;dbname=none', '', '', 'w_');
check('4.0 BRIDGE: Db::sql() and Db::tableName() give today\'s table for both names; the bridge members are gone', [
    $b5812Db->sql('SELECT * FROM {news} n JOIN {novinky} m ON 1 = 1 JOIN {ext_shop_orders}'), $b5812Db->tableName('pages'), $b5812Db->tableName('stranky'),
    property_exists(Kaleta\Core\Db::class, 'english'), method_exists(Kaleta\Core\Db::class, 'detectTableNames'), method_exists(Kaleta\Core\Db::class, 'englishTables'),
    method_exists(Kaleta\Core\Backup::class, 'alignTableNames'), method_exists(Kaleta\Core\Backup::class, 'twin'), method_exists(Kaleta\Core\Names::class, 'renamed'),
    (new ReflectionMethod(Kaleta\Core\Migration::class, 'statements'))->getNumberOfParameters()],
    ['SELECT * FROM `w_novinky` n JOIN `w_novinky` m ON 1 = 1 JOIN `w_ext_shop_orders`', 'w_stranky', 'w_stranky', false, false, false, false, false, false, 2]);
check('4.0 BRIDGE: the event type of the old restore warning stays known for older rows (MCP output only grows)',
    isset(Kaleta\Core\Events::TYPES['backup.tables_both_names']), true);

// PKG: the legacy walk of a major release starts at the final release of the previous major (it stays in the walk – the 3.61
// request that installs 4.0 loads the classes 4.0 deleted); a 3.x release still walks every tag; a tag that is no version is skipped
$p5812Tags = ['v4.0.0-beta.2', 'v4.0.0-beta.1', 'vnext', 'v3.61.0', 'v3.60.2', 'v2.0.1', 'v1.0.0'];
check('4.0 PKG: Updater::legacyTags – a 4.x package walks its own line and the final 3.x tag, a 3.x package every tag, 5.x stops at the last 4.x', [
    Updater::legacyTags(array_slice($p5812Tags, 2), '4.0.0-beta.1'), Updater::legacyTags(array_slice($p5812Tags, 1), '4.0.0-beta.2'),
    Updater::legacyTags($p5812Tags, '4.0.0'), Updater::legacyTags(['v3.61.0', 'v3.60.0'], '3.61.1'),
    Updater::legacyTags(['v4.2.0', 'v4.1.0', 'v3.61.0'], '5.0.0'), Updater::legacyTags([], '4.0.0')],
    [['v3.61.0'], ['v4.0.0-beta.1', 'v3.61.0'], ['v4.0.0-beta.2', 'v4.0.0-beta.1', 'v3.61.0'], ['v3.61.0', 'v3.60.0'], ['v4.2.0'], []]);
check('4.0 PKG: a major needs --major for X.0.0 and its pre-releases (4.0.0-beta.1 does not end in .0.0), and lands in aktualizace-4.json', [
    array_map(Updater::startsMajor(...), ['4.0.0', '4.0.0-beta.1', '4.0.0-rc.2', '4.0.1', '4.1.0', '3.61.0', '4.0.0x', '0.0.0']),
    Updater::manifestFile(Updater::majorOf('4.0.0-beta.1')), Updater::manifestFile(Updater::majorOf('4.0.0-beta.1'), 'stable'), Updater::majorOf(KALETA_VERSION)],
    [[true, true, true, false, false, false, false, false], 'aktualizace-4.json', 'aktualizace-4-stable.json', 4]);
$p5812Release = (string) file_get_contents(KALETA_ROOT . '/tools/release.php');
check('4.0 PKG: release.php walks the tags through Updater::legacyTags, without class-aliases.php, and asks Updater::startsMajor for --major', [
    str_contains($p5812Release, 'Kaleta\Core\Updater::legacyTags('), str_contains($p5812Release, 'class-aliases'), str_contains($p5812Release, 'Kaleta\Core\Updater::startsMajor($version)'),
    (new ReflectionClass(Updater::class))->hasConstant('REMOVED_FILES')],
    [true, false, true, false]);
// the refusal itself, run on a copy that holds what release.php reads before the signing key (as unit 5260 does)
$p5812Root = sys_get_temp_dir() . '/kaleta-5812-' . bin2hex(random_bytes(4));
foreach (['tools', 'system/src/Core', 'docs', 'integrations/claude-plugin/.claude-plugin'] as $p5812Dir) {
    mkdir($p5812Root . '/' . $p5812Dir, 0777, true);
}
copy(KALETA_ROOT . '/tools/release.php', $p5812Root . '/tools/release.php');
foreach (['Updater.php', 'Signature.php'] as $p5812File) {
    copy(KALETA_ROOT . '/system/src/Core/' . $p5812File, $p5812Root . '/system/src/Core/' . $p5812File);
}
file_put_contents($p5812Root . '/system/bootstrap.php', "<?php\nconst KALETA_VERSION = '4.0.0-beta.1';\nconst KALETA_MIN_PHP = '8.3';\n");
file_put_contents($p5812Root . '/system/aktualizace.pub', '');
file_put_contents($p5812Root . '/docs/server.json', json_encode(['version' => '4.0.0-beta.1']));
file_put_contents($p5812Root . '/integrations/claude-plugin/.claude-plugin/plugin.json', json_encode(['version' => '4.0.0-beta.1']));
$p5812Run = static fn (string $flags): string => (string) shell_exec('env -u KALETA_KLIC ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($p5812Root . '/tools/release.php')
    . ' 4.0.0-beta.1 --url=https://example.invalid/kaleta-4.0.0-beta.1.zip ' . $flags . ' 2>&1');
$p5812Without = $p5812Run('');
$p5812With = $p5812Run('--major');
check('4.0 PKG: release.php stops 4.0.0-beta.1 without --major (aktualizace-4.json named) and with --major goes on to the signing key (nothing built)', [
    str_contains($p5812Without, 'starts a new major line'), str_contains($p5812Without, 'aktualizace-4.json'),
    str_contains($p5812With, 'starts a new major line'), str_contains($p5812With, 'is not a new major version'), str_contains($p5812With, 'vydavatel.key'), is_dir($p5812Root . '/dist')],
    [true, true, false, false, true, false]);
exec('rm -rf ' . escapeshellarg($p5812Root));

// SIG: release.php keeps writing the v1 signature – every release from 3.15 on (4.x too) checks it at installation
check('4.0 SIG: the manifest release.php writes keeps "podpis" (v1) next to podpis2', str_contains($p5812Release, "'podpis' => '', // filled in by signManifest"), true);
