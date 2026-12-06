<?php

declare(strict_types=1);

use Kaleta\Admin\Kernel;
use Kaleta\Admin\Modules\Collections;
use Kaleta\Admin\Modules\Settings;
use Kaleta\Admin\Palette;

/* ---------- 4.0.1: the order typed in the list of collection items; the words the quick search (Ctrl K) knows ---------- */

check('4.0.1 daily-03: postedOrder() – whole numbers in the form\'s limits; an emptied or wrong field, a wrong id and anything nested change nothing',
    [Collections::postedOrder(['7' => '30', '8' => ' -5 ', '9' => '', '10' => 'abc', '11' => '1.5', '12' => '99999', '13' => '-99999', '0' => '1', '-4' => '1', 'x' => '1', '14' => ['1']]), Collections::postedOrder('1'), Collections::postedOrder(null)],
    [[7 => 30, 8 => -5, 12 => 9999, 13 => -9999], [], []]);

// what the palette of an administrator finds (image/admin.js popupSections: every word somewhere in the name or the keywords)
$w401Names = [];
foreach (Kernel::MODULES as $w401Class) {
    $w401Names['module=' . $w401Class::IDENT] = $w401Class::NAME;
}
foreach (Settings::TABS as $w401Tab => $w401Name) {
    $w401Names['module=settings&tab=' . $w401Tab] = $w401Name;
}
$w401Find = static function (string $word, string $code) use ($w401Names): array {
    $dictionary = $code === 'en' ? [] : require KALETA_SYSTEM . '/jazyky/admin-' . $code . '.php';
    $found = [];
    foreach ($w401Names as $query => $name) {
        $keywords = Palette::KEYWORDS[$query] ?? '';
        if (str_contains(mb_strtolower(implode(' ', [$dictionary[$name] ?? $name, $dictionary[$keywords] ?? $keywords, $keywords])), $word)) {
            $found[] = $query;
        }
    }

    return $found;
};
$w401Missing = [];
foreach ([
    ['en', 'footer', 'parts'], ['en', 'header', 'parts'], ['en', 'favicon', 'appearance'], ['en', 'trash', 'pages'], ['en', 'trash', 'news'], ['en', 'trash', 'collections'], ['en', 'phone', 'business'],
    ['en', 'navigation', 'menu'], ['en', 'photos', 'media'], ['en', 'blog', 'news'], ['en', 'translation', 'settings&tab=languages'], ['en', 'modules', 'extensions'], ['en', 'cron', 'status'], ['en', 'wordpress', 'transfer'],
    ['cs', 'patička', 'parts'], ['cs', 'favicon', 'appearance'], ['cs', 'koš', 'pages'], ['cs', 'telefon', 'business'], ['cs', 'fotky', 'media'],
    ['de', 'fußzeile', 'parts'], ['de', 'papierkorb', 'pages'], ['de', 'telefon', 'business'],
    ['es', 'pie de página', 'parts'], ['es', 'papelera', 'pages'], ['es', 'teléfono', 'business'],
] as [$w401Code, $w401Word, $w401Screen]) {
    if (!in_array('module=' . $w401Screen, $w401Find($w401Word, $w401Code), true)) {
        $w401Missing[] = $w401Code . ': ' . $w401Word . ' → ' . $w401Screen;
    }
}
check('4.0.1 daily-04: the quick search finds footer, favicon, trash, phone… in the language of the administration', $w401Missing, []);

// a section of the left menu has words people call it by, or stands here: its name is the word they would type, or its
// own tabs and actions carry the words (Settings)
$w401Exempt = ['my_work', 'categories', 'tags', 'subscribers', 'facts', 'blueprints', 'pipeline', 'quotes', 'applications', 'requests', 'schedules', 'notebook', 'audit', 'broken_links', 'settings', 'whistleblowing'];
$w401Without = array_values(array_filter(array_map(fn (string $class): string => $class::IDENT, Kernel::MODULES), fn (string $ident): bool => !isset(Palette::KEYWORDS['module=' . $ident])));
sort($w401Without);
sort($w401Exempt);
check('4.0.1 daily-04: every section has keywords for the quick search (Palette::KEYWORDS) or is on the short list of exceptions', $w401Without, $w401Exempt);
