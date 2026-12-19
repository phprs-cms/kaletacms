<?php

declare(strict_types=1);

/* ---------- 4.1.2 N178: a download over PHP's FTP extension stops at its limit, whatever size the server states ---------- */
use Kaleta\Core\RemoteBackup as R6780Backup;

if (function_exists('ftp_connect')) {
    $r6780Dir = sys_get_temp_dir() . '/kaleta-r6780-' . bin2hex(random_bytes(4));
    mkdir($r6780Dir);
    $r6780Probe = stream_socket_server('tcp://127.0.0.1:0');
    $r6780Port = (int) substr((string) strrchr((string) stream_socket_get_name($r6780Probe, false), ':'), 1);
    fclose($r6780Probe);
    $r6780Server = proc_open([PHP_BINARY, KALETA_ROOT . '/tools/fake-ftp.php', (string) $r6780Port, $r6780Dir . '/log'],
        [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $r6780Pipes);
    // every file over its own connection with a time limit of 2 s: [the result, the bytes left on the disk (null = no file)]
    $r6780Get = function (string $name, int $limit) use ($r6780Port, $r6780Dir): array {
        for ($i = 0; $i < 50 && ($connection = @ftp_connect('127.0.0.1', $r6780Port, 2)) === false; $i++) {
            usleep(100000);
        }
        if ($connection === false || !ftp_login($connection, 'user', 'password')) {
            return ['no connection', null];
        }
        ftp_pasv($connection, true);
        $local = $r6780Dir . '/' . $name;
        $result = R6780Backup::ftpDownload($connection, $name, $local, $limit);
        clearstatcache();

        return [$result, is_file($local) ? filesize($local) : null];
    };
    check('4.1.2 N178: a file within the limit comes whole; one past it, one that is not there and one whose data stop coming leave nothing', [
        $r6780Get('small.bin', 5000), $r6780Get('small.bin', 4999), $r6780Get('none.bin', 5000), $r6780Get('stalled.bin', 5000)],
        [['done', 5000], ['stopped', null], ['failed', null], ['stopped', null]]);
    $r6780Endless = $r6780Get('endless.bin', 100000);
    for ($r6780I = 0; $r6780I < 50 && !str_contains((string) @file_get_contents($r6780Dir . '/log'), 'endless.bin'); $r6780I++) {
        usleep(100000); // the server writes its log after the client is gone
    }
    $r6780Sent = preg_match('/^endless\.bin (\d+)$/m', (string) @file_get_contents($r6780Dir . '/log'), $r6780M) === 1 ? (int) $r6780M[1] : -1;
    check('4.1.2 N178: an endless file whose stated size is small is cut off midway – the server could not send its 64 MB – and the partial file goes',
        [$r6780Endless, $r6780Sent > 0 && $r6780Sent < 32 * 1024 * 1024], [['stopped', null], true]);
    proc_terminate($r6780Server);
    proc_close($r6780Server);
    exec('rm -rf ' . escapeshellarg($r6780Dir));
}
