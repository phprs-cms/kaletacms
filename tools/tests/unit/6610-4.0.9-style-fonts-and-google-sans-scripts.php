<?php

declare(strict_types=1);

/* ---------- 4.0.9: Site appearance – a style is "current" only when it changes no font; Google Sans says which scripts it lacks ---------- */
use Kaleta\Builder\DesignSystem;

// F4: a site from before 4.0.8 (business colours, system fonts) – the business style has Google Sans, so clicking it changes fonts
$f4Old = DesignSystem::sanitize(['barvy' => DesignSystem::preset('firemni')['barvy'], 'pismo_titulky' => 'moderni', 'pismo_text' => 'moderni']);
$f4Craft = DesignSystem::sanitize(['barvy' => DesignSystem::preset('remeslo')['barvy'], 'pismo_titulky' => 'moderni', 'pismo_text' => 'google-sans']);
$f4CraftText = DesignSystem::sanitize(['barvy' => DesignSystem::preset('remeslo')['barvy'], 'pismo_titulky' => 'klasicke', 'pismo_text' => 'moderni']);
check('4.0.9 F4: a style is matched by its colours, and the fonts clicking it would change are named – none for a new site, both for a site from 4.0.7', [
    DesignSystem::currentPreset(DesignSystem::preset('firemni')), DesignSystem::currentPreset(DesignSystem::preset('elegantni')),
    DesignSystem::currentPreset($f4Old), DesignSystem::currentPreset($f4Craft), DesignSystem::currentPreset($f4CraftText),
    DesignSystem::currentPreset(DesignSystem::sanitize(['barvy' => ['primarni' => '#123456', 'sekundarni' => '#654321']]))],
    [['key' => 'firemni', 'fonts' => []], ['key' => 'elegantni', 'fonts' => []],
        ['key' => 'firemni', 'fonts' => ['pismo_titulky' => 'google-sans', 'pismo_text' => 'google-sans']],
        ['key' => 'remeslo', 'fonts' => ['pismo_titulky' => 'klasicke']], ['key' => 'remeslo', 'fonts' => ['pismo_text' => 'google-sans']],
        ['key' => null, 'fonts' => []]]);
check('4.0.9 F4: the note says beforehand which fonts the style sets', [
    DesignSystem::presetFontNote(['pismo_titulky' => 'google-sans', 'pismo_text' => 'google-sans']),
    DesignSystem::presetFontNote(['pismo_titulky' => 'klasicke', 'pismo_text' => 'google-sans']),
    DesignSystem::presetFontNote(['pismo_titulky' => 'klasicke']), DesignSystem::presetFontNote(['pismo_text' => 'google-sans']), DesignSystem::presetFontNote([])],
    [t('Clicking it changes the fonts to %s.', 'Google Sans'), t('Clicking it changes the heading font to %s and the text font to %s.', t('Classic serif'), 'Google Sans'),
        t('Clicking it changes the heading font to %s.', t('Classic serif')), t('Clicking it changes the text font to %s.', 'Google Sans'), '']);
// what Site appearance shows (the labels current / current colours, the note) is proved in smoke 6610
// F1: Google Sans has no Chinese, Japanese, Korean or Devanagari letters – the hint names them; every Kaleta language is in one list or the other
$f1Covered = ['cs', 'en', 'en-gb', 'bg', 'ca', 'da', 'de', 'de-at', 'el', 'es', 'et', 'fi', 'fr', 'ga', 'hr', 'hu', 'is', 'it', 'lt', 'lv', 'mt', 'nl', 'no', 'pl', 'pt', 'pt-br',
    'ro', 'sk', 'sl', 'sq', 'sr', 'bs', 'mk', 'sv', 'tr', 'uk', 'ru', 'id', 'vi', 'ar'];
$f1Fallback = ['hi' => 'Hindi', 'ja' => 'Japanese', 'ko' => 'Korean', 'zh' => 'Chinese', 'zh-hant' => 'Chinese'];
check('4.0.9 F1: every Kaleta language is either in Google Sans or named in the hint as shown in the device font (a new language needs a decision here)', [
    array_values(array_diff(explode('|', Kaleta\Core\Language::CODES), $f1Covered, array_keys($f1Fallback))), array_values(array_diff(array_keys($f1Fallback), explode('|', Kaleta\Core\Language::CODES)))], [[], []]);
// the hint under the font choice in Site appearance is proved in smoke 6610
check('4.0.9 F1: the guide (English and Czech) and FEATURES say Chinese, Japanese, Korean and Hindi use the device font', [
    str_contains((string) file_get_contents(KALETA_ROOT . '/docs/guide.md'), "Chinese, Japanese, Korean and Hindi are shown in the device's own font"),
    str_contains((string) file_get_contents(KALETA_ROOT . '/docs/prirucka.md'), 'japonštinu, korejštinu a hindštinu ukáže písmem zařízení'),
    str_contains((string) file_get_contents(KALETA_ROOT . '/docs/FEATURES.md'), 'čínština, japonština, korejština a hindština v něm nejsou')], [true, true, true]);
