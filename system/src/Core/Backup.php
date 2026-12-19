<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Database backups to storage/zalohy/ (not accessible from the web). Without mysqldump - works on shared hosting too.
 */
final class Backup
{
    public const string FOLDER = KALETA_ROOT . '/storage/zalohy';
    /** How many backups made here the rotation keeps – and, apart from them, how many encrypted copies uploaded back (3.31.1). */
    public const int KEEP = 10;
    /**
     * 3.46 (N157, owner decision 8): and none older than this many days – erased and expired personal data must not wait
     * in a backup for long. An uploaded copy counts from its upload.
     */
    public const int KEEP_DAYS = 30;
    /** 3.46 (N156): the table a backup never holds and a restore never touches (Core\RestoreLedger). */
    public const string LEDGER = 'restore_ledger';
    /** The name of a backup file (3.28: also an encrypted off-site copy, ….enc). */
    private const string NAME = '/^kaleta-[0-9a-z-]+\.sql(\.gz)?(\.enc)?$/D';
    /** A hold (hold(), a restore under way) older than this was left by a request that died – the rotation ignores and deletes it. */
    private const int HOLD_SECONDS = 3600;

    /**
     * Review L4: "Create backup now" goes without a fresh proof (FreshProof::EXEMPT), but not again within this many seconds of
     * the last manual backup – ten clicks from a held session must not push every earlier backup out of the rotation.
     */
    public const int MANUAL_PAUSE = 300;

    /** Review L8: the time the first line of the file just restored stated (restore() sets it), the site's wall time; null = none. */
    public static ?string $restoredMadeAt = null;

    /**
     * The code of a restore's \RuntimeException thrown before the database was touched (3.28, N328-2): an encrypted backup
     * with no key, a wrong key, or a damaged or cut-off file – the caller must not "revert" a database that never changed.
     */
    public const int UNTOUCHED = 3281;

    /**
     * The public demo (3.3.2, N24): a web request never makes, restores or hands out a backup – a dump holds the site's
     * secret key and password hashes. The demo's own snapshot and reset run from the command line and may.
     */
    public static function refusedInDemo(): bool
    {
        return Demo::active() && PHP_SAPI !== 'cli';
    }

    /**
     * @param bool $prune false = the rotation waits (3.31.1: the safety backup before a restore – the caller prunes after it)
     * @return string name of the created file
     */
    public static function create(Db $db, string $reason = 'rucni', bool $prune = true): string
    {
        if (self::refusedInDemo()) {
            throw new \RuntimeException(Demo::refusal());
        }
        if (!is_dir(self::FOLDER) && !mkdir(self::FOLDER, 0775, true)) {
            throw new \RuntimeException('The folder storage/zalohy cannot be created - check the write permissions.');
        }
        $gz = function_exists('gzopen');
        // review L6: the name carries this site's mark (s + 8 hex, siteMark()) – the off-site prune deletes only names with it
        $file = 'kaleta-' . date('Ymd-His') . '-' . preg_replace('/[^a-z0-9]/', '', $reason) . '-' . bin2hex(random_bytes(4)) . '-' . self::siteMark($db) . '.sql' . ($gz ? '.gz' : '');
        $path = self::FOLDER . '/' . $file;
        self::closedFile($path);
        $f = $gz ? gzopen($path, 'wb6') : fopen($path, 'wb');
        $write = fn (string $s) => $gz ? gzwrite($f, $s) : fwrite($f, $s);

        $pdo = $db->pdo();
        // review L8: the first line says when (ISO 8601) and under which signing key (the first 16 hex of its sha256 – never the
        // key) the backup was made; a restore and the Backups tab read it instead of trusting the file name
        $signing = (string) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'secret_key'");
        $write("-- Kaleta " . KALETA_VERSION . " - database backup " . date('c') . ($signing !== '' ? ' key ' . substr(hash('sha256', $signing), 0, 16) : '') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        $tables = $db->run('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ? ORDER BY table_name', [addcslashes($db->prefix, '_%') . '%'])->fetchAll(\PDO::FETCH_COLUMN);
        if ($tables === []) {
            // 3.19.1 (N81): a backup without a table is never "ready" – it would be uploaded, counted and restored as if it were one
            $gz ? gzclose($f) : fclose($f);
            @unlink($path);
            throw new \RuntimeException(t('The backup found no tables of this site in the database, so none was made. Ask your hosting to check the database server\'s settings (sql_mode).'));
        }
        foreach ($tables as $table) {
            if (Names::table(substr($table, strlen($db->prefix))) === self::LEDGER) {
                continue; // 3.46 (N156): the restore ledger outlives every restore
            }
            // temporary data is not backed up
            $structureOnly = in_array(Names::table(substr($table, strlen($db->prefix))), ['stat_navstevnici', 'kontrola_ip'], true);
            $create = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(\PDO::FETCH_NUM)[1];
            $write("DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n");
            if ($structureOnly) {
                continue;
            }
            // 3.41 (N114): the mail queue without the bodies that hold a live password or invitation link (Mail::forBackup)
            $isMailQueue = Names::table(substr($table, strlen($db->prefix))) === 'posta';
            $rows = $pdo->query('SELECT * FROM `' . $table . '`', $isMailQueue ? \PDO::FETCH_ASSOC : \PDO::FETCH_NUM);
            $batch = [];
            foreach ($rows as $row) {
                if ($isMailQueue) {
                    $row = array_values(Mail::forBackup($row));
                }
                $batch[] = '(' . implode(',', array_map(fn ($h): string => $h === null ? 'NULL' : (is_int($h) || is_float($h) ? (string) $h : $pdo->quote((string) $h)), $row)) . ')';
                if (count($batch) >= 200) {
                    $write("INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $write("INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            $write("\n");
        }
        $write("SET FOREIGN_KEY_CHECKS = 1;\n");
        $gz ? gzclose($f) : fclose($f);

        if ($prune) {
            self::prune([$file]);
        }

        return $file;
    }

    /**
     * 4.1.2 (I57): makes an empty file in the backup folder that the other accounts of the server cannot read – before its
     * content is written, so not even for a moment (a dump holds every account and key of the site; a server's own umask
     * mostly lets everyone read a new file). 0600 when only this user may write the folder – nobody else can make, rotate or
     * delete a backup there. Otherwise 0640 and the folder's group: cron or a web server running as another user of the group
     * works with the same backups and must read them (deleting needs only the folder). Writing into the file keeps its mode.
     * Where PHP runs as another user than the owner of Kaleta's files (mod_php), that owner must still read the backup over
     * FTP – the way back when the administration is down (closedMode).
     */
    public static function closedFile(string $path): void
    {
        $folder = dirname($path);
        clearstatcache(true, $folder);
        $alone = function_exists('posix_geteuid') && @fileowner($folder) === posix_geteuid() && ((int) @fileperms($folder) & 0022) === 0;
        $old = umask(0077);
        $made = @touch($path); // a folder that cannot be written shows when the caller opens the file
        umask($old);
        clearstatcache(true, $path);
        $user = @fileowner($path); // the user PHP runs as – it has just made the file
        if (!$made || $user === false) {
            return;
        }
        $owner = self::reader($user, @fileowner(KALETA_ROOT));
        $foreign = $owner !== $user;
        $group = @filegroup($foreign ? KALETA_ROOT : $folder);
        $grouped = !($alone && !$foreign) && $group !== false && (@filegroup($path) === $group || @chgrp($path, $group));
        clearstatcache(true, $path);
        @chmod($path, self::closedMode($user, $owner, $alone, $grouped && @filegroup($path) === $group && (!$foreign || self::inGroup($owner, $group)), 0666 & ~$old));
    }

    /**
     * 4.1.2 (I57, pure): the account besides PHP's that must be able to read a backup – the owner of Kaleta's files. Root
     * reads every file anyway, so code deployed as root (a VPS, a container) asks for nothing: then it is PHP's own account.
     */
    public static function reader(int $user, int|false $owner): int
    {
        return $owner === false || $owner === 0 ? $user : $owner;
    }

    /**
     * 4.1.2 (I57, pure): the mode of a backup file. PHP runs as the owner of Kaleta: 0600 when only that account may write the
     * folder, else 0640. As another user: 0640 when the owner reads the file through its group, otherwise the mode every
     * new file of this server has ($usual) – a backup its owner cannot download is no backup.
     */
    public static function closedMode(int $user, int $owner, bool $alone, bool $groupReaches, int $usual): int
    {
        if ($user === $owner) {
            return $alone ? 0600 : 0640;
        }

        return $groupReaches ? 0640 : $usual;
    }

    /** Is this account in the group – its own, or one it was added to? What the server does not tell counts as no. */
    private static function inGroup(int $user, int $group): bool
    {
        $account = function_exists('posix_getpwuid') ? @posix_getpwuid($user) : false;
        if ($account === false) {
            return false;
        }

        return $account['gid'] === $group || in_array($account['name'], (@posix_getgrgid($group) ?: [])['members'] ?? [], true);
    }

    /**
     * Review L6: this site's mark in the names of its backups – "s" and the 8 hex of the setting backup_site_id, made the
     * first time it is needed. It travels with a restored database, so a copy of this site restored elsewhere carries it
     * too (two installations that share one off-site folder must not share one database – see the field's hint).
     */
    public static function siteMark(Db $db): string
    {
        try {
            $id = (string) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'backup_site_id'");
            if (preg_match('/^[a-f0-9]{8}$/D', $id) !== 1) {
                $id = bin2hex(random_bytes(4));
                $db->run("REPLACE INTO {nastaveni} (promenna, hodnota) VALUES ('backup_site_id', ?)", [$id]);
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            $id = '00000000'; // no settings table yet (a test database) – a mark no site has
        }

        return 's' . $id;
    }

    /**
     * Review L8: what the first line of a backup says – when it was made (the site's wall time) and the start of the
     * sha256 of the signing key it was made under (null each when the line does not say: an encrypted copy, a backup made
     * before 3.46).
     *
     * @return array{made: ?string, key: ?string}
     */
    public static function header(string $path): array
    {
        $none = ['made' => null, 'key' => null];
        if (self::encrypted($path) || !is_file($path)) {
            return $none;
        }
        $gz = str_ends_with($path, '.gz');
        if ($gz && !function_exists('gzopen')) {
            return $none;
        }
        $f = $gz ? @gzopen($path, 'rb') : @fopen($path, 'rb');
        if ($f === false) {
            return $none;
        }
        $first = (string) ($gz ? gzgets($f, 400) : fgets($f, 400));
        $gz ? gzclose($f) : fclose($f);

        return self::parseHeader($first);
    }

    /** @return array{made: ?string, key: ?string} the first line of a backup read (pure apart from the time zone) */
    public static function parseHeader(string $first): array
    {
        if (preg_match('/^-- Kaleta \S+ - database backup (\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2})(?: key ([a-f0-9]{16}))?\s*$/D', $first, $m) !== 1) {
            return ['made' => null, 'key' => null];
        }
        try {
            $made = (new \DateTimeImmutable($m[1]))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            $made = null; // not a time after all – the name decides
        }

        return ['made' => $made, 'key' => ($m[2] ?? '') !== '' ? $m[2] : null];
    }

    /** Review L4: was a manual backup made within the last $seconds? */
    public static function recentManual(int $seconds = self::MANUAL_PAUSE): bool
    {
        foreach (self::listLocal() as $backup) {
            if ($backup['cas'] < time() - $seconds) {
                return false; // newest first
            }
            if (str_contains($backup['soubor'], '-rucni-')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rotation (3.31.1): deletes what prunable() says, never a file in $protect or one held by a restore under way
     * (hold()) – before 3.31.1 the safety backup made right before a restore could delete the very backup about to be
     * restored (an older uploaded copy, or the oldest of the ten).
     *
     * @param list<string> $protect file names
     */
    public static function prune(array $protect = []): void
    {
        foreach (self::prunable(self::listAll(), [...$protect, ...self::held()], time()) as $old) {
            @unlink(self::FOLDER . '/' . $old);
        }
        self::sweepLeftovers();
    }

    /**
     * 3.46.1 (re-audit L2): the temporary files a request killed by a time or memory limit leaves behind – the decrypted copy of
     * a restore (.restore-<hex>.sql, .sql.gz: a whole plain dump) and the encrypted file of an off-site upload
     * (.upload-<hex>.enc, only with $uploads – one may be on its way in another request) – older than $olderThan seconds.
     * 3.57 review: also a download from the off-site copy (.fetch-<hex>.part and its decrypted .part.plain, only with $uploads
     * like the uploads). Their names are outside the rotation, so nothing else sees them.
     */
    public static function sweepLeftovers(int $olderThan = 3600, bool $uploads = true): int
    {
        $count = 0;
        $inFlight = $uploads ? [...(glob(self::FOLDER . '/.upload-*' . BackupEncryption::EXTENSION) ?: []), ...(glob(self::FOLDER . '/.fetch-*.part*') ?: [])] : [];
        foreach ([...(glob(self::FOLDER . '/.restore-*.sql*') ?: []), ...$inFlight] as $file) {
            if (preg_match('#/\.(restore-[a-f0-9]+\.sql(\.gz)?|upload-[a-f0-9]+\.enc|fetch-[a-f0-9]+\.part(\.plain)?)$#D', $file) === 1 && is_file($file) && (int) @filemtime($file) <= time() - $olderThan && @unlink($file)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Which backups the rotation deletes (3.31.1, pure): the backups made here and the encrypted copies uploaded back
     * (….enc) rotate apart, each keeping its newest KEEP – an uploaded copy never pushes a backup made here out, nor the
     * other way round; a name in $protect is never deleted. 3.46 (N157): with $now, a backup older than KEEP_DAYS goes too
     * (also the newest – personal data erased on the site must not stay in a backup for longer).
     *
     * @param list<array{soubor:string, velikost:int, cas:int}> $backups newest first (listAll)
     * @param list<string> $protect
     * @return list<string>
     */
    public static function prunable(array $backups, array $protect = [], ?int $now = null): array
    {
        $groups = ['local' => [], 'uploaded' => []];
        foreach ($backups as $backup) {
            $groups[self::encrypted($backup['soubor']) ? 'uploaded' : 'local'][] = $backup['soubor'];
        }
        $delete = [];
        foreach ($groups as $files) {
            foreach (array_slice($files, self::KEEP) as $old) {
                if (!in_array($old, $protect, true)) {
                    $delete[] = $old;
                }
            }
        }
        if ($now !== null) {
            foreach ($backups as $backup) {
                if ($backup['cas'] < $now - self::KEEP_DAYS * 86400 && !in_array($backup['soubor'], $protect, true) && !in_array($backup['soubor'], $delete, true)) {
                    $delete[] = $backup['soubor'];
                }
            }
        }

        return $delete;
    }

    /**
     * Keeps a backup out of the rotation while a restore from it runs (3.31.1) – also from a backup another request (cron, a
     * second administrator) makes meanwhile: a marker .hold-<name>.<token> next to it, one per request, so two restores of
     * the same file each hold it and the first to finish releases only its own. Returns the token for release() ('' when the
     * backup does not exist). A marker left by a request that died stops counting after HOLD_SECONDS and the rotation deletes it.
     */
    public static function hold(string $file): string
    {
        if (self::path($file) === null) {
            return '';
        }
        $token = bin2hex(random_bytes(6));
        @touch(self::FOLDER . '/.hold-' . $file . '.' . $token);

        return $token;
    }

    /** Ends the hold of hold() – only the marker of this request (also when the backup itself is gone meanwhile). */
    public static function release(string $file, string $token): void
    {
        if (self::heldName('.hold-' . $file . '.' . $token) === $file) {
            @unlink(self::FOLDER . '/.hold-' . $file . '.' . $token);
        }
    }

    /**
     * The backup a hold marker (a file name) keeps, or null when the name is not a marker: .hold-<backup name>.<12 hex>. Pure.
     */
    public static function heldName(string $marker): ?string
    {
        return preg_match('/^\.hold-(kaleta-[0-9a-z-]+\.sql(?:\.gz)?(?:\.enc)?)\.[0-9a-f]{12}$/D', $marker, $m) === 1 ? $m[1] : null;
    }

    /** @return list<string> the backups held by a restore under way; an expired or malformed marker is deleted */
    public static function held(): array
    {
        $held = [];
        foreach (glob(self::FOLDER . '/.hold-kaleta-*') ?: [] as $marker) {
            $name = self::heldName(basename($marker));
            if ($name !== null && (int) @filemtime($marker) > time() - self::HOLD_SECONDS) {
                $held[$name] = $name;
            } else {
                @unlink($marker); // left by a request that died (more than an hour ago), or not a marker of hold()
            }
        }

        return array_values($held);
    }

    /**
     * Restores the database from a backup created by this class. A statement in the backup always ends with a semicolon at
     * the end of a line (values are written by PDO::quote, line breaks in texts are encoded in them), so it can be read line
     * by line without loading the whole file into memory.
     *
     * An encrypted backup (….enc, the off-site copy uploaded back – 3.28, D-W12) is decrypted first into a temporary file
     * with $key (the recovery key; null = this site's own, RecoveryKey::load), every chunk checked: a wrong key or a
     * damaged file stops before the database is touched.
     *
     * @return int number of executed statements
     * @throws \RuntimeException
     */
    public static function restore(Db $db, string $file, ?string $key = null): int
    {
        if (self::refusedInDemo()) {
            throw new \RuntimeException(Demo::refusal());
        }
        $path = self::path($file);
        if ($path === null) {
            throw new \RuntimeException('Backup does not exist.');
        }
        if (str_ends_with($path, BackupEncryption::EXTENSION)) {
            $key ??= RecoveryKey::load();
            if ($key === null) {
                throw new \RuntimeException(t('This backup is encrypted. Enter the recovery key of the site it comes from, then click Restore again. Nothing was restored.'), self::UNTOUCHED);
            }
            $plain = self::FOLDER . '/.restore-' . bin2hex(random_bytes(6)) . (str_ends_with(substr($path, 0, -strlen(BackupEncryption::EXTENSION)), '.gz') ? '.sql.gz' : '.sql');
            try {
                try {
                    BackupEncryption::decryptFile($path, $plain, $key);
                } catch (\RuntimeException $e) {
                    throw new \RuntimeException($e->getMessage(), self::UNTOUCHED, $e); // every chunk is checked before a statement runs
                }

                return self::restorePath($db, $plain);
            } finally {
                @unlink($plain);
            }
        }

        return self::restorePath($db, $path);
    }

    /** Restores from a readable (not encrypted) backup file at $path – see restore(). */
    private static function restorePath(Db $db, string $path): int
    {
        $gz = str_ends_with($path, '.gz');
        if ($gz && !function_exists('gzopen')) {
            throw new \RuntimeException('The server cannot read compressed backups (zlib is missing).');
        }
        // the first pass only checks (header, only tables of this installation, a complete last statement) – the database is
        // touched only when the whole file is OK; a damaged or foreign backup thus does not leave the database half restored
        $count = self::walk($path, $gz, $db->prefix, null);
        @set_time_limit(300);
        $pdo = $db->pdo();
        try {
            self::walk($path, $gz, $db->prefix, fn (string $statement): mixed => $pdo->exec($statement));
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            Migration::forgetBaseline(); // the settings it was read from are gone – the migrations after the restore read them again
        }

        return $count;
    }

    /** @param (callable(string): mixed)|null $apply null = check only */
    private static function walk(string $path, bool $gz, string $prefix, ?callable $apply): int
    {
        $f = $gz ? gzopen($path, 'rb') : fopen($path, 'rb');
        $first = (string) ($gz ? gzgets($f) : fgets($f));
        if (!str_starts_with($first, '-- Kaleta ')) {
            throw new \RuntimeException('The file is not a backup created by Kaleta.');
        }
        if ($apply !== null) {
            self::$restoredMadeAt = self::parseHeader(rtrim($first, "\r\n"))['made'];
        }
        $statement = '';
        $count = 0;
        $tables = 0;
        $settings = [];
        while (($row = $gz ? gzgets($f) : fgets($f)) !== false) {
            if ($statement === '' && (trim($row) === '' || str_starts_with($row, '--'))) {
                continue;
            }
            $statement .= $row;
            if (str_ends_with(rtrim($row), ';')) {
                // a backup can contain only tables of this installation
                if (preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([^`]+)`/', $statement, $m) && !str_starts_with($m[2], $prefix)) {
                    throw new \RuntimeException(t('The backup contains a foreign table %s – the restore was stopped.', $m[2]));
                }
                $tables += str_starts_with($statement, 'CREATE TABLE ') ? 1 : 0;
                $settings += $apply === null ? self::settingsValues($statement, $prefix) : [];
                // 3.46 (N156): a restore never touches the restore ledger, even when a file names it – review L7: in any statement
                // (DELETE, UPDATE, TRUNCATE, RENAME … of a file made by hand), not only the three shapes create() writes
                if ($apply !== null && !self::namesLedger($statement, $prefix)) {
                    $apply($statement);
                }
                $statement = '';
                $count++;
            }
        }
        $gz ? gzclose($f) : fclose($f);
        if (trim($statement) !== '' || $count === 0) {
            throw new \RuntimeException('The backup is incomplete or damaged (the end of the file is missing) – the restore was stopped.');
        }
        if ($tables === 0) {
            // 3.19.1 (N81): an empty backup (made under NO_BACKSLASH_ESCAPES before 3.19.1) "restored" nothing and said so as a success
            throw new \RuntimeException(t('The backup contains no table – it was made empty, so there is nothing to restore. The restore was stopped.'));
        }
        $problem = $apply === null ? Migration::baselineProblem($settings) : null;
        if ($problem === 'database') {
            // 4.0 (BASE): the migrations up to the baseline are gone, so an older backup could not be brought up to date here
            throw new \RuntimeException(t('This backup comes from an older Kaleta than 4.0 can restore. Restore it in Kaleta 3.61, then update to 4.0. Nothing was restored.'), self::UNTOUCHED);
        }
        if ($problem !== null) {
            // 4.0 (BASE): a backup at the baseline made while 3.x work was unfinished (a data migration, the recheck of imported
            // content) – 4.0 has none of that work, so the 4.x migrations after the restore would silently drop it
            throw new \RuntimeException(t('This backup was made while Kaleta 3.x was still finishing work on the site. Restore it in Kaleta 3.61, let that work finish, then update to 4.0. Nothing was restored.'), self::UNTOUCHED);
        }

        return $count;
    }

    /**
     * 4.0 (BASE): the database version a backup's statement records – the row db_version of its settings table – or null when
     * the statement is something else. Pure.
     */
    public static function databaseVersion(string $statement, string $prefix): ?int
    {
        $version = self::settingsValues($statement, $prefix, ['db_version'])['db_version'] ?? '';

        return preg_match('/^\d+$/D', $version) === 1 ? (int) $version : null;
    }

    /**
     * 4.0 (BASE): the settings ($keys, by default the ones Migration::baselineProblem() reads) that a statement of a backup
     * inserts into its settings table, setting => value with the SQL literals unescaped; [] for any other statement. Reads
     * what create() writes – INSERT INTO `<prefix>nastaveni` VALUES (…),(…); with values quoted by PDO::quote (backslash
     * escapes, or a doubled quote under NO_BACKSLASH_ESCAPES), NULL or a number. Pure.
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    public static function settingsValues(string $statement, string $prefix, array $keys = Migration::BASELINE_KEYS): array
    {
        $head = 'INSERT INTO `' . $prefix . 'nastaveni`';
        if (!str_starts_with($statement, $head) || preg_match('/\G\s*VALUES\b/i', $statement, $m, 0, strlen($head)) !== 1) {
            return [];
        }
        $found = [];
        $length = strlen($statement);
        $row = null; // the values of the open tuple
        for ($i = strlen($head) + strlen($m[0]); $i < $length;) {
            $char = $statement[$i];
            if ($row === null) {
                $row = $char === '(' ? [] : null;
                $i++;
            } elseif ($char === "'") {
                [$row[], $i] = self::sqlString($statement, $i);
            } elseif ($char === ')') {
                if (count($row) >= 2 && is_string($row[0]) && in_array($row[0], $keys, true) && !isset($found[$row[0]])) {
                    $found[$row[0]] = (string) $row[1];
                }
                $row = null;
                $i++;
            } elseif ($char === ',' || ctype_space($char)) {
                $i++;
            } else {
                $end = strcspn($statement, ',)', $i); // NULL or a number
                $literal = trim(substr($statement, $i, $end));
                $row[] = strcasecmp($literal, 'NULL') === 0 ? null : $literal;
                $i += $end;
            }
        }

        return $found;
    }

    /**
     * The quoted SQL string starting at $at (its opening quote) unescaped, and the position after its closing quote.
     *
     * @return array{0: string, 1: int}
     */
    private static function sqlString(string $sql, int $at): array
    {
        $out = '';
        $length = strlen($sql);
        for ($i = $at + 1; $i < $length; $i++) {
            $char = $sql[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $out .= match ($sql[++$i]) { '0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'Z' => "\x1a", default => $sql[$i] };
            } elseif ($char === "'" && ($sql[$i + 1] ?? '') === "'") {
                $out .= "'";
                $i++;
            } elseif ($char === "'") {
                return [$out, $i + 1];
            } else {
                $out .= $char;
            }
        }

        return [$out, $length];
    }

    /**
     * Does a statement of a backup name the restore ledger (review L7)? Its head – up to the values of an INSERT – is
     * searched for the table under the prefix, quoted or not. Pure.
     */
    public static function namesLedger(string $statement, string $prefix): bool
    {
        $head = preg_split('/\bVALUES\b/i', $statement, 2)[0] ?? $statement;
        $names = array_unique([$prefix . self::LEDGER, $prefix . Names::english(self::LEDGER)]);

        return preg_match('/(?<![A-Za-z0-9_$])(' . implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), $names)) . ')(?![A-Za-z0-9_$])/i', $head) === 1;
    }

    /**
     * Every backup in the folder, newest first – the ones made here and the encrypted off-site copies uploaded back for a
     * restore (….enc). The Backups tab lists them all; whatever asks "when was the last backup" uses listLocal().
     *
     * @return list<array{soubor:string, velikost:int, cas:int}>
     */
    public static function listAll(): array
    {
        $backups = [];
        foreach (glob(self::FOLDER . '/kaleta-*.sql*') ?: [] as $path) {
            $backups[] = ['soubor' => basename($path), 'velikost' => (int) filesize($path), 'cas' => (int) filemtime($path)];
        }

        return self::newestFirst($backups);
    }

    /**
     * Backups newest first (3.31.1); within one second the later name first – a name carries its time – so the order (and
     * what the rotation deletes) never depends on the order the folder is listed in. Pure.
     *
     * @param list<array{soubor:string, velikost:int, cas:int}> $backups
     * @return list<array{soubor:string, velikost:int, cas:int}>
     */
    public static function newestFirst(array $backups): array
    {
        usort($backups, fn (array $a, array $b): int => [$b['cas'], $b['soubor']] <=> [$a['cas'], $a['soubor']]);

        return $backups;
    }

    /**
     * The backups made on this server, newest first (3.31.1): an encrypted off-site copy uploaded back (….enc) is not one –
     * counted as one, its fresh upload time made the "last backup" look new and held up the automatic backup, the System
     * status check, the dashboard warning, the monthly report, get_health and the fleet heartbeat.
     *
     * @return list<array{soubor:string, velikost:int, cas:int}>
     */
    public static function listLocal(): array
    {
        return self::local(self::listAll());
    }

    /**
     * Only the backups made here (listLocal, testable without files).
     *
     * @param list<array{soubor:string, velikost:int, cas:int}> $backups
     * @return list<array{soubor:string, velikost:int, cas:int}>
     */
    public static function local(array $backups): array
    {
        return array_values(array_filter($backups, fn (array $b): bool => !self::encrypted($b['soubor'])));
    }

    /** Path to an existing backup by the name from the URL (3.28: also an encrypted off-site copy, ….enc); null = invalid name. */
    public static function path(string $file): ?string
    {
        return preg_match(self::NAME, $file) === 1 && is_file(self::FOLDER . '/' . $file) ? self::FOLDER . '/' . $file : null;
    }

    /** Is this backup an encrypted off-site copy (3.28)? */
    public static function encrypted(string $file): bool
    {
        return str_ends_with($file, BackupEncryption::EXTENSION);
    }

    /**
     * What visitors leave on the site without a row in the change log: table => its time columns (4.1.0 pre-orders, 4.1.5 the
     * rest). Enquiries are asked about on their own below.
     */
    private const array FROM_VISITORS = [
        'preorders' => ['created_at', 'cancelled_at'], 'bookings' => ['created_at', 'cancelled_at'], 'applications' => ['received_at'],
        'odberatele' => ['datum', 'potvrzeno'], 'whistleblowing_cases' => ['created_at'], 'whistleblowing_messages' => ['created_at'],
        'testimonial_requests' => ['used_at'],
    ];

    /**
     * Did customers, applicants, subscribers or reporters send something since the last backup – over a weekend nobody works
     * in the administration. A table or column this database does not have yet counts as nothing new.
     */
    private static function newFromVisitors(Db $db, string $since): bool
    {
        foreach (self::FROM_VISITORS as $table => $columns) {
            foreach ($columns as $column) {
                try {
                    if ($db->value('SELECT 1 FROM {' . $table . '} WHERE ' . $column . ' > ? LIMIT 1', [$since]) !== null) {
                        return true;
                    }
                } catch (\PDOException $e) {
                    Db::rethrowUnlessMissing($e);
                }
            }
        }

        return false;
    }

    /**
     * Automatic backup – called when an administrator works in the administration and from cron. Since 1.8 every day
     * something changed on the site (the change log, a new enquiry, what visitors send – FROM_VISITORS), otherwise once a week.
     */
    public static function createAutomatic(Db $db, Settings $settings): void
    {
        if (!$settings->bool('auto_backups')) {
            return;
        }
        $last = self::listLocal()[0]['cas'] ?? 0; // 3.31.1: an uploaded copy (….enc) does not stand in for a backup made here
        $age = time() - $last;
        $changed = fn (): bool => (int) $db->value('SELECT COUNT(*) FROM {protokol} WHERE cas > ?', [date('Y-m-d H:i:s', $last)]) > 0
            || (int) $db->value('SELECT COUNT(*) FROM {poptavky} WHERE datum > ?', [date('Y-m-d H:i:s', $last)]) > 0
            || self::newFromVisitors($db, date('Y-m-d H:i:s', $last));
        if ($age > 7 * 86400 || ($age > 86400 && $changed())) {
            try {
                $file = self::create($db, 'auto');
                Events::record($db, 'backup.created', 'info', t('Automatic backup %s', $file), ['file' => $file]);
            } catch (\Throwable $e) {
                // a backup must not bring down the administration; the system health page warns about a missing backup
                Events::record($db, 'backup.failed', 'error', mb_substr(t('The automatic backup failed: %s', $e->getMessage()), 0, 255));

                return;
            }
            try {
                // the result is shown by the system health page and the Backups tab; a copy that arrived is counted by the monthly report (3.26.1);
                // a failed one is recorded by upload() itself (backup.failed, 3.31.1), a paused one is backup.copy_paused
                if (RemoteBackup::isOn($settings) && RemoteBackup::upload($settings, (string) self::path($file)) === null) {
                    Events::record($db, 'backup.copied', 'info', t('The backup %s was copied off the server.', $file), ['file' => $file]);
                }
            } catch (\Throwable $e) { // only what upload() could not catch itself
                Events::record($db, 'backup.failed', 'error', mb_substr(t('The off-site copy of the backup failed: %s', $e->getMessage()), 0, 255), ['file' => $file]);
            }
        }
    }
}
