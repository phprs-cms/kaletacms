<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Database structure updates.
 *
 * The files system/sql/migrace/NNNN-description.sql run in ascending order, the number of the last one applied
 * is in ka_nastaveni (db_version). A new installation gets the complete schema.sql and the highest number right away.
 *
 * 4.0 (BASE): schema.sql is the baseline – the structure of the final 3.x release (BASELINE). The migrations up to it are
 * gone; the folder holds only the 4.x ones, and it may be empty. 4.0 runs only on a database at the baseline whose 3.x data
 * migrations have all finished (CORE-13, baselineProblem()): anything older gets the maintenance page on the site and a clear
 * page in the administration ("install the newest Kaleta 3.x first") and nothing is migrated.
 *
 * A data migration is NNNN-description.php returning function (Db $db, Settings $settings): void, written to run again
 * safely. It runs once by its name (data_migrations) – whatever db_version says – on the first request of the new code: the
 * update request of the final 3.x release that installs 4.0 moves db_version past it (NEW-1, keep the catch-up below).
 * 4.0 (SCHEMA-3): the resumable runs of 3.x (data_migrations_unfinished, a budget per request) are gone – a 4.x data
 * migration finishes in one run.
 *
 * 4.0.12: a migration runs only when its number is at most the KALETA_DB_VERSION that system/bootstrap.php ON DISK says
 * (ceiling()) – files a newer release left behind (an update cut off, then an older release uploaded over FTP, which never
 * deletes) are not run by the release that owns the site now. Only this class uses the new methods: the files of an update
 * are copied in alphabetical order, so a caller may still meet the previous Migration.php.
 */
final class Migration
{
    private const string FOLDER = KALETA_SYSTEM . '/sql/migrace';

    /** MySQL errors that mean "this change is already in the database": a table, column, index or foreign key exists, a dropped column or index is missing. */
    private const array ALREADY_APPLIED = [1050, 1060, 1061, 1022, 1826, 1091];

    /** The PHP data migrations (NNNN-description.php without the extension); tools/unit-tests.php checks it against the files. */
    public const array DATA = [];

    /**
     * 4.0 (BASE, CORE-13): the database version schema.sql stands for – the last migration of the final 3.x release. 4.0 runs
     * only on a database at or above it; the migration files start after it.
     */
    public const int BASELINE = 145;

    /**
     * The data migrations of 3.x a database at the baseline has run (data_migrations). One missing or unfinished means the
     * 3.x update never finished; a new installation records them all, since schema.sql already holds what they did.
     */
    public const array BASELINE_DATA = ['0034-modal-popups', '0073-feature-defaults', '0074-imported-content-recheck', '0084-media-htaccess', '0089-arabic-search-index',
        '0098-media-htaccess-case', '0106-addresses-per-language', '0120-applications-move', '0134-seal-private-files', '0135-customers-and-pipeline-features',
        '0139-subscriber-language-and-task-assigners', '0144-hidden-text-out-of-search', '0145-brand-into-design-system'];

    /** The settings baselineProblem() reads (also from a backup's settings rows, Backup::settingsValues). */
    public const array BASELINE_KEYS = ['db_version', 'data_migrations', 'data_migrations_unfinished', 'imported_recheck'];

    /** @var array<string, ?string> belowBaseline() per table prefix, read once per request */
    private static array $belowBaseline = [];

    /**
     * 4.0 (CORE-13): why this code must not run on a database with these settings, or null when it may. 'database' = below the
     * baseline (a manual upload over an older site, an old updater), 'data' = a 3.x data migration has not run or not finished,
     * 'recheck' = the 3.x check of imported content is still running. A pure function of the stored values.
     *
     * @param array<string, string> $values setting => value (db_version, data_migrations, data_migrations_unfinished, imported_recheck)
     */
    public static function baselineProblem(array $values): ?string
    {
        if ((int) ($values['db_version'] ?? 0) < self::BASELINE) {
            return 'database';
        }
        foreach (array_filter(explode(',', $values['data_migrations_unfinished'] ?? '')) as $name) {
            if ((int) substr($name, 0, 4) <= self::BASELINE) {
                return 'data';
            }
        }
        if (array_diff(self::BASELINE_DATA, explode(',', $values['data_migrations'] ?? '')) !== []) {
            return 'data';
        }
        $recheck = json_decode($values['imported_recheck'] ?? '', true);

        return is_array($recheck) && empty($recheck['done']) ? 'recheck' : null;
    }

    /**
     * baselineProblem() of this site's database, read straight from the settings table (not through Settings – its cache must
     * not be filled before the migrations run) once per request. A database that cannot be read counts as below the baseline.
     */
    public static function belowBaseline(Db $db): ?string
    {
        if (!array_key_exists($db->prefix, self::$belowBaseline)) {
            try {
                $values = $db->pairs('SELECT promenna, hodnota FROM {nastaveni} WHERE promenna IN (' . implode(',', array_fill(0, count(self::BASELINE_KEYS), '?')) . ')', self::BASELINE_KEYS);
                self::$belowBaseline[$db->prefix] = self::baselineProblem(array_map('strval', $values));
            } catch (\Throwable) {
                return 'database'; // not remembered: a passing database error must not hold the whole request
            }
        }

        return self::$belowBaseline[$db->prefix];
    }

    /**
     * Forgets the belowBaseline() verdicts of this request: a restore has just replaced the settings they were read from, so
     * the migrations that follow it in the same request must read them again (a verdict from before the restore is stale).
     */
    public static function forgetBaseline(): void
    {
        self::$belowBaseline = [];
    }

    /**
     * Is there anything to apply: a newer structure, or a data migration that has not run on this site yet? The public site
     * compares with KALETA_DB_VERSION (no file lookup on every visit), the admin with the files themselves (latest()). Data
     * migrations above that number belong to a release that is not whole yet (4.0.4: this class may already be its file).
     */
    public static function pending(Settings $settings, ?int $latest = null): bool
    {
        $latest ??= KALETA_DB_VERSION;
        $waits = static fn (int $upTo): bool => $settings->int('db_version') < $upTo
            || array_diff(array_filter(self::DATA, static fn (string $name): bool => (int) substr($name, 0, 4) <= $upTo), explode(',', $settings->get('data_migrations'))) !== [];

        // 4.0.12: the file on disk is read only when something seems to wait, so an ordinary visit reads nothing
        return $waits($latest) && $waits(min($latest, self::ceiling()));
    }

    /** @return array<int, string> number => file, ascending */
    public static function files(): array
    {
        $files = [];
        foreach ([...(glob(self::FOLDER . '/[0-9][0-9][0-9][0-9]-*.sql') ?: []), ...(glob(self::FOLDER . '/[0-9][0-9][0-9][0-9]-*.php') ?: [])] as $file) {
            $files[(int) substr(basename($file), 0, 4)] = $file;
        }
        ksort($files);

        return $files;
    }

    /** The KALETA_DB_VERSION a system/bootstrap.php says (its line "const KALETA_DB_VERSION = N;"), null when it says none. */
    public static function dbVersionIn(string $code): ?int
    {
        return preg_match('/^const KALETA_DB_VERSION = (\d+);/m', $code, $match) === 1 ? (int) $match[1] : null;
    }

    /**
     * 4.0.12: the highest migration the release ON DISK owns. Read from the file, not the constant: the update request of the
     * release before runs with its own constants, and a frozen PHP file cache may run another release's. A file that cannot be
     * read or says no number falls back to the compiled constant – the behaviour before 4.0.12.
     */
    private static function ceiling(): int
    {
        $code = @file_get_contents(KALETA_SYSTEM . '/bootstrap.php');

        return max(self::BASELINE, (is_string($code) ? self::dbVersionIn($code) : null) ?? KALETA_DB_VERSION);
    }

    /**
     * Pure (4.0.12): the migration files a release whose KALETA_DB_VERSION is $ceiling owns.
     *
     * @param array<int, string> $files number => file
     * @return array<int, string>
     */
    public static function owned(array $files, int $ceiling): array
    {
        return array_filter($files, static fn (int $number): bool => $number <= $ceiling, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The highest migration number the release on disk owns (4.0.12: files above its KALETA_DB_VERSION are another release's),
     * or the baseline while the folder holds no 4.x migration yet.
     */
    public static function latest(): int
    {
        return max([self::BASELINE, ...array_keys(self::owned(self::files(), self::ceiling()))]);
    }

    /** Migrations for the public site: an error is written to the log (at most once per hour) and the site keeps running. */
    public static function safe(Db $db, Settings $settings): void
    {
        try {
            self::apply($db, $settings);
        } catch (\Throwable $e) {
            self::writeError($e);
        }
    }

    public static function writeError(\Throwable $e): void
    {
        $htmlTag = KALETA_ROOT . '/storage/cache/migrace-chyba';
        if (is_file($htmlTag) && time() - (int) filemtime($htmlTag) < 3600) {
            return;
        }
        @touch($htmlTag);
        ErrorLog::write('The database migration failed: ' . ErrorLog::clean($e->getMessage()) . ' · ' . ErrorLog::context());
    }

    /**
     * The name of the database lock every run of a migration takes (apply(), and Core\Slug::enableEverywhere, which runs
     * migration 0106 again from Settings → General – N319-3).
     */
    public static function lockName(Db $db): string
    {
        return 'kaleta_migrace_' . $db->prefix;
    }

    /** @return list<string> names of the migrations just applied */
    public static function apply(Db $db, Settings $settings): array
    {
        // lock: both the admin and the site run migrations, two concurrent requests must not apply the same change twice
        if (self::belowBaseline($db) !== null) {
            return []; // 4.0 (CORE-13): an older database is never migrated by this code – the newest 3.x finishes it first
        }
        $lock = self::lockName($db);
        if ((int) $db->value('SELECT GET_LOCK(?, 15)', [$lock]) !== 1) {
            return [];
        }
        $applied = [];
        try {
            $version = max(self::BASELINE, (int) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'db_version'"));
            $own = self::owned(self::files(), self::ceiling()); // 4.0.12: never a migration of a newer release left on disk
            foreach ($own as $number => $file) {
                if ($number <= $version) {
                    continue;
                }
                if (str_ends_with($file, '.php')) {
                    $settings->set('db_version', (string) $number); // runs below with the others that have not run yet
                    continue;
                }
                foreach (self::statements((string) file_get_contents($file), $db->prefix) as $sql) {
                    try {
                        $db->pdo()->exec($sql);
                    } catch (\PDOException $e) {
                        // a migration interrupted halfway (outage, time limit) completes on the next attempt: changes that already
                        // happened (a table, column, index or foreign key exists / is missing) are skipped instead of a permanent error 500
                        if (!in_array((int) ($e->errorInfo[1] ?? 0), self::ALREADY_APPLIED, true)) {
                            throw $e;
                        }
                    }
                }
                $settings->set('db_version', (string) $number);
                $applied[] = basename($file, '.sql');
            }
            // data migrations by name: one that an older release skipped runs now – the 3.x update request that installed 4.0
            // moved db_version past the 4.x data migrations without running them (NEW-1)
            $done = array_filter(explode(',', $settings->get('data_migrations')));
            foreach ($own as $file) {
                $name = basename($file, '.php');
                if (str_ends_with($file, '.php') && !in_array($name, $done, true)) {
                    (require $file)($db, $settings);
                    $done[] = $name;
                    $settings->set('data_migrations', implode(',', $done));
                    $applied[] = $name;
                }
            }
            // settings rows still stored under a key of 1.4.0 and older move to the current key (kept until 4.1: the update
            // request of 3.61 calls it too – unit 5522)
            OldSettingsKeys::adopt($db);
        } finally {
            $db->run('SELECT RELEASE_LOCK(?)', [$lock]);
        }

        return $applied;
    }

    /**
     * Splits an SQL script into statements and replaces the prefix "ka_" with the installation's prefix.
     *
     * @return list<string>
     */
    public static function statements(string $sql, string $prefix): array
    {
        // constraint names must be unique in the database - they get the prefix too
        $sql = preg_replace('/\b((?:CONSTRAINT|DROP FOREIGN KEY)\s+)fk_/', '$1' . $prefix . 'fk_', $sql) ?? $sql;
        $sql = preg_replace('/\bka_(?=[a-z])/', $prefix, $sql) ?? $sql;
        // a statement ends with a semicolon at the end of a line; only a comment may follow the semicolon
        $statements = preg_split('/;[ \t]*(--[^\n]*)?(\r?\n|$)/', $sql) ?: [];

        return array_values(array_filter(array_map(trim(...), $statements), function (string $statement): bool {
            return trim((string) preg_replace('/^\s*--.*$/m', '', $statement)) !== '';
        }));
    }
}
