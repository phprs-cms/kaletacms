<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * The rules a settings value must pass, shared by the admin form, MCP (update_settings), the import of a Kaleta archive
 * and the fleet heartbeat (3.60, ADMIN-2: moved here from the settings admin module, so that none of them imports an admin
 * module). The types are the ones of Settings::DECLARATIONS ('ano', 'text', 'url', 'cislo:0:100', 'vyber:a|b', …).
 * Pure apart from privacyPolicyPage(), which reads the pages.
 */
final class SettingsRules
{
    /** 3.45 review L8: the words a yes/no setting takes over MCP – on, then off; anything else is refused there (strictSwitch). */
    public const array SWITCH_ON = ['1', 'true', 'ano', 'yes', 'on'];
    public const array SWITCH_OFF = ['0', 'false', 'ne', 'no', 'off', ''];

    /**
     * Does the key have a type verifyValue() checks – a field of the admin form that is neither a secret nor a list? The
     * import of a Kaleta archive validates such settings like the form and MCP do (3.3.3, N55).
     */
    public static function checkable(string $key): bool
    {
        $type = self::fieldType($key);

        return $type !== null && !str_starts_with($type, 'tajne') && !str_starts_with($type, 'seznam');
    }

    /**
     * 3.45 review L8: for a yes/no setting (type ano) a word that is neither on nor off – "enabled", "y", "ja" – which the
     * form's checkbox handling would store as off. false for other settings and for a known word. The admin form is unchanged.
     */
    public static function strictSwitchRefuses(string $key, string $value): bool
    {
        $type = self::fieldType($key);

        return $type !== null && explode(':', $type, 2)[0] === 'ano'
            && !in_array(strtolower(trim($value)), [...self::SWITCH_ON, ...self::SWITCH_OFF], true);
    }

    /**
     * The type of a settings field; a language variant of a per-language setting (Settings::keysWith('per_language'): site_name_de,
     * cookies_text_de, cookies_policy_url_de – 3.9) has the type of its base. null = not a field of the admin form.
     */
    public static function fieldType(string $key): ?string
    {
        if (isset(Settings::DECLARATIONS[$key]['type'])) {
            return Settings::DECLARATIONS[$key]['type'];
        }
        if (($m = Language::settingKey($key, Settings::keysWith('per_language'))) !== null) {
            return self::fieldType($m[0]);
        }

        return null;
    }

    /**
     * A settings value validated the same way as in the admin form (for MCP). null = unknown key or invalid value.
     * Switches (type ano) take 1/0, true/false.
     *
     * @param string $language the site's default language: the day names opening hours may use (4.0.2, Hours::parseOpeningHours)
     */
    public static function verifyValue(string $key, string $value, string $language = ''): ?string
    {
        $type = self::fieldType($key);
        if ($type === null && ($m = Language::settingKey($key, ['nazev_webu', 'popis_webu'])) !== null) {
            $type = $m[0] === 'nazev_webu' ? 'text' : 'radky';
        }
        if ($type === null || str_starts_with($type, 'tajne') || str_starts_with($type, 'seznam')) {
            return null;
        }

        return self::sanitize($type, trim($value), in_array(strtolower(trim($value)), self::SWITCH_ON, true), $language); // 3.45: yes/on from an English MCP call
    }

    /**
     * One value of a field of the given type, cleaned the way the admin form saves it. null = invalid. $checked is the
     * state of a yes/no checkbox (type ano), the value itself is not read for it; $language as in verifyValue().
     */
    public static function sanitize(string $type, string $value, bool $checked, string $language = ''): ?string
    {
        [$kind, $parameter] = explode(':', $type, 2) + [1 => ''];

        return match ($kind) {
            'ano' => $checked ? '1' : '0',
            'text' => mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $value), 0, 500), // one line: every control character (a form feed too, N316-4) is a space
            'radky' => mb_substr($value, 0, 5000),
            'kod' => mb_substr($value, 0, 20000),
            'email' => $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null,
            'emaily' => (function () use ($value): ?string {
                $list = array_values(array_filter(preg_split('/[\s,;]+/', $value) ?: [], static fn (string $e): bool => $e !== ''));
                if (count($list) > MonthlyReport::MAX_RECIPIENTS || array_filter($list, static fn (string $e): bool => filter_var($e, FILTER_VALIDATE_EMAIL) === false) !== []) {
                    return null; // one bad address rejects the field, so the owner sees it instead of a silently dropped recipient
                }

                return implode("\n", $list);
            })(),
            'url' => $value === '' || (preg_match('#^https?://#i', $value) && filter_var($value, FILTER_VALIDATE_URL)) ? rtrim($value) : null,
            'cislo' => (function () use ($value, $parameter): string {
                [$min, $max] = array_map(intval(...), explode(':', $parameter));

                return (string) max($min, min($max, (int) $value));
            })(),
            'vyber' => in_array($value, explode('|', $parameter), true) ? $value : null,
            'pasmo' => in_array($value, \DateTimeZone::listIdentifiers(), true) ? $value : null,
            'vzor' => preg_match($parameter, $value) ? $value : null,
            'hodiny' => Hours::parseOpeningHours($value, $language) !== null ? mb_substr(trim($value), 0, 1000) : null,
            default => null,
        };
    }

    /**
     * The privacy policy page in the default language (3.20, C22) – the page the cookie bar's policy link leads to: the one
     * the installer made (the slug of "Privacy policy" in the site language), otherwise a page whose address says so.
     *
     * With whether it is published (3.20, N320-8: the installer makes it hidden – the cookie bar's link would lead to a 404 until
     * somebody publishes it, so the hint says so).
     *
     * @return array{ids: int, titulek: string, seo_link: string, visible: bool}|null
     */
    public static function privacyPolicyPage(Db $db, Settings $settings): ?array
    {
        $slug = slugify(Language::runWith(Language::defaults($settings), static fn (): string => t('Privacy policy')));
        $row = $db->one("SELECT ids, titulek, seo_link, zobrazit FROM {stranky} WHERE smazano IS NULL AND jazyk = '' AND (seo_link = ? OR seo_link LIKE '%privacy%' OR seo_link LIKE '%ochrana-osobnich%' OR seo_link LIKE '%datenschutz%' OR seo_link LIKE '%privacidad%') ORDER BY seo_link = ? DESC, ids LIMIT 1", [$slug, $slug]);

        return $row === null ? null : ['ids' => (int) $row['ids'], 'titulek' => (string) $row['titulek'], 'seo_link' => (string) $row['seo_link'], 'visible' => (int) $row['zobrazit'] === 1];
    }
}
