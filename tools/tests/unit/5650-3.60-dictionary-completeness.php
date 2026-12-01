<?php

declare(strict_types=1);

/*
 * 3.60 (TESTS-15): one data-driven check of dictionary completeness instead of a file per language. It walks Language::CODES
 * and every dictionary family – the site (system/jazyky/<code>.php), the administration (admin-<code>.php), the installer
 * (install-<code>.php) and the admin scripts (image/jazyky/admin-<code>.js) – and reports per language and file what is
 * missing. It replaces the completeness parts of 0080 (site texts in English), 0240 (installer in en/de/es), 0540 (German
 * admin), 0550 (Spanish admin and installer) and 3680 (the check of tools/js-dictionaries.php).
 *
 * The rules, unchanged: a site or installer dictionary has every source text (Czech sources in system/views/front, Front,
 * Builder; the installer's t() texts and the extension and sample-site cards); for English a text with an English source
 * counts as covered when the Czech dictionary has it. A translated administration (every admin language but the source
 * languages cs and en, in the order of Language::ADMIN_LANGUAGES) covers every text translated into Czech and every text an
 * earlier translated administration has – PHP, scripts and installer alike – with the same placeholders and tags.
 */

$r360Codes = explode('|', Kaleta\Core\Language::CODES);
$r360Js = unit_js_dictionary(...);
$r360Texts = static function (array $patterns, bool $czechOnly): array {
    $texts = [];
    foreach ($patterns as $pattern) {
        foreach (glob(KALETA_ROOT . '/' . $pattern) ?: [] as $file) {
            preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)*)'/u", (string) file_get_contents($file), $m);
            foreach ($m[1] as $text) {
                $text = stripslashes($text);
                if ($text !== '' && (!$czechOnly || preg_match('/[áčďéěíňóřšťúůýž]/iu', $text))) {
                    $texts[$text] ??= basename($file);
                }
            }
        }
    }

    return $texts;
};
// the dictionaries of each family that exist for a code of Language::CODES
$r360Family = static fn (string $path): array => array_values(array_filter($r360Codes, fn (string $code): bool => is_file(KALETA_ROOT . '/' . sprintf($path, $code))));
$r360Families = [
    'site' => $r360Family('system/jazyky/%s.php'),
    'admin' => $r360Family('system/jazyky/admin-%s.php'),
    'install' => $r360Family('system/jazyky/install-%s.php'),
    'admin-js' => $r360Family('image/jazyky/admin-%s.js'),
];
$r360Admin = array_keys(Kaleta\Core\Language::ADMIN_LANGUAGES);
check('3.60 TESTS-15: the admin, installer and admin-script dictionaries exist exactly for the admin languages; the site ones only for codes of Language::CODES', [
    $r360Families['admin'], $r360Families['install'], $r360Families['admin-js'],
    array_values(array_diff(array_map(fn (string $f): string => basename($f, '.php'), glob(KALETA_SYSTEM . '/jazyky/[a-z]*.php') ?: []), $r360Codes, ['de-du'],
        array_map(fn (string $f): string => basename($f, '.php'), glob(KALETA_SYSTEM . '/jazyky/{admin,install}-*.php', GLOB_BRACE) ?: []))),
], [$r360Admin, $r360Admin, $r360Admin, []]);

/* ---------- site: every Czech source text of the public site has a translation (0080, since 1.4.1 for every site language) ---------- */
$r360SiteTexts = $r360Texts(['system/views/front/*.php', 'system/src/Front/*.php', 'system/src/Builder/*.php', 'system/src/Builder/Elements/*.php'], true);
$r360SiteCs = require KALETA_SYSTEM . '/jazyky/cs.php';
$r360SiteGaps = [];
foreach (array_diff($r360Families['site'], ['cs']) as $r360Code) {
    // a source text is Czech (then the dictionary has it) or English since 1.4.1 (then the Czech one has it)
    $r360Dictionary = (require KALETA_SYSTEM . '/jazyky/' . $r360Code . '.php') + $r360SiteCs;
    // every gap of every language is reported (one language with many gaps must not hide the others)
    foreach (array_diff_key($r360SiteTexts, $r360Dictionary) as $r360Text => $r360File) {
        $r360SiteGaps[] = $r360Code . '.php missing: ' . $r360File . ': ' . $r360Text;
    }
}
check('3.60 TESTS-15: every site dictionary has every Czech source text of the site (views/front, Front, Builder)', $r360SiteGaps, []);

/* ---------- installer: every text has a translation in every installer language (0240) ---------- */
$r360InstallTexts = $r360Texts(['system/views/install/form.php', 'system/views/install/done.php', 'system/src/Install/Installer.php'], false);
// the installer prints the extension and sample site cards via t() from constants
foreach ([...array_values(Kaleta\Core\Extensions::CATALOG), ...array_values(Kaleta\Builder\Library::SITES)] as $r360Card) {
    $r360InstallTexts[$r360Card['nazev'] ?? $r360Card[0]] ??= 'card';
    $r360InstallTexts[$r360Card['popis'] ?? $r360Card[1]] ??= 'card';
}
$r360InstallCs = require KALETA_SYSTEM . '/jazyky/install-cs.php';
foreach (array_diff($r360Families['install'], ['cs']) as $r360Code) {
    // English: Czech keys to English on top of the English source texts; the others: every source text translated
    $r360Dictionary = (require KALETA_SYSTEM . '/jazyky/install-' . $r360Code . '.php') + ($r360Code === 'en' ? $r360InstallCs : []);
    // international words are not translated (the dictionary tool does not write identical entries)
    check('3.60 TESTS-15: install-' . $r360Code . '.php has every installer text',
        array_values(array_diff(array_keys($r360InstallTexts), array_keys($r360Dictionary), ['Server', 'Port', 'E-mail', 'Newsletter', 'Whistleblowing'])), []);
}

/* ---------- translated administrations: cs and every earlier one, PHP, scripts and installer (0540, 0550) ---------- */
// per translated admin language: since which release, words that stay the same, whether {{tokens}} must survive too, keys whose
// placeholders may differ, and a register the language never uses in the admin (the Spanish admin says tú; es.php keeps usted)
$r360Rules = [
    'de' => ['since' => '2.4', 'same' => ['Name'], 'tokens' => false, 'free' => [], 'never' => null],
    'es' => ['since' => '3.13', 'same' => [], 'tokens' => true, 'free' => ['datum_format', 'datum_slovy'], 'never' => '/\b(usted|ustedes)\b/iu'],
];
$r360Translated = array_values(array_diff($r360Admin, ['cs', 'en']));
check('3.60 TESTS-15: every translated admin language has its completeness rule (a new one is added to $r360Rules)', array_keys($r360Rules), $r360Translated);
$r360Placeholders = static function (string $text, bool $tokens): array {
    preg_match_all($tokens ? '/%(?:\d+\$)?[sd]|<\/?[a-z]+|\{\{[^}]*\}\}/i' : '/%(?:\d+\$)?[sd]|<\/?[a-z]+/i', $text, $m);
    sort($m[0]);

    return $m[0];
};
$r360Load = [
    'admin' => fn (string $code): array => require KALETA_SYSTEM . '/jazyky/admin-' . $code . '.php',
    'admin-js' => fn (string $code): array => $r360Js(KALETA_ROOT . '/image/jazyky/admin-' . $code . '.js'),
    'install' => fn (string $code): array => require KALETA_SYSTEM . '/jazyky/install-' . $code . '.php',
];
$r360File = ['admin' => 'admin-%s.php', 'admin-js' => 'admin-%s.js', 'install' => 'install-%s.php'];
foreach ($r360Translated as $r360Index => $r360Code) {
    $r360Rule = $r360Rules[$r360Code] ?? ['since' => '?', 'same' => [], 'tokens' => true, 'free' => [], 'never' => null];
    $r360Earlier = array_slice($r360Translated, 0, $r360Index);
    $r360Gaps = [];
    $r360Register = [];
    foreach ($r360Load as $r360Kind => $r360Read) {
        // the source: the Czech translations (the installer's texts are checked above) and every earlier translated administration
        $r360Source = $r360Kind === 'install' ? [] : $r360Read('cs');
        foreach ($r360Earlier as $r360Other) {
            $r360Source = $r360Read($r360Other) + $r360Source;
        }
        $r360Target = $r360Read($r360Code);
        $r360Name = sprintf($r360File[$r360Kind], $r360Code);
        foreach ($r360Source as $r360Key => $_) {
            $r360Key = (string) $r360Key;
            if (!isset($r360Target[$r360Key])) {
                if (!in_array($r360Key, $r360Rule['same'], true)) { $r360Gaps[] = $r360Name . ' missing: ' . $r360Key; }
            } elseif (!in_array($r360Key, $r360Rule['free'], true)
                && $r360Placeholders($r360Key, $r360Rule['tokens']) !== $r360Placeholders((string) $r360Target[$r360Key], $r360Rule['tokens'])) {
                $r360Gaps[] = $r360Name . ' placeholders: ' . $r360Key;
            }
        }
        if ($r360Rule['never'] !== null) {
            $r360Register = [...$r360Register, ...array_map(fn ($k): string => $r360Name . ': ' . $k,
                array_keys(array_filter($r360Target, fn ($v): bool => preg_match($r360Rule['never'], (string) $v) === 1)))];
        }
    }
    $r360Earlier = $r360Earlier === [] ? 'Czech' : 'Czech and ' . implode(', ', $r360Earlier);
    check('3.60 TESTS-15 (' . $r360Rule['since'] . '): the ' . $r360Code . ' admin, its scripts and installer cover every ' . $r360Earlier . ' text, with the same placeholders',
        array_slice($r360Gaps, 0, 5), []);
    if ($r360Rule['never'] !== null) {
        check('3.60 TESTS-15 (' . $r360Rule['since'] . '): the ' . $r360Code . ' admin never uses the register ' . $r360Rule['never'], array_slice($r360Register, 0, 5), []);
    }
    check('3.60 TESTS-15 (' . $r360Rule['since'] . '): ' . $r360Code . ' is an admin language with a full script dictionary',
        [isset(Kaleta\Core\Language::ADMIN_LANGUAGES[$r360Code]), count($r360Js(KALETA_ROOT . '/image/jazyky/admin-' . $r360Code . '.js')) > 2500], [true, true]);
}

/* ---------- admin scripts: the check of tools/js-dictionaries.php (3.42 T8, audit Q18; was 3680) ---------- */
require_once KALETA_ROOT . '/tools/js-dictionaries.php';
check('3.42 Q18: every line of image/jazyky/admin-*.js is an entry, every text a script names literally has its cs/de/es entry, no translation drops a placeholder',
    kaleta_js_check(KALETA_ROOT), []);
