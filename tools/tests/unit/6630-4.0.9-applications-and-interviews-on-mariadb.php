<?php

declare(strict_types=1);

/* ---------- 4.0.9 (Q3): Kontrola runs the application and interview smoke sections on MariaDB 10.6 and 11.4 ---------- */
// The job `mariadb` of kontrola.yml runs tools/test.sh with ONLY= on both MariaDB versions. smoke_select of test.sh runs here, as
// it is, over the real list of smoke sections with that ONLY: every application section (21xx) and every interview section
// (65xx) is selected, with 0120 (the site's e-mail the application notifications go to), and the run stays a partial one.

$q3Ci = (string) file_get_contents(KALETA_ROOT . '/.github/workflows/kontrola.yml');
$q3Job = preg_match('/^  mariadb:\n(.*?)(?=^  [a-z][\w-]*:\n)/ms', $q3Ci, $q3M) === 1 ? $q3M[1] : '';
preg_match_all("/image: '(mariadb:[0-9.]+)'/", $q3Job, $q3Images);
$q3Only = preg_match("/ONLY: '([^']+)'/", $q3Job, $q3O) === 1 ? $q3O[1] : '';
preg_match_all('/run: \|\n((?:          .*\n)+)/', $q3Job, $q3Runs);
check('4.0.9 Q3: a Kontrola job runs tools/test.sh with ONLY= on MariaDB 10.6 and 11.4 (the services image from the matrix), no ${{ }} inside the script', [
    $q3Images[1],
    str_contains($q3Job, 'image: ${{ matrix.db.image }}'),
    $q3Only !== '',
    array_map(fn (string $run): string => trim((string) strrchr("\n" . rtrim($run), "\n")), $q3Runs[1]), // the last line of the script
    array_values(array_filter($q3Runs[1], fn (string $run): bool => str_contains($run, '${{'))),
], [['mariadb:10.6', 'mariadb:11.4'], true, true, ['tools/test.sh'], []]);

$q3Script = (string) file_get_contents(KALETA_ROOT . '/tools/test.sh');
$q3Select = preg_match('/^smoke_select\(\) \{\n.*?^\}\n/ms', $q3Script, $q3S) === 1 ? $q3S[0] : "smoke_select() { return 9; }\n";
$q3Files = array_values(array_filter(array_map('basename', glob(KALETA_ROOT . '/tools/tests/smoke/[0-9][0-9][0-9][0-9]-*.sh') ?: [])));
$q3Bash = 'set -euo pipefail' . "\n" . $q3Select . 'SMOKE_FILES=(' . implode(' ', array_map(fn (string $f): string => escapeshellarg('/x/' . $f), $q3Files)) . ")\n"
    . 'ONLY=' . escapeshellarg($q3Only) . " START=''\n"
    . 'smoke_select > /dev/null; echo "$SMOKE_PARTIAL"; for f in "${SMOKE_FILES[@]}"; do echo "${f##*/}"; done';
$q3Out = explode("\n", trim((string) shell_exec('bash -c ' . escapeshellarg($q3Bash) . ' 2>&1')));
$q3Partial = array_shift($q3Out);
$q3Wanted = array_values(array_filter($q3Files, fn (string $f): bool => preg_match('/^(21|65)\d\d-/', $f) === 1 || str_starts_with($f, '0120-')));
check('4.0.9 Q3: that ONLY selects every 21xx (applications) and 65xx (interviews) section and 0120, in a partial run of at most 40 sections', [
    $q3Wanted !== [] && count($q3Wanted) >= 13,
    array_values(array_diff($q3Wanted, $q3Out)),
    $q3Partial,
    count($q3Out) <= 40,
], [true, [], '1', true]);
