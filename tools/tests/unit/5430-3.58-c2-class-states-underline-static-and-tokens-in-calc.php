<?php

declare(strict_types=1);

use Kaleta\Builder\HtmlConverter;
use Kaleta\Builder\Style;

/* ---------- 3.58 C2: class states from <style> – the underline, position static, a token inside calc() stays a var ---------- */

check('3.58 C2: text-decoration and position static are style properties; MCP calls the underline text_decoration', [
    Style::fromCss('text-decoration', 'none'), Style::fromCss('text-decoration', 'underline'), Style::fromCss('text-decoration', 'line-through'),
    Style::fromCss('position', 'static'), Style::PROPERTIES['podtrzeni'][2], Kaleta\Mcp\Vocabulary::STYLE['podtrzeni'] ?? null,
    Style::css('.a', ['hover' => ['podtrzeni' => 'underline'], 'zaklad' => ['podtrzeni' => 'none', 'pozice' => 'static']]),
], [['podtrzeni' => 'none'], ['podtrzeni' => 'underline'], null, ['pozice' => 'static'], 'typografie', 'text_decoration',
    '.a { text-decoration: none; position: static; }' . "\n" . '.a:is(:hover, :focus-visible) { text-decoration: underline; }' . "\n"]);

check('3.58 C2: a var(--ka-…) becomes a token only as a whole value or a whole shorthand part – never inside calc(), min() or clamp()', [
    Style::fromCss('width', 'calc(100% - var(--ka-mezera-l))'), Style::fromCss('max-width', 'min(var(--ka-mezera-l), 50%)'),
    Style::fromCss('gap', 'var(--ka-mezera-l)'), Style::fromCss('padding', 'var(--ka-mezera-l) var(--ka-mezera-m)'),
    Style::fromCss('margin', '0 auto'), Style::fromCss('color', 'var(--ka-barva-primarni)'),
], [['sirka' => 'calc(100% - var(--ka-mezera-l))'], ['max_sirka' => 'min(var(--ka-mezera-l), 50%)'], ['mezera' => 'l'], ['odsazeni_y' => 'l', 'odsazeni_x' => 'm'],
    ['okraj_nahore' => '0', 'okraj_dole' => '0', 'na_stred' => 'auto'], ['barva' => 'primarni']]);

$c5430 = HtmlConverter::convert('<style>.odkaz { text-decoration: none; } .odkaz:hover { text-decoration: underline; position: static; }'
    . ' @media (max-width: 767px) { .odkaz { width: calc(100% - var(--ka-mezera-l)); } }</style><p class="odkaz">x</p>', true);
check('3.58 C2: build_from_html carries the underline and static into the hover state and keeps calc() of a phone state valid CSS', [
    $c5430['tridy_styl']['odkaz'] ?? null, array_values(array_filter($c5430['hlaseni'], fn (string $m): bool => str_contains($m, '.odkaz'))),
    str_contains(Style::css('.odkaz', $c5430['tridy_styl']['odkaz'] ?? []), '@media (max-width: 767px) { .odkaz { width: calc(100% - var(--ka-mezera-l)); } }'),
], [['mobil' => ['sirka' => 'calc(100% - var(--ka-mezera-l))'], 'hover' => ['podtrzeni' => 'underline', 'pozice' => 'static']], [], true]);

check('3.58 review: a var(--ka-…) inside calc(), max() or clamp() stays a var even with spaces around it; whole parts still become tokens', [
    Style::fromCss('width', 'calc(100% - var(--ka-mezera-l) - 2rem)'), Style::fromCss('width', 'calc( var(--ka-mezera-l) * 2 )'),
    Style::fromCss('width', 'max(1rem, var(--ka-mezera-l) )'), Style::fromCss('max-width', 'clamp(10rem, var(--ka-mezera-l) + 5vw, 40rem)'),
    Style::fromCss('padding', 'var(--ka-mezera-l)  2rem'), Style::fromCss('gap', ' var(--ka-mezera-l) '),
    Style::fromCss('gap', 'var(--ka-mezera-neni)'),
], [['sirka' => 'calc(100% - var(--ka-mezera-l) - 2rem)'], ['sirka' => 'calc( var(--ka-mezera-l) * 2 )'], ['sirka' => 'max(1rem, var(--ka-mezera-l) )'],
    ['max_sirka' => 'clamp(10rem, var(--ka-mezera-l) + 5vw, 40rem)'], ['odsazeni_y' => 'l', 'odsazeni_x' => '2rem'], ['mezera' => 'l'], ['mezera' => 'var(--ka-mezera-neni)']]);
