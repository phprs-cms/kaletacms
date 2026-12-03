<?php

declare(strict_types=1);

/* ---------- 3.60 CORE-5 + ADMIN-1: when a class is split, no forwarding methods stay ---------- */
// The 3.47–3.60 splits left one-line forwards on Core\Applications, Quotes, Mailing… and on the admin modules Pages,
// Enquiries, Redirects and Settings; 3.60 pointed every caller at the class that does the work and deleted them. A structural
// rule over the tree (the token walk of unit 5660, not a [source-pin]): no public static method of Core or of an admin module
// is only a call of a method of another class with its own parameters, in order (private helpers aside) – except the few below, each with its reason.

/** class::method => why it stays */
const U5680_KEPT = [
    'Kaleta\Core\Quotes::afterResponse' => 'the index.php of 3.42–3.59 calls it after the response, also after the cron job "updates" installed the new files (unit 5522); until 4.1',
    'Kaleta\Core\Quotes::mayOpen' => 'a quote is opened by whoever may read prices – the rule has its own name, like Deals and Contacts',
    'Kaleta\Core\Prices::basketLabels' => 'the one Core door to Builder\Products, so Core\QuoteIntake stays below the Builder layer (unit 3100)',
    'Kaleta\Admin\Modules\Pages::emptyTrash' => 'Core\Scheduler of 3.60 and older calls it in the job "trash" – also after an update copied the new files (unit 5522); since 3.61 Core\PageTrash::purgeExpired; until 4.1',
    'Kaleta\Core\WebImport::path' => 'the web importer\'s name for the old-address rule of the WordPress importer',
];

/**
 * The static methods of one PHP file whose body is a single `return Other::m(...)` or `Other::m(...);` passing exactly the
 * method's own parameters in order (Other is not self, static or parent).
 *
 * @return list<string> Fqcn::method
 */
function u5680_forwards(string $file): array
{
    $tokens = array_values(array_filter(token_get_all((string) file_get_contents($file)), fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $text = static fn ($t): string => is_array($t) ? $t[1] : $t;
    $namespace = '';
    $class = '';
    $found = [];
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];
        if (is_array($t) && $t[0] === T_NAMESPACE) {
            $namespace = $text($tokens[$i + 1]);
        }
        if (is_array($t) && in_array($t[0], [T_CLASS, T_TRAIT], true) && $class === '' && is_array($tokens[$i + 1]) && $tokens[$i + 1][0] === T_STRING) {
            $class = $namespace . '\\' . $tokens[$i + 1][1];
        }
        if (!is_array($t) || $t[0] !== T_FUNCTION || !is_array($tokens[$i - 1] ?? null) || $tokens[$i - 1][0] !== T_STATIC
            || (is_array($tokens[$i - 2] ?? null) && $tokens[$i - 2][0] === T_PRIVATE)) { // a private helper is the class's own business
            continue;
        }
        $name = $text($tokens[$i + 1]);
        // the parameters: the variables between the parentheses, defaults left out
        $j = $i + 3;
        $depth = 1;
        $params = [];
        $skip = false;
        for (; $j < $count && $depth > 0; $j++) {
            $x = $tokens[$j];
            $depth += $x === '(' || $x === '[' ? 1 : ($x === ')' || $x === ']' ? -1 : 0);
            if ($x === '=' && $depth === 1) {
                $skip = true;
            } elseif ($x === ',' && $depth === 1) {
                $skip = false;
            } elseif (is_array($x) && $x[0] === T_VARIABLE && !$skip) {
                $params[] = (is_array($tokens[$j - 1]) && $tokens[$j - 1][0] === T_ELLIPSIS ? '...' : '') . $x[1];
            }
        }
        while ($j < $count && $tokens[$j] !== '{' && $tokens[$j] !== ';') {
            $j++;
        }
        if (($tokens[$j] ?? null) !== '{') {
            continue;
        }
        // the body: [return] Name :: method ( args ) ; }
        $k = $j + 1;
        if (is_array($tokens[$k]) && $tokens[$k][0] === T_RETURN) {
            $k++;
        }
        $target = $tokens[$k] ?? null;
        if (!is_array($target) || !in_array($target[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) || in_array(strtolower($target[1]), ['self', 'static', 'parent'], true)
            || !is_array($tokens[$k + 1] ?? null) || $tokens[$k + 1][0] !== T_DOUBLE_COLON || ($tokens[$k + 3] ?? null) !== '(') {
            continue;
        }
        $args = [];
        $arg = '';
        $depth = 1;
        for ($m = $k + 4; $m < $count && $depth > 0; $m++) {
            $x = $tokens[$m];
            $depth += $x === '(' || $x === '[' ? 1 : ($x === ')' || $x === ']' ? -1 : 0);
            if ($depth === 0 || ($x === ',' && $depth === 1)) {
                $args[] = $arg;
                $arg = '';
                continue;
            }
            $arg .= $text($x);
        }
        if ($args === ['']) {
            $args = [];
        }
        if (($tokens[$m] ?? null) === ';' && ($tokens[$m + 1] ?? null) === '}' && $args === $params) {
            $found[] = $class . '::' . $name;
        }
    }

    return $found;
}

$u5680Found = [];
foreach (['/src/Core', '/src/Admin/Modules'] as $u5680Dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . $u5680Dir, FilesystemIterator::SKIP_DOTS)) as $u5680File) {
        if ($u5680File->getExtension() === 'php') {
            array_push($u5680Found, ...u5680_forwards($u5680File->getPathname()));
        }
    }
}
sort($u5680Found);
$u5680Kept = array_keys(U5680_KEPT);
sort($u5680Kept);
check('3.60 CORE-5: no static method of Core or of an admin module only forwards to another class with its own parameters – callers name the class that does the work (the kept ones say why)',
    [array_values(array_diff($u5680Found, $u5680Kept)), array_values(array_diff($u5680Kept, $u5680Found))], [[], []]);

// the finder itself: it sees a forward and leaves alone a wrapper that adds an argument, a default or a step
$u5680Probe = (string) tempnam(sys_get_temp_dir(), 'u5680');
file_put_contents($u5680Probe, "<?php\nnamespace Probe;\nfinal class P\n{\n    public static function a(int \$x, string \$y = ''): int\n    {\n        return Other::a(\$x, \$y);\n    }\n"
    . "    public static function b(int \$x): void\n    {\n        Other::renamed(\$x);\n    }\n    public static function c(int \$x): int\n    {\n        return Other::c(\$x, 'section');\n    }\n"
    . "    public static function d(int \$x): int\n    {\n        return self::a(\$x);\n    }\n    public static function e(int \$x): int\n    {\n        \$x++;\n        return Other::e(\$x);\n    }\n}\n");
$u5680ProbeFound = u5680_forwards($u5680Probe);
unlink($u5680Probe);
check('3.60 CORE-5: the finder sees a forward (also under another name) and leaves alone one that adds an argument, calls its own class or does a step first',
    $u5680ProbeFound, ['Probe\P::a', 'Probe\P::b']);

// the "use X as Store" aliases of the facades are gone too: a class is named by its own name (or fully qualified)
$u5680Aliases = [];
foreach ([KALETA_SYSTEM, KALETA_ROOT . '/tools', KALETA_ROOT . '/extensions'] as $u5680Root) {
    if (!is_dir($u5680Root)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($u5680Root, FilesystemIterator::SKIP_DOTS)) as $u5680File) {
        if ($u5680File->getExtension() === 'php' && preg_match('/^use Kaleta\\\\[A-Za-z\\\\]+ as Store;$/m', (string) file_get_contents($u5680File->getPathname())) === 1) {
            $u5680Aliases[] = substr($u5680File->getPathname(), strlen(KALETA_ROOT) + 1);
        }
    }
}
check('3.60 CORE-5: no file imports a Kaleta class under the alias Store', $u5680Aliases, []);
