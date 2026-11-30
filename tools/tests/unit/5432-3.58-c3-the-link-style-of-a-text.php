<?php

declare(strict_types=1);

use Kaleta\Builder\Build;

/* ---------- 3.58 C3: the link style of a Text – a class on the wrapper, two zero-weight rules only where it is used ---------- */

$c5432Render = function (string $links): array {
    [$build] = Build::sanitize(['v' => 1, 'deti' => [['id' => 't5432', 'typ' => 'text', 'obsah' => ['html' => '<p>See <a href="/x">this</a>.</p>', 'odkazy' => $links]]]]);
    $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
    $k = new Kaleta\Builder\Context($app);
    $html = Build::html($build, $k);

    return [$html, $k->baseCss];
};
[$c5432Default, $c5432DefaultCss] = $c5432Render('');
[$c5432Subtle, $c5432SubtleCss] = $c5432Render('jemne');
[$c5432Colour, $c5432ColourCss] = $c5432Render('barva_textu');
check('3.58 C3: "as the site" changes nothing; subtle and text colour add their class and their rules (in :where(), so a class still wins)', [
    str_contains($c5432Default, 'class="ka-text"'), $c5432DefaultCss,
    str_contains($c5432Subtle, 'class="ka-text ka-text-odkazy-jemne"'), array_keys($c5432SubtleCss), str_contains(implode('', $c5432SubtleCss), ':where(.ka-text-odkazy-jemne) a { text-decoration: none; }'),
    str_contains($c5432Colour, 'ka-text-odkazy-barva'), str_contains(implode('', $c5432ColourCss), ':where(.ka-text-odkazy-barva) a { color: inherit; text-decoration: underline; }'),
], [true, [], true, ['ka-text-odkazy-jemne'], true, true, true]);
check('3.58 C3: an unknown value falls back to the site\'s links; MCP calls it link_style with subtle and text_colour', [
    $c5432Render('<b>')[1], Kaleta\Mcp\Vocabulary::CONTENT['odkazy'] ?? null,
    Kaleta\Mcp\Vocabulary::elementToEnglish(['typ' => 'text', 'obsah' => ['odkazy' => 'barva_textu']])['content'] ?? null,
    Kaleta\Mcp\Vocabulary::elementToCzech(['type' => 'text', 'content' => ['link_style' => 'subtle']])['obsah'] ?? null,
], [[], 'link_style', ['link_style' => 'text_colour'], ['odkazy' => 'jemne']]);
