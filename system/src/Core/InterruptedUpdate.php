<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 4.0.4 (REL-2): an update the host ended by force (a time limit, kill -9, a restart) while Core\Updater::install ran – no
 * catch or finally of it ran, so nobody heard that the site holds files of two versions.
 *
 * install() leaves a note (FILE) before it writes the first file and removes it when it ends in an orderly way. The note says
 * the two versions, the folder with the original files and which files the update adds. While it is there and no update runs:
 *  - the job "update_check" records update.interrupted once (the alert e-mail carries it), System status and Backups and
 *    updates say what to do: run the update again. system/bootstrap.php is written last, so such a site still says its old
 *    version, is offered the update and the retries of an automatic update go on;
 *  - that second run keeps the originals of the first one, so when it fails the site returns to the last complete version;
 *  - a site that turns out to be complete (killed only during the clean-up, or repaired over FTP) loses the note by itself.
 * A release before 4.0.4 neither writes nor reads the note. 4.0.12: while a rollback's maintenance mark holds the site, the cron
 * address still runs watch() (Core\MaintenanceReport), so a rollback the host killed is reported and a complete site opens.
 */
final class InterruptedUpdate
{
    public const string FILE = KALETA_ROOT . '/storage/cache/aktualizace.stav';

    /** 4.0.10: resume() keeps here for a minute that the core files did not match (filesMatchKept); not "aktualizace-*", the daily clean-up's names. */
    public const string MISMATCH = KALETA_ROOT . '/storage/cache/soubory-neshoda.json';
    public const int MISMATCH_SECONDS = 60;

    /** How far the update got: the files, the database and the check after it, going back, going back left files behind (Updater::RESTORE_FAILED). */
    public const string FILES = 'files';
    public const string DATABASE = 'database';
    public const string ROLLBACK = 'rollback';
    public const string RESTORE_FAILED = 'restore-failed';

    /** Leftovers of an update – folders and packages no note names – are deleted after a day. */
    private const int KEEP_SECONDS = 86400;

    /**
     * The note, or null when there is none or it cannot be read. Nothing in it is trusted as a path: the folder must be one of
     * the updater's own names (it is looked for only in storage/cache) and the files ones an update may write. "mark" is the
     * text of an older rollback that left files behind (Updater::restoreFailed) when the originals themselves are such a mix.
     *
     * @return array{from: string, to: string, folder: string, time: int, phase: string, created: list<string>, mark: string}|null
     */
    public static function read(): ?array
    {
        $data = is_file(self::FILE) ? json_decode((string) @file_get_contents(self::FILE), true) : null;
        if (!is_array($data) || !is_array($data['created'] ?? null)) {
            return null;
        }
        foreach (['from', 'to'] as $key) {
            if (!is_string($data[$key] ?? null) || preg_match('/^\d[\w.-]{0,30}$/D', $data[$key]) !== 1) {
                return null;
            }
        }
        $phase = $data['phase'] ?? null;

        return is_string($data['folder'] ?? null) && preg_match('/^aktualizace-[0-9a-f]{8}-puvodni$/D', $data['folder']) === 1 && is_int($data['time'] ?? null)
            ? ['from' => $data['from'], 'to' => $data['to'], 'folder' => $data['folder'], 'time' => $data['time'],
                'phase' => in_array($phase, [self::FILES, self::DATABASE, self::ROLLBACK, self::RESTORE_FAILED], true) ? $phase : self::FILES,
                'created' => array_values(array_filter($data['created'], static fn (mixed $path): bool => is_string($path) && Updater::corePath($path))),
                'mark' => is_string($data['mark'] ?? null) ? $data['mark'] : '']
            : null;
    }

    /**
     * Writes the note in one step (a new file takes the place of the old one), so a kill never leaves half of it.
     *
     * @param array{from: string, to: string, folder: string, time: int, phase: string, created: list<string>, mark: string} $note
     */
    public static function write(array $note): bool
    {
        $new = self::FILE . '.zapis';

        return @file_put_contents($new, (string) json_encode($note, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) !== false && @rename($new, self::FILE);
    }

    /** The running update got further. Without a note (a caller that made none) nothing happens. */
    public static function phase(string $phase): void
    {
        if (($note = self::read()) !== null) {
            self::write(['phase' => $phase] + $note);
        }
    }

    public static function remove(): void
    {
        @unlink(self::FILE);
        @unlink(self::MISMATCH);
        // 4.0.12: the time of the last report in maintenance (the STAMP of Core\MaintenanceReport) – by its literal path, not that class's
        // constant: files are copied alphabetically, and this one must work when that class is not on disk yet
        @unlink(dirname(self::FILE) . '/udrzba-hlaseni');
    }

    /**
     * The folder with the original files the note names, null when it is gone.
     *
     * @param array{folder: string} $note
     */
    public static function originals(array $note): ?string
    {
        $folder = dirname(self::FILE) . '/' . $note['folder'];

        return is_dir($folder) && !is_link($folder) ? $folder : null;
    }

    /**
     * Whether the update was putting the original files back when it ended.
     *
     * @param array{phase: string} $note
     */
    public static function goingBack(array $note): bool
    {
        return in_array($note['phase'], [self::ROLLBACK, self::RESTORE_FAILED], true);
    }

    /**
     * Whether this is the old version with some files of the new one: nobody but the update itself runs the new migrations (one
     * may be half a file). 4.0.10: the version is the one system/bootstrap.php on disk says – a PHP whose file cache is slow to
     * notice changed files (or never checks them, opcache.validate_timestamps=0) may still run the KALETA_VERSION of another
     * release in this request.
     */
    public static function filesUnfinished(): bool
    {
        $note = is_file(self::FILE) ? self::read() : null;

        return $note !== null && self::filesUnfinishedFor($note, self::diskVersion());
    }

    /**
     * The decision of filesUnfinished() for a note and the version on disk: the old version (the files were being copied), or
     * the new one while the update was going back (a rollback cut off before it put system/bootstrap.php back). Another version
     * on disk is an upload made since – its migrations run as always. When the files of the new release are complete again,
     * watch() or resume() moves the note on to DATABASE and the migrations run (resumable()).
     *
     * @param array{from: string, to: string, phase: string} $note
     */
    public static function filesUnfinishedFor(array $note, string $disk): bool
    {
        return $disk === $note['from'] || ($disk === $note['to'] && self::goingBack($note));
    }

    /** The version a system/bootstrap.php says (its line "const KALETA_VERSION = '…';"), null when it says none. */
    public static function versionIn(string $code): ?string
    {
        return preg_match("/^const KALETA_VERSION = '([^']+)';/m", $code, $match) === 1 ? $match[1] : null;
    }

    /**
     * The version of the files on disk (4.0.10): read from system/bootstrap.php each time, since an update in this very process
     * may have written it. Only while there is a note, so an ordinary request reads nothing. A file that cannot be read or says
     * no version falls back to the compiled constant – the behaviour before 4.0.10.
     */
    private static function diskVersion(): string
    {
        $code = @file_get_contents(KALETA_SYSTEM . '/bootstrap.php');

        return (is_string($code) ? self::versionIn($code) : null) ?? KALETA_VERSION;
    }

    /**
     * The note when the site really is unfinished; null without a note and when the site is complete anyway. Asked while no
     * update runs.
     *
     * - The site says the new version: its files are all there (system/bootstrap.php is written last), so it is complete once
     *   the database is up to date. Except when the update was going back – then only the signed list of files decides.
     * - It says the old version: complete when every file matches its signed list (nothing was written yet, everything went
     *   back, or somebody uploaded the release over FTP). .htaccess may be the owner's own, so it must be the original one.
     * - It says another version: somebody uploaded that one since, the note is out of date – 4.0.12: unless a rollback's
     *   maintenance mark still holds the site (Updater::restoreFailed); then only the signed list of that version decides, so an
     *   upload still under way never opens the site or loses the originals (the only full copy of the old version).
     *
     * @return array{from: string, to: string, folder: string, time: int, phase: string, created: list<string>, mark: string}|null
     */
    public static function unfinished(Settings $settings): ?array
    {
        $note = self::read();
        if ($note === null) {
            return null;
        }
        $disk = self::diskVersion();
        if ($disk === $note['to']) {
            $complete = !Migration::pending($settings, Migration::latest()) && (!self::goingBack($note) || (Updater::restoreFailed() === null && self::filesMatch()));
        } elseif ($disk === $note['from']) {
            $original = dirname(self::FILE) . '/' . $note['folder'] . '/.htaccess';
            $complete = (!is_file($original) || (is_file(KALETA_ROOT . '/.htaccess') && hash_file('sha256', $original) === hash_file('sha256', KALETA_ROOT . '/.htaccess'))) && self::filesMatch();
        } else {
            $complete = Updater::restoreFailed() === null || self::filesMatch();
        }

        return $complete ? null : $note;
    }

    /**
     * 4.0.10: a rollback cut off while the new release was still the version on disk, and the files are that complete release
     * now (nobody asked for them, but uploading the new release is the usual manual update) with no maintenance mark of a
     * rollback left. watch() compares every core file each time, resume() keeps a "no" for a minute ($kept).
     *
     * @param array{to: string, phase: string} $note
     */
    private static function resumable(array $note, bool $kept = false): bool
    {
        return self::goingBack($note) && self::diskVersion() === $note['to'] && Updater::restoreFailed() === null
            && ($kept ? self::filesMatchKept() : self::filesMatch());
    }

    /**
     * filesMatch() for resume(), which every administration request asks while a cut-off rollback waits (4.0.10): a "no" is kept
     * for MISMATCH_SECONDS under the size and time of system/soubory.json and system/bootstrap.php, so a mix of two releases is
     * not hashed file by file on each request. A "yes" is never kept – it moves the update on at once. The job (watch) always
     * compares.
     */
    private static function filesMatchKept(): bool
    {
        $key = self::filesKey();
        $kept = $key === null ? null : json_decode((string) @file_get_contents(self::MISMATCH), true);
        $now = time();
        if (is_array($kept) && ($kept['key'] ?? null) === $key && is_int($kept['time'] ?? null) && $kept['time'] <= $now && $now - $kept['time'] < self::MISMATCH_SECONDS) {
            return false;
        }
        $match = self::filesMatch();
        if ($match) {
            @unlink(self::MISMATCH);
        } elseif ($key !== null) {
            @file_put_contents(self::MISMATCH, json_encode(['key' => $key, 'time' => $now]), LOCK_EX);
        }

        return $match;
    }

    /**
     * The key of the kept "no": size and time of the signed list and of system/bootstrap.php, which an upload of a release
     * rewrites. Null – nothing is kept or read – when one is missing or was written in the last two seconds: a second write
     * in the same second would leave the time as it was. A time in the future is keyed normally; the 60 s limit still holds.
     */
    private static function filesKey(): ?string
    {
        clearstatcache();
        $parts = [];
        foreach ([KALETA_SYSTEM . '/soubory.json', KALETA_SYSTEM . '/bootstrap.php'] as $file) {
            $size = @filesize($file);
            $time = @filemtime($file);
            $now = time();
            if ($size === false || $time === false || ($time >= $now - 1 && $time <= $now)) {
                return null; // a time in the future (an upload keeping another machine's clock) is keyed as it is
            }
            $parts[] = $size . ':' . $time;
        }

        return implode('/', $parts);
    }

    /** Do the core files match the signed list of the installed release (Core\Integrity)? .htaccess aside: the owner may have own rules in it. */
    private static function filesMatch(): bool
    {
        if (!is_file(KALETA_SYSTEM . '/soubory.json')) {
            return false; // a development copy: nothing to compare with
        }
        $core = Integrity::check();

        return $core['stav'] !== 'chyba'
            && array_filter([...$core['zmenene'], ...$core['chybi']], static fn (string $path): bool => $path !== '.htaccess' && Updater::corePath($path)) === [];
    }

    /**
     * What System status and Backups and updates say, null when there is nothing to say: no note, an update running right now,
     * or a rollback that has its own message (Updater::restoreFailed).
     */
    public static function message(Settings $settings): ?string
    {
        if (!is_file(self::FILE) || Updater::restoreFailed() !== null || Updater::installRunning() || ($note = self::unfinished($settings)) === null) {
            return null;
        }
        $when = format_date((new \DateTimeImmutable())->setTimestamp($note['time']), true);

        if (self::diskVersion() !== $note['to']) {
            return t('The update from version %s to version %s (%s) was cut off by the server while it was copying files, so the site may run on files of both versions. Run the update again in Settings → Backups and updates: it finishes the installation, and if it fails, it returns the site to version %s.', $note['from'], $note['to'], $when, $note['from']);
        }

        return self::goingBack($note)
            ? t('The update from version %s to version %s (%s) was cut off by the server while it was returning the site to version %s, so the site may run on files of both versions. Upload the files of version %s or of version %s over FTP and delete storage/udrzba.lock; the site then finishes by itself.', $note['from'], $note['to'], $when, $note['from'], $note['from'], $note['to'])
            : t('The update from version %s to version %s (%s) was cut off by the server before the database changes finished. They continue by themselves when the administration loads; if this message stays, look at the database rows of System status.', $note['from'], $note['to'], $when);
    }

    /**
     * The background job "update_check" (Core\Scheduler). An ordinary site costs one is_file(). The files are compared without
     * the update lock – an administrator who runs the update again in that moment must not be refused; the result counts only
     * when the note is still the same under the lock.
     */
    public static function watch(App $app): string
    {
        if (!is_file(self::FILE)) {
            return 'nothing to do';
        }
        if (Updater::installRunning()) {
            return 'an update is running';
        }
        $note = self::read();
        // 4.0.12: while a rollback's maintenance mark holds the site (the cron address reaches this then, Core\MaintenanceReport),
        // nothing is finished – the lock lifted, the originals deleted – unless every core file is verifiably the installed
        // release's, whatever the note says (a note written before the mark, or one whose "from" was wrong)
        $complete = $note !== null && self::unfinished($app->settings()) === null && (Updater::restoreFailed() === null || self::filesMatch());
        // 4.0.10: a rollback cut off before it put system/bootstrap.php back keeps visitors and the administration from the
        // migrations (filesUnfinished). When the files on disk are now the complete new release (somebody uploaded it and deleted
        // the maintenance mark), nothing else would ever lift that: the update goes on as one cut off before its database changes
        $resume = $note !== null && !$complete && self::resumable($note);
        $lock = Updater::takeLock();
        if ($lock === null) {
            return 'an update is running';
        }
        try {
            if (self::read() !== $note) {
                return 'an update ran meanwhile';
            }
            if ($note === null) {
                self::remove();

                return 'an unreadable note removed';
            }
            if ($complete) {
                self::finish($app->db(), $app->settings(), $note);

                return 'the update to ' . $note['to'] . ' needs nothing more';
            }
            if ($resume) {
                self::write(['phase' => self::DATABASE] + $note);

                return 'the files of ' . $note['to'] . ' are complete, its database changes continue';
            }
            // one event for one interruption: a later try that is cut off too has a newer time. A rollback that left files behind
            // has already recorded update.restore_failed
            $reported = $note['phase'] === self::RESTORE_FAILED
                || (int) $app->db()->value("SELECT COUNT(*) FROM {events} WHERE type = 'update.interrupted' AND created_at >= ?", [date('Y-m-d H:i:s', $note['time'])]) > 0;
            if (!$reported) {
                $disk = self::diskVersion();
                $maintenance = Updater::restoreFailed() !== null;
                $text = Language::runWith(Language::defaults($app->settings()), static fn (): string => self::reportText($note, $disk, $maintenance), 'admin-');
                Events::record($app->db(), 'update.interrupted', 'error', $text, ['version' => $note['to'], 'from' => $note['from'], 'phase' => $note['phase']]);
            }

            return 'the update to ' . $note['to'] . ' was cut off' . ($reported ? '' : ', reported');
        } finally {
            Updater::letLockGo($lock);
        }
    }

    /**
     * The text of the event update.interrupted (the alert e-mail carries it) in the current language. 4.0.12: a rollback cut
     * off after it put the old version back, with the maintenance mark it wrote first (Updater::restoreFailed), says that
     * visitors see the maintenance page – before, it read as an update cut off while copying files.
     *
     * @param array{from: string, to: string, phase: string} $note
     */
    public static function reportText(array $note, string $disk, bool $maintenance): string
    {
        return match (true) {
            self::goingBack($note) && $disk !== $note['to'] && $maintenance => t('The update from version %s to version %s was cut off while it was returning the site to version %s, so visitors see the maintenance page – run the update again in Settings → Backups and updates.', $note['from'], $note['to'], $note['from']),
            $disk !== $note['to'] => t('The update from version %s to version %s was cut off while copying files – run the update again in Settings → Backups and updates.', $note['from'], $note['to']),
            self::goingBack($note) => t('The update from version %s to version %s was cut off while it was returning the site to version %s – upload the files of version %s or of version %s over FTP, then delete storage/udrzba.lock.', $note['from'], $note['to'], $note['from'], $note['from'], $note['to']),
            default => t('The update from version %s to version %s was cut off before the database changes finished.', $note['from'], $note['to']),
        };
    }

    /**
     * 4.0.10: the resume of watch() where the owner lands – Admin\Kernel calls it before its migration gate while migrations wait
     * and filesUnfinished() holds them back. The job update_check comes late in the order of Scheduler, so without this the
     * database changes of a release uploaded after a cut-off rollback waited for its turn (4.0.9 ran them on the first request).
     * The same checks (resumable(): a rollback, the new release on disk, no maintenance mark, every core file as signed) and the
     * same lock; nothing is reported here – that stays the job's. A "the files do not match" is kept for a minute
     * (filesMatchKept), so a mix of releases does not cost a hash of every core file on each administration request. True
     * when the update goes on with its database changes.
     */
    public static function resume(): bool
    {
        if (!is_file(self::FILE) || Updater::installRunning() || ($note = self::read()) === null || !self::resumable($note, kept: true)) {
            return false;
        }
        $lock = Updater::takeLock();
        if ($lock === null) {
            return false;
        }
        try {
            if (self::read() !== $note) {
                return false; // an update ran meanwhile
            }

            return self::write(['phase' => self::DATABASE] + $note);
        } finally {
            Updater::letLockGo($lock);
        }
    }

    /**
     * The site is complete after all: what the killed update had left to do. Files it added that the installed release does
     * not have go (and, on the new version, the files only the old one had), then the maintenance lock, the note and the originals.
     * 4.0.12: also when a third version is on disk (uploaded over FTP since, which overwrites but never deletes) – the files the
     * cut-off release added, its migrations among them, go when they are not in the signed list on disk and that list is the
     * third version's. Best effort: a list not uploaded yet leaves them (the migration ceiling keeps them from running anyway).
     * PHP's cache of compiled files is reset at the end, as after a rollback: the site may open here with classes deleted.
     *
     * @param array{from: string, to: string, folder: string, time: int, phase: string, created: list<string>, mark: string} $note
     */
    public static function finish(?Db $db, Settings $settings, array $note): void
    {
        $folder = self::originals($note);
        $disk = self::diskVersion();
        $list = static fn (string $file): array => (array) json_decode((string) @file_get_contents($file), true);
        $release = $list(KALETA_SYSTEM . '/soubory.json');
        if (($release['verze'] ?? '') === $disk && is_array($release['soubory'] ?? null)) {
            $before = $disk === $note['to'] && $folder !== null ? $list($folder . '/system/soubory.json')['soubory'] ?? [] : [];
            Updater::cleanUpObsolete(KALETA_ROOT, [...array_map('strval', array_keys(is_array($before) ? $before : [])), ...$note['created']],
                [...array_map('strval', array_keys($release['soubory'])), 'system/soubory.json', ...($disk === $note['to'] ? ['.htaccess.kaleta-nova'] : [])]);
        }
        Updater::removeTemporary(KALETA_ROOT);
        @unlink(KALETA_ROOT . '/storage/udrzba.lock');
        self::remove();
        if ($folder !== null) {
            Updater::deleteFolder($folder);
        }
        if ($disk === $note['to']) {
            $settings->set('update_probe', ''); // the one-time code of the check after the update, when it was cut off there
            if ($db !== null) {
                Events::record($db, 'update.applied', 'info', t('Version %s was installed (from %s).', $note['to'], $note['from']), ['version' => $note['to'], 'from' => $note['from']]);
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset(); // with opcache.validate_timestamps=0 the cached code of the other release would outlive its files
        }
    }

    /**
     * The daily clean-up: working folders, packages and originals an update left in storage/cache more than a day ago. Never
     * while an update runs, never the originals the note names, and nothing at all while a rollback that left files behind
     * waits for a person (its originals are the only copy).
     *
     * @return int how many folders and packages were deleted
     */
    public static function cleanUp(?int $now = null): int
    {
        $old = array_filter(glob(dirname(self::FILE) . '/aktualizace-*') ?: [], static fn (string $path): bool => preg_match('/^aktualizace-[0-9a-f]{8}(-puvodni|\.zip)?$/D', basename($path)) === 1
            && !is_link($path) && (int) @filemtime($path) < ($now ?? time()) - self::KEEP_SECONDS);
        if ($old === [] || Updater::restoreFailed() !== null || ($lock = Updater::takeLock()) === null) {
            return 0;
        }
        $deleted = 0;
        try {
            $named = self::read()['folder'] ?? '';
            foreach ($old as $path) {
                if (basename($path) !== $named) {
                    is_dir($path) ? Updater::deleteFolder($path) : @unlink($path);
                    $deleted += file_exists($path) ? 0 : 1;
                }
            }
        } finally {
            Updater::letLockGo($lock);
        }

        return $deleted;
    }
}
