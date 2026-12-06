<?php

declare(strict_types=1);

namespace Kaleta\Builder\Elements;

use Kaleta\Builder\Context;
use Kaleta\Builder\Element;

/**
 * Photo gallery: a grid of thumbnails, a tap opens the photo full screen (the viewer from image/web.js, arrows and swipe).
 * The number of columns is set by the style (Rozložení → Sloupce, i.e. Layout → Columns); on a phone the grid narrows by itself.
 */
final class Gallery extends Element
{
    public const string TYPE = 'galerie';
    public const string NAME = 'Gallery';
    public const string DESCRIPTION = 'A grid of photos that open full screen when clicked.';
    public const string ICON = 'galerie';
    public const array HTML_TAGS = ['figure', 'div'];

    public static function properties(): array
    {
        return [
            'fotky' => ['typ' => 'polozky', 'popisek' => 'Photos', 'max' => 60, 'vychozi' => [], 'pole' => [
                'src' => ['typ' => 'obrazek', 'popisek' => 'Photo', 'vychozi' => ''],
                'alt' => ['typ' => 'text', 'popisek' => 'Description (for blind visitors and under the photo in the viewer)', 'vychozi' => '', 'max' => 300],
            ]],
            'pomer' => ['typ' => 'vyber', 'popisek' => 'Thumbnail shape', 'vychozi' => '4 / 3', 'moznosti' => ['4 / 3' => 'landscape 4 : 3', '1 / 1' => 'čtverec', '3 / 4' => 'portrait 3 : 4', '16 / 9' => 'wide 16 : 9']],
            'popisek' => ['typ' => 'text', 'popisek' => 'Gallery caption', 'vychozi' => '', 'max' => 300],
        ];
    }

    public static function baseCss(): string
    {
        // the grid adapts to the width by itself; Styl → Sloupce (Style → Columns) overrides it (the elements layer comes after the builder layer)
        return '.ka-galerie { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(12rem, 45%), 1fr)); gap: var(--ka-mezera-s); margin: 0; }
.ka-galerie img { display: block; width: 100%; height: auto; object-fit: cover; border-radius: var(--ka-zaobleni-s); cursor: zoom-in; }
.ka-galerie figcaption { grid-column: 1 / -1; color: var(--ka-barva-tlumeny); font-size: var(--ka-krok--1); }';
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        $o = $p['obsah'];
        $html = '';
        foreach ($o['fotky'] as $f) {
            if ($f['src'] === '') {
                continue;
            }
            $src = $k->image($f['src']);
            $srcset = $k->srcset($src);
            $html .= '<img src="' . e($src) . '"' . ($srcset !== '' ? ' srcset="' . e($srcset) . '" sizes="auto, (max-width: 700px) 50vw, 400px"' : '')
                . ' alt="' . e($f['alt']) . '" loading="lazy" style="aspect-ratio:' . e($o['pomer']) . '">';
        }
        if ($html === '') {
            return $k->editor ? '<div' . $a . ' style="padding:2rem;text-align:center;background:var(--ka-barva-plocha)">' . e(t('Add photos in the Content panel.')) . '</div>' : '';
        }
        if ($o['popisek'] !== '') {
            $html .= $p['znacka'] === 'figure' ? '<figcaption>' . e($o['popisek']) . '</figcaption>' : '<p>' . e($o['popisek']) . '</p>';
        }

        return '<' . $p['znacka'] . Text::withClass($a, 'ka-galerie') . '>' . $html . '</' . $p['znacka'] . '>';
    }
}
