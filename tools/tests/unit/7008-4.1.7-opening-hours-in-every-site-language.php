<?php

declare(strict_types=1);

use Kaleta\Core\Hours;
use Kaleta\Core\Language;

/* ---------- 4.1.7: opening hours in every language Kaleta has site texts in (after the idea of pull request 28) ---------- */

$u7008 = [
    'es' => ["Lunes–Viernes 9:00–14:00, 16:00–19:00\nSábado 10:00–13:00\nDomingo cerrado", "Lun.–Vie. 9-14, 16-19\nSáb. 10-13\nDom. cerrado", "L–V 9-14, 16-19\nS 10-13\nD cerrado", "lu-vi 9-14, 16-19\nsabados 10-13\ndo cerrado"],
    'fr' => ["Lundi–Vendredi 9:00–14:00, 16:00–19:00\nSamedi 10:00–13:00\nDimanche fermé", "lun.–ven. 9-14, 16-19\nsam. 10-13\ndim. ferme", "Lu-Ve 9-14, 16-19\nSa 10-13\nDi fermé"],
    'it' => ["Lunedì–Venerdì 9:00–14:00, 16:00–19:00\nSabato 10:00–13:00\nDomenica chiuso", "lun–ven 9-14, 16-19\nsab 10-13\ndom chiuso", "Lunedi-Venerdi 9-14, 16-19\nSa 10-13\nDo chiuso"],
    'pt' => ["Segunda-feira–Sexta-feira 9:00–14:00, 16:00–19:00\nSábado 10:00–13:00\nDomingo fechado", "Segunda–Sexta 9-14, 16-19\nSáb. 10-13\nDom. encerrado", "seg-sex 9-14, 16-19\nsab 10-13\ndom fechado"],
    'zh' => ["周一–周五 9:00–14:00, 16:00–19:00\n周六 10:00–13:00\n周日 休息", "週一–週五 9-14, 16-19\n星期六 10-13\n星期日 公休"],
    'ar' => ["الاثنين–الجمعة 9:00–14:00, 16:00–19:00\nالسبت 10:00–13:00\nالأحد مغلق", "الإثنين-الجمعة 9-14, 16-19\nالسبت 10-13\nالاحد مغلق"],
];
$u7008Week = Hours::parseOpeningHours("Mo–Fr 9-14, 16-19\nSa 10-13\nSu closed");
$u7008Wrong = [];
foreach ($u7008 as $language => $texts) {
    foreach ([...$texts, "Mo–Fr 9-14, 16-19\nSa 10-13\nSu closed", "Po–Pá 9-14, 16-19\nSo 10-13\nNe zavřeno"] as $n => $text) {
        Hours::parseOpeningHours($text, $language) === $u7008Week || $u7008Wrong[] = $language . ' ' . $n;
    }
}
check('4.1.7: whole names, abbreviations and the word for closed read the same week in Spanish, French, Italian, Portuguese, Chinese and Arabic; English and Czech lines still work', [count((array) $u7008Week), $u7008Wrong], [3, []]);
check('4.1.7: a language with a site dictionary has its day names (Czech and English are read everywhere)', array_values(array_diff(
    array_unique(array_map(fn (string $f): string => Language::base(basename($f, '.php')), glob(KALETA_ROOT . '/system/jazyky/[a-z][a-z]*.php') ?: [])),
    ['cs', 'en', 'admin', 'install'], array_keys((new ReflectionClassConstant(Hours::class, 'DAY_NAMES'))->getValue()))), []);
check('4.1.7: regional versions read the names of their language, structured data gets the days', [Hours::parseOpeningHours($u7008['pt'][0], 'pt-br') === $u7008Week, Hours::parseOpeningHours($u7008['zh'][1], 'zh-hant') === $u7008Week,
    Hours::specification("Sábado 10-13", 'es')], [true, true, [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday'], 'opens' => '10:00', 'closes' => '13:00']]]);
check('4.1.7: a letter that stands for two days is refused, not guessed', [Hours::parseOpeningHours('Se 9-12', 'pt'), Hours::parseOpeningHours('Qu 9-12', 'pt'), Hours::parseOpeningHours('M 9-12', 'fr')], [null, null, null]);
