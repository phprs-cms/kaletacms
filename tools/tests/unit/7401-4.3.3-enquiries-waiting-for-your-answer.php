<?php

declare(strict_types=1);

use Kaleta\Core\Attention;

/* ---------- 4.3.3: read enquiries without an answer are a row of their own on the dashboard (Core\Attention) ---------- */
$a433Now = strtotime('2026-12-21 12:00:00');
$a433Row = fn (array $facts): array => array_map(fn (array $r): array => [$r['state'], $r['kind'], $r['count'] ?? 0, $r['details'] ?? '', $r['url']], Attention::of($facts, $a433Now)['rows']);
check('4.3.3: the row stands right after the new enquiries, is neutral, says how long the oldest waits and leads to the list with exactly these',
    $a433Row(['enquiries' => 1, 'oldest' => '2026-12-21 11:00:00', 'unanswered' => 6, 'unanswered_oldest' => '2026-12-12 11:00:00', 'not_found' => 2]), [
        ['neutral', 'enquiries', 1, '', 'admin.php?module=enquiries'],
        ['neutral', 'unanswered', 6, t('the oldest has waited %d days', 9), 'admin.php?module=enquiries&status=unanswered'],
        ['warning', 'not_found', 2, '', 'admin.php?module=redirects#nenalezeno']]);
check('4.3.3: with it there is no "Everything is all right"; without it or for a person without Enquiries there is', [
    Attention::of(['enquiries' => 0, 'unanswered' => 1, 'unanswered_oldest' => '2026-12-21 11:00:00'], $a433Now)['calm'],
    Attention::of(['enquiries' => 0, 'unanswered' => 0, 'unanswered_oldest' => null], $a433Now)['calm'], Attention::of([], $a433Now)['calm']],
    [[], [t('Everything is all right.')], [t('Everything is all right.')]]);
