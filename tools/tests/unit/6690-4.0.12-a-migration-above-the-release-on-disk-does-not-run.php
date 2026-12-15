<?php

declare(strict_types=1);

use Kaleta\Core\Migration;

/* ---------- 4.0.12: a migration above the KALETA_DB_VERSION of the release on disk does not run (a newer release's leftover) ---------- */
// an update A→C cut off after C's migrations were copied, then release B uploaded over FTP (which never deletes): B's code must
// not run C's files. The real site, the job that removes them and the database ahead of the files: smoke 6110
check('4.0.12: dbVersionIn takes the number line at the start of a line only – not a comment, not garbage', [
    Migration::dbVersionIn("<?php\nconst KALETA_VERSION = '4.0.12';\nconst KALETA_DB_VERSION = 148;\n"),
    Migration::dbVersionIn('garbage'),
    Migration::dbVersionIn("<?php\n// const KALETA_DB_VERSION = 9;\n"),
    Migration::dbVersionIn("<?php\n/** the number: KALETA_DB_VERSION = 9; */\nconst KALETA_DB_VERSION = 150;\n"),
], [148, null, null, 150]);

$u6690Files = [146 => 'a.sql', 148 => 'b.sql', 149 => 'c.sql', 150 => 'd.php'];
check('4.0.12: owned() keeps the files up to the number of the release', [
    array_keys(Migration::owned($u6690Files, 148)), array_keys(Migration::owned($u6690Files, 150)), array_keys(Migration::owned($u6690Files, 145)),
], [[146, 148], [146, 148, 149, 150], []]);

// a site of its own in a temporary folder: system/bootstrap.php a copy (it defines KALETA_SYSTEM), system/sql/migrace its own
// folder with the shipped migrations and two of a newer release, the rest linked to this checkout. A request of its own reads it
$u6690Site = sys_get_temp_dir() . '/kaleta-u6690-' . bin2hex(random_bytes(4));
mkdir($u6690Site . '/system/sql/migrace', 0777, true);
mkdir($u6690Site . '/storage/cache', 0777, true);
foreach (['src', 'jazyky', 'compat', 'views'] as $u6690Folder) {
    symlink(KALETA_SYSTEM . '/' . $u6690Folder, $u6690Site . '/system/' . $u6690Folder);
}
copy(KALETA_SYSTEM . '/bootstrap.php', $u6690Site . '/system/bootstrap.php');
foreach (glob(KALETA_SYSTEM . '/sql/migrace/*') ?: [] as $u6690File) {
    copy($u6690File, $u6690Site . '/system/sql/migrace/' . basename($u6690File));
}
file_put_contents($u6690Site . '/system/sql/migrace/9998-from-release-c.sql', "SELECT 1;\n");
file_put_contents($u6690Site . '/system/sql/migrace/9999-c-data.php', "<?php\nreturn static function (): void {};\n");
file_put_contents($u6690Site . '/request.php', <<<'PHP'
    <?php
    $site = $argv[1];
    require $site . '/system/bootstrap.php';
    use Kaleta\Core\Migration;
    $shipped = (string) file_get_contents($site . '/system/bootstrap.php');
    $disk = static fn (int $number): int|false => file_put_contents($site . '/system/bootstrap.php', preg_replace('/^const KALETA_DB_VERSION = \d+;/m', "const KALETA_DB_VERSION = $number;", $shipped, 1));
    $state = static fn (): string => Migration::latest() . '/' . max(array_keys(Migration::files()));
    $out = ['as shipped: ' . $state()];
    $disk(9999);
    $out[] = 'the newer release on disk: ' . $state();
    $disk(KALETA_DB_VERSION);
    $out[] = 'back to this one: ' . $state();
    unlink($site . '/system/bootstrap.php');
    $out[] = 'no bootstrap.php to read: ' . $state();
    echo implode("\n", $out);
    PHP);
$u6690Got = explode("\n", trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($u6690Site . '/request.php') . ' ' . escapeshellarg($u6690Site) . ' 2>&1')));
check('4.0.12: latest() stops at the KALETA_DB_VERSION the file on disk says, files() still lists everything', $u6690Got, [
    'as shipped: ' . KALETA_DB_VERSION . '/9999',
    'the newer release on disk: 9999/9999',
    'back to this one: ' . KALETA_DB_VERSION . '/9999',
    'no bootstrap.php to read: ' . KALETA_DB_VERSION . '/9999', // the compiled constant, as before 4.0.12
]);
foreach (['src', 'jazyky', 'compat', 'views'] as $u6690Folder) {
    unlink($u6690Site . '/system/' . $u6690Folder);
}
Kaleta\Core\Updater::deleteFolder($u6690Site);

// pending(): this checkout's bootstrap.php says KALETA_DB_VERSION, so a higher number asked for is clamped to it
$u6690Pending = static fn (int $db, ?int $latest = null): bool => Migration::pending(unit_settings(['db_version' => (string) $db, 'data_migrations' => implode(',', Migration::DATA)]), $latest);
check('4.0.12: pending() – up to date with a newer release\'s files on disk waits for nothing; one behind waits; the database ahead waits for nothing', [
    $u6690Pending(KALETA_DB_VERSION, 9999), $u6690Pending(KALETA_DB_VERSION), $u6690Pending(KALETA_DB_VERSION - 1), $u6690Pending(KALETA_DB_VERSION - 1, 9999), $u6690Pending(KALETA_DB_VERSION + 5, 9999),
], [false, false, true, true, false]);

// the files of an update are copied alphabetically: Admin/Kernel.php, Core/Health.php and Core/InterruptedUpdate.php land before
// Core/Migration.php, so no caller may need what only the new class has
$u6690Callers = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM, FilesystemIterator::SKIP_DOTS)) as $u6690File) {
    $u6690Path = str_replace('\\', '/', $u6690File->getPathname());
    if (str_ends_with($u6690Path, '.php') && !str_ends_with($u6690Path, '/src/Core/Migration.php') && preg_match('/Migration::(ceiling|owned|dbVersionIn)\(/', (string) file_get_contents($u6690Path)) === 1) {
        $u6690Callers[] = substr($u6690Path, strlen(KALETA_SYSTEM) + 1);
    }
}
check('4.0.12: [source-pin] no file outside Core/Migration.php calls ceiling(), owned() or dbVersionIn()', $u6690Callers, []);
check('4.0.12: apply, pending, latest and files keep their signatures', array_map(static function (string $name): string {
    $method = new ReflectionMethod(Migration::class, $name);

    return $name . '(' . implode(', ', array_map(static fn (ReflectionParameter $p): string => (string) $p->getType(), $method->getParameters())) . '): ' . $method->getReturnType();
}, ['apply', 'pending', 'latest', 'files']), ['apply(Kaleta\Core\Db, Kaleta\Core\Settings): array', 'pending(Kaleta\Core\Settings, ?int): bool', 'latest(): int', 'files(): array']);
// that both loops of apply() – the .sql one and the data migrations by name – skip a newer release's file: smoke 6110 (the
// administration and a visit of release B leave release C's migration alone)
