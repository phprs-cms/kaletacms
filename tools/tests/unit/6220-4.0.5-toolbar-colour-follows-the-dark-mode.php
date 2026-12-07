<?php

declare(strict_types=1);

use Kaleta\Front\SiteIdentity;

/* ---------- 4.0.5 web-10: the colour of the browser's toolbar follows the dark mode ---------- */

$t405Design = (string) json_encode(['barvy' => ['pozadi' => '#fffdf5'], 'barvy_tmave' => ['pozadi' => '#0b1620']]);
$t405 = fn (string $mode, string $switcher = '0', ?string $design = null): Kaleta\Core\Settings => unit_settings_over_defaults(['dark_mode' => $mode, 'theme_switcher' => $switcher, 'design_system' => $design ?? $t405Design]);
/** the tags as [media, content, data-tema-barvy] */
$t405Tags = function (string $html): array {
    preg_match_all('/<meta name="theme-color" content="([^"]*)"(?: media="\(prefers-color-scheme: (light|dark)\)")?(?: data-tema-barvy="([^"]*)")?>/', $html, $m, PREG_SET_ORDER);
    check('4.0.5 toolbar: every tag has the known form', count($m), substr_count($html, 'theme-color'));

    return array_map(fn (array $t): array => [$t[2] ?? '', $t[1], $t[3] ?? ''], $m);
};
check('4.0.5 toolbar: no dark mode – one tag with the light background, as before; the switcher needs a dark mode',
    [$t405Tags(SiteIdentity::head($t405('vypnuto'), '')), $t405Tags(SiteIdentity::head($t405('vypnuto', '1'), ''))], [[['', '#fffdf5', '']], [['', '#fffdf5', '']]]);
check('4.0.5 toolbar: by the device – a tag for each scheme, the dark one with the colour the site chose',
    $t405Tags(SiteIdentity::head($t405('auto'), '')), [['light', '#fffdf5', ''], ['dark', '#0b1620', '']]);
check('4.0.5 toolbar: always dark – one dark tag', $t405Tags(SiteIdentity::head($t405('tmavy'), '')), [['', '#0b1620', '']]);
check('4.0.5 toolbar: a site without its own dark colours gets the default dark background', $t405Tags(SiteIdentity::head($t405('tmavy', '0', ''), '')), [['', Kaleta\Builder\DesignSystem::DEFAULTS['barvy_tmave']['pozadi'], '']]);
check('4.0.5 toolbar: with the switcher both tags carry both colours, start in the scheme of the site and are not printed twice', [
    $t405Tags(SiteIdentity::themeColor($t405('auto', '1'))), $t405Tags(SiteIdentity::themeColor($t405('tmavy', '1'))), $t405Tags(SiteIdentity::head($t405('auto', '1'), '')), $t405Tags(SiteIdentity::head($t405('tmavy', '1'), ''))], [
    [['light', '#fffdf5', '#fffdf5 #0b1620'], ['dark', '#0b1620', '#fffdf5 #0b1620']], [['light', '#0b1620', '#fffdf5 #0b1620'], ['dark', '#0b1620', '#fffdf5 #0b1620']], [], []]);
$t405Manifest = fn (string $mode): array => array_values(array_intersect_key(json_decode(SiteIdentity::manifest($t405($mode), ''), true), ['background_color' => 1, 'theme_color' => 1]));
check('4.0.5 toolbar: the manifest has one colour for everybody – dark only on a site that is always dark', array_map($t405Manifest, ['vypnuto', 'auto', 'tmavy']),
    [['#fffdf5', '#fffdf5'], ['#fffdf5', '#fffdf5'], ['#0b1620', '#0b1620']]);
