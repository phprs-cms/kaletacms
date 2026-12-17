<?php
/**
 * Kaleta - release preparation (run by the publisher on their own computer, not uploaded to the web).
 *
 *   php tools/release.php 1.0.1 --url=https://github.com/phprs-cms/kaletacms/releases/download/v1.0.1/kaleta-1.0.1.zip \
 *       --zmena="Oprava ..." --zmena="Nové ..." [--bezpecnostni]
 *
 * --bezpecnostni marks the release as a security fix: installations update to it by themselves and the administrator gets an
 * e-mail. A pre-release (4.0.0-beta.2) is refused with it: no site may install a beta by itself.
 * --channel=stable (3.8, D3) writes dist/aktualizace-stable.json instead of dist/aktualizace.json: the manifest of the stable
 * channel (same key, same format, "kanal": "stable"). With --package=dist/kaleta-X.Y.Z.zip the package already built and
 * uploaded for the latest channel is signed for the stable channel as it is (a promotion) instead of building a new one.
 *   php tools/release.php 3.8.4 --channel=stable --package=dist/kaleta-3.8.4.zip --url=…/v3.8.4/kaleta-3.8.4.zip --zmena="…"
 * 3.15: every major version has its own manifest (Core\Updater::manifestFile): a 3.x release writes dist/aktualizace.json,
 * a 4.x release dist/aktualizace-4.json (the stable channel: aktualizace-4-stable.json). The file follows from the version –
 * a 4.0 release can never land in aktualizace.json, which sites before 3.15 read. --major says the release is meant to be
 * a new major version and stops when it is not (a typo in the version would otherwise go to the regular channel); an X.0.0
 * release and its pre-releases (4.0.0-beta.1) need it.
 *   php tools/release.php 4.0.0 --major --url=…/v4.0.0/kaleta-4.0.0.zip --zmena="…"     → dist/aktualizace-4.json
 *   php tools/release.php 4.0.0-beta.1 --major --url=…/v4.0.0-beta.1/kaleta-4.0.0-beta.1.zip --zmena="…" → dist/aktualizace-4.json
 * 4.0 (REL-4): a 4.x release is published as Latest on GitHub and carries three assets – the package, aktualizace-4.json and the
 * signed manifest of the newest 3.x release. The last one is the committed file tools/channel/aktualizace.json, copied byte for
 * byte to dist/aktualizace.json; nothing is signed when that copy is invalid, old, or not the published file (--offline skips
 * only the comparison with the published one). Signing a 3.x release here (--package, docs/RELEASING.md) refreshes the copy; one
 * older than the copy offers is refused.
 * 4.0.14: every manifest of Kaleta 4 or later carries "geocoding" under signature v4 ("podpis4", Core\Signature::manifestMessageV4):
 * true, or false while the committed file tools/channel/geocoding-off exists (the OpenStreetMap Foundation asked Kaleta to stop
 * geocoding – docs/RELEASING.md, Switching geocoding off). --geocoding-off creates that file; commit it, so every later release
 * keeps geocoding off, and delete it to switch geocoding back on.
 *   php tools/release.php 4.0.14 --package=dist/kaleta-4.0.14.zip --url=…/v4.0.14/kaleta-4.0.14.zip --zmena="…" --geocoding-off
 * Instead of a file, the private key can be passed in the KALETA_KLIC environment variable (base64) - for releasing from GitHub Actions.
 *
 * Creates dist/kaleta-<version>.zip (files tracked by git) and the manifest in dist/ signed with the private key – with both
 * manifest signatures (3.9): v1 ("podpis", still checked at installation by every release from 3.15 on), v2 over every
 * field (required by 4.0). Never edit
 * the manifest by hand afterwards (not even the URL or a change line): v2 would no longer hold – run this again instead.
 * Keys: tools/klice/vydavatel.key (primary) and tools/klice/zalozni.key (backup, should be kept offline) are PRIVATE - never into git.
 * system/aktualizace.pub carries the public keys (one per line), it is part of the system. Key rotation and revocation: docs/RELEASING.md.
 *   php tools/release.php --novy-klic=zalozni      creates a key pair and appends the public one to system/aktualizace.pub
 *   php tools/release.php 1.0.1 --klic=zalozni …   signs the release with the backup key (the primary one lost or leaked)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Jen z příkazové řádky.');
}
$root = dirname(__DIR__);
$version = $argv[1] ?? '';
$options = ['url' => '', 'zmeny' => [], 'bezpecnostni' => false, 'klic' => 'provozni', 'channel' => 'latest', 'package' => '', 'major' => false, 'offline' => false, 'geocoding_off' => false];
foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--url=')) {
        $options['url'] = substr($arg, 6);
    } elseif ($arg === '--bezpecnostni') {
        $options['bezpecnostni'] = true;
    } elseif (str_starts_with($arg, '--zmena=')) {
        $options['zmeny'][] = substr($arg, 8);
    } elseif (str_starts_with($arg, '--klic=')) {
        $options['klic'] = substr($arg, 7);
    } elseif (str_starts_with($arg, '--channel=')) {
        $options['channel'] = substr($arg, 10);
    } elseif (str_starts_with($arg, '--package=')) {
        $options['package'] = substr($arg, 10);
    } elseif ($arg === '--major') {
        $options['major'] = true;
    } elseif ($arg === '--offline') {
        $options['offline'] = true;
    } elseif ($arg === '--geocoding-off') { // 4.0.14: creates tools/channel/geocoding-off – "geocoding": false under signature v4 (docs/RELEASING.md)
        $options['geocoding_off'] = true;
    }
}
if (str_starts_with($version, '--novy-klic=')) {
    // a new key pair: the private one into tools/klice/ (never into git), the public one is APPENDED to system/aktualizace.pub
    require_once $root . '/system/src/Core/Signature.php';
    $name = substr($version, 12);
    $target = ['provozni' => $root . '/tools/klice/vydavatel.key', 'zalozni' => $root . '/tools/klice/zalozni.key'][$name] ?? exit("Použití: --novy-klic=provozni nebo --novy-klic=zalozni\n");
    if (is_file($target)) {
        exit("Soubor {$target} už existuje. Při výměně klíče ho nejdřív přesuňte do archivu - nikdy ho nepřepisujte naslepo.\n");
    }
    @mkdir(dirname($target), 0700, true);
    $pair = sodium_crypto_sign_keypair();
    file_put_contents($target, base64_encode(sodium_crypto_sign_secretkey($pair)) . "\n");
    chmod($target, 0600);
    $pk = sodium_crypto_sign_publickey($pair);
    $pub = $root . '/system/aktualizace.pub';
    file_put_contents($pub, rtrim((string) @file_get_contents($pub)) . "\n" . base64_encode($pk) . ' ' . $name . ' ' . date('Y-m-d') . ' id=' . Kaleta\Core\Signature::id($pk) . "\n");
    file_put_contents($pub, ltrim((string) file_get_contents($pub)));
    exit("Nový klíč „{$name}“ (id " . Kaleta\Core\Signature::id($pk) . ") je v {$target}.\n"
        . "1) Soukromý soubor si HNED zazálohujte mimo tento počítač" . ($name === 'zalozni' ? " a z disku ho pak smažte - záložní klíč má ležet offline" : '') . ".\n"
        . "2) system/aktualizace.pub commitněte; instalace nový klíč poznají až po vydání, které ho přinese (podepsaném klíčem, který už znají).\n");
}
if (!preg_match('/^\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?$/', $version)) {
    exit("Použití: php tools/release.php <verze> --url=<adresa ZIPu> [--zmena=\"...\"]\n");
}
if ($options['bezpecnostni'] && preg_match('/[-A-Za-z]/', $version) === 1) {
    exit("{$version} is a pre-release – it cannot be a security release (--bezpecnostni): sites would install it by themselves.\n");
}
if (!in_array($options['channel'], ['latest', 'stable'], true)) {
    exit("--channel must be latest or stable.\n");
}
// 3.15: the manifest of the release's own major line – aktualizace.json stays the 3.x line for good (sites before 3.15 read
// only that one), a 4.x release goes to aktualizace-4.json, which only 3.15 and later read
require_once $root . '/system/src/Core/Updater.php';
$releaseMajor = Kaleta\Core\Updater::majorOf($version);
if ($options['major'] && $releaseMajor <= 3) {
    exit("--major: {$version} is not a new major version (4.0 and later have their own manifest).\n");
}
if (!$options['major'] && $releaseMajor > 3 && Kaleta\Core\Updater::startsMajor($version)) {
    exit("{$version} starts a new major line – add --major to confirm (it is published in " . Kaleta\Core\Updater::manifestFile($releaseMajor) . ", never in aktualizace.json).\n");
}
// the files of the release: the working tree, or (--package) the package that was already built – read from inside the ZIP
$releaseFile = static fn (string $path): string => (string) @file_get_contents($root . '/' . $path);
if ($options['package'] !== '') {
    $packageZip = new ZipArchive();
    if (!is_file($options['package']) || $packageZip->open($options['package']) !== true) {
        exit("The package {$options['package']} cannot be opened.\n");
    }
    $releaseFile = static fn (string $path): string => (string) $packageZip->getFromName($path);
}
if (!str_contains($releaseFile('system/bootstrap.php'), "const KALETA_VERSION = '{$version}';")) {
    exit($options['package'] !== '' ? "The package {$options['package']} is not version {$version}.\n" : "V system/bootstrap.php není KALETA_VERSION = '{$version}'. Nejprve zvyšte verzi a změnu commitněte.\n");
}
// 3.56: the MCP registry entry and the Claude plugin carry the version too (read from the working tree – neither is in a
// package); a release that left either behind is refused. Not with --package: a promotion or a re-sign signs a package
// that was published already, from a working tree that is usually at a later version by then
foreach ($options['package'] !== '' ? [] : ['docs/server.json', 'integrations/claude-plugin/.claude-plugin/plugin.json'] as $versionFile) {
    $declared = json_decode((string) @file_get_contents($root . '/' . $versionFile), true)['version'] ?? null;
    if ($declared !== $version) {
        exit("{$versionFile} says version " . json_encode($declared) . ", not {$version} – raise it together with KALETA_VERSION and commit.\n");
    }
}
// the oldest PHP the release runs on: sites on an older one are not offered it (Core\Updater::state) and refuse to install it
if (!preg_match("/const KALETA_MIN_PHP = '(\\d+\\.\\d+)';/", $releaseFile('system/bootstrap.php'), $minPhp)) {
    exit("V system/bootstrap.php chybí KALETA_MIN_PHP.\n");
}
// a release on the stable channel must know the channel itself (3.8+): a site that installed one without it would read the
// latest manifest again and leave the stable channel without noticing
if ($options['channel'] === 'stable' && !str_contains($releaseFile('system/src/Core/Updater.php'), "STABLE_FILE = 'aktualizace-stable.json'")) {
    exit("Version {$version} does not know the stable channel (Kaleta 3.8 and later do) – it cannot be published on it.\n");
}

// --- keys: system/aktualizace.pub carries several public keys (primary + backup), a signature is valid against any of them - see docs/RELEASING.md
require_once $root . '/system/src/Core/Signature.php';
$publicKeyFile = $root . '/system/aktualizace.pub';
$keyFiles = ['provozni' => $root . '/tools/klice/vydavatel.key', 'zalozni' => $root . '/tools/klice/zalozni.key'];
$privateKeyFile = $keyFiles[$options['klic']] ?? exit("Neznámý klíč „{$options['klic']}“ - použijte --klic=provozni nebo --klic=zalozni.\n");
$sk = base64_decode(trim(getenv('KALETA_KLIC') !== false ? (string) getenv('KALETA_KLIC') : (string) @file_get_contents($privateKeyFile)), true);
if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    exit("Soukromý klíč {$privateKeyFile} chybí nebo je poškozený. Nový pár založíte příkazem: php tools/release.php --novy-klic={$options['klic']}\n");
}
$keyId = Kaleta\Core\Signature::id(sodium_crypto_sign_publickey_from_secretkey($sk));
if (!isset(Kaleta\Core\Signature::keys($publicKeyFile)[$keyId])) {
    exit("Klíč {$keyId} není uveden v system/aktualizace.pub - instalace by jeho podpis odmítly.\n");
}
// 4.0 (REL-4): the 3.x manifest this release must carry, checked before anything is built
$channelCopy = $root . '/tools/channel/' . Kaleta\Core\Updater::manifestFile(3);
$carriesCopy = $releaseMajor > 3 && $options['channel'] === 'latest';
if ($carriesCopy) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/check-channel.php') . ' --copy' . ($options['offline'] ? '' : ' --live') . ' 2>&1', $copyStatus);
    if ($copyStatus !== 0) {
        echo "{$version} carries tools/channel/aktualizace.json, the manifest of the 3.x sites – put it right first (docs/RELEASING.md, The 3.x manifest). Nothing was built.\n";
        exit(1);
    }
}
// 4.0 (REL-4): a 3.x release signed from main becomes that copy – never an older one than the copy offers: it would carry a newer
// date, so sites would take it and those without the newer patch would no longer be offered it
$refreshesCopy = $releaseMajor <= 3 && $options['channel'] === 'latest' && is_dir(dirname($channelCopy));
if ($refreshesCopy) {
    $copied = json_decode((string) @file_get_contents($channelCopy), true)['verze'] ?? null;
    if (is_string($copied) && version_compare($copied, $version, '>')) {
        echo "tools/channel/aktualizace.json already offers {$copied} – {$version} is older and 3.x sites would no longer be offered {$copied}. Sign the newest 3.x release instead (docs/RELEASING.md, The 3.x manifest). Nothing was signed.\n";
        exit(1);
    }
}

if ($options['package'] === '') {
    // --- package from the files tracked by git
    $files = array_filter(explode("\n", (string) shell_exec('cd ' . escapeshellarg($root) . ' && git ls-files')));
    $exclude = ['tools/', 'docs/', 'integrations/', '.github/', '.claude/', 'CLAUDE.md', '.gitignore', '.gitattributes', '.gitleaks.toml', '.git-blame-ignore-revs', 'phpstan.neon.dist', 'phpstan-views.neon.dist', 'phpstan-baseline.neon', 'docker/', 'Dockerfile', 'compose.yaml', '.dockerignore']; // the root CLAUDE.md is for development; layout/CLAUDE.md (layout rules) belongs in the package
    @mkdir($root . '/dist');
    $zipFile = $root . "/dist/kaleta-{$version}.zip";
    @unlink($zipFile);
    $zip = new ZipArchive();
    $zip->open($zipFile, ZipArchive::CREATE);
    $hashes = [];
    foreach ($files as $file) {
        foreach ($exclude as $v) {
            if ($file === $v || str_starts_with($file, $v)) {
                continue 2;
            }
        }
        $zip->addFile($root . '/' . $file, $file);
        // the list of core files with hashes: by it an installation recognizes changed, missing and added files (Core\Integrity)
        // without user folders and without install.php (an update does not overwrite it and the administrator may delete it after installation)
        if (!preg_match('#^(media|storage)/|^install\.php$#', $file)) {
            $hashes[$file] = hash_file('sha256', $root . '/' . $file);
        }
    }
    // classes of older releases that this one renamed or removed ride along unchanged: an older release installs this package
    // and, in the same request, may still load its own classes after its cleanup. Every earlier release of the line counts,
    // not only the previous one – a site may skip releases. Each file comes from the newest release that had it. A major
    // release (4.0, PKG) walks only its own line and the final release of the previous major, which keeps its place in the
    // walk: that is the only release that installs it (Updater::legacyTags). The new version deletes them on the first admin
    // load (Updater::cleanUpRemoved, 'legacy' list).
    $legacy = [];
    $git = fn (string $args): string => (string) shell_exec('cd ' . escapeshellarg($root) . ' && git ' . $args . ' 2>/dev/null');
    foreach (Kaleta\Core\Updater::legacyTags(array_values(array_filter(explode("\n", $git('tag --sort=-v:refname --merged HEAD^ "v*"')))), $version) as $release) {
        foreach (array_filter(explode("\n", $git('ls-tree -r --name-only ' . escapeshellarg($release) . ' -- system/src/'))) as $old) {
            if (!in_array($old, $files, true) && !isset($legacy[$old])) {
                $content = $git('show ' . escapeshellarg($release . ':' . $old));
                $zip->addFromString($old, $content);
                $legacy[$old] = hash('sha256', $content);
            }
        }
    }
    require_once $root . '/system/src/Core/Integrity.php';
    ksort($hashes);
    $zip->addFromString('system/soubory.json', json_encode([
        'verze' => $version, 'soubory' => $hashes, 'legacy' => $legacy,
        'podpis' => base64_encode(sodium_crypto_sign_detached(Kaleta\Core\Integrity::stringToSign($version, $hashes), $sk)),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    $zip->close();
} else {
    $zipFile = $options['package']; // a promotion: the package keeps its hash, only the manifest is new
}

// 3.57: the PHP extensions the release cannot run without and the ones it uses – signed into the manifest (v3): a site of 3.57
// or later is not offered a release that needs an extension its server lacks (Core\Updater, Core\PhpExtensions). A package
// from before 3.57 (a promotion) states none
require_once $root . '/system/src/Core/PhpExtensions.php';
$extensions = [
    'required' => Kaleta\Core\PhpExtensions::packageList($releaseFile('system/bootstrap.php'), 'KALETA_REQUIRED_EXTENSIONS'),
    'recommended' => Kaleta\Core\PhpExtensions::packageList($releaseFile('system/bootstrap.php'), 'KALETA_RECOMMENDED_EXTENSIONS') ?? [],
];
$sha = hash_file('sha256', $zipFile);
// 4.0.14 (review): the state of geocoding is a committed file, not a flag to remember – a routine release made without the option
// can never switch geocoding back on while the request stands; every 4.x manifest states it (a stripped copy then says nothing)
$geocodingFile = $root . '/tools/channel/geocoding-off';
if ($options['geocoding_off'] && !is_file($geocodingFile)) {
    file_put_contents($geocodingFile, "The OpenStreetMap Foundation asked Kaleta to stop geocoding: while this file exists, tools/release.php signs \"geocoding\": false\ninto every manifest (docs/RELEASING.md, Switching geocoding off). Delete it to switch geocoding back on.\n");
    echo "tools/channel/geocoding-off created – commit it, so every later release keeps geocoding off.\n";
}
$geocoding = $releaseMajor >= 4 ? ['geocoding' => !is_file($geocodingFile)] : [];
if ($geocoding === ['geocoding' => false]) {
    echo "Geocoding: OFF for every site (tools/channel/geocoding-off).\n";
}
// two signatures (3.9): "podpis" (v1: version|sha256|security flag – every release from 3.15 on, 4.x included, still checks it
// at installation, so it stays in aktualizace-4.json) and "podpis2" (v2: every field below, the channel and min_php included –
// checked by 3.9 and later and required by 4.0, Core\Signature::manifestMessage)
$manifest = Kaleta\Core\Signature::signManifest([
    'verze' => $version, 'vydano' => date('Y-m-d'), 'url' => $options['url'], 'sha256' => $sha,
    'podpis' => '', // filled in by signManifest
    'klic' => $keyId, // the key that signed it; signature v2 is checked against this key only
    'min_php' => $minPhp[1], 'bezpecnostni' => $options['bezpecnostni'], 'zmeny' => $options['zmeny'],
    'kanal' => $options['channel'], // 3.8: a site on the stable channel accepts only a manifest that says "stable" (Core\Updater::choose)
] + ($extensions['required'] !== null ? ['rozsireni' => $extensions] : []) // 3.57: "podpis3" covers it (Signature::manifestMessageV3)
  + $geocoding, $sk); // 4.0.14: "podpis4" covers it (Signature::manifestMessageV4)
$manifestName = Kaleta\Core\Updater::manifestFile($releaseMajor, $options['channel']); // 3.15: aktualizace.json, aktualizace-stable.json, aktualizace-4.json…
// N315-8: a 4.x manifest never goes to the 3.x files – sites before 3.15 (stable ones too) read only those and would take it
if ($releaseMajor > 3 && in_array($manifestName, [Kaleta\Core\Updater::manifestFile(3), Kaleta\Core\Updater::manifestFile(3, 'stable')], true)) {
    exit("{$version} is a release of Kaleta {$releaseMajor}: its manifest must not be written to {$manifestName}.\n");
}
@mkdir($root . '/dist');
file_put_contents($root . '/dist/' . $manifestName, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
if ($carriesCopy && !copy($channelCopy, $root . '/dist/' . basename($channelCopy))) { // the signed file itself, never encoded again
    echo "tools/channel/aktualizace.json cannot be copied to dist/.\n";
    exit(1);
}
echo "Hotovo: " . ($options['package'] !== '' ? $options['package'] : "dist/kaleta-{$version}.zip") . " (" . round(filesize($zipFile) / 1024) . " kB) a dist/{$manifestName}\n";
if ($options['url'] === '') {
    echo "POZOR: nezadali jste --url, doplňte adresu ZIPu do dist/{$manifestName} PŘED podpisem (spusťte znovu s --url).\n";
} elseif ($options['channel'] === 'stable') {
    echo "1) The ZIP must be at {$options['url']} (its release on GitHub)\n2) gh release upload stable-channel dist/{$manifestName} --clobber (docs/RELEASING.md, Release channels)\n";
} elseif ($releaseMajor > 3) {
    // --clobber: the workflow Vydání has already put aktualizace.json on the draft
    echo "Publish it as Latest with all three assets (docs/RELEASING.md):\n"
        . "1) gh release upload v{$version} " . ($options['package'] !== '' ? escapeshellarg($options['package']) : "dist/kaleta-{$version}.zip") . " dist/{$manifestName} dist/" . basename($channelCopy) . " --clobber\n"
        . "2) php tools/check-channel.php --release=v{$version}\n"
        . "3) gh release edit v{$version} --draft=false --latest\n";
} elseif ($refreshesCopy) {
    // 4.0 (REL-4): a 3.x release signed from main – the copy every 4.x release carries is now this one
    if (!copy($root . '/dist/' . $manifestName, $channelCopy)) {
        echo "dist/{$manifestName} cannot be copied to tools/channel/.\n";
        exit(1);
    }
    echo "1) The ZIP must be at {$options['url']} (its release is published with --latest=false)\n"
        . "2) tools/channel/aktualizace.json is now this manifest – commit it to main and to every live 4.x maintenance branch\n"
        . "3) gh release upload <the Latest 4.x tag> tools/channel/aktualizace.json --clobber\n"
        . "4) php tools/check-channel.php\n";
} else {
    echo "1) ZIP nahrajte na {$options['url']}\n2) aktualizace.json nahrajte na web projektu.\n";
}
