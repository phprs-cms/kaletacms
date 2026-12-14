<?php

declare(strict_types=1);

use Kaleta\Core\InterruptedUpdate;

/* ---------- 4.0.10 (U2, U3): an interrupted update is judged by the version system/bootstrap.php says on disk, and a rollback clears PHP's file cache ---------- */
// the frozen file cache itself (opcache.validate_timestamps=0) for a visit and the administration of a real site: smoke 6110
check('4.0.10: versionIn takes the version line at the start of a line only – not a comment, not garbage', [
    InterruptedUpdate::versionIn("<?php\nconst KALETA_VERSION = '5.0.0';\nconst KALETA_DB_VERSION = 9998;\n"),
    InterruptedUpdate::versionIn('garbage'),
    InterruptedUpdate::versionIn("<?php\n// const KALETA_VERSION = '9.9.9';\n"),
    InterruptedUpdate::versionIn("<?php\n// the version: KALETA_VERSION = '9.9.9';\nconst KALETA_VERSION = '4.1.0';\n"),
], ['5.0.0', null, null, '4.1.0']);

$u6640Note = static fn (string $phase): array => ['from' => '4.0.10', 'to' => '4.0.11', 'phase' => $phase];
check('4.0.10: the decision – the old version on disk is unfinished in every phase, the new one only while it was going back, another version never', [
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::FILES), '4.0.10'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::DATABASE), '4.0.10'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::FILES), '4.0.11'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::DATABASE), '4.0.11'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::ROLLBACK), '4.0.11'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::RESTORE_FAILED), '4.0.11'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::ROLLBACK), '4.0.10'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::FILES), '4.0.12'),
    InterruptedUpdate::filesUnfinishedFor($u6640Note(InterruptedUpdate::ROLLBACK), '4.0.12'),
], [true, true, false, false, true, true, true, false, false]);

// the Kernels, RestoreLedger, Health and Updater call it with no argument: a kill between writing system/src/Admin/Kernel.php and
// system/src/Core/InterruptedUpdate.php must not leave a caller of a method or a parameter the old class lacks
check('4.0.10: filesUnfinished() keeps its shape – public, static, no parameter, a bool', (static function (): array {
    $method = new ReflectionMethod(InterruptedUpdate::class, 'filesUnfinished');

    return [$method->isPublic(), $method->isStatic(), $method->getNumberOfParameters(), (string) $method->getReturnType()];
})(), [true, true, 0, 'bool']);

// A site of its own in a temporary folder (system/src and the rest linked to this checkout, system/bootstrap.php a copy) and a
// request of its own that has compiled the copy – then the file on disk changes under it, as when a PHP file cache serves the
// release a visitor compiled earlier. With OPcache on the command line the request also sees whether a rollback asked PHP to
// throw its cached files away (the reset itself happens at the start of the next request, so "restart pending" is the trace).
$u6640Site = sys_get_temp_dir() . '/kaleta-u6640-' . bin2hex(random_bytes(4));
mkdir($u6640Site . '/system', 0777, true);
mkdir($u6640Site . '/storage/cache/aktualizace-0123abcd-puvodni', 0777, true);
foreach (['src', 'jazyky', 'compat', 'sql', 'views'] as $u6640Folder) {
    symlink(KALETA_SYSTEM . '/' . $u6640Folder, $u6640Site . '/system/' . $u6640Folder);
}
copy(KALETA_SYSTEM . '/bootstrap.php', $u6640Site . '/system/bootstrap.php');
$u6640Request = <<<'PHP'
    $site = $argv[1];
    require $site . '/system/bootstrap.php';
    use Kaleta\Core\InterruptedUpdate as I;
    $shipped = (string) file_get_contents($site . '/system/bootstrap.php');
    $disk = static fn (string $version): int|false => file_put_contents($site . '/system/bootstrap.php', preg_replace("/^const KALETA_VERSION = '[^']*';/m", "const KALETA_VERSION = '$version';", $shipped, 1));
    $note = static fn (string $from, string $to, string $phase = I::FILES): bool => I::write(['from' => $from, 'to' => $to, 'folder' => 'aktualizace-0123abcd-puvodni', 'time' => time(), 'phase' => $phase, 'created' => [], 'mark' => '']);
    $settings = (new ReflectionClass(Kaleta\Core\Settings::class))->newInstanceWithoutConstructor(); // unfinished() needs it only on the new version
    $state = static fn (): string => (I::filesUnfinished() ? 'unfinished' : 'complete') . '/' . (I::unfinished($settings) === null ? 'no note' : 'note');
    $out = [];
    $note(KALETA_VERSION, '99.0.0');
    $out[] = I::versionIn($shipped) === KALETA_VERSION ? 'the shipped line' : 'no version line';
    $out[] = 'same files: ' . $state();
    $disk('1.0.0'); $note('1.0.0', '99.0.0');
    $out[] = 'old release on disk, this request compiled another: ' . $state();
    $disk('99.0.0');
    $out[] = 'new release on disk: ' . (I::filesUnfinished() ? 'unfinished' : 'complete');
    $note('1.0.0', '99.0.0', I::ROLLBACK);
    $out[] = '… while going back: ' . (I::filesUnfinished() ? 'unfinished' : 'complete');
    $disk('5.5.5');
    $out[] = 'another release uploaded: ' . $state();
    unlink($site . '/system/bootstrap.php'); $note(KALETA_VERSION, '99.0.0');
    $out[] = 'no bootstrap.php to read: ' . (I::filesUnfinished() ? 'unfinished' : 'complete');
    I::remove();
    if (function_exists('opcache_get_status') && is_array($status = opcache_get_status(false)) && $status['opcache_enabled']) {
        $before = $status['restart_pending'] ? 'pending' : 'none';
        $rollBack = new ReflectionMethod(Kaleta\Core\Updater::class, 'rollBack');
        $rollBack->invoke(new Kaleta\Core\Updater($settings, $site), [], $site . '/storage/cache/aktualizace-0123abcd-puvodni', null, '99.0.0', '1.0.0');
        $out[] = 'rollback: ' . $before . '/' . (opcache_get_status(false)['restart_pending'] ? 'pending' : 'none');
    } else {
        $out[] = 'rollback: no OPcache';
    }
    echo implode("\n", $out);
    PHP;
file_put_contents($u6640Site . '/request.php', "<?php\n" . $u6640Request);
// OPcache switched on for the child whatever php.ini says (opcache.enable=0, a restricted API); a PHP without it, or one that
// still refuses, says "no OPcache" – the expectations follow what the child reports, not extension_loaded() of this process
$u6640Got = explode("\n", trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.restrict_api= '
    . escapeshellarg($u6640Site . '/request.php') . ' ' . escapeshellarg($u6640Site) . ' 2>&1')));
$u6640RolledBack = end($u6640Got) !== 'rollback: no OPcache';
$u6640OpCache = $u6640RolledBack ? 'rollback: none/pending' : 'rollback: no OPcache';
check('4.0.10: a request whose compiled KALETA_VERSION is not the file on disk judges the interrupted update by the file', $u6640Got, [
    'the shipped line',
    'same files: unfinished/note',
    'old release on disk, this request compiled another: unfinished/note',
    'new release on disk: complete',
    '… while going back: unfinished',
    'another release uploaded: complete/no note',
    'no bootstrap.php to read: unfinished',
    $u6640OpCache,
]);
check('4.0.10: … the rollback left the maintenance mark and removed the originals it put back (nothing else in the folder)', [
    is_file($u6640Site . '/storage/udrzba.lock'), is_dir($u6640Site . '/storage/cache/aktualizace-0123abcd-puvodni'),
], [$u6640RolledBack, !$u6640RolledBack]);
foreach (['src', 'jazyky', 'compat', 'sql', 'views'] as $u6640Folder) {
    unlink($u6640Site . '/system/' . $u6640Folder);
}
Kaleta\Core\Updater::deleteFolder($u6640Site);
