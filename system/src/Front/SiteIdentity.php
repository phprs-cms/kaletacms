<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Core\Settings;

/**
 * Site identity ("Vzhled → Identita webu", Appearance → Site identity): the main color and fonts that flow into the page frame.
 *
 * The frame (image/sablona.css) uses the identity through the CSS custom properties --ka-akcent, --ka-pismo-titulky and
 * --ka-pismo-text, each with its own default value, e.g. --akcent: var(--ka-akcent, #326891).
 * Fonts are system font stacks, plus Google Sans (4.0.8), the one font Kaleta bundles: its files are in image/pisma and are
 * served by the site itself (no downloads from third-party servers - speed and GDPR). DesignSystem::css() writes its
 * @font-face only on a site that picks it (BUNDLED).
 */
final class SiteIdentity
{
    /** key => [name, description, CSS font-family] */
    public const array TITLE_FONTS = [
        'vychozi' => ['Default font', 'the font of the default site design', ''],
        'elegantni' => ['Elegant serif', 'Bodoni, Didot – elegance and fashion', '"Bodoni 72", Didot, "Bodoni MT", "Playfair Display", Georgia, serif'],
        'klasicke' => ['Classic serif', 'Georgia – serious and easy to read', 'Georgia, "Times New Roman", Times, serif'],
        'knizni' => ['Book', 'Charter, Cambria – calm and literary', 'Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif'],
        'google-sans' => ['Google Sans', 'bundled with Kaleta – friendly and clear, served from your own server', '"Google Sans", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'],
        'moderni' => ['Modern sans-serif', 'the device\'s system font – clean and neutral', 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'],
        'grotesk' => ['Bold grotesque', 'Helvetica, Arial – strong and confident', '"Helvetica Neue", Helvetica, "Arial Nova", Arial, sans-serif'],
        'zaoblene' => ['Rounded', 'friendly, for services and family businesses', 'ui-rounded, "SF Pro Rounded", "Hiragino Maru Gothic ProN", Quicksand, Nunito, system-ui, sans-serif'],
        'strojove' => ['Typewriter', 'technology and development', 'ui-monospace, "SF Mono", Menlo, Consolas, "Courier New", monospace'],
        // 3.12: a site with an Arabic version (Builder\FontScripts) – the named families where the device has them, else its Arabic font
        'arabske' => ['Arabic sans-serif', 'Noto Sans Arabic, IBM Plex Sans Arabic – for Arabic text', '"Noto Sans Arabic", "IBM Plex Sans Arabic", "Geeza Pro", "Segoe UI", Tahoma, system-ui, sans-serif'],
    ];

    public const array TEXT_FONTS = [
        'vychozi' => ['Default font', '', ''],
        'patkove' => ['Serif', 'Georgia – comfortable for long reads', 'Georgia, "Times New Roman", Times, serif'],
        'knizni' => ['Book', 'Charter, Cambria', 'Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif'],
        'google-sans' => ['Google Sans', 'bundled with Kaleta – friendly and clear, served from your own server', '"Google Sans", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'],
        'moderni' => ['Sans-serif', 'the device\'s system font', 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'],
        'grotesk' => ['Grotesque', 'Helvetica, Arial', '"Helvetica Neue", Helvetica, "Arial Nova", Arial, sans-serif'],
        'arabske' => ['Arabic sans-serif', 'Noto Sans Arabic, IBM Plex Sans Arabic – for Arabic text', '"Noto Sans Arabic", "IBM Plex Sans Arabic", "Geeza Pro", "Segoe UI", Tahoma, system-ui, sans-serif'],
    ];

    /**
     * Site icons, manifest and browser bar color for <head>. The site's colors and fonts are output by the design system
     * (Builder\DesignSystem). The PNG sizes (media/ikona-<n>.png) are prepared by saveIcon() when the icon is published.
     * A preview of the draft look shows the draft icon (3.12) – without the PNG sizes, which belong to the published one.
     */
    public static function head(Settings $siteSettings, string $base): string
    {
        $html = '';
        $icon = \Kaleta\Core\Look::identity($siteSettings, 'favicon');
        if ($icon !== '') {
            $html .= '<link rel="icon" href="' . e((preg_match('#^(https?:)?/#', $icon) ? '' : $base . '/') . $icon) . "\">\n";
        }
        $png = KALETA_ROOT . '/media/ikona-180.png';
        if (is_file($png) && $icon === $siteSettings->get('favicon')) {
            $v = '?v=' . filemtime($png);
            $html .= '<link rel="icon" type="image/png" sizes="32x32" href="' . e($base . '/media/ikona-32.png' . $v) . "\">\n"
                . '<link rel="apple-touch-icon" href="' . e($base . '/media/ikona-180.png' . $v) . "\">\n";
        }
        $html .= '<link rel="manifest" href="' . e($base . '/manifest.webmanifest') . "\">\n";
        if (!self::hasThemeSwitcher($siteSettings)) { // with the switcher base.php prints it first, the head script needs it
            $html .= self::themeColor($siteSettings);
        }

        return $html;
    }

    /** Whether visitors choose between light and dark themselves (the switcher only exists on a site with a dark mode). */
    public static function hasThemeSwitcher(Settings $siteSettings): bool
    {
        return in_array($siteSettings->get('dark_mode'), ['auto', 'tmavy'], true) && $siteSettings->bool('theme_switcher');
    }

    /**
     * The colour of the browser's toolbar = the background of the page (4.0.5: in the dark mode too). Without a dark mode one
     * tag with the light background, always dark one tag with the dark one, by the device a tag for each scheme. With the
     * switcher there are always the two tags, light first, and data-tema-barvy carries "light dark": the head script of
     * base.php and image/web.js write the colour of the visitor's choice into both, or give each its own again.
     */
    public static function themeColor(Settings $siteSettings): string
    {
        $mode = $siteSettings->get('dark_mode');
        [$light, $dark] = self::backgrounds($siteSettings);
        $tag = fn (string $color, string $more = ''): string => '<meta name="theme-color" content="' . e($color) . '"' . $more . ">\n";
        $switcher = self::hasThemeSwitcher($siteSettings);
        if ($mode !== 'auto' && !$switcher) {
            return $tag($mode === 'tmavy' ? $dark : $light);
        }
        $data = $switcher ? ' data-tema-barvy="' . e($light . ' ' . $dark) . '"' : '';

        return $tag($mode === 'tmavy' ? $dark : $light, ' media="(prefers-color-scheme: light)"' . $data)
            . $tag($dark, ' media="(prefers-color-scheme: dark)"' . $data);
    }

    /** @return array{string, string} the background of the page in the light and in the dark colours */
    private static function backgrounds(Settings $siteSettings): array
    {
        $ds = \Kaleta\Builder\DesignSystem::load($siteSettings);

        return [$ds['barvy']['pozadi'], \Kaleta\Builder\DesignSystem::darkColors($ds)['pozadi']];
    }

    /**
     * Sets the site icon and prepares its PNG sizes for phones and for installing the site (media/ikona-<n>.png) – once,
     * when the icon goes live (publishing the look, 3.12). An icon that is not a raster image from Media or the system
     * (an SVG) is used only as rel=icon, and the old PNG sizes go away. Returns whether the PNG sizes were prepared.
     */
    public static function saveIcon(Settings $siteSettings, string $icon): bool
    {
        $ok = $icon !== '' && preg_match('#^/?(?:[A-Za-z0-9_.-]+/){0,3}?((?:media|image)/[A-Za-z0-9/_.-]+)$#D', $icon, $m) === 1 && !str_contains($m[1], '..')
            && \Kaleta\Core\Images::icons(KALETA_ROOT . '/' . $m[1]);
        if (!$ok) {
            array_map(fn (int $n): bool => @unlink(KALETA_ROOT . '/media/ikona-' . $n . '.png'), \Kaleta\Core\Images::ICON_SIZES);
        }
        $siteSettings->set('favicon', $icon);

        return $ok;
    }

    /**
     * Site manifest: name, colors and icons – a phone then pins the site to the home screen with its own icon and name.
     * A manifest has one colour for everybody, so only a site that is always dark gives the dark one (4.0.5).
     */
    public static function manifest(Settings $siteSettings, string $base): string
    {
        $background = self::backgrounds($siteSettings)[$siteSettings->get('dark_mode') === 'tmavy' ? 1 : 0];
        $name = $siteSettings->get('site_name') ?: 'Website';
        $icons = [];
        foreach ([192, 512] as $n) {
            if (is_file(KALETA_ROOT . '/media/ikona-' . $n . '.png')) {
                $icons[] = ['src' => $base . '/media/ikona-' . $n . '.png', 'sizes' => $n . 'x' . $n, 'type' => 'image/png', 'purpose' => 'any'];
            }
        }

        return (string) json_encode(array_filter([
            'name' => $name, 'short_name' => mb_strimwidth($name, 0, 12, ''), 'start_url' => $base . '/', 'scope' => $base . '/',
            'display' => 'browser', 'background_color' => $background, 'theme_color' => $background, 'icons' => $icons,
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
