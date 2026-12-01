<?php

declare(strict_types=1);

/*
 * 3.59 (TESTS-13): tools/render-golden.php is the gate of every clean-up release – `--against <previous tag>` must answer
 * "Identical" – and tools/contracts/mcp-record the official MCP gate (smoke 4360). The manual workflow render-golden.yml runs
 * the render gate without secrets; docs/RELEASING.md names both. The run itself needs MySQL and is not part of the unit tests.
 */

$r359Golden = (string) file_get_contents(KALETA_ROOT . '/tools/render-golden.php');
$r359GoldenRun = function (string ...$arguments): string {
    return (string) shell_exec('cd ' . escapeshellarg(KALETA_ROOT) . ' && ' . escapeshellarg(PHP_BINARY) . ' tools/render-golden.php '
        . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1; echo " exit=$?"');
};
check('3.59 TESTS-13: render-golden takes exactly one of --record, --check and --against (usage, exit 2)', [
    str_contains($r359GoldenRun(), '--record <file> | --check <file> | --against <tag>'),
    str_contains($r359GoldenRun(), 'exit=2'),
    str_contains($r359GoldenRun('--record=/nonexistent/a.json', '--against=v3.58.0'), 'exit=2'),
], [true, true, true]);
check('3.59 TESTS-13: --against refuses what is not a tag or commit name before it runs git', [
    str_contains($a = $r359GoldenRun('--against=v1;touch x'), 'Not a tag or commit'), str_contains($a, 'exit=2'),
    str_contains($b = $r359GoldenRun('--against=-x'), 'Not a tag or commit'), str_contains($b, 'exit=2'),
], [true, true, true, true]);
check('3.59 TESTS-13: --against records a shared clone of the tag with the tag\'s own render-golden.php, then checks this tree', [
    str_contains($r359Golden, "'git clone -q --shared --no-checkout '"),
    str_contains($r359Golden, "tools/render-golden.php --record '"),
    str_contains($r359Golden, '$checkFile = golden_record_of($against);'),
], [true, true, true]);

$r359GoldenFlow = (string) file_get_contents(KALETA_ROOT . '/.github/workflows/render-golden.yml');
check('3.59 TESTS-13: the Render comparison workflow is manual, read-only and runs --against (the newest v* tag by default)', [
    preg_match('/^on:\n  workflow_dispatch:\n/m', $r359GoldenFlow),
    preg_match('/^permissions:\n  contents: read\n/m', $r359GoldenFlow),
    str_contains($r359GoldenFlow, 'php tools/render-golden.php --against "$against"'),
    str_contains($r359GoldenFlow, "git describe --tags --abbrev=0 --match 'v*' HEAD^"),
    str_contains($r359GoldenFlow, 'set -o pipefail'),
    str_contains($r359GoldenFlow, 'secrets.'),
], [1, 1, true, true, true, false]);
preg_match_all('/run: \|\n((?:          .*\n)+)/', $r359GoldenFlow, $r359GoldenRuns);
check('3.59 TESTS-13: the input reaches the shell through env, not as ${{ }} in the script', array_values(array_filter($r359GoldenRuns[1], fn (string $run): bool => str_contains($run, '${{'))), []);

$r359Releasing = (string) file_get_contents(KALETA_ROOT . '/docs/RELEASING.md');
check('3.59 TESTS-13: docs/RELEASING.md makes both gates a step of every clean-up release', [
    str_contains($r359Releasing, '**Každé úklidové vydání: `render-golden` říká „Identical“ a' . "\n" . 'bajtové porovnání `mcp-record` projde.**'),
    str_contains($r359Releasing, '`tools/render-golden.php --against vX.Y.Z`'),
    str_contains($r359Releasing, '`tools/contracts/mcp-record/` je oficiální brána MCP'),
    str_contains($r359Releasing, 'Actions → **Render comparison**'),
], [true, true, true, true]);
check('3.59 TESTS-13: the MCP gate is still recorded and compared byte for byte by smoke 4360', [
    count(glob(KALETA_ROOT . '/tools/contracts/mcp-record/*.json') ?: []) > 10,
    str_contains((string) @file_get_contents((glob(KALETA_ROOT . '/tools/tests/smoke/4360-*.sh') ?: [''])[0]), 'cmp'),
], [true, true]);
