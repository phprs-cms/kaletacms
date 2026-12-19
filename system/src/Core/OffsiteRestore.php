<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 3.57: the off-site copy comes back (Settings → Backups). listBackups() lists the encrypted database copies in the folder of
 * the copy (this site's and other sites' – a new server restores the copy of the site it replaces), fetchBackup() downloads
 * one into storage/zalohy/ for the guarded restore of Settings (the recovery key, the safety backup, RestoreLedger), and
 * restoreFiles() brings back the media and private files the site lacks – in batches, resumable, never overwriting or
 * deleting a file that is there. The connection is RemoteBackup::open() (FTPS or S3, the same settings and test seams).
 *
 * Nothing is trusted because it came from the copy: a database copy goes through the same encryption checks as one uploaded
 * by hand, a media file through the checks of an import (SiteImport::mediaTarget, contentMatches, Svg::sanitize), a private
 * file only to its private folder and only decrypted with the recovery key. No page reachable without signing in ever
 * accepts the storage's credentials or the key: a new server is an installed empty Kaleta whose administrator enters them.
 */
final class OffsiteRestore
{
    /** 3.57: the largest single file the copy is downloaded for (a database copy, a media or a private file). */
    public const int DOWNLOAD_LIMIT = 4294967296;

    /** 3.57: the state of a run that brings back missing files (restoreFiles) – the files still to download and the counts. */
    public const string FILES_STATE = Backup::FOLDER . '/obnova-souboru.json';

    /**
     * 3.57 review (6): the database copies fetchBackup() downloaded (name => when) – a restore of one keeps today's
     * connection to the storage (RestoreLedger::OFFSITE_SETTINGS). Entries older than FETCHED_DAYS are dropped.
     */
    public const string FETCHED = Backup::FOLDER . '/offsite-stazene.json';

    /** 3.57 review (6): days a downloaded copy counts as one from the off-site copy. */
    public const int FETCHED_DAYS = 30;

    /** 3.57: seconds one batch of restoreFiles() downloads for; the rest continues with the next request. */
    public const int FILES_SECONDS = 20;

    /**
     * 3.57.1: the listing of the copy while restoreFiles() is in its first phase – one JSON line per folder (or S3 page) read
     * (listBatch), so the listing goes on over as many batches as it needs and a request the time limit kills loses only
     * the folder it was reading.
     */
    public const string FILES_LISTING = Backup::FOLDER . '/obnova-souboru-vypis.jsonl';

    /** 3.57: a run of restoreFiles() not continued for this long is over – a new one starts with a fresh listing. */
    public const int FILES_HOURS = 24;

    /** 3.57: at most this many files a listing of the copy reads (media/ and private/ each). */
    public const int SCAN_LIMIT = 200000;

    /**
     * Review 3.57 (7): set by a listing (walkFolder, the S3 scan of RemoteBackup) that stopped before the end – SCAN_LIMIT or
     * the depth limit; listMissing() resets it and records the run as incomplete.
     */
    public static bool $scanCut = false;

    /**
     * 3.57: the encrypted database copies in the backup folder, newest first – this site's (its mark, Backup::siteMark) and
     * other sites' (a new server restores the copy of the site it replaces: another mark). Each with its size and the time its
     * name carries.
     *
     * @return list<array{name: string, size: int, made: ?string, mark: string, own: bool}>
     */
    public static function listBackups(Settings $s): array
    {
        [, $close, , , , $scan] = RemoteBackup::open($s);
        try {
            $files = $scan('');
        } finally {
            $close();
        }

        return self::offsiteBackups($files, Backup::siteMark($s->db()));
    }

    /**
     * The database copies among the names of the backup folder (pure): Kaleta's encrypted backup names only (….sql(.gz).enc,
     * never a file of media/ or private/, never another file), newest first by the time in the name.
     *
     * @param array<string, int> $files name => size
     * @return list<array{name: string, size: int, made: ?string, mark: string, own: bool}>
     */
    public static function offsiteBackups(array $files, string $mark): array
    {
        $out = [];
        foreach ($files as $name => $size) {
            $name = (string) $name;
            if (!self::backupName($name)) {
                continue;
            }
            $copyMark = preg_match('/-(s[a-f0-9]{8})\.sql(\.gz)?\.enc$/D', $name, $m) === 1 ? $m[1] : '';
            $out[] = ['name' => $name, 'size' => (int) $size, 'made' => RestoreLedger::madeAt($name), 'mark' => $copyMark, 'own' => $copyMark !== '' && $copyMark === $mark];
        }
        usort($out, fn (array $a, array $b): int => [$b['made'] ?? '', $b['name']] <=> [$a['made'] ?? '', $a['name']]);

        return $out;
    }

    /** 3.57: is $name the name of an encrypted database copy Kaleta uploads (and Backup::path accepts)? Pure. */
    public static function backupName(string $name): bool
    {
        return preg_match('/^kaleta-[0-9a-z-]+\.sql(\.gz)?\.enc$/D', $name) === 1;
    }

    /**
     * 3.57: downloads one encrypted database copy into storage/zalohy/ for the restore of Settings → Backups and returns its
     * name. Only a copy the listing of the folder names (so never a path elsewhere), only up to DOWNLOAD_LIMIT and only when
     * the disk has room for it; written as a hidden part file and named only once it is complete and carries the header of an
     * encrypted backup (BackupEncryption::inspect) – what a restore needs then (the recovery key, every chunk checked) is the
     * restore's own. A copy that is here already is not downloaded again.
     *
     * @throws \RuntimeException with a message for the administrator
     */
    public static function fetchBackup(Settings $s, string $name): string
    {
        if (!self::backupName($name)) {
            throw new \RuntimeException(t('That is not the name of an off-site database copy.'));
        }
        if (Backup::path($name) !== null) {
            return $name;
        }
        if (!is_dir(Backup::FOLDER) && !@mkdir(Backup::FOLDER, 0775, true)) {
            throw new \RuntimeException('The folder storage/zalohy cannot be created - check the write permissions.');
        }
        [, $close, , , $get, $scan] = RemoteBackup::open($s);
        $part = Backup::FOLDER . '/.fetch-' . bin2hex(random_bytes(6)) . '.part';
        try {
            $size = $scan('')[$name] ?? null;
            if ($size === null) {
                throw new \RuntimeException(t('The off-site copy %s is not in the backup folder any more.', $name));
            }
            $free = @disk_free_space(Backup::FOLDER);
            if ($size > self::DOWNLOAD_LIMIT || ($free !== false && $size * 1.1 > $free)) {
                throw new \RuntimeException(t('The off-site copy %s is too large for the free space of this server.', $name));
            }
            Backup::closedFile($part);
            $get($name, $part, (int) $size); // review 3.57 (2): no more than the listing said
            BackupEncryption::inspect($part); // throws when it is not an encrypted backup of this format
            if (!@rename($part, Backup::FOLDER . '/' . $name)) {
                throw new \RuntimeException(t('The backup cannot be decrypted here – check the write permissions of storage/zalohy.'));
            }
            @touch(Backup::FOLDER . '/' . $name); // the newest of the uploaded copies – the rotation keeps it
            $fetched = array_filter(self::fetchedList(), fn (int $at): bool => $at >= time() - self::FETCHED_DAYS * 86400);
            $fetched[$name] = time();
            @file_put_contents(self::FETCHED, (string) json_encode($fetched, JSON_UNESCAPED_SLASHES), LOCK_EX);
        } finally {
            $close();
            @unlink($part);
        }

        return $name;
    }

    /** 3.57 review (6): was this backup downloaded from the off-site copy (fetchBackup) in the last FETCHED_DAYS days? */
    public static function fetched(string $name): bool
    {
        $at = self::fetchedList()[basename($name)] ?? null;

        return $at !== null && $at >= time() - self::FETCHED_DAYS * 86400 && Backup::path(basename($name)) !== null;
    }

    /** @return array<string, int> */
    private static function fetchedList(): array
    {
        $list = is_file(self::FETCHED) ? json_decode((string) file_get_contents(self::FETCHED), true) : null;

        return is_array($list) ? array_filter(array_map(fn (mixed $at): int => is_int($at) ? $at : 0, $list), fn (int $at, int|string $name): bool => $at > 0 && is_string($name) && self::backupName($name), ARRAY_FILTER_USE_BOTH) : [];
    }

    /**
     * 3.57: where a file of the copy belongs on the site (pure) – a media file only under its own name in media/ and only of
     * a type an import accepts (SiteImport::mediaTarget), a private file (private/<path>.enc) only in one of PRIVATE_FOLDERS;
     * null for anything else (another folder, "..", a hidden file, a database copy).
     */
    public static function localTarget(string $remote): ?string
    {
        if (str_starts_with($remote, 'media/')) {
            return SiteImport::mediaTarget($remote) === $remote ? $remote : null;
        }
        if (str_starts_with($remote, 'private/') && str_ends_with($remote, BackupEncryption::EXTENSION)) {
            $path = substr($remote, strlen('private/'), -strlen(BackupEncryption::EXTENSION));

            return RemoteBackup::isPrivatePath($path) && preg_match('#(^|/)\.#', $path) !== 1 && !preg_match('#\.(part|sealing)$#i', $path) ? $path : null;
        }

        return null;
    }

    /**
     * 3.57: brings back the media and private files of the off-site copy that the site lacks, after a restore of the database
     * (Settings → Backups). The first batches list media/ and private/ of the copy (3.57.1: folder by folder, for at most
     * $seconds a batch, FILES_LISTING) and keep what is missing here; every batch downloads for at most $seconds, the next
     * request continues (FILES_STATE). A start while a listing is unfinished (a batch the time limit killed, the page closed)
     * goes on with that listing when it is of the same storage. A file that is here is never overwritten
     * and nothing is ever deleted; a media file passes the checks of an import, a private file is decrypted with the site's
     * recovery key (RecoveryKey::load – the restore saved the key entered for it) and lands, still sealed as it was, in its
     * private folder. Returns the state with the counts: brought back (media, private), already here, skipped (a name or a type
     * the site does not take), failed, waiting for the recovery key, encrypted with another key.
     *
     * @return array<string, mixed>
     * @throws \RuntimeException when nothing can be done (no run to continue, another batch under way, the copy cannot be listed)
     */
    public static function restoreFiles(Settings $s, bool $start, int $seconds = self::FILES_SECONDS): array
    {
        if (!is_dir(Backup::FOLDER) && !@mkdir(Backup::FOLDER, 0775, true)) {
            throw new \RuntimeException('The folder storage/zalohy cannot be created - check the write permissions.');
        }
        $lock = @fopen(Backup::FOLDER . '/.obnova-souboru.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException(t('Another batch of the files is under way. Wait a moment, then try again.'));
        }
        try {
            $state = self::filesState();
            if (!$start && ($state === null || ($state['faze'] ?? '') === 'done')) {
                throw new \RuntimeException(t('There is no run of “Bring back missing files” to continue. Start it again in Settings → Backups and updates.'));
            }
            // 3.57.1: a start resumes only an unfinished listing of the same storage; anything else starts afresh
            if ($start && ($state === null || $state['faze'] !== 'list' || ($state['target'] ?? '') !== self::target($s))) {
                $state = null;
                @unlink(self::FILES_LISTING);
            }
            if ($state === null) {
                $state = ['faze' => 'list', 'start' => time(), 'at' => time(), 'target' => self::target($s), 'pending' => [], 'total' => 0, 'media' => 0, 'private' => 0, 'present' => 0,
                    'skipped' => 0, 'unused' => 0, 'failed' => 0, 'needs_key' => 0, 'other_key' => 0, 'incomplete' => false, 'folders' => 0, 'found' => 0, 'errors' => []];
                self::saveFilesState($state); // a first batch the time limit kills leaves a run to continue
            }
            $began = microtime(true);
            [, $close, , , $get, , $step] = RemoteBackup::open($s);
            try {
                if ($state['faze'] === 'list') {
                    self::listMissing($state, $step, $s, $began + $seconds);
                }
                if ($state['faze'] !== 'list') {
                    self::fetchMissing($state, $get, $seconds - (int) (microtime(true) - $began), $s);
                }
            } finally {
                $close();
                $state['at'] = time();
                self::saveFilesState($state);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        unset($state['pending']);
        $state['waiting'] = count((array) (self::filesState()['pending'] ?? []));

        return $state;
    }

    /**
     * 3.57: the state of the run of restoreFiles() (null = none, or one not continued for FILES_HOURS).
     *
     * @return array<string, mixed>|null
     */
    public static function filesState(): ?array
    {
        $state = is_file(self::FILES_STATE) ? json_decode((string) file_get_contents(self::FILES_STATE), true) : null;
        if (!is_array($state) || !in_array($state['faze'] ?? '', ['list', 'copy', 'done'], true) || (int) ($state['at'] ?? 0) < time() - self::FILES_HOURS * 3600) {
            return null;
        }
        $state['pending'] = array_filter((array) ($state['pending'] ?? []), fn (mixed $size, int|string $path): bool => is_int($size) && is_string($path) && self::localTarget($path) !== null, ARRAY_FILTER_USE_BOTH);

        return $state;
    }

    /** 3.57.1: which storage a run lists (a listing of another one is never resumed) – a fingerprint, never the credentials. */
    private static function target(Settings $s): string
    {
        return hash('sha256', $s->get('remote_backup') . "\n" . $s->get('backup_host') . "\n" . $s->get('backup_folder'));
    }

    /** @param array<string, mixed> $state */
    private static function saveFilesState(array $state): void
    {
        file_put_contents(self::FILES_STATE, (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * The first batches: the files of media/ and private/ of the copy (3.57.1: listBatch until $until, the rest on the next
     * request), and once the listing is whole the files the site lacks – the rest is counted (here already, a name or a type
     * the site does not take, too large).
     *
     * @param array<string, mixed> $state
     * @param callable(array{dir: string, depth: int, token: string}): array{0: array<string, int>, 1: list<array{dir: string, depth: int, token: string}>, 2: bool} $step
     */
    private static function listMissing(array &$state, callable $step, Settings $s, float $until): void
    {
        $listing = self::listBatch(self::FILES_LISTING, ['media', 'private'], $step, $until);
        [$state['folders'], $state['found']] = [$listing['folders'], count($listing['files'])];
        if (!$listing['done']) {
            return;
        }
        $remote = $listing['files'];
        foreach ($listing['errors'] as $error) {
            // a folder the copy never had cannot be listed on some FTP servers – the other one still counts; a folder below
            // them that cannot be read leaves the listing incomplete
            self::note($state, $error['dir'] . '/: ' . $error['message']);
            $state['incomplete'] = $state['incomplete'] || !$error['root'];
        }
        if ($remote === [] && $listing['errors'] !== []) {
            @unlink(self::FILES_LISTING); // a start after this lists afresh
            throw new \RuntimeException($listing['errors'][0]['message']);
        }
        if ($listing['cut']) {
            // review 3.57 (7): a listing that stopped at SCAN_LIMIT (or the depth limit) is said, never passed off as the whole copy
            $state['incomplete'] = true;
            self::note($state, t('The off-site copy holds more files than a run lists (%s per folder), so not all of them were checked.', number_format(self::SCAN_LIMIT, 0, '', ' ')));
        }
        // review 3.57 (1): only what the restored database still uses comes back – never a file deleted on purpose (an erased
        // person's CV, a removed medium), and never a private file the off-site copy has on its list of files deleted here
        [$referenced, $unreadable] = self::referencedFiles($s);
        $deleted = self::deletedPrivate();
        [$state['pending'], $present, $skipped, $unused] = self::missingFiles($remote, fn (string $path): bool => file_exists(KALETA_ROOT . '/' . $path),
            fn (string $target): bool => isset($referenced[$target]) && !isset($deleted[$target]));
        $state['present'] += $present;
        $state['skipped'] += count($skipped);
        $state['unused'] = (int) ($state['unused'] ?? 0) + $unused;
        foreach (array_slice($skipped, 0, 5) as $name) {
            self::note($state, t('Skipped (not a file the site takes): %s', $name));
        }
        if ($unreadable > 0) {
            self::note($state, t('%d lists of private files could not be opened – put the line vault_key of the old site into config.php, then run Bring back missing files again.', $unreadable));
        }
        $state['total'] = count($remote);
        $state['faze'] = 'copy';
        self::saveFilesState($state); // the list of what to download is safe before the listing goes
        @unlink(self::FILES_LISTING);
    }

    /**
     * Review 3.57 (1): the files the restored database uses, relative to the site root – the media of ka_media (the file, its
     * preview and their WebP, AVIF and srcset siblings, Images::variants) and the private files the rows list: the CVs of
     * applications (attachment_paths, else the sealed list) and of enquiries, enquiry attachments, internal files (every
     * version), whistleblowing attachments and the attachments of requests. With how many sealed lists could not be opened
     * (another vault_key) – their files are not known, so they do not come back.
     *
     * @return array{0: array<string, true>, 1: int}
     */
    public static function referencedFiles(Settings $s): array
    {
        $db = $s->db();
        $files = [];
        $unreadable = 0;
        $add = function (?string $absolute) use (&$files): void {
            if ($absolute !== null && str_starts_with($absolute, KALETA_ROOT . '/')) {
                $files[substr($absolute, strlen(KALETA_ROOT) + 1)] = true;
            }
        };
        $query = function (string $sql, array $params = []) use ($db): array {
            try {
                return $db->all($sql, $params);
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e);

                return [];
            }
        };
        foreach ($query('SELECT obr_poloha, nahl_poloha FROM {media}') as $row) {
            foreach ([...Images::variants((string) $row['obr_poloha']), ...Images::variants((string) $row['nahl_poloha'])] as $path) {
                $files[$path] = true;
            }
        }
        foreach ($query('SELECT attachments, attachment_paths FROM {applications} WHERE attachments IS NOT NULL OR attachment_paths IS NOT NULL') as $row) {
            if ($row['attachment_paths'] === null && ApplicationFiles::attachmentsLocked($s, $row['attachments'])) {
                $unreadable++;
                continue;
            }
            foreach (ApplicationFiles::pathFiles($row['attachment_paths'] ?? ApplicationFiles::paths(ApplicationFiles::attachments($s, $row['attachments']))) as $file) {
                $add($file);
            }
        }
        $after = 0;
        while (($enquiries = $query('SELECT idp, data FROM {poptavky} WHERE idp > ? ORDER BY idp LIMIT 500', [$after])) !== []) {
            foreach ($enquiries as $row) {
                $after = (int) $row['idp'];
                foreach (json_decode((string) $row['data'], true) ?: [] as $field) {
                    if (is_array($field) && is_string($field[2] ?? null) && preg_match('#^\d{4}/\d{2}/[a-f0-9]{24}\.[a-z0-9]{2,5}$#D', $field[2]) === 1) {
                        $add(ApplicationFiles::OLD_FOLDER . '/' . $field[2]);
                        $add(ApplicationFiles::FOLDER . '/' . ApplicationFiles::sealedTarget($field[2])); // a CV sealed by the move to applications
                    }
                }
            }
        }
        foreach (InternalFiles::storedPaths($db) as $file) {
            $add($file);
        }
        foreach ($query('SELECT attachments FROM {whistleblowing_cases} WHERE attachments IS NOT NULL') as $row) {
            $list = Whistleblowing::decrypt($s, (string) $row['attachments']);
            if ($list === null) {
                $unreadable++;
                continue;
            }
            foreach ((array) json_decode($list, true) as $attachment) {
                if (is_array($attachment) && is_string($attachment['path'] ?? null) && preg_match('#^\d{4}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#D', $attachment['path']) === 1) {
                    $add(Whistleblowing::FOLDER . '/' . $attachment['path']);
                }
            }
        }
        foreach ($query("SELECT files FROM {requests} WHERE files IS NOT NULL AND files <> ''") as $row) {
            if (Vault::openFor($s, Requests::FILE_PURPOSE, (string) $row['files']) === null) {
                $unreadable++;
                continue;
            }
            foreach (Requests::files($s, $row['files']) as $file) {
                $add(Requests::filePath((string) $file['path']));
            }
        }

        return [$files, $unreadable];
    }

    /**
     * Review 3.57 (1): the private files the off-site copy has on its list of files deleted from this site (PRIVATE_MANIFEST:
     * "smazano" – gone, deleted off-site after backup_remote_days – and "nesmazano", whose deletion the target refused). One
     * of them brought back would also cancel its deletion from the copy (RemoteBackup::privateGone).
     *
     * @return array<string, true>
     */
    public static function deletedPrivate(): array
    {
        $manifest = is_file(RemoteBackup::PRIVATE_MANIFEST) ? json_decode((string) file_get_contents(RemoteBackup::PRIVATE_MANIFEST), true) : null;
        if (!is_array($manifest)) {
            return [];
        }
        $paths = array_keys([...(array) ($manifest['smazano'] ?? []), ...(array) ($manifest['nesmazano'] ?? [])]);

        return array_fill_keys(array_map('strval', $paths), true);
    }

    /**
     * Which files of the copy the site lacks (pure apart from $exists and $wanted): remote path => size of the files to bring
     * back, how many are here already, the names the site does not take (localTarget) or that exceed DOWNLOAD_LIMIT, and
     * (review 3.57, 1) how many the site no longer uses ($wanted false – deleted on purpose, or not listed by the database).
     *
     * @param array<string, int> $remote
     * @param callable(string): bool $exists the local path (relative to the site root)
     * @param (callable(string): bool)|null $wanted the local path – does the restored site use it? null = every file
     * @return array{0: array<string, int>, 1: int, 2: list<string>, 3: int}
     */
    public static function missingFiles(array $remote, callable $exists, ?callable $wanted = null): array
    {
        $pending = [];
        $present = 0;
        $skipped = [];
        $unused = 0;
        ksort($remote);
        foreach ($remote as $path => $size) {
            $path = (string) $path;
            $target = self::localTarget($path);
            if ($target === null || $size > self::DOWNLOAD_LIMIT) {
                $skipped[] = $path;
            } elseif ($exists($target)) {
                $present++;
            } elseif ($wanted !== null && !$wanted($target)) {
                $unused++;
            } else {
                $pending[$path] = (int) $size;
            }
        }

        return [$pending, $present, $skipped, $unused];
    }

    /**
     * Review 3.57 (2): does the disk have room for one download of $size bytes (pure)? The part file, for a private file also
     * its decrypted twin, and a tenth more; an unknown free space ($free false) does not stop it.
     */
    public static function roomFor(int $size, bool $private, int|float|false $free): bool
    {
        $need = $size * ($private ? 2 : 1);

        return $free === false || $need + intdiv($need, 10) <= $free;
    }

    /**
     * Downloads the missing files for at most $seconds (each removed from the list before it is tried, so a file that kills
     * the request is never tried forever).
     *
     * @param array<string, mixed> $state
     * @param callable(string, string, int): void $get
     */
    private static function fetchMissing(array &$state, callable $get, int $seconds, Settings $s): void
    {
        $key = RecoveryKey::load();
        $start = microtime(true);
        while ($state['pending'] !== [] && microtime(true) - $start < max(1, $seconds)) {
            $remote = (string) array_key_first($state['pending']);
            $size = (int) $state['pending'][$remote];
            unset($state['pending'][$remote]);
            $target = self::localTarget($remote);
            if ($target === null) {
                $state['skipped']++;
                continue;
            }
            if (file_exists(KALETA_ROOT . '/' . $target)) {
                $state['present']++; // came meanwhile – never overwritten
                continue;
            }
            $private = str_starts_with($remote, 'private/');
            if ($private && $key === null) {
                $state['needs_key']++;
                continue;
            }
            if (!self::roomFor($size, $private, @disk_free_space(Backup::FOLDER))) {
                $state['failed']++;
                self::note($state, $remote . ' – ' . t('There is not enough free space on this server for it.'));
                continue;
            }
            $part = Backup::FOLDER . '/.fetch-' . bin2hex(random_bytes(6)) . '.part';
            $plain = $part . '.plain';
            try {
                $get($remote, $part, $size); // review 3.57 (2): no more than the listing said
                if ($private) {
                    if (!hash_equals(BackupEncryption::inspect($part)['key_id'], BackupEncryption::keyId((string) $key))) {
                        $state['other_key']++;
                        continue;
                    }
                    BackupEncryption::decryptFile($part, $plain, (string) $key);
                    $placed = self::place($plain, $target);
                    SealedFiles::protect(KALETA_ROOT . '/' . implode('/', array_slice(explode('/', $target), 0, 2)));
                } else {
                    if (str_ends_with(strtolower($target), '.svg')) {
                        $clean = Svg::sanitize((string) file_get_contents($part)); // an SVG is cleaned like an uploaded one
                        if ($clean === null || file_put_contents($part, $clean) === false) {
                            throw new \RuntimeException(t('The file content does not match its extension.'));
                        }
                    } elseif (!SiteImport::contentMatches($part, $target)) {
                        throw new \RuntimeException(t('The file content does not match its extension.'));
                    }
                    $placed = self::place($part, $target);
                }
                $state[$placed ? ($private ? 'private' : 'media') : 'present']++;
            } catch (\Throwable $e) {
                $state['failed']++;
                self::note($state, $remote . ' – ' . RemoteBackup::failureText($e instanceof HtmlTooLarge ? $e->localized() : $e->getMessage(), $s));
            } finally {
                @unlink($part);
                @unlink($plain);
            }
        }
        if ($state['pending'] === []) {
            $state['faze'] = 'done';
        }
    }

    /**
     * Moves a downloaded file to its place on the site – only when nothing is there (false then: never overwritten); the
     * folders on the way are created.
     */
    private static function place(string $from, string $target): bool
    {
        $full = KALETA_ROOT . '/' . $target;
        if (!is_dir(dirname($full)) && !@mkdir(dirname($full), 0775, true) && !is_dir(dirname($full))) {
            throw new \RuntimeException(t('The folder %s cannot be created – check the write permissions.', dirname($target)));
        }
        if (file_exists($full)) {
            return false;
        }
        // link() fails when the name exists, so a file that appeared in the meantime is never replaced; rename() as the fallback
        // on a file system without hard links
        if (@link($from, $full)) {
            return true;
        }
        if (file_exists($full)) {
            return false;
        }
        if (!@rename($from, $full)) {
            throw new \RuntimeException(t('The file %s cannot be written – check the write permissions.', $target));
        }

        return true;
    }

    /** @param array<string, mixed> $state */
    private static function note(array &$state, string $text): void
    {
        if (count($state['errors']) < 20) {
            $state['errors'][] = mb_substr($text, 0, 300);
        }
    }

    /**
     * 3.57: the objects of an S3 listing (ListObjectsV2) – key relative to $prefix => size (pure). A key outside the prefix,
     * one ending with "/" (a folder marker) and one that is not a path the copy uses (remotePath) are left out.
     *
     * @return array<string, int>
     */
    public static function parseS3Keys(string $xml, string $prefix): array
    {
        $out = [];
        preg_match_all('#<Contents>(.*?)</Contents>#s', $xml, $items);
        foreach ($items[1] as $item) {
            if (preg_match('#<Key>([^<]+)</Key>#', $item, $k) !== 1) {
                continue;
            }
            $key = html_entity_decode($k[1], ENT_QUOTES | ENT_XML1);
            $size = preg_match('#<Size>(\d+)</Size>#', $item, $z) === 1 ? (int) $z[1] : 0;
            if (str_starts_with($key, $prefix) && self::remotePath(substr($key, strlen($prefix)))) {
                $out[substr($key, strlen($prefix))] = $size;
            }
        }

        return $out;
    }

    /**
     * 3.57: the entries of an MLSD listing (RFC 3659) – name => [type, size] (pure). "cdir"/"pdir" entries (the folder itself
     * and the one above) and names that are not plain names are left out; the type is "file" or "dir" (lower case).
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function parseMlsd(string $listing): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $listing) ?: [] as $line) {
            if (!str_contains($line, ' ')) {
                continue;
            }
            [$facts, $name] = explode(' ', $line, 2);
            $type = preg_match('/(?:^|;)type=([^;]*)/i', $facts, $t) === 1 ? strtolower($t[1]) : '';
            $size = preg_match('/(?:^|;)size=(\d+)/i', $facts, $z) === 1 ? (int) $z[1] : 0;
            if (in_array($type, ['file', 'dir'], true) && $name !== '' && !str_contains($name, '/') && $name !== '.' && $name !== '..') {
                $out[$name] = [$type, $size];
            }
        }

        return $out;
    }

    /**
     * 3.57: a folder of the copy, recursively, through $read (one folder's entries name => [type, size]); '' = only the
     * database copies in the backup folder itself. At most SCAN_LIMIT files and 12 levels deep; a path the copy does not use
     * (remotePath) is left out. 3.57.1: the steps of folderStep() walked to the end in one go (walk()).
     *
     * @param callable(string): array<string, array{0: string, 1: int}> $read
     * @return array<string, int>
     */
    public static function walkFolder(string $folder, callable $read): array
    {
        return self::walk($folder, self::folderStep($read));
    }

    /**
     * 3.57.1: one step of a listing through $read – one folder (a unit {dir, depth, token}): its files (path => size), its
     * folders as the next units (down to 12 levels; a deeper one marks the listing cut) and whether it was cut. A unit with
     * dir '' gives only the database copies of the backup folder itself and never goes deeper.
     *
     * @param callable(string): array<string, array{0: string, 1: int}> $read
     * @return \Closure(array{dir: string, depth: int, token: string}): array{0: array<string, int>, 1: list<array{dir: string, depth: int, token: string}>, 2: bool}
     */
    public static function folderStep(callable $read): \Closure
    {
        return function (array $unit) use ($read): array {
            $dir = (string) $unit['dir'];
            $depth = (int) $unit['depth'];
            $files = [];
            $next = [];
            $cut = false;
            foreach ($read($dir) as $name => [$type, $size]) {
                $path = ($dir === '' ? '' : $dir . '/') . $name;
                if (!self::remotePath($path)) {
                    continue;
                }
                if ($type === 'dir' && $dir !== '' && $depth < 12) {
                    $next[] = ['dir' => $path, 'depth' => $depth + 1, 'token' => ''];
                } elseif ($type === 'dir' && $dir !== '') {
                    $cut = true; // deeper than the walk goes
                } elseif ($type === 'file' && ($dir !== '' || str_starts_with((string) $name, 'kaleta-'))) {
                    $files[$path] = (int) $size;
                }
            }

            return [$files, $next, $cut];
        };
    }

    /**
     * 3.57.1: a listing of $folder through $step (folderStep, the S3 pages of RemoteBackup) to the end in one go – a step that
     * fails throws. Sets $scanCut when it stopped before the end (SCAN_LIMIT, the depth or the page limit).
     *
     * @param callable(array{dir: string, depth: int, token: string}): array{0: array<string, int>, 1: list<array{dir: string, depth: int, token: string}>, 2: bool} $step
     * @return array<string, int>
     */
    public static function walk(string $folder, callable $step): array
    {
        $listing = self::newListing([trim($folder, '/')]);
        self::listSteps($listing, $step, INF, null, false);
        if ($listing['cut']) {
            self::$scanCut = true;
        }

        return $listing['files'];
    }

    /**
     * 3.57.1: one batch of the resumable listing of $roots (RESTORE: media and private) through $step, kept in the file
     * $log – one JSON line per folder or page read, written before the next is read, so a request the time limit kills
     * loses only the folder it was reading. The lines of earlier batches are replayed first; the batch reads until $until
     * (at least one folder). A folder that cannot be read is a line with its error (never read again). A last line cut off
     * by a killed request is ignored – that folder is read again.
     *
     * @param list<string> $roots
     * @param callable(array{dir: string, depth: int, token: string}): array{0: array<string, int>, 1: list<array{dir: string, depth: int, token: string}>, 2: bool} $step
     * @return array{files: array<string, int>, done: bool, cut: bool, folders: int, errors: list<array{dir: string, root: bool, message: string}>}
     */
    public static function listBatch(string $log, array $roots, callable $step, float $until): array
    {
        $listing = self::newListing($roots);
        foreach (is_file($log) ? (file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && is_array($row['u'] ?? null) && isset($row['u']['dir'])) {
                self::record($listing, self::unit($row['u']), array_map(intval(...), array_filter((array) ($row['f'] ?? []), is_int(...))),
                    array_map(self::unit(...), array_values(array_filter((array) ($row['n'] ?? []), fn (mixed $u): bool => is_array($u) && isset($u['dir'])))),
                    !empty($row['c']), is_string($row['e'] ?? null) ? $row['e'] : null);
            }
        }
        $handle = @fopen($log, 'ab');
        if ($handle === false) {
            throw new \RuntimeException('The folder storage/zalohy cannot be written - check the write permissions.');
        }
        try {
            clearstatcache(true, $log);
            if ((int) @filesize($log) > 0 && @file_get_contents($log, false, null, -1) !== "\n") {
                fwrite($handle, "\n"); // the line a killed request cut off stays apart from the next one
            }
            $done = self::listSteps($listing, $step, $until, $handle, true);
        } finally {
            fclose($handle);
        }

        return ['files' => $listing['files'], 'done' => $done, 'cut' => $listing['cut'], 'folders' => $listing['folders'], 'errors' => $listing['errors']];
    }

    /**
     * @param list<string> $roots
     * @return array{queue: list<array{dir: string, depth: int, token: string}>, files: array<string, int>, counts: array<string, int>, cut: bool, folders: int, errors: list<array{dir: string, root: bool, message: string}>}
     */
    private static function newListing(array $roots): array
    {
        return ['queue' => array_map(fn (string $root): array => ['dir' => $root, 'depth' => 0, 'token' => ''], $roots), 'files' => [], 'counts' => [], 'cut' => false, 'folders' => 0, 'errors' => []];
    }

    /**
     * @param array<mixed> $u
     * @return array{dir: string, depth: int, token: string}
     */
    private static function unit(array $u): array
    {
        return ['dir' => (string) $u['dir'], 'depth' => (int) ($u['depth'] ?? 0), 'token' => (string) ($u['token'] ?? '')];
    }

    /**
     * Reads units until the queue is empty (true) or $until has passed (false; at least one unit is read). A root that holds
     * SCAN_LIMIT files reads no more (the listing is cut). $log: each unit read is written there before the next.
     *
     * @param array{queue: list<array{dir: string, depth: int, token: string}>, files: array<string, int>, counts: array<string, int>, cut: bool, folders: int, errors: list<array{dir: string, root: bool, message: string}>} $listing
     * @param resource|null $log
     */
    private static function listSteps(array &$listing, callable $step, float $until, mixed $log, bool $catch): bool
    {
        $first = true;
        while ($listing['queue'] !== []) {
            $unit = $listing['queue'][0];
            if (($listing['counts'][self::rootOf($unit)] ?? 0) >= self::SCAN_LIMIT) {
                array_shift($listing['queue']); // review 3.57 (7): stopped at SCAN_LIMIT with folders still to read
                $listing['cut'] = true;
                continue;
            }
            if (!$first && microtime(true) >= $until) {
                return false;
            }
            $first = false;
            [$files, $next, $cut, $error] = [[], [], false, null];
            try {
                [$files, $next, $cut] = $step($unit);
            } catch (\Throwable $e) {
                if (!$catch) {
                    throw $e;
                }
                $error = $e->getMessage();
            }
            if ($log !== null) {
                fwrite($log, json_encode(['u' => $unit, 'f' => $files, 'n' => $next] + ($cut ? ['c' => true] : []) + ($error !== null ? ['e' => $error] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
                fflush($log);
            }
            self::record($listing, $unit, $files, $next, $cut, $error);
        }

        return true;
    }

    /**
     * One unit read: out of the queue (it is at its head, or – replayed – somewhere in it), its files counted for its root,
     * its next units at the end of the queue.
     *
     * @param array{queue: list<array{dir: string, depth: int, token: string}>, files: array<string, int>, counts: array<string, int>, cut: bool, folders: int, errors: list<array{dir: string, root: bool, message: string}>} $listing
     * @param array{dir: string, depth: int, token: string} $unit
     * @param array<string, int> $files
     * @param list<array{dir: string, depth: int, token: string}> $next
     */
    private static function record(array &$listing, array $unit, array $files, array $next, bool $cut, ?string $error): void
    {
        $at = array_search($unit, $listing['queue'], true);
        if ($at !== false) {
            array_splice($listing['queue'], (int) $at, 1);
        }
        $root = self::rootOf($unit);
        foreach ($files as $path => $size) {
            if (!isset($listing['files'][(string) $path])) {
                $listing['counts'][$root] = ($listing['counts'][$root] ?? 0) + 1;
            }
            $listing['files'][(string) $path] = $size;
        }
        $listing['queue'] = [...$listing['queue'], ...$next];
        $listing['cut'] = $listing['cut'] || $cut;
        $listing['folders']++;
        if ($error !== null) {
            $listing['errors'][] = ['dir' => $unit['dir'], 'root' => $unit['depth'] === 0 && $unit['token'] === '', 'message' => $error];
        }
    }

    /** @param array{dir: string, depth: int, token: string} $unit */
    private static function rootOf(array $unit): string
    {
        return explode('/', $unit['dir'], 2)[0];
    }

    /**
     * 3.57: is $path a path the copy may use – relative to the backup folder, no "..", "." or empty segment, no backslash or
     * control character, no hidden name, at most 512 bytes? Pure.
     */
    public static function remotePath(string $path): bool
    {
        return $path !== '' && strlen($path) <= 512 && preg_match('/[\x00-\x1f\x7f\\\\]/', $path) !== 1 && preg_match('#(^|/)(\.|/|$)#', $path) !== 1;
    }

    /**
     * 3.57: the cURL options that bound a download – at most $limit bytes (the declared size and the bytes that arrive), a
     * connection made within 30 s, and a transfer that stalls below 1 kB/s for a minute ends.
     *
     * @return array<int, mixed>
     */
    public static function downloadOptions(int $limit): array
    {
        return [CURLOPT_MAXFILESIZE_LARGE => $limit, CURLOPT_NOPROGRESS => false, CURLOPT_XFERINFOFUNCTION => fn (mixed $ch, int $total, int $now): int => $now > $limit ? 1 : 0,
            CURLOPT_CONNECTTIMEOUT => 30, CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 60];
    }
}
