<?php

declare(strict_types=1);

/* ---------- 3.56: docs/server.json carries KALETA_VERSION; tools/release.php refuses a release whose server.json or plugin.json lags ---------- */

// the MCP registry entry (the plugin manifest is compared in 1330)
$v5260Server = json_decode((string) file_get_contents(KALETA_ROOT . '/docs/server.json'), true);
check('3.56: docs/server.json is valid JSON and says the version of this release', [is_array($v5260Server), $v5260Server['version'] ?? null], [true, KALETA_VERSION]);

// the refusal, run on a copy that holds only what release.php reads before the signing key: three versions, one changed at a time
$v5260Root = sys_get_temp_dir() . '/kaleta-5260-' . bin2hex(random_bytes(4));
foreach (['tools', 'system/src/Core', 'docs', 'integrations/claude-plugin/.claude-plugin'] as $v5260Dir) {
    mkdir($v5260Root . '/' . $v5260Dir, 0777, true);
}
copy(KALETA_ROOT . '/tools/release.php', $v5260Root . '/tools/release.php');
foreach (['Updater.php', 'Signature.php'] as $v5260File) {
    copy(KALETA_ROOT . '/system/src/Core/' . $v5260File, $v5260Root . '/system/src/Core/' . $v5260File);
}
file_put_contents($v5260Root . '/system/bootstrap.php', "<?php\nconst KALETA_VERSION = '3.99.1';\nconst KALETA_MIN_PHP = '8.3';\n");
file_put_contents($v5260Root . '/system/aktualizace.pub', '');
$v5260Run = static function (string $server, string $plugin) use ($v5260Root): string {
    file_put_contents($v5260Root . '/docs/server.json', json_encode(['name' => 'com.kaletacms/kaleta', 'version' => $server]));
    file_put_contents($v5260Root . '/integrations/claude-plugin/.claude-plugin/plugin.json', json_encode(['name' => 'kaleta', 'version' => $plugin]));
    $command = 'env -u KALETA_KLIC ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($v5260Root . '/tools/release.php') . ' 3.99.1 --url=https://example.invalid/kaleta-3.99.1.zip 2>&1';

    return (string) shell_exec($command);
};
$v5260Lagging = $v5260Run('3.99.0', '3.99.1');
$v5260PluginLagging = $v5260Run('3.99.1', '3.99.0');
$v5260Right = $v5260Run('3.99.1', '3.99.1');
check('3.56: release.php refuses a lagging server.json, then a lagging plugin.json, and with all three equal goes on to the signing key (nothing built)', [
    str_contains($v5260Lagging, 'docs/server.json says version "3.99.0", not 3.99.1'),
    str_contains($v5260PluginLagging, 'plugin.json says version "3.99.0", not 3.99.1'),
    str_contains($v5260Right, 'says version'), str_contains($v5260Right, 'vydavatel.key'), is_dir($v5260Root . '/dist')],
    [true, true, false, true, false]);
// 3.56 review: --package (a Stable promotion, a re-sign of an older patch) signs a published package from a working tree that
// is at a later version by then – server.json and plugin.json are not compared, the version comes from inside the ZIP
$v5260Zip = $v5260Root . '/kaleta-3.99.1.zip';
$v5260Archive = new ZipArchive();
$v5260Archive->open($v5260Zip, ZipArchive::CREATE);
$v5260Archive->addFromString('system/bootstrap.php', "<?php\nconst KALETA_VERSION = '3.99.1';\nconst KALETA_MIN_PHP = '8.3';\n");
$v5260Archive->addFromString('system/src/Core/Updater.php', "<?php\nconst STABLE_FILE = 'aktualizace-stable.json';\n");
$v5260Archive->close();
file_put_contents($v5260Root . '/system/bootstrap.php', "<?php\nconst KALETA_VERSION = '3.100.0';\nconst KALETA_MIN_PHP = '8.3';\n");
$v5260Package = static function (string $version) use ($v5260Root, $v5260Zip): string {
    file_put_contents($v5260Root . '/docs/server.json', json_encode(['name' => 'com.kaletacms/kaleta', 'version' => '3.100.0']));
    file_put_contents($v5260Root . '/integrations/claude-plugin/.claude-plugin/plugin.json', json_encode(['name' => 'kaleta', 'version' => '3.100.0']));

    return (string) shell_exec('env -u KALETA_KLIC ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($v5260Root . '/tools/release.php') . ' ' . $version
        . ' --channel=stable --package=' . escapeshellarg($v5260Zip) . ' --url=https://example.invalid/kaleta-' . $version . '.zip 2>&1');
};
$v5260Promotion = $v5260Package('3.99.1');
$v5260WrongPackage = $v5260Package('3.99.2');
check('3.56 review: with --package the working tree\'s server.json and plugin.json (at a later version) are not compared; the package\'s own version still is', [
    str_contains($v5260Promotion, 'says version'), str_contains($v5260Promotion, 'vydavatel.key'), str_contains($v5260WrongPackage, 'is not version 3.99.2')],
    [false, true, true]);
exec('rm -rf ' . escapeshellarg($v5260Root));
