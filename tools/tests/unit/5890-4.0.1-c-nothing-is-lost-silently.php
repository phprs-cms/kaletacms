<?php

declare(strict_types=1);

use Kaleta\Builder\Check;
use Kaleta\Core\Calendar;
use Kaleta\Core\Db;
use Kaleta\Core\Language;
use Kaleta\Core\Mail;
use Kaleta\Front\Forms;

/* ---------- 4.0.1 C: a form's recipients are checked, spam is no enquiry in a count, an unstored file is said, mail given up on shows ---------- */

// form recipients: each part that is no address is named; nobody at all only without a valid recipient and a site e-mail
$c401Build = fn (string $to, string $bcc = ''): array => ['v' => 1, 'deti' => [['id' => 's1', 'typ' => 'sekce', 'deti' => [['id' => 'f1', 'typ' => 'formular', 'obsah' => ['prijemce' => $to, 'skryta_kopie' => $bcc]]]]]];
$c401Found = fn (string $to, string $bcc, string $site): array => Language::runWith('en', fn (): array => array_map(
    fn (array $f): string => $f['id'] . ': ' . strtok($f['zprava'], '–:'), Check::formRecipients($c401Build($to, $bcc), $site)));
check('4.0.1: formRecipients – nothing for an empty field with a site e-mail, valid addresses however separated and a valid one on a site without its e-mail', [
    $c401Found('', '', 'info@example.com'), $c401Found('a@example.com; b@example.com c@example.com', 'd@example.com', ''), $c401Found('', 'd@example.com', ''),
    Check::formRecipients(['v' => 1, 'deti' => [['id' => 't', 'typ' => 'text', 'obsah' => ['prijemce' => 'x']]]], '')], [[], [], [], []]);
check('4.0.1: formRecipients – every part that is no address is named once (a typo, a token, the hidden copy); nobody left and no site e-mail is a second finding', [
    $c401Found('sales@example, a@example.com', '{{fact.mail}} sales@example', 'info@example.com'), $c401Found('sales@example', '', ''), $c401Found('', '', ''), $c401Found('', '', 'info')], [
    ['f1: The form sends no notification to sales@example, {{fact.mail}} '],
    ['f1: The form sends no notification to sales@example ', 'f1: Nobody gets an e-mail about what the form sends'],
    ['f1: Nobody gets an e-mail about what the form sends'], ['f1: Nobody gets an e-mail about what the form sends']]);
check('4.0.1: the recipients of a notification are as before – invalid parts skipped, no second copy, the site e-mail as the fallback', [
    Forms::recipients('sales@example, A@example.com a@example.com', 'a@example.com;b@example.com', 'info@example.com'), Forms::recipients('nonsense', '', 'info@example.com')],
    [[['A@example.com'], ['b@example.com']], [['info@example.com'], []]]);

// a file that cannot be stored: false without a warning (App::handleError throws one – the enquiry would be lost too)
$c401Dir = sys_get_temp_dir() . '/kaleta-401c-' . bin2hex(random_bytes(4));
file_put_contents($c401Dir, 'a file where the folder should be');
set_error_handler(Kaleta\Core\App::handleError(...));
try {
    $c401Stored = Forms::storeFile($c401Dir, $c401Dir . '/2026/12/a.pdf');
} catch (Throwable $e) {
    $c401Stored = $e::class;
} finally {
    restore_error_handler();
    unlink($c401Dir);
}
check('4.0.1: a target folder that cannot be made answers false, it never throws', $c401Stored, false);

// SQLite copies of the two tables
$c401Db = new Db('sqlite::memory:', '', '');
$c401Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
(new ReflectionProperty($c401Db, 'pdo'))->setValue($c401Db, $c401Pdo);
$c401Pdo->exec("CREATE TABLE ka_poptavky (idp INTEGER PRIMARY KEY, datum TEXT, zdroj TEXT, stranka TEXT, kategorie TEXT NOT NULL DEFAULT '')");
$c401Pdo->exec("INSERT INTO ka_poptavky (datum, zdroj, stranka, kategorie) VALUES ('2026-12-01 10:00:00', 'kolekce:3', '/events/yoga', ''), ('2026-12-01 11:00:00', 'kolekce:3', '/events/yoga', 'sales'),
    ('2026-12-01 12:00:00', 'kolekce:3', '/en/events/yoga?x=1', 'spam')");
check('4.0.1: a registration sorted as spam takes no place of an event', Calendar::registered($c401Db, ['idk' => 3, 'seo_link' => 'events'], ['seo_link' => 'yoga', 'data' => []], ['start' => 'start', 'repeat' => '']), 2);

$c401Pdo->exec("CREATE TABLE ka_posta (idp INTEGER PRIMARY KEY, vytvoreno TEXT, odeslano TEXT, pokusu INTEGER, dalsi_pokus TEXT, chyba TEXT NOT NULL DEFAULT '')");
$c401None = Mail::givenUp($c401Db, '2026-12-01 00:00:00');
$c401Mail = $c401Pdo->prepare('INSERT INTO ka_posta (vytvoreno, odeslano, pokusu, dalsi_pokus, chyba) VALUES (?, ?, ?, ?, ?)');
foreach ([['2026-11-20 10:00:00', null, 5, null, 'older than the period'], ['2026-12-02 10:00:00', null, 5, null, 'first'], ['2026-12-02 11:00:00', null, 5, null, 'second'],
    ['2026-12-02 12:00:00', '2026-12-02 12:00:01', 5, null, ''], ['2026-12-02 12:00:00', null, 4, '2026-12-03 00:00:00', 'still trying'], ['2026-12-02 12:00:00', null, 1, null, 'a test e-mail'],
    ['2026-12-02 12:00:00', null, 2, null, Mail::LINK_EXPIRED], ['2026-12-02 12:00:00', null, 1, null, Mail::WITHDRAWN], ['2026-12-02 12:00:00', null, 1, null, Mail::LEFT_OUT_OF_BACKUP]] as $c401Row) {
    $c401Mail->execute($c401Row);
}
check('4.0.1: Mail::givenUp – only messages of the period the queue gave up on after the last attempt, with the newest error', [$c401None, Mail::givenUp($c401Db, '2026-12-01 00:00:00')],
    [['count' => 0, 'error' => ''], ['count' => 2, 'error' => 'second']]);

// every count of enquiries leaves spam out, or is named here with the reason (a rule over the tree, as 2256 for the rows)
$c401Exempt = [
    'src/Core/Retention.php' => ['SELECT COUNT(*) FROM {poptavky} WHERE datum < ?' => 'what the retention deletes – spam too'],
    'src/Core/Backup.php' => ['SELECT COUNT(*) FROM {poptavky} WHERE datum > ?' => 'whether anything changed since the last backup'],
    'src/Core/Handover.php' => ['SELECT COUNT(*) FROM {poptavky} WHERE prirazeno = ?' => 'every record handed over with a person', 'SELECT prirazeno AS idu, COUNT(*)' => 'every record handed over with a person'],
    'src/Core/Contacts.php' => ['SELECT contact_id, COUNT(*)' => 'the records linked to a customer'],
    'src/Core/ApplicationMove.php' => ['SELECT formular, zdroj, COUNT(*)' => 'what a move to Applications would take', 'SELECT COUNT(*) FROM {poptavky} p WHERE formular = ?' => 'what a move to Applications left'],
    'src/Admin/Modules/Enquiries.php' => ['\'SELECT COUNT(*) FROM {poptavky} \' . $whereParts' => 'the list: $whereParts carries the filter of the kind'],
    'src/Admin/Modules/Extensions.php' => ['\'SELECT COUNT(*) FROM {poptavky}\'' => 'the data a switched-off feature keeps'],
    'src/Fleet/Heartbeat.php' => ['\'SELECT COUNT(*) FROM {poptavky} WHERE stav = 0\'' => 'the heartbeat of 2.9 – not changed in 4.0.1 (workload() leaves spam out)', '\'SELECT COUNT(*) FROM {poptavky} WHERE datum > ?\'' => 'the heartbeat of 2.9 – not changed in 4.0.1'],
];
$c401Missing = [];
$c401Used = [];
$c401Seen = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/src', FilesystemIterator::SKIP_DOTS)) as $c401File) {
    $c401Rel = substr((string) $c401File, strlen(KALETA_SYSTEM) + 1);
    foreach (str_ends_with($c401Rel, '.php') ? file((string) $c401File) ?: [] : [] as $c401Line => $c401Text) {
        if (preg_match('/SELECT[^;]*COUNT\(\*\)[^;]*FROM \{(?:poptavky|enquiries)\}/', $c401Text) !== 1) {
            continue;
        }
        $c401Seen++;
        if (preg_match('/NOT_SPAM|\$notSpam|kategorie (?:<>|=) \'spam\'/', $c401Text) === 1) {
            continue;
        }
        $c401Reasons = array_filter(array_keys($c401Exempt[$c401Rel] ?? []), fn (string $needle): bool => str_contains($c401Text, $needle));
        if ($c401Reasons === []) {
            $c401Missing[] = $c401Rel . ':' . ($c401Line + 1);
        }
        foreach ($c401Reasons as $c401Needle) {
            $c401Used[$c401Rel . ' · ' . $c401Needle] = true;
        }
    }
}
$c401Stale = [];
foreach ($c401Exempt as $c401Rel => $c401Needles) {
    foreach (array_keys($c401Needles) as $c401Needle) {
        if (!isset($c401Used[$c401Rel . ' · ' . $c401Needle])) {
            $c401Stale[] = $c401Rel . ' · ' . $c401Needle;
        }
    }
}
check('4.0.1: every count of enquiries leaves spam out or is named with its reason; no exemption is stale', [$c401Seen > 25, $c401Missing, $c401Stale], [true, [], []]);
