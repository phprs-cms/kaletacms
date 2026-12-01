<?php
/**
 * 3.60 (CORE-2 3.x half, SCHEMA-3 conditions, NEW-4): Core\Updater::majorBlocker refuses a new major version not only while
 * the site does not run the newest 3.x release but also while work of the site is unfinished – the database behind the
 * files, data migrations still running, the check of imported content, job enquiries still moving (0120), private files
 * of before 3.46 still to seal, any import in progress, a restore running, a time-zone conversion running, a newsletter in
 * the middle of sending. Each
 * reason is one translated sentence; a check that fails is a reason too (fails closed), never an exception. Minor 3.x
 * updates are not affected (majorBlocker without Settings keeps its 3.15 answer; install() asks only for a major).
 */

declare(strict_types=1);

use Kaleta\Core\Db;
use Kaleta\Core\Language;
use Kaleta\Core\Migration;
use Kaleta\Core\RestoreLedger;
use Kaleta\Core\Settings;
use Kaleta\Core\Updater;

if (!extension_loaded('pdo_sqlite')) {
    check('3.60 CORE-2: the major gate tests need pdo_sqlite', true, true);

    return;
}

/** A Settings over an SQLite database with the newsletter tables ($tables) and the time-zone conversions; $values over a site that is fully migrated. */
$u5620Site = static function (array $values = [], bool $tables = true): array {
    $db = new Db('sqlite::memory:', '', '');
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    (new ReflectionProperty($db, 'pdo'))->setValue($db, $pdo);
    $pdo->exec('CREATE TABLE ka_time_zone_conversions (id INTEGER PRIMARY KEY, finished_at TEXT NULL)');
    if ($tables) {
        $pdo->exec("CREATE TABLE ka_newsletters (id INTEGER PRIMARY KEY, status TEXT NOT NULL DEFAULT 'draft')");
        $pdo->exec('CREATE TABLE ka_newsletter_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, newsletter_id INTEGER NOT NULL, subscriber_id INTEGER NOT NULL, next_attempt TEXT NULL, sent_at TEXT NULL)');
    }
    $s = new Settings($db);
    (new ReflectionProperty(Settings::class, 'values'))->setValue($s, $values + ['db_version' => (string) Migration::latest(), 'data_migrations' => implode(',', Migration::DATA)] + Settings::DEFAULTS);
    (new ReflectionProperty(Settings::class, 'lazyRead'))->setValue($s, array_fill_keys((new ReflectionMethod(Settings::class, 'keysWith'))->invoke(null, 'lazy'), true));

    return [$s, $db, $pdo];
};
$u5620Root = sys_get_temp_dir() . '/kaleta-5620-' . bin2hex(random_bytes(4));
mkdir($u5620Root . '/storage/import/sources', 0775, true);
mkdir($u5620Root . '/storage/zalohy', 0775, true);
$u5620Language = 'en';
$u5620Work = static function (Settings $s, ?Db $db = null) use (&$u5620Language, $u5620Root): array {
    [$code, $register] = $u5620Language === 'de-du' ? ['de', 'informal'] : [$u5620Language, 'formal'];

    return Language::runWith($code, static fn (): array => Updater::unfinishedWork($s, $db, $u5620Root), 'admin-', $register);
};
$u5620Says = static fn (array $reasons, string $part): bool => count($reasons) === 1 && str_contains($reasons[0], $part);

[$u5620Clean, $u5620CleanDb] = $u5620Site();
check('3.60 CORE-2: a fully migrated site with nothing in progress has no unfinished work', $u5620Work($u5620Clean, $u5620CleanDb), []);

check('3.60 CORE-2/SCHEMA-3: the database behind the files, data migrations still running, the import recheck, job enquiries moving and unsealed private files each refuse', [
    $u5620Says($u5620Work($u5620Site(['db_version' => '1'])[0]), 'is not up to date with version ' . KALETA_VERSION),
    $u5620Says($u5620Work($u5620Site(['data_migrations' => ''])[0]), 'is not up to date with version'),
    $u5620Says($u5620Work($u5620Site(['data_migrations_unfinished' => '0120-applications-move'])[0]), 'Data migrations of this site have not finished yet'),
    $u5620Says($u5620Work($u5620Site(['imported_recheck' => '{"after":null,"checked":100,"changed":0,"done":false}'])[0]), 'The check of imported content'),
    $u5620Work($u5620Site(['imported_recheck' => '{"after":null,"checked":100,"changed":0,"done":true}'])[0]),
    $u5620Says($u5620Work($u5620Site(['applications_move_until' => '42'])[0]), 'Job applications are still being moved'),
    $u5620Work($u5620Site(['applications_move_until' => '0'])[0]),
    $u5620Says($u5620Work($u5620Site(['private_files_unsealed' => '1'])[0]), 'Private files from before version 3.46'),
    $u5620Says($u5620Work($u5620Site(['private_files_sealing' => 'internal_files:7'])[0]), 'Private files from before version 3.46'),
], [true, true, true, true, [], true, [], true, true]);

// NEW-4: an import whose phase writes to the site; a preview, a finished one, the rows of an item import and a migration report do not count
$u5620Import = static function (string $name, string $content) use ($u5620Root, $u5620Clean, $u5620CleanDb, $u5620Work): array {
    file_put_contents($u5620Root . '/storage/import/' . $name, $content); // $name may be sources/… (Import\Batch)
    $reasons = $u5620Work($u5620Clean, $u5620CleanDb);
    unlink($u5620Root . '/storage/import/' . $name);

    return $reasons;
};
check('3.60 NEW-4: any import in progress refuses (WordPress, website, Kaleta, and Ghost, Blogger… in storage/import/sources); a preview, a fetch, a finished import, an unreadable state or another file does not', [
    $u5620Says($u5620Import('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"import"}'), 'An import into this site has not finished'),
    $u5620Says($u5620Import('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"obrazky"}'), 'An import into this site has not finished'),
    $u5620Says($u5620Import('web-0123456789abcdef.json', '{"id":"0123456789abcdef","faze":"import"}'), 'An import into this site has not finished'),
    $u5620Says($u5620Import('kaleta-stav-0123456789abcdef.json', '{"soubor":"x.zip","faze":"data"}'), 'An import into this site has not finished'),
    $u5620Says($u5620Import('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"something-new"}'), 'An import into this site has not finished'),
    $u5620Import('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"nahled"}'),
    $u5620Import('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"hotovo"}'),
    $u5620Import('kaleta-stav-0123456789abcdef.json', '{"soubor":"x.zip","faze":"hotovo"}'),
    $u5620Import('stav-0123456789abcdef.json', 'not json'),
    $u5620Import('web-0123456789abcdef.rows.json', '[1,2,3]'),
    $u5620Import('parita-0123456789abcdef.json', '{"faze":"kontrola"}'),
    $u5620Says($u5620Import('sources/stav-0123456789abcdef.json', '{"soubor":"ghost-blog.json","zdroj":"ghost","faze":"import"}'), 'An import into this site has not finished'),
    $u5620Says($u5620Import('sources/stav-0123456789abcdef.json', '{"soubor":"blogger-blog.xml","zdroj":"blogger","faze":"obrazky"}'), 'An import into this site has not finished'),
    $u5620Import('sources/stav-0123456789abcdef.json', '{"soubor":"ghost-blog.json","zdroj":"ghost","faze":"stahovani"}'),
    $u5620Import('sources/stav-0123456789abcdef.json', '{"soubor":"ghost-blog.json","zdroj":"ghost","faze":"hotovo"}'),
    $u5620Import('web-0123456789abcdef.json', '{"id":"0123456789abcdef","faze":"hledani"}'),
], [true, true, true, true, true, [], [], [], [], [], [], true, true, [], [], []]);

// an import state untouched for WpFile::KEEP_DAYS is abandoned – it no longer holds the major version back, in either folder
// (the daily clean-up deletes most of them at that age; the Kaleta import's state, which it keeps, would block 4.0 for ever)
$u5620Aged = static function (string $name, string $content, int $days) use ($u5620Root, $u5620Clean, $u5620CleanDb, $u5620Work): array {
    file_put_contents($u5620Root . '/storage/import/' . $name, $content);
    touch($u5620Root . '/storage/import/' . $name, time() - $days * 86400);
    $reasons = $u5620Work($u5620Clean, $u5620CleanDb);
    unlink($u5620Root . '/storage/import/' . $name);

    return $reasons;
};
$u5620Keep = Kaleta\Core\WpFile::KEEP_DAYS;
check('3.60 NEW-4: an import untouched for more than WpFile::KEEP_DAYS days is abandoned and does not count (storage/import and storage/import/sources); one a day younger still does', [
    $u5620Aged('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"import"}', $u5620Keep + 1),
    $u5620Aged('web-0123456789abcdef.json', '{"id":"0123456789abcdef","faze":"import"}', $u5620Keep + 1),
    $u5620Aged('kaleta-stav-0123456789abcdef.json', '{"soubor":"x.zip","faze":"data"}', $u5620Keep + 1),
    $u5620Aged('sources/stav-0123456789abcdef.json', '{"soubor":"ghost-blog.json","zdroj":"ghost","faze":"import"}', $u5620Keep + 1),
    $u5620Says($u5620Aged('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"import"}', $u5620Keep - 1), 'An import into this site has not finished'),
    $u5620Says($u5620Aged('kaleta-stav-0123456789abcdef.json', '{"soubor":"x.zip","faze":"data"}', $u5620Keep - 1), 'An import into this site has not finished'),
    $u5620Says($u5620Aged('sources/stav-0123456789abcdef.json', '{"soubor":"ghost-blog.json","zdroj":"ghost","faze":"import"}', $u5620Keep - 1), 'An import into this site has not finished'),
    $u5620Says($u5620Import('stav-0123456789abcdef.json', '{"soubor":"a.xml","faze":"import"}'), $u5620Keep . ' days no longer holds the update back'),
], [[], [], [], [], true, true, true, true]);

// the daily clean-up (WpFile::purgeOld) takes the states of Import\Batch in sources/ too – never an export there, never the
// state of a Kaleta import (it names the backup made before the site was emptied)
$u5620Purge = sys_get_temp_dir() . '/kaleta-5620-purge-' . bin2hex(random_bytes(4));
mkdir($u5620Purge . '/sources', 0775, true);
foreach (['sources/stav-0123456789abcdef.json' => $u5620Keep + 1, 'sources/stav-fedcba9876543210.json' => $u5620Keep - 1, 'sources/stav-0123456789abcdef.json.tmp' => 2,
    'sources/ghost-blog.json' => 400, 'sources/blogger-blog.xml' => 400, 'sources/obrazek-0123456789ab.tmp' => 400, 'kaleta-stav-0123456789abcdef.json' => 400, 'stav-0123456789abcdef.json' => $u5620Keep + 1] as $u5620Name => $u5620Days) {
    touch($u5620Purge . '/' . $u5620Name, time() - $u5620Days * 86400 - 60);
}
$u5620Deleted = Kaleta\Core\WpFile::purgeOld($u5620Purge, time());
$u5620Left = [...array_values(array_diff(scandir($u5620Purge) ?: [], ['.', '..', 'sources'])), ...array_map(static fn (string $f): string => 'sources/' . $f, array_values(array_diff(scandir($u5620Purge . '/sources') ?: [], ['.', '..'])))];
sort($u5620Left);
array_map('unlink', [...(glob($u5620Purge . '/sources/*') ?: []), ...(glob($u5620Purge . '/*.*') ?: [])]);
@rmdir($u5620Purge . '/sources');
@rmdir($u5620Purge);
check('3.60: WpFile::purgeOld deletes the abandoned states of Import\Batch in sources/ (and their temporary files after a day), never an export there or the state of a Kaleta import', [$u5620Deleted, $u5620Left],
    [3, ['kaleta-stav-0123456789abcdef.json', 'sources/blogger-blog.xml', 'sources/ghost-blog.json', 'sources/obrazek-0123456789ab.tmp', 'sources/stav-fedcba9876543210.json']]);

// NEW-4: a restore – its state file (a request died in it or one restores right now) or another request holding its lock
file_put_contents($u5620Root . '/storage/zalohy/.restore-state', 'x');
$u5620RestoreFile = $u5620Work($u5620Clean, $u5620CleanDb);
unlink($u5620Root . '/storage/zalohy/.restore-state');
RestoreLedger::$busy = true;
$u5620RestoreBusy = $u5620Work($u5620Clean, $u5620CleanDb);
RestoreLedger::$busy = false;
check('3.60 NEW-4: a restore that has not finished refuses (its state file, or another request restoring now)', [
    $u5620Says($u5620RestoreFile, 'A restore from a backup has not finished yet'), $u5620Says($u5620RestoreBusy, 'A restore from a backup has not finished yet'),
], [true, true]);

// a time-zone conversion still running (the background job "time_zone" continues it); a finished one does not count
[$u5620Zone, $u5620ZoneDb, $u5620ZonePdo] = $u5620Site();
$u5620ZonePdo->exec("INSERT INTO ka_time_zone_conversions (id, finished_at) VALUES (1, '2026-11-30 10:00:00')");
$u5620ZoneDone = $u5620Work($u5620Zone, $u5620ZoneDb);
$u5620ZonePdo->exec('INSERT INTO ka_time_zone_conversions (id, finished_at) VALUES (2, NULL)');
check('3.60 review: a time-zone conversion still running refuses; a finished one does not', [
    $u5620ZoneDone, $u5620Says($u5620Work($u5620Zone, $u5620ZoneDb), 'Saved dates are still being converted to the new time zone'),
], [[], true]);

// NEW-4: a newsletter in the middle of sending (or paused with recipients left); one that is sent, or whose rows are all done, does not count
[$u5620Mail, $u5620MailDb, $u5620MailPdo] = $u5620Site();
$u5620MailPdo->exec("INSERT INTO ka_newsletters (id, status) VALUES (1, 'sent'), (2, 'sending'), (3, 'paused'), (4, 'sending')");
$u5620MailPdo->exec("INSERT INTO ka_newsletter_queue (newsletter_id, subscriber_id, next_attempt, sent_at) VALUES (1, 1, NULL, '2026-11-30 10:00:00'), (4, 1, NULL, '2026-11-30 10:00:00')");
$u5620Quiet = $u5620Work($u5620Mail, $u5620MailDb);
$u5620MailPdo->exec("INSERT INTO ka_newsletter_queue (newsletter_id, subscriber_id, next_attempt) VALUES (2, 1, '2026-12-01 10:00:00'), (3, 2, '2026-12-01 10:00:00')");
$u5620Sending = $u5620Work($u5620Mail, $u5620MailDb);
check('3.60 NEW-4: a newsletter with recipients still to send (sending or paused) refuses and says how many; sent ones and finished queues do not', [
    $u5620Quiet, $u5620Says($u5620Sending, 'A newsletter is in the middle of sending (2)'),
], [[], true]);

// fails closed: a check that cannot run is a reason, never an exception; a database behind the files skips the newsletter query
check('3.60 CORE-2: a check that fails refuses with a reason instead of throwing; a database behind the files is the only reason given', [
    $u5620Says($u5620Work(...array_slice($u5620Site([], false), 0, 2)), 'Kaleta could not check that no work is left unfinished'),
    $u5620Says($u5620Work(...array_slice($u5620Site(['db_version' => '1'], false), 0, 2)), 'is not up to date with version'),
], [true, true]);

// several at once: one sentence each, in a fixed order
check('3.60 CORE-2: several unfinished things give one sentence each', count($u5620Work($u5620Site(['applications_move_until' => '5', 'private_files_unsealed' => '1', 'data_migrations_unfinished' => 'x'])[0])), 3);

// majorBlocker: the release comes first; without Settings it answers as in 3.15 (what minor updates and old callers see)
$u5620State = ['nastaveno' => true, 'nova' => null, 'vyzaduje_php' => null, 'vyzaduje_rozsireni' => null, 'chyba' => null, 'stale' => false, 'refused' => false];
[$u5620Busy] = $u5620Site(['applications_move_until' => '5']);
check('3.60 CORE-2: majorBlocker – a newer 3.x release still comes first; with the site\'s Settings unfinished work refuses; without them (3.15 callers) only the release counts', Language::runWith('en', static fn (): array => [
    str_starts_with((string) Updater::majorBlocker(['nova' => ['verze' => '3.61.0']] + $u5620State, '3.60.0', $u5620Busy), 'Install version 3.61.0 first'),
    str_contains((string) Updater::majorBlocker($u5620State, '3.60.0', $u5620Busy), 'Job applications are still being moved'),
    Updater::majorBlocker($u5620State, '3.60.0', $u5620Clean, $u5620CleanDb),
    Updater::majorBlocker($u5620State, '3.60.0'),
], 'admin-'), [true, true, null, null]);

// the installation of a major version refuses before the update source is even asked
$u5620Refused = null;
if (class_exists(ZipArchive::class) && function_exists('sodium_crypto_sign_verify_detached')) {
    try {
        Language::runWith('en', static fn () => (new Updater($u5620Busy, major: true))->install(null, '4.0.0'), 'admin-');
    } catch (RuntimeException $e) {
        $u5620Refused = $e->getMessage();
    }
} else {
    $u5620Refused = 'Job applications are still being moved'; // no zip or sodium: install() stops even earlier
}
check('3.60 CORE-2: Updater::install of a major version throws the unfinished work before it downloads anything', str_contains((string) $u5620Refused, 'Job applications are still being moved'), true);

// every sentence is translated into Czech, German (both registers) and Spanish: each case that gives one reason, run in each
// language, says something else than in English – ten different sentences
$u5620Reasons = static function () use ($u5620Site, $u5620Work, $u5620Import, $u5620Root, $u5620Clean, $u5620CleanDb, $u5620ZoneDb, $u5620Zone, $u5620Mail, $u5620MailDb): array {
    file_put_contents($u5620Root . '/storage/zalohy/.restore-state', 'x');
    $restore = $u5620Work($u5620Clean, $u5620CleanDb);
    unlink($u5620Root . '/storage/zalohy/.restore-state');
    $all = [
        $u5620Work($u5620Site(['db_version' => '1'])[0]),
        $u5620Work($u5620Site(['data_migrations_unfinished' => 'x'])[0]),
        $u5620Work($u5620Site(['imported_recheck' => '{"after":null,"checked":1,"changed":0,"done":false}'])[0]),
        $u5620Work($u5620Site(['applications_move_until' => '42'])[0]),
        $u5620Work($u5620Site(['private_files_unsealed' => '1'])[0]),
        $u5620Import('sources/stav-0123456789abcdef.json', '{"soubor":"ghost-blog.json","faze":"import"}'),
        $restore,
        $u5620Work($u5620Zone, $u5620ZoneDb),
        $u5620Work($u5620Mail, $u5620MailDb),
        $u5620Work(...array_slice($u5620Site([], false), 0, 2)),
    ];

    return array_map(static fn (array $reasons): string => count($reasons) === 1 ? (string) $reasons[0] : 'not one reason: ' . count($reasons), $all);
};
$u5620English = $u5620Reasons();
$u5620Untranslated = [];
foreach (['cs', 'de', 'de-du', 'es'] as $u5620Language) {
    foreach ($u5620Reasons() as $u5620I => $u5620Sentence) {
        if ($u5620Sentence === $u5620English[$u5620I] || str_starts_with($u5620Sentence, 'not one reason')) {
            $u5620Untranslated[] = $u5620Language . ': ' . $u5620English[$u5620I];
        }
    }
}
$u5620Language = 'en';
check('3.60 CORE-2: the ten sentences of the major gate are distinct and translated (cs, de formal and informal, es)',
    [count(array_unique(array_filter($u5620English, static fn (string $t): bool => !str_starts_with($t, 'not one reason')))), $u5620Untranslated], [10, []]);

foreach (['/storage/import/sources', '/storage/import', '/storage/zalohy', '/storage', ''] as $u5620Dir) {
    @rmdir($u5620Root . $u5620Dir);
}
