<?php

declare(strict_types=1);

use Kaleta\Core\PhpExtensions;
use Kaleta\Core\Signature;
use Kaleta\Core\Updater;

/* ---------- 3.57 B: the PHP extensions a release needs – one list, a signed manifest field, an updater that waits ---------- */

// one source: the bootstrap's lists, each extension labelled in the installer (required) and in System status (both)
check('3.57 B: the installed version needs pdo_mysql, mbstring, sodium and dom (3.59); gd, fileinfo, curl, zip, exif and intl are recommended; no name twice', [
    PhpExtensions::required(), PhpExtensions::recommended(), array_intersect(PhpExtensions::required(), PhpExtensions::recommended()),
    PhpExtensions::names(PhpExtensions::required()) !== null && PhpExtensions::names(PhpExtensions::recommended()) !== null,
], [['pdo_mysql', 'mbstring', 'sodium', 'dom'], ['gd', 'fileinfo', 'curl', 'zip', 'exif', 'intl'], [], true]);
check('3.57 B: every required extension has its installer label, every listed one its System status purpose', [
    array_values(array_diff(PhpExtensions::required(), array_keys(Kaleta\Install\Installer::extensionLabels()))),
    array_values(array_diff([...PhpExtensions::required(), ...PhpExtensions::recommended()], array_keys(Kaleta\Core\Health::extensionPurposes()))),
], [[], []]);
check('3.57 B: the bootstrap states the lists the way release.php reads them from a package', [
    PhpExtensions::packageRequired((string) file_get_contents(KALETA_SYSTEM . '/bootstrap.php')),
    PhpExtensions::packageList((string) file_get_contents(KALETA_SYSTEM . '/bootstrap.php'), 'KALETA_RECOMMENDED_EXTENSIONS'),
    PhpExtensions::packageRequired("<?php\nconst KALETA_VERSION = '3.56.0';\n"), PhpExtensions::packageRequired("<?php\nconst KALETA_REQUIRED_EXTENSIONS = [];\n"),
], [PhpExtensions::required(), PhpExtensions::recommended(), null, []]);
check('3.57 B: missing() asks the server (or a stand-in); sodium and fileinfo as Kaleta uses them', [
    PhpExtensions::missing(['pdo_mysql', 'gd', 'intl'], fn (string $e): bool => $e !== 'gd'), PhpExtensions::missing([], fn (string $e): bool => false),
    PhpExtensions::loaded('sodium') === Kaleta\Core\Vault::hasSodium(), PhpExtensions::loaded('fileinfo') === class_exists(\finfo::class), PhpExtensions::loaded('no_such_extension_57'),
], [['gd'], [], true, true, false]);
check('3.57 B: a manifest states its extensions only as lists of extension names; anything else states none', [
    PhpExtensions::fromManifest(['rozsireni' => ['required' => ['pdo_mysql', 'zip'], 'recommended' => ['intl']]]),
    PhpExtensions::fromManifest([]), PhpExtensions::fromManifest(['rozsireni' => 'zip']), PhpExtensions::fromManifest(['rozsireni' => ['required' => ['Zip;x']]]),
    PhpExtensions::fromManifest(['rozsireni' => ['required' => ['a' => 'zip']]])['required'], PhpExtensions::names(['ok_1', '1bad']),
], [['required' => ['pdo_mysql', 'zip'], 'recommended' => ['intl']], ['required' => [], 'recommended' => []], ['required' => [], 'recommended' => []],
    ['required' => [], 'recommended' => []], [], null]);

// signature v3: v2 stays byte-identical (sites before 3.57 verify as before), v3 covers the extensions
$u5300Fixed = ['verze' => '3.57.0', 'vydano' => '2026-11-30', 'url' => 'https://example.invalid/kaleta-3.57.0.zip', 'sha256' => str_repeat('ab', 32), 'min_php' => '8.3', 'bezpecnostni' => false, 'zmeny' => ['x'], 'kanal' => 'latest'];
$u5300Ext = ['required' => ['pdo_mysql', 'mbstring', 'sodium'], 'recommended' => ['gd']];
check('3.57 B: the v2 message ignores the extensions; the v3 message adds them after the v2 fields, under its own header; malformed lists sign nothing', [
    Signature::manifestMessage($u5300Fixed) === Signature::manifestMessage($u5300Fixed + ['rozsireni' => $u5300Ext]),
    str_starts_with((string) Signature::manifestMessageV3($u5300Fixed + ['rozsireni' => $u5300Ext]), "kaleta-manifest-v3\nverze=6:3.57.0\n"),
    str_ends_with((string) Signature::manifestMessageV3($u5300Fixed + ['rozsireni' => $u5300Ext]), "rozsireni=49:required=pdo_mysql,mbstring,sodium;recommended=gd\n"),
    Signature::manifestMessageV3($u5300Fixed), Signature::manifestMessageV3($u5300Fixed + ['rozsireni' => ['required' => ['a,b']]]),
    Signature::manifestMessageV3($u5300Fixed + ['rozsireni' => ['required' => [], 'other' => []]]),
], [true, true, true, null, null, null]);
if (function_exists('sodium_crypto_sign_seed_keypair')) {
    $u5300Pair = sodium_crypto_sign_seed_keypair(str_repeat("\x57", 32));
    $u5300Sk = sodium_crypto_sign_secretkey($u5300Pair);
    $u5300Pub = (string) tempnam(sys_get_temp_dir(), 'u5300');
    file_put_contents($u5300Pub, base64_encode(sodium_crypto_sign_publickey($u5300Pair)) . " provozni\n");
    $u5300Signed = Signature::signManifest($u5300Fixed + ['rozsireni' => $u5300Ext], $u5300Sk);
    $u5300Plain = Signature::signManifest($u5300Fixed, $u5300Sk);
    check('3.57 B: a release with extensions carries podpis3 next to an unchanged podpis2; one without carries none', [
        Signature::manifestValid($u5300Signed, $u5300Pub), Signature::manifestValidV3($u5300Signed, $u5300Pub), $u5300Signed['podpis2'] === $u5300Plain['podpis2'],
        isset($u5300Plain['podpis3']), Signature::manifestValidV3(['rozsireni' => ['required' => ['zip'], 'recommended' => ['gd']]] + $u5300Signed, $u5300Pub),
    ], [true, true, true, false, false]);
    $u5300Verified = static function (array $m) use ($u5300Pub): string {
        try {
            return json_encode(Updater::verified($m, $u5300Pub)['rozsireni'] ?? null) ?: '';
        } catch (\RuntimeException) {
            return 'refused';
        }
    };
    check('3.57 B: verified() keeps the extensions under a valid v3, drops them without it, refuses a v3 that does not match', [
        $u5300Verified($u5300Signed), $u5300Verified(array_diff_key($u5300Signed, ['podpis3' => 1])),
        $u5300Verified(['rozsireni' => ['required' => ['zip'], 'recommended' => []]] + $u5300Signed), $u5300Verified($u5300Plain),
    ], [json_encode($u5300Ext), 'null', 'refused', 'null']);
    @unlink($u5300Pub);
}

// the choice: a release that needs a missing required extension is not offered – the site says which one, as with PHP
$u5300Manifest = $u5300Fixed + ['rozsireni' => $u5300Ext];
$u5300NoSodium = fn (string $e): bool => $e !== 'sodium';
$u5300Choice = Updater::choose($u5300Manifest, 'latest', '3.56.0', '8.4.0', false, $u5300NoSodium);
check('3.57 B: choose() offers nothing that needs an extension the server lacks; a missing recommended one, or none stated, still offers it', [
    $u5300Choice['nova'], $u5300Choice['vyzaduje_rozsireni'],
    Updater::choose($u5300Manifest, 'latest', '3.56.0', '8.4.0', false, fn (string $e): bool => $e !== 'gd')['nova']['verze'] ?? null,
    Updater::choose($u5300Fixed, 'latest', '3.56.0', '8.4.0', false, fn (string $e): bool => false)['nova']['verze'] ?? null,
    Updater::choose(['min_php' => '9.9'] + $u5300Manifest, 'latest', '3.56.0', '8.4.0', false, $u5300NoSodium)['vyzaduje_rozsireni'],
], [null, ['verze' => '3.57.0', 'rozsireni' => ['sodium'], 'bezpecnostni' => false], '3.57.0', '3.57.0', null]);
check('3.57 B: the texts – the offer, an install refused, the major-version blocker', [
    Updater::missingExtensionsText('3.57.0', ['sodium', 'zip']),
    str_ends_with(Updater::missingExtensionsText('3.57.0', ['zip'], true), ' Nothing was installed.'),
    Updater::majorBlocker(['nastaveno' => true, 'nova' => null, 'vyzaduje_php' => null, 'vyzaduje_rozsireni' => $u5300Choice['vyzaduje_rozsireni'], 'chyba' => null, 'stale' => false, 'refused' => false]),
], ['Version 3.57.0 needs the PHP extension sodium, zip, which this server lacks. Ask your hosting to enable it, then the update will be offered here.', true,
    'Install version 3.57.0 first – it needs the PHP extension sodium, and a new major version is installed only from the newest release of the current one.']);
