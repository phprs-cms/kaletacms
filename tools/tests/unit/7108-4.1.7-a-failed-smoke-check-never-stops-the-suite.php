<?php

declare(strict_types=1);

// 4.1.7: the suites run with "set -euo pipefail", so a hint of a failed check (grep, diff) that finds nothing would end the
// whole run before the failure is counted. Such a hint ends with "|| true".

/** The commands of a piece of shell between its top-level ";" and line ends (quotes and $( ) kept whole). */
$commands7108 = function (string $shell): array {
    $out = [''];
    $depth = 0;
    $quote = '';
    for ($i = 0, $n = strlen($shell); $i < $n; $i++) {
        $c = $shell[$i];
        if ($c === '\\' && $quote !== "'") {
            $out[array_key_last($out)] .= $c . ($shell[++$i] ?? '');
            continue;
        }
        if ($quote === "'") {
            $quote = $c === "'" ? '' : $quote;
        } elseif ($c === "'" && $quote === '') {
            $quote = "'";
        } elseif ($c === '"' && $depth === 0) {
            $quote = $quote === '"' ? '' : '"';
        } elseif (($c === '(' && ($shell[$i - 1] ?? '') === '$') || ($depth > 0 && $c === '(')) {
            $depth++;
        } elseif ($c === ')' && $depth > 0) {
            $depth--;
        } elseif (($c === ';' || $c === "\n") && $quote === '' && $depth === 0) {
            $out[] = '';
            continue;
        }
        $out[array_key_last($out)] .= $c;
    }

    return array_values(array_filter(array_map('trim', $out), fn (string $x): bool => $x !== ''));
};

/** Commands of failure branches that may end the run: between the message and ERRORS, unguarded. @return list<string> */
$unguarded7108 = function (string $source) use ($commands7108): array {
    $found = [];
    $from = 0;
    while (($end = strpos($source, 'ERRORS=$((ERRORS', $from)) !== false) {
        $start = strrpos(substr($source, 0, $end), 'echo "  CHYBA');
        if ($start !== false && $start >= $from) {
            foreach (array_slice($commands7108(substr($source, $start, $end - $start)), 1) as $command) {
                // grep, diff and cmp end with 1 when they find nothing or a difference, and pipefail passes it through a pipe
                if (preg_match('/(^|\| *)(grep|diff|cmp)\b/', $command) && !preg_match('/\|\| (true|:)( \})?$| && \w+=/', $command)) {
                    $found[] = $command;
                }
            }
        }
        $from = $end + 16;
    }

    return $found;
};

check('4.1.7 the rail sees an unguarded hint and leaves a guarded one', $unguarded7108(
    'a || { echo "  CHYBA  x; $(grep -c "q;r" f)"; grep -o "p;q" f | head -1; ERRORS=$((ERRORS+1)); }' . "\n"
    . 'b || { echo "  CHYBA  y"; grep z f || true; ERRORS=$((ERRORS+1)); }',
), ['grep -o "p;q" f | head -1']);

$files7108 = [...(glob(KALETA_ROOT . '/tools/tests/smoke/*.sh') ?: []), ...(glob(KALETA_ROOT . '/tools/test*.sh') ?: [])];
$hints7108 = [];
$long7108 = [];
foreach ($files7108 as $file7108) {
    $source7108 = (string) file_get_contents($file7108);
    foreach ($unguarded7108($source7108) as $command7108) {
        $hints7108[] = basename($file7108) . ': ' . $command7108;
    }
    // the grep of macOS ends with an error for a repetition above 255 (also in -E and in {n,})
    foreach (preg_split('/\n/', $source7108) ?: [] as $number7108 => $line7108) {
        if (preg_match('/\bgrep\b/', $line7108) && preg_match_all('/\\\\?\{(\d*),?(\d*)\\\\?\}/', $line7108, $m7108) && max(0, ...array_map(intval(...), [...$m7108[1], ...$m7108[2]])) > 255) {
            $long7108[] = basename($file7108) . ':' . ($number7108 + 1);
        }
    }
}
check('4.1.7 no hint of a failed check can end the run (end it with "|| true")', $hints7108, []);
check('4.1.7 no grep repeats more than 255 times (macOS refuses it)', $long7108, []);
