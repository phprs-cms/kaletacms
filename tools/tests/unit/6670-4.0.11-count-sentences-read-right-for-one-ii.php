<?php

declare(strict_types=1);

use Kaleta\Core\Language;

/* ---------- 4.0.11: more count sentences people meet with 1 no longer say "in 1 days", "1 sites" or "1 files" ---------- */
// the count stands after a label ("days left: 1", "Sites without a customer: 1.") or in brackets ("All sites are fine (1).");
// the DomainWatch texts also reach get_health and site_audit as prose – only the wording changes, no key or state;
// no source pin (unit 2610): the views' calls are covered by units 5650/5710 (every used key exists, no unused one stays)
$c4011Texts = [
    'expires on %s (days left: %d)' => ['20.12.2026', 1],
    'expired on %s (days since then: %d) – browsers warn visitors away from the site' => ['20.12.2026', 1],
    '%s expires on %s (days left: %d)' => ['example.cz', '20.12.2026', 1],
    '%s expired on %s (days since then: %d)' => ['example.cz', '20.12.2026', 1],
    'The site certificate expires soon (days left: %d) – check that it renews.' => [1],
    'The domain %s expires soon (days left: %d) – renew it with the registrar.' => ['example.cz', 1],
    'days left: %d' => [1],
    'days since it ended: %d' => [1],
    'days since then: %d' => [1],
    'Sites without a customer: %d.' => [1],
    'Sites now without a customer: %d.' => [1],
    'Sites that belong to %s now: %d.' => ['Example Ltd', 1],
    'Files in Media: %d. The site found what can be cleaned up – nothing changes until you decide.' => [1],
    'records past the new limit: %d' => [1],
    'Items with a field that had an invalid value and was left empty: %d. Check them in the list.' => [1],
    'Images that could not be downloaded: %d' => [1],
    'Nothing waits on the sites (%d).' => [1],
    'Things waiting on the sites: %d, urgent: %d.' => [1, 1],
    'Everything is green on the sites (%d).' => [1],
    'All sites are fine (%d).' => [1],
    'sites: %s' => ['1'],
    'Locations loaded: %d – choose one and save.' => [1],
    'Only an empty folder can be deleted – files in it: %d.' => [1],
    'sessions: %d' => [1],
    'a newer version is waiting – days: %d' => [1],
    'Saved on %s (days since then: %d)' => ['20.12.2026', 1],
];
// a number followed by a word is the sentence that reads wrong for one ("za 1 dní", "1 sites"); the count must also stand
// where the text puts it – a swapped argument order would print the date or the name in its place
$c4011Check = static function (string $text, array $args): array {
    $out = [];
    foreach ([1, 2] as $n) {
        $rendered = vsprintf($text, array_map(static fn ($a) => $a === 1 || $a === '1' ? $n : $a, $args));
        if (preg_match('/(^|\D)' . $n . ' \p{L}/u', $rendered) === 1 || !preg_match('/(:|\() ?' . $n . '(\D|$)/u', $rendered)) {
            $out[] = $rendered;
        }
        foreach ($args as $a) {
            if (is_string($a) && $a !== '1' && !str_contains($rendered, $a)) {
                $out[] = $rendered;
            }
        }
    }

    return $out;
};
$c4011Found = [];
$c4011Missing = [];
foreach (['admin-cs', 'admin-de', 'admin-es'] as $c4011Set) {
    $c4011Dictionary = require KALETA_ROOT . '/system/jazyky/' . $c4011Set . '.php';
    foreach ($c4011Texts as $text => $args) {
        if ($c4011Set === 'admin-cs') {
            array_push($c4011Found, ...$c4011Check($text, $args));
        }
        if (!isset($c4011Dictionary[$text])) {
            $c4011Missing[] = $c4011Set . ': ' . $text;
            continue;
        }
        array_push($c4011Found, ...$c4011Check((string) $c4011Dictionary[$text], $args));
    }
}
foreach (require KALETA_ROOT . '/system/jazyky/admin-de-du.php' as $text => $translation) {
    if (isset($c4011Texts[$text])) {
        array_push($c4011Found, ...$c4011Check((string) $translation, $c4011Texts[$text]));
    }
}
check('4.0.11: the count texts of the console, Domain and mail, Media clean-up, retention, collection import, Connectors and internal files read right for 1 and 2 in English and in every admin dictionary, the count after its label', [$c4011Found, $c4011Missing], [[], []]);

// the old texts are gone from every dictionary (unused keys are not kept)
$c4011Old = ['expires in %d days (%s)', 'expired %d days ago (%s) – browsers warn visitors away from the site', '%s expires in %d days (%s)', '%s expired %d days ago (%s)',
    'The site certificate expires in %d days – check that it renews.', 'The domain %s expires in %d days – renew it with the registrar.', 'in %d days', 'ended %d days ago',
    '%d sites have no customer.', '%d sites have no customer now.', '%d sites belong to %s now.',
    '%d files in Media. The site found what can be cleaned up – nothing changes until you decide.', '%d records are past the new limit',
    '%d items had a field with an invalid value – it was left empty. Check them in the list.', '%d images could not be downloaded',
    'Nothing waits on the %d sites.', 'Everything is green on the %d sites.', 'All %d sites are fine.', '%s sites', '%d locations loaded – choose one and save.',
    'Only an empty folder can be deleted – it holds %d files.', '%d sessions', 'a newer version has waited %d days', 'Saved on %s (%d days ago)',
    '%d things wait on the sites, %d of them urgent.'];
$c4011Left = [];
foreach (glob(KALETA_ROOT . '/system/jazyky/*.php') ?: [] as $c4011File) {
    $c4011Dictionary = require $c4011File;
    foreach ($c4011Old as $c4011Key) {
        if (isset($c4011Dictionary[$c4011Key])) {
            $c4011Left[] = basename($c4011File) . ': ' . $c4011Key;
        }
    }
}
check('4.0.11: the count texts that read wrong for one are gone from every dictionary', $c4011Left, []);

// behaviour: a certificate and a domain one day before and one day after the expiry, in English and in Czech
$c4011Class = Kaleta\Core\DomainWatch::class;
$c4011Now = 1_800_000_000;
$c4011Site = ['site_host' => 'www.example.cz', 'https' => true, 'mail_domain' => 'example.cz', 'smtp_host' => 'smtp.gmail.com', 'report_email' => 'info@example.cz'];
$c4011Dns = fn (string $name, int $type): array => $name === 'example.cz' ? [['type' => 'TXT', 'txt' => 'v=spf1 include:_spf.google.com ~all']]
    : ($name === '_dmarc.example.cz' ? [['type' => 'TXT', 'txt' => 'v=DMARC1; p=none']] : []);
$c4011Texts = [];
$c4011Days = [];
foreach ([1, -1] as $c4011Shift) {
    $c4011At = $c4011Now + $c4011Shift * 86400 + 3600;
    $c4011Result = (new $c4011Class($c4011Dns, fn (string $url): array => [200, json_encode(['events' => [['eventAction' => 'expiration', 'eventDate' => gmdate('c', $c4011At)]]])],
        fn (string $host): int => $c4011At))->collect($c4011Site, $c4011Now);
    $c4011Days[] = [$c4011Result['tls']['days'], $c4011Result['domain']['days']];
    foreach (['en', 'cs'] as $c4011Code) {
        $c4011Lines = Language::runWith($c4011Code, fn (): array => [
            ...array_column(array_filter($c4011Class::rows($c4011Result, false, $c4011Now), fn (array $r): bool => in_array($r['nazev'], [t('Certificate'), t('Domain registration')], true)), 'info'),
            ...array_column($c4011Class::handoverFindings($c4011Result), 'message'),
        ], 'admin-');
        array_push($c4011Texts, ...$c4011Lines);
    }
}
check('4.0.11: Domain and mail and the handover findings say "days left: 1" and "days since then: 1", never "1 days" or "1 dní", in English and in Czech', [
    $c4011Days, count($c4011Texts), array_values(array_filter($c4011Texts, fn (string $s): bool => preg_match('/(^|\D)1 \p{L}/u', $s) === 1)),
    count(array_filter($c4011Texts, fn (string $s): bool => preg_match('/(days left|days since then|zbývá dní|dní od té doby): 1\)/u', $s) === 1)),
], [[[1, 1], [-1, -1]], 16, [], 12]);
