<?php

declare(strict_types=1);

namespace Kaleta\Builder\Elements;

use Kaleta\Builder\Context;
use Kaleta\Builder\Element;

/** Formatted text from the editor: paragraphs, lists, subheadings, links, tables. */
final class Text extends Element
{
    public const string TYPE = 'text';
    public const string NAME = 'Text';
    public const string DESCRIPTION = 'Paragraphs, lists, links and tables from the editor.';
    public const string ICON = 'text';
    public const array HTML_TAGS = ['div'];

    public static function properties(): array
    {
        return ['html' => ['typ' => 'html', 'popisek' => 'Text', 'vychozi' => '<p>' . t('Write your text here. A few sentences telling visitors what they will find here are enough.') . '</p>'],
            // 3.58 (C3): how the text's links look – a class on the text cannot reach its links' underline
            'odkazy' => ['typ' => 'vyber', 'popisek' => 'Links in the text', 'vychozi' => '', 'moznosti' => [
                '' => 'As the site has them', 'jemne' => 'Without underline (underlined on hover)', 'barva_textu' => 'In the text colour, underlined']]];
    }

    /** 3.58 (C3): the link styles: value => [wrapper class, zero-weight rules in the builder layer – a class still wins]. */
    private const array LINK_STYLES = [
        'jemne' => ['ka-text-odkazy-jemne', ':where(.ka-text-odkazy-jemne) a { text-decoration: none; }' . "\n" . ':where(.ka-text-odkazy-jemne) a:is(:hover, :focus-visible) { text-decoration: underline; }'],
        'barva_textu' => ['ka-text-odkazy-barva', ':where(.ka-text-odkazy-barva) a { color: inherit; text-decoration: underline; }'],
    ];

    public static function baseCss(): string
    {
        return '.ka-text > :first-child { margin-block-start: 0; }
.ka-text > :last-child { margin-block-end: 0; }
.ka-text img { max-width: 100%; height: auto; }
.ka-text pre { max-width: 100%; overflow-x: auto; }
.ka-text :is(h2, h3)[id] { scroll-margin-top: 6rem; }
:where(.stavba) mark { background: none; color: var(--ka-barva-sekundarni); }';
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        $html = $k->inLoop === 0 ? self::anchors($p['obsah']['html'], $k) : $p['obsah']['html'];
        $links = self::LINK_STYLES[(string) ($p['obsah']['odkazy'] ?? '')] ?? null;
        if ($links !== null) {
            $k->baseCss[$links[0]] = $links[1]; // only on a page that uses it – the default output stays as it was
        }

        return '<div' . self::withClass($a, 'ka-text' . ($links !== null ? ' ' . $links[0] : '')) . '>' . $html . '</div>';
    }

    /**
     * Subheadings h2 and h3 get an anchor from their text ("#what-you-need"), so that one can link to a specific part of the page.
     * A heading with its own id stays as it is; in collection list cards no anchors are added (they would repeat).
     */
    private static function anchors(string $html, Context $k): string
    {
        if (!preg_match('/<h[23]\b/i', $html)) {
            return $html;
        }

        return preg_replace_callback('#<(h[23])\b([^>]*)>(.*?)</\1>#is', function (array $m) use ($k): string {
            $text = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5));
            if ($text === '' || preg_match('/\sid\s*=/i', $m[2])) {
                return $m[0];
            }
            $id = $base = slugify($text, 60);
            if ($id === '') {
                return $m[0];
            }
            for ($i = 2; isset($k->anchors[$id]); $i++) {
                $id = $base . '-' . $i;
            }
            $k->anchors[$id] = true;

            return '<' . $m[1] . $m[2] . ' id="' . e($id) . '">' . $m[3] . '</' . $m[1] . '>';
        }, $html) ?? $html;
    }

    /** Adds the type's base class to the finished attributes (before the user's classes). */
    public static function withClass(string $a, string $className): string
    {
        return str_contains($a, ' class="') ? str_replace(' class="', ' class="' . $className . ' ', $a) : $a . ' class="' . $className . '"';
    }
}
