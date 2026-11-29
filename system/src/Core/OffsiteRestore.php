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

    /** 3.57: seconds one batch of restoreFiles() downloads for; the rest continues with the next request. */
    public const int FILES_SECONDS = 20;

    /** 3.57: a run of restoreFiles() not continued for this long is over – a new one starts with a fresh listing. */
    public const int FILES_HOURS = 24;

    /** 3.57: at most this many files a listing of the copy reads (media/ and private/ each). */
    public const int SCAN_LIMIT = 200000;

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
            $get($name, $part, self::DOWNLOAD_LIMIT);
            BackupEncryption::inspect($part); // throws when it is not an encrypted backup of this format
            if (!@rename($part, Backup::FOLDER . '/' . $name)) {
                throw new \RuntimeException(t('The backup cannot be decrypted here – check the write permissions of storage/zalohy.'));
            }
            @touch(Backup::FOLDER . '/' . $name); // the newest of the uploaded copies – the rotation keeps it
        } finally {
            $close();
            @unlink($part);
        }

        return $name;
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
     * (Settings → Backups). The first batch ($start) lists media/ and private/ of the copy and keeps what is missing here; every
     * batch downloads for at most $seconds, the next request continues (FILES_STATE). A file that is here is never overwritten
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
            $state = $start ? null : self::filesState();
            if (!$start && ($state === null || ($state['faze'] ?? '') === 'done')) {
                throw new \RuntimeException(t('There is no run of “Bring back missing files” to continue. Start it again in Settings → Backups and updates.'));
            }
            $state ??= ['faze' => 'list', 'start' => time(), 'at' => time(), 'pending' => [], 'total' => 0, 'media' => 0, 'private' => 0, 'present' => 0,
                'skipped' => 0, 'failed' => 0, 'needs_key' => 0, 'other_key' => 0, 'errors' => []];
            $began = microtime(true);
            [, $close, , , $get, $scan] = RemoteBackup::open($s);
            try {
                if ($state['faze'] === 'list') {
                    self::listMissing($state, $scan);
                }
                self::fetchMissing($state, $get, $seconds - (int) (microtime(true) - $began), $s);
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

    /** @param array<string, mixed> $state */
    private static function saveFilesState(array $state): void
    {
        file_put_contents(self::FILES_STATE, (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * The first batch: the files of media/ and private/ of the copy that the site lacks – the rest is counted (here already,
     * a name or a type the site does not take, too large).
     *
     * @param array<string, mixed> $state
     * @param callable(string): array<string, int> $scan
     */
    private static function listMissing(array &$state, callable $scan): void
    {
        $remote = [];
        $failure = null;
        foreach (['media', 'private'] as $folder) {
            try {
                $remote += $scan($folder);
            } catch (\Throwable $e) {
                $failure ??= $e; // a folder the copy never had cannot be listed on some FTP servers – the other one still counts
                self::note($state, $folder . '/: ' . $e->getMessage());
            }
        }
        if ($remote === [] && $failure !== null) {
            throw new \RuntimeException($failure->getMessage(), 0, $failure);
        }
        [$state['pending'], $present, $skipped] = self::missingFiles($remote, fn (string $path): bool => file_exists(KALETA_ROOT . '/' . $path));
        $state['present'] += $present;
        $state['skipped'] += count($skipped);
        foreach (array_slice($skipped, 0, 5) as $name) {
            self::note($state, t('Skipped (not a file the site takes): %s', $name));
        }
        $state['total'] = count($remote);
        $state['faze'] = 'copy';
    }

    /**
     * Which files of the copy the site lacks (pure apart from $exists): remote path => size of the files to bring back, how
     * many are here already, and the names the site does not take (localTarget) or that exceed DOWNLOAD_LIMIT.
     *
     * @param array<string, int> $remote
     * @param callable(string): bool $exists the local path (relative to the site root)
     * @return array{0: array<string, int>, 1: int, 2: list<string>}
     */
    public static function missingFiles(array $remote, callable $exists): array
    {
        $pending = [];
        $present = 0;
        $skipped = [];
        ksort($remote);
        foreach ($remote as $path => $size) {
            $path = (string) $path;
            $target = self::localTarget($path);
            if ($target === null || $size > self::DOWNLOAD_LIMIT) {
                $skipped[] = $path;
            } elseif ($exists($target)) {
                $present++;
            } else {
                $pending[$path] = (int) $size;
            }
        }

        return [$pending, $present, $skipped];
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
            $part = Backup::FOLDER . '/.fetch-' . bin2hex(random_bytes(6)) . '.part';
            $plain = $part . '.plain';
            try {
                $get($remote, $part, self::DOWNLOAD_LIMIT);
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
     * (remotePath) is left out.
     *
     * @param callable(string): array<string, array{0: string, 1: int}> $read
     * @return array<string, int>
     */
    public static function walkFolder(string $folder, callable $read): array
    {
        $files = [];
        $folder = trim($folder, '/');
        $queue = [[$folder, 0]];
        while ($queue !== [] && count($files) < self::SCAN_LIMIT) {
            [$dir, $depth] = array_shift($queue);
            foreach ($read($dir) as $name => [$type, $size]) {
                $path = ($dir === '' ? '' : $dir . '/') . $name;
                if (!self::remotePath($path)) {
                    continue;
                }
                if ($type === 'dir' && $folder !== '' && $depth < 12) {
                    $queue[] = [$path, $depth + 1];
                } elseif ($type === 'file' && ($folder !== '' || str_starts_with((string) $name, 'kaleta-'))) {
                    $files[$path] = $size;
                }
            }
        }

        return $files;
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
