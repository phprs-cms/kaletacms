<?php

declare(strict_types=1);

/* ---------- 4.1.2 I57: backups, their temporary files and the off-site manifests are never readable by the other accounts of the server ---------- */
use Kaleta\Core\Backup as I6784Backup;
use Kaleta\Core\BackupEncryption as I6784Encryption;
use Kaleta\Core\RemoteBackup as I6784Remote;

$i6784Dir = sys_get_temp_dir() . '/kaleta-i6784-' . bin2hex(random_bytes(4));
mkdir($i6784Dir);
$i6784Umask = umask(0); // a server that closes nothing by itself
$i6784Mode = function (string $file) use ($i6784Dir): string {
    clearstatcache();

    return sprintf('%04o', fileperms($i6784Dir . '/' . $file) & 0777);
};
$i6784Write = function (string $name) use ($i6784Dir): void { // everything that lands in storage/zalohy, under a name of its own
    I6784Backup::closedFile($i6784Dir . '/' . $name . '.sql');
    file_put_contents($i6784Dir . '/' . $name . '.sql', 'the dump ' . $name);
    I6784Encryption::encryptFile($i6784Dir . '/' . $name . '.sql', $i6784Dir . '/' . $name . '.enc', str_repeat('k', 32));
    I6784Encryption::decryptFile($i6784Dir . '/' . $name . '.enc', $i6784Dir . '/' . $name . '.plain', str_repeat('k', 32));
    (new ReflectionMethod(I6784Remote::class, 'saveManifest'))->invoke(null, $i6784Dir . '/' . $name . '.json', ['cil' => $name]);
};
$i6784Names = fn (string $name): array => array_map(fn (string $end): string => $i6784Mode($name . $end), ['.sql', '.enc', '.plain', '.json']);

chmod($i6784Dir, 0755);
clearstatcache();
$i6784Write('own');
$i6784Own = $i6784Names('own');
chmod($i6784Dir, 0775);
clearstatcache();
$i6784Write('group');
file_put_contents($i6784Dir . '/old.json', '{"cil":"old"}'); // a manifest of an older release, open to everyone
chmod($i6784Dir . '/old.json', 0644);
(new ReflectionMethod(I6784Remote::class, 'saveManifest'))->invoke(null, $i6784Dir . '/old.json', ['cil' => 'new']);
$i6784Posix = function_exists('posix_geteuid'); // without it Kaleta cannot tell whose the folder is
check('4.1.2 I57: in a folder only its owner may write the files are the owner\'s alone; where a second user of the group works with the backups too, the group reads them – the others never', [
    $i6784Own, $i6784Names('group'), filegroup($i6784Dir . '/group.sql') === filegroup($i6784Dir)],
    [array_fill(0, 4, $i6784Posix ? '0600' : '0640'), array_fill(0, 4, '0640'), true]);
check('4.1.2 I57: the content is what it was, a manifest open until now is closed by its next write and no temporary file stays', [
    file_get_contents($i6784Dir . '/own.plain'), file_get_contents($i6784Dir . '/old.json'), $i6784Mode('old.json'), count(scandir($i6784Dir)), umask()],
    ['the dump own', '{"cil":"new"}', '0640', 11, 0]);
umask($i6784Umask);
exec('rm -rf ' . escapeshellarg($i6784Dir));
