<?php
/**
 * Migration-number guard (T1, Q12): php tools/check-migrations.php [tag]
 *
 * Core\Migration::files() keys the migrations by their number, so a duplicate number silently drops a file, and a number
 * merged below one a release already shipped never runs on the sites past it. This fails when:
 *  - two files in system/sql/migrace share a number, or a file there is not named NNNN-name.sql|php;
 *  - KALETA_DB_VERSION is not the highest number – or, while the folder is empty, not the baseline (Core\Migration::BASELINE);
 *  - a file there has a number at or below the baseline (4.0, BASE: schema.sql is the baseline, the folder starts after it);
 *  - compared with the previous release tag (the newest v* tag reachable from HEAD, or the tag given): a shipped migration
 *    is gone or renamed, or a new migration has a number at or below the highest shipped one.
 * The migrations at or below the baseline that the previous tag shipped may be gone (4.0 deleted them); nothing above it may.
 * Without git tags (a shallow clone) the tag comparison is skipped and says so; CI fetches the full history.
 *
 * 3.61 (NEW-7): the 3.x line is frozen at FROZEN_3X_RELEASE. After it, a 3.x release (a security patch built on the 3.x
 * branch, docs/RELEASING.md) may not add a migration: every number above the highest one that release shipped is refused,
 * so 3.x and 4.x never give the same number to different changes. The rule reads the baseline from the tag and stays
 * silent on 3.61 itself and on every 4.x version.
 */

declare(strict_types=1);

/** The last 3.x release that may add a migration (NEW-7); its tag holds the frozen baseline. */
const FROZEN_3X_RELEASE = 'v3.61.0';

/** @param list<string> $names @return array<int, list<string>> number => file names */
function by_number(array $names, array &$errors, string $where): array
{
    $numbers = [];
    foreach ($names as $name) {
        if ($name === '' || $name === '.gitkeep') {
            continue;
        }
        if (!preg_match('/^(\d{4})-[a-z0-9-]+\.(sql|php)$/', $name, $m)) {
            $errors[] = "$where: $name is not named NNNN-name.sql or NNNN-name.php";
            continue;
        }
        $numbers[(int) $m[1]][] = $name;
    }
    ksort($numbers);

    return $numbers;
}

/**
 * 4.0 (BASE): the rules between the folder, KALETA_DB_VERSION and the baseline. The folder holds only migrations above the
 * baseline; KALETA_DB_VERSION is the highest of them, or the baseline itself while the folder is empty.
 *
 * @param array<int, list<string>> $current number => file names
 * @return list<string> errors
 */
function baseline_errors(array $current, int $dbVersion, int $baseline): array
{
    $errors = [];
    foreach ($current as $number => $names) {
        if ($number <= $baseline) {
            $errors[] = sprintf('%s: number %04d is not above the baseline %04d – schema.sql holds everything up to it, a migration starts after it', implode(', ', $names), $number, $baseline);
        }
    }
    $expected = $current === [] ? $baseline : max($baseline, max(array_keys($current)));
    if ($dbVersion !== $expected) {
        $errors[] = "KALETA_DB_VERSION ($dbVersion) is not " . ($current === [] ? "the baseline ($expected) – the migration folder is empty" : "the highest migration number ($expected)");
    }

    return $errors;
}

/** The baseline Core\Migration::BASELINE names (read from the source, so this tool needs no bootstrap). */
function migration_baseline(string $root): int
{
    preg_match('/const int BASELINE = (\d+);/', (string) file_get_contents("$root/system/src/Core/Migration.php"), $m);

    return (int) ($m[1] ?? 0);
}

/** NEW-7: true for a 3.x version past FROZEN_3X_RELEASE (never for 3.61 itself or for 4.x). */
function frozen_line_applies(string $version): bool
{
    return str_starts_with($version, '3.') && version_compare($version, ltrim(FROZEN_3X_RELEASE, 'v'), '>');
}

/**
 * NEW-7: the migrations a frozen 3.x release may not have. $baseline is the highest number in FROZEN_3X_RELEASE, null
 * when that tag is not in the clone.
 *
 * @param array<int, list<string>> $current number => file names
 * @return list<string> errors
 */
function frozen_line_errors(string $version, array $current, ?int $baseline): array
{
    if (!frozen_line_applies($version)) {
        return [];
    }
    if ($baseline === null) {
        return ['the 3.x line is frozen at ' . FROZEN_3X_RELEASE . ' and that tag is not in this clone – fetch the tags (git fetch --tags) to check it'];
    }
    $errors = [];
    foreach ($current as $number => $names) {
        if ($number > $baseline) {
            $errors[] = sprintf('%s: the 3.x line is frozen at %s (highest migration %04d) – a %s release adds no migration; fix it in code, or in 4.x',
                implode(', ', $names), FROZEN_3X_RELEASE, $baseline, $version);
        }
    }

    return $errors;
}

if (PHP_SAPI !== 'cli' || realpath((string) ($_SERVER['argv'][0] ?? '')) !== __FILE__) {
    return; // required by a unit test: the functions only
}

$root = dirname(__DIR__);
$folder = 'system/sql/migrace';
$errors = [];
$current = by_number(array_map('basename', glob("$root/$folder/*") ?: []), $errors, 'now');
foreach ($current as $number => $names) {
    if (count($names) > 1) {
        $errors[] = sprintf('migration number %04d is used twice: %s', $number, implode(', ', $names));
    }
}
$baseline = migration_baseline($root);
$bootstrap = (string) file_get_contents("$root/system/bootstrap.php");
preg_match('/const KALETA_DB_VERSION = (\d+);/', $bootstrap, $m);
$latest = (int) ($m[1] ?? -1);
array_push($errors, ...baseline_errors($current, $latest, $baseline));

$git = static function (string $args) use ($root): string {
    return trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' ' . $args . ' 2>/dev/null'));
};
$tag = $argv[1] ?? '';
if ($tag === '') {
    foreach (explode("\n", $git('tag --merged HEAD --sort=-v:refname')) as $candidate) {
        if (preg_match('/^v\d+\.\d+\.\d+$/', $candidate) && $git('rev-list -n 1 ' . escapeshellarg($candidate)) !== $git('rev-parse HEAD')) {
            $tag = $candidate;
            break;
        }
    }
}
if ($tag === '') {
    echo "  --     migration numbers: no release tag in this clone, the comparison with the last release is skipped\n";
} else {
    $listing = $git('ls-tree --name-only ' . escapeshellarg($tag . ':' . $folder));
    if ($listing === '') {
        $errors[] = "cannot list $folder of $tag";
    }
    $shipped = by_number(explode("\n", $listing), $errors, $tag);
    $shippedLatest = $shipped === [] ? 0 : max(array_keys($shipped));
    foreach ($shipped as $number => $names) {
        foreach ($names as $name) {
            if ($number > $baseline && !in_array($name, $current[$number] ?? [], true)) {
                $errors[] = "$name shipped in $tag and is gone or renamed – a shipped migration never changes its number or name";
            }
        }
    }
    foreach ($current as $number => $names) {
        if (!isset($shipped[$number]) && $number <= $shippedLatest) {
            $errors[] = sprintf('%s: number %04d is not above %04d, the highest in %s – sites past it would never run it', implode(', ', $names), $number, $shippedLatest, $tag);
        }
    }
}

preg_match("/const KALETA_VERSION = '([^']+)';/", $bootstrap, $v);
$version = $v[1] ?? '';
if (frozen_line_applies($version)) { // a 3.x release past the freeze: the baseline is the highest number in its tag
    $frozen = $git('ls-tree --name-only ' . escapeshellarg(FROZEN_3X_RELEASE . ':' . $folder));
    $frozenNumbers = $frozen === '' ? [] : array_keys(by_number(explode("\n", $frozen), $errors, FROZEN_3X_RELEASE));
    array_push($errors, ...frozen_line_errors($version, $current, $frozenNumbers === [] ? null : max($frozenNumbers)));
}

if ($errors !== []) {
    foreach ($errors as $error) {
        echo "  CHYBA  $error\n";
    }
    exit(1);
}
echo "  ok     migration numbers: unique, KALETA_DB_VERSION = $latest" . ($tag !== '' ? ", every new one above $tag" : '') . "\n";
