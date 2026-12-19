<?php

declare(strict_types=1);

namespace Kaleta\Core;

use Dom\Element;

/**
 * Links that are nothing but an icon (moved out of Builder\HtmlConverter in 4.1.4, so that the WordPress import names them too).
 */
final class IconLinks
{
    /** Block tags: an element with one of them is a structure, not a text. */
    public const string BLOCKS = 'div, section, article, header, footer, aside, nav, h1, h2, h3, h4, h5, h6, figure, img, blockquote, details, a.btn, a.button, a[class*="tlacitko"], iframe, video, form, kaleta-widget';

    /**
     * 4.1.3: a link with nothing but an icon in it (a drawing, an empty <i>, a sign of an icon font). A build does not keep the
     * icon, so in a text nothing would be left to see or click. Not it: an anchor target (no address) and a link with an image or blocks.
     */
    public static function isOne(Element $el): bool
    {
        if (strtolower($el->localName) !== 'a' || trim((string) $el->getAttribute('href')) === '' || $el->querySelector(self::BLOCKS) !== null || $el->querySelector('picture, audio, object, image') !== null) {
            return false;
        }
        $rest = $el->cloneNode(true);
        foreach ($rest->querySelectorAll('svg') as $drawing) {
            $drawing->remove(); // its <title> is no visible text
        }

        return preg_match('/[^\p{Z}\p{C}]/u', $rest->textContent) !== 1;
    }

    /**
     * 4.1.3: the name of an icon link (aria-label, title, the title of its drawing) becomes its text. A permalink of a heading stays as it is – its name would join the heading.
     * 4.1.4: WpContent asks here too, before it drops the attributes and drawings the name comes from.
     *
     * @return list<Element> the icon links nothing names
     */
    public static function name(Element $root): array
    {
        $unnamed = [];
        foreach ($root->querySelectorAll('a[href]') as $link) {
            if ($link->closest('svg') !== null || !self::isOne($link)) {
                continue;
            }
            $heading = $link->closest('h1, h2, h3, h4, h5, h6');
            if ($heading !== null && (str_starts_with((string) $link->getAttribute('href'), '#') || self::textOutsideDrawings($heading) !== '')) {
                continue; // a permalink or an icon beside the words of a heading: its name would join them
            }
            foreach ([$link->getAttribute('aria-label'), $link->getAttribute('title'), $link->querySelector('svg title')?->textContent] as $name) {
                if (($name = self::oneLine((string) $name)) !== '') {
                    $link->textContent = $name;
                    continue 2;
                }
            }
            $unnamed[] = $link;
        }

        return $unnamed;
    }

    /** What a reader sees of an element's text: the title inside a drawing is not a part of it. */
    private static function textOutsideDrawings(Element $element): string
    {
        $copy = $element->cloneNode(true);
        foreach (iterator_to_array($copy->querySelectorAll('svg')) as $drawing) {
            $drawing->remove();
        }

        return self::oneLine((string) $copy->textContent);
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/[ \t\r\n\f]+/', ' ', $text));
    }
}
