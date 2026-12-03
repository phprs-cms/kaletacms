<?php

declare(strict_types=1);

/* ---------- 3.60 ADMIN-2: the rules of a settings value live in Core\SettingsRules – MCP, the archive import and Fleet stop importing an admin module ---------- */

// the same answers as before the move, through Core
$a2Cases = [['share_buttons', 'yes'], ['share_buttons', 'maybe'], ['share_buttons', 'no'], ['cookies_policy_url', 'javascript:alert(1)'], ['cookies_policy_url', '/privacy-policy'],
    ['cookies_policy_url_de', '/de/datenschutz'], ['german_register', 'informal'], ['german_register', 'x'], ['nazev_webu_en', ' Northfield '], ['update_channel', 'stable'],
    ['company_hours', "Mo-Fr 8-16\nSa closed"], ['company_hours', 'whenever'], ['ai_key', 'sk-x'], ['no_such_setting', 'x']];
check('3.60 ADMIN-2: Core\SettingsRules::verifyValue answers like the admin form did – switches by word, addresses, choices, per-language keys, opening hours; secrets and unknown keys are null',
    array_map(fn (array $c): ?string => \Kaleta\Core\SettingsRules::verifyValue($c[0], $c[1]), $a2Cases),
    ['1', '0', '0', null, '/privacy-policy', '/de/datenschutz', 'informal', null, 'Northfield', 'stable', "Mo-Fr 8-16\nSa closed", null, null, null]);
check('3.60 ADMIN-2 + CORE-5: the admin module keeps no forward of the rules – checkable, strictSwitchRefuses, the switch words and the privacy page are Core\'s only', [
    array_values(array_filter(['verifyValue', 'checkable', 'strictSwitchRefuses', 'privacyPolicyPage'], fn (string $m): bool => method_exists(\Kaleta\Admin\Modules\Settings::class, $m))),
    defined(\Kaleta\Admin\Modules\Settings::class . '::SWITCH_ON') || defined(\Kaleta\Admin\Modules\Settings::class . '::SWITCH_OFF'),
    [\Kaleta\Core\SettingsRules::strictSwitchRefuses('share_buttons', 'enabled'), \Kaleta\Core\SettingsRules::strictSwitchRefuses('share_buttons', 'Off'), \Kaleta\Core\SettingsRules::strictSwitchRefuses('site_name', 'enabled')],
    array_map(\Kaleta\Core\SettingsRules::checkable(...), ['company_map', 'design_system', 'cookies_text_de', 'ai_key'])],
    [[], false, [true, false, false], [true, false, true, false]]);
check('3.60 ADMIN-2: sanitize cleans by the field type – a one-line text loses control characters, a number is clamped, a choice and an e-mail list are checked', [
    \Kaleta\Core\SettingsRules::sanitize('text', "a\tb\x0Cc", false), \Kaleta\Core\SettingsRules::sanitize('cislo:1:10', '99', false), \Kaleta\Core\SettingsRules::sanitize('vyber:a|b', 'c', false),
    \Kaleta\Core\SettingsRules::sanitize('emaily', 'a@example.com, b@example.com', false), \Kaleta\Core\SettingsRules::sanitize('emaily', 'a@example.com nope', false),
    \Kaleta\Core\SettingsRules::sanitize('ano', 'whatever', true)],
    ['a b c', '10', null, "a@example.com\nb@example.com", null, '1']);

// a structural rule over system/src (the token walk of the layer test 3100): outside Admin nothing names the settings admin
// module – 3.61 (ADMIN-3): Core\Demo recognises the settings screens to lock in the public demo by Admin\SettingsForm
$a2Names = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/src', FilesystemIterator::SKIP_DOTS)) as $a2File) {
    $a2Rel = substr($a2File->getPathname(), strlen(KALETA_SYSTEM . '/src') + 1);
    if ($a2File->getExtension() !== 'php' || str_starts_with($a2Rel, 'Admin/')) {
        continue;
    }
    foreach (token_get_all((string) file_get_contents($a2File->getPathname())) as $a2Token) {
        if (is_array($a2Token) && in_array($a2Token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
            && in_array(ltrim($a2Token[1], '\\'), ['Kaleta\Admin\Modules\Settings', 'Kaleta\Core\SettingsRules'], true)) {
            $a2Names[ltrim($a2Token[1], '\\')][$a2Rel] = true;
        }
    }
}
check('3.60 ADMIN-2: outside the administration nothing names Admin\Modules\Settings (3.61: Core\Demo names Admin\SettingsForm); Heartbeat, SettingsTools and the admin module name Core\SettingsRules (SiteImport, in Core, by its short name)', [
    array_keys($a2Names['Kaleta\Admin\Modules\Settings'] ?? []),
    array_values(array_intersect(['Fleet/Heartbeat.php', 'Mcp/Handlers/SettingsTools.php'], array_keys($a2Names['Kaleta\Core\SettingsRules'] ?? [])))],
    [[], ['Fleet/Heartbeat.php', 'Mcp/Handlers/SettingsTools.php']]);
