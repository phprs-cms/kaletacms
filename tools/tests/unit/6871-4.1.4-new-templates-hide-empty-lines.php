<?php

declare(strict_types=1);

use Kaleta\Builder\Collections;
use Kaleta\Builder\Presets;

/* ---------- 4.1.4: the templates and cards of ready-made collections carry "show only when filled" ---------- */

$u6871Nodes = function (array $tree) use (&$u6871Nodes): array {
    $out = [];
    foreach ($tree['deti'] ?? [] as $p) {
        $out = [...$out, $p, ...$u6871Nodes($p)];
    }

    return $out;
};
// what Core\Calendar, Core\Notices and Core\Documents add to an item beside its fields
$u6871Computed = ['nazev', 'url', 'when', 'where', 'event_status', 'notice_status', 'versions'];
$u6871Bare = [];
$u6871Unknown = [];
$u6871Ids = [];
foreach (Presets::all() as $u6871Key => $u6871Preset) {
    $u6871Fields = array_map(fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $u6871Preset['fields']);
    $u6871Known = [...array_column($u6871Fields, 'klic'), ...$u6871Computed, ...array_map(fn (array $f): string => $f[0] . '_url', $u6871Preset['fields'])];
    foreach (array_filter(['template' => is_callable($u6871Preset['template']) ? Presets::itemTemplate($u6871Preset, $u6871Fields) : null,
        'card' => is_callable($u6871Preset['page']) ? null : Presets::listPage($u6871Preset, 'Name', 'seo', $u6871Fields)]) as $u6871Where => $u6871Build) {
        $u6871All = $u6871Nodes($u6871Build);
        $u6871Ids[] = count($u6871All) - count(array_unique(array_column($u6871All, 'id')));
        foreach ($u6871All as $u6871Node) {
            $u6871Filled = $u6871Node['podminky']['vyplneno'] ?? [];
            if ($u6871Node['typ'] === 'text' && preg_match(Collections::PLACEHOLDER_PATTERN, $u6871Node['obsah']['html']) === 1 && $u6871Filled === []) {
                $u6871Bare[] = "$u6871Key $u6871Where: " . $u6871Node['obsah']['html'];
            }
            foreach (array_diff($u6871Filled, $u6871Known) as $u6871Missing) {
                $u6871Unknown[] = "$u6871Key $u6871Where: $u6871Missing";
            }
        }
    }
}
check('4.1.4: every text with a {{field}} in a ready-made template or card has the condition, on keys an item has, and ids stay unique', [$u6871Bare, $u6871Unknown, array_sum($u6871Ids)], [[], [], 0]);

$u6871Branches = Presets::get('branches');
$u6871Texts = array_values(array_filter($u6871Nodes(Presets::itemTemplate($u6871Branches, array_map(fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $u6871Branches['fields']))), fn (array $p): bool => $p['typ'] === 'text'));
check('4.1.4: several labelled lines become one text each, a heading line stays with its field', array_map(fn (array $p): array => [trim(preg_replace('/\s+/', ' ', strip_tags($p['obsah']['html']))), $p['podminky']['vyplneno']], $u6871Texts), [
    ['Address: {{address}}', ['address']], ['Phone: {{phone}}', ['phone']], ['E-mail: {{email}}', ['email']], ['Opening hours {{hours}}', ['hours']], ['{{note}}', ['note']]]);
$u6871Jobs = Presets::get('jobs');
check('4.1.4: the headings over the sections of a job hide with them', array_values(array_filter(array_map(fn (array $p): ?array => $p['typ'] === 'nadpis' ? $p['podminky']['vyplneno'] ?? null : null,
    $u6871Nodes(Presets::itemTemplate($u6871Jobs, array_map(fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $u6871Jobs['fields'])))))), [['requirements'], ['we_offer']]);
$u6871Rooms = Presets::get('rooms');
check('4.1.4: the heading over the amenities of a room hides with them', array_column(array_column(array_filter($u6871Nodes(Presets::itemTemplate($u6871Rooms,
    array_map(fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $u6871Rooms['fields']))), fn (array $p): bool => $p['typ'] === 'nadpis' && $p['znacka'] === 'h2'), 'podminky'), 'vyplneno'), [['amenities']]);
