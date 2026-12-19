<?php
/**
 * Verifies the update channel the way a Kaleta installation sees it: whatever is currently on the project website must be
 * signed with a key from the repository and the download package must match the signed hash. Runs daily in GitHub Actions
 * (.github/workflows/denni-kontrola.yml) - catches a forged or damaged file before users' sites run into it.
 *
 *   php tools/check-channel.php [aktualizace.json url] [--stable=<aktualizace-stable.json url>]
 *
 * 3.8 (D3): the stable channel is checked too – aktualizace-stable.json next to aktualizace.json (Core\Updater::stableUrl),
 * or the address given with --stable. While no stable manifest is published (the address answers 404), only the latest
 * channel is checked. A stable manifest must say "kanal": "stable" and must not offer a newer version than the latest one;
 * the latest manifest must not say "stable".
 *
 * 3.9: manifest signature v2 ("podpis2", over every field – Core\Signature::manifestMessage) must hold when it is there,
 * and must be there on the stable manifest and on any manifest of 3.9.0 or later (sites from 3.9 on refuse them without it).
 * A latest manifest of an older release without it passes on its v1 signature, as before.
 *
 * 3.10 (N39-7): a manifest with v2 must carry its signed release date ("vydano", YYYY-MM-DD) – sites order by it and
 * refuse an older manifest than the one they already have. The check fails RESIGN_BEFORE_DAYS before sites start
 * warning that the update information is old (Core\Updater::FRESHNESS_DAYS): re-sign the manifest then (docs/RELEASING.md).
 *
 * 3.15: aktualizace.json is the 3.x line for good (sites before 3.15 read only it), so it must never offer a 4.x release; each
 * major from 4 on has its own manifest next to it (aktualizace-4.json, Core\Updater::manifestFile), checked the same way
 * up to the major after this code's – while one is not published (404), it is skipped. --major=<url> checks another address.
 *
 * 3.57 (review): signature v3 ("podpis3", over the v2 fields and the PHP extensions "rozsireni" – Core\Signature::manifestValidV3)
 * must hold when it is there, and must be there on any manifest of SIGNED_V3_SINCE or later.
 *
 * 4.0.14 (review): signature v4 ("podpis4", over the v2 fields and the switch of geocoding "geocoding" – Core\Signature::manifestValidV4)
 * must hold when it is there (sites from 4.0.14 refuse the manifest otherwise), "geocoding" without it is an error (sites ignore
 * it), and every 4.x manifest of SIGNED_V4_SINCE or later must carry both. The state is printed and must match the committed
 * file tools/channel/geocoding-off (there = off): a published "off" without the file would be switched back on by the next release.
 *
 * 4.0 (REL-4): every 4.x release is the GitHub release marked Latest, and both fixed addresses on the project website lead to its
 * assets – so it must also carry the signed manifest of the 3.x line. The repository keeps that file, byte for byte, as
 * tools/channel/aktualizace.json, and the check above requires the published aktualizace.json to be the same file. A 404 of the
 * manifest of the running code's own major (or an older one) is an error; the next major and a stable twin may be missing.
 *
 *   php tools/check-channel.php --copy[=<file>]          only the committed copy, offline: a fresh, validly signed 3.x manifest
 *   php tools/check-channel.php [url] --copy --live      … and the published aktualizace.json is the same file
 *   php tools/check-channel.php --release=v4.0.1         a release that is to become Latest, also a draft (needs gh): exactly the
 *                                                        package, its own manifest for that package and the 3.x copy
 *
 * Signs nothing and needs no private key.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Command line only.');
}
require dirname(__DIR__) . '/system/bootstrap.php';

use Kaleta\Core\Signature;
use Kaleta\Core\Updater;

$arguments = array_slice($argv, 1);
$stableArgument = null;
$majorArgument = null;
$committedCopy = dirname(__DIR__) . '/tools/channel/aktualizace.json'; // 4.0 (REL-4): the signed 3.x manifest every 4.x release carries
$copyArgument = null;
$withLive = false;
$releaseTag = null;
foreach ($arguments as $i => $argument) {
    if (str_starts_with($argument, '--stable=')) {
        $stableArgument = substr($argument, 9);
        unset($arguments[$i]);
    } elseif (str_starts_with($argument, '--major=')) {
        $majorArgument = substr($argument, 8);
        unset($arguments[$i]);
    } elseif ($argument === '--copy' || str_starts_with($argument, '--copy=')) {
        $copyArgument = $argument === '--copy' ? $committedCopy : substr($argument, 7);
        unset($arguments[$i]);
    } elseif ($argument === '--live') {
        $withLive = true;
        unset($arguments[$i]);
    } elseif (str_starts_with($argument, '--release=')) {
        $releaseTag = substr($argument, 10);
        unset($arguments[$i]);
    } elseif (str_starts_with($argument, '--')) {
        fwrite(STDERR, "Unknown option $argument (the header of tools/check-channel.php lists them).\n");
        exit(2);
    }
}
/** The check fails this many days before sites warn about old update information – two weeks to re-sign it. */
const RESIGN_BEFORE_DAYS = 14;

/** 3.57 (review): manifests of this release and later must carry a valid signature v3 (podpis3, the PHP extensions). */
const SIGNED_V3_SINCE = '3.57.0';

/** 4.0.14 (review): 4.x manifests of this release and later must state geocoding under a valid signature v4 (podpis4). */
const SIGNED_V4_SINCE = '4.0.14';

$manifestUrl = array_values($arguments)[0] ?? Updater::DEFAULT_URL;
$stableUrl = $stableArgument ?? Updater::stableUrl($manifestUrl);
$keys = dirname(__DIR__) . '/system/aktualizace.pub';
$local = str_starts_with($manifestUrl, 'http://127.0.0.1:'); // a test channel on this computer (tools/test.sh) may serve its packages over http
$errors = [];
/** @return array{0: int, 1: string} status and body (status 0 = no answer) */
$fetch = static function (string $url): array {
    $data = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 60, 'follow_location' => 1, 'max_redirects' => 5, 'ignore_errors' => true, 'header' => "User-Agent: Kaleta-kontrola\r\n"]]));
    $status = 0;
    foreach (last_response_headers($http_response_header ?? null) as $line) { // @phpstan-ignore nullCoalesce.variable (undefined on PHP 8.3 when the request fails)
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $s)) {
            $status = (int) $s[1]; // the last one wins (after redirects)
        }
    }

    return [$status, $data === false ? '' : $data];
};
$download = static function (string $url) use ($fetch): string {
    [$status, $data] = $fetch($url);
    if ($status !== 200) {
        throw new RuntimeException("nelze stáhnout $url" . ($status > 0 ? " (HTTP $status)" : ''));
    }

    return $data;
};

/**
 * One manifest by itself, without its package: the fields, the signatures v1, v2 and v3, the signed date.
 *
 * @return array<string, mixed> the manifest
 */
$verify = static function (string $json, string $label) use ($keys, $local, &$errors): array {
    $m = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($m)) {
        throw new RuntimeException("$label: soubor není objekt JSON");
    }
    foreach (['verze', 'url', 'sha256', 'podpis'] as $key) {
        if (!is_string($m[$key] ?? null) || $m[$key] === '') {
            throw new RuntimeException("$label: v souboru chybí položka $key");
        }
    }
    echo "$label – nabízená verze: {$m['verze']}" . (!empty($m['bezpecnostni']) ? ' (bezpečnostní)' : '') . "\n";
    if (!str_starts_with($m['url'], 'https://') && !($local && str_starts_with($m['url'], 'http://127.0.0.1:'))) {
        $errors[] = "$label: adresa balíčku není https";
    }
    if (!Signature::isValid(Signature::packageMessage($m['verze'], strtolower($m['sha256']), !empty($m['bezpecnostni'])), $m['podpis'], $keys)) {
        $errors[] = "$label: podpis NEPLATÍ pro žádný klíč v system/aktualizace.pub";
    }
    // 3.9: signature v2 over every field (the channel and min_php too) – what installations from 3.9 on check (Core\Updater::verified)
    if (array_key_exists('podpis2', $m)) {
        if (!Signature::manifestValid($m, $keys)) {
            $errors[] = "$label: podpis v2 (podpis2) NEPLATÍ – weby od 3.9 manifest odmítnou (upravený po podpisu, nebo klíč z „klic“ není v system/aktualizace.pub)";
        }
        // 3.10 (N39-7): the signed release date sites order manifests by, and its age
        $published = Updater::releaseDate($m);
        $age = $published !== '' ? (int) floor((time() - (int) strtotime($published . ' 00:00:00 UTC')) / 86400) : null;
        if ($age === null) {
            $errors[] = "$label: the signed release date (vydano, YYYY-MM-DD) is missing or invalid – sites cannot tell it from an older copy; sign it again with tools/release.php";
        } elseif ($age < -Updater::FUTURE_DAYS) {
            $errors[] = "$label: the signed release date $published lies in the future – sites do not remember it for the freshness check; check the clock and sign the manifest again";
        } elseif ($age > Updater::FRESHNESS_DAYS - RESIGN_BEFORE_DAYS) {
            $errors[] = "$label: published $published, $age days ago – sites warn after " . Updater::FRESHNESS_DAYS . " days that their update information is old; sign the manifest again (docs/RELEASING.md, Freshness)";
        } else {
            echo "$label: published $published ($age days ago)\n";
        }
    } else {
        $errors[] = "$label: chybí podpis v2 (podpis2) – weby od 3.9 manifest odmítnou; podepište ho znovu nástrojem tools/release.php z větve main";
    }
    // 3.57 (review): signature v3 ("podpis3") over the PHP extensions a release needs ("rozsireni") – what installations from 3.57
    // on check (Core\Updater::verified); release.php signs it into every manifest of 3.57.0 or later
    if (array_key_exists('podpis3', $m)) {
        if (!Signature::manifestValidV3($m, $keys)) {
            $errors[] = "$label: signature v3 (podpis3) does NOT hold – sites from 3.57 refuse the manifest (the list rozsireni changed after signing, or the key in \"klic\" is not in system/aktualizace.pub)";
        }
    } elseif (preg_match('/^(\d+\.\d+\.\d+)/', $m['verze'], $release) !== 1 || version_compare($release[1], SIGNED_V3_SINCE, '>=')) {
        $errors[] = "$label: signature v3 (podpis3) with the PHP extensions (rozsireni) is missing – every release from " . SIGNED_V3_SINCE . " carries it; sign it again with tools/release.php";
    }
    // 4.0.14 (review): signature v4 ("podpis4") over the switch of geocoding – what installations from 4.0.14 on check
    // (Core\Updater::verified); release.php signs it into every 4.x manifest, as tools/channel/geocoding-off says
    $offFile = is_file(dirname(__DIR__) . '/tools/channel/geocoding-off');
    if (array_key_exists('podpis4', $m)) {
        if (!Signature::manifestValidV4($m, $keys)) {
            $errors[] = "$label: signature v4 (podpis4) does NOT hold – sites from 4.0.14 refuse the manifest (\"geocoding\" changed or removed after signing, or the key in \"klic\" is not in system/aktualizace.pub)";
        }
    } elseif (array_key_exists('geocoding', $m)) {
        $errors[] = "$label: \"geocoding\" without signature v4 (podpis4) – sites ignore it; sign the manifest again with tools/release.php";
    } elseif (Updater::majorOf($m['verze']) >= 4 && preg_match('/^(\d+\.\d+\.\d+)/', $m['verze'], $release) === 1 && version_compare($release[1], SIGNED_V4_SINCE, '>=')) {
        $errors[] = "$label: signature v4 (podpis4) with \"geocoding\" is missing – every 4.x release from " . SIGNED_V4_SINCE . " states it; sign it again with tools/release.php";
    } elseif ($offFile && Updater::majorOf($m['verze']) >= 4) {
        // review round 3 (F2): while geocoding is off, every 4.x manifest must say so – an older one (e.g. a Stable file signed
        // by an older release.php) says nothing, and sites from 4.0.14 that read it would keep geocoding as it was
        $errors[] = "$label: tools/channel/geocoding-off exists but this 4.x manifest does not state \"geocoding\" – sites that read it keep geocoding as it was; sign it again with tools/release.php from this branch (docs/RELEASING.md, Switching geocoding off)";
    }
    if (is_bool($m['geocoding'] ?? null)) {
        echo "$label: geocoding " . ($m['geocoding'] ? 'on' : 'OFF for every site') . "\n";
        if ($m['geocoding'] === $offFile) {
            $errors[] = $offFile
                ? "$label: the manifest switches geocoding on while tools/channel/geocoding-off exists – sign it again (docs/RELEASING.md, Switching geocoding off)"
                : "$label: the manifest switches geocoding off but tools/channel/geocoding-off is not committed – the next release would switch it back on";
        }
    }

    return $m;
};

/**
 * One manifest with the package behind it (or $package, its content already downloaded) and the keys inside the package.
 *
 * @return array<string, mixed> the manifest
 */
$check = static function (string $json, string $label, ?string $package = null) use ($verify, $download, $keys, &$errors): array {
    $m = $verify($json, $label);
    $zip = (string) tempnam(sys_get_temp_dir(), 'kaleta');
    file_put_contents($zip, $package ?? $download((string) $m['url']));
    if (!hash_equals(strtolower((string) $m['sha256']), (string) hash_file('sha256', $zip))) {
        $errors[] = "$label: otisk staženého balíčku neodpovídá podepsanému otisku";
    }
    // the package must not slip installations public keys other than those in the repository
    $archive = new ZipArchive();
    if ($archive->open($zip) === true) {
        $inPackage = $archive->getFromName('system/aktualizace.pub');
        $clean = static fn (string $s): array => array_values(array_filter(array_map(static fn (string $r): string => trim(explode(' ', trim($r))[0]), explode("\n", $s)), static fn (string $r): bool => $r !== '' && $r[0] !== '#'));
        if ($inPackage === false) {
            $errors[] = "$label: balíček neobsahuje system/aktualizace.pub";
        } elseif (array_diff($clean($inPackage), $clean((string) file_get_contents($keys))) !== []) {
            $errors[] = "$label: balíček obsahuje veřejný klíč, který v repozitáři není";
        }
        $archive->close();
    } else {
        $errors[] = "$label: balíček nejde otevřít jako ZIP";
    }
    @unlink($zip);

    return $m;
};

/** 4.0 (REL-4): the 3.x manifest a 4.x release carries – valid, of the 3.x line, of the latest channel. */
$verifyCopy = static function (string $json, string $label) use ($verify, &$errors): void {
    $m = $verify($json, $label);
    if (Updater::majorOf((string) $m['verze']) !== 3) {
        $errors[] = "$label: offers {$m['verze']} – aktualizace.json is the manifest of the 3.x line only (sites before 3.15 read no other file and would take it)";
    }
    if (($m['kanal'] ?? 'latest') !== 'latest') {
        $errors[] = "$label: the manifest says \"kanal\": \"" . (is_scalar($m['kanal']) ? (string) $m['kanal'] : '?') . '" – aktualizace.json is the latest channel';
    }
};

/** 4.0 (REL-4): the published aktualizace.json must be the committed copy – the next 4.x release publishes the copy. */
$sameAsCopy = static function (string $published, string $copy) use (&$errors): void {
    if ($published === $copy) {
        echo "aktualizace.json: the published file is the committed copy (tools/channel/aktualizace.json).\n";

        return;
    }
    $order = static function (string $json): array {
        $m = json_decode($json, true);

        return is_array($m) ? [Updater::releaseDate($m), is_string($m['verze'] ?? null) ? $m['verze'] : ''] : ['', ''];
    };
    [$publishedDate, $publishedVersion] = $order($published);
    [$copyDate, $copyVersion] = $order($copy);
    $versions = version_compare($copyVersion, $publishedVersion);
    $dates = $copyDate <=> $publishedDate;
    $errors[] = "aktualizace.json: the published manifest ($publishedVersion of $publishedDate) and the committed copy ($copyVersion of $copyDate) differ – " . match (true) {
        // an older release signed again carries a newer date: sites would take it and lose the offer of the newer one
        $versions < 0 && $dates > 0 => "the copy would take $publishedVersion away from the sites that do not have it yet: never upload it, commit the published manifest as tools/channel/aktualizace.json",
        $versions > 0 && $dates < 0 => "sites are no longer offered $copyVersion, and they refuse the copy as stale: sign $copyVersion again (docs/RELEASING.md, The 3.x manifest) and upload that",
        $dates > 0 || ($dates === 0 && $versions > 0) => 'the copy is newer: gh release upload <the Latest 4.x tag> tools/channel/aktualizace.json --clobber',
        default => 'commit the published one as tools/channel/aktualizace.json; never publish an older manifest, sites refuse it as stale (docs/RELEASING.md, Freshness)',
    };
};
$finish = static function (string $ok) use (&$errors): never {
    if ($errors !== []) {
        fwrite(STDERR, "KANÁL AKTUALIZACÍ NENÍ V POŘÁDKU:\n- " . implode("\n- ", $errors) . "\n");
        exit(1);
    }
    echo $ok . "\n";
    exit(0);
};

// 4.0 (REL-4): only the committed copy – what tools/release.php and the guards job of kontrola.yml ask
if ($copyArgument !== null) {
    try {
        $copy = is_file($copyArgument) ? (string) file_get_contents($copyArgument) : throw new RuntimeException("$copyArgument is missing – it is the signed manifest of the newest 3.x release, byte for byte");
        $verifyCopy($copy, 'tools/channel/aktualizace.json');
        if ($withLive) {
            $sameAsCopy($download($manifestUrl), $copy);
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
    $finish('The copy of the 3.x manifest is in order.');
}

// 4.0 (REL-4): the assets of one release before it becomes Latest (a draft too)
if ($releaseTag !== null) {
    if (preg_match('/^v(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)$/', $releaseTag, $found) !== 1) {
        fwrite(STDERR, "--release wants a release tag (vX.Y.Z).\n");
        exit(2);
    }
    $version = $found[1];
    $major = Updater::majorOf($version);
    $package = "kaleta-$version.zip";
    $folder = sys_get_temp_dir() . '/kaleta-release-' . bin2hex(random_bytes(6));
    $gh = static function (string $arguments) use ($releaseTag): string {
        exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && gh release ' . $arguments, $lines, $code);

        return $code === 0 ? implode("\n", $lines) : throw new RuntimeException("$releaseTag: gh release failed (is gh installed and signed in, and does the release exist?)");
    };
    try {
        $release = json_decode($gh('view ' . escapeshellarg($releaseTag) . ' --json assets,isDraft,isPrerelease'), true, 32, JSON_THROW_ON_ERROR);
        $assets = array_column($release['assets'] ?? [], 'name');
        sort($assets);
        echo "$releaseTag (" . (!empty($release['isDraft']) ? 'draft' : 'published') . '): ' . implode(', ', $assets) . "\n";
        if ($major <= 3) {
            // a 3.x patch holds only its package for sites: its manifest is published by the Latest 4.x release
            if (!in_array($package, $assets, true)) {
                $errors[] = "$releaseTag: the asset $package is missing";
            }
            $finish("$releaseTag carries its package. Publish it with --latest=false – Latest is always a 4.x release (docs/RELEASING.md).");
        }
        $wanted = [$package, Updater::manifestFile($major), Updater::manifestFile(3)];
        foreach (array_diff($wanted, $assets) as $missing) {
            $errors[] = "$releaseTag: the asset $missing is missing";
        }
        foreach (array_diff($assets, $wanted) as $extra) {
            $errors[] = "$releaseTag: the asset $extra does not belong to a release";
        }
        if (!empty($release['isPrerelease'])) {
            $errors[] = "$releaseTag: marked as a pre-release – GitHub never makes one Latest; a beta of 4.x is published as a normal release too";
        }
        if (array_diff($wanted, $assets) === []) {
            mkdir($folder, 0700);
            $gh('download ' . escapeshellarg($releaseTag) . ' --dir ' . escapeshellarg($folder));
            $m = $check((string) file_get_contents("$folder/{$wanted[1]}"), $wanted[1], (string) file_get_contents("$folder/$package"));
            if ($m['verze'] !== $version || !str_ends_with((string) $m['url'], "/releases/download/$releaseTag/$package")) {
                $errors[] = "{$wanted[1]}: offers {$m['verze']} at {$m['url']} – not the package of $releaseTag";
            }
            if (($m['kanal'] ?? 'latest') !== 'latest') {
                $errors[] = "{$wanted[1]}: the manifest is not of the latest channel";
            }
            $published = (string) file_get_contents("$folder/{$wanted[2]}");
            $verifyCopy($published, $wanted[2]);
            if ($published !== (string) @file_get_contents($committedCopy)) {
                $errors[] = "{$wanted[2]}: is not the committed copy tools/channel/aktualizace.json – upload that file (--clobber)";
            }
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    } finally {
        array_map(unlink(...), glob($folder . '/*') ?: []);
        is_dir($folder) && rmdir($folder);
    }
    $finish("$releaseTag carries everything a Latest release must.");
}

$latest = null;
try {
    $latestJson = $download($manifestUrl);
    $latest = $check($latestJson, 'aktualizace.json');
    if ($manifestUrl === Updater::DEFAULT_URL) { // a mirror or a test channel may serve another release
        $sameAsCopy($latestJson, (string) @file_get_contents($committedCopy));
    }
    if (($latest['kanal'] ?? 'latest') !== 'latest') {
        $errors[] = 'aktualizace.json: manifest říká "kanal": "' . (is_scalar($latest['kanal']) ? (string) $latest['kanal'] : '?') . '" – na kanálu Latest smí být jen "latest" (nebo nic)';
    }
} catch (Throwable $e) {
    $errors[] = $e->getMessage();
}
$stable = null;
if ($stableUrl !== null) {
    try {
        [$status, $body] = $fetch($stableUrl);
        if ($status === 404) {
            echo "aktualizace-stable.json: stabilní kanál zatím není zveřejněný ($stableUrl odpovídá 404) – kontroluje se jen Latest.\n";
        } elseif ($status !== 200) {
            throw new RuntimeException("nelze stáhnout $stableUrl" . ($status > 0 ? " (HTTP $status)" : ''));
        } else {
            $stable = $check($body, 'aktualizace-stable.json');
            if (($stable['kanal'] ?? null) !== 'stable') {
                $errors[] = 'aktualizace-stable.json: manifest neříká "kanal": "stable" – weby na stabilním kanálu by nic nedostaly (přesměrování ukazuje na jiný soubor?)';
            }
            if (is_array($latest) && version_compare((string) $stable['verze'], (string) $latest['verze'], '>')) {
                $errors[] = "aktualizace-stable.json: stabilní kanál ({$stable['verze']}) je napřed před Latest ({$latest['verze']}) – soubory jsou nejspíš prohozené";
            }
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

// 3.15: the major lines – aktualizace.json never offers a new major version; aktualizace-4.json (…) only its own major
if (is_array($latest) && Updater::majorOf((string) $latest['verze']) > 3) {
    $errors[] = "aktualizace.json: offers {$latest['verze']} – a new major version must never be in aktualizace.json (sites before 3.15 read only that file and would take it); publish it with tools/release.php --major";
}
// N315-8: nor the stable twin – sites 3.8–3.14 on the stable channel read it and have no major guard
if (is_array($stable) && Updater::majorOf((string) $stable['verze']) > 3) {
    $errors[] = "aktualizace-stable.json: offers {$stable['verze']} – a new major version must never be in aktualizace-stable.json (stable-channel sites before 3.15 would take it); it belongs to " . Updater::manifestFile(Updater::majorOf((string) $stable['verze']), 'stable');
}
$majorUrls = [];
for ($major = 4; $major <= max(4, Updater::majorOf(KALETA_VERSION) + 1); $major++) {
    $line = $major === 4 && $majorArgument !== null ? $majorArgument : Updater::lineUrl($manifestUrl, $major);
    if ($line !== null) {
        $majorUrls[$major] = $line;
    }
}
foreach ($majorUrls as $major => $line) {
    $label = Updater::manifestFile($major);
    try {
        [$status, $body] = $fetch($line);
        if ($status === 404 && $major <= Updater::majorOf(KALETA_VERSION)) {
            // 4.0 (REL-4): this code is a release of that line, so the line is out – its sites would get no update
            $errors[] = "$label: $line answers 404 – the Latest release on GitHub does not carry it (or the redirect on the project website is gone); sites on Kaleta $major get no update";
        } elseif ($status === 404) {
            echo "$label: Kaleta $major is not published yet ($line answers 404).\n";
        } elseif ($status !== 200) {
            throw new RuntimeException("nelze stáhnout $line" . ($status > 0 ? " (HTTP $status)" : ''));
        } else {
            $m = $check($body, $label); // a major line is 4.0 or later: signature v2 is required
            if (Updater::majorOf((string) $m['verze']) !== $major) {
                $errors[] = "$label: offers {$m['verze']} – this file is the manifest of Kaleta $major only";
            }
            if (($m['kanal'] ?? 'latest') !== 'latest') {
                $errors[] = "$label: the manifest says \"kanal\": \"" . (is_scalar($m['kanal']) ? (string) $m['kanal'] : '?') . "\" – the latest manifest of a major line must say \"latest\" (or nothing)";
            }
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
    // N315-8: the stable twin of the major line (aktualizace-4-stable.json) – only its own major, and it must say "stable"
    $lineStable = Updater::stableUrl($line);
    $stableLabel = Updater::manifestFile($major, 'stable');
    if ($lineStable === null) {
        continue;
    }
    try {
        [$status, $body] = $fetch($lineStable);
        if ($status === 404) {
            // a note, never an error: the owner moves the Stable channel to a new major later than Latest
            echo "Note: $stableLabel: the stable channel of Kaleta $major is not published yet ($lineStable answers 404).\n";
            continue;
        }
        if ($status !== 200) {
            throw new RuntimeException("nelze stáhnout $lineStable" . ($status > 0 ? " (HTTP $status)" : ''));
        }
        $m = $check($body, $stableLabel);
        if (Updater::majorOf((string) $m['verze']) !== $major) {
            $errors[] = "$stableLabel: offers {$m['verze']} – this file is the stable manifest of Kaleta $major only";
        }
        if (($m['kanal'] ?? null) !== 'stable') {
            $errors[] = "$stableLabel: the manifest does not say \"kanal\": \"stable\" – stable-channel sites would get nothing";
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

$finish('Kanál aktualizací je v pořádku: podpis platí, balíček odpovídá otisku, klíče sedí.');
