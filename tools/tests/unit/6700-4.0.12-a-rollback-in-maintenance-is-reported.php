<?php

declare(strict_types=1);

use Kaleta\Core\InterruptedUpdate;
use Kaleta\Core\Language;
use Kaleta\Core\MaintenanceReport;

/* ---------- 4.0.12: a rollback the host killed is reported – the cron address runs the two reporting jobs while the maintenance mark holds ---------- */
// the real site (cron address, once per five minutes, wrong token, a plain lock, the site that opens, the dashboard): smoke 6110
check('4.0.12: isCronCall – the cron addresses with a token; no token, a token that is not text and other addresses are not', [
    MaintenanceReport::isCronCall('/ulohy', 'abc'), MaintenanceReport::isCronCall('/tasks', 'abc'), MaintenanceReport::isCronCall('/tasks/', 'abc'),
    MaintenanceReport::isCronCall('/ulohy', ''), MaintenanceReport::isCronCall('/ulohy', ['abc']), MaintenanceReport::isCronCall('/ulohy', null),
    MaintenanceReport::isCronCall('/', 'abc'), MaintenanceReport::isCronCall('/stav', 'abc'), MaintenanceReport::isCronCall('/ulohy/x', 'abc'), MaintenanceReport::isCronCall('/en/tasks', 'abc'),
], [true, true, true, false, false, false, false, false, false, false]);
check('4.0.12: due – the first report, after 270 s (a little early is fine), not after 269 s, and a stamp in the future', [
    MaintenanceReport::due(null, 1000), MaintenanceReport::due(1000, 1269), MaintenanceReport::due(1000, 1270), MaintenanceReport::due(2000, 1000),
], [true, false, true, true]);

$u6700Note = static fn (string $phase): array => ['from' => '4.0.11', 'to' => '4.0.12', 'phase' => $phase];
check('4.0.12: reportText – copying; a killed rollback with the old version back and the mark says the maintenance page; without the mark the copying text; the new version still on disk the FTP text', Language::runWith('en', static fn (): array => [
    InterruptedUpdate::reportText($u6700Note(InterruptedUpdate::FILES), '4.0.11', false),
    InterruptedUpdate::reportText($u6700Note(InterruptedUpdate::ROLLBACK), '4.0.11', true),
    InterruptedUpdate::reportText($u6700Note(InterruptedUpdate::ROLLBACK), '4.0.11', false),
    InterruptedUpdate::reportText($u6700Note(InterruptedUpdate::ROLLBACK), '4.0.12', true),
], 'admin-'), [
    'The update from version 4.0.11 to version 4.0.12 was cut off while copying files – run the update again in Settings → Backups and updates.',
    'The update from version 4.0.11 to version 4.0.12 was cut off while it was returning the site to version 4.0.11, so visitors see the maintenance page – run the update again in Settings → Backups and updates.',
    'The update from version 4.0.11 to version 4.0.12 was cut off while copying files – run the update again in Settings → Backups and updates.',
    'The update from version 4.0.11 to version 4.0.12 was cut off while it was returning the site to version 4.0.11 – upload the files of version 4.0.11 or of version 4.0.12 over FTP, then delete storage/udrzba.lock.',
]);
// Events::record keeps 255 characters of a message: with long version strings the new text still fits whole in every language
$u6700Long = ['from' => '10.10.10-beta.10', 'to' => '10.10.11-beta.10', 'phase' => InterruptedUpdate::ROLLBACK];
$u6700Lengths = [];
foreach ([...array_keys(Language::ADMIN_LANGUAGES), 'de-du'] as $u6700Code) {
    $u6700Text = Language::runWith($u6700Code, static fn (): string => InterruptedUpdate::reportText($u6700Long, '10.10.10-beta.10', true), 'admin-');
    $u6700Lengths[$u6700Code] = mb_strlen($u6700Text) <= 255 && str_contains($u6700Text, '10.10.11-beta.10') ? 'fits' : mb_strlen($u6700Text) . ': ' . $u6700Text;
}
check('4.0.12: … the maintenance text fits the 255 characters of an event in every administration language', $u6700Lengths, array_fill_keys([...array_keys(Language::ADMIN_LANGUAGES), 'de-du'], 'fits'));

// a mix of two releases is exactly this state: the cron path must not ask the scheduler for anything an older one lacks
check('4.0.12: Scheduler::run keeps its three parameters (no "report only" flag an older Scheduler.php would ignore)', (new ReflectionMethod(Kaleta\Core\Scheduler::class, 'run'))->getNumberOfParameters(), 3);
// files are copied alphabetically: Core/InterruptedUpdate.php lands before Core/MaintenanceReport.php. A site of its own in a
// temporary folder whose system/src/Core lacks that class (an update killed between the two files): remove() still works and
// deletes the stamp of the last report too (the path MaintenanceReport::STAMP names, by InterruptedUpdate's own literal)
$u6700Site = sys_get_temp_dir() . '/kaleta-u6700-' . bin2hex(random_bytes(4));
mkdir($u6700Site . '/system/src/Core', 0777, true);
mkdir($u6700Site . '/storage/cache', 0777, true);
foreach (['jazyky', 'compat', 'sql', 'views'] as $u6700Folder) {
    symlink(KALETA_SYSTEM . '/' . $u6700Folder, $u6700Site . '/system/' . $u6700Folder);
}
foreach (glob(KALETA_SYSTEM . '/src/*') ?: [] as $u6700Path) {
    if (basename($u6700Path) !== 'Core') {
        symlink($u6700Path, $u6700Site . '/system/src/' . basename($u6700Path));
    }
}
foreach (glob(KALETA_SYSTEM . '/src/Core/*') ?: [] as $u6700Path) {
    if (basename($u6700Path) !== 'MaintenanceReport.php') {
        symlink($u6700Path, $u6700Site . '/system/src/Core/' . basename($u6700Path));
    }
}
copy(KALETA_SYSTEM . '/bootstrap.php', $u6700Site . '/system/bootstrap.php');
file_put_contents($u6700Site . '/request.php', <<<'PHP'
    <?php
    require $argv[1] . '/system/bootstrap.php';
    foreach (['aktualizace.stav', 'soubory-neshoda.json', 'udrzba-hlaseni'] as $name) {
        touch(KALETA_ROOT . '/storage/cache/' . $name);
    }
    Kaleta\Core\InterruptedUpdate::remove();
    echo (class_exists(Kaleta\Core\MaintenanceReport::class) ? 'the class is there' : 'no MaintenanceReport.php') . '/' . implode(',', array_map('basename', glob(KALETA_ROOT . '/storage/cache/*') ?: []));
    PHP);
check('4.0.12: InterruptedUpdate::remove() without MaintenanceReport.php on disk works and deletes the note, the kept mismatch and the stamp of the last report',
    trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($u6700Site . '/request.php') . ' ' . escapeshellarg($u6700Site) . ' 2>&1')), 'no MaintenanceReport.php/');
check('4.0.12: … the stamp is the file MaintenanceReport::STAMP names', MaintenanceReport::STAMP, dirname(InterruptedUpdate::FILE) . '/udrzba-hlaseni');
foreach ([...glob($u6700Site . '/system/*') ?: [], ...glob($u6700Site . '/system/src/*') ?: []] as $u6700Path) {
    if (is_link($u6700Path)) {
        unlink($u6700Path); // the links to this checkout go first: the folder is deleted without following them
    }
}
Kaleta\Core\Updater::deleteFolder($u6700Site);
// that the cron path never boots the add-ons, runs no other job (tasks_last_run, ka_jobs) and no migration, and that a wrong
// token, a plain update lock and a visit get the maintenance page: smoke 6110
