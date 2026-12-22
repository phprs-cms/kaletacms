<?php

declare(strict_types=1);

use Kaleta\Admin\Palette;

/* ---------- 4.1.7: the quick search (Ctrl K) finds a screen by the words people type – email, color, two-step, time zone, Czech singulars ---------- */

$w417Missing = [];
foreach ([
    ['en', 'email', 'module=settings&tab=mail'], ['en', 'email', 'module=business'], ['en', 'email', 'module=newsletters'], ['en', 'color', 'module=appearance'], ['en', 'colour', 'module=appearance'],
    ['en', 'two-step', 'module=settings&tab=security'], ['en', 'two-step', 'action=account'], ['en', 'time zone', 'module=settings&tab=general'], ['en', 'timezone', 'module=settings&tab=general'],
    ['en', 'domain', 'module=settings&tab=general'], ['en', 'site name', 'module=settings&tab=general'],
    ['cs', 'záloha', 'module=settings&tab=backups'], ['cs', 'barva', 'module=appearance'], ['cs', 'písmo', 'module=appearance'], ['cs', 'email', 'module=settings&tab=mail'],
    ['cs', 'časové pásmo', 'module=settings&tab=general'], ['cs', 'doména', 'module=settings&tab=general'],
    ['de', 'email', 'module=settings&tab=mail'], ['de', 'zeitzone', 'module=settings&tab=general'], ['es', 'zona horaria', 'module=settings&tab=general'],
] as [$w417Code, $w417Words, $w417Screen]) {
    $w417Keywords = Palette::KEYWORDS[$w417Screen] ?? '';
    $w417Dictionary = $w417Code === 'en' ? [] : require KALETA_SYSTEM . '/jazyky/admin-' . $w417Code . '.php';
    $w417Where = mb_strtolower(($w417Dictionary[$w417Keywords] ?? '') . ' ' . $w417Keywords); // as views/admin/palette.php puts them together
    foreach (explode(' ', $w417Words) as $w417Word) { // every word somewhere – popupSections in image/admin.js
        if (!str_contains($w417Where, $w417Word)) {
            $w417Missing[] = $w417Code . ': ' . $w417Words . ' → ' . $w417Screen;
        }
    }
}
check('4.1.7: the quick search finds the mail settings by "email", the look by "color", security by "two-step", the general settings by "time zone" and "domain", in Czech also by the singular', $w417Missing, []);
