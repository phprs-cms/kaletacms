<?php
/**
 * Kaleta 3.61 (SCHEMA-9): the older site Identity goes into the design system, and its settings go.
 *  1. brand_accent, brand_heading_font and brand_text_font (and their names of 1.4.0 and older, should a row be left) were
 *     read by Builder\DesignSystem::load until 3.60 where the stored design_system had no value of its own: the primary
 *     colour in #rrggbb form, a font other than '' and 'vychozi'. The same rule writes those values into design_system, so
 *     the tokens stay the same (unit 5745 compares them) – and 3.60 after a rollback renders the same from design_system alone.
 *  2. A site whose brand_accent was set counts as one whose appearance the administrator chose (appearance_saved): the first
 *     steps asked for either until 3.60.
 *  3. The rows are deleted.
 *
 * Self-contained on purpose (unit 5492): the update request of the release before runs this file with its own classes, so it
 * uses only Db::pairs/run and Settings::set of 3.0.0 – set() keeps that request's settings cache in step, so a page rendered
 * in the same request (and put into the page cache) already has the colour. Safe to run again: a value is written only into
 * an empty slot, and with the rows gone there is nothing left to fold.
 */

declare(strict_types=1);

use Kaleta\Core\Db;
use Kaleta\Core\Settings;

return static function (Db $db, Settings $settings): void {
    // current name first: a slot takes the first value that fits (Builder\DesignSystem::LEGACY_IDENTITY)
    $slots = ['brand_accent' => 'primarni', 'brand_akcent' => 'primarni', 'brand_heading_font' => 'pismo_titulky',
        'brand_pismo_titulky' => 'pismo_titulky', 'brand_text_font' => 'pismo_text', 'brand_pismo_text' => 'pismo_text'];
    $names = [...array_keys($slots), 'design_system'];
    $rows = $db->pairs('SELECT promenna, hodnota FROM {nastaveni} WHERE promenna IN (' . implode(', ', array_fill(0, count($names), '?')) . ')', $names);
    $legacy = array_intersect_key($rows, $slots);
    if ($legacy === []) {
        return;
    }

    $stored = json_decode((string) ($rows['design_system'] ?? ''), true);
    $ds = is_array($stored) ? $stored : null;
    $changed = false;
    foreach ($slots as $key => $slot) {
        $value = (string) ($legacy[$key] ?? '');
        if ($slot === 'primarni') {
            if (!isset($ds['barvy']['primarni']) && preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
                $ds['barvy'] = ['primarni' => strtolower($value)] + (is_array($ds['barvy'] ?? null) ? $ds['barvy'] : []);
                $changed = true;
            }
        } elseif (!isset($ds[$slot]) && $value !== '' && $value !== 'vychozi') {
            $ds[$slot] = $value;
            $changed = true;
        }
    }
    $json = $changed ? json_encode($ds, JSON_UNESCAPED_SLASHES) : false;
    if ($json !== false) {
        $settings->set('design_system', $json);
    }
    if ((string) ($legacy['brand_accent'] ?? $legacy['brand_akcent'] ?? '') !== '') {
        $settings->set('appearance_saved', '1');
    }
    $db->run('DELETE FROM {nastaveni} WHERE promenna IN (' . implode(', ', array_fill(0, count($slots), '?')) . ')', array_keys($slots));
};
