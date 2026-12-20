<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\Settings;
use Kaleta\Front\SiteIdentity;

/**
 * The site's design system: a few decisions (colors, fonts, base size and scale ratio, width, corner radius) from which the
 * CSS custom properties (tokens) for the layout and the builder are computed. Typography and spacing are fluid (clamp between a phone's
 * and a large monitor's width), color shades are mixed in the browser (color-mix in OKLCH) – so the site needs only a handful of numbers and nothing is duplicated.
 *
 * Stored in the „design_system“ setting (JSON). A missing key = the default value. The older site Identity (brand_*) was
 * folded into it by migration 0145 (3.61); an older export still carries it (withLegacyIdentity()).
 */
final class DesignSystem
{
    /** Colors the site chooses; the other shades are computed from them. */
    public const array COLORS = ['primarni' => 'Primary', 'sekundarni' => 'Secondary', 'text' => 'Text', 'pozadi' => 'Pozadí', 'plocha' => 'Surface (cards, footer)'];

    /** Color tokens to choose from in the builder (key => description). */
    public const array COLOR_TOKENS = [
        'primarni' => 'Primary', 'primarni-jemna' => 'Primary – soft', 'na-primarni' => 'Text on primary', 'sekundarni' => 'Secondary',
        'text' => 'Text', 'tlumeny' => 'Muted text', 'pozadi' => 'Pozadí', 'plocha' => 'Surface', 'linka' => 'Linka', 'bila' => 'White', 'cerna' => 'Black',
    ];

    public const array SPACES = ['2xs' => 0.25, 'xs' => 0.5, 's' => 0.75, 'm' => 1, 'l' => 1.5, 'xl' => 2.5, '2xl' => 4, '3xl' => 6];
    public const array STEPS = ['-1', '0', '1', '2', '3', '4', '5'];
    public const array RADII = ['0' => '0', 's' => '0.375rem', 'm' => '0.75rem', 'l' => '1.25rem', 'plne' => '999px'];
    /** Names of the corner radii for people (Site appearance, the summary of the draft look) – keys of the admin dictionaries. */
    public const array RADIUS_NAMES = ['0' => 'ostré', 's' => 'jemné', 'm' => 'střední', 'l' => 'velké', 'plne' => 'kulaté'];
    public const array SHADOWS = [
        's' => '0 1px 2px rgb(0 0 0 / 0.06), 0 1px 3px rgb(0 0 0 / 0.1)',
        'm' => '0 4px 12px rgb(0 0 0 / 0.08), 0 2px 4px rgb(0 0 0 / 0.06)',
        'l' => '0 18px 40px rgb(0 0 0 / 0.12), 0 6px 12px rgb(0 0 0 / 0.06)',
    ];

    /**
     * Typography styles: a named combination of size, weight, line height and font. An element gets the style with one choice
     * („Nadpis sekce“, „Perex“) and a change in Appearance shows on the whole site. key => [name, step, weight, line height, heading font]
     */
    public const array TYPOGRAPHY = [
        'titulek' => ['Main title', '5', 800, 1.1, true],
        'nadpis-sekce' => ['Section heading', '4', 700, 1.15, true],
        'podnadpis' => ['Podnadpis', '2', 600, 1.3, true],
        'perex' => ['Lead', '1', 400, 1.55, false],
        'text' => ['Body text', '0', 400, 1.6, false],
        'drobny' => ['Small text', '-1', 400, 1.5, false],
        'nadtitulek' => ['Eyebrow', '-1', 600, 1.3, false],
    ];

    /** Font weights offered for typography styles. */
    public const array FONT_WEIGHTS = [300 => 'tenké', 400 => 'normální', 500 => 'střední', 600 => 'polotučné', 700 => 'tučné', 800 => 'extra bold'];

    /**
     * Order of the cascade layers for the whole site: tokens, shared elements (image/web.css), layout, base of builder elements, classes, element styles.
     * A later layer wins regardless of specificity – nothing has to be overridden with selectors or !important.
     */
    public const string LAYERS = '@layer tokeny, spolecne, sablona, stavitel, tridy, prvky;';

    /** Fluid scales stretch between these viewport widths (rem). */
    private const float VIEWPORT_MIN = 22.5;
    private const float VIEWPORT_MAX = 80;

    /**
     * Dark mode colours (barvy_tmave): text, background and surface always; primary and secondary only when the site picks
     * them (3.6) – otherwise darkColors() derives them from the light ones, so links and buttons stay readable on the dark page.
     */
    public const array DARK_COLORS = ['text' => 'Text', 'pozadi' => 'Pozadí', 'plocha' => 'Surface', 'primarni' => 'Primary', 'sekundarni' => 'Secondary'];

    /** Dark colours derived automatically unless the site sets them (3.6). */
    public const array DARK_DERIVED = ['primarni', 'sekundarni'];

    public const array DEFAULTS = [
        'barvy' => ['primarni' => '#2b5be3', 'sekundarni' => '#0f766e', 'text' => '#16181d', 'pozadi' => '#ffffff', 'plocha' => '#f5f6f8'],
        'barvy_tmave' => ['text' => '#eceef2', 'pozadi' => '#121418', 'plocha' => '#1b1e24'],
        'pismo_titulky' => 'moderni', 'pismo_text' => 'moderni',
        'zaklad_min' => 1.0, 'zaklad_max' => 1.125, 'pomer_min' => 1.2, 'pomer_max' => 1.25,
        'sirka' => 72, 'sirka_textu' => 44, 'zaobleni' => 'm',
    ];

    /** Typographic scale ratios (step n = base × ratio^n): the larger, the more the headings differ from the text. */
    public const array RATIOS = ['1.125' => 'subtle (1.125)', '1.2' => 'calm (1.2)', '1.25' => 'balanced (1.25)', '1.333' => 'strong (1.333)', '1.414' => 'dramatic (1.414)', '1.5' => 'poster (1.5)'];

    /**
     * Presets: the whole appearance of the site in one click, then it can be fine-tuned. Keys not given have the default value.
     * The installer starts every new site from one (Library::SITES). Since 4.0.8 their text is the bundled Google Sans, and so
     * are the headings that were the system sans-serif – new sites get it; DEFAULTS keep the system font, so a site that never
     * saved a design system looks as before. key => [name, description, values]
     */
    public const array PRESETS = [
        'firemni' => ['Business', 'Blue, sans-serif type, modest rounding', [
            'barvy' => ['primarni' => '#2b5be3', 'sekundarni' => '#0f766e', 'text' => '#16181d', 'pozadi' => '#ffffff', 'plocha' => '#f5f6f8'],
            'pismo_titulky' => 'google-sans', 'pismo_text' => 'google-sans', 'pomer_min' => 1.2, 'pomer_max' => 1.25, 'zaobleni' => 'm',
        ]],
        'remeslo' => ['Řemeslo', 'Warm earthy colours, serif headings', [
            'barvy' => ['primarni' => '#9a3412', 'sekundarni' => '#3f6212', 'text' => '#1c1917', 'pozadi' => '#fffbf5', 'plocha' => '#f5ede1'],
            'pismo_titulky' => 'klasicke', 'pismo_text' => 'google-sans', 'pomer_min' => 1.2, 'pomer_max' => 1.333, 'zaobleni' => 's',
        ]],
        'pratelsky' => ['Friendly', 'Fresh green, rounded type and corners', [
            'barvy' => ['primarni' => '#047857', 'sekundarni' => '#7c3aed', 'text' => '#132a22', 'pozadi' => '#ffffff', 'plocha' => '#effaf5'],
            'pismo_titulky' => 'zaoblene', 'pismo_text' => 'google-sans', 'pomer_min' => 1.2, 'pomer_max' => 1.25, 'zaobleni' => 'l',
        ]],
        'elegantni' => ['Elegant', 'Dark tones, large serif headings, sharp edges', [
            'barvy' => ['primarni' => '#1e293b', 'sekundarni' => '#a16207', 'text' => '#0f172a', 'pozadi' => '#fcfcfa', 'plocha' => '#f1f0ea'],
            'pismo_titulky' => 'elegantni', 'pismo_text' => 'google-sans', 'pomer_min' => 1.25, 'pomer_max' => 1.414, 'zaobleni' => '0',
        ]],
        'technologie' => ['Technology', 'Purple, bold grotesque, high contrast', [
            'barvy' => ['primarni' => '#6d28d9', 'sekundarni' => '#0e7490', 'text' => '#0b0b12', 'pozadi' => '#ffffff', 'plocha' => '#f4f3fb'],
            'pismo_titulky' => 'grotesk', 'pismo_text' => 'google-sans', 'pomer_min' => 1.25, 'pomer_max' => 1.414, 'zaobleni' => 'm',
        ]],
    ];

    /** A preset as a complete design system. @return array<string, mixed>|null */
    public static function preset(string $key): ?array
    {
        return isset(self::PRESETS[$key]) ? self::sanitize(self::PRESETS[$key][2] + self::DEFAULTS) : null;
    }

    /**
     * The style the look is based on (4.0.9, Site appearance): the first style with the same primary and secondary colour – each
     * style has its own pair – and the fonts clicking it would change (pismo_titulky / pismo_text => the style's font key).
     * Since 4.0.8 the styles have Google Sans where a site from an older version keeps the system font, so a style is "current"
     * only without such a change; with one, the administrator is told beforehand which fonts it sets.
     *
     * @param array<string, mixed> $ds the design system (sanitized)
     * @return array{key: ?string, fonts: array<string, string>}
     */
    public static function currentPreset(array $ds): array
    {
        foreach (array_keys(self::PRESETS) as $key) {
            $preset = (array) self::preset($key);
            if ($preset['barvy']['primarni'] === ($ds['barvy']['primarni'] ?? null) && $preset['barvy']['sekundarni'] === ($ds['barvy']['sekundarni'] ?? null)) {
                $fonts = array_filter(['pismo_titulky' => $preset['pismo_titulky'], 'pismo_text' => $preset['pismo_text']], fn (string $font, string $field): bool => $font !== ($ds[$field] ?? null), ARRAY_FILTER_USE_BOTH);

                return ['key' => $key, 'fonts' => $fonts];
            }
        }

        return ['key' => null, 'fonts' => []];
    }

    /**
     * The note on a style whose colours are the look's but whose fonts are not (currentPreset): which fonts clicking it sets.
     *
     * @param array<string, string> $fonts pismo_titulky / pismo_text => font key (currentPreset()['fonts'])
     */
    public static function presetFontNote(array $fonts): string
    {
        $name = fn (string $field): string => t((($field === 'pismo_titulky' ? SiteIdentity::TITLE_FONTS : SiteIdentity::TEXT_FONTS)[$fonts[$field]] ?? [$fonts[$field]])[0]);

        return match (true) {
            isset($fonts['pismo_titulky'], $fonts['pismo_text']) && $fonts['pismo_titulky'] === $fonts['pismo_text'] => t('Clicking it changes the fonts to %s.', $name('pismo_text')),
            isset($fonts['pismo_titulky'], $fonts['pismo_text']) => t('Clicking it changes the heading font to %s and the text font to %s.', $name('pismo_titulky'), $name('pismo_text')),
            isset($fonts['pismo_titulky']) => t('Clicking it changes the heading font to %s.', $name('pismo_titulky')),
            isset($fonts['pismo_text']) => t('Clicking it changes the text font to %s.', $name('pismo_text')),
            default => '',
        };
    }

    /** Contrast the automatic dark primary and secondary colours aim for – a little above 4.5 : 1, so rounding and the browser's own colour mixing never drop below it. */
    private const float DARK_TARGET = 4.6;

    /** Share of the text colour in the border of a form field, in per cent (--ka-barva-pole): over 3 : 1 in every preset, on the background and on the surface. */
    public const int FIELD_BORDER = 50;

    /**
     * Legibility of color pairs by WCAG 2.2 AA: text 4.5 : 1, the focus ring and the border of a form field (non-text, SC 1.4.11) 3 : 1. General pairs that
     * really meet on the site, in the light colours or – $dark – in the dark mode colours (darkColors).
     *
     * @param array<string, mixed> $ds
     * @return list<array{popis: string, pomer: float, ok: bool, min: float}>
     */
    public static function contrasts(array $ds, bool $dark = false): array
    {
        $b = $dark ? self::darkColors($ds) : $ds['barvy'] + ['na-primarni' => self::contrastColor($ds['barvy']['primarni'])];
        $pairs = [
            ['Text on background', $b['text'], $b['pozadi'], 4.5],
            ['Text on surface', $b['text'], $b['plocha'], 4.5],
            ['Link (primary colour) on background', $b['primarni'], $b['pozadi'], 4.5],
            ['Link (primary colour) on surface', $b['primarni'], $b['plocha'], 4.5],
            ['Primary colour on its soft shade (current menu item, secondary button)', $b['primarni'], self::mixOklch($b['primarni'], $b['pozadi'], 0.12), 4.5],
            ['Button text on primary colour', $b['na-primarni'], $b['primarni'], 4.5],
            ['Secondary colour on background', $b['sekundarni'], $b['pozadi'], 4.5],
            ['Focus ring (secondary colour) on background', $b['sekundarni'], $b['pozadi'], 3.0],
            ['Focus ring (secondary colour) on surface', $b['sekundarni'], $b['plocha'], 3.0],
            ['Form field border on background', self::mixOklch($b['text'], $b['pozadi'], self::FIELD_BORDER / 100), $b['pozadi'], 3.0],
        ];

        return array_map(fn (array $d): array => ['popis' => $d[0], 'pomer' => $p = self::contrast($d[1], $d[2]), 'ok' => $p >= $d[3], 'min' => $d[3]], $pairs);
    }

    /**
     * The complete dark mode palette (3.6): text, background and surface as chosen; primary and secondary as chosen, or
     * derived from the light ones – the same hue in OKLCH with the lightness raised (or lowered, on an unusually light
     * "dark" background) until the colour reads at DARK_TARGET on the background and the surface; the primary also on its
     * soft shade and under its own button text. Until 3.5 the dark mode kept the light primary, which a dark page cannot
     * carry (a navy primary was 1.14 : 1 on the dark background).
     *
     * @param array<string, mixed> $ds
     * @return array{text: string, pozadi: string, plocha: string, primarni: string, sekundarni: string, na-primarni: string}
     */
    public static function darkColors(array $ds): array
    {
        $chosen = is_array($ds['barvy_tmave'] ?? null) ? $ds['barvy_tmave'] : [];
        $light = (is_array($ds['barvy'] ?? null) ? $ds['barvy'] : []) + self::DEFAULTS['barvy'];
        $hex = fn (string $key, string $default): string => is_string($chosen[$key] ?? null) && preg_match('/^#[0-9a-f]{6}$/iD', $chosen[$key]) ? strtolower($chosen[$key]) : $default;
        $text = $hex('text', self::DEFAULTS['barvy_tmave']['text']);
        $page = $hex('pozadi', self::DEFAULTS['barvy_tmave']['pozadi']);
        $surface = $hex('plocha', self::DEFAULTS['barvy_tmave']['plocha']);
        $primary = $hex('primarni', '');
        $secondary = $hex('sekundarni', '');
        $primary = $primary !== '' ? $primary : self::readableOn(is_string($light['primarni']) ? $light['primarni'] : self::DEFAULTS['barvy']['primarni'], $page, $surface, true);
        $secondary = $secondary !== '' ? $secondary : self::readableOn(is_string($light['sekundarni']) ? $light['sekundarni'] : self::DEFAULTS['barvy']['sekundarni'], $page, $surface, false);

        return ['text' => $text, 'pozadi' => $page, 'plocha' => $surface, 'primarni' => $primary, 'sekundarni' => $secondary, 'na-primarni' => self::contrastColor($primary)];
    }

    /**
     * The nearest colour of the same hue (OKLCH lightness steps of 0.005, up first) that reads at DARK_TARGET on both grounds;
     * $button = also on its soft shade (12 % of it in the page background) and under the button text (contrastColor). When
     * no lightness passes, the one with the best contrast.
     */
    private static function readableOn(string $hex, string $page, string $surface, bool $button): string
    {
        $worst = function (string $c) use ($page, $surface, $button): float {
            $ratios = [self::ratio($c, $page), self::ratio($c, $surface)];
            if ($button) {
                $ratios[] = self::ratio($c, self::mixOklch($c, $page, 0.12));
                $ratios[] = self::ratio(self::contrastColor($c), $c);
            }

            return min($ratios);
        };
        $bestRatio = $worst($hex);
        if ($bestRatio >= self::DARK_TARGET) {
            return $hex;
        }
        [$lightness, $chroma, $hue] = self::toOklch($hex);
        $best = $hex;
        for ($step = 1; $step <= 200; $step++) {
            foreach ([$lightness + $step * 0.005, $lightness - $step * 0.005] as $l) {
                if ($l < 0 || $l > 1) {
                    continue;
                }
                $candidate = self::fromOklch($l, $chroma, $hue);
                $ratio = $worst($candidate);
                if ($ratio >= self::DARK_TARGET) {
                    return $candidate;
                }
                if ($ratio > $bestRatio) {
                    [$best, $bestRatio] = [$candidate, $ratio];
                }
            }
        }

        return $best;
    }

    /**
     * #rrggbb → OKLCH (lightness 0–1, chroma, hue in degrees), https://bottosson.github.io/posts/oklab/.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function toOklch(string $hex): array
    {
        [$r, $g, $b] = array_map(fn (string $h): float => self::toLinear(hexdec($h) / 255), str_split(substr($hex, 1, 6), 2));
        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;
        $hue = rad2deg(atan2($bb, $a));

        return [0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s, sqrt($a * $a + $bb * $bb), $hue < 0 ? $hue + 360 : $hue];
    }

    /** OKLCH → #rrggbb; a colour outside sRGB keeps its lightness and hue and loses chroma until it fits (the way browsers map it). */
    public static function fromOklch(float $lightness, float $chroma, float $hue): string
    {
        $rgb = self::oklchToRgb($lightness, $chroma, $hue);
        if ($rgb === null) {
            [$low, $high] = [0.0, $chroma];
            for ($i = 0; $i < 24; $i++) {
                $mid = ($low + $high) / 2;
                if (self::oklchToRgb($lightness, $mid, $hue) === null) {
                    $high = $mid;
                } else {
                    $low = $mid;
                }
            }
            $rgb = self::oklchToRgb($lightness, $low, $hue) ?? [$lightness, $lightness, $lightness];
        }

        return '#' . implode('', array_map(function (float $c): string {
            $srgb = $c <= 0.0031308 ? 12.92 * $c : 1.055 * max(0.0, $c) ** (1 / 2.4) - 0.055;

            return str_pad(dechex((int) round(max(0.0, min(1.0, $srgb)) * 255)), 2, '0', STR_PAD_LEFT);
        }, $rgb));
    }

    /** @return array{0: float, 1: float, 2: float}|null linear sRGB, null = outside the sRGB gamut */
    private static function oklchToRgb(float $lightness, float $chroma, float $hue): ?array
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $rgb = [4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s, -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s, -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s];
        foreach ($rgb as $c) {
            if ($c < -0.0001 || $c > 1.0001) {
                return null;
            }
        }

        return $rgb;
    }

    /**
     * color-mix(in oklch, $a $share, $b) as the browser computes it: hue along the shorter arc, and the hue of an achromatic
     * colour (white, black, greys) is powerless – the other colour's hue is used (CSS Color 4).
     */
    public static function mixOklch(string $a, string $b, float $share): string
    {
        [$l1, $c1, $h1] = self::toOklch($a);
        [$l2, $c2, $h2] = self::toOklch($b);
        $h1 = $c1 < 0.000004 ? $h2 : $h1;
        $h2 = $c2 < 0.000004 ? $h1 : $h2;
        $delta = $h2 - $h1;
        $delta += $delta > 180 ? -360 : ($delta < -180 ? 360 : 0);

        return self::fromOklch($l1 * $share + $l2 * (1 - $share), $c1 * $share + $c2 * (1 - $share), $h1 + $delta * (1 - $share));
    }

    /** @return array<string, mixed> the stored value completed with the defaults */
    public static function load(Settings $siteSettings): array
    {
        // a preview of the draft look (Core\Look) renders with the draft design system
        $stored = \Kaleta\Core\Look::activeDesignSystem() ?? json_decode($siteSettings->get('design_system'), true);
        $ds = is_array($stored) ? $stored + self::DEFAULTS : self::DEFAULTS;
        $ds['barvy'] = (is_array($stored['barvy'] ?? null) ? $stored['barvy'] : []) + self::DEFAULTS['barvy'];
        $ds['barvy_tmave'] = (is_array($stored['barvy_tmave'] ?? null) ? $stored['barvy_tmave'] : []) + self::DEFAULTS['barvy_tmave'];

        return self::sanitize($ds);
    }

    /**
     * The settings of the older site Identity (until 3.60; with their names of 1.4.0 and older) => the key of the design
     * system each stood in for. Migration 0145 folded them into design_system and deleted them; an export of 3.60 or older
     * still carries them (Core\SiteImport).
     */
    public const array LEGACY_IDENTITY = ['brand_accent' => 'primarni', 'brand_akcent' => 'primarni', 'brand_heading_font' => 'pismo_titulky',
        'brand_pismo_titulky' => 'pismo_titulky', 'brand_text_font' => 'pismo_text', 'brand_pismo_text' => 'pismo_text'];

    /**
     * A stored design system (decoded JSON) with the values of the older Identity where it has none of its own – the rule
     * load() applied until 3.60: a colour in #rrggbb form, a font other than '' and 'vychozi' (sanitize() then checks the
     * font). The first value of a slot wins. Null when there was no design system and nothing to fold (the defaults stay).
     *
     * @param array<string, string> $legacy LEGACY_IDENTITY key => stored value
     * @return array<string, mixed>|null
     */
    public static function withLegacyIdentity(mixed $stored, array $legacy): ?array
    {
        $ds = is_array($stored) ? $stored : null;
        foreach ($legacy as $key => $value) {
            $slot = self::LEGACY_IDENTITY[$key] ?? null;
            if ($slot === 'primarni' && !isset($ds['barvy']['primarni']) && preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
                $ds['barvy'] = ['primarni' => strtolower($value)] + (is_array($ds['barvy'] ?? null) ? $ds['barvy'] : []);
            } elseif ($slot !== null && $slot !== 'primarni' && !isset($ds[$slot]) && $value !== '' && $value !== 'vychozi') {
                $ds[$slot] = $value;
            }
        }

        return $ds;
    }

    /**
     * Values from the form or from AI: only known keys in the right shape and range, otherwise the defaults.
     *
     * @param array<string, mixed> $ds
     * @return array<string, mixed>
     */
    public static function sanitize(array $ds): array
    {
        $color = fn (mixed $v, string $defaults): string => is_string($v) && preg_match('/^#[0-9a-f]{6}$/iD', $v) ? strtolower($v) : $defaults;
        $number = fn (mixed $v, float $min, float $max, float $defaults): float => is_numeric($v) ? round(max($min, min($max, (float) $v)), 3) : $defaults;
        $v = self::DEFAULTS;
        $clean = [
            'barvy' => [], 'barvy_tmave' => [],
            'vlastni_pisma' => self::customFonts($ds['vlastni_pisma'] ?? []),
            'pismo_titulky' => isset(SiteIdentity::TITLE_FONTS[$ds['pismo_titulky'] ?? '']) && $ds['pismo_titulky'] !== 'vychozi' ? $ds['pismo_titulky'] : $v['pismo_titulky'],
            'pismo_text' => isset(SiteIdentity::TEXT_FONTS[$ds['pismo_text'] ?? '']) && $ds['pismo_text'] !== 'vychozi' ? $ds['pismo_text'] : $v['pismo_text'],
            'zaklad_min' => $number($ds['zaklad_min'] ?? null, 0.8, 1.5, $v['zaklad_min']),
            'zaklad_max' => $number($ds['zaklad_max'] ?? null, 0.8, 1.6, $v['zaklad_max']),
            'pomer_min' => $number($ds['pomer_min'] ?? null, 1.05, 1.5, $v['pomer_min']),
            'pomer_max' => $number($ds['pomer_max'] ?? null, 1.05, 1.62, $v['pomer_max']),
            'sirka' => $number($ds['sirka'] ?? null, 40, 120, $v['sirka']),
            'sirka_textu' => $number($ds['sirka_textu'] ?? null, 28, 60, $v['sirka_textu']),
            'zaobleni' => isset(self::RADII[$ds['zaobleni'] ?? '']) ? $ds['zaobleni'] : $v['zaobleni'],
            'typografie' => [],
        ];
        // typography styles: only what differs from the default is saved (step and weight)
        foreach (self::TYPOGRAPHY as $key => [, $step, $weight]) {
            $t = is_array($ds['typografie'][$key] ?? null) ? $ds['typografie'][$key] : [];
            $change = [];
            if (in_array((string) ($t['krok'] ?? ''), self::STEPS, true) && (string) $t['krok'] !== $step) {
                $change['krok'] = (string) $t['krok'];
            }
            if (isset(self::FONT_WEIGHTS[(int) ($t['tloustka'] ?? 0)]) && (int) $t['tloustka'] !== $weight) {
                $change['tloustka'] = (int) $t['tloustka'];
            }
            if ($change !== []) {
                $clean['typografie'][$key] = $change;
            }
        }
        // a custom font (vlastni-1…3) can be selected only when it is uploaded
        foreach (['pismo_titulky', 'pismo_text'] as $key) {
            if (preg_match('/^vlastni-([1-3])$/D', (string) ($ds[$key] ?? ''), $m) && isset($clean['vlastni_pisma'][(int) $m[1] - 1])) {
                $clean[$key] = $ds[$key];
            }
        }
        foreach (self::COLORS as $key => $_) {
            $clean['barvy'][$key] = $color($ds['barvy'][$key] ?? null, $v['barvy'][$key]);
        }
        foreach ($v['barvy_tmave'] as $key => $defaults) {
            $clean['barvy_tmave'][$key] = $color($ds['barvy_tmave'][$key] ?? null, $defaults);
        }
        // dark primary and secondary (3.6) are stored only when the site chose them; anything else ('', "auto") = derived
        foreach (self::DARK_DERIVED as $key) {
            $picked = $color($ds['barvy_tmave'][$key] ?? null, '');
            if ($picked !== '') {
                $clean['barvy_tmave'][$key] = $picked;
            }
        }

        return $clean;
    }

    /**
     * The site's custom fonts (WOFF2 files from Media, hosted on the site's own server – no third-party servers or consent).
     *
     * @return list<array{nazev: string, soubor: string, tucny: string}>
     */
    private static function customFonts(mixed $fonts): array
    {
        $file = fn (mixed $v): string => is_string($v) && preg_match('#^/?(media/[A-Za-z0-9/_.-]{1,200}\.woff2?)$#D', trim($v), $m) && !str_contains($m[1], '..') ? $m[1] : '';
        $result = [];
        foreach (array_slice(is_array($fonts) ? $fonts : [], 0, 3) as $p) {
            $name = is_array($p) ? trim((string) preg_replace('/[^\p{L}\p{N} -]/u', '', (string) ($p['nazev'] ?? ''))) : '';
            if ($name !== '' && ($s = $file($p['soubor'] ?? null)) !== '') {
                $result[] = ['nazev' => mb_substr($name, 0, 40), 'soubor' => $s, 'tucny' => $file($p['tucny'] ?? null)];
            }
        }

        return $result;
    }

    /**
     * Fonts Kaleta bundles (4.0.8): Front\SiteIdentity key => [family, weight range, [file => unicode-range], file to preload]
     * – the files of image/pisma, the same ones the admin uses (image/pismo.css), served by the site itself. css() writes
     * their @font-face only when the heading or text font is one of them (nothing unused gets a style, and a site that never
     * picked one renders as before); the browser downloads only the files whose range the page's text touches.
     * fontPreloads() preloads only the Latin file. Google Sans is the default of new sites in every language, so it comes
     * with the scripts of Kaleta's languages (FontScripts): Arabic, Hebrew, Cyrillic, Greek and Vietnamese next to Latin
     * (the Google Fonts subsets). Latin is declared last: where ranges overlap, the face declared last is tried first, so
     * Latin text never pulls in another file.
     */
    public const array BUNDLED = [
        'google-sans' => ['Google Sans', '400 700', [
            'image/pisma/google-sans-arabic.woff2' => 'U+0600-06FF, U+0750-077F, U+0870-088E, U+0890-0891, U+0897-08E1, U+08E3-08FF, U+200C-200E, U+2010-2011, U+204F, U+2E41, U+FB50-FDFF, U+FE70-FE74, U+FE76-FEFC',
            'image/pisma/google-sans-hebrew.woff2' => 'U+0307-0308, U+0590-05FF, U+200C-2010, U+20AA, U+25CC, U+FB1D-FB4F',
            'image/pisma/google-sans-cyrillic-ext.woff2' => 'U+0460-052F, U+1C80-1C8A, U+20B4, U+2DE0-2DFF, U+A640-A69F, U+FE2E-FE2F',
            'image/pisma/google-sans-cyrillic.woff2' => 'U+0301, U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116',
            'image/pisma/google-sans-greek-ext.woff2' => 'U+1F00-1FFF',
            'image/pisma/google-sans-greek.woff2' => 'U+0370-0377, U+037A-037F, U+0384-038A, U+038C, U+038E-03A1, U+03A3-03FF',
            'image/pisma/google-sans-vietnamese.woff2' => 'U+0102-0103, U+0110-0111, U+0128-0129, U+0168-0169, U+01A0-01A1, U+01AF-01B0, U+0300-0301, U+0303-0304, U+0308-0309, U+0323, U+0329, U+1EA0-1EF9, U+20AB',
            'image/pisma/google-sans-latin-ext.woff2' => 'U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF',
            'image/pisma/google-sans-latin.woff2' => 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD',
        ], 'image/pisma/google-sans-latin.woff2'],
    ];

    /**
     * @param array<string, mixed> $ds
     * @return list<string> the BUNDLED keys the design system uses (text font first, each once)
     */
    private static function bundledInUse(array $ds): array
    {
        return array_values(array_unique(array_filter([(string) ($ds['pismo_text'] ?? ''), (string) ($ds['pismo_titulky'] ?? '')], fn (string $key): bool => isset(self::BUNDLED[$key]))));
    }

    /** The font-family value for the chosen font (custom ones too); the fallback is a system font of the same character. */
    public static function fontFamily(array $ds, string $key, bool $forHeadings): string
    {
        if (preg_match('/^vlastni-([1-3])$/D', $key, $m) && isset($ds['vlastni_pisma'][(int) $m[1] - 1])) {
            return '"' . $ds['vlastni_pisma'][(int) $m[1] - 1]['nazev'] . '", system-ui, -apple-system, "Segoe UI", sans-serif';
        }

        return ($forHeadings ? SiteIdentity::TITLE_FONTS : SiteIdentity::TEXT_FONTS)[$key][2] ?? 'system-ui, sans-serif';
    }

    /**
     * Preload tags for the font files that render text above the fold (2.8): the body face and the heading face, only when
     * they are the site's own WOFF2 files or the bundled Google Sans (4.0.8; its Latin file – one variable file has every
     * weight); the system font stacks download nothing. Headings are bold
     * (TYPOGRAPHY), so a heading font with a separate bold file preloads that file; every @font-face has font-display: swap,
     * so text shows in the fallback font until the file arrives. Nothing else is preloaded – an unused weight would only
     * compete for bandwidth.
     */
    public static function fontPreloads(array $ds, string $base = ''): string
    {
        $files = [];
        foreach (['pismo_text' => false, 'pismo_titulky' => true] as $key => $forHeadings) {
            if (isset(self::BUNDLED[$ds[$key] ?? ''])) {
                $files[self::BUNDLED[$ds[$key]][3]] = true;
            } elseif (preg_match('/^vlastni-([1-3])$/D', (string) ($ds[$key] ?? ''), $m) && isset($ds['vlastni_pisma'][(int) $m[1] - 1])) {
                $font = $ds['vlastni_pisma'][(int) $m[1] - 1];
                $file = $forHeadings && $font['tucny'] !== '' ? $font['tucny'] : $font['soubor'];
                if (str_ends_with($file, '.woff2')) {
                    $files[$file] = true;
                }
            }
        }

        return implode("\n", array_map(fn (string $file): string => '<link rel="preload" href="' . e($base . '/' . $file) . '" as="font" type="font/woff2" crossorigin>', array_keys($files)));
    }

    /** Tokens as CSS custom properties in the first cascade layer; the layout and the builder only use them. $base = installation folder (for the font files). */
    public static function css(array $ds, string $base = ''): string
    {
        $fonts = '';
        foreach (self::bundledInUse($ds) as $key) {
            [$family, $weight, $files] = self::BUNDLED[$key];
            foreach ($files as $file => $range) {
                $fonts .= '@font-face { font-family: "' . $family . '"; src: url("' . $base . '/' . $file . '") format("woff2"); font-weight: ' . $weight . '; font-display: swap; unicode-range: ' . $range . '; }' . "\n";
            }
        }
        foreach ($ds['vlastni_pisma'] ?? [] as $p) {
            // one file = the regular weight (or a variable font with all weights), the second one, if any, bold
            $fonts .= '@font-face { font-family: "' . $p['nazev'] . '"; src: url("' . $base . '/' . $p['soubor'] . '") format("woff2"); font-weight: ' . ($p['tucny'] !== '' ? '400' : '100 900') . '; font-display: swap; }' . "\n";
            if ($p['tucny'] !== '') {
                $fonts .= '@font-face { font-family: "' . $p['nazev'] . '"; src: url("' . $base . '/' . $p['tucny'] . '") format("woff2"); font-weight: 600 900; font-display: swap; }' . "\n";
            }
        }
        $b = $ds['barvy'];
        $p = [
            '--ka-barva-primarni' => $b['primarni'], '--ka-barva-sekundarni' => $b['sekundarni'], '--ka-barva-text' => $b['text'],
            '--ka-barva-pozadi' => $b['pozadi'], '--ka-barva-plocha' => $b['plocha'],
            '--ka-barva-na-primarni' => self::contrastColor($b['primarni']),
            '--ka-barva-bila' => '#ffffff', '--ka-barva-cerna' => '#000000',
            // text of the light and dark mode, fixed – for surfaces that do not change with the mode (white and black background)
            '--ka-barva-text-svetle' => $b['text'], '--ka-barva-text-tmave' => $ds['barvy_tmave']['text'],
            '--ka-barva-tlumeny' => 'color-mix(in oklch, var(--ka-barva-text) 64%, var(--ka-barva-pozadi))',
            '--ka-barva-linka' => 'color-mix(in oklch, var(--ka-barva-text) 14%, var(--ka-barva-pozadi))',
            // the border of a form field: the only thing that marks it, so 3 : 1 at least (4.1.7, contrasts()); cards and dividers keep the line
            '--ka-barva-pole' => 'color-mix(in oklch, var(--ka-barva-text) ' . self::FIELD_BORDER . '%, var(--ka-barva-pozadi))',
            '--ka-barva-primarni-jemna' => 'color-mix(in oklch, var(--ka-barva-primarni) 12%, var(--ka-barva-pozadi))',
            '--ka-akcent' => 'var(--ka-barva-primarni)', // older name from the site Identity
            '--ka-pismo-text' => self::fontFamily($ds, $ds['pismo_text'], false),
            '--ka-pismo-titulky' => self::fontFamily($ds, $ds['pismo_titulky'], true),
            '--ka-sirka' => $ds['sirka'] . 'rem', '--ka-sirka-textu' => $ds['sirka_textu'] . 'rem',
            '--ka-zaobleni' => 'var(--ka-zaobleni-' . $ds['zaobleni'] . ')',
        ];
        // typographic scale: step n = base × ratio^n, a smaller base and ratio on a phone, larger on a large monitor
        foreach (self::STEPS as $n) {
            $p['--ka-krok-' . $n] = self::clamp($ds['zaklad_min'] * $ds['pomer_min'] ** (int) $n, $ds['zaklad_max'] * $ds['pomer_max'] ** (int) $n);
        }
        foreach (self::SPACES as $key => $multiplier) {
            $p['--ka-mezera-' . $key] = self::clamp($ds['zaklad_min'] * $multiplier, $ds['zaklad_max'] * $multiplier * ($multiplier >= 2 ? 1.25 : 1));
        }
        foreach (self::RADII as $key => $value) {
            $p['--ka-zaobleni-' . $key] = $value;
        }
        foreach (self::SHADOWS as $key => $value) {
            $p['--ka-stin-' . $key] = $value;
        }
        foreach (self::TYPOGRAPHY as $key => [, $step, $weight, $lineHeight, $forHeadings]) {
            $t = ($ds['typografie'] ?? [])[$key] ?? [];
            $p['--ka-typ-' . $key] = ($t['tloustka'] ?? $weight) . ' var(--ka-krok-' . ($t['krok'] ?? $step) . ')/' . $lineHeight . ' var(--ka-pismo-' . ($forHeadings ? 'titulky' : 'text') . ')';
        }
        $rows = array_map(fn (string $k, string $h): string => "\t{$k}: {$h};", array_keys($p), $p);
        // the whole dark palette (3.6) with the derived primary, secondary and text on primary; the soft primary, muted text
        // and lines are color-mix() of these tokens, so they follow by themselves
        $darkColors = self::darkColors($ds);
        $dark = array_map(fn (string $k, string $h): string => "\t\t--ka-barva-{$k}: {$h};", array_keys($darkColors), $darkColors);
        // English names (2.1) read the stored tokens again on every styled element, so they follow a token overridden in a
        // class or an element style (a dark section sets --ka-barva-text; var(--ka-color-text) inside it follows)
        $aliases = array_map(fn (string $en, string $cs): string => "\t{$en}: var({$cs});", array_keys(self::englishTokens()), self::englishTokens());

        // dark colors: by the device (unless the visitor chose „svetly“) and always when the site or the visitor chooses dark mode
        return self::LAYERS . "\n" . $fonts . "@layer tokeny {\n:root {\n" . implode("\n", $rows) . "\n}\n"
            . "@media (prefers-color-scheme: dark) {\n\t:root[data-tmavy]:not([data-tema=\"svetly\"]) {\n" . implode("\n", $dark) . "\n\t}\n}\n"
            . ":root[data-tmavy][data-tema=\"tmavy\"] {\n" . implode("\n", $dark) . "\n}\n"
            . ":where(:root, [class], [id], [style]) {\n" . implode("\n", $aliases) . "\n}\n}\n";
    }

    /**
     * English names of the design tokens (2.1): --ka-color-primary for --ka-barva-primarni and so on. They are read-only
     * aliases – to restyle a section, override the stored (Czech) token, and the English name follows.
     *
     * @return array<string, string> English custom property => stored custom property
     */
    public static function englishTokens(): array
    {
        $map = [];
        foreach (['primarni' => 'primary', 'sekundarni' => 'secondary', 'text' => 'text', 'pozadi' => 'background', 'plocha' => 'surface',
            'na-primarni' => 'on-primary', 'bila' => 'white', 'cerna' => 'black', 'text-svetle' => 'text-light', 'text-tmave' => 'text-dark',
            'tlumeny' => 'muted', 'linka' => 'line', 'pole' => 'field', 'primarni-jemna' => 'primary-soft'] as $cs => $en) {
            $map['--ka-color-' . $en] = '--ka-barva-' . $cs;
        }
        $map += ['--ka-font-body' => '--ka-pismo-text', '--ka-font-heading' => '--ka-pismo-titulky',
            '--ka-width' => '--ka-sirka', '--ka-text-width' => '--ka-sirka-textu', '--ka-radius' => '--ka-zaobleni'];
        foreach (self::RADII as $key => $_) {
            $map['--ka-radius-' . ($key === 'plne' ? 'full' : $key)] = '--ka-zaobleni-' . $key;
        }
        foreach (self::STEPS as $n) {
            $map['--ka-step-' . $n] = '--ka-krok-' . $n;
        }
        foreach (self::SPACES as $key => $_) {
            $map['--ka-space-' . $key] = '--ka-mezera-' . $key;
        }
        foreach (self::SHADOWS as $key => $_) {
            $map['--ka-shadow-' . $key] = '--ka-stin-' . $key;
        }
        foreach (['titulek' => 'title', 'nadpis-sekce' => 'section-heading', 'podnadpis' => 'subheading', 'perex' => 'lead', 'text' => 'body',
            'drobny' => 'small', 'nadtitulek' => 'eyebrow'] as $cs => $en) {
            $map['--ka-type-' . $en] = '--ka-typ-' . $cs;
        }

        return $map;
    }

    /**
     * Design tokens in the W3C Design Tokens format (DTCG, https://tr.designtokens.org/format/) for Figma, Tokens Studio and other tools.
     * Kaleta's complete design system is also in $extensions, so that nothing is lost when importing back.
     *
     * @param array<string, mixed> $ds
     * @return array<string, mixed>
     */
    public static function toDtcg(array $ds): array
    {
        $colors = fn (array $b): array => array_map(fn (string $hex): array => ['$type' => 'color', '$value' => $hex], $b);
        $font = fn (string $key, bool $forHeadings): array => ['$type' => 'fontFamily', '$value' => array_map(fn (string $x): string => trim($x, " \"'"), explode(',', self::fontFamily($ds, $key, $forHeadings)))];
        $steps = [];
        foreach (self::STEPS as $n) {
            $steps[$n] = ['$type' => 'dimension', '$value' => ['value' => round($ds['zaklad_max'] * $ds['pomer_max'] ** (int) $n, 3), 'unit' => 'rem'], '$description' => 'monitor; na telefonu ' . round($ds['zaklad_min'] * $ds['pomer_min'] ** (int) $n, 3) . ' rem'];
        }
        $typography = [];
        foreach (self::TYPOGRAPHY as $key => [$name, $step, $weight, $lineHeight, $forHeadings]) {
            $t = ($ds['typografie'] ?? [])[$key] ?? [];
            $typography[$key] = ['$type' => 'typography', '$description' => $name, '$value' => [
                'fontFamily' => '{pismo.' . ($forHeadings ? 'titulky' : 'text') . '}', 'fontSize' => '{velikost.' . ($t['krok'] ?? $step) . '}',
                'fontWeight' => $t['tloustka'] ?? $weight, 'lineHeight' => $lineHeight, 'letterSpacing' => ['value' => $key === 'nadtitulek' ? 0.08 : 0, 'unit' => 'rem'],
            ]];
        }

        return [
            'barva' => $colors($ds['barvy']),
            'barva-tmava' => $colors(self::darkColors($ds)),
            'pismo' => ['titulky' => $font($ds['pismo_titulky'], true), 'text' => $font($ds['pismo_text'], false)],
            'velikost' => $steps,
            'typografie' => $typography,
            'mezera' => array_map(fn (float $n): array => ['$type' => 'dimension', '$value' => ['value' => round($ds['zaklad_max'] * $n, 3), 'unit' => 'rem']], self::SPACES),
            'zaobleni' => ['$type' => 'dimension', '$value' => ['value' => (float) (self::RADII[$ds['zaobleni']] === '999px' ? 999 : (float) self::RADII[$ds['zaobleni']]), 'unit' => self::RADII[$ds['zaobleni']] === '999px' ? 'px' : 'rem']],
            'sirka' => ['obsah' => ['$type' => 'dimension', '$value' => ['value' => $ds['sirka'], 'unit' => 'rem']], 'text' => ['$type' => 'dimension', '$value' => ['value' => $ds['sirka_textu'], 'unit' => 'rem']]],
            '$extensions' => ['cz.kaleta' => ['design_system' => $ds]],
        ];
    }

    /**
     * Design system from DTCG tokens: from a Kaleta export the whole of it (extension cz.kaleta), from another tool at least the colors –
     * by our keys and by common English names (primary, secondary, text, background, surface). The rest stays as it is.
     *
     * @param array<string, mixed> $tokens
     * @param array<string, mixed> $ds the current design system
     * @return array<string, mixed>|null null = the file contains nothing usable
     */
    public static function fromDtcg(array $tokens, array $ds): ?array
    {
        if (is_array($tokens['$extensions']['cz.kaleta']['design_system'] ?? null)) {
            return self::sanitize($tokens['$extensions']['cz.kaleta']['design_system'] + $ds);
        }
        $names = ['primarni' => ['primarni', 'primary', 'brand', 'accent'], 'sekundarni' => ['sekundarni', 'secondary'], 'text' => ['text', 'foreground', 'on-background'],
            'pozadi' => ['pozadi', 'background', 'bg'], 'plocha' => ['plocha', 'surface', 'muted']];
        $found = [];
        $walk = function (array $group, string $path) use (&$walk, &$found): void {
            foreach ($group as $key => $value) {
                if (!is_array($value) || str_starts_with((string) $key, '$')) {
                    continue;
                }
                if (isset($value['$value']) && is_string($value['$value']) && preg_match('/^#[0-9a-f]{6}$/iD', $value['$value'])) {
                    $found[strtolower($path . '.' . $key)] = strtolower($value['$value']);
                } else {
                    $walk($value, $path . '.' . $key);
                }
            }
        };
        $walk($tokens, '');
        $change = false;
        foreach ($names as $ourKey => $candidates) {
            foreach ($found as $path => $hex) {
                if (!str_contains($path, 'tmav') && !str_contains($path, 'dark') && in_array(substr($path, strrpos($path, '.') + 1), $candidates, true)) {
                    $ds['barvy'][$ourKey] = $hex;
                    $change = true;
                    break;
                }
            }
        }

        return $change ? self::sanitize($ds) : null;
    }

    /** A fluid value in rem between VIEWPORT_MIN and VIEWPORT_MAX. */
    public static function clamp(float $min, float $max): string
    {
        if (abs($max - $min) < 0.001) {
            return self::rem($min);
        }
        $slope = ($max - $min) / (self::VIEWPORT_MAX - self::VIEWPORT_MIN);
        $offset = $min - $slope * self::VIEWPORT_MIN;
        [$lower, $upper] = $min < $max ? [$min, $max] : [$max, $min];

        return 'clamp(' . self::rem($lower) . ', ' . self::rem($offset) . ' + ' . round($slope * 100, 4) . 'vw, ' . self::rem($upper) . ')';
    }

    private static function rem(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') . 'rem';
    }

    /** White or near black – whichever has the better contrast on the given color (WCAG relative luminance). */
    public static function contrastColor(string $hex): string
    {
        return self::contrast($hex, '#ffffff') >= self::contrast($hex, '#111111') ? '#ffffff' : '#111111';
    }

    /** Contrast ratio of two colors by WCAG 2.2 (1–21), rounded to two decimals. */
    public static function contrast(string $a, string $b): float
    {
        return round(self::ratio($a, $b), 2);
    }

    /** Contrast ratio of two #rrggbb colours, unrounded. */
    private static function ratio(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $linear = array_map(fn (string $h): float => self::toLinear(hexdec($h) / 255), str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
        };
        [$lighter, $darker] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /** An sRGB channel (0–1) in linear light. */
    private static function toLinear(float $c): float
    {
        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }
}
