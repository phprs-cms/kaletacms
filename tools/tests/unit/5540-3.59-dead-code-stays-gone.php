<?php
/**
 * 3.59 (CORE-11, ADMIN-11, TESTS-9): code nothing called is gone and stays gone. Each had 0 callers by grep across
 * system, tools, extensions, image and docs; none is in the add-on contract (tools/contracts/extension-api.json), and no
 * release from 3.0.0 on calls one of them from the update request (the lesson of 3.58.1).
 */

declare(strict_types=1);

check('3.59 CORE-11: the dead methods are gone (AskClaude::lastCall, RestoreLedger::reapply, SiteSearch::resultSnippet, View::exists)', [
    method_exists(\Kaleta\Core\AskClaude::class, 'lastCall'),
    method_exists(\Kaleta\Core\RestoreLedger::class, 'reapply'),
    method_exists(\Kaleta\Core\SiteSearch::class, 'resultSnippet'),
    method_exists(\Kaleta\Core\View::class, 'exists'),
], [false, false, false, false]);

check('3.59 CORE-11: what the restore and the search really use is still there', [
    method_exists(\Kaleta\Core\RestoreLedger::class, 'reapplyFirst'),
    method_exists(\Kaleta\Core\RestoreLedger::class, 'reapplyAfter'),
    method_exists(\Kaleta\Core\RestoreLedger::class, 'migrate'),
    method_exists(\Kaleta\Core\SiteSearch::class, 'snippets'),
], [true, true, true, true]);

check('3.59 TESTS-9: the one-off scripts tools/split-tests.php and tools/bench-search.php are gone', [
    is_file(dirname(__DIR__, 2) . '/split-tests.php'),
    is_file(dirname(__DIR__, 2) . '/bench-search.php'),
], [false, false]);

$d359Icon = require KALETA_SYSTEM . '/views/admin/icons.php';
check('3.59 ADMIN-11: the unused admin icons are gone (they draw the fallback), the import and export icon (b-archiv) stays',
    [array_values(array_filter([
        'ankety', 'reklama', 'ctenari', 'ven', 'b-otvirak', 'b-seznam', 'b-nejctenejsi', 'b-hash', 'b-autori', 'b-menu',
        'b-hledani', 'b-anketa', 'b-srdce', 'b-zvonek', 'b-ucet', 'b-site', 'b-kontakt', 'b-text',
    ], static fn (string $k): bool => $d359Icon($k) !== $d359Icon('clanek'))), $d359Icon('b-archiv') !== $d359Icon('clanek')],
    [[], true]);
