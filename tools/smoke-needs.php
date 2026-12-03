<?php

declare(strict_types=1);

/**
 * Kaleta – what a partial smoke run needs besides the sections it selected (3.45, code-quality step 7; tools/test.sh ONLY= / FROM=).
 *
 *   php tools/smoke-needs.php <smoke dir> <selected section file>…
 *
 * For every helper function a section in the run calls (a "name() {" line elsewhere, called at a command position) and every
 * upper-case shell variable it reads ($NAME, ${NAME…}) that nothing in the run assigns, the last earlier section that defines
 * it joins the run – and, in turn, what that section needs. Static and approximate: state an earlier section left in the database is not seen.
 * 3.61 (TESTS-1): a helper of lib.sh is defined before every section, so it never pulls in a section – but the variables its
 * body reads count as read by the section that calls it (and by what it calls in lib.sh).
 * Prints one line per added section: "<file> <name>,<name>…".
 */
if (PHP_SAPI !== 'cli' || $argc < 2) {
    fwrite(STDERR, "usage: php tools/smoke-needs.php <smoke dir> <section file>…\n");
    exit(2);
}

$dir = rtrim($argv[1], '/');
$all = array_map('basename', glob($dir . '/[0-9][0-9][0-9][0-9]-*.sh') ?: []);
sort($all);
$texts = [];
$functions = []; // file => [name => true]
$variables = []; // file => [NAME => true]
foreach ($all as $file) {
    $texts[$file] = $text = (string) file_get_contents("$dir/$file");
    preg_match_all('/^([a-z_][a-z0-9_]*)\(\) *\{/m', $text, $m);
    $functions[$file] = array_fill_keys($m[1], true);
    preg_match_all('/(?:^|[;&|{(`]|\b(?:then|do|else|local|export|readonly))[ \t]*([A-Z_][A-Z0-9_]*)(?:\[[^\]]*\])?\+?=/m', $text, $m);
    preg_match_all('/\b(?:for|read(?: -[a-z]+)*)[ \t]+([A-Z_][A-Z0-9_]*)\b/', $text, $m2);
    $variables[$file] = array_fill_keys(array_merge($m[1], $m2[1]), true);
}
// what the suite itself defines: bootstrap.sh, lib.sh and test.sh (WORK, ROOT, B, JAR, ERRORS…)
$lib = is_file($dir . '/lib.sh') ? (string) file_get_contents($dir . '/lib.sh') : '';
$suite = (string) file_get_contents($dir . '/bootstrap.sh') . $lib . (string) file_get_contents(dirname($dir, 2) . '/test.sh');
preg_match_all('/(?:^|[;&|{(`]|\b(?:then|do|else|local|export|readonly))[ \t]*([A-Z_][A-Z0-9_]*)(?:\[[^\]]*\])?\+?=/m', $suite, $m);
$suiteVariables = array_fill_keys($m[1], true);

$calls = '/(?:^|[;&|{(`!])[ \t]*(?:(?:then|do|else|elif|if|while|until|!)[ \t]+)*([a-z_][a-z0-9_]*)\b(?!\()/m';
$libBodies = []; // name => its text up to the next helper of lib.sh
preg_match_all('/^([a-z_][a-z0-9_]*)\(\) *\{/m', $lib, $m, PREG_OFFSET_CAPTURE);
foreach ($m[1] as $i => [$name, $at]) {
    $libBodies[$name] = substr($lib, $at, ($m[0][$i + 1][1] ?? strlen($lib)) - $at);
}
// a section's text with the bodies of the lib.sh helpers it calls, directly or through another helper
$withLib = static function (string $text) use ($calls, $libBodies): string {
    $seen = [];
    $todo = [$text];
    while ($todo !== []) {
        preg_match_all($calls, array_shift($todo), $found);
        foreach (array_unique($found[1]) as $name) {
            if (isset($libBodies[$name]) && !isset($seen[$name])) {
                $seen[$name] = true;
                $todo[] = $libBodies[$name];
            }
        }
    }

    return $text . implode('', array_intersect_key($libBodies, $seen));
};

$run = array_fill_keys(array_values(array_intersect($all, array_map('basename', array_slice($argv, 2)))), true);
$queue = array_keys($run);
$added = [];
while ($queue !== []) {
    $file = array_shift($queue);
    $text = $withLib($texts[$file]);
    $wanted = [];
    preg_match_all($calls, $text, $m);
    foreach (array_unique($m[1]) as $name) {
        $wanted[] = ['f', $name];
    }
    preg_match_all('/\$\{?([A-Z_][A-Z0-9_]*)/', $text, $m);
    foreach (array_unique($m[1]) as $name) {
        if (!isset($variables[$file][$name]) && !isset($suiteVariables[$name])) {
            $wanted[] = ['v', $name];
        }
    }
    foreach ($wanted as [$kind, $name]) {
        $table = $kind === 'f' ? $functions : $variables;
        $inRun = false;
        foreach (array_keys($run) as $other) {
            if (isset($table[$other][$name]) && strcmp($other, $file) <= 0) {
                $inRun = true;
                break;
            }
        }
        if ($inRun) {
            continue;
        }
        $by = null;
        foreach ($all as $candidate) { // the last earlier section that defines it
            if (strcmp($candidate, $file) >= 0) {
                break;
            }
            if (isset($table[$candidate][$name])) {
                $by = $candidate;
            }
        }
        if ($by === null) {
            continue; // not a helper of the suite (a shell built-in, a program, an environment variable)
        }
        $added[$by][$name] = true;
        if (!isset($run[$by])) {
            $run[$by] = true;
            $queue[] = $by;
        }
    }
}
ksort($added);
foreach ($added as $by => $names) {
    echo $by . ' ' . implode(',', array_keys($names)) . "\n";
}
