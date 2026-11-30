<?php

declare(strict_types=1);

namespace Kaleta\Builder\Elements;

use Kaleta\Core\Language;
use Kaleta\Builder\Collections;
use Kaleta\Builder\Context;
use Kaleta\Builder\Element;

/**
 * Collection list: the inside of the element is the pattern of one item and repeats for each collection item (references, team, products…).
 * In texts, images and links inside, {{field}} is replaced by the item's value: {{nazev}}, {{url}}, {{datum}}, {{obrazek}} and custom fields.
 */
final class CollectionList extends Element
{
    public const string TYPE = 'kolekce';
    public const string NAME = 'Collection list';
    public const string DESCRIPTION = 'Cards from a collection (testimonials, team, products…) – the inside is the template for one item, {{fields}} fill in automatically.';
    public const string ICON = 'kolekce';
    public const string GROUP = 'Dynamic';
    public const bool CONTAINER = true;
    public const array HTML_TAGS = ['div', 'ul'];

    public static function properties(): array
    {
        return [
            'kolekce' => ['typ' => 'text', 'popisek' => 'Collections', 'vychozi' => '', 'max' => 110, 'volby' => 'kolekce'],
            // 3.7: the list shows the collection's items, or its categories as cards ({{nazev}}, {{url}}, {{popis}}, {{obrazek}}, {{pocet}})
            'zdroj' => ['typ' => 'vyber', 'popisek' => 'Show', 'vychozi' => 'polozky', 'moznosti' => ['polozky' => 'items', 'kategorie' => 'categories']],
            'kategorie' => ['typ' => 'text', 'popisek' => 'Category (its address; * = the category page shown, on an item page the item’s category). Categories: the subcategories of it, empty = the top-level ones', 'vychozi' => '', 'max' => 160,
                'volby' => 'kategorie', 'kratce' => 'Category', 'prazdna' => 'None (all items, or the top-level categories)', 'pevne' => ['*' => 'The category shown (its page, on an item page the item’s category)']],
            'pocet' => ['typ' => 'cislo', 'popisek' => 'Maximum items', 'vychozi' => 12, 'min' => 1, 'max' => 100],
            'razeni' => ['typ' => 'vyber', 'popisek' => 'Řazení', 'vychozi' => 'poradi', 'moznosti' => ['poradi' => 'by order in the administration', 'nazev' => 'by name', 'nejnovejsi' => 'newest first',
                'pole' => 'by field – ascending', 'pole_sestupne' => 'by field – descending']],
            'razeni_pole' => ['typ' => 'text', 'popisek' => 'Field to sort by', 'vychozi' => '', 'max' => 31, 'volby' => 'pole'],
            'filtr_pole' => ['typ' => 'text', 'popisek' => 'Filter by field (optional)', 'vychozi' => '', 'max' => 31, 'volby' => 'pole'],
            'filtr_hodnota' => ['typ' => 'text', 'popisek' => 'Only items where the field has the value (on an item page, {{field}} takes it from the item shown; when that field is empty, the list shows nothing)', 'vychozi' => '', 'max' => 200],
            'bez_aktualni' => ['typ' => 'prepinac', 'popisek' => 'Leave out the item being shown (related content on an item page)', 'vychozi' => false],
            'obdobi' => ['typ' => 'vyber', 'popisek' => 'By date', 'vychozi' => '', 'moznosti' => Collections::PERIODS],
            'obdobi_od' => ['typ' => 'text', 'popisek' => 'Start date field', 'vychozi' => '', 'max' => 31, 'volby' => 'pole', 'typy_poli' => ['datum', 'termin']],
            'obdobi_do' => ['typ' => 'text', 'popisek' => 'End date field (optional)', 'vychozi' => '', 'max' => 31, 'volby' => 'pole', 'typy_poli' => ['datum', 'termin']],
            'filtry' => ['typ' => 'prepinac', 'popisek' => 'Filter buttons for visitors (by the field above, without a field by category)', 'vychozi' => false],
            'strankovani' => ['typ' => 'prepinac', 'popisek' => 'Paginate (by “Maximum items”)', 'vychozi' => false],
            'prazdne' => ['typ' => 'text', 'popisek' => 'Text when the collection has no items', 'vychozi' => '', 'max' => 300],
            // 3.58 (C1): a row's class by a field's value (sold → .prodano); only a class mapped to the exact value, never the value itself
            'trida_pole' => ['typ' => 'text', 'popisek' => 'Class of a row by a field (optional)', 'vychozi' => '', 'max' => 31, 'volby' => 'pole'],
            'tridy_hodnot' => ['typ' => 'radky', 'popisek' => 'Value = class, one per line (at most 20); a row whose field has the value gets the class', 'vychozi' => '', 'max' => 2000],
        ];
    }

    /** 3.58 (C1): the most value = class lines of a list. */
    public const int MAX_CLASS_VALUES = 20;

    /**
     * 3.58 (C1): "value = class" lines as [value => class] and the lines refused (no "=", an empty value, a class that is no
     * user class – reserved ka-, other characters – or past the limit). The value is everything before the last "=", trimmed.
     *
     * @return array{0: array<string, string>, 1: list<string>}
     */
    public static function classMap(string $lines): array
    {
        $map = [];
        $refused = [];
        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $at = strrpos($line, '=');
            $value = $at === false ? '' : trim(substr($line, 0, $at));
            $class = $at === false ? '' : trim(substr($line, $at + 1));
            if ($value === '' || \Kaleta\Builder\Build::userClasses([$class]) === [] || count($map) >= self::MAX_CLASS_VALUES) {
                $refused[] = mb_substr(trim($line), 0, 60);
                continue;
            }
            $map[$value] = $class;
        }

        return [$map, $refused];
    }

    /**
     * 3.58 (C1): the sanitizer's step for the value = class lines – kept in the stored form; a refused line is dropped and reported.
     *
     * @param array<string, mixed> $content
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    public static function cleanClassLines(array $content, string $path, array &$errors): array
    {
        if (($content['tridy_hodnot'] ?? '') === '') {
            return $content;
        }
        [$map, $refused] = self::classMap((string) $content['tridy_hodnot']);
        $content['tridy_hodnot'] = self::classLines($map);
        if ($refused !== []) {
            $errors[$path . '.tridy_hodnot'] = 'Lines "value = class" left out (a class is lower-case letters, digits and hyphens, never "ka-"; at most ' . self::MAX_CLASS_VALUES . ' lines): ' . implode('; ', $refused);
        }

        return $content;
    }

    /** The map as it is stored: one "value = class" line each. @param array<string, string> $map */
    public static function classLines(array $map): string
    {
        return implode("\n", array_map(fn (string $v, string $c): string => $v . ' = ' . $c, array_map('strval', array_keys($map)), $map));
    }

    public static function baseCss(): string
    {
        return '.ka-kolekce-filtry, .ka-kolekce-strany { display: flex; flex-wrap: wrap; gap: var(--ka-mezera-xs); margin: 0 0 var(--ka-mezera-m); padding: 0; list-style: none; }
.ka-kolekce-strany { justify-content: center; margin: var(--ka-mezera-l) 0 0; }
.ka-kolekce-filtry a, .ka-kolekce-strany a { display: block; padding: 0.4em 0.9em; border: 1px solid var(--ka-barva-linka); border-radius: var(--ka-zaobleni-plne); color: inherit; text-decoration: none; }
.ka-kolekce-filtry a:hover, .ka-kolekce-strany a:hover { border-color: var(--ka-barva-primarni); }
.ka-kolekce-filtry a[aria-current], .ka-kolekce-strany a[aria-current] { background: var(--ka-barva-primarni); border-color: var(--ka-barva-primarni); color: var(--ka-barva-na-primarni); }';
    }

    public static function defaultStyle(): array
    {
        return ['zaklad' => ['zobrazeni' => 'grid', 'sloupce' => 'auto:18rem', 'mezera' => 'l']];
    }

    public static function defaultChildren(): array
    {
        // the class karta from the section library (the editor creates it on insert if the site does not have it yet)
        return [['tridy' => ['karta']] + \Kaleta\Builder\Build::fresh('kontejner', [], [
            // h2 (3.11, UX310-13): the item heading follows the page outline under its h1 – an h3 skipped a level; the size stays
            ['znacka' => 'h2', 'styl' => ['zaklad' => ['velikost_pisma' => '1']]] + \Kaleta\Builder\Build::fresh('nadpis', ['text' => '{{nazev}}']),
            \Kaleta\Builder\Build::fresh('tlacitko', ['text' => t('More information'), 'odkaz' => '{{url}}', 'varianta' => 'odkaz']),
        ])];
    }

    /**
     * The inside for each item (called by Build when rendering). $filterTemplate is the filter value as stored, before Build
     * filled the item's values into it (3.56).
     */
    public static function repeat(array $p, Context $k, callable $inner, string $filterTemplate = ''): string
    {
        // $inner(?string $rowClass) renders the template once; the class goes on each of its top-level elements (3.58, C1)
        $o = $p['obsah'];
        $collection = $o['kolekce'] === '' ? null : Collections::bySlug($k->app->db(), (string) $o['kolekce']);
        if ($collection === null) {
            return $k->editor ? '<p>' . e(t('Choose a collection in the Content panel.')) . '</p>' : '';
        }
        $r = $k->app->request;
        $db = $k->app->db();
        // 3.7: the category the list is about – false = an address that is no category of the collection (nothing to list)
        [$categoryId, $current] = self::category((string) ($o['kategorie'] ?? ''), $collection, $k);
        if (($o['zdroj'] ?? 'polozky') === 'kategorie') {
            return self::categoryCards($o, $collection, $categoryId, $k, $inner);
        }
        $categories = $categoryId === null ? null : ($categoryId === false ? [] : \Kaleta\Builder\CollectionCategories::withChildren($db, $categoryId));
        // the visitor's filter and page are in the url under a key by the element id (there can be several lists on a page);
        // the item list of the category page shown pages with ?page=, the page number its canonical address keeps
        $filterParam = 'f-' . $p['id'];
        $pageParam = $current ? 'page' : 's-' . $p['id'];
        $filterField = preg_match(Collections::KEY_PATTERN, (string) $o['filtr_pole']) ? (string) $o['filtr_pole'] : '';
        $filterValues = $filterField !== '' && $o['filtry'] ? Collections::fieldValues($db, (int) $collection['idk'], Language::siteColumn(), $filterField) : [];
        // a field linking to another collection (2.10) stores addresses – the buttons show the names of the linked items
        $linkField = array_values(array_filter($collection['pole'], fn (array $f): bool => $f['klic'] === $filterField && $f['typ'] === 'polozka'))[0] ?? null;
        $labels = $linkField !== null ? array_map(fn (array $l): string => $l[0], Collections::linked($db, (string) ($linkField['kolekce'] ?? ''))) : [];
        $selected = in_array($r->get($filterParam), $filterValues, true) ? $r->get($filterParam) : '';
        // 3.18.2: without a field the buttons are the categories of the collection – the subcategories of the list's category,
        // otherwise the top-level ones – and only those with an item in this language (references by type, products by range)
        if ($filterField === '' && $o['filtry'] && $categoryId !== false) {
            $language = Language::siteColumn();
            $buttons = [];
            foreach (\Kaleta\Builder\CollectionCategories::tree($db, (int) $collection['idk'], $language, true) as $c) {
                $ids = $c['parent_id'] === $categoryId ? \Kaleta\Builder\CollectionCategories::withChildren($db, $c['id']) : [];
                if ($ids !== [] && \Kaleta\Builder\CollectionCategories::countItems($db, $ids, $language) > 0) {
                    $buttons[$c['slug']] = ['name' => $c['name'], 'ids' => $ids];
                }
            }
            $filterValues = array_map('strval', array_keys($buttons));
            $labels = array_map(fn (array $b): string => $b['name'], $buttons);
            $selected = in_array($r->get($filterParam), $filterValues, true) ? $r->get($filterParam) : '';
            if ($selected !== '') {
                $categories = $buttons[$selected]['ids'];
            }
        }
        // related content: the filter value from the displayed item ({{skupina}} on the item page); elsewhere nothing is filtered
        $custom = $k->item;
        $filterValue = (string) $o['filtr_hodnota'];
        if (str_contains($filterValue, '{{')) {
            $filterValue = $custom !== null ? Collections::fill($filterValue, 'text', $custom) : '';
        }
        $filter = $filterField === '' ? null : [$filterField, $selected !== '' ? $selected : $filterValue];
        $pageNumber = $o['strankovani'] ? max(1, $r->getInt($pageParam, 1)) : 1;
        $withoutCurrent = !empty($o['bez_aktualni']) && ($custom['url'][0] ?? '') !== '';
        // by date (2.11): what is upcoming, current or past changes with time, not with an edit – such a page is not cached
        $period = ($o['obdobi'] ?? '') !== '' ? [(string) $o['obdobi'], (string) ($o['obdobi_od'] ?? ''), (string) ($o['obdobi_do'] ?? '')] : null;
        if ($period !== null) {
            $k->withoutCache = true;
        }
        [$items, $total] = self::unfilledFilter($filterTemplate, $filterValue, $filterField, (bool) $o['filtry'], $k) ? [[], 0]
            : Collections::items($db, (int) $collection['idk'], Language::siteColumn(), (int) $o['pocet'] + ($withoutCurrent ? 1 : 0), (string) $o['razeni'], $filter, $pageNumber, (string) $o['razeni_pole'], $period, $categories);
        if ($current && $pageNumber > 1 && $items === []) {
            $k->pastEnd = true; // a page of the category past its last one is a 404, as with the news list
        }
        $k->surroundings[$p['id']] = ['pred' => self::filters($filterValues, $selected, $filterParam, $k, $labels), 'za' => $o['strankovani'] ? self::pagination($total, (int) $o['pocet'], $pageNumber, $pageParam, $selected !== '' ? [$filterParam => $selected] : [], $k) : ''];
        // a document library (2.11) adds {{latest}} – the stable address of the current file – to every card
        $values = array_map(fn (array $item): array => Collections::values($collection, $item, $k->url(...), $db) + \Kaleta\Core\Documents::values($k->app, $collection, $item, false), $items);
        if ($withoutCurrent) {
            $values = array_slice(array_values(array_filter($values, fn (array $h): bool => $h['url'][0] !== $custom['url'][0])), 0, (int) $o['pocet']);
        }
        $sample = false;
        if ($values === []) {
            if (!$k->editor) {
                return $o['prazdne'] !== '' ? '<p>' . e($o['prazdne']) . '</p>' : '';
            }
            $values = [Collections::sample($collection)]; // in the editor a sample with the field labels, so that there is something to design
            $sample = true;
        }
        $rowClasses = $sample ? [] : self::rowClasses($o, $collection, $k);
        [$previousItem, $depth] = [$k->item, $k->inLoop];
        $k->inLoop++;
        $html = '';
        foreach ($values as $h) {
            $k->item = $h;
            // the field's value only picks a class from the map – it never reaches the page itself
            $html .= $inner($rowClasses === [] ? null : ($rowClasses[Collections::fill('{{' . $o['trida_pole'] . '}}', 'text', $h)] ?? null));
        }
        [$k->item, $k->inLoop] = [$previousItem, $depth];

        return $html;
    }

    /**
     * 3.58 (C1): value => class of a list whose rows get a class by a field: only the collection's own field, only classes the
     * site has (the draft look in its preview); every mapped class is on the page's CSS (a row may switch to it after a save).
     *
     * @return array<string, string>
     */
    private static function rowClasses(array $o, array $collection, Context $k): array
    {
        $field = (string) ($o['trida_pole'] ?? '');
        if (!preg_match(Collections::KEY_PATTERN, $field) || !in_array($field, ['nazev', ...array_column((array) $collection['pole'], 'klic')], true)) {
            return [];
        }
        [$map] = self::classMap((string) ($o['tridy_hodnot'] ?? ''));
        if ($map === []) {
            return [];
        }
        $existing = array_column(\Kaleta\Core\Look::classesForCss($k->app->db(), array_values(array_unique($map))), 'nazev');
        $map = array_filter($map, fn (string $c): bool => in_array($c, $existing, true));
        foreach ($map as $class) {
            $k->classes[$class] = true;
        }

        return $map;
    }

    /**
     * 3.56: a list filtered by {{field}} directly in the template of the item shown, whose field is empty (or no field of it),
     * lists nothing – "related items" of an item without a group were the whole collection before. A list with visitor
     * filter buttons, inside a row of another list or a component (inLoop), on a category page or an ordinary page (no
     * itemPage) and a plainly empty filter value are unchanged. Pure.
     */
    public static function unfilledFilter(string $template, string $filled, string $field, bool $buttons, Context $k): bool
    {
        return str_contains($template, '{{') && $filled === '' && $field !== '' && !$buttons && $k->itemPage !== null && $k->inLoop === 0;
    }

    /**
     * The category a list is about (3.7): '' = none; * = the category page shown, on an item page the item's first category
     * (related items), elsewhere none; an address = that category of the collection (in the site's language, else the
     * default one) – hidden too (3.9.2): hidden means the category has no page of its own, while a list the site's builder
     * set to it still lists its items (the old site's listing pages stay, without a second unstyled category page).
     * Returns [id | null (no category) | false (an address that is no category of the collection), whether it is the
     * category page shown].
     *
     * @return array{0: int|false|null, 1: bool}
     */
    private static function category(string $value, array $collection, Context $k): array
    {
        $value = trim($value);
        if ($value === '') {
            return [null, false];
        }
        $idk = (int) $collection['idk'];
        if ($value === '*') {
            if ($k->category !== null && $k->category['idk'] === $idk) {
                return [$k->category['id'], true];
            }
            $item = $k->itemPage !== null && (int) $k->itemPage['kolekce']['idk'] === $idk ? (int) ($k->itemPage['polozka']['idp'] ?? 0) : 0;

            return [$item > 0 ? (\Kaleta\Builder\CollectionCategories::ofItem($k->app->db(), $item, true)[0] ?? null) : null, false];
        }
        $db = $k->app->db();
        $category = \Kaleta\Builder\CollectionCategories::bySlug($db, $idk, $value, Language::siteColumn()) ?? \Kaleta\Builder\CollectionCategories::bySlug($db, $idk, $value, '');

        return [$category !== null ? $category['id'] : false, false];
    }

    /** The categories of a collection as cards: the subcategories of the category, without one the top-level categories. */
    private static function categoryCards(array $o, array $collection, int|false|null $parentId, Context $k, callable $inner): string
    {
        $db = $k->app->db();
        $language = Language::siteColumn();
        $tree = $parentId === false ? [] : \Kaleta\Builder\CollectionCategories::tree($db, (int) $collection['idk'], $language, true);
        $rows = array_slice(array_values(array_filter($tree, fn (array $c): bool => $c['parent_id'] === $parentId)), 0, (int) $o['pocet']);
        $values = array_map(fn (array $c): array => \Kaleta\Builder\CollectionCategories::values($db, $collection, $c, $language, $k->url(...)), $rows);
        if ($values === []) {
            if (!$k->editor) {
                return $o['prazdne'] !== '' ? '<p>' . e($o['prazdne']) . '</p>' : '';
            }
            $values = [\Kaleta\Builder\CollectionCategories::sample()];
        }
        [$previousItem, $depth] = [$k->item, $k->inLoop];
        $k->inLoop++;
        $html = '';
        foreach ($values as $h) {
            $k->item = $h;
            $html .= $inner();
        }
        [$k->item, $k->inLoop] = [$previousItem, $depth];

        return $html;
    }

    /** Filter buttons (links – they work without JavaScript and can be shared). */
    /** @param array<string, string> $labels value => what the button says (names of linked items) */
    private static function filters(array $values, string $selected, string $parameter, Context $k, array $labels = []): string
    {
        if ($values === []) {
            return '';
        }
        $link = fn (string $value, string $text): string => '<li><a href="' . e($k->path . ($value !== '' ? '?' . http_build_query([$parameter => $value]) : '')) . '"'
            . ($value === $selected ? ' aria-current="true"' : '') . '>' . e($text) . '</a></li>';

        return '<ul class="ka-kolekce-filtry" aria-label="' . e(t('Filtr')) . '">' . $link('', t('Vše')) . implode('', array_map(fn (string $h): string => $link($h, $labels[$h] ?? $h), $values)) . '</ul>';
    }

    /** @param array<string, string> $keep other url parameters (the selected filter) */
    private static function pagination(int $total, int $perPage, int $pageNumber, string $parameter, array $keep, Context $k): string
    {
        $pageCount = (int) ceil($total / max(1, $perPage));
        if ($pageCount < 2) {
            return '';
        }
        $html = '';
        for ($i = 1; $i <= $pageCount; $i++) {
            $query = http_build_query($keep + ($i > 1 ? [$parameter => $i] : []));
            $html .= '<li><a href="' . e($k->path . ($query !== '' ? '?' . $query : '')) . '"' . ($i === $pageNumber ? ' aria-current="page"' : '') . '>' . $i . '</a></li>';
        }

        return '<ul class="ka-kolekce-strany" aria-label="' . e(t('List pages')) . '">' . $html . '</ul>';
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        $surroundings = $k->surroundings[$p['id']] ?? ['pred' => '', 'za' => ''];
        unset($k->surroundings[$p['id']]);
        $listing = $children === '' ? '' : '<' . $p['znacka'] . $a . '>' . $children . '</' . $p['znacka'] . '>';

        // filters and pagination are around the grid (not in it, otherwise they would look like another card)
        return $surroundings['pred'] === '' && $surroundings['za'] === '' ? $listing
            : '<div class="ka-kolekce" data-kolekce="' . e((string) $p['id']) . '">' . $surroundings['pred'] . $listing . $surroundings['za'] . '</div>'; // web.js swaps it without a reload (2.10)
    }
}
