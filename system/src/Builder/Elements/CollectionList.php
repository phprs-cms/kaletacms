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
            // 4.0.13: up to what a query reads (500, a store list of a producer on one page), 100 before
            'pocet' => ['typ' => 'cislo', 'popisek' => 'Maximum items', 'vychozi' => 12, 'min' => 1, 'max' => Collections::MAX_ITEMS],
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
            // 4.0.13: the items in groups by a field's value (stores by district), each group with a heading and its own grid
            'skupina_pole' => ['typ' => 'text', 'popisek' => 'Group by field (optional)', 'vychozi' => '', 'max' => 31, 'volby' => 'pole', 'typy_poli' => self::GROUP_FIELD_TYPES],
            'skupina_znacka' => ['typ' => 'vyber', 'popisek' => 'Group heading', 'vychozi' => 'h2', 'moznosti' => ['h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'p' => 'Text line']],
            'skupina_stitek' => ['typ' => 'text', 'popisek' => 'Small text above every group heading (optional)', 'vychozi' => '', 'max' => 80],
            'skupina_ostatni' => ['typ' => 'text', 'popisek' => 'Heading of the items without a value (they come last; empty = no heading)', 'vychozi' => '', 'max' => 80],
            'skupina_trida' => ['typ' => 'text', 'popisek' => 'Class of a group (optional)', 'vychozi' => '', 'max' => 100, 'volby' => 'trida'],
            'skupina_trida_nadpisu' => ['typ' => 'text', 'popisek' => 'Class of the group heading (optional)', 'vychozi' => '', 'max' => 100, 'volby' => 'trida'],
            'skupina_trida_stitku' => ['typ' => 'text', 'popisek' => 'Class of the small text (optional)', 'vychozi' => '', 'max' => 100, 'volby' => 'trida'],
        ];
    }

    /** 4.0.13: the field types a list can group by – values short enough to be a heading. */
    public const array GROUP_FIELD_TYPES = ['text', 'volba', 'cislo', 'datum', 'polozka'];

    /** 4.0.13: the content fields holding the classes of a group's parts (up to three class names each). */
    public const array GROUP_CLASS_FIELDS = ['skupina_trida', 'skupina_trida_nadpisu', 'skupina_trida_stitku'];

    /**
     * 4.0.13: the sanitizer's step for the group classes – up to three user classes each, separated by spaces; a refused
     * name (reserved ka-, other characters, a fourth one) is dropped. Build reports what was refused (field => names).
     *
     * @param array<string, mixed> $content
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function cleanGroupClasses(array $content): array
    {
        $refused = [];
        foreach (self::GROUP_CLASS_FIELDS as $key) {
            if (!is_string($content[$key] ?? null) || trim($content[$key]) === '') {
                continue;
            }
            $names = preg_split('/\s+/', trim($content[$key])) ?: [];
            $kept = array_slice(\Kaleta\Builder\Build::userClasses($names), 0, 3);
            $content[$key] = implode(' ', $kept);
            if (array_diff($names, $kept) !== []) {
                $refused[$key] = mb_substr(implode(' ', array_diff($names, $kept)), 0, 80);
            }
        }

        return [$content, $refused];
    }

    /** 4.0.13: the class names of a group class field as written to the page (user classes only, at most three). @return list<string> */
    private static function groupClasses(mixed $value): array
    {
        return is_string($value) ? array_slice(\Kaleta\Builder\Build::userClasses(preg_split('/\s+/', trim($value)) ?: []), 0, 3) : [];
    }

    /**
     * 4.0.13: the user classes an element names in its content rather than in "tridy" – the group classes and the
     * "value = class" map of a Collection list. Whatever tracks class use (rename, "where used", page export, library
     * sections, the draft look's media) adds these. Pure; any other element gives none.
     *
     * @param array<string, mixed> $element a build element
     * @return list<string>
     */
    public static function contentClasses(array $element): array
    {
        $content = $element['obsah'] ?? null;
        if (($element['typ'] ?? '') !== 'kolekce' || !is_array($content)) {
            return [];
        }
        $names = [];
        foreach (self::GROUP_CLASS_FIELDS as $key) {
            array_push($names, ...self::groupClasses($content[$key] ?? ''));
        }
        array_push($names, ...array_values(self::classMap(is_string($content['tridy_hodnot'] ?? null) ? $content['tridy_hodnot'] : '')[0]));

        return array_values(array_unique($names));
    }

    /**
     * 4.0.13: a class renamed in the content of a Collection list – in the group class fields and on the class side of the
     * "value = class" lines; nothing else changes. Pure.
     *
     * @param array<string, mixed> $element a build element
     * @return array<string, mixed>
     */
    public static function renameContentClass(array $element, string $old, string $new): array
    {
        if (($element['typ'] ?? '') !== 'kolekce' || !is_array($element['obsah'] ?? null)) {
            return $element;
        }
        foreach (self::GROUP_CLASS_FIELDS as $key) {
            if (is_string($element['obsah'][$key] ?? null)) {
                $names = preg_split('/\s+/', trim($element['obsah'][$key])) ?: [];
                $element['obsah'][$key] = implode(' ', array_map(fn (string $c): string => $c === $old ? $new : $c, $names));
            }
        }
        if (is_string($element['obsah']['tridy_hodnot'] ?? null)) {
            $lines = preg_split('/\R/', $element['obsah']['tridy_hodnot']) ?: [];
            $element['obsah']['tridy_hodnot'] = implode("\n", array_map(function (string $line) use ($old, $new): string {
                $at = strrpos($line, '=');

                return $at !== false && trim(substr($line, $at + 1)) === $old ? rtrim(substr($line, 0, $at)) . ' = ' . $new : $line;
            }, $lines));
        }

        return $element;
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
        // clamped (4.0.13): an 18-digit page number times the page size is a float, which neither the offset nor array_slice takes
        $pageNumber = $o['strankovani'] ? min(max(1, $r->getInt($pageParam, 1)), 1000000) : 1;
        $k->paged = $k->paged || ($current && $o['strankovani']);
        $except = !empty($o['bez_aktualni']) ? self::shownItem($collection, $k) : 0;
        // by date (2.11): what is upcoming, current or past changes with time, not with an edit – such a page is not cached
        $period = ($o['obdobi'] ?? '') !== '' ? [(string) $o['obdobi'], (string) ($o['obdobi_od'] ?? ''), (string) ($o['obdobi_do'] ?? '')] : null;
        if ($period !== null) {
            $k->withoutCache = true;
        }
        // 4.0.13: groups need a field of the collection whose values can be headings
        $groupField = self::groupField($o, $collection);
        $perPage = (int) $o['pocet'];
        if (self::unfilledFilter($filterTemplate, $filterValue, $filterField, (bool) $o['filtry'], $k)) {
            [$items, $total] = [[], 0];
        } elseif ($groupField !== '') {
            // a grouped list reads the whole filtered set in its sort, puts it in groups, and only then takes "Maximum items"
            // and the page – a group cut by a page boundary shows its heading again on the next page
            [$items] = Collections::items($db, (int) $collection['idk'], Language::siteColumn(), Collections::MAX_ITEMS, (string) $o['razeni'], $filter, 1, (string) $o['razeni_pole'], $period, $categories, $except);
            $items = self::inGroups($items, $groupField);
            $total = count($items);
            $items = array_slice($items, ($pageNumber - 1) * $perPage, $perPage);
        } else {
            [$items, $total] = Collections::items($db, (int) $collection['idk'], Language::siteColumn(), $perPage, (string) $o['razeni'], $filter, $pageNumber, (string) $o['razeni_pole'], $period, $categories, $except);
        }
        if ($current && $pageNumber > 1 && $items === []) {
            $k->pastEnd = true; // a page of the category past its last one is a 404, as with the news list
        }
        $k->surroundings[$p['id']] = ['pred' => self::filters($filterValues, $selected, $filterParam, $k, $labels), 'za' => $o['strankovani'] ? self::pagination($total, (int) $o['pocet'], $pageNumber, $pageParam, $selected !== '' ? [$filterParam => $selected] : [], $k) : ''];
        // the registrations of events once per page and collection, not once per card (4.1.7)
        $idk = (int) $collection['idk'];
        $registrations = count($items) > 1 ? $k->registrations[$idk] ??= \Kaleta\Core\Calendar::registrations($db, $collection) : null;
        // a document library (2.11) adds {{latest}} – the stable address of the current file – to every card
        $values = array_map(fn (array $item): array => Collections::values($collection, $item, $k->url(...), $db, $registrations) + \Kaleta\Core\Documents::values($k->app, $collection, $item, false), $items);
        $sample = false;
        if ($values === []) {
            if (!$k->editor) {
                return $o['prazdne'] !== '' ? '<p>' . e($o['prazdne']) . '</p>' : '';
            }
            $values = [Collections::sample($collection)]; // in the editor a sample with the field labels, so that there is something to design
            $sample = true;
        }
        $rowClasses = $sample ? [] : self::rowClasses($o, $collection, $k);
        $groupType = (string) (array_values(array_filter($collection['pole'], fn (array $f): bool => $f['klic'] === $groupField))[0]['typ'] ?? '');
        [$previousItem, $depth] = [$k->item, $k->inLoop];
        $k->inLoop++;
        $html = '';
        $groups = [];
        foreach ($values as $i => $h) {
            $k->item = $h;
            // the field's value only picks a class from the map – it never reaches the page itself
            $card = $inner($rowClasses === [] ? null : ($rowClasses[Collections::fill('{{' . $o['trida_pole'] . '}}', 'text', $h)] ?? null));
            if ($groupField === '') {
                $html .= $card;
                continue;
            }
            // the editor's sample of an empty collection is one group under the field's label
            $raw = $sample ? (string) ($h[$groupField][0] ?? '') : self::groupKey($items[$i] ?? [], $groupField);
            $groups['g:' . $raw] ??= ['label' => $raw === '' ? (string) $o['skupina_ostatni'] : self::groupLabel($groupType, $raw, (string) ($h[$groupField][0] ?? '')), 'html' => ''];
            $groups['g:' . $raw]['html'] .= $card;
        }
        [$k->item, $k->inLoop] = [$previousItem, $depth];
        if ($groupField !== '') {
            $k->surroundings[$p['id']]['skupiny'] = array_values($groups); // render() writes the groups; the children stay empty

            return '';
        }

        return $html;
    }

    /**
     * 4.0.13: the field a list groups by – a field of the collection of a type in GROUP_FIELD_TYPES; '' = no groups (none
     * chosen, a field the collection lacks or of another type).
     */
    private static function groupField(array $o, array $collection): string
    {
        $key = (string) ($o['skupina_pole'] ?? '');
        foreach (preg_match(Collections::KEY_PATTERN, $key) === 1 ? $collection['pole'] : [] as $f) {
            if ($f['klic'] === $key && in_array($f['typ'], self::GROUP_FIELD_TYPES, true)) {
                return $key;
            }
        }

        return '';
    }

    /** 4.0.13: the value an item is grouped by – as stored, trimmed. */
    private static function groupKey(array $item, string $field): string
    {
        $value = $item['data'][$field] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * 4.0.13: the items in groups – a stable bucket sort: groups in the order their first item comes in the list's own sort,
     * the items without a value last. Pure.
     *
     * @param list<array<string, mixed>> $items rows of Collections::items
     * @return list<array<string, mixed>>
     */
    public static function inGroups(array $items, string $field): array
    {
        $buckets = [];
        foreach ($items as $item) {
            $buckets['g:' . self::groupKey($item, $field)][] = $item; // a string key, so that "2024" stays text
        }
        $empty = $buckets['g:'] ?? [];
        unset($buckets['g:']);

        return array_merge(...array_values($buckets), ...[$empty]);
    }

    /**
     * 4.0.13: a group's heading – what the card shows for the value (the name of a linked item, a translated choice), a
     * number as stored (a year is "2024", not "2 024"), the stored value when the shown one is empty (a hidden linked item). Pure.
     */
    public static function groupLabel(string $type, string $raw, string $shown): string
    {
        return $type === 'cislo' || trim($shown) === '' ? $raw : $shown;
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
     * lists nothing – "related items" of an item without a group were the whole collection before. 4.1.3: the same in a row
     * of another list, on any page – the row is the item. Unchanged: a list with visitor filter buttons, anywhere inside a
     * component (it raises inLoop as a row does, but is in $nesting), directly on a category page or an ordinary page (no
     * itemPage) and a plainly empty filter value. Pure.
     */
    public static function unfilledFilter(string $template, string $filled, string $field, bool $buttons, Context $k): bool
    {
        return str_contains($template, '{{') && $filled === '' && $field !== '' && !$buttons
            && ($k->inLoop > 0 ? $k->nesting === [] : $k->itemPage !== null);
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

    /**
     * The item of the list's collection that is shown here – the one of the item page, or the row of a list around this one
     * (4.1.5) – found by its address; 0 = none, or an item of another collection.
     */
    private static function shownItem(array $collection, Context $k): int
    {
        $url = (string) ($k->item['url'][0] ?? '');
        $slug = (string) preg_replace('#\.html$#', '', basename($url));
        if ($url === '' || !$collection['detail'] || $k->url($collection['seo_link'] . '/' . $slug) !== $url) {
            return 0;
        }

        return (int) $k->app->db()->value('SELECT idp FROM {kolekce_polozky} WHERE idk = ? AND jazyk = ? AND seo_link = ?', [(int) $collection['idk'], Language::siteColumn(), $slug]);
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

    /** 4.0.13: what a page with a grouped list needs (builder layer, zero weight – a class of the site wins). */
    private const string GROUP_CSS = ':where(.ka-skupiny) { display: grid; gap: var(--ka-mezera-l); }
:where(.ka-skupina) { min-width: 0; }
:where(.ka-skupina-nadpis) { margin-block: 0 var(--ka-mezera-s); }
:where(.ka-skupina-stitek) { margin: 0; font-size: var(--ka-krok--1); color: var(--ka-barva-tlumeny); }';

    /**
     * 4.0.13: a grouped list – one wrapper, then per group an optional small text, the heading and the list's own tag with the
     * cards. The class (the style s-<id> and the user's classes) goes on every group's list, so the element's grid stays the
     * grid of the cards; custom attributes, the anchor and the editor's marks once, on the wrapper.
     *
     * @param list<array{label: string, html: string}> $groups
     */
    private static function groups(array $p, string $a, array $groups, Context $k): string
    {
        $o = $p['obsah'];
        // a grouped list has no id in $a (Build: $isRepeated), so its class, when there is one, comes first – anchored, so
        // that ' class="' inside a custom attribute's value (title="a class=") is never taken for it
        $class = preg_match('/^ class="[^"]*"/', $a, $m) === 1 ? $m[0] : '';
        $rest = substr($a, strlen($class));
        $anchor = $k->inLoop === 0 && is_string($p['kotva'] ?? null) && \Kaleta\Builder\Build::isFreeAnchor($p['kotva']) ? ' id="' . e($p['kotva']) . '"' : '';
        $tag = in_array($o['skupina_znacka'] ?? '', ['h2', 'h3', 'h4', 'p'], true) ? (string) $o['skupina_znacka'] : 'h2';
        $box = $tag === 'p' ? 'div' : 'section';
        $classes = [];
        foreach (self::GROUP_CLASS_FIELDS as $key) {
            $classes[$key] = self::groupClasses($o[$key] ?? '');
            foreach ($classes[$key] as $c) {
                $k->classes[$c] = true;
            }
        }
        $with = fn (string $own, string $key): string => ' class="' . e(implode(' ', [$own, ...$classes[$key]])) . '"';
        $kicker = (string) ($o['skupina_stitek'] ?? '');
        $html = '';
        foreach ($groups as $g) {
            $html .= '<' . $box . $with('ka-skupina', 'skupina_trida') . '>'
                . ($g['label'] !== '' && $kicker !== '' ? '<p' . $with('ka-skupina-stitek', 'skupina_trida_stitku') . '>' . e($kicker) . '</p>' : '')
                . ($g['label'] !== '' ? '<' . $tag . $with('ka-skupina-nadpis', 'skupina_trida_nadpisu') . '>' . e($g['label']) . '</' . $tag . '>' : '')
                . '<' . $p['znacka'] . $class . '>' . $g['html'] . '</' . $p['znacka'] . '>'
                . '</' . $box . '>';
        }
        $k->baseCss['kolekce-skupiny'] = self::GROUP_CSS;

        return '<div' . $anchor . ' class="ka-skupiny"' . $rest . '>' . $html . '</div>';
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        $surroundings = $k->surroundings[$p['id']] ?? ['pred' => '', 'za' => ''];
        unset($k->surroundings[$p['id']]);
        $listing = isset($surroundings['skupiny']) ? self::groups($p, $a, $surroundings['skupiny'], $k)
            : ($children === '' ? '' : '<' . $p['znacka'] . $a . '>' . $children . '</' . $p['znacka'] . '>');

        // filters and pagination are around the grid (not in it, otherwise they would look like another card)
        return $surroundings['pred'] === '' && $surroundings['za'] === '' ? $listing
            : '<div class="ka-kolekce" data-kolekce="' . e((string) $p['id']) . '">' . $surroundings['pred'] . $listing . $surroundings['za'] . '</div>'; // web.js swaps it without a reload (2.10)
    }
}
