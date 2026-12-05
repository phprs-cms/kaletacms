<?php

declare(strict_types=1);

use Kaleta\Builder\DesignSystem as S9DesignSystem;

/* ---------- 3.61 (SCHEMA-9): the older Identity (brand_*) folds into design_system – the tokens stay the same (migration 0145 is part of the 4.0 baseline) ---------- */

// what 3.60 rendered: DesignSystem::load of 3.60 with its fallback to the brand_* settings (their defaults '' and 'vychozi')
$s9Before = static function (string $designSystem, array $brand): string {
    $brand += ['brand_accent' => '', 'brand_heading_font' => 'vychozi', 'brand_text_font' => 'vychozi'];
    $stored = json_decode($designSystem, true);
    $ds = is_array($stored) ? $stored + S9DesignSystem::DEFAULTS : S9DesignSystem::DEFAULTS;
    $ds['barvy'] = (is_array($stored['barvy'] ?? null) ? $stored['barvy'] : []) + S9DesignSystem::DEFAULTS['barvy'];
    $ds['barvy_tmave'] = (is_array($stored['barvy_tmave'] ?? null) ? $stored['barvy_tmave'] : []) + S9DesignSystem::DEFAULTS['barvy_tmave'];
    if (!isset($stored['barvy']['primarni']) && preg_match('/^#[0-9a-f]{6}$/iD', $brand['brand_accent'])) {
        $ds['barvy']['primarni'] = strtolower($brand['brand_accent']);
    }
    foreach (['pismo_titulky' => 'brand_heading_font', 'pismo_text' => 'brand_text_font'] as $key => $old) {
        if (!isset($stored[$key]) && $brand[$old] !== '' && $brand[$old] !== 'vychozi') {
            $ds[$key] = $brand[$old];
        }
    }

    return S9DesignSystem::css(S9DesignSystem::sanitize($ds));
};
$s9Tokens = static fn (string $designSystem): string => S9DesignSystem::css(S9DesignSystem::load(unit_settings_over_defaults(['design_system' => $designSystem])));

$s9Full = (string) json_encode(S9DesignSystem::sanitize(['barvy' => ['primarni' => '#0f766e'], 'pismo_titulky' => 'elegantni']), JSON_UNESCAPED_SLASHES);
$s9Cases = [
    'never saved, colour and heading font' => ['', ['brand_accent' => '#AA3300', 'brand_heading_font' => 'klasicke', 'brand_text_font' => 'vychozi']],
    'partial design system' => ['{"zaobleni":"l","barvy":{"text":"#222222"}}', ['brand_accent' => '#123456', 'brand_text_font' => 'patkove']],
    'saved design system wins' => [$s9Full, ['brand_accent' => '#ff0000', 'brand_heading_font' => 'klasicke', 'brand_text_font' => 'knizni']],
    'values sanitize() refuses' => ['', ['brand_accent' => 'red', 'brand_heading_font' => 'nonsense', 'brand_text_font' => '']],
    'colours that are not a list' => ['{"barvy":"x","pismo_text":null}', ['brand_accent' => '#00aa00', 'brand_text_font' => 'patkove']],
    'defaults only' => ['', ['brand_accent' => '', 'brand_heading_font' => 'vychozi', 'brand_text_font' => 'vychozi']],
];
$s9Helper = [];
foreach ($s9Cases as $s9Name => [$s9Stored, $s9Brand]) {
    // an old export goes through the fold (Core\SiteImport): the tokens 3.60 computed
    $s9Folded = S9DesignSystem::withLegacyIdentity(json_decode($s9Stored, true), $s9Brand);
    $s9Helper[$s9Name] = $s9Tokens($s9Folded === null ? $s9Stored : (string) json_encode($s9Folded, JSON_UNESCAPED_SLASHES)) === $s9Before($s9Stored, $s9Brand);
}
check('3.61 SCHEMA-9: the fold an old export goes through (DesignSystem::withLegacyIdentity) gives the tokens 3.60 computed', $s9Helper, array_fill_keys(array_keys($s9Cases), true));

check('3.61 SCHEMA-9: the brand_* settings are no longer declared, exported or a target of an old name; 0145 is part of the baseline', [
    array_values(array_filter(array_keys(Kaleta\Core\Settings::DEFAULTS), static fn (string $k): bool => str_starts_with($k, 'brand_'))),
    array_values(array_filter(Kaleta\Core\Settings::keysWith('export'), static fn (string $k): bool => str_starts_with($k, 'brand_'))),
    array_values(array_intersect(Kaleta\Core\OldSettingsKeys::KEYS, array_keys(S9DesignSystem::LEGACY_IDENTITY))),
    in_array('0145-brand-into-design-system', Kaleta\Core\Migration::BASELINE_DATA, true),
], [[], [], [], true]);
