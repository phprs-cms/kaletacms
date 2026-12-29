<?php

declare(strict_types=1);

use Kaleta\Admin\Kernel;
use Kaleta\Admin\LogLinks;
use Kaleta\Admin\LogNames;
use Kaleta\Admin\LogTwins;
use Kaleta\Mcp\Catalog;
use Kaleta\Mcp\Translator;

/* ---------- 4.7.0: every action of the change log has a name; links and folded rows only by what the row itself says ---------- */
$cl470Actions = []; // "area/action" => where it is written
// 1. rows written directly: ChangeLog::write($app, area, action, …) and ChangeLog::system(…) with a literal action
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_ROOT . '/system', FilesystemIterator::SKIP_DOTS)) as $cl470File) {
    if ($cl470File->getExtension() !== 'php' || !str_contains($cl470Source = (string) file_get_contents($cl470File->getPathname()), 'ChangeLog::')) {
        continue;
    }
    $cl470Tokens = array_values(array_filter(token_get_all($cl470Source), fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($cl470Tokens as $cl470I => $cl470Token) {
        if (!is_array($cl470Token) || !str_ends_with($cl470Token[1], 'ChangeLog') || ($cl470Tokens[$cl470I + 1][1] ?? '') !== '::' || !in_array($cl470Tokens[$cl470I + 2][1] ?? '', ['write', 'system'], true)) {
            continue;
        }
        $cl470Args = [[]];
        $cl470Depth = 0;
        for ($cl470J = $cl470I + 4; isset($cl470Tokens[$cl470J]); $cl470J++) {
            $cl470T = is_array($cl470Tokens[$cl470J]) ? $cl470Tokens[$cl470J][1] : $cl470Tokens[$cl470J];
            if ($cl470Depth === 0 && $cl470T === ')') {
                break;
            }
            $cl470Depth += in_array($cl470T, ['(', '['], true) ? 1 : (in_array($cl470T, [')', ']'], true) ? -1 : 0);
            if ($cl470Depth === 0 && $cl470T === ',') {
                $cl470Args[] = [];
                continue;
            }
            $cl470Args[count($cl470Args) - 1][] = $cl470Tokens[$cl470J];
        }
        // every whole text in the argument ("$on ? 'a' : 'b'" has two); a text glued to a variable is a beginning, listed below
        $cl470Compared = fn ($t): bool => in_array($t, ['[', '('], true) || (is_array($t) && in_array($t[0], [T_IS_IDENTICAL, T_IS_NOT_IDENTICAL], true)); // "$x['key'] === 'value' ?" is no name
        $cl470Texts = fn (array $arg): array => in_array('.', $arg, true) ? [] : array_map(fn (array $t): string => stripslashes(substr($t[1], 1, -1)),
            array_filter($arg, fn ($t, int $i): bool => is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && !$cl470Compared($arg[$i - 1] ?? null), ARRAY_FILTER_USE_BOTH));
        $cl470Area = array_values($cl470Texts($cl470Args[1] ?? []))[0] ?? '';
        foreach ($cl470Texts($cl470Args[2] ?? []) as $cl470Action) {
            $cl470Actions[$cl470Area . '/' . $cl470Action] = $cl470File->getFilename() . ':' . $cl470Token[2];
        }
    }
}
$cl470Written = count($cl470Actions);
// 2. rows the kernel writes: the area and the action of every POST screen
foreach (Kernel::MODULES as $cl470Class) {
    foreach ((new ReflectionClass($cl470Class))->getMethods() as $cl470Method) {
        $cl470Lines = array_slice((array) file((string) $cl470Method->getFileName()), $cl470Method->getStartLine() - 1, $cl470Method->getEndLine() - $cl470Method->getStartLine() + 1);
        if (str_starts_with($cl470Method->name, 'action') && preg_match('/isPost\(|->post\w*\(/', implode('', $cl470Lines))) {
            $cl470Actions[$cl470Class::IDENT . '/' . strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', substr($cl470Method->name, 6)))] = $cl470Class;
        }
    }
}
// 3. the writing tools of Claude, under both names the log has for them
foreach (Catalog::TOOLS as $cl470Tool => $cl470Row) {
    foreach ($cl470Row[0] === 'read' ? [] : array_filter([$cl470Tool, Translator::czech($cl470Tool)]) as $cl470Action) {
        $cl470Actions['claude/' . $cl470Action] = 'tool';
    }
}
// 4. actions put together from a variable
foreach (['added', 'edited', 'deleted'] as $cl470Op) {
    $cl470Actions['pages/comment ' . $cl470Op] = 'Admin\CommentActions';
}
foreach (['added', 'follow-up added', 'done', 'reopened', 'edited'] as $cl470Op) {
    $cl470Actions['enquiries/task ' . $cl470Op] = 'Admin\TaskActions';
}
check('4.7.0: the rows are found where the code writes them (a changed way of writing must not empty this test)', [$cl470Written > 100, count($cl470Actions) > 400], [true, true]);
$cl470Views = ['list', 'detail', 'edit', 'new']; // screens that only read a posted value
$cl470Nameless = array_filter($cl470Actions, function (string $code) use ($cl470Views): bool {
    [$area, $action] = explode('/', $code, 2);

    return !in_array($action, $cl470Views, true) && ($action === '' || LogNames::actionText($area, $action) === null);
}, ARRAY_FILTER_USE_KEY);
check('4.7.0: every action the code logs and every writing tool of Claude has a name (Admin\LogNames)', $cl470Nameless, []);
check('4.7.0: every area has a name', array_values(array_filter(array_unique(array_map(fn (string $c): string => explode('/', $c, 2)[0], array_keys($cl470Actions))), fn (string $a): bool => $a !== '' && LogNames::areaText($a) === null)), []);
// the same in Czech, so not stored: names of features, words with one spelling and the older Czech keys (their English is in admin-en.php)
$cl470Same = ['import', 'export', 'Claude (MCP)', ...array_keys(require KALETA_ROOT . '/system/jazyky/admin-en.php')];
foreach (['cs', 'de', 'es'] as $cl470Language) {
    $cl470Dictionary = require KALETA_ROOT . '/system/jazyky/admin-' . $cl470Language . '.php';
    check('4.7.0: the names are translated to ' . $cl470Language, array_values(array_diff(array_unique(LogNames::texts()), array_keys($cl470Dictionary), $cl470Language === 'cs' ? $cl470Same : [])), []);
}
$cl470Plain = array_filter(LogNames::texts(), fn (string $t): bool => trim($t) === '' || str_contains($t, '_'));
check('4.7.0: no name is empty or has an underscore', $cl470Plain, []);
check('4.7.0: an unknown code is shown tidied, never empty', [LogNames::action('pages', 'some_new-thing'), LogNames::action('pages', '') !== '', LogNames::area('my_addon'), LogNames::area('') !== ''], ['some new thing', true, 'my addon', true]);
check('4.7.0: tools of a session in words, each once; a list cut at the limit of the database loses the torn name', [
    LogNames::tools('stavba_uprav, edit_build') === LogNames::action('claude', 'edit_build'), LogNames::tools(''),
    str_ends_with(LogNames::tools(implode(', ', array_fill(0, 110, 'edit_build')) . ', save_pa'), ' …'), str_contains(LogNames::tools(implode(', ', array_fill(0, 110, 'edit_build')) . ', save_pa'), 'save pa')], [true, '', true, false]);

// links: the number in the row decides, never the name
$cl470Row = fn (string $area, string $action, string $text): array => ['modul' => $area, 'akce' => $action, 'popis' => $text];
$cl470Of = fn (string $area, string $action, string $text): ?array => ($r = LogLinks::record($cl470Row($area, $action, $text))) === null ? null : [$r['kind'], $r['id'], $r['name']];
check('4.7.0: a row names its record', [$cl470Of('pages', 'draft edited', '#12 Home'), $cl470Of('pages', 'save', '#12 Home'), $cl470Of('collections', 'save_item', '#7 Oak table'), $cl470Of('claude', 'edit_build', '12'),
    $cl470Of('contacts', 'company saved', '#3'), $cl470Of('pages', 'accessibility_statement', 'created #9'), $cl470Of('preorders', 'cancel', '#0005')],
    [['page', 12, null], ['page', 12, 'Home'], ['item', 7, 'Oak table'], ['page', 12, null], ['company', 3, null], ['page', 9, null], ['preorder', 5, null]]);
check('4.7.0: no record is guessed – a name only, a name that begins with a number, an unknown action, a tool that writes the name', [$cl470Of('pages', 'save', 'Home'), $cl470Of('claude', 'uprav_stranku', '12'), $cl470Of('claude', 'edit_build', '12 reasons'),
    $cl470Of('pages', 'something', '#12 Home'), $cl470Of('pages', 'draft edited', '#0'), $cl470Of('pages', 'draft edited', '#12abc'), $cl470Of('settings', 'save', '#1 general')], [null, null, null, null, null, null, null]);
$cl470Known = array_map(fn (string $c): string => $c, array_keys($cl470Actions));
$cl470Unknown = [];
foreach (LogLinks::all() as $cl470Area => $cl470Kinds) {
    foreach (array_keys($cl470Kinds) as $cl470Action) {
        if (LogNames::actionText($cl470Area, $cl470Action) === null) {
            $cl470Unknown[] = $cl470Area . '/' . $cl470Action;
        }
    }
}
foreach (LogTwins::all() as [$cl470Tools, $cl470Area, $cl470Pair]) {
    foreach ($cl470Tools as $cl470Tool) {
        if (!in_array('claude/' . $cl470Tool, $cl470Known, true) || !preg_match('/^[a-z_]+$/D', $cl470Tool)) {
            $cl470Unknown[] = $cl470Tool;
        }
    }
    foreach ($cl470Pair as $cl470Action) {
        if (LogNames::actionText($cl470Area, $cl470Action) === null || !preg_match('/^[a-z_ ]+$/D', $cl470Area . $cl470Action)) {
            $cl470Unknown[] = $cl470Area . '/' . $cl470Action;
        }
    }
}
check('4.7.0: links and folded rows speak only of tools and actions that exist (and are safe as SQL texts)', $cl470Unknown, []);
