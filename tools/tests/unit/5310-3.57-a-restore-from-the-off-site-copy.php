<?php

declare(strict_types=1);

use Kaleta\Core\OffsiteRestore;

/* ---------- 3.57 A: restore from the off-site copy – what is listed, downloaded and brought back (the pure parts) ---------- */

$u5310Mark = 'sa1b2c3d4';
$u5310Copies = OffsiteRestore::offsiteBackups([
    'kaleta-20261101-030000-auto-1a2b3c4d-sa1b2c3d4.sql.gz.enc' => 1200,
    'kaleta-20261120-030000-auto-5e6f7a8b-s99999999.sql.gz.enc' => 3400,
    'kaleta-20250101-030000-rucni-00000000.sql.gz.enc' => 10,
    'kaleta-20261121-030000-auto-1a2b3c4d-sa1b2c3d4.sql.gz' => 99, // unencrypted (before 3.28): not offered
    'media/kaleta-20261121-030000-x-sa1b2c3d4.sql.gz.enc' => 5, 'notes.txt' => 1, '../kaleta-x.sql.enc' => 1,
], $u5310Mark);
check('3.57 A: the off-site database copies – encrypted Kaleta names only, newest first, this site\'s and other sites\' told apart', [
    array_column($u5310Copies, 'name'), array_column($u5310Copies, 'own'), array_column($u5310Copies, 'mark'), $u5310Copies[0]['made'], $u5310Copies[0]['size'],
], [['kaleta-20261120-030000-auto-5e6f7a8b-s99999999.sql.gz.enc', 'kaleta-20261101-030000-auto-1a2b3c4d-sa1b2c3d4.sql.gz.enc', 'kaleta-20250101-030000-rucni-00000000.sql.gz.enc'],
    [false, true, false], ['s99999999', 'sa1b2c3d4', ''], '2026-11-20 03:00:00', 3400]);
check('3.57 A: a copy is downloaded only under a name Backup::path accepts', [
    OffsiteRestore::backupName('kaleta-20261120-030000-auto-5e6f7a8b-s99999999.sql.gz.enc'), OffsiteRestore::backupName('kaleta-x.sql.enc'),
    OffsiteRestore::backupName('kaleta-x.sql.gz'), OffsiteRestore::backupName('../kaleta-x.sql.gz.enc'), OffsiteRestore::backupName('kaleta-X.sql.gz.enc'), OffsiteRestore::backupName("kaleta-x.sql.gz.enc\n"),
], [true, true, false, false, false, false]);
check('3.57 A: where a file of the copy lands – media only as a type the site takes, private only in a private folder; nothing else', [
    OffsiteRestore::localTarget('media/2026/09/foto.jpg'), OffsiteRestore::localTarget('media/2026/09/foto.jpg.webp'), OffsiteRestore::localTarget('media/shell.php'),
    OffsiteRestore::localTarget('media/foto.JPG'), OffsiteRestore::localTarget('media/.htaccess'), OffsiteRestore::localTarget('media/../config.php'),
    OffsiteRestore::localTarget('private/storage/applications/12/cv.pdf.enc'), OffsiteRestore::localTarget('private/storage/applications/12/cv.pdf'),
    OffsiteRestore::localTarget('private/storage/log/x.enc'), OffsiteRestore::localTarget('private/storage/applications/../../config.php.enc'),
    OffsiteRestore::localTarget('private/storage/oznameni/.hidden.enc'), OffsiteRestore::localTarget('private/storage/prilohy/a.pdf.part.enc'),
    OffsiteRestore::localTarget('kaleta-x.sql.gz.enc'), OffsiteRestore::localTarget('system/bootstrap.php'),
], ['media/2026/09/foto.jpg', 'media/2026/09/foto.jpg.webp', null, null, null, null, 'storage/applications/12/cv.pdf', null, null, null, null, null, null, null]);
[$u5310Pending, $u5310Present, $u5310Skipped] = OffsiteRestore::missingFiles([
    'media/b.png' => 20, 'media/a.jpg' => 10, 'media/x.php' => 1, 'private/storage/internal-files/n.pdf.enc' => 30,
    'private/storage/requests/here.txt.enc' => 4, 'media/huge.mp4' => OffsiteRestore::DOWNLOAD_LIMIT + 1,
], fn (string $path): bool => in_array($path, ['media/b.png', 'storage/requests/here.txt'], true));
check('3.57 A: what is missing – a file that is here counts and stays, a name the site does not take or a file past the limit is skipped', [
    $u5310Pending, $u5310Present, $u5310Skipped,
], [['media/a.jpg' => 10, 'private/storage/internal-files/n.pdf.enc' => 30], 2, ['media/huge.mp4', 'media/x.php']]);

// the listings: S3 ListObjectsV2 and FTP MLSD, a folder walked through a stand-in reader
$u5310Xml = '<ListBucketResult><Contents><Key>site/media/2026/a&amp;b.jpg</Key><Size>12</Size></Contents><Contents><Key>site/media/</Key><Size>0</Size></Contents>'
    . '<Contents><Key>other/media/x.jpg</Key><Size>3</Size></Contents><Contents><Key>site/media/../x.jpg</Key><Size>3</Size></Contents><Contents><Key>site/kaleta-1.sql.gz.enc</Key><Size>99</Size></Contents></ListBucketResult>';
check('3.57 A: an S3 listing gives the keys below the folder with their sizes – never a folder marker, another prefix or ".."', OffsiteRestore::parseS3Keys($u5310Xml, 'site/'),
    ['media/2026/a&b.jpg' => 12, 'kaleta-1.sql.gz.enc' => 99]);
check('3.57 A: an MLSD listing gives files and folders with their sizes – never the folder itself, the one above or a name with "/"', OffsiteRestore::parseMlsd(
    "type=cdir;modify=20261120;  .\r\ntype=pdir;modify=20261120; ..\r\ntype=file;size=1200;modify=20261120; kaleta-1.sql.gz.enc\r\nType=Dir;modify=20261120; media\r\ntype=file;size=5; a b.txt\r\nbroken\r\n"),
    ['kaleta-1.sql.gz.enc' => ['file', 1200], 'media' => ['dir', 0], 'a b.txt' => ['file', 5]]);
$u5310Tree = ['' => ['kaleta-1.sql.gz.enc' => ['file', 9], 'notes.txt' => ['file', 1], 'media' => ['dir', 0]], 'media' => ['2026' => ['dir', 0], 'top.png' => ['file', 2], '.hidden' => ['file', 1]],
    'media/2026' => ['a.jpg' => ['file', 3]]];
$u5310Read = fn (string $dir): array => $u5310Tree[$dir] ?? [];
check('3.57 A: walking a folder – recursive below media/, only the database copies at the top, hidden names left out', [
    OffsiteRestore::walkFolder('media', $u5310Read), OffsiteRestore::walkFolder('', $u5310Read),
], [['media/top.png' => 2, 'media/2026/a.jpg' => 3], ['kaleta-1.sql.gz.enc' => 9]]);
check('3.57 A: a path the copy may use – relative, no "..", "." or empty segment, no backslash, control character or hidden name', array_map(OffsiteRestore::remotePath(...),
    ['media/a.jpg', 'private/storage/x/y.enc', '', '/media/a.jpg', 'media//a.jpg', 'media/../a', 'media/./a', 'media/.a', "media/a\x00.jpg", 'media\\a.jpg', 'media/', str_repeat('a', 513)]),
    [true, true, false, false, false, false, false, false, false, false, false, false]);
check('3.57 A: a download is bounded – the size, a stalled transfer, the connection', [
    OffsiteRestore::downloadOptions(1000)[CURLOPT_MAXFILESIZE_LARGE], OffsiteRestore::downloadOptions(1000)[CURLOPT_LOW_SPEED_TIME], OffsiteRestore::downloadOptions(1000)[CURLOPT_CONNECTTIMEOUT],
    (OffsiteRestore::downloadOptions(1000)[CURLOPT_XFERINFOFUNCTION])(null, 0, 1001), (OffsiteRestore::downloadOptions(1000)[CURLOPT_XFERINFOFUNCTION])(null, 0, 999),
], [1000, 60, 30, 1, 0]);
check('3.57 A: the next batch continues a run without the proof (it only brings back what is missing); listing, downloading and starting need it', [
    Kaleta\Admin\FreshProof::required('settings', true, 'remote_files_next'), Kaleta\Admin\FreshProof::required('settings', true, 'remote_files'),
    Kaleta\Admin\FreshProof::required('settings', true, 'remote_fetch'), Kaleta\Admin\FreshProof::required('settings', true, 'remote_list'),
    Kaleta\Core\Demo::blocksAdmin('settings', 'remote_fetch', 'backups', true), Kaleta\Core\Demo::blocksAdmin('settings', 'remote_files', 'backups', true),
], [false, true, true, true, true, true]);
check('3.57 A: bringing back files is a known event', isset(Kaleta\Core\Events::TYPES['backup.files_restored']), true);
