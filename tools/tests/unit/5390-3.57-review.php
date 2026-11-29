<?php

declare(strict_types=1);

use Kaleta\Core\Backup;
use Kaleta\Core\Images;
use Kaleta\Core\OffsiteRestore;
use Kaleta\Core\RemoteBackup;
use Kaleta\Core\RestoreLedger;
use Kaleta\Core\Signature;
use Kaleta\Core\Updater;

/* ---------- 3.57 review: what the restore from the off-site copy brings back, leaves behind and says ---------- */

// (1) only files the restored database uses come back; a file here still counts as here, a name the site does not take is skipped
[$u5390Pending, $u5390Present, $u5390Skipped, $u5390Unused] = OffsiteRestore::missingFiles([
    'media/2026/01/used.jpg' => 10, 'media/2026/01/used.jpg.webp' => 5, 'media/2026/01/gone.jpg' => 7, 'media/x.php' => 1,
    'private/storage/applications/2026/01/' . str_repeat('a', 32) . '.bin.enc' => 30, 'private/storage/applications/2026/01/' . str_repeat('b', 32) . '.bin.enc' => 30,
    'private/storage/requests/2026/01/' . str_repeat('c', 32) . '.bin.enc' => 3,
], fn (string $path): bool => $path === 'storage/requests/2026/01/' . str_repeat('c', 32) . '.bin',
    fn (string $target): bool => in_array($target, ['media/2026/01/used.jpg', 'media/2026/01/used.jpg.webp', 'storage/applications/2026/01/' . str_repeat('a', 32) . '.bin'], true));
check('3.57 review (1): only what the restored site uses comes back – the rest is counted as left out, a file here as here', [
    array_keys($u5390Pending), $u5390Present, $u5390Skipped, $u5390Unused,
], [['media/2026/01/used.jpg', 'media/2026/01/used.jpg.webp', 'private/storage/applications/2026/01/' . str_repeat('a', 32) . '.bin.enc'], 1, ['media/x.php'], 2]);
check('3.57 review (1): without a filter every missing file still counts (the tuple keeps its first three parts)', [
    count(OffsiteRestore::missingFiles(['media/a.jpg' => 1], fn (string $p): bool => false)[0]), OffsiteRestore::missingFiles(['media/a.jpg' => 1], fn (string $p): bool => false)[3],
], [1, 0]);
check('3.57 review (1): a medium counts as used with its WebP, AVIF and 1200 px siblings – the same list Images::delete removes', [
    Images::variants('media/2026/01/foto.jpg'), Images::variants(''), Images::variants('media/dokument'),
], [['media/2026/01/foto.jpg', 'media/2026/01/foto.jpg.webp', 'media/2026/01/foto.jpg.avif', 'media/2026/01/foto-1200.jpg', 'media/2026/01/foto-1200.jpg.webp', 'media/2026/01/foto-1200.jpg.avif'],
    [], ['media/dokument', 'media/dokument.webp', 'media/dokument.avif']]);

// the off-site copy's list of files deleted here: never brought back (it would cancel the deletion from the copy)
$u5390Made = !is_dir(Backup::FOLDER) && @mkdir(Backup::FOLDER, 0775, true);
$u5390Old = is_file(RemoteBackup::PRIVATE_MANIFEST) ? (string) file_get_contents(RemoteBackup::PRIVATE_MANIFEST) : null;
file_put_contents(RemoteBackup::PRIVATE_MANIFEST, (string) json_encode(['cil' => 'x', 'soubory' => [], 'smazano' => ['storage/applications/2026/01/erased.bin' => 1], 'nesmazano' => ['storage/oznameni/2026/refused.pdf' => 3]]));
$u5390Deleted = OffsiteRestore::deletedPrivate();
file_put_contents(RemoteBackup::PRIVATE_MANIFEST, '{"broken"');
$u5390Broken = OffsiteRestore::deletedPrivate();
$u5390Old !== null ? file_put_contents(RemoteBackup::PRIVATE_MANIFEST, $u5390Old) : @unlink(RemoteBackup::PRIVATE_MANIFEST);
check('3.57 review (1): a private file the copy lists as deleted here (gone, or its deletion refused) is never wanted; a damaged list names none', [
    array_keys($u5390Deleted), $u5390Broken,
], [['storage/applications/2026/01/erased.bin', 'storage/oznameni/2026/refused.pdf'], []]);

// (2) a download that died leaves its part files – swept after an hour like the uploads; the disk must have room for one
$u5390Parts = [Backup::FOLDER . '/.fetch-a1b2c3d4e5f6.part', Backup::FOLDER . '/.fetch-a1b2c3d4e5f6.part.plain', Backup::FOLDER . '/.fetch-0f0f0f0f0f0f.part'];
foreach ($u5390Parts as $i => $u5390Part) {
    file_put_contents($u5390Part, 'x');
    touch($u5390Part, $i < 2 ? time() - 7200 : time()); // the last one is still on its way
}
$u5390Swept = Backup::sweepLeftovers();
$u5390Left = array_map('is_file', $u5390Parts);
$u5390Kept = Backup::sweepLeftovers(0, false); // the restore's own sweep never touches a download in flight
$u5390KeptLeft = is_file($u5390Parts[2]);
array_map('unlink', array_filter($u5390Parts, 'is_file'));
if ($u5390Made) {
    @rmdir(Backup::FOLDER);
}
check('3.57 review (2): .fetch-*.part and .part.plain older than an hour are swept, a fresh one stays, the restore\'s sweep leaves them', [
    $u5390Swept >= 2, $u5390Left, $u5390KeptLeft,
], [true, [false, false, true], true]);
check('3.57 review (2): room for a download – the part file (a private one also its decrypted twin) and a tenth more; unknown space does not stop it', [
    OffsiteRestore::roomFor(100, false, 110), OffsiteRestore::roomFor(100, false, 109), OffsiteRestore::roomFor(100, true, 220), OffsiteRestore::roomFor(100, true, 219),
    OffsiteRestore::roomFor(100, true, false),
], [true, false, true, false, true]);

// (5) a name with an impossible time names no time – the list of copies never throws on it
check('3.57 review (5): madeAt() reads only a real date and time from a name', [
    RestoreLedger::madeAt('kaleta-20260101-256161-x.sql.enc'), RestoreLedger::madeAt('kaleta-20260101-240000-x.sql.enc'), RestoreLedger::madeAt('kaleta-20260101-235959-x.sql.enc'),
    RestoreLedger::madeAt('kaleta-20260230-120000-x.sql.enc'), OffsiteRestore::offsiteBackups(['kaleta-20260101-256161-x-sa1b2c3d4.sql.gz.enc' => 1], 'sa1b2c3d4')[0]['made'],
], [null, null, '2026-01-01 23:59:59', null, null]);

// (6) the off-site connection is carried only over a restore of a copy downloaded from it
check('3.57 review (6): the carried off-site settings are the connection only (not the copies\' status or the retention)', [
    RestoreLedger::OFFSITE_SETTINGS, array_intersect(RestoreLedger::OFFSITE_SETTINGS, RestoreLedger::CARRIED_SETTINGS), OffsiteRestore::fetched('kaleta-20990101-000000-nikdy-stazena.sql.gz.enc'),
], [['remote_backup', 'backup_host', 'backup_user', 'backup_password', 'backup_folder', 'backup_region', 'backup_test_url'], [], false]);

// (7) a listing that stops before the end says so
OffsiteRestore::$scanCut = false;
$u5390Root = [];
for ($i = 0; $i < OffsiteRestore::SCAN_LIMIT; $i++) {
    $u5390Root['f' . $i . '.jpg'] = ['file', 1];
}
$u5390Root['deeper'] = ['dir', 0];
$u5390Walked = count(OffsiteRestore::walkFolder('media', fn (string $dir): array => $dir === 'media' ? $u5390Root : ['x.jpg' => ['file', 1]]));
$u5390CutAtLimit = OffsiteRestore::$scanCut;
OffsiteRestore::$scanCut = false;
$u5390Deep = OffsiteRestore::walkFolder('media', fn (string $dir): array => ['d' => ['dir', 0], 'a.jpg' => ['file', 1]]);
$u5390CutDeep = OffsiteRestore::$scanCut;
OffsiteRestore::$scanCut = false;
OffsiteRestore::walkFolder('media', fn (string $dir): array => $dir === 'media' ? ['a' => ['dir', 0], 'b.jpg' => ['file', 1]] : ['c.jpg' => ['file', 1]]);
$u5390Whole = OffsiteRestore::$scanCut;
check('3.57 review (7): walkFolder marks a listing cut at SCAN_LIMIT or below the depth limit; a whole one is not marked', [
    $u5390Walked, $u5390CutAtLimit, count($u5390Deep), $u5390CutDeep, $u5390Whole,
], [OffsiteRestore::SCAN_LIMIT, true, 13, true, false]);
unset($u5390Root);

// (4) an extensions field this version cannot read is dropped, not refused; a v3 that does not hold over a readable one still refuses
if (function_exists('sodium_crypto_sign_seed_keypair')) {
    $u5390Pair = sodium_crypto_sign_seed_keypair(str_repeat("\x39", 32));
    $u5390Sk = sodium_crypto_sign_secretkey($u5390Pair);
    $u5390Pub = (string) tempnam(sys_get_temp_dir(), 'u5390');
    file_put_contents($u5390Pub, base64_encode(sodium_crypto_sign_publickey($u5390Pair)) . " provozni\n");
    $u5390Signed = Signature::signManifest(['verze' => '3.57.0', 'vydano' => '2026-11-30', 'url' => 'https://example.invalid/k.zip', 'sha256' => str_repeat('cd', 32), 'min_php' => '8.3',
        'bezpecnostni' => false, 'zmeny' => ['x'], 'kanal' => 'latest', 'rozsireni' => ['required' => ['pdo_mysql', 'no_such_ext_5390'], 'recommended' => []]], $u5390Sk);
    $u5390Verified = static function (array $m) use ($u5390Pub): string {
        try {
            $v = Updater::verified($m, $u5390Pub);

            return json_encode([$v['rozsireni'] ?? null, isset($v['podpis3'])]) ?: '';
        } catch (\RuntimeException) {
            return 'refused';
        }
    };
    $u5390Future = $u5390Signed;
    $u5390Future['rozsireni']['optional'] = ['intl']; // a key a later release may add
    $u5390OddName = $u5390Signed;
    $u5390OddName['rozsireni']['required'][] = 'Not-A-Name';
    $u5390Changed = $u5390Signed;
    $u5390Changed['rozsireni']['required'] = ['pdo_mysql'];
    check('3.57 review (4): verified() keeps a valid v3, drops a field it cannot read (key or name) with its v3, refuses a readable field v3 does not cover', [
        $u5390Verified($u5390Signed), $u5390Verified($u5390Future), $u5390Verified($u5390OddName), $u5390Verified($u5390Changed),
        $u5390Verified(['podpis3' => base64_encode(random_bytes(64))] + $u5390Signed),
    ], [json_encode([['required' => ['pdo_mysql', 'no_such_ext_5390'], 'recommended' => []], true]), json_encode([null, false]), json_encode([null, false]), 'refused', 'refused']);
    $u5390Old = array_diff_key(Signature::signManifest(['verze' => '3.8.0', 'vydano' => '2026-11-30', 'url' => 'https://example.invalid/k.zip', 'sha256' => str_repeat('cd', 32),
        'kanal' => 'latest', 'rozsireni' => ['required' => ['pdo_mysql'], 'recommended' => []]], $u5390Sk), ['podpis2' => 1]);
    check('3.57 review (4): a manifest read under v1 (no podpis2, before 3.9) ignores a v3 – v3 extends v2 – instead of refusing it', [
        $u5390Verified($u5390Old),
    ], [json_encode([null, false])]);
    @unlink($u5390Pub);
}
