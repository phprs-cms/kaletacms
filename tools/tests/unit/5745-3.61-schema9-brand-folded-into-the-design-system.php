<?php

declare(strict_types=1);

use Kaleta\Builder\DesignSystem as S9DesignSystem;

/* ---------- 3.61 (SCHEMA-9): migration 0145 folds the older Identity (brand_*) into design_system – the tokens stay the same ---------- */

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

// a settings table in SQLite; Settings::set writes MySQL's upsert, which SQLite spells differently
$s9Pdo = new class ('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]) extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)', 'ON CONFLICT(promenna) DO UPDATE SET hodnota = excluded.hodnota', $query), $options);
    }
};
$s9Pdo->exec('CREATE TABLE ka_nastaveni (promenna TEXT PRIMARY KEY, hodnota TEXT)');
$s9Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
(new ReflectionProperty($s9Db, 'pdo'))->setValue($s9Db, $s9Pdo);
$s9Migration = require KALETA_SYSTEM . '/sql/migrace/0145-brand-into-design-system.php';
/** the stored rows after the migration ran (twice: the second run must change nothing) on a site with these rows */
$s9Run = static function (array $rows) use ($s9Pdo, $s9Db, $s9Migration): array {
    $s9Pdo->exec('DELETE FROM ka_nastaveni');
    $insert = $s9Pdo->prepare('INSERT INTO ka_nastaveni (promenna, hodnota) VALUES (?, ?)');
    foreach ($rows as $key => $value) {
        $insert->execute([$key, $value]);
    }
    $s9Migration($s9Db, new Kaleta\Core\Settings($s9Db));
    $first = $s9Pdo->query('SELECT promenna, hodnota FROM ka_nastaveni ORDER BY promenna')->fetchAll(PDO::FETCH_KEY_PAIR);
    $s9Migration($s9Db, new Kaleta\Core\Settings($s9Db));

    return [$first, $s9Pdo->query('SELECT promenna, hodnota FROM ka_nastaveni ORDER BY promenna')->fetchAll(PDO::FETCH_KEY_PAIR)];
};

$s9Full = (string) json_encode(S9DesignSystem::sanitize(['barvy' => ['primarni' => '#0f766e'], 'pismo_titulky' => 'elegantni']), JSON_UNESCAPED_SLASHES);
$s9Cases = [
    'never saved, colour and heading font' => ['', ['brand_accent' => '#AA3300', 'brand_heading_font' => 'klasicke', 'brand_text_font' => 'vychozi']],
    'partial design system' => ['{"zaobleni":"l","barvy":{"text":"#222222"}}', ['brand_accent' => '#123456', 'brand_text_font' => 'patkove']],
    'saved design system wins' => [$s9Full, ['brand_accent' => '#ff0000', 'brand_heading_font' => 'klasicke', 'brand_text_font' => 'knizni']],
    'values sanitize() refuses' => ['', ['brand_accent' => 'red', 'brand_heading_font' => 'nonsense', 'brand_text_font' => '']],
    'colours that are not a list' => ['{"barvy":"x","pismo_text":null}', ['brand_accent' => '#00aa00', 'brand_text_font' => 'patkove']],
    'defaults only' => ['', ['brand_accent' => '', 'brand_heading_font' => 'vychozi', 'brand_text_font' => 'vychozi']],
];
$s9Same = $s9Stable = $s9Helper = [];
foreach ($s9Cases as $s9Name => [$s9Stored, $s9Brand]) {
    [$s9First, $s9Second] = $s9Run(['design_system' => $s9Stored] + $s9Brand);
    $s9Same[$s9Name] = $s9Tokens($s9First['design_system'] ?? '') === $s9Before($s9Stored, $s9Brand);
    $s9Stable[$s9Name] = $s9First === $s9Second && array_intersect_key($s9First, S9DesignSystem::LEGACY_IDENTITY) === [];
    // an old export goes through the same fold (Core\SiteImport): the same tokens as the migration
    $s9Folded = S9DesignSystem::withLegacyIdentity(json_decode($s9Stored, true), $s9Brand);
    $s9Helper[$s9Name] = $s9Tokens($s9Folded === null ? $s9Stored : (string) json_encode($s9Folded, JSON_UNESCAPED_SLASHES)) === $s9Before($s9Stored, $s9Brand);
}
$s9All = array_fill_keys(array_keys($s9Cases), true);
check('3.61 SCHEMA-9: the tokens after 0145 are those 3.60 computed from design_system and the brand_* fallback (never saved, partial, saved, refused values, odd shapes, defaults)', $s9Same, $s9All);
check('3.61 SCHEMA-9: 0145 deletes every brand_* row, and a second run changes nothing', $s9Stable, $s9All);
check('3.61 SCHEMA-9: the fold an old export goes through (DesignSystem::withLegacyIdentity) gives the same tokens', $s9Helper, $s9All);

[$s9Old] = $s9Run(['brand_akcent' => '#ABCDEF', 'brand_pismo_titulky' => 'klasicke']);
[$s9Nothing] = $s9Run(['design_system' => '', 'brand_heading_font' => 'vychozi']);
[$s9Saved] = $s9Run(['brand_accent' => 'red']);
[$s9Untouched] = $s9Run(['design_system' => '', 'appearance_saved' => '']);
check('3.61 SCHEMA-9: rows under the names of 1.4.0 fold too; a site with only defaults keeps an empty design_system; a set brand_accent marks the appearance as chosen (the first steps asked for either); a site without brand_* rows is left alone', [
    json_decode($s9Old['design_system'] ?? '', true), $s9Old['appearance_saved'] ?? null,
    $s9Nothing, $s9Saved, $s9Untouched,
], [
    ['barvy' => ['primarni' => '#abcdef'], 'pismo_titulky' => 'klasicke'], '1',
    ['design_system' => ''], ['appearance_saved' => '1'], ['appearance_saved' => '', 'design_system' => ''],
]);
check('3.61 SCHEMA-9: the brand_* settings are no longer declared, exported or a target of an old name; 0145 is a data migration', [
    array_values(array_filter(array_keys(Kaleta\Core\Settings::DEFAULTS), static fn (string $k): bool => str_starts_with($k, 'brand_'))),
    array_values(array_filter(Kaleta\Core\SiteExport::SETTINGS, static fn (string $k): bool => str_starts_with($k, 'brand_'))),
    array_values(array_intersect(Kaleta\Core\OldSettingsKeys::KEYS, array_keys(S9DesignSystem::LEGACY_IDENTITY))),
    in_array('0145-brand-into-design-system', Kaleta\Core\Migration::DATA, true),
], [[], [], [], true]);
