<?php
/**
 * A tiny FTP server for the tests (4.1.2, N178): php tools/fake-ftp.php <port> <log file> [<PEM file: certificate and key>]
 * One client at a time, passive mode, download only; with a PEM file also AUTH TLS. The files it knows:
 *  - small.bin    5000 bytes; its SIZE is true,
 *  - endless.bin  says SIZE 10 and then sends data for as long as the client reads (at most 64 MB),
 *  - stalled.bin  sends 1000 bytes of 5000, then nothing.
 * After every transfer the log gets a line "<name> <bytes sent>".
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Command line only.');
}
$port = (int) ($argv[1] ?? 0);
$log = (string) ($argv[2] ?? '');
$context = stream_context_create(isset($argv[3]) ? ['ssl' => ['local_cert' => $argv[3], 'verify_peer' => false, 'allow_self_signed' => true]] : []);
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    fwrite(STDERR, "The port $port is taken: $error\n");
    exit(1);
}
while (($client = @stream_socket_accept($server, 60)) !== false) {
    $data = null; // the listening socket of PASV
    $private = false; // PROT P: the data connection is encrypted too
    $say = fn (string $line) => @fwrite($client, $line . "\r\n");
    $say('220 fake');
    while (($line = fgets($client)) !== false) {
        [$command, $name] = explode(' ', trim($line), 2) + [1 => ''];
        switch (strtoupper($command)) {
            case 'AUTH':
                $say('234 go');
                stream_set_blocking($client, true);
                stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
                break;
            case 'PROT':
                $private = $name === 'P';
                $say('200 ok');
                break;
            case 'USER':
                $say('331 password');
                break;
            case 'PASS':
                $say('230 in');
                break;
            case 'SIZE':
                $say(['small.bin' => '213 5000', 'endless.bin' => '213 10', 'stalled.bin' => '213 5000'][$name] ?? '550 no such file');
                break;
            case 'PASV':
                $data = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
                $at = (int) substr((string) strrchr((string) stream_socket_get_name($data, false), ':'), 1);
                $say('227 Entering Passive Mode (127,0,0,1,' . intdiv($at, 256) . ',' . $at % 256 . ')');
                break;
            case 'RETR':
                if (!in_array($name, ['small.bin', 'endless.bin', 'stalled.bin'], true) || $data === null) {
                    $say('550 no such file');
                    break;
                }
                $say('150 here it comes');
                $out = stream_socket_accept($data, 10);
                if ($private) {
                    stream_socket_enable_crypto($out, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
                }
                stream_set_timeout($out, 5);
                $sent = 0;
                $total = ['small.bin' => 5000, 'stalled.bin' => 1000, 'endless.bin' => 64 * 1024 * 1024][$name];
                while ($sent < $total) {
                    $written = @fwrite($out, str_repeat('x', min(8192, $total - $sent)));
                    if ($written === false || $written === 0) {
                        break; // the client closed the connection
                    }
                    $sent += $written;
                }
                if ($name === 'stalled.bin') {
                    stream_set_timeout($out, 20);
                    fread($out, 1); // nothing more until the client gives up
                }
                fclose($out);
                file_put_contents($log, $name . ' ' . $sent . "\n", FILE_APPEND);
                $say('226 done');
                break;
            case 'QUIT':
                $say('221 bye');
                break 2;
            default:
                $say('200 ok');
        }
    }
    fclose($client);
}
