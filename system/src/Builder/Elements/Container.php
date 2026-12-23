<?php

declare(strict_types=1);

namespace Kaleta\Builder\Elements;

use Kaleta\Builder\Context;
use Kaleta\Builder\Element;

/** A group of elements (flex): a card, a row of buttons, a column of text. With a link, the whole group becomes a link. */
final class Container extends Element
{
    public const string TYPE = 'kontejner';
    public const string NAME = 'Container';
    public const string DESCRIPTION = 'A group of elements stacked or side by side – a card, a row of buttons.';
    public const string ICON = 'kontejner';
    public const string GROUP = 'Rozložení';
    public const bool CONTAINER = true;
    public const array HTML_TAGS = ['div', 'article', 'aside', 'nav', 'header', 'footer', 'ul', 'li'];

    public static function properties(): array
    {
        return ['odkaz' => ['typ' => 'odkaz', 'popisek' => 'Whole container as a link (optional)', 'vychozi' => '']];
    }

    public static function defaultStyle(): array
    {
        return ['zaklad' => ['zobrazeni' => 'flex', 'smer' => 'column', 'mezera' => 'm']];
    }

    public static function baseCss(): string
    {
        // card as a link: the text keeps the card's colors, not the link color; hovering lifts it slightly
        return '.ka-karta-odkaz { display: block; color: inherit; text-decoration: none; transition: transform .15s ease, box-shadow .15s ease; }
.ka-karta-odkaz:hover { transform: translateY(-2px); box-shadow: var(--ka-stin-m); }
.ka-karta-odkaz:focus-visible { outline: 2px solid var(--ka-barva-primarni); outline-offset: 2px; }
@media (prefers-reduced-motion: reduce) { .ka-karta-odkaz { transition: none; } .ka-karta-odkaz:hover { transform: none; } }';
    }

    /**
     * The inside of a container without the marker of opening hours not filled in; null = only a heading remains beside it
     * (an „Otevírací doba“ card) – the site leaves such a container out, it would be an empty frame with a heading.
     */
    public static function withoutEmptyHours(string $children): ?string
    {
        if (!str_contains($children, CompanyDetails::EMPTY_HOURS)) {
            return $children;
        }
        $children = str_replace(CompanyDetails::EMPTY_HOURS, '', $children);

        return self::onlyHeadings($children) ? null : $children;
    }

    /**
     * The inside of a container as visitors get it; null = the site leaves the container out: a card of opening hours not
     * filled in (withoutEmptyHours), or – since 4.2.0 – headings above Business details none of which is filled in ("Contact
     * details" with nothing below it). They come back by themselves once a detail is filled in.
     *
     * @param array<string, mixed> $p the container as the build has it
     */
    public static function inside(array $p, string $children): ?string
    {
        $children = self::withoutEmptyHours($children);
        $types = array_unique(array_map(fn (mixed $child): string => is_array($child) ? (string) ($child['typ'] ?? '') : '', $p['deti'] ?? []));
        if ($children === null || !in_array(CompanyDetails::TYPE, $types, true) || array_diff($types, [CompanyDetails::TYPE, Heading::TYPE]) !== []) {
            return $children;
        }

        // 4.2.0 review: only a heading over contact details – a page's h1 or a name over an empty site description stands by itself
        foreach ($p['deti'] as $child) {
            if ($child['typ'] === CompanyDetails::TYPE ? !in_array($child['obsah']['udaj'] ?? '', CompanyDetails::CONTACT, true) : ($child['znacka'] ?? '') === 'h1') {
                return $children;
            }
        }

        return self::onlyHeadings($children) ? null : $children;
    }

    /** Nothing but headings (a decorative icon does not count). 4.3.1: a photo, a map, a video, a form or a social network icon (a link with a label) is content. */
    private static function onlyHeadings(string $html): bool
    {
        if (preg_match('#<(?:img|picture|video|audio|iframe|object|form|input)\b#i', $html) === 1) {
            return false;
        }
        $html = (string) preg_replace('#<(h[1-6])\b.*?</\1>#s', '', $html);

        return preg_match('#<a\b[^>]*\saria-label="#', $html) !== 1 && trim(strip_tags($html)) === '';
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        $children = $k->editor || $k->canvas ? self::withoutEmptyHours($children) : self::inside($p, $children); // the canvas keeps what can be edited
        if ($children === null) {
            return '';
        }
        $link = (string) ($p['obsah']['odkaz'] ?? '');
        if ($link !== '') {
            // HTML does not allow a link inside a link (the browser would break the card apart): buttons and links inside stay only as a look
            $children = (string) preg_replace_callback('#<a\b([^>]*)>#', fn (array $m): string => '<span' . preg_replace('#\s(?:href|target|rel|download|hreflang|aria-current)="[^"]*"#', '', $m[1]) . '>', $children);
            $children = str_replace('</a>', '</span>', $children);

            return '<a' . Text::withClass($a, 'ka-karta-odkaz') . ' href="' . e($link) . '">' . $children . '</a>';
        }

        return '<' . $p['znacka'] . $a . '>' . $children . '</' . $p['znacka'] . '>';
    }
}
