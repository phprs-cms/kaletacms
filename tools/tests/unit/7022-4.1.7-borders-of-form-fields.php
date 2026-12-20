<?php

declare(strict_types=1);

/* ---------- 4.1.7: the border of a form field is visible – 3 : 1 against the page (WCAG 1.4.11), in every style preset, light and
   dark; the browser steps 7030 measure the fields themselves on the starters ---------- */
$i7022Weak = [];
foreach (array_keys(Kaleta\Builder\DesignSystem::PRESETS) as $i7022Key) {
    $i7022Ds = (array) Kaleta\Builder\DesignSystem::preset($i7022Key);
    foreach ([false, true] as $i7022Dark) {
        $i7022Pairs = array_column(Kaleta\Builder\DesignSystem::contrasts($i7022Ds, $i7022Dark), null, 'popis');
        $i7022Pair = $i7022Pairs['Form field border on background'] ?? null;
        if ($i7022Pair === null || !$i7022Pair['ok'] || $i7022Pair['min'] !== 3.0) {
            $i7022Weak[] = $i7022Key . ($i7022Dark ? ' dark ' : ' light ') . ($i7022Pair['pomer'] ?? 'missing');
        }
    }
}
check('4.1.7: the border of a form field has at least 3 : 1 in every style preset, light and dark', $i7022Weak, []);

// the checked share is the one of the token, and a pale text (so a pale border) is reported
preg_match('/--ka-barva-pole: color-mix\(in oklch, var\(--ka-barva-text\) (\d+)%, var\(--ka-barva-pozadi\)\);/', Kaleta\Builder\DesignSystem::css(Kaleta\Builder\DesignSystem::DEFAULTS), $i7022Token);
$i7022Colours = Kaleta\Builder\DesignSystem::DEFAULTS['barvy'];
$i7022Default = array_column(Kaleta\Builder\DesignSystem::contrasts(Kaleta\Builder\DesignSystem::DEFAULTS), 'pomer', 'popis');
$i7022Pale = array_column(Kaleta\Builder\DesignSystem::contrasts(Kaleta\Builder\DesignSystem::sanitize(['barvy' => ['text' => '#777777']])), 'ok', 'popis');
check('4.1.7: Appearance checks the border with the share the site uses, and a pale text colour fails it', [
    isset($i7022Token[1]) ? Kaleta\Builder\DesignSystem::contrast(Kaleta\Builder\DesignSystem::mixOklch($i7022Colours['text'], $i7022Colours['pozadi'], (int) $i7022Token[1] / 100), $i7022Colours['pozadi']) : null,
    $i7022Pale['Form field border on background'] ?? null], [$i7022Default['Form field border on background'] ?? false, false]);

// white and black backgrounds keep their colours in dark mode, so they set the border of the fields inside too
$i7022White = Kaleta\Builder\Style::css('.x', ['zaklad' => ['pozadi' => 'bila']]);
check('4.1.7: a white background sets the border of the fields inside it, like its lines', str_contains($i7022White, '--ka-barva-linka:') && str_contains($i7022White, '--ka-barva-pole:'), true);
