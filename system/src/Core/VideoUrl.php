<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Addresses of YouTube and Vimeo videos in a text: a paragraph that holds nothing else turns into a player on the site
 * (Front\NewsText) and belongs to the text, never to the intro (Core\WpContent, 4.1.8).
 */
final class VideoUrl
{
    /** The address of the privacy-friendly player of a YouTube or Vimeo video; '' = the address is no such video. */
    public static function embed(string $url): string
    {
        return match (true) {
            (bool) preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|live/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m) => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1',
            (bool) preg_match('#vimeo\.com/(?:video/)?(\d+)#', $url, $m) => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1',
            default => '',
        };
    }

    /** May the HTML hold such an address at all (before it is parsed)? */
    public static function mayBeIn(string $html): bool
    {
        return preg_match('#youtu|vimeo\.com#i', $html) === 1;
    }

    /** The video address of a paragraph that holds only it – as text or as one link – and at most a line break after it; null = any other paragraph. */
    public static function ofParagraph(\Dom\Element $p): ?string
    {
        $url = self::paragraphUrl($p);

        return $url !== null && self::embed($url) !== '' ? $url : null;
    }

    /**
     * Takes the paragraphs that hold only a video address out of the HTML; without one it comes back untouched.
     *
     * @return array{0: string, 1: string} [the rest, the video paragraphs]
     */
    public static function split(string $html): array
    {
        if (!self::mayBeIn($html)) {
            return [$html, ''];
        }
        $videos = '';
        $rest = Html::transform($html, function (\Dom\HTMLElement $body, \Dom\HTMLDocument $doc) use (&$videos): void {
            foreach (iterator_to_array($body->querySelectorAll('p')) as $p) {
                if (self::ofParagraph($p) !== null) {
                    $videos .= $doc->saveHtml($p) . "\n";
                    $p->remove();
                }
            }
        });

        return $videos === '' ? [$html, ''] : [trim($rest), $videos];
    }

    /** The URL of a paragraph that holds only a URL – as text or as one link – and at most a line break after it. */
    private static function paragraphUrl(\Dom\Element $p): ?string
    {
        if ($p->attributes->length > 0) {
            return null;
        }
        $nodes = array_values(array_filter(iterator_to_array($p->childNodes), fn (\Dom\Node $n): bool => !($n instanceof \Dom\Text && trim($n->data) === '')));
        if (count($nodes) === 2 && $nodes[1] instanceof \Dom\Element && strtolower($nodes[1]->localName) === 'br') {
            array_pop($nodes);
        }
        if (count($nodes) !== 1) {
            return null;
        }
        $node = $nodes[0];
        if ($node instanceof \Dom\Text) {
            return preg_match('#^https?://\S+$#iD', trim($node->data)) ? trim($node->data) : null;
        }
        if ($node instanceof \Dom\Element && strtolower($node->localName) === 'a' && $node->firstElementChild === null) {
            $href = (string) $node->getAttribute('href');

            return preg_match('#^https?://\S+$#iD', $href) ? $href : null;
        }

        return null;
    }
}
