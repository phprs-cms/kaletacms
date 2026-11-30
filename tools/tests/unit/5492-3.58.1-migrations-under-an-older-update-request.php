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
