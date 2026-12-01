<?php

declare(strict_types=1);

/* ---------- 2.4: guide links in the administration ---------- */
// the articles of the guide on kaletacms.com; a new admin module or settings tab needs its article here and in Admin\Guide (or a chapter in Guide::CHAPTERS, 3.45)
$guideArticles = unit_guide_articles();
$guideTargets = [...Kaleta\Admin\Guide::MODULES, ...Kaleta\Admin\Guide::SETTINGS, ...Kaleta\Admin\Guide::BUILDER, ...Kaleta\Admin\Guide::ACCOUNT];
check('2.4: every admin module and settings tab links to an existing guide article', [
    array_values(array_filter(array_diff(array_map(fn (string $c): string => $c::IDENT, Kaleta\Admin\Kernel::MODULES), array_keys(Kaleta\Admin\Guide::MODULES), ['settings']),
        fn (string $m): bool => Kaleta\Admin\Guide::chapterFor($m) === null)), // 3.45: an office section may have a chapter in the administration instead
    array_values(array_diff(array_keys(Kaleta\Admin\Modules\Settings::TABS), array_keys(Kaleta\Admin\Guide::SETTINGS))),
    array_values(array_filter($guideTargets, fn (string $a): bool => !in_array(strtok($a, '#'), $guideArticles, true))),
], [[], [], []]);
check('2.4: guide link follows the admin language', [
    Kaleta\Admin\Guide::forScreen('settings', '', 'backups', 'cs'), Kaleta\Admin\Guide::forScreen('pages', 'builder', '', 'de'),
    Kaleta\Admin\Guide::forScreen('popups', 'builder', '', 'en'), Kaleta\Admin\Guide::forScreen('stats', '', '', 'pl'), Kaleta\Admin\Guide::forScreen('nothing', '', '', 'en'),
], ['https://kaletacms.com/cs/guide/backups-updates', 'https://kaletacms.com/de/guide/builder-basics', 'https://kaletacms.com/guide/popups', 'https://kaletacms.com/guide/statistics', null]);

