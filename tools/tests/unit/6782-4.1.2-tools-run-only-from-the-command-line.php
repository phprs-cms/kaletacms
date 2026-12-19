<?php

declare(strict_types=1);

/* ---------- 4.1.2 I53: a tool that signs in or asks the network ends at once when a web server runs it ---------- */
$i6782Probe = stream_socket_server('tcp://127.0.0.1:0');
$i6782Port = (int) substr((string) strrchr((string) stream_socket_get_name($i6782Probe, false), ':'), 1);
fclose($i6782Probe);
$i6782Server = proc_open([PHP_BINARY, '-n', '-S', '127.0.0.1:' . $i6782Port, '-t', KALETA_ROOT . '/tools'],
    [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $i6782Pipes);
$i6782Ask = function (string $file) use ($i6782Port): string|false {
    for ($i = 0; $i < 50 && ($up = @stream_socket_client('tcp://127.0.0.1:' . $i6782Port, $no, $error, 0.2)) === false; $i++) {
        usleep(100000);
    }
    if ($up !== false) {
        fclose($up);
    }

    return file_get_contents('http://127.0.0.1:' . $i6782Port . '/' . $file, false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]));
};
check('4.1.2 I53: mcp-record.php and check-channel.php answer a web request with one line and do nothing', [$i6782Ask('mcp-record.php'), $i6782Ask('check-channel.php')],
    ['Command line only.', 'Command line only.']);
proc_terminate($i6782Server);
proc_close($i6782Server);
