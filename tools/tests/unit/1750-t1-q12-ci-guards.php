<?php

declare(strict_types=1);

/* ---------- T1 (Q12): CI guards ---------- */
$t12Ci = (string) file_get_contents(KALETA_ROOT . '/.github/workflows/kontrola.yml');
$t12Browser = (string) file_get_contents(KALETA_ROOT . '/tools/test-browser.sh');
check('T1 Q12: CI checks the PHPStan download by its digest, runs node --check on every JS file and the migration-number guard; the browser packages are pinned exactly', [
    (bool) preg_match('~curl -sSL -o /tmp/phpstan\.phar \S+\n\s+echo "[0-9a-f]{64}  /tmp/phpstan\.phar" \| sha256sum -c -\n~', $t12Ci),
    str_contains($t12Ci, "git ls-files -z '*.js' '*.mjs' | xargs -0 -n1 node --check"), str_contains($t12Ci, 'run: php tools/check-migrations.php'),
    // 3.60 (TESTS-5): exactly one run of the guard per push – the guards job; test-migrations.sh (three database jobs) runs it
    // only outside CI, so the local run before a release (docs/RELEASING.md, step 0) still catches a number below a shipped one
    substr_count($t12Ci, 'run: php tools/check-migrations.php') === 1
        && str_contains((string) file_get_contents(KALETA_ROOT . '/tools/test-migrations.sh'), "if [ -z \"\${CI:-}\" ]; then\n  echo \"== migration numbers (T1, Q12)\"\n  php \"\$ROOT/tools/check-migrations.php\""),
    (bool) preg_match('/PLAYWRIGHT_CORE_VERSION=\d+\.\d+\.\d+; AXE_CORE_VERSION=\d+\.\d+\.\d+\n/', $t12Browser), (bool) preg_match('/(playwright-core|axe-core)@\d+[ "\n]/', $t12Browser . (string) file_get_contents(KALETA_ROOT . '/tools/screenshots.sh'))],
    [true, true, true, true, true, false]);
// the guard itself: no duplicate number, KALETA_DB_VERSION is the highest – or the baseline while the folder is empty (4.0) – and
// every file is above the baseline (the comparison with the last tag needs git – CI, the guards job)
require_once KALETA_ROOT . '/tools/check-migrations.php';
$t12Numbers = array_map(fn (string $f): int => (int) substr(basename($f), 0, 4), glob(KALETA_SYSTEM . '/sql/migrace/[0-9]*') ?: []);
$t12Current = [];
foreach (glob(KALETA_SYSTEM . '/sql/migrace/[0-9]*') ?: [] as $t12File) {
    $t12Current[(int) substr(basename($t12File), 0, 4)][] = basename($t12File);
}
check('T1 Q12: no migration number is used twice, KALETA_DB_VERSION is the highest (or the baseline), every migration is above the baseline', [
    count($t12Numbers) === count(array_unique($t12Numbers)), baseline_errors($t12Current, KALETA_DB_VERSION, Kaleta\Core\Migration::BASELINE),
    migration_baseline(KALETA_ROOT) === Kaleta\Core\Migration::BASELINE], [true, [], true]);
check('4.0 BASE: the guard\'s rules – an empty folder means the baseline, a file at or below the baseline is refused, KALETA_DB_VERSION follows the highest file', [
    baseline_errors([], 145, 145), count(baseline_errors([], 146, 145)), baseline_errors([146 => ['0146-a.sql'], 147 => ['0147-b.php']], 147, 145),
    count(baseline_errors([146 => ['0146-a.sql']], 145, 145)), count(baseline_errors([140 => ['0140-x.sql'], 146 => ['0146-a.sql']], 146, 145))],
    [[], 1, [], 1, 1]);

