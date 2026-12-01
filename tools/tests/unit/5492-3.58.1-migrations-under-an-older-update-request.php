<?php
/**
 * 3.58.1: a data migration (system/sql/migrace/*.php) runs inside the update request of the release a site updates FROM –
 * Core\Updater::install of that release calls its own Migration::apply with its own Db, loaded before the new files were
 * written. A method the new Db has and the old one does not is "Call to undefined method", the update rolls back and the
 * site cannot update at all (a 3.12.1 site and 0106 calling Db::tableName(), which came in 3.15).
 *
 * So a migration calls only the methods of Db that every 3.x release has (the Db of 3.0.0); anything newer it writes itself
 * (0106: trim($db->sql('{table}'), '`') for the physical name; 0120, 0134, 0135, 0139: their own check of a missing table).
 * A new class a migration calls is autoloaded from the new files, but it gets the old Db too – such calls stay behind the
 * existing guards (Migration::DATA, method_exists, KALETA_MIGRATION_AS_OLD_CODE). tools/test-update.sh FROM=v3.12.1 plays it for real.
 */

declare(strict_types=1);

/** the public methods of Core\Db in 3.0.0 (also 2.0.0 and, plus a few, 3.12.1) – the oldest Db an update request may hand a migration */
$dbOf300 = ['all', 'delete', 'fromConfig', 'insert', 'one', 'pairs', 'pdo', 'run', 'sql', 'transaction', 'update', 'value'];
$tooNew = [];
foreach (glob(dirname(__DIR__, 3) . '/system/sql/migrace/*.php') ?: [] as $file) {
    $code = implode('', array_map(static fn (array|string $t): string => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t,
        token_get_all((string) file_get_contents($file)))); // the comments name Db::tableName() and the like on purpose
    preg_match_all('/(?:\$db->|(?<![\w\\\\])Db::)([a-zA-Z_]\w*)\s*\(/', $code, $m);
    foreach (array_unique($m[1]) as $method) {
        if (!in_array($method, $dbOf300, true)) {
            $tooNew[] = basename($file) . ': ' . $method;
        }
    }
}
check('3.58.1 a data migration calls only methods of Db that the update request of every 3.x release has (Db of 3.0.0)', $tooNew, []);
check('3.58.1 every method of the Db of 3.0.0 still exists (a migration relies on them)',
    array_values(array_filter($dbOf300, static fn (string $method): bool => !method_exists(\Kaleta\Core\Db::class, $method))), []);

/*
 * 3.59: the same lesson for Settings and for every class the old update request has loaded before it runs a migration. The
 * $settings a migration gets is that release's Settings; Core\Migration (the one that runs the file), Core\Db, Core\Html and
 * the classes Updater::install had used by then are its own too. Nothing holds a site to a newer starting release (the
 * Updater checks no minimum, test-update.sh takes any FROM), so the members a migration may count on are those of 3.0.0:
 * a static reference to anything newer is "Call to undefined method" or "Undefined constant" under an older release's
 * request, and it sits behind a guard:
 * - a method_exists / property_exists / defined / class_exists call that names the member and is not negated, in the same
 *   statement or in the condition of a block around it, or
 * - the gate of 0134 and 0144: at the top level of the migration's function `$current = … && in_array(<name>, …Migration::DATA…) …`
 *   (conjuncts joined by && only, the in_array not negated – only the Migration class of the release that lists the migration
 *   holds its name) and then `if (!$current) { … return; }`; everything after that block counts as current code.
 *   KALETA_MIGRATION_AS_OLD_CODE alone is never a gate: only tools/test-migrations.sh defines it, never a real older update request.
 * Known limit of a token reading: an early return behind a negated check (`if (!method_exists(…)) { return; }`) is not read as
 * a guard – such a migration has to use one of the two forms above.
 */
/** the public methods of Core\Settings in 3.0.0 (3.12.1 has the same) */
$settingsOf300 = ['bool', 'db', 'get', 'int', 'set'];
/**
 * the public members in 3.0.0 (git show v3.0.0; 3.12.1 has all of them and more) of the classes an older update request has
 * loaded when Migration::apply runs a data migration: App, Db, Settings, Migration; Html (the editor and the views); what
 * Updater::install and runInBackground call before the copy (Signature, Language, Demo, Backup, Events, Mail)
 */
$loadedOf300 = [
    'App' => ['__construct', 'applyTimezone', 'auth', 'boot', 'db', 'debug', 'newsItemUrl', 'settings', 'url'],
    'Backup' => ['FOLDER', 'create', 'createAutomatic', 'listAll', 'path', 'restore'],
    'Db' => ['__construct', 'all', 'delete', 'fromConfig', 'insert', 'one', 'pairs', 'pdo', 'run', 'sql', 'transaction', 'update', 'value'],
    'Demo' => ['account', 'active', 'blocksAdmin', 'blocksSetting', 'configure', 'dir', 'refusal', 'reset', 'secondsToReset', 'snapshot'],
    'Events' => ['KEEP_DAYS', 'SEVERITIES', 'TYPES', 'lastId', 'problems', 'prune', 'record', 'since'],
    'Html' => ['forUser', 'safe'],
    'Language' => ['ADMIN_LANGUAGES', 'AVAILABLE', 'CODES', 'additional', 'code', 'column', 'defaults', 'intlLocale', 'ofContent', 'published', 'runWith', 'set',
        'setSite', 'siteColumn', 't'],
    'Mail' => ['$error', 'close', 'deliverNow', 'processQueue', 'send'],
    'Migration' => ['DATA', 'apply', 'files', 'latest', 'pending', 'safe', 'statements', 'writeError'],
    'Settings' => ['DEFAULTS', 'PER_LANGUAGE', '__construct', 'bool', 'db', 'get', 'int', 'set'],
    'Signature' => ['id', 'isValid', 'keys', 'packageMessage'],
];
/** the offset of the bracket that closes the one at $open ($shape has its strings blanked, so `{table}` in SQL does not count) */
$close = static function (string $shape, int $open): int {
    $pair = ['(' => ')', '{' => '}'][$shape[$open]] ?? '';
    for ($i = $open, $depth = 0, $n = strlen($shape); $i < $n; $i++) {
        if ($shape[$i] === $shape[$open]) {
            $depth++;
        } elseif ($shape[$i] === $pair && --$depth === 0) {
            return $i;
        }
    }

    return $n;
};
$depthAt = static fn (string $shape, int $at): int => substr_count($shape, '{', 0, $at) - substr_count($shape, '}', 0, $at);
/** the conjuncts of an expression joined by && at its own level, or null when anything else joins it there (||, or, ?:, =) */
$conjuncts = static function (string $shape): ?array {
    $parts = [];
    $from = 0;
    for ($i = 0, $depth = 0, $n = strlen($shape); $i < $n; $i++) {
        $ch = $shape[$i];
        if ($ch === '(' || $ch === '[' || $ch === '{') {
            $depth++;
        } elseif ($ch === ')' || $ch === ']' || $ch === '}') {
            $depth--;
        } elseif ($depth === 0 && substr($shape, $i, 2) === '&&') {
            $parts[] = [$from, $i - $from];
            $from = $i + 2;
            $i++;
        } elseif ($depth === 0 && (substr($shape, $i, 2) === '||' || $ch === '?' || preg_match('/\G\b(?:or|xor|and)\b/i', $shape, $none, 0, $i) === 1)) {
            return null;
        }
    }
    $parts[] = [$from, strlen($shape) - $from];

    return $parts;
};
/** the offset past the gate of a migration (PHP_INT_MAX when it has none): `$x = … && in_array(…Migration::DATA…) …;` then `if (!$x) { … return; }` */
$gateEnd = static function (string $code, string $shape) use ($close, $depthAt, $conjuncts): int {
    preg_match_all('/\bif\s*\(/', $shape, $ifs, PREG_OFFSET_CAPTURE);
    foreach ($ifs[0] as [$head, $at]) {
        $open = $at + strlen($head) - 1;
        $end = $close($shape, $open);
        $brace = $end + 1 + strspn($shape, " \t\r\n", $end + 1);
        if ($depthAt($shape, $at) !== 1 || ($shape[$brace] ?? '') !== '{'
            || preg_match('/^\s*!\s*\$(\w+)\s*$/', substr($shape, $open + 1, $end - $open - 1), $var) !== 1) {
            continue;
        }
        // the last assignment of that variable before the `if`, at the top level of the function
        preg_match_all('/\$' . $var[1] . '\s*=(?![=>])/', substr($shape, 0, $at), $assignments, PREG_OFFSET_CAPTURE);
        $assignment = end($assignments[0]);
        if ($assignment === false || $depthAt($shape, $assignment[1]) !== 1) {
            continue;
        }
        $from = $assignment[1] + strlen($assignment[0]);
        $semicolon = strpos($shape, ';', $from);
        if ($semicolon === false || $semicolon > $at) {
            continue;
        }
        $parts = $conjuncts(substr($shape, $from, $semicolon - $from));
        $current = false;
        foreach ($parts ?? [] as [$p, $length]) {
            $part = trim(substr($shape, $from + $p, $length));
            // a whole conjunct `in_array(…, …Migration::DATA…)`, not negated
            if (preg_match('/^in_array\s*\(/', $part, $call) === 1 && $close($part, strlen($call[0]) - 1) === strlen($part) - 1
                && preg_match('/(?<![\w\\\\])(?:\\\\?Kaleta\\\\Core\\\\)?Migration::DATA\b/', $part) === 1) {
                $current = true;
            }
        }
        $blockEnd = $close($shape, $brace);
        preg_match_all('/\breturn\b/', substr($shape, $brace, $blockEnd - $brace), $returns, PREG_OFFSET_CAPTURE);
        if ($current && array_filter($returns[0], static fn (array $r): bool => $depthAt($shape, $brace + $r[1]) === 2) !== []) {
            return $blockEnd;
        }
    }

    return PHP_INT_MAX;
};
/** what of a migration's source reaches a member newer than 3.0.0 without a guard ($label names the migration in the list) */
$unguardedIn = static function (string $source, string $label) use ($settingsOf300, $loadedOf300, $close, $gateEnd): array {
    // $code without comments, $shape the same with the contents of strings blanked (same offsets)
    $code = $shape = '';
    foreach (token_get_all($source) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $text = is_array($t) ? $t[1] : $t;
        $code .= $text;
        $shape .= is_array($t) && in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) ? str_repeat(' ', strlen($text)) : $text;
    }
    $gate = $gateEnd($code, $shape); // past the gate's block only the current release runs
    // what guards an offset: its own statement (from the previous ; { or } to the next ;) and the head of every block around
    // it (the condition of `if (method_exists(…)) {`) – as [code, shape] pieces
    $pieces = static function (int $at) use ($code, $shape): array {
        $from = static fn (int $i): int => max((int) strrpos(substr($shape, 0, $i), ';'), (int) strrpos(substr($shape, 0, $i), '{'), (int) strrpos(substr($shape, 0, $i), '}'));
        $end = strpos($shape, ';', $at);
        $ranges = [[$from($at), ($end === false ? strlen($shape) : $end) - $from($at)]];
        for ($i = $at - 1, $depth = 0; $i >= 0; $i--) {
            if ($shape[$i] === '}') {
                $depth++;
            } elseif ($shape[$i] === '{' && $depth-- === 0) {
                $ranges[] = [$from($i), $i - $from($i)];
                $depth = 0;
            }
        }

        return array_map(static fn (array $r): array => [substr($code, $r[0], $r[1]), substr($shape, $r[0], $r[1])], $ranges);
    };
    // a guard: a check that is not negated and names the member among its own arguments
    $guarded = static function (int $at, string $member) use ($gate, $pieces, $close): bool {
        if ($at > $gate) {
            return true;
        }
        foreach ($pieces($at) as [$text, $textShape]) {
            preg_match_all('/\b(?:method_exists|property_exists|defined|class_exists)\s*\(/', $textShape, $calls, PREG_OFFSET_CAPTURE);
            foreach ($calls[0] as [$call, $c]) {
                if (str_ends_with(rtrim(substr($textShape, 0, $c)), '!')) {
                    continue; // a negated check guards the other branch
                }
                $open = $c + strlen($call) - 1;
                if (preg_match('/\'[^\']*\b' . preg_quote(ltrim($member, '$'), '/') . '\'/', substr($text, $open, $close($textShape, $open) - $open)) === 1) {
                    return true;
                }
            }
        }

        return false;
    };
    $found = [];
    preg_match_all('/\$settings->([a-zA-Z_]\w*)\s*\(/', $shape, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as [$method, $at]) {
        if (!in_array($method, $settingsOf300, true) && !$guarded($at, $method)) {
            $found[] = $label . ': $settings->' . $method . '()';
        }
    }
    preg_match_all('/(?<![\w\\\\])(?:\\\\?Kaleta\\\\Core\\\\)?(' . implode('|', array_keys($loadedOf300)) . ')::(\$?[A-Za-z_]\w*)/', $shape, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($m as [, [$class], [$member, $at]]) {
        if ($member !== 'class' && !in_array($member, $loadedOf300[$class], true) && !$guarded($at, $member)) {
            $found[] = $label . ': ' . $class . '::' . $member;
        }
    }

    return $found;
};
$unguarded = [];
foreach (glob(dirname(__DIR__, 3) . '/system/sql/migrace/*.php') ?: [] as $file) {
    array_push($unguarded, ...$unguardedIn((string) file_get_contents($file), basename($file)));
}
sort($unguarded);
check('3.59 a data migration calls only methods of Settings that every 3.x has (3.0.0), and reaches anything newer of a class an older update request has loaded only behind a guard',
    $unguarded, []);
// the checker itself: a gate that a real older update request does not close is no gate (3.59 review)
$fixture = static fn (string $body): string => "<?php\nreturn static function (\\Kaleta\\Core\\Db \$db, \\Kaleta\\Core\\Settings \$settings): void {\n    \$name = '9999-fixture';\n"
    . $body . "\n    \$settings->forLanguage('x');\n};\n";
check('3.59 review: the checker reports a newer call behind a gate on KALETA_MIGRATION_AS_OLD_CODE alone, a reversed or negated Migration::DATA, or one joined by ||', [
    'old-code constant' => $unguardedIn($fixture('    if (defined("KALETA_MIGRATION_AS_OLD_CODE")) { return; }'), 'f'),
    'reversed if' => $unguardedIn($fixture('    if (in_array($name, \Kaleta\Core\Migration::DATA, true)) { return; }'), 'f'),
    'negated in_array' => $unguardedIn($fixture('    $current = !in_array($name, \Kaleta\Core\Migration::DATA, true);' . "\n    if (!\$current) { return; }"), 'f'),
    'joined by ||' => $unguardedIn($fixture('    $current = defined(\'KALETA_MIGRATION_AS_OLD_CODE\') || in_array($name, \Kaleta\Core\Migration::DATA, true);' . "\n    if (!\$current) { return; }"), 'f'),
    'constant only' => $unguardedIn($fixture('    $current = !defined(\'KALETA_MIGRATION_AS_OLD_CODE\');' . "\n    if (!\$current) { return; }"), 'f'),
    'no return' => $unguardedIn($fixture('    $current = in_array($name, \Kaleta\Core\Migration::DATA, true);' . "\n    if (!\$current) { \$settings->set('a', '1'); }"), 'f'),
], array_fill_keys(['old-code constant', 'reversed if', 'negated in_array', 'joined by ||', 'constant only', 'no return'], ['f: $settings->forLanguage()']));
check('3.59 review: the checker accepts the gate of 0134 and 0144 and a non-negated method_exists on the member', [
    $unguardedIn($fixture('    $current = !defined(\'KALETA_MIGRATION_AS_OLD_CODE\') && in_array($name, \Kaleta\Core\Migration::DATA, true)'
        . "\n        && class_exists(\\Kaleta\\Core\\SealedFiles::class);\n    if (!\$current) {\n        \$settings->set('a', '1');\n\n        return;\n    }"), 'f'),
    $unguardedIn("<?php\nreturn static function (\\Kaleta\\Core\\Db \$db, \\Kaleta\\Core\\Settings \$settings): void {\n"
        . "    if (method_exists(\$settings, 'forLanguage')) {\n        \$settings->forLanguage('x');\n    }\n};\n", 'f'),
], [[], []]);
check('3.59 every member of those classes in 3.0.0 that the migrations rely on still exists (Settings::bool…set, Migration::DATA and apply)', array_values(array_filter([
    ...array_map(static fn (string $m): string => 'Settings::' . $m, array_filter($settingsOf300, static fn (string $m): bool => !method_exists(\Kaleta\Core\Settings::class, $m))),
    ...array_map(static fn (string $m): string => 'Migration::' . $m, array_filter(['DATA', 'apply'], static fn (string $m): bool => !defined(\Kaleta\Core\Migration::class . '::' . $m) && !method_exists(\Kaleta\Core\Migration::class, $m))),
])), []);
