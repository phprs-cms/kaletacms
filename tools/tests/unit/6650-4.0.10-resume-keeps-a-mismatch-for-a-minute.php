<?php

declare(strict_types=1);

/* ---------- 4.0.10: resume() on the administration path keeps "the files do not match" for a minute, never a "match" ---------- */
// A site of its own in a temporary folder (system/src and the rest linked to this checkout, system/bootstrap.php a copy that
// says the new release) with its own publisher key, so the signed list of files can be made to match or not. A request of its
// own: KALETA_ROOT and KALETA_SYSTEM are the temporary site there. The smoke 6110 runs the same on a real site.
if (function_exists('sodium_crypto_sign_keypair')) {
    $u6650Site = sys_get_temp_dir() . '/kaleta-u6650-' . bin2hex(random_bytes(4));
    mkdir($u6650Site . '/system', 0777, true);
    mkdir($u6650Site . '/storage/cache', 0777, true);
    foreach (['src', 'jazyky', 'compat', 'sql', 'views'] as $u6650Folder) {
        symlink(KALETA_SYSTEM . '/' . $u6650Folder, $u6650Site . '/system/' . $u6650Folder);
    }
    file_put_contents($u6650Site . '/system/bootstrap.php', preg_replace("/^const KALETA_VERSION = '[^']*';/m", "const KALETA_VERSION = '99.0.0';", (string) file_get_contents(KALETA_SYSTEM . '/bootstrap.php'), 1));
    $u6650Pair = sodium_crypto_sign_keypair();
    file_put_contents($u6650Site . '/system/aktualizace.pub', base64_encode(sodium_crypto_sign_publickey($u6650Pair)) . " test\n");
    file_put_contents($u6650Site . '/secret.key', base64_encode(sodium_crypto_sign_secretkey($u6650Pair)));
    $u6650Request = <<<'PHP'
        $site = $argv[1];
        require $site . '/system/bootstrap.php';
        use Kaleta\Core\InterruptedUpdate as I;
        $secret = base64_decode((string) file_get_contents($site . '/secret.key'));
        $list = $site . '/system/soubory.json';
        // the signed list: system/bootstrap.php as it is (a match) or with another hash (a mix) – the same size either way
        $base = time(); // fixed times: a second that ticks during the request must not change the key
        $catalog = static function (bool $match, int $age) use ($site, $secret, $list, $base): void {
            $files = ['system/bootstrap.php' => $match ? hash_file('sha256', $site . '/system/bootstrap.php') : str_repeat('0', 64)];
            $signature = base64_encode(sodium_crypto_sign_detached(Kaleta\Core\Integrity::stringToSign('99.0.0', $files), $secret));
            file_put_contents($list, json_encode(['verze' => '99.0.0', 'soubory' => $files, 'podpis' => $signature], JSON_UNESCAPED_SLASHES));
            touch($list, $age === 0 ? time() : $base - $age);
            touch($site . '/system/bootstrap.php', $base - 30);
            clearstatcache();
        };
        $note = static fn (): bool => I::write(['from' => '1.0.0', 'to' => '99.0.0', 'folder' => 'aktualizace-0123abcd-puvodni', 'time' => time(), 'phase' => I::ROLLBACK, 'created' => [], 'mark' => '']);
        $step = static fn (): string => (I::resume() ? 'resumed' : 'waits') . '/' . (is_file(I::MISMATCH) ? 'kept' : 'nothing kept') . '/' . (I::read()['phase'] ?? 'no note');
        $job = new ReflectionMethod(I::class, 'resumable');
        $out = [];
        $note(); $catalog(false, 20);
        $out[] = 'a mix: ' . $step();
        $catalog(true, 20); // the files match now, but the list has the same size and time: the kept "no" holds
        $out[] = 'complete, same key: ' . $step() . ' – the job: ' . ($job->invoke(null, I::read()) ? 'resumable' : 'not resumable');
        touch($list, $base - 10); clearstatcache(); // another time of the list (an upload): compared again, a "yes" is not kept
        $out[] = 'the list written again: ' . $step();
        $note(); $catalog(false, 20); $step(); $catalog(true, 20);
        file_put_contents(I::MISMATCH, json_encode(['time' => time() - I::MISMATCH_SECONDS] + json_decode((string) file_get_contents(I::MISMATCH), true)));
        $out[] = 'a minute later: ' . $step();
        $note(); $catalog(false, 0); // written this very second: a second write in it would keep the key, so nothing is kept
        $out[] = 'a list written just now: ' . $step();
        I::remove();
        $out[] = 'the note removed: ' . (is_file(I::MISMATCH) ? 'kept' : 'nothing kept');
        echo implode("\n", $out);
        PHP;
    file_put_contents($u6650Site . '/request.php', "<?php\n" . $u6650Request);
    check('4.0.10: resume() keeps a mismatch of the core files for a minute under their size and time, never a match; the job compares each time', explode("\n", trim((string) shell_exec(
        escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($u6650Site . '/request.php') . ' ' . escapeshellarg($u6650Site) . ' 2>&1'))), [
        'a mix: waits/kept/rollback',
        'complete, same key: waits/kept/rollback – the job: resumable',
        'the list written again: resumed/nothing kept/database',
        'a minute later: resumed/nothing kept/database',
        'a list written just now: waits/nothing kept/rollback',
        'the note removed: nothing kept',
    ]);
    foreach (['src', 'jazyky', 'compat', 'sql', 'views'] as $u6650Folder) {
        unlink($u6650Site . '/system/' . $u6650Folder);
    }
    Kaleta\Core\Updater::deleteFolder($u6650Site);
}
check('4.0.10: the kept mismatch is not one of the names the daily clean-up of an update removes (aktualizace-*)', str_starts_with(basename(Kaleta\Core\InterruptedUpdate::MISMATCH), 'aktualizace'), false);
