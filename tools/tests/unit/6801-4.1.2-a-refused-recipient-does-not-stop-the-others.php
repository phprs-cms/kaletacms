<?php

declare(strict_types=1);

/* ---------- 4.1.2: one address refused for good does not stop the message to the others; a temporary refusal keeps the whole message (tools/fake-smtp.php) ---------- */
use Kaleta\Core\Mail as T6801Mail;
use Kaleta\Core\Settings as T6801Settings;

$t6801Dir = sys_get_temp_dir() . '/kaleta-t6801-' . bin2hex(random_bytes(4));
$t6801Probe = stream_socket_server('tcp://127.0.0.1:0');
$t6801Port = $t6801Probe === false ? 0 : (int) substr((string) strrchr((string) stream_socket_get_name($t6801Probe, false), ':'), 1);
if ($t6801Probe !== false) {
    fclose($t6801Probe);
}
$t6801Sink = proc_open([PHP_BINARY, KALETA_ROOT . '/tools/fake-smtp.php', (string) $t6801Port, $t6801Dir], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $t6801Pipes);
for ($t6801I = 0; $t6801I < 50 && ($t6801Up = @stream_socket_client('tcp://127.0.0.1:' . $t6801Port, $t6801No, $t6801Err, 0.2)) === false; $t6801I++) {
    usleep(100000);
}
if (isset($t6801Up) && $t6801Up !== false) {
    fclose($t6801Up);
}
$t6801Settings = new T6801Settings(new Kaleta\Core\Db('invalid-t6801:', '', ''));
(new ReflectionProperty(T6801Settings::class, 'values'))->setValue($t6801Settings, ['mail_mode' => 'smtp', 'smtp_host' => '127.0.0.1', 'smtp_port' => (string) $t6801Port,
    'smtp_encryption' => 'zadne', 'smtp_user' => '', 'mail_from' => 'web@example.com', 'site_name' => 'T6801', 'smtp_last_ok' => date('Y-m-d H:i:s') . '|127.0.0.1']);
(new ReflectionProperty(T6801Settings::class, 'lazyRead'))->setValue($t6801Settings, array_fill_keys((new ReflectionMethod(T6801Settings::class, 'keysWith'))->invoke(null, 'lazy'), true));
// [delivered?, the envelope of the message that arrived, the reply of the server in the error]
$t6801Try = function (string $to, array $headers = []) use ($t6801Settings, $t6801Dir): array {
    $before = glob($t6801Dir . '/*.eml') ?: [];
    $ok = T6801Mail::deliverNow($t6801Settings, $to, 'T6801', 'Text.', '', $headers);
    $new = array_values(array_diff(glob($t6801Dir . '/*.eml') ?: [], $before));

    return [$ok, $new === [] ? '' : trim(substr((string) strtok((string) file_get_contents($new[0]), "\n"), 11)), preg_match('/\d{3} \d\.\d\.\d/', T6801Mail::$error, $m) === 1 ? $m[0] : ''];
};
check('4.1.2: an address refused with 550 is left out and the others get the message – also when it comes first or is a hidden copy', [
    $t6801Try('info@t6801.example, odmitnout@t6801.example, jana@t6801.example'), $t6801Try('odmitnout@t6801.example, info@t6801.example'), $t6801Try('info@t6801.example', ['Bcc' => 'odmitnout@t6801.example'])],
    [[true, 'info@t6801.example, jana@t6801.example', ''], [true, 'info@t6801.example', ''], [true, 'info@t6801.example', '']]);
check('4.1.2: a temporary refusal (451) keeps the whole message for the next attempt, also next to a 550; all refused is a failure', [
    $t6801Try('info@t6801.example, docasne@t6801.example'), $t6801Try('info@t6801.example, odmitnout@t6801.example, docasne@t6801.example'), $t6801Try('odmitnout@t6801.example, blokovano@t6801.example')],
    [[false, '', '451 4.7.0'], [false, '', '451 4.7.0'], [false, '', '550 5.1.1']]);
T6801Mail::close();
if (is_resource($t6801Sink)) {
    proc_terminate($t6801Sink);
    proc_close($t6801Sink);
}
array_map('unlink', glob($t6801Dir . '/*') ?: []);
@rmdir($t6801Dir);
