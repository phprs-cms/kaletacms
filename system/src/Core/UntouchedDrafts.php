<?php

declare(strict_types=1);

namespace Kaleta\Core;

use Kaleta\Builder\Build;
use Kaleta\Builder\SiteParts;

/**
 * Drafts nobody has worked on (4.3.2). Opening the builder of a page or a site part without a build writes the draft it
 * starts with (Modules\Pages, Modules\SiteParts::actionBuilder). Such a draft is no "unpublished change": the dashboard,
 * the lists, My work, the monthly report and MCP leave it out, the builder itself goes on working with it.
 *
 * Only a draft that is certainly the starting one is left out. Whatever else there is – a template, a layout, an import,
 * the copy for a translation, a save of a person or of Claude – counts as work.
 */
final class UntouchedDrafts
{
    /**
     * The end of the JSON Build::fromText writes: the empty keys of the last element, of its container and of the section. Not a
     * character more – the content before it had other keys in older releases (before 3.58), whose drafts are still there.
     */
    public const string STARTING_END = '"styl":[],"tridy":[],"deti":[]}]}]}';

    /** The draft of a site part that waits: it says something else than the published build (byte for byte, so a change of case counts). */
    public const string PART_WAITS = '(stavba_koncept IS NOT NULL AND (stavba IS NULL OR CAST(stavba_koncept AS BINARY) <> CAST(stavba AS BINARY)))';

    /**
     * The pages whose draft was only made by opening the builder: the build of the page's title and text, the present ones
     * or older ones (Builder\Publisher::followText makes such a draft again when the builder opens). A starting draft is stored as
     * Build::fromText made it, with its empty keys; every save, template and import goes through Build::sanitize, which drops
     * them. The end of the JSON therefore tells the two apart in the database and no real build is read.
     *
     * @param list<int>|null $ids only these pages; null = the whole site
     * @return list<int>
     */
    public static function pages(Db $db, ?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }
        $end = self::STARTING_END;
        $out = [];
        foreach ($db->all('SELECT ids, titulek, text, stavba_koncept FROM {stranky} WHERE stavba IS NULL AND stavba_koncept IS NOT NULL AND RIGHT(stavba_koncept, ' . strlen($end) . ') = ?'
            . ($ids !== null ? ' AND ids IN (' . implode(', ', array_map(intval(...), $ids)) . ')' : ''), [$end]) as $page) {
            $start = self::startingText((string) $page['stavba_koncept']);
            if ($start !== null && (($start['title'] === $page['titulek'] && $start['text'] === self::html((string) $page['text']))
                // the title or the text has changed since: the page has them in its text versions
                || $db->value('SELECT 1 FROM {stranky_revize} WHERE ids = ? AND CAST(titulek AS BINARY) = CAST(? AS BINARY) AND CAST(IF(text = \'\', ?, text) AS BINARY) = CAST(? AS BINARY) LIMIT 1',
                    [$page['ids'], $start['title'], self::html(''), $start['text']]) !== null)) {
                $out[] = (int) $page['ids'];
            }
        }

        return $out;
    }

    /** SQL after a condition on ka_stranky that leaves the untouched pages out. @param list<int> $untouched from pages() */
    public static function without(array $untouched): string
    {
        return $untouched === [] ? '' : ' AND ids NOT IN (' . implode(', ', array_map(intval(...), $untouched)) . ')';
    }

    /**
     * The site parts whose draft was only made by opening the builder: the default design, or in a language version the copy
     * of the default language's part. Never a variant – somebody made it. A saved draft is in the draft history
     * exactly as it is, a template too (SiteParts::applyTemplate).
     *
     * The article wrapper with the default design always counts: its template "with a call to action" says the same, templates
     * applied before 4.3.2 or brought in by an import have no history, and publishing it changes every article.
     *
     * @return list<string> "type:language", the key of the part (SiteParts::versionKey)
     */
    public static function parts(Db $db, Settings $settings): array
    {
        $out = [];
        $same = 'EXISTS (SELECT 1 FROM {stavba_revize} r WHERE r.cast IN (%s) AND CAST(r.stavba AS BINARY) = CAST(c.stavba_koncept AS BINARY))';
        foreach ($db->all('SELECT c.typ, c.jazyk, c.stavba_koncept, '
            // the copy of an older version of the default language's part
            . '(' . sprintf($same, "CONCAT(c.typ, ':'), CONCAT('draft:', c.typ, ':'), CONCAT('draft~mcp:', c.typ, ':')")
            // … or of its published build, while that part has a newer draft
            . " OR EXISTS (SELECT 1 FROM {casti} d WHERE d.typ = c.typ AND d.jazyk = '' AND d.varianta = '' AND CAST(d.stavba AS BINARY) = CAST(c.stavba_koncept AS BINARY))) AS copied FROM {casti} c WHERE c.stavba IS NULL AND c.stavba_koncept IS NOT NULL AND c.varianta = ''"
            . ' AND NOT ' . sprintf($same, "CONCAT('draft:', c.typ, ':', c.jazyk), CONCAT('draft~mcp:', c.typ, ':', c.jazyk)")) as $part) {
            $type = (string) $part['typ'];
            $column = (string) $part['jazyk'];
            $draft = self::plain(Build::fromJson($part['stavba_koncept']));
            $language = Language::ofContent($settings, $column);
            $default = $draft === self::plain(SiteParts::defaults($type, $language));
            if ($default ? $type !== 'novinka' : ($column !== '' && $part['copied']) || $draft === self::plain(Build::fromJson(SiteParts::initialDraft($db, $type, $column, $language)))) {
                $out[] = SiteParts::versionKey($type, $column);
            }
        }

        return $out;
    }

    /**
     * The site parts with changes that wait for publishing – the dashboard, the monthly report and the lists of parts.
     *
     * @return list<array<string, mixed>> typ, jazyk, varianta, nazev; last edited first
     */
    public static function waitingParts(Db $db, Settings $settings): array
    {
        $untouched = self::parts($db, $settings);

        return array_values(array_filter($db->all('SELECT typ, jazyk, varianta, nazev FROM {casti} WHERE ' . self::PART_WAITS . ' ORDER BY zmeneno DESC'),
            fn (array $r): bool => !in_array(SiteParts::versionKey((string) $r['typ'], (string) $r['jazyk'], (string) $r['varianta']), $untouched, true)));
    }

    /**
     * The title and the text (HTML) a starting draft was made from; null = the build is something else.
     *
     * @return array{title: string, text: string}|null
     */
    private static function startingText(string $json): ?array
    {
        $build = Build::fromJson($json);
        $title = $build['deti'][0]['deti'][0]['obsah']['text'] ?? null;
        $text = $build['deti'][0]['deti'][1]['obsah']['html'] ?? null;
        if (!is_string($title) || !is_string($text)) {
            return null;
        }
        $title = htmlspecialchars_decode($title, ENT_QUOTES);

        return self::plain($build) === self::plain(Build::fromText($title, $text)) ? ['title' => $title, 'text' => $text] : null;
    }

    /** The text of a page as Build::fromText puts it into the draft. */
    private static function html(string $text): string
    {
        return $text !== '' ? $text : '<p></p>';
    }

    /** A build without the element ids, which are new in every build, and without empty values. @param array<mixed>|null $node @return array<mixed> */
    private static function plain(?array $node): array
    {
        $out = [];
        foreach ($node ?? [] as $key => $value) {
            if (is_array($value)) {
                $value = self::plain($value);
            }
            if ($value !== '' && $value !== [] && !($key === 'id' && isset($node['typ']))) {
                $out[$key] = $value;
            }
        }
        ksort($out); // the order of the keys says nothing

        return $out;
    }
}
