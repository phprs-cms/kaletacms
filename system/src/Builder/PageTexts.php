<?php

declare(strict_types=1);

namespace Kaleta\Builder;

/**
 * The texts of a build as a plain form (4.0.7): Pages → Texts of this page, for a phone, where the builder has no room.
 *
 * sections() lists the texts of the common content elements in page order. A text is shown as "plain" (no formatting – a
 * line break is a line break, a blank line a new paragraph), "rich" (bold, links, lists… – the small editor of image/editor.js)
 * or "locked" (a table, an image… – only mentioned, it is changed on a computer). A picture of its own is a "photo" (4.7.0):
 * the value is its address, a new one is uploaded or picked in Media, and its description is a text next to it. toStored() turns what was typed back into
 * the stored form. The page is saved elsewhere (Modules\Pages::actionTexts): operations() for Builder\Edits, then Build::sanitize().
 */
final class PageTexts
{
    /** Element type => its text properties in the order of the form; an array = a list of items with their text properties. */
    private const array TEXTS = [
        'nadpis' => ['text'], 'text' => ['html'], 'tlacitko' => ['text'], 'seznam' => ['polozky'], 'citat' => ['text', 'autor', 'pozice'],
        'faq' => ['polozky' => ['otazka', 'odpoved']], 'zalozky' => ['karty' => ['nazev', 'obsah']],
        'cenik' => ['plany' => ['nazev', 'cena', 'obdobi', 'popis', 'funkce', 'tlacitko', 'stitek']],
        'casova_osa' => ['udalosti' => ['datum', 'nazev', 'obsah']], 'hotspoty' => ['body' => ['nazev', 'popis']], 'prubeh' => ['polozky' => ['nazev']],
        'obrazek' => ['popisek'], 'galerie' => ['popisek'], 'pred_po' => ['popisek_pred', 'popisek_po'],
        'pocitadlo' => ['cislo', 'pred', 'za', 'popisek'], 'hodnoceni' => ['text'], 'odpocet' => ['konec'],
    ];

    /** Elements whose empty text is not offered – most pictures have no caption; any other emptied text can be filled in again here. */
    private const array OPTIONAL = ['obrazek', 'galerie'];

    /** Elements that are their only text: the name of the element is the whole label. */
    private const array SELF_NAMED = ['nadpis', 'text', 'tlacitko'];

    /** Elements that show content from elsewhere – nothing inside them is a text of this page. */
    private const array SKIP = ['kolekce', 'komponenta'];

    /** Formatting the small editor keeps (and lets in when pasting – the same list in image/editor.js); a text with anything else is changed in the builder. */
    private const array RICH_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'mark', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote'];

    /** A value that is one token only ({{count:references}}) is filled in by the site. */
    private const string TOKEN_ONLY = '/^\s*\{\{[^{}]*\}\}\s*$/D';

    /** The number of texts in one form: PHP silently drops fields over max_input_vars (1000 by default). */
    public static function limit(): int
    {
        return max(50, min(800, (int) ini_get('max_input_vars') - 50));
    }

    /**
     * The texts in page order, by the top-level sections; a section without texts is left out.
     *
     * @param array<string, mixed> $build
     * @return list<array{number: int, name: string, fields: list<array{key: string, element: string, label: string, item: int, type: string, kind: string, value: string, max: int, optional: bool, decorative?: bool}>}>
     */
    public static function sections(array $build): array
    {
        $sections = [];
        foreach (array_values($build['deti'] ?? []) as $i => $section) {
            $fields = [];
            $name = '';
            self::walk([$section], $fields, $name);
            if ($fields !== []) {
                $sections[] = ['number' => $i + 1, 'name' => $name !== '' ? $name : trim((string) ($section['popis'] ?? '')), 'fields' => $fields];
            }
        }

        return $sections;
    }

    /** @param list<array<string, mixed>> $elements */
    private static function walk(array $elements, array &$fields, string &$name): void
    {
        foreach ($elements as $p) {
            $type = (string) ($p['typ'] ?? '');
            $className = Build::className($type);
            if ($className === null || in_array($type, self::SKIP, true)) {
                continue;
            }
            $properties = $className::properties();
            $content = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
            if ($type === 'nadpis' && $name === '' && !str_contains((string) ($content['text'] ?? ''), '{{')) {
                $name = trim((string) preg_replace('/\s+/u', ' ', self::decode((string) preg_replace('#<br ?/?>#i', ' ', (string) ($content['text'] ?? '')))));
            }
            if ($type === 'obrazek' && !str_contains((string) ($content['src'] ?? ''), '{{')) { // 4.7.0; an address from a token is filled in by the site
                $decorative = ($content['dekorativni'] ?? false) === true;
                $fields[] = ['key' => $p['id'] . '.src', 'element' => $className::NAME, 'label' => '', 'item' => 0, 'type' => 'obrazek', 'kind' => 'photo', 'value' => (string) ($content['src'] ?? ''), 'max' => 0, 'optional' => false, 'decorative' => $decorative];
                if (!$decorative) {
                    self::add($fields, $p['id'] . '.alt', $className::NAME, $properties['alt'], $content['alt'] ?? '', 0, false);
                }
            }
            foreach (self::TEXTS[$type] ?? [] as $property => $texts) {
                if (is_array($texts)) {
                    foreach (array_values(is_array($content[$property] ?? null) ? $content[$property] : []) as $n => $item) {
                        foreach ($texts as $key) {
                            self::add($fields, $p['id'] . '.' . $property . '.' . $n . '.' . $key, $className::NAME, $properties[$property]['pole'][$key], $item[$key] ?? '', $n + 1, false);
                        }
                    }
                } else {
                    self::add($fields, $p['id'] . '.' . $texts, $className::NAME, (in_array($type, self::SELF_NAMED, true) ? ['popisek' => ''] : []) + $properties[$texts],
                        $content[$texts] ?? $properties[$texts]['vychozi'] ?? '', 0, in_array($type, self::OPTIONAL, true));
                }
            }
            self::walk(array_values(is_array($p['deti'] ?? null) ? $p['deti'] : []), $fields, $name);
        }
    }

    /** @param array<string, mixed> $property the definition from Element::properties() */
    private static function add(array &$fields, string $key, string $element, array $property, mixed $stored, int $item, bool $optional): void
    {
        $stored = is_scalar($stored) ? (string) $stored : '';
        if (($optional && trim($stored) === '') || preg_match(self::TOKEN_ONLY, strip_tags($stored))) {
            return;
        }
        [$kind, $value] = self::toForm($property['typ'], $stored);
        $fields[] = ['key' => $key, 'element' => $element, 'label' => (string) $property['popisek'], 'item' => $item, 'type' => $property['typ'], 'kind' => $kind, 'value' => $value, 'max' => (int) ($property['max'] ?? 5000), 'optional' => $optional];
    }

    /**
     * The builder's label of a property (translated) as a short label and a hint: "Period (e.g. / month)", "Features – one per line…".
     * A hint about the tokens of the builder is left out.
     *
     * @return array{0: string, 1: string}
     */
    public static function label(string $label): array
    {
        [$name, $hint] = (preg_split('/ – | (?=\()/u', $label, 2) ?: [$label]) + [1 => ''];
        $hint = str_contains($hint, '{{') ? '' : (string) preg_replace('/^\((.*)\)$/u', '$1', $hint);

        return [$name, mb_strtoupper(mb_substr($hint, 0, 1)) . mb_substr($hint, 1)];
    }

    /**
     * The stored value as the form shows it.
     *
     * @return array{0: string, 1: string} [plain | rich | locked, the value (locked = the beginning of the text)]
     */
    public static function toForm(string $type, string $stored): array
    {
        if ($type === 'text') {
            return ['plain', (string) preg_replace('/[ \t]*[\r\n]+[ \t]*/', ' ', $stored)];
        }
        if ($type === 'radky') {
            return ['plain', self::newLines($stored)];
        }
        preg_match_all('#</?([a-z0-9]+)([^>]*)>#i', $stored, $m);
        $tags = array_unique(array_map(strtolower(...), $m[1]));
        $attributes = trim(implode('', $m[2]), " /\t\n") !== '';
        if (!$attributes && array_diff($tags, $type === 'html' ? ['p', 'br'] : ['br']) === []) {
            $inline = fn (string $html): string => self::decode((string) preg_replace('#[ \t\r\n]*<br ?/?>[ \t\r\n]*#i', "\n", (string) preg_replace('/[ \t\r\n]+/', ' ', trim($html))));
            if (!in_array('p', $tags, true)) {
                return ['plain', $inline($stored)];
            }
            if (trim((string) preg_replace('#<p>.*?</p>#is', '', $stored)) === '' && preg_match_all('#<p>(.*?)</p>#is', $stored, $paragraphs)) {
                return ['plain', implode("\n\n", array_map($inline, $paragraphs[1]))];
            }
        }
        if (array_diff($tags, self::RICH_TAGS) === []) {
            return ['rich', $stored];
        }

        return ['locked', mb_substr(trim((string) preg_replace('/\s+/u', ' ', self::decode((string) preg_replace('/</', ' <', $stored)))), 0, 120)];
    }

    /** What was typed as the stored value; $stored is the value of the build the text replaces. */
    public static function toStored(string $type, string $kind, string $typed, string $stored): string
    {
        $typed = trim(self::newLines($typed), " \t\n");
        if ($type === 'text') {
            return (string) preg_replace('/[ \t]*\n+[ \t]*/', ' ', $typed);
        }
        if ($type === 'radky') {
            return $typed;
        }
        if ($kind === 'rich') {
            $typed = self::keepNoBreaks($stored, $typed);

            // Enter in the editor of a one-paragraph text (a heading) makes a paragraph – the element knows only a line break
            return $type === 'html' ? $typed : trim((string) preg_replace(['#(\s*</?p>\s*)+#i', '#^(<br>)+|(<br>)+$#'], ['<br>', ''], $typed));
        }
        $lines = fn (string $text): string => implode('<br>', array_map(fn (string $line): string => trim($line, " \t"), explode("\n", str_replace("\u{00A0}", '&nbsp;', htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')))));
        if ($typed === '' || $type !== 'html') {
            return $typed === '' ? '' : $lines($typed);
        }
        $paragraphs = preg_split('/\n[ \t]*\n\s*/', $typed) ?: [$typed];
        if (count($paragraphs) === 1 && trim($stored) !== '' && !str_contains($stored, '<p>')) {
            return $lines($typed); // a text stored without a paragraph stays without one – its spacing would change
        }

        return implode("\n", array_map(fn (string $p): string => '<p>' . $lines($p) . '</p>', $paragraphs));
    }

    /**
     * The editor turns the no-break spaces of a paragraph that was typed into to spaces (browsers add their own while typing);
     * those between the same two words as before come back, also next to bold or a link: v&nbsp;<strong>Praze</strong>.
     */
    private static function keepNoBreaks(string $before, string $after): string
    {
        $nbsp = "\u{00A0}"; // \s matches it too, so a word ends there
        $tags = '((?:</?(?:strong|b|em|i|u|s|sub|sup|mark|a)\b[^>]*>)*)';
        $inTag = '<[^>]*>(*SKIP)(*FAIL)|'; // never inside a tag – an address or a title is not a text
        $after = str_replace('&nbsp;', $nbsp, $after);
        preg_match_all('~' . $inTag . '([^\s<>]+)' . $tags . $nbsp . '(?=' . $tags . '([^\s<>]+))~u', str_replace('&nbsp;', $nbsp, $before), $m, PREG_SET_ORDER);
        foreach ($m as [, $left, , , $right]) {
            $after = preg_replace('~' . $inTag . '(?<![^\s<>])(' . preg_quote($left, '~') . $tags . ') (?=' . $tags . preg_quote($right, '~') . '(?![^\s<>]))~u', '${1}' . $nbsp, $after) ?? $after;
        }

        return str_replace($nbsp, '&nbsp;', $after);
    }

    /** Whether all of the typed text is in the stored value – a too long text or one with < > is cut by the sanitizer. */
    public static function survived(string $kind, string $type, string $typed, string $stored): bool
    {
        $letters = fn (string $text): string => (string) preg_replace('/\s+/u', '', $text);

        return $letters($kind === 'rich' ? self::decode($typed) : $typed) === $letters(in_array($type, ['inline', 'html'], true) ? self::decode($stored) : $stored);
    }

    /** The mark of a value as the form showed it: a field with the same mark was not edited and is never written. */
    public static function mark(string $kind, string $value): string
    {
        return $kind . ':' . substr(md5(trim(self::newLines($value))), 0, 12);
    }

    /**
     * The edited fields: key => [kind, what was typed]. $seen are the marks the form was rendered with.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function edited(mixed $typed, mixed $seen): array
    {
        $edited = [];
        foreach (is_array($typed) && is_array($seen) ? $typed : [] as $key => $value) {
            $mark = $seen[$key] ?? null;
            if (is_string($value) && is_string($mark) && in_array($kind = explode(':', $mark)[0], ['plain', 'rich'], true) && self::mark($kind, $value) !== $mark) {
                $edited[(string) $key] = [$kind, $value];
            }
        }

        return $edited;
    }

    /**
     * The field that holds a text found in an element (Builder\SampleContent), or its first one; null = the element has none in the form.
     *
     * @param list<array{fields: list<array<string, mixed>>}> $sections
     * @param list<string> $taken  fields already named for the same text – the next one that holds it comes first
     */
    public static function fieldOf(array $sections, string $id, string $text, array $taken = []): ?string
    {
        $words = fn (string $value): string => trim((string) preg_replace('/\s+/u', ' ', $value));
        $first = $again = null;
        foreach (array_merge(...array_column($sections, 'fields')) as $f) {
            if (str_starts_with($f['key'], $id . '.') && in_array($f['kind'], ['plain', 'rich'], true)) {
                $first ??= $f['key'];
                if (str_contains($words($f['kind'] === 'rich' ? self::decode($f['value']) : $f['value']), $words($text))) {
                    if (!in_array($f['key'], $taken, true)) {
                        return $f['key'];
                    }
                    $again = $f['key'];
                }
            }
        }

        return $again ?? $first;
    }

    /**
     * The placeholders ([Name]) in the fields of the form, each once in a field – also where SampleContent does not look: buttons,
     * price tables, timelines, the descriptions of photos (screen readers read them out). A picture without a photo is not on the
     * page, so its texts are left out (4.7.0).
     *
     * @param list<array{fields: list<array<string, mixed>>}> $sections
     * @return list<array{key: string, text: string}>
     */
    public static function placeholders(array $sections): array
    {
        $found = [];
        $empty = '';
        foreach (array_merge(...array_column($sections, 'fields')) as $f) {
            if ($f['kind'] === 'photo') {
                $empty = $f['value'] === '' ? explode('.', $f['key'])[0] . '.' : '';
            } elseif ($f['kind'] !== 'locked' && ($empty === '' || !str_starts_with($f['key'], $empty))) {
                foreach (SampleContent::placeholdersIn($f['kind'] === 'rich' ? $f['value'] : htmlspecialchars($f['value'])) as $text) {
                    $found[] = ['key' => $f['key'], 'text' => $text];
                }
            }
        }

        return $found;
    }

    /** The stored value under a key of sections(). */
    public static function stored(array $build, string $key): string
    {
        [$id, $property, $n, $sub] = explode('.', $key) + [1 => '', null, null];
        $content = self::find($build['deti'] ?? [], $id)['obsah'] ?? [];
        $value = $n === null ? $content[$property] ?? '' : $content[$property][(int) $n][$sub] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * One "uprav" operation of Builder\Edits per element for key => new stored value.
     *
     * @param array<string, string> $values
     * @return list<array<string, mixed>>
     */
    public static function operations(array $build, array $values): array
    {
        $operations = [];
        foreach ($values as $key => $value) {
            [$id, $property, $n, $sub] = explode('.', (string) $key) + [1 => '', null, null];
            $operations[$id] ??= ['op' => 'uprav', 'id' => $id, 'obsah' => []];
            if ($n === null) {
                // '' would remove the key and the element would fall back to its sample text; a space is an empty text after sanitizing
                $operations[$id]['obsah'][$property] = $value === '' ? ' ' : $value;
            } else {
                $operations[$id]['obsah'][$property] ??= self::find($build['deti'] ?? [], $id)['obsah'][$property] ?? []; // a list is replaced whole
                $operations[$id]['obsah'][$property][(int) $n][$sub] = $value;
            }
        }

        return array_values($operations);
    }

    /** @return array<string, mixed>|null */
    private static function find(array $elements, string $id): ?array
    {
        foreach ($elements as $p) {
            if (($p['id'] ?? null) === $id || ($p = self::find($p['deti'] ?? [], $id)) !== null) {
                return $p;
            }
        }

        return null;
    }

    private static function newLines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private static function decode(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
