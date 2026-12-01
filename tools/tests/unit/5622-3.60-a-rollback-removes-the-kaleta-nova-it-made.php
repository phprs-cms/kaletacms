<?php
/**
 * 3.60: Core\Updater::install places the new .htaccess next to a site's custom one as .htaccess.kaleta-nova (N118) – until 3.59
 * that copy was not on the rollback's list, so an update that rolled back left the newer version's file behind, and one that
 * merged the rules deleted a waiting older copy for good. Now both go through the set-aside folder like every other file: a
 * rollback removes the copy this update made and puts back one that waited there before.
 */

declare(strict_types=1);

use Kaleta\Core\Settings;
use Kaleta\Core\Updater;

$u5622Run = static function (?string $before, string $site, string $package): array {
    $root = sys_get_temp_dir() . '/kaleta-5622-' . bin2hex(random_bytes(4));
    $work = $root . '-work';
    $aside = $root . '-aside';
    mkdir($root, 0775, true);
    mkdir($work, 0775, true);
    file_put_contents($root . '/.htaccess', $site);
    if ($before !== null) {
        file_put_contents($root . '/.htaccess.kaleta-nova', $before);
    }
    file_put_contents($work . '/.htaccess', $package);
    $s = (new ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
    $updater = new Updater($s, $root);
    $written = [];
    $kept = (new ReflectionMethod(Updater::class, 'htaccessKept'))->invokeArgs($updater, [$work . '/.htaccess', $aside, &$written]);
    $during = is_file($root . '/.htaccess.kaleta-nova') ? (string) file_get_contents($root . '/.htaccess.kaleta-nova') : null;
    $failed = (new ReflectionMethod(Updater::class, 'restore'))->invoke($updater, $written, $aside);
    $after = is_file($root . '/.htaccess.kaleta-nova') ? (string) file_get_contents($root . '/.htaccess.kaleta-nova') : null;
    foreach ([$root . '/.htaccess', $root . '/.htaccess.kaleta-nova', $work . '/.htaccess', $aside . '/.htaccess.kaleta-nova'] as $file) {
        @unlink($file);
    }
    foreach ([$root, $work, $aside] as $dir) {
        @rmdir($dir);
    }

    return [$kept, $written, $during, $failed, $after];
};

// a custom edit inside Kaleta's rules: the new rules wait next to it (no Kaleta block to merge into)
$u5622Block = static fn (string $body): string => "# BEGIN Kaleta\n" . $body . '# END Kaleta sha256:' . substr(hash('sha256', $body), 0, 16) . "\n";
$u5622Custom = "RewriteEngine On\nRewriteRule ^own/ - [F,L]\n";
$u5622New = $u5622Block("RewriteEngine On\nRewriteRule ^ index.php [L]\n");
check('3.60: a rollback removes the .htaccess.kaleta-nova the update placed next to a custom .htaccess', $u5622Run(null, $u5622Custom, $u5622New),
    [true, ['.htaccess.kaleta-nova'], $u5622New, [], null]);
check('3.60: a rollback puts back a .htaccess.kaleta-nova that waited there before the update', $u5622Run("# older copy\n", $u5622Custom, $u5622New),
    [true, ['.htaccess.kaleta-nova'], $u5622New, [], "# older copy\n"]);

// own rules outside an unchanged Kaleta block: merged, the waiting older copy is removed – and comes back with a rollback
$u5622Old = $u5622Block("RewriteEngine On\n");
check('3.60: rules merged into .htaccess remove a waiting .htaccess.kaleta-nova, and a rollback puts it back', $u5622Run("# older copy\n", "RewriteRule ^own/ - [F,L]\n" . $u5622Old, $u5622New),
    [false, ['.htaccess.kaleta-nova'], null, [], "# older copy\n"]);
check('3.60: rules merged into .htaccess with no waiting copy put nothing on the rollback\'s list', $u5622Run(null, "RewriteRule ^own/ - [F,L]\n" . $u5622Old, $u5622New),
    [false, [], null, [], null]);
