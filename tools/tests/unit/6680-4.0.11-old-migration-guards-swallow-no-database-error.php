<?php

declare(strict_types=1);

// 4.0.11: the catch-all guards "before the N.N migration" of the administration, the Claude tools and the background jobs
// no longer hide a real database error – every table they covered is in the baseline (Migration::BASELINE). A job or a data
// tool lets the error through; a status read for a chip or a card logs it and keeps the page; none stays silent.
use Kaleta\Core\AskClaude;
use Kaleta\Core\Db;
use Kaleta\Core\ErrorLog;
use Kaleta\Core\Notebook;
use Kaleta\Core\SocialDrafts;

/**
 * Every catch block of the product code whose comment says "before the N.N migration", as "file::function", by kind:
 * missing = only a missing table or column passes (Db::rethrowUnlessMissing / tableMissing), logged = every error passes
 * into the error log and the fallback is used, silent = every error is swallowed without a trace.
 *
 * @return array{silent: list<string>, logged: list<string>, missing: list<string>}
 */
function g4011_old_migration_guards(string $root, ?array $only = null): array
{
    $files = $only === null ? [$root . '/admin.php', $root . '/index.php', $root . '/install.php'] : array_map(fn (string $f): string => $root . '/' . $f, $only);
    foreach ($only === null ? ['system', 'extensions'] : [] as $dir) {
        if (!is_dir($root . '/' . $dir)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);
    $out = ['silent' => [], 'logged' => [], 'missing' => []];
    $phrase = '/before the \d+(?:\.\d+)+ migration/';
    foreach ($files as $file) {
        $source = is_file($file) ? (string) file_get_contents($file) : '';
        if ($only === null && preg_match($phrase, $source) !== 1) {
            continue;
        }
        $tokens = token_get_all($source);
        $count = count($tokens);
        $function = '';
        for ($i = 0; $i < $count; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_FUNCTION) {
                // a named function or method; a closure (function (App $app) …) keeps the name of the method around it
                for ($k = $i + 1; $k < $count && ($tokens[$k] === '&' || (is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE)); $k++);
                if ($k < $count && is_array($tokens[$k]) && $tokens[$k][0] === T_STRING) {
                    $function = $tokens[$k][1];
                }
            }
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_CATCH) {
                continue;
            }
            $header = '';
            for ($j = $i + 1; $j < $count && $tokens[$j] !== '{'; $j++) {
                $header .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            }
            $depth = 0;
            $body = '';
            for (; $j < $count; $j++) {
                $t = $tokens[$j];
                if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($t === '}') {
                    $depth--;
                }
                $body .= is_array($t) ? $t[1] : $t;
                if ($depth === 0) {
                    break;
                }
            }
            // $only: every catch of the listed files, with or without the comment, so that a silent one cannot hide by its wording
            if ($only === null && preg_match($phrase, $body) !== 1) {
                continue;
            }
            if ($only !== null && (preg_match('/\\\\(?:Throwable|Exception|PDOException)\b/', $header) !== 1 || preg_match('/\bthrow\b/', $body) === 1)) {
                continue; // a narrow catch (\RuntimeException…), or one that passes the error on
            }
            $kind = str_contains($body, 'rethrowUnlessMissing(') || str_contains($body, 'tableMissing(') ? 'missing'
                : (str_contains($body, 'ErrorLog::write(') ? 'logged' : 'silent');
            $out[$kind][] = substr($file, strlen($root) + 1) . '::' . $function;
        }
    }

    return $out;
}
$g4011 = g4011_old_migration_guards(KALETA_ROOT);
// the files of the 4.0.11 batch: administration, Claude tools, background jobs
$g4011Batch = ['system/src/Core/Booking.php', 'system/src/Core/PersonalData.php', 'system/src/Core/ClaudeConnection.php', 'system/src/Core/Notebook.php',
    'system/src/Core/SocialDrafts.php', 'system/src/Core/AskClaude.php', 'system/src/Core/Notifications.php'];
$g4011InBatch = fn (array $list): array => array_values(array_filter($list, fn (string $at): bool => in_array(explode('::', $at)[0], $g4011Batch, true)));
check('4.0.11: in the files of the batch no catch-all "before the N.N migration" swallows a database error silently – only Booking::services is left, it serves the website (the second batch)',
    $g4011InBatch($g4011['silent']), ['system/src/Core/Booking.php::services']);
check('4.0.11: … the decorative status reads log the error and keep the page (the Claude connection chip, the drafts box of a news item, the Ask Claude card)', $g4011['logged'], [
    'system/src/Core/AskClaude.php::routine', 'system/src/Core/ClaudeConnection.php::facts', 'system/src/Core/ClaudeConnection.php::facts', 'system/src/Core/ClaudeConnection.php::facts',
    'system/src/Core/SocialDrafts.php::forNews',
]);
check('4.0.11: … the personal-data search lets every error but a missing table through, so an erasure never reports success after skipping the bookings',
    in_array('system/src/Core/PersonalData.php::find', $g4011['missing'], true), true);
check('4.0.11: … elsewhere the silent catch-alls of that age are only those of the public website (the second batch; the list may only get shorter)',
    array_values(array_diff($g4011['silent'], [
        'system/src/Core/Booking.php::services', 'system/src/Core/Facts.php::all', 'system/src/Core/GoogleBusiness.php::reviews', 'system/src/Core/GoogleBusiness.php::forget',
        'system/src/Core/Hours.php::exceptions', 'system/src/Core/Hours.php::find', 'system/src/Core/Hours.php::proposed', 'system/src/Core/SearchData.php::report',
    ])), []);
// every catch-all of the batch files and of the screens and tools that call them, with or without the comment – so that a
// guard cannot hide from the check above by its wording (review of 4.0.11: SocialDrafts::find had no comment)
$g4011All = g4011_old_migration_guards(KALETA_ROOT, [...$g4011Batch, 'system/src/Admin/Modules/News.php', 'system/src/Admin/Modules/Bookings.php',
    'system/src/Mcp/Handlers/NotebookTools.php']);
check('4.0.11: … with or without the comment, the silent catch-alls left there are known (the list may only get shorter): the website reads of the second batch '
    . '(Booking::services, Booking::staff), the best-effort stamp of the last Claude call and the lookup of one post draft',
    $g4011All['silent'], ['system/src/Core/Booking.php::services', 'system/src/Core/Booking.php::staff', 'system/src/Core/ClaudeConnection.php::stamp', 'system/src/Core/SocialDrafts.php::find']);
check('4.0.11: … and the screens keep their page when a housekeeping or draft step fails – the news form, the Bookings list and delete_notebook_entry log it',
    array_values(array_intersect(['system/src/Admin/Modules/Bookings.php::actionList', 'system/src/Admin/Modules/News.php::form', 'system/src/Mcp/Handlers/NotebookTools.php::toolDeleteNotebookEntry'], $g4011All['logged'])),
    ['system/src/Admin/Modules/Bookings.php::actionList', 'system/src/Admin/Modules/News.php::form', 'system/src/Mcp/Handlers/NotebookTools.php::toolDeleteNotebookEntry']);

/** @return array{silent: list<string>, logged: list<string>, missing: list<string>} the guard over a temporary tree with one block of each kind and one newer guard */
function g4011_probe(): array
{
    $dir = sys_get_temp_dir() . '/kaleta-g4011-' . bin2hex(random_bytes(4));
    mkdir($dir . '/system', 0o777, true);
    file_put_contents($dir . '/system/probe.php', "<?php\nfunction a() { try { f(); } catch (\\Throwable) { return []; // before the 2.15 migration\n} }\n"
        . "function b() { try { f(); } catch (\\PDOException \$e) { Db::rethrowUnlessMissing(\$e); return []; // before the 3.25 migration\n} }\n"
        . "function c() { try { f(); } catch (\\PDOException \$e) { Db::rethrowUnlessMissing(\$e); return []; // before migration 0148\n} }\n"
        . "function d() { try { f(); } catch (\\Throwable \$e) { ErrorLog::write(ErrorLog::exception(\$e)); return null; // before the 2.17 migration\n} }\n"
        . "function e() { \$f = function (App \$app) { return 1; }; try { f(); } catch (\\Throwable) { return []; // before the 2.16 migration\n} }\n");
    $found = g4011_old_migration_guards($dir);
    unlink($dir . '/system/probe.php');
    rmdir($dir . '/system');
    rmdir($dir);

    return $found;
}
check('4.0.11: … and the guard tells a silent catch-all from a logged one and a missing-only one, leaves a 4.x guard ("before migration 0148") alone and names a catch after a closure by its method',
    g4011_probe(), ['silent' => ['system/probe.php::a', 'system/probe.php::e'], 'logged' => ['system/probe.php::d'], 'missing' => ['system/probe.php::b']]);

// behaviour: a failing read – here a database without the table (SQLite says "no such table", which is not the MySQL
// "missing table" of Db::tableMissing, so it stands for any database failure)
$g4011Db = new Db('sqlite::memory:', '', '');
$g4011Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
(new ReflectionProperty($g4011Db, 'pdo'))->setValue($g4011Db, $g4011Pdo);
$g4011Fails = function (callable $read): bool {
    try {
        $read();

        return false;
    } catch (PDOException) {
        return true;
    }
};
check('4.0.11: the notebook throws a database error, it does not answer "no notes"',
    [$g4011Fails(fn () => Notebook::all($g4011Db))], [true]);
$g4011Log = sys_get_temp_dir() . '/kaleta-g4011-' . bin2hex(random_bytes(4)) . '.log';
ErrorLog::$path = $g4011Log;
$g4011Kept = [SocialDrafts::forNews($g4011Db, 1), AskClaude::routine($g4011Db), Notebook::summary($g4011Db)];
$g4011Lines = is_file($g4011Log) ? (array) file($g4011Log, FILE_IGNORE_NEW_LINES) : [];
check('4.0.11: … the drafts box of a news item, the Ask Claude card and the notebook line of site_info keep their page, and each failure is one line of the error log',
    [$g4011Kept, count($g4011Lines), count(array_filter($g4011Lines, fn (string $l): bool => str_contains($l, 'PDOException')))], [[[], null, ['count' => 0, 'pinned' => []]], 3, 3]);
ErrorLog::$path = null;
@unlink($g4011Log);
$g4011Pdo->exec("CREATE TABLE ka_notebook (id INTEGER PRIMARY KEY, topic TEXT, title TEXT, text TEXT, pinned INTEGER, access TEXT DEFAULT '', updated_at TEXT)");
$g4011Pdo->exec("CREATE TABLE ka_agent_schedules (id INTEGER PRIMARY KEY, cadence TEXT, day INTEGER, time TEXT, next_due TEXT NULL, active INTEGER, task TEXT)");
check('4.0.11: … and with the tables there an empty notebook and no schedule read as before', [Notebook::summary($g4011Db), Notebook::all($g4011Db), AskClaude::routine($g4011Db)],
    [['count' => 0, 'pinned' => []], [], null]);
