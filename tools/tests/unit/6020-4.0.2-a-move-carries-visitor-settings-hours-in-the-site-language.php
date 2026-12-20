<?php

declare(strict_types=1);

use Kaleta\Builder\CollectionSchema;
use Kaleta\Core\Hours;
use Kaleta\Core\Settings;
use Kaleta\Core\SettingsRules;
use Kaleta\Core\SiteImport;

/* ---------- 4.0.2: a site move carries the cookie bar and the accessibility toolbar; opening hours in the site's language ---------- */

$m402Exported = Settings::keysWith('export');
check('4.0.2 move: the cookie bar, the consent log, lead attribution and the accessibility toolbar go into an export', array_diff(
    ['cookies_mode', 'cookies_text', 'cookies_policy_url', 'cookies_log', 'cookies_log_months', 'lead_attribution', 'accessibility_toolbar'], $m402Exported), []);
check('4.0.2 move: no analytics ID, code field or secret is ever exported', [array_values(array_intersect($m402Exported, ['ga4_id', 'gtm_id', 'matomo_url', 'matomo_id', 'plausible_domain', 'site_email', 'health_token', ...Settings::keysWith('secret')])),
    array_values(array_filter($m402Exported, fn (string $k): bool => in_array(explode(':', Settings::DECLARATIONS[$k]['type'] ?? '')[0], ['kod', 'tajne'], true)))], [[], []]);
check('4.0.2 move: an imported value is checked like in the form', [SettingsRules::verifyValue('cookies_mode', 'externi'), SettingsRules::verifyValue('cookies_mode', '<script>'), SettingsRules::verifyValue('cookies_log_months', '999'), SettingsRules::verifyValue('accessibility_toolbar', '1')],
    ['externi', null, '120', '1']);

$m402Listed = array_merge(...array_values(SiteImport::NOT_CARRIED));
check('4.0.2 move: what the import lists as not carried really is not exported, and is a setting', [array_values(array_intersect($m402Listed, $m402Exported)), array_values(array_diff($m402Listed, array_keys(Settings::DEFAULTS)))], [[], []]);
// a setting of these screens that an export leaves out has to be in the list: a new one is either exported or named
check('4.0.2 move: every setting of the visitor, mail, Claude and security screens is exported or on the list', array_keys(array_filter(Settings::DECLARATIONS,
    fn (array $d, string $k): bool => in_array($d['tab'] ?? '', ['seo', 'analytics', 'cookies', 'mail', 'reports', 'webhooks', 'extensions', 'claude', 'agency', 'security', 'firewall'], true)
        && !in_array($k, $m402Exported, true) && !in_array($k, $m402Listed, true), ARRAY_FILTER_USE_BOTH)), []);

// the days of each line as numbers, 1 = Monday; null = the text is refused
$m402Days = fn (string $text, string $language): ?array => ($rows = Hours::parseOpeningHours($text, $language)) === null ? null
    : array_map(fn (array $r): string => implode('', array_map(fn (string $d): int => (int) array_search($d, Hours::DAYS, true) + 1, $r['dny'])), $rows);
check('4.0.2 hours sk: Pi and Št, whole words, with and without diacritics, zatvorené; St stays Wednesday', [
    $m402Days("Po–Pi 8:00–17:00\nSo 9–12\nNe zatvorené", 'sk'), $m402Days("Po 8-9\nUt 8-9\nSt 8-9\nŠt 8-9\nPi 8-9\nSo 8-9\nNe 8-9", 'sk'),
    $m402Days("Štvrtok: 8-9\nstvrtok 8-9\nŠtv. 8-9\nŠT 8-9\nstreda 8-9\nPiatok–Nedeľa 8-9", 'sk')],
    [['12345', '6'], ['1', '2', '3', '4', '5', '6', '7'], ['4', '4', '4', '4', '3', '567']]);
check('4.0.2 hours sk: the Czech names a Slovak site used until now, also next to a Slovak one', [$m402Days("Po–Pá 8–17\nČt 8–12\nÚt 9-10\nStř 8-9\nNe zavřeno", 'sk'), $m402Days("Po–Pá 8–17\nŠt 8–12", 'sk'), $m402Days("Mo–Fr 8–17\nSu closed", 'sk')],
    [['12345', '4', '2', '3'], ['12345', '4'], ['12345']]);
check('4.0.2 hours de: So is Sunday and Sa Saturday, Di, Mi and Do are known, geschlossen; an Austrian site too', [
    $m402Days("Mo.–Fr. 8:00–17:00\nSa 9–12\nSo geschlossen", 'de'), $m402Days("Mo 8-9\nDi 8-12, 13-17\nMi 8-9\nDo 8-9\nFr 8-9\nSa 8-9\nSo 8-9", 'de'), $m402Days("Samstag–Sonntag 10–16\nSonnabend 8-9\nDonnerstag 8-9\nMontag Ruhetag", 'de-at')],
    [['12345', '6'], ['1', '2', '2', '3', '4', '5', '6', '7'], ['67', '6', '4']]);
check('4.0.2 hours de: a text that is not German as a whole reads as before – So of a Czech text stays Saturday', [$m402Days("Po–Pá 8–17\nSo 9–12\nNe zavřeno", 'de'), $m402Days("Tu-Th 9-17\nSa 9-12\nSu closed", 'de')], [['12345', '6'], ['234', '6']]);
check('4.0.2 hours pl', [$m402Days("Pn–Pt 8–16\nSob 9–13\nNiedz. zamknięte", 'pl'), $m402Days("poniedziałek 8-9\nwt 8-9\nśr 8-9\nsroda 8-9\nczw 8-9\npiątek 8-9\npiatek 8-9\nsb 8-9\nnd 8-9", 'pl')], [['12345', '6'], ['1', '2', '3', '3', '4', '5', '5', '6', '7']]);
check('4.0.2 hours hu: one-letter days, whole words, zárva; Sz stands for two days and is refused', [$m402Days("H–P 8:00–17:00\nSzo 9–12\nV zárva", 'hu'), $m402Days("hétfő 8-9\nK 8-9\nSze 8-9\nCsüt. 8-9\nPéntek 8-9\nszombat 8-9\nvasarnap 8-9", 'hu'), $m402Days('Sz 8-9', 'hu')],
    [['12345', '6'], ['1', '2', '3', '4', '5', '6', '7'], null]);
check('4.0.2 hours: Czech, English and other sites read exactly as before', [$m402Days("So 9-12\nSt 8-9", 'cs'), $m402Days("So 9-12\nŠt 8-9", 'en'), $m402Days('Po–Pi 8–17', 'cs'), $m402Days('Di 8-9', 'en'), $m402Days('So 9-12', ''), $m402Days('So 9-12', 'fr'), $m402Days('', 'sk')],
    [['6', '3'], ['6', '3'], null, null, ['6'], ['6'], []]);
check('4.0.2 hours: nonsense is refused in every language', array_map(fn (string $l): array => [$m402Days('každý den 8-17', $l), $m402Days("Po 8-25", $l), $m402Days('8-17', $l), $m402Days('So <b>9-12</b>', $l)], ['sk', 'de', 'pl', 'hu']), array_fill(0, 4, array_fill(0, 4, null)));
// another form of a name is that day, never the one its first two letters have in Czech (So = Saturday, St = Wednesday)
check('4.0.2 hours: inflected and shortened names – Sonntags, Sonnt., Štvrt., Štvrtky, Środy, Pénteken', [
    $m402Days("Sonntags 10-12\nSonnt. 10-12\nSonnabends 8-9\nSamst.–Sonnt. 8-9\nMittw. 8-9", 'de'), $m402Days("Štvrt. 8-12\nŠtvrtky 8-12\nstvrtky 8-9\nStredy 8-9\nNedele 8-9", 'sk'),
    $m402Days("Środy 8-9\nSoboty 8-9\nPiąt. 8-9\nniedziele 8-9", 'pl'), $m402Days("Hétfőn 8-9\nPénteken 8-9\nSzerd. 8-9", 'hu')],
    [['7', '7', '6', '67', '3'], ['4', '4', '4', '3', '7'], ['3', '6', '5', '7'], ['1', '5', '3']]);
check('4.0.2 hours: a mistyped or ambiguous name is refused instead of read as another day, also next to foreign names', [
    array_map(fn (string $t): ?array => $m402Days($t, 'de'), ['Sonntga 10-12', 'Sonn 10-12', 'Sonstige 10-12', 'Mittags 10-12', "Po 8-9\nSonntag 10-12", 'Fr–Sonntga 8-9']),
    array_map(fn (string $t): ?array => $m402Days($t, 'sk'), ['Štrvtok 8-9', 'Štvrtog 8-9', 'stvrtog 8-9', "Mo–Fr 8–17\nŠt 8-9"]), $m402Days('Szerviz 8-9', 'hu'), SettingsRules::verifyValue('company_hours', 'Sonntga 10-12', 'de')],
    [array_fill(0, 6, null), array_fill(0, 4, null), null, null]);
check('4.0.2 hours: whole Czech and English names on a German, Slovak or Polish site read as before', [
    $m402Days("Monday–Friday 9–17\nSaturday 9-10\nSunday 10-11", 'de'), $m402Days("Pondělí 8-9\nSobota 9-12\nStředy 8-9", 'de'), $m402Days("Monday–Thursday 8-9\nSat 9-10", 'sk'), $m402Days("Pondělí 8-9\nStředa 8-9\nSaturday 8-9", 'pl')],
    [['12345', '6', '7'], ['1', '6', '3'], ['1234', '6'], ['1', '3', '6']]);
// no name of a language stands for two days: as written never, without diacritics only Slovak „st“ (Wednesday as written, so it wins)
$m402Names = (new ReflectionClassConstant(Hours::class, 'DAY_NAMES'))->getValue();
$m402Clash = [];
foreach ($m402Names as $m402Language => $m402Week) {
    $m402Seen = [false => [], true => []];
    foreach ($m402Week as $m402Day => $m402List) {
        foreach ([false, true] as $m402Plain) {
            foreach (array_unique(explode(' ', $m402Plain ? Kaleta\Core\Search::fold($m402List) : $m402List)) as $m402Name) {
                if (($m402Seen[$m402Plain][$m402Name] ?? $m402Day) !== $m402Day) {
                    $m402Clash[] = $m402Language . ':' . $m402Name . ($m402Plain ? ' (plain)' : '');
                }
                $m402Seen[$m402Plain][$m402Name] = $m402Day;
            }
        }
    }
}
check('4.0.2 hours: seven days in every language, no name for two of them', [array_map('count', $m402Names), $m402Clash], [array_fill_keys(['sk', 'de', 'pl', 'hu', 'es', 'fr', 'it', 'pt', 'zh', 'ar'], 7), ['sk:st (plain)']]);

check('4.0.2 hours: the setting takes the day names of the site\'s language, without it only the ones from before', [SettingsRules::verifyValue('company_hours', "Po–Pi 8–17\n", 'sk'), SettingsRules::verifyValue('company_hours', 'Po–Pi 8–17'), SettingsRules::verifyValue('company_hours', 'Po–Pi 8–17', 'cs')], ['Po–Pi 8–17', null, null]);
$m402Settings = unit_settings(['site_language' => 'de', 'company_hours' => "Mo–Fr 8–17\nSo 10–12", 'company_type' => 'Store', 'site_name' => 'Laden']);
check('4.0.2 hours: the week, the structured data of the company and of a branch follow the language', [
    array_keys(array_filter(Hours::week($m402Settings))), Kaleta\Front\Company::schema($m402Settings, 'https://x/', fn (string $u): string => $u)['openingHoursSpecification'][1]['dayOfWeek'],
    CollectionSchema::forItem(['pole' => [['klic' => 'h', 'popisek' => 'H', 'typ' => 'textdlouhy']], 'schema_org' => '{"typ":"LocalBusiness","pole":{"openingHours":"h"}}'], ['nazev' => 'Wien', 'data' => ['h' => 'So 10–12']], 'u', '', '', 'i', [], 'de-at')['openingHoursSpecification'][0]['dayOfWeek']],
    [['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Sunday'], ['Sunday'], ['Sunday']]);

// the same text after a change of the site language: not understood or other days – said, and never a reason to clear the hours on Google
$m402Mask = fn (array $settings): array => array_map(fn (array $hours): int => count($hours['periods'] ?? $hours['specialHourPeriods']), Kaleta\Core\GoogleBusiness::hoursBody(unit_settings($settings),
    [['from' => '2026-12-24', 'to' => '2026-12-24', 'closed' => true, 'hours' => '']], new DateTimeImmutable('2026-12-06')));
$m402German = "Mo–Fr 9–17\nSa 9–12\nSo geschlossen";
check('4.0.2 hours: Google gets the week when the site reads it or has none, only the exceptions when it does not understand it', [
    $m402Mask(['site_language' => 'de', 'company_hours' => $m402German]), $m402Mask(['site_language' => 'en', 'company_hours' => $m402German]), $m402Mask(['site_language' => 'en', 'company_hours' => ''])],
    [['regularHours' => 6, 'specialHours' => 1], ['specialHours' => 1], ['regularHours' => 0, 'specialHours' => 1]]);
check('4.0.2 hours: a change of the site language warns when the hours are lost or mean other days, otherwise not', [
    Hours::languageChangeWarning($m402German, 'de', 'en'), Hours::languageChangeWarning("Mo–Fr 9–17\nSo 9–12", 'de', 'cs'), Hours::languageChangeWarning("Mo–Fr 9–17\nSo 9–12", 'cs', 'de'),
    Hours::languageChangeWarning('Mo–Fr 9–17', 'cs', 'de'), Hours::languageChangeWarning('', 'de', 'cs'), Hours::languageChangeWarning('So 9-12', 'de', 'de-at')],
    [Hours::NOT_UNDERSTOOD, Hours::OTHER_DAYS, Hours::OTHER_DAYS, '', '', '']);
