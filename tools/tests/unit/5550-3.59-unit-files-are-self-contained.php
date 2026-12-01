<?php

declare(strict_types=1);

/* ---------- 3.59 TESTS-2: every unit file is self-contained – no variable from an earlier file, shared fixtures are functions ---------- */
// Until 3.58 about 70 files read some 90 variables an earlier file had set, and a partial run replayed those files first
// (unit_test_closure and a quiet check()). Now what several files need is a named function in fixtures.php, a file runs alone
// in any order, and the runner runs exactly the files a filter selects.

/**
 * The variables a unit file reads before (or without) assigning them – static and approximate (tokens): an assignment of any
 * kind, a foreach, a destructuring, a parameter, global/static, a catch and the by-reference outputs of the usual functions
 * count. A first use that comes before the first assignment counts too: in the one-scope full run it would silently get the
 * value an earlier file left, alone it is undefined. A name in the list is a variable some other file left behind; make it a
 * fixture (fixtures.php) or set it in the file before its first use. Known limit: a read on the right side of the variable's
 * own first assignment (`$x = $x + 1`) is not seen.
 *
 * @return array<string, int> name => the line of its first use
 */
function unit_borrowed_variables(string $file): array
{
    $tokens = array_values(array_filter(token_get_all((string) file_get_contents($file)), fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $assignments = ['=', T_PLUS_EQUAL, T_MINUS_EQUAL, T_CONCAT_EQUAL, T_COALESCE_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_MOD_EQUAL, T_OR_EQUAL, T_AND_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL, T_POW_EQUAL];
    $assigns = fn (mixed $t): bool => in_array(is_array($t) ? $t[0] : $t, $assignments, true);
    // the arguments (1-based) a function writes into by reference
    $outputs = ['preg_match' => [3], 'preg_match_all' => [3], 'exec' => [2, 3], 'parse_str' => [2], 'mb_parse_str' => [2], 'openssl_sign' => [2], 'similar_text' => [3],
        'str_replace' => [4], 'str_ireplace' => [4], 'preg_replace' => [5], 'preg_replace_callback' => [5], 'proc_open' => [3], 'stream_socket_client' => [2, 3],
        'fsockopen' => [3, 4], 'getimagesize' => [2], 'flock' => [3], 'openssl_public_encrypt' => [2], 'openssl_private_decrypt' => [2], 'openssl_seal' => [2, 3],
        'openssl_open' => [2], 'openssl_pkey_export' => [2], 'getmxrr' => [2, 3], 'dns_get_record' => [3, 4], 'is_callable' => [3], 'headers_sent' => [1, 2]];
    $ignored = ['$this', '$GLOBALS', '$_SERVER', '$_GET', '$_POST', '$_COOKIE', '$_FILES', '$_ENV', '$_REQUEST', '$_SESSION', '$argv', '$argc', '$http_response_header',
        '$errors', '$total', '$sourcePins', '$unitRunnerFile']; // the last four: the runner's own (bootstrap.php)
    $defined = []; // name => the token of its first assignment
    $used = []; // name => [line, token] of its first use
    $parens = []; // per open "(": 'params', 'list', [function name, argument number, open "[" at the call] or ''
    $brackets = []; // per open "[" or "list(": where it starts
    $count = count($tokens);
    $define = function (int $from, int $to) use ($tokens, &$defined): void {
        foreach (array_slice($tokens, $from, $to - $from) as $x) {
            if (is_array($x) && $x[0] === T_VARIABLE) {
                $defined[$x[1]] ??= $from; // the destructuring starts before its variables are seen
            }
        }
    };
    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];
        $prev = $tokens[$i - 1] ?? null;
        $prev2 = $tokens[$i - 2] ?? null;
        if ($t === '(') {
            $kind = '';
            if (is_array($prev) && $prev[0] === T_LIST) {
                $kind = 'list';
                $brackets[] = $i;
            } elseif ((is_array($prev) && in_array($prev[0], [T_FN, T_FUNCTION, T_CATCH], true)) || ($prev === '&' && is_array($prev2) && in_array($prev2[0], [T_FN, T_FUNCTION], true))
                || (is_array($prev) && $prev[0] === T_STRING && is_array($prev2) && $prev2[0] === T_FUNCTION)) {
                $kind = 'params';
            } elseif (is_array($prev) && $prev[0] === T_STRING) {
                $kind = [strtolower($prev[1]), 1, count($brackets)];
            }
            $parens[] = $kind;
            continue;
        }
        if ($t === ',' && is_array(end($parens)) && end($parens)[2] === count($brackets)) { // not a comma of an array inside the call
            $parens[array_key_last($parens)][1]++;
            continue;
        }
        if ($t === ')') {
            if (array_pop($parens) === 'list') {
                $start = (int) array_pop($brackets);
                if ($assigns($tokens[$i + 1] ?? null)) {
                    $define($start, $i);
                }
            }
            continue;
        }
        if ($t === '[') {
            $brackets[] = $i;
            continue;
        }
        if ($t === ']') {
            $start = (int) array_pop($brackets);
            $before = $tokens[$start - 1] ?? null;
            $access = (is_array($before) && in_array($before[0], [T_VARIABLE, T_STRING, T_CONSTANT_ENCAPSED_STRING], true)) || in_array($before, [']', ')'], true);
            if ((!$access && ($tokens[$i + 1] ?? null) === '=') || (is_array($before) && in_array($before[0], [T_AS, T_DOUBLE_ARROW], true))) {
                $define($start, $i); // [$a, $b] = … or foreach (… as [$a, $b])
            }
            continue;
        }
        if (!is_array($t) || $t[0] !== T_VARIABLE || in_array($t[1], $ignored, true) || (is_array($prev) && $prev[0] === T_DOUBLE_COLON)) {
            continue; // Class::$static is no variable of the file
        }
        $next = $tokens[$i + 1] ?? null;
        $j = $i + 1; // $x[…][…] = … assigns $x too
        while (($tokens[$j] ?? null) === '[') {
            $depth = 0;
            do {
                $depth += $tokens[$j] === '[' ? 1 : ($tokens[$j] === ']' ? -1 : 0);
                $j++;
            } while ($depth > 0 && $j < $count);
        }
        $top = end($parens);
        $afterAs = false;
        for ($k = $i - 1; $k > 0 && $k >= $i - 5; $k--) { // foreach (… as $v), (… as &$v), (… as $k => $v)
            if (is_array($tokens[$k]) && $tokens[$k][0] === T_AS) {
                $afterAs = true;
                break;
            }
        }
        if ($assigns($tokens[$j] ?? null) || (is_array($next) && in_array($next[0], [T_INC, T_DEC], true)) || $afterAs
            || (is_array($prev) && in_array($prev[0], [T_GLOBAL, T_STATIC], true)) || $top === 'params'
            || (is_array($top) && in_array($top[1], $outputs[$top[0]] ?? [], true))) {
            $defined[$t[1]] ??= $i;
        }
        $used[$t[1]] ??= [$t[2], $i];
    }
    $borrowed = [];
    foreach ($used as $name => [$line, $at]) {
        if (!isset($defined[$name]) || $at < $defined[$name]) {
            $borrowed[$name] = $line;
        }
    }

    return $borrowed;
}

$t2Borrowed = [];
foreach (glob(KALETA_ROOT . '/tools/tests/unit/[0-9][0-9][0-9][0-9]-*.php') ?: [] as $t2File) {
    foreach (unit_borrowed_variables($t2File) as $t2Name => $t2Line) {
        $t2Borrowed[] = basename($t2File) . ':' . $t2Line . ' ' . $t2Name;
    }
}
check('3.59 TESTS-2: no unit file reads a variable it never sets (a variable of an earlier file is a fixture in fixtures.php)', $t2Borrowed, []);
// the guard itself: a borrowed variable is found, an assignment, a parameter, a foreach, a destructuring, an output argument and a static property are not
$t2Probe = (string) tempnam(sys_get_temp_dir(), 'unit');
file_put_contents($t2Probe, '<?php $a = 1; foreach ([1] as $k => $v) {} [$b, $c] = [1, 2]; preg_match("/x/", "x", $m); $f = fn (int $p): int => $p + $a; '
    . 'echo $a, $k, $v, $b, $c, $m[0], Foo::$bar, $f(1), $borrowed, $alsoBorrowed[0];');
check('3.59 TESTS-2: unit_borrowed_variables – finds what is only read, nothing that is set', unit_borrowed_variables($t2Probe), ['$borrowed' => 1, '$alsoBorrowed' => 1]);
// a read before the first assignment is borrowed too (alone it is undefined, in the full run it is an earlier file's value)
file_put_contents($t2Probe, "<?php\necho \$late;\n\$late = 1;\n[\$d, \$e] = [1, 2];\necho \$d, \$e, \$late;");
check('3.59 TESTS-2: unit_borrowed_variables – a variable read before its first assignment is borrowed', unit_borrowed_variables($t2Probe), ['$late' => 2]);
@unlink($t2Probe);

// every fixture is used by a unit file – a fixture nobody calls is dead code
preg_match_all('/^function (unit_[a-z0-9_]+)\(/m', (string) file_get_contents(KALETA_ROOT . '/tools/tests/unit/fixtures.php'), $t2Fixtures);
$t2Units = '';
foreach (glob(KALETA_ROOT . '/tools/tests/unit/[0-9][0-9][0-9][0-9]-*.php') ?: [] as $t2File) {
    $t2Units .= (string) file_get_contents($t2File);
}
check('3.59 TESTS-2: every fixture of fixtures.php is called by a unit file, and the replay of earlier files is gone', [
    array_values(array_filter($t2Fixtures[1], fn (string $f): bool => preg_match('/\b' . $f . '\(/', $t2Units) !== 1)), count($t2Fixtures[1]) >= 25,
    function_exists('unit_test_closure'), isset($GLOBALS['unitRunnerQuiet'])], [[], true, false, false]);

// a product file read through dirname(__DIR__, 3) is a source pin the 3.36 counter (unit_source_pins in bootstrap.php) cannot see:
// these five files are frozen as they are (0470 since 2.7; 1520, 1530, 1630 and 1640 took over the text an earlier file read for them
// until 3.59 – the pins were already invisible to the counter then). A new read of product text goes through KALETA_SYSTEM or
// KALETA_ROOT, so it counts against UNIT_SOURCE_PIN_CEILING – better still, test the behaviour.
$t2DirnameReads = [];
foreach (glob(KALETA_ROOT . '/tools/tests/unit/[0-9][0-9][0-9][0-9]-*.php') ?: [] as $t2File) {
    if (preg_match('~file_get_contents\(\s*dirname\(__DIR__,\s*3\)\s*\.\s*\'/(?:system|image|extensions|admin\.php|index\.php|install\.php)~', (string) file_get_contents($t2File)) === 1) {
        $t2DirnameReads[] = substr(basename($t2File), 0, 4);
    }
}
check('3.59 TESTS-2: no new product-file read through dirname(__DIR__, 3) – it would be a source pin the counter does not see', $t2DirnameReads, ['0470', '1520', '1530', '1630', '1640']);

// files that read variables of earlier files until 3.58 pass alone, in a process of their own; the child does not inherit
// KALETA_UNIT_LABELS, so a labelled run (T2 proof) does not list the checks of these four files twice
exec('env -u KALETA_UNIT_LABELS ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(KALETA_ROOT . '/tools/unit-tests.php') . ' 0410 1150 3340 5212 2>&1', $t2Output, $t2Exit);
check('3.59 TESTS-2: php tools/unit-tests.php 0410 1150 3340 5212 runs just those four files and passes', [$t2Exit, (bool) preg_match('/^  ok     jednotkové testy \((\d+);/m', implode("\n", $t2Output), $t2Ok),
    (int) ($t2Ok[1] ?? 0) > 20], [0, true, true]);
