<?php

declare(strict_types=1);

/*
 * 3.59 (TESTS-16): the Vydání workflow no longer runs the suites again on a tag. Kontrola runs on every push – a tag too – with
 * the same suites (tools/test.sh on every PHP, test-migrations from v3.61.0 – v1.0.0 before 4.0 –, test-update on MySQL and MariaDB); Vydání waits for
 * it (workflow_run) and makes the draft release only when Kontrola of the tag's own commit succeeded. Pinned here so a later
 * edit of either file cannot leave a tag that is released untested.
 */

$r359Release = (string) file_get_contents(KALETA_ROOT . '/.github/workflows/vydani.yml');
$r359Checks = (string) file_get_contents(KALETA_ROOT . '/.github/workflows/kontrola.yml');
check('3.59 TESTS-16: Vydání starts when Kontrola completes (workflow_run on the workflow named Kontrola), or by hand with a tag', [
    preg_match('/^on:\n  workflow_run:\n    workflows: \[Kontrola\]\n    types: \[completed\]\n  workflow_dispatch:/m', $r359Release),
    preg_match('/^name: Kontrola$/m', $r359Checks),
    str_contains($r359Release, 'tags:'),
], [1, 1, false]);
check('3.59 TESTS-16: Vydání runs no test suite itself (Kontrola of the tag does)', preg_match('#tools/test[\w.-]*\.sh#', (string) preg_replace('/^\s*#.*$/m', '', $r359Release)), 0);
check('3.59 TESTS-16: Kontrola runs on every push, tags included, with the suites Vydání used to run', [
    preg_match('/^on:\n  push:\n  pull_request:/m', $r359Checks),
    str_contains($r359Checks, 'smoke) script=tools/test.sh'),
    str_contains($r359Checks, 'run: tools/test-migrations.sh') && str_contains($r359Checks, 'FROM: v3.61.0'),
    str_contains($r359Checks, 'run: tools/test-update.sh'),
], [1, true, true, true]);
check('3.59 TESTS-16: the draft is made only after a successful Kontrola of the commit the tag points to', [
    str_contains($r359Release, 'startsWith(github.event.workflow_run.head_branch, \'v\')'),
    str_contains($r359Release, '[ "$RUN_SHA" = "$sha" ]'),
    str_contains($r359Release, '[ "${conclusion:-}" = success ] || {'),
    str_contains($r359Release, 'steps.tag.outputs.release == \'true\''),
    substr_count($r359Release, "if: steps.tag.outputs.release == 'true'"),
    str_contains($r359Release, "tag_name: '\${{ steps.tag.outputs.tag }}', draft: true"),
], [true, true, true, true, 3, true]);
check('3.59 TESTS-16: a published release is never turned back into a draft by a re-run', str_contains($r359Release, '--json isDraft --jq .isDraft'), true);
// workflow injection: event data reach the shell only through env, never as ${{ … }} inside a run block
preg_match_all('/run: \|\n((?:          .*\n)+)/', $r359Release, $r359Runs);
check('3.59 TESTS-16: no ${{ }} expression inside a run script of Vydání', array_values(array_filter($r359Runs[1], fn (string $run): bool => str_contains($run, '${{'))), []);
