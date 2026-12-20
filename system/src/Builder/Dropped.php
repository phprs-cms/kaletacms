<?php

declare(strict_types=1);

namespace Kaleta\Builder;

/**
 * 3.56 (C1): what Build::sanitize() removed from a build without refusing it – the silent losses next to its "errors". One
 * entry per removed thing, {id, path, field, why, value?}: id = the element's id in the saved build, path = the place the
 * errors map uses (an invalid or duplicate id is replaced by a new one, so both are given).
 *
 * why: unknown_key (a key of the element, of its content or of its conditions that is not kept), declaration (a custom CSS
 * declaration that was discarded; for save_classes with class and state), cut (a text or a list shortened to its maximum,
 * value "sent→kept"), replaced (an invalid tag or option replaced by the default, value = what was sent), html_tags (C1b: the
 * names of the tags an HTML field lost, expected renames such as h1 → h2 or div → p are not listed).
 *
 * For a text cut inside the items of a list field the value is "item 2: sent→kept" (4.1.6).
 *
 * Not reported: anything already in "errors", regenerated ids, clamped numbers, classes, anchors and attributes over their
 * limits, other losses inside the items of a list field. field is "tag", "css", "content.<key>" (obsah.<key> as stored), "conditions.<key>"
 * (podminky.<key>) or an unknown key of the element as sent; Mcp\Vocabulary::droppedToEnglish() turns the stored names into
 * the English vocabulary. Pure.
 */
final class Dropped
{
    /** The keys of a build node that sanitize() copies. */
    private const array NODE_KEYS = ['id', 'typ', 'znacka', 'obsah', 'styl', 'tridy', 'kotva', 'popis', 'css', 'atributy', 'podminky', 'zamek', 'deti'];

    /** The keys of the display conditions (Build::sanitizeConditions). */
    private const array CONDITION_KEYS = ['prihlaseni', 'od', 'do', 'jazyky', 'parametr', 'vyplneno'];

    /** Tags the HTML sanitizer renames or unwraps on purpose (Core\WpContent) – a lost name of these is no loss. */
    private const array EXPECTED_TAGS = ['h1', 'h5', 'h6', 'div', 'html', 'body'];

    /** At most this many entries go out in a result; the rest is a count (dropped_more). */
    public const int MAX = 50;

    /** A reported value is cut to this many characters. */
    private const int VALUE_LENGTH = 80;

    /**
     * The losses of one element: $raw as sent, $clean as sanitize() keeps it. A content key with an entry in $errors (e.g.
     * a locked recipient of an application form put back, 3.56 review) is not reported a second time.
     *
     * @param class-string<Element> $className
     * @param list<array<string, string>> $dropped
     * @param array<string, string> $errors
     */
    public static function element(array $raw, array $clean, string $className, string $place, array &$dropped, array $errors = []): void
    {
        $add = function (string $field, string $why, ?string $value = null) use ($clean, $place, &$dropped): void {
            $dropped[] = ['id' => (string) $clean['id'], 'path' => $place, 'field' => $field, 'why' => $why] + ($value !== null ? ['value' => self::value($value)] : []);
        };
        foreach (array_keys($raw) as $key) {
            if (!in_array($key, self::NODE_KEYS, true)) {
                $add(self::name($key), 'unknown_key');
            }
        }
        if (is_string($raw['znacka'] ?? null) && $raw['znacka'] !== '' && $raw['znacka'] !== $clean['znacka']) {
            $add('znacka', 'replaced', $raw['znacka']);
        }
        $properties = $className::properties();
        $content = is_array($raw['obsah'] ?? null) ? $raw['obsah'] : [];
        foreach ($content as $key => $value) {
            $def = $properties[$key] ?? null;
            if ($def === null) {
                $add('obsah.' . self::name($key), 'unknown_key');
                continue;
            }
            if (isset($errors[$place . '.obsah.' . $key])) {
                continue;
            }
            $kept = $clean['obsah'][$key] ?? null;
            if ($def['typ'] === 'polozky' && is_array($value)) {
                if (count($value) > count((array) $kept)) {
                    $add('obsah.' . $key, 'cut', count($value) . '→' . count((array) $kept));
                }
                $cut = self::cutItems($def['pole'], array_values($value), (array) $kept, $errors, $place . '.obsah.' . $key . '.');
                if ($cut !== []) { // one note for the list, at its field (4.1.6)
                    $add('obsah.' . $key, 'cut', implode(', ', $cut));
                }
            } elseif (($cut = self::cutText($def, $value, $kept)) !== null) {
                $add('obsah.' . $key, 'cut', $cut);
            }
            if ($def['typ'] === 'vyber' && is_scalar($value) && (string) $value !== '' && (string) $value !== (string) $kept) {
                $add('obsah.' . $key, 'replaced', (string) $value);
            }
            if (in_array($def['typ'], ['html', 'inline'], true) && is_string($value) && is_string($kept)) {
                $lost = array_diff(self::tagNames($value), self::tagNames($kept), self::EXPECTED_TAGS, $def['typ'] === 'inline' ? ['p'] : []);
                if ($lost !== [] && $kept !== '') { // an emptied field (over a limit of Core\HtmlLimits) is in errors
                    $add('obsah.' . $key, 'html_tags', implode(', ', $lost));
                }
            }
        }
        foreach (is_array($raw['podminky'] ?? null) ? array_keys($raw['podminky']) : [] as $key) {
            if (!in_array($key, self::CONDITION_KEYS, true)) {
                $add('podminky.' . self::name($key), 'unknown_key');
            }
        }
    }

    /**
     * A text shortened to the limit of its field (Build::sanitizeContent) as "sent→kept"; null = all of it was kept.
     *
     * @param array<string, mixed> $def
     */
    private static function cutText(array $def, mixed $value, mixed $kept): ?string
    {
        if (!is_scalar($value) || !is_scalar($kept)) {
            return null;
        }
        $value = (string) $value;
        $max = (int) ($def['max'] ?? 5000);
        [$sent, $keptLength] = match ($def['typ']) {
            'text' => [mb_strlen(trim(strip_tags($value))), mb_strlen((string) $kept)],
            'radky' => [mb_strlen(strip_tags($value)), mb_strlen((string) $kept)],
            // Build::inline() cuts the source at twice the limit (4.1.6)
            'inline' => mb_strlen($value) > 2 * $max ? [self::plainLength($value), self::plainLength((string) $kept)] : [0, 0],
            'kod' => [mb_strlen($value), $max], // the code is cut as sent, before it is cleaned
            default => [0, 0],
        };

        return $sent > $keptLength ? $sent . '→' . $keptLength : null;
    }

    /**
     * The items of a list field with a shortened text: "item 2: 400→300" (the first such text of each item).
     *
     * @param array<string, array<string, mixed>> $fields
     * @param list<mixed> $items as sent
     * @param array<int, mixed> $kept
     * @param array<string, string> $errors
     * @return list<string>
     */
    private static function cutItems(array $fields, array $items, array $kept, array $errors, string $place): array
    {
        $notes = [];
        foreach ($kept as $i => $item) {
            foreach ($fields as $key => $def) {
                $cut = isset($errors[$place . $key]) ? null : self::cutText($def, $items[$i][$key] ?? null, $item[$key] ?? null);
                if ($cut !== null) {
                    $notes[] = 'item ' . ($i + 1) . ': ' . $cut;
                    break;
                }
            }
        }

        return $notes;
    }

    /** Characters a reader sees: without tags and entities, runs of white space as one. */
    private static function plainLength(string $html): int
    {
        return mb_strlen(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    /**
     * Discarded custom CSS declarations of an element (Style::customCss).
     *
     * @param list<string> $discarded
     * @param list<array<string, string>> $dropped
     */
    public static function declarations(array $discarded, string $id, string $place, array &$dropped): void
    {
        foreach ($discarded as $declaration) {
            $dropped[] = ['id' => $id, 'path' => $place, 'field' => 'css', 'why' => 'declaration', 'value' => self::value($declaration)];
        }
    }

    /** A declaration of a class that save_classes discarded (Builder\HtmlConverter). */
    public static function classDeclaration(string $class, ?string $state, string $declaration): array
    {
        return ['class' => $class] + ($state !== null ? ['state' => $state] : []) + ['why' => 'declaration', 'value' => self::value($declaration)];
    }

    /**
     * The keys a tool result gains: dropped (at most MAX entries) and dropped_more (the count of the rest) – nothing when
     * nothing was dropped.
     *
     * @param list<array<string, string>> $dropped
     * @return array{dropped?: list<array<string, string>>, dropped_more?: int}
     */
    public static function result(array $dropped): array
    {
        if ($dropped === []) {
            return [];
        }

        return ['dropped' => array_slice($dropped, 0, self::MAX)] + (count($dropped) > self::MAX ? ['dropped_more' => count($dropped) - self::MAX] : []);
    }

    /** @return list<string> the lower-case tag names in the HTML, each once */
    private static function tagNames(string $html): array
    {
        preg_match_all('/<([a-z][a-z0-9-]{0,30})/i', $html, $m);

        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    /** A key as the caller sent it, or "(invalid name)" – a key is no channel for arbitrary text. */
    private static function name(int|string $key): string
    {
        return preg_match('/^[A-Za-z0-9_:-]{1,40}$/D', (string) $key) ? (string) $key : '(invalid name)';
    }

    private static function value(string $value): string
    {
        return mb_substr($value, 0, self::VALUE_LENGTH);
    }
}
