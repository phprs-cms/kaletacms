<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\Db;

/**
 * 4.0.7: the News item wrapper (site part "novinka") may place the title, the date, the category and the cover itself: {{title}},
 * {{date}}, {{category}}, {{category_url}}, {{image}} and {{image_caption}}, or the same in Czech. The switch "bez_zahlavi" of
 * the Page content element then leaves the header and the cover out of the news item.
 *
 * The values are not Context::$item: that one is an item of a collection and changes what a form, a button and unknown
 * {{tokens}} do. Only these keys are filled, only in the wrapper itself – not inside its collection lists and components.
 */
final class NewsWrapper
{
    /** The switch of the Page content element (Elements\PageContent). */
    public const string WITHOUT_HEADER = 'bez_zahlavi';

    /** The address of the sample below the news list: a slug no published news item has when it is used (previewPath). */
    public const string SAMPLE_SLUG = 'ukazka';

    /** key => the same key in Czech, as the items of collections have it */
    public const array KEYS = ['title' => 'nazev', 'date' => 'datum', 'category' => 'kategorie', 'category_url' => 'kategorie_url', 'image' => 'obrazek', 'image_caption' => 'obrazek_popisek'];

    /** An image field that holds the cover. */
    private const string COVER = '/^\s*\{\{(?:image|obrazek)\}\}\s*$/D';

    /** @return list<string> every {{key}} of the wrapper, English and Czech */
    public static function keys(): array
    {
        return [...array_keys(self::KEYS), ...array_values(self::KEYS)];
    }

    /**
     * The values of a news item as Front\NewsRepository::bySlug() gives it. "_alt" is no placeholder: it describes the cover
     * where an Image shows it without its own description.
     *
     * @param array<string, mixed> $newsItem
     * @param callable(string): string $url url within the site
     * @return array<string, array{0: string, 1: string}>
     */
    public static function values(array $newsItem, callable $url): array
    {
        $values = [
            'title' => [(string) $newsItem['titulek'], 'text'],
            'date' => [format_date((string) $newsItem['datum']), 'text'],
            'category' => [(string) $newsItem['tema_jm'], 'text'],
            'category_url' => [$url('novinky/kategorie/' . $newsItem['tema_seo']), 'odkaz'],
            'image' => [(string) $newsItem['obrazek'], 'obrazek'],
            'image_caption' => [trim(html_entity_decode(strip_tags(str_replace(' <span', ' · <span', (string) ($newsItem['obrazek_popisek_html'] ?? ''))) /* the caption · Photo: the author */, ENT_QUOTES | ENT_HTML5)), 'text'],
        ];
        foreach (self::KEYS as $key => $czech) {
            $values[$czech] = $values[$key];
        }

        return $values + ['_alt' => [(string) ($newsItem['obrazek_alt'] ?? ''), 'text']];
    }

    /** A news item for the builder canvas and a shared preview of a site that has none yet. @return array<string, mixed> */
    public static function sample(): array
    {
        return ['titulek' => '[' . t('Titulek') . ']', 'datum' => \Kaleta\Core\Clock::now(), 'tema_jm' => '[' . t('Category') . ']', 'tema_seo' => '', 'autor_jm' => null, 'obrazek' => '',
            'uvod' => '<p>' . e(t('The page content goes here (news item, news list, 404 message).')) . '</p>', 'text' => ''];
    }

    /**
     * Where the wrapper is seen: the newest published news item of the language. Without one a draft shows on the sample
     * (Front\Kernel::newsItem), the published wrapper nowhere – its address is the news list.
     */
    public static function previewPath(Db $db, string $language, bool $draft): string
    {
        $seo = $db->value('SELECT seo_link FROM {novinky} WHERE visible = 1 AND smazano IS NULL AND datum <= ? AND jazyk = ? ORDER BY datum DESC LIMIT 1', [\Kaleta\Core\Clock::now(), $language]);

        return 'novinky' . ($seo !== null ? '/' . $seo : ($draft ? '/' . self::SAMPLE_SLUG : ''));
    }

    /** The fields the builder offers in the wrapper, as it does with the fields of a collection. @return list<array{klic: string, popisek: string, typ: string}> */
    public static function builderFields(): array
    {
        $fields = ['title' => ['Title', 'text'], 'date' => ['Date', 'text'], 'category' => ['Category', 'text'], 'category_url' => ['Link to the category', 'odkaz'],
            'image' => ['Cover image', 'obrazek'], 'image_caption' => ['Caption and author of the cover', 'text']];

        return array_map(fn (string $key, array $f): array => ['klic' => $key, 'popisek' => t($f[0]), 'typ' => $f[1]], array_keys($fields), $fields);
    }

    /**
     * Whether the wrapper needs the news item: a {{key}} in the content of an element, a condition "shown only when filled"
     * on one of the keys (never met before 4.0.7), or the switch. Any other wrapper renders as before 4.0.7.
     *
     * @param array<string, mixed> $build
     */
    public static function isUsed(array $build): bool
    {
        foreach (self::elements($build['deti'] ?? []) as $p) {
            if (preg_match('/\{\{(?:' . implode('|', self::keys()) . ')\}\}/', (string) json_encode($p['obsah'] ?? [])) === 1
                || array_intersect((array) ($p['podminky']['vyplneno'] ?? []), self::keys()) !== []) {
                return true;
            }
        }

        return self::withoutHeader($build);
    }

    /** @param array<string, mixed> $build */
    public static function withoutHeader(array $build): bool
    {
        foreach (self::elements($build['deti'] ?? []) as $p) {
            if (($p['typ'] ?? '') === Elements\PageContent::TYPE) {
                return ($p['obsah'][self::WITHOUT_HEADER] ?? false) === true;
            }
        }

        return false;
    }

    /**
     * How many times the page of a news item shows its cover: the item itself, unless the wrapper leaves its header out, and
     * the images of the wrapper (second number: only these).
     *
     * @param array<string, mixed> $build
     * @return array{0: int, 1: int}
     */
    public static function covers(array $build): array
    {
        $images = count(array_filter(iterator_to_array(self::elements($build['deti'] ?? []), false), self::isCover(...)));

        return [$images + (self::withoutHeader($build) ? 0 : 1), $images];
    }

    /**
     * Id of the Image that loads at once: the first one above the Page content that shows the cover, when its loading is
     * left automatic – as the cover of the news item itself does. '' = none.
     *
     * @param array<string, mixed> $build
     */
    public static function leadImage(array $build): string
    {
        foreach (self::elements($build['deti'] ?? []) as $p) {
            if (($p['typ'] ?? '') === Elements\PageContent::TYPE) {
                break;
            }
            if (self::isCover($p)) {
                return in_array($p['obsah']['priorita'] ?? '', ['', false], true) ? (string) ($p['id'] ?? '') : '';
            }
        }

        return '';
    }

    /**
     * The content of one element of the wrapper with the values of the news item.
     *
     * @param array<string, array<string, mixed>> $properties the fields that may be filled
     * @param array<string, mixed> $p
     * @param array<string, array{0: string, 1: string}> $values
     * @return array<string, mixed> the element
     */
    public static function fill(array $properties, array $p, array $values): array
    {
        $content = Build::fillItem($properties, $p['obsah'], $values, true);
        if (self::isCover($p)) {
            $content['src'] = $values['image'][0]; // as the news item prints its cover, also from an address an image field would refuse (http://)
            $content['alt'] = $content['alt'] !== '' ? $content['alt'] : $values['_alt'][0];
        }
        if ($p['typ'] === Elements\Form::TYPE) {
            foreach ($content['pole'] as $i => $field) {
                // a hidden field with a filled {{title}} travels with the form (Elements\Form, Front\Forms), the other hidden fields do not
                $content['pole'][$i]['vyplneno'] = ($field['hodnota'] ?? '') !== ($p['obsah']['pole'][$i]['hodnota'] ?? '');
            }
        }

        return ['obsah' => $content] + $p;
    }

    /** @param array<string, mixed> $p */
    private static function isCover(array $p): bool
    {
        return ($p['typ'] ?? '') === Elements\Image::TYPE && is_string($p['obsah']['src'] ?? null) && preg_match(self::COVER, $p['obsah']['src']) === 1;
    }

    /**
     * The elements of the wrapper in the order of the page. What is inside a collection list belongs to its items.
     *
     * @return \Generator<int, array<string, mixed>, mixed, void>
     */
    public static function elements(mixed $children): \Generator
    {
        foreach (is_array($children) ? $children : [] as $p) {
            if (is_array($p)) {
                yield $p;
                if (($p['typ'] ?? '') !== Elements\CollectionList::TYPE) {
                    yield from self::elements($p['deti'] ?? []);
                }
            }
        }
    }
}
