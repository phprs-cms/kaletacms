<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Custom post types and custom fields of a WordPress export as Kaleta collections (2.7): CPT UI, ACF, Secure Custom
 * Fields, Pods and plain custom fields keep their values in <wp:postmeta>.
 *
 *  - Which post types count: everything except the WordPress internals and the types of known plugins (menus, blocks,
 *    templates, form definitions, builder libraries, orders…) – EXCLUDED.
 *  - Which meta keys are fields: those without a leading underscore that do not belong to a known plugin (SYSTEM_META).
 *    ACF and Secure Custom Fields add "_<name>" = "field_…" next to each field – such a key is always a field.
 *  - Field types are guessed from the values (FIELD_TYPES of Builder\Collections): an attachment number or an image
 *    address = image, Ymd or Y-m-d = date, an address = link, a number, HTML, several lines, otherwise short text.
 *    Serialized values (repeaters, galleries, relationships) are left out and counted, so the preview can say so.
 *  - A latitude and a longitude field with the same prefix (wpsl_lat + wpsl_lng, lat + lng – 4.0.13, locationPairs)
 *    become one location field; "lat" counts only as the whole key or a whole word after "_" or "-", so flat or plat never.
 *
 * Pure functions, covered by tools/unit-tests.php; Core\WpImport does the writing.
 */
final class WpTypes
{
    /** Post types that are not content: WordPress internals and known plugins. */
    public const string EXCLUDED = '/^(post|page|attachment|nav_menu_item|revision|custom_css|customize_changeset|oembed_cache|user_request|wp_[a-z_]+|acf-[a-z-]+|wpcf7_contact_form|elementor_[a-z_]+|e-landing-page|breakdance_[a-z_]+|oxy_[a-z_]+|ct_template|wpforms|wpforms_log|forminator_[a-z_]+|shop_[a-z_]+|product_variation|scheduled-action|cptui_[a-z_]*|jet-[a-z-]+|astra-advanced-hook|wpcode|tablepress_table|feedback|amn_[a-z_]+|smartcrawl_[a-z_]+|wds-[a-z-]+|ditty_[a-z_]+|cookielawinfo|cmplz-[a-z-]+)$/';

    /** Meta keys of plugins and themes that are not the site's own fields. */
    private const string SYSTEM_META = '/^(rank_math_|_|inline_featured_image$|ekit_|site-|theme-|stick-|ast-|astra-|breakdance|ocean_|sbg_|slide_template|rs_|panels_data$|classic-editor|enclosure$|litespeed|cmplz|wpml|pll_|footnotes$|wds_|smartcrawl|jet_|elementor|wp_|_wp_|om_|essb_|pys_|tdm_|td_|fusion_|avada_|et_|divi_|uagb_|spectra_|kadence_|generate_|neve_|hestia_|cs_|_oembed|total_sales$|_edit_)/i';

    /** At most this many fields per collection (Builder\Collections::sanitizeFields keeps 30; two go to content and excerpt). */
    public const int MAX_FIELDS = 28;

    /** A latitude key: "lat" or "latitude", alone or after a prefix ending in _ or - (4.0.13). */
    private const string LATITUDE = '/^((?:.*[_\-])?)(?:lat|latitude)$/iD';

    /** A longitude key, the same way. */
    private const string LONGITUDE = '/^((?:.*[_\-])?)(?:lng|lon|long|longitude)$/iD';

    public static function isCustomType(string $type): bool
    {
        return $type !== '' && preg_match('/^[a-z0-9_\-]{1,40}$/D', $type) === 1 && preg_match(self::EXCLUDED, $type) !== 1;
    }

    /**
     * The custom fields of one item: key => value. ACF / Secure Custom Fields keys (marked by "_<key>" = "field_…") always
     * count; other keys only when no plugin owns them.
     *
     * @param array<string, string> $meta all postmeta of the item
     * @return array<string, string>
     */
    public static function fields(array $meta): array
    {
        $fields = [];
        foreach ($meta as $key => $value) {
            $key = (string) $key;
            $acf = str_starts_with((string) ($meta['_' . $key] ?? ''), 'field_');
            if (!$acf && preg_match(self::SYSTEM_META, $key) === 1) {
                continue;
            }
            if (preg_match('/^[A-Za-z][A-Za-z0-9_\-]{0,60}$/D', $key) !== 1) {
                continue;
            }
            $fields[$key] = $value;
        }

        return $fields;
    }

    /**
     * The type one value suggests; null = left out (a serialized repeater, gallery or relationship).
     *
     * @param array<int, string> $attachments attachment number => address (from the export)
     */
    public static function guessType(string $key, string $value, array $attachments = []): ?string
    {
        $v = trim($value);
        if ($v === '') {
            return 'text';
        }
        if (preg_match('/^(a|O|s|i|b):\d*[:;{]/', $v) === 1) {
            return null;
        }
        if (ctype_digit($v) && (isset($attachments[(int) $v]) || preg_match('/image|photo|foto|obrazek|logo|picture|thumbnail|portrait|icon|ikona|bild/i', $key) === 1)) {
            return 'obrazek';
        }
        if (preg_match('#^https?://\S+\.(jpe?g|png|webp|gif|avif)(\?\S*)?$#iD', $v) === 1) {
            return 'obrazek';
        }
        if (preg_match('/^(\d{8}|\d{4}-\d{2}-\d{2})$/', $v) === 1 && self::date($v) !== '') {
            return 'datum';
        }
        if (preg_match('#^(https?://|mailto:|tel:)\S+$#iD', $v) === 1) {
            return 'odkaz';
        }
        if (self::coordinate($key) !== null && preg_match('/^-?\d{1,3}[.,]\d{7,15}$/D', $v) === 1) {
            return 'cislo'; // 4.0.13: a latitude or longitude with more decimals than a number usually has
        }
        if (preg_match('/^-?\d{1,12}([.,]\d{1,6})?$/', $v) === 1) {
            return 'cislo';
        }
        if (preg_match('/<(p|br|ul|ol|li|strong|em|a|h[1-6]|div|span|table)\b/i', $v) === 1) {
            return 'html';
        }

        return str_contains($v, "\n") ? 'radky' : 'text';
    }

    /**
     * The type of a field from the votes of its values: HTML wins over lines, lines over text; otherwise the most frequent
     * type, where an empty value votes for nothing.
     *
     * @param array<string, int> $votes type => count
     */
    public static function fieldType(array $votes): string
    {
        foreach (['html', 'radky'] as $wins) {
            if (($votes[$wins] ?? 0) > 0) {
                return $wins;
            }
        }
        arsort($votes);

        return (string) (array_key_first($votes) ?? 'text');
    }

    /**
     * Which half of a location a key holds (4.0.13): ['lat', prefix], ['lng', prefix] or null. The prefix is lower case.
     *
     * @return array{0: 'lat'|'lng', 1: string}|null
     */
    public static function coordinate(string $key): ?array
    {
        if (preg_match(self::LATITUDE, $key, $m) === 1) {
            return ['lat', strtolower($m[1])];
        }

        return preg_match(self::LONGITUDE, $key, $m) === 1 ? ['lng', strtolower($m[1])] : null;
    }

    /** A number of a latitude key beyond ±90, or of a longitude key beyond ±180 (a decimal comma reads as a dot). */
    public static function outOfRange(string $key, string $value): bool
    {
        $axis = self::coordinate($key);
        $number = str_replace(',', '.', trim($value));

        return $axis !== null && is_numeric($number) && abs((float) $number) > ($axis[0] === 'lat' ? 90 : 180);
    }

    /**
     * The latitude and longitude fields that become one location field (4.0.13): latitude key => longitude key. Both
     * voted numbers, have the same prefix and never held a value out of range; a longitude pairs once. A latitude takes
     * the longitude of its own spelling first (lat with lng, lon or long; latitude with longitude), then the first one.
     *
     * @param array<string, array<string, int>> $fields key => votes (the preview's fields of a type)
     * @param list<string> $outOfRange keys that held a number out of range
     * @return array<string, string>
     */
    public static function locationPairs(array $fields, array $outOfRange = []): array
    {
        $halves = ['lat' => [], 'lng' => []];
        foreach ($fields as $key => $votes) {
            $axis = self::coordinate((string) $key);
            if ($axis !== null && self::fieldType($votes) === 'cislo' && !in_array((string) $key, $outOfRange, true)) {
                $halves[$axis[0]][$axis[1]][] = (string) $key;
            }
        }
        $long = fn (string $key): bool => preg_match('/(latitude|longitude)$/iD', $key) === 1;
        $pairs = [];
        foreach ($halves['lat'] as $prefix => $latitudes) {
            $free = $halves['lng'][$prefix] ?? [];
            foreach ($latitudes as $latitude) {
                $same = array_values(array_filter($free, fn (string $longitude): bool => $long($longitude) === $long($latitude)));
                $longitude = $same[0] ?? $free[0] ?? null;
                if ($longitude !== null) {
                    $pairs[$latitude] = $longitude;
                    $free = array_values(array_diff($free, [$longitude]));
                }
            }
        }

        return $pairs;
    }

    /**
     * A location from its two halves (4.0.13, Builder\ItemImport and Core\WpImport): "lat, lng" with a decimal comma read as a
     * dot (48,997 is how Excel writes it in Czech or Slovak), '' when both are empty, null when only one half is filled –
     * then nothing is merged. Both halves 0 is '' too: plugins store 0, 0 for a store they never located. The joined value
     * is not checked here: Collections::cleanLocation tells whether it is a position.
     */
    public static function joinLocation(string $latitude, string $longitude): ?string
    {
        $half = fn (string $value): string => (string) preg_replace('/^(-?\d+),(\d+)$/D', '$1.$2', str_replace(' ', '', trim($value)));
        [$latitude, $longitude] = [$half($latitude), $half($longitude)];
        if (($latitude === '' && $longitude === '') || (is_numeric($latitude) && is_numeric($longitude) && (float) $latitude === 0.0 && (float) $longitude === 0.0)) {
            return '';
        }

        return $latitude === '' || $longitude === '' ? null : $latitude . ', ' . $longitude;
    }

    /** ACF dates are stored as Ymd; we keep Y-m-d. '' = not a date. */
    public static function date(string $value): string
    {
        $v = trim($value);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m) === 1 || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[1] . '-' . $m[2] . '-' . $m[3] : '';
        }

        return '';
    }

    /** A readable label from a type or field name: team_member → Team member, cena-od → Cena od. */
    public static function label(string $name): string
    {
        $text = trim((string) preg_replace('/[_\-]+/', ' ', $name));

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /**
     * The first segment of the item's old address, e.g. https://old.cz/reference/kitchen/ → reference. Used as the address
     * of the collection, so that the items keep their addresses and need no redirect.
     */
    public static function prefix(string $link): string
    {
        $path = trim((string) parse_url($link, PHP_URL_PATH), '/');
        $segments = $path === '' ? [] : explode('/', $path);

        return count($segments) >= 2 ? slugify(rawurldecode($segments[count($segments) - 2]), 100) : '';
    }
}
