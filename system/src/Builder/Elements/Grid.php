<?php

declare(strict_types=1);

namespace Kaleta\Builder\Elements;

use Kaleta\Builder\Context;
use Kaleta\Builder\Element;

/** Grid: columns that wrap by themselves when they do not fit (the default is "as many as fit at 16rem"). */
final class Grid extends Element
{
    public const string TYPE = 'mrizka';
    public const string NAME = 'Grid';
    public const string DESCRIPTION = 'Columns that stack on smaller screens by themselves.';
    public const string ICON = 'mrizka';
    public const string GROUP = 'Rozložení';
    public const bool CONTAINER = true;
    public const array HTML_TAGS = ['div', 'ul'];

    public static function defaultStyle(): array
    {
        return ['zaklad' => ['zobrazeni' => 'grid', 'sloupce' => 'auto:16rem', 'mezera' => 'l']];
    }

    /**
     * 4.2.0: whether a grid of several columns shows a single child although the build has more – the others are empty for
     * visitors (business details not filled in, an item without a picture, a display condition). The child then spans the row
     * at a reading width (.ka-mrizka-jedna, image/web.css) instead of standing in one column next to an empty one. A grid
     * with one child in its build, one with columns that fit by themselves (auto:…) and one with named areas stay as they are;
     * so does a grid left with a component, which may bring several cards, and one whose first column – where the child stands –
     * is the wide one (3fr 1fr, 1fr 300px): it has most of the row already.
     *
     * @param array<string, mixed> $p        the grid as the build has it
     * @param list<string>         $rendered types of the children that rendered something
     */
    public static function leftWithOne(array $p, array $rendered): bool
    {
        $style = $p['styl']['zaklad'] ?? [];
        $columns = trim((string) ($style['sloupce'] ?? ''));

        return count($rendered) === 1 && $rendered[0] !== Component::TYPE && count($p['deti'] ?? []) > 1 && !isset($style['oblasti'])
            && ((int) $columns > 1 && ctype_digit($columns) || str_contains($columns, ' ') && !self::firstIsWide($columns));
    }

    private static function firstIsWide(string $columns): bool
    {
        $tracks = preg_split('/\s+/', $columns) ?: [];
        $share = fn (string $track): float => preg_match('/^([\d.]+)fr$/', $track, $m) === 1 ? (float) $m[1] : 0.0;

        return $share($tracks[0]) > min(array_map($share, $tracks));
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        return '<' . $p['znacka'] . $a . '>' . $children . '</' . $p['znacka'] . '>';
    }
}
