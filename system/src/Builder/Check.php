<?php

declare(strict_types=1);

namespace Kaleta\Builder;

/**
 * Pre-publish check of a build for Claude (MCP) – the same rules as in the builder (image/stavitel.js, check()):
 * buttons without a link, images without a file or description and, for pages, the heading outline. Text contrast is
 * missing here: it needs the rendered page, and the builder checks it in the browser.
 */
final class Check
{
    public const int MAX = 12;

    /**
     * @param array<string, mixed> $build sanitized build
     * @param bool $headings check the heading outline (a page should have one h1 and not skip levels)
     * @param int $max at most this many findings (the site audit wants them all)
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function builds(array $build, bool $headings, int $max = self::MAX): array
    {
        $findings = [];
        $outline = [];
        $tags = static fn (mixed $x): bool => is_string($x) && str_contains($x, '{{');
        $walk = static function (array $children) use (&$walk, &$findings, &$outline, $tags): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $o = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
                $id = isset($p['id']) ? (string) $p['id'] : null;
                $type = $p['typ'] ?? '';
                if ($type === 'tlacitko' && in_array($o['odkaz'] ?? '', ['', '#'], true)) {
                    $findings[] = ['id' => $id, 'zprava' => t('The button “%s” leads nowhere – add a link.', self::text($o['text'] ?? ''))];
                }
                if ($type === 'obrazek' && ($o['src'] ?? '') === '') {
                    $findings[] = ['id' => $id, 'zprava' => t('No image selected – it will not appear on the site.')];
                } elseif ($type === 'obrazek' && ($o['dekorativni'] ?? false) === true) {
                    // 3.58 (A5): a decorative image needs no description – unless it is a link, which would have no name
                    if (($o['odkaz'] ?? '') !== '') {
                        $findings[] = ['id' => $id, 'zprava' => t('A linked image needs a description – the link has no name otherwise. Turn off Decorative image and describe where it leads.')];
                    }
                } elseif ($type === 'obrazek' && ($o['alt'] ?? '') === '' && !$tags($o['src'])) {
                    $findings[] = ['id' => $id, 'zprava' => t('The image has no description for blind visitors (alt).')];
                }
                // 3.54: a news consent needs an e-mail field – without one a tick subscribes nobody (Front\Forms)
                if ($type === 'formular' && trim(is_string($o['souhlas_novinky'] ?? null) ? $o['souhlas_novinky'] : '') !== ''
                    && !in_array('email', array_column(array_filter(is_array($o['pole'] ?? null) ? $o['pole'] : [], 'is_array'), 'typ'), true)) {
                    $findings[] = ['id' => $id, 'zprava' => t('The form offers news by e-mail but has no e-mail field – nobody can subscribe from it. Add an e-mail field.')];
                }
                // a heading with the p tag (big number, label) does not belong in the outline
                if ($type === 'nadpis' && preg_match('/^h([1-6])$/', (string) ($p['znacka'] ?? 'h2'), $m)) {
                    $outline[] = [$id, (int) $m[1], self::text($o['text'] ?? '')];
                }
                // 4.0.13: a grouped Collection list heads each group – the cards' headings come under it
                if ($type === Elements\CollectionList::TYPE && (string) ($o['skupina_pole'] ?? '') !== '' && ($o['zdroj'] ?? 'polozky') !== 'kategorie'
                    && preg_match('/^h([2-4])$/', (string) ($o['skupina_znacka'] ?? 'h2'), $m)) {
                    $outline[] = [$id, (int) $m[1], t('Group heading')];
                }
                if (is_array($p['deti'] ?? null)) {
                    $walk($p['deti']);
                }
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);
        if ($headings) {
            $h1 = array_values(array_filter($outline, static fn (array $n): bool => $n[1] === 1));
            if ($h1 === []) {
                $findings[] = ['id' => $outline[0][0] ?? null, 'zprava' => t('The page has no main heading (h1) – search engines and screen readers use it to tell what the page is about.')];
            }
            if (count($h1) > 1) {
                $findings[] = ['id' => $h1[1][0], 'zprava' => t('The page has more than one main heading (h1) – keep just one.')];
            }
            foreach ($outline as $i => $n) {
                if ($i > 0 && $n[1] > $outline[$i - 1][1] + 1) {
                    // a heading of the items of a Collection list holds {{tokens}} – named for what it is (3.11, UX310-13)
                    $findings[] = ['id' => $n[0], 'zprava' => str_contains($n[2], '{{') ? t('The item heading of a Collection list skips a level (h%d → h%d).', $outline[$i - 1][1], $n[1])
                        : t('The heading “%s” skips a level (h%d → h%d).', mb_substr($n[2], 0, 40), $outline[$i - 1][1], $n[1])];
                }
            }
        }

        return array_slice($findings, 0, $max);
    }

    /**
     * Forms whose attachment limit the server would not honour (3.47): a form allowing larger files than this server
     * accepts per file, and a form whose file fields together may send more than the server accepts for the whole request.
     * The server's limits are passed in (Core\Files::limit, Core\Files::postLimit; 0 = none), so the result never depends on
     * the php.ini of whoever runs it – builds() stays free of it. Pure.
     *
     * @param array<string, mixed> $build sanitized build
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function formLimits(array $build, int $perFile, int $perPost): array
    {
        $findings = [];
        $walk = static function (array $children) use (&$walk, &$findings, $perFile, $perPost): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $o = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
                $files = ($p['typ'] ?? '') === Elements\Form::TYPE && is_array($o['pole'] ?? null)
                    ? count(array_filter($o['pole'], static fn (mixed $f): bool => is_array($f) && ($f['typ'] ?? '') === 'soubor')) : 0;
                if ($files > 0) {
                    $id = isset($p['id']) ? (string) $p['id'] : null;
                    $own = Elements\Form::ownLimit($o);
                    if ($perFile > 0 && $own > $perFile) {
                        $findings[] = ['id' => $id, 'zprava' => t('The form allows attachments up to %d MB, but this server accepts %s per file – larger files are refused. Lower the limit, or ask the hosting to raise upload_max_filesize and post_max_size.',
                            intdiv($own, 1048576), self::megabytes($perFile))];
                    }
                    $each = Elements\Form::effectiveLimit($o, $perFile);
                    if ($perPost > 0 && $files * $each > $perPost) {
                        $findings[] = ['id' => $id, 'zprava' => t('The form has %d file fields of up to %d MB each, but this server accepts %s for the whole form.',
                            $files, max(1, intdiv($each, 1048576)), self::megabytes($perPost))];
                    }
                }
                if (is_array($p['deti'] ?? null)) {
                    $walk($p['deti']);
                }
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);

        return $findings;
    }

    /**
     * Forms whose notification would not reach the people it names (4.0.1): the parts of the recipients and the hidden copy
     * that are no e-mail address (Front\Forms skips them – {{tokens}} are never filled in there either), and a form with no
     * usable recipient on a site without its e-mail: its enquiries are only stored. Pure.
     *
     * @param array<string, mixed> $build sanitized build
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function formRecipients(array $build, string $siteEmail): array
    {
        $findings = [];
        $walk = static function (array $children) use (&$walk, &$findings, $siteEmail): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                if (($p['typ'] ?? '') === Elements\Form::TYPE) {
                    $o = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
                    $id = isset($p['id']) ? (string) $p['id'] : null;
                    [$visible, $hidden] = array_map(static fn (string $key): string => is_string($o[$key] ?? null) ? $o[$key] : '', ['prijemce', 'skryta_kopie']);
                    $invalid = \Kaleta\Front\Forms::invalidRecipients($visible . ' ' . $hidden);
                    if ($invalid !== []) {
                        $findings[] = ['id' => $id, 'zprava' => t('The form sends no notification to %s – not a valid e-mail address. Correct Notification e-mails or Hidden copy (Bcc).', implode(', ', $invalid))];
                    }
                    if (\Kaleta\Front\Forms::recipients($visible, $hidden, $siteEmail)[0] === []) {
                        $findings[] = ['id' => $id, 'zprava' => t('Nobody gets an e-mail about what the form sends: it has no valid notification e-mail and the site has no e-mail. Fill in Notification e-mails, or the site e-mail in Settings → General.')];
                    }
                }
                if (is_array($p['deti'] ?? null)) {
                    $walk($p['deti']);
                }
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);

        return $findings;
    }

    /**
     * 4.0.7, the wrapper of a news item (NewsWrapper): the page of a news item has its title as the only main heading. Without the header the
     * wrapper has to print it, with the header it must not. Pure.
     *
     * @param array<string, mixed> $build sanitized build
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function newsWrapper(array $build): array
    {
        $title = '\{\{(?:title|nazev)\}\}';
        [$titles, $headings, $component, $contentId] = [[], [], false, null];
        foreach (NewsWrapper::elements($build['deti'] ?? []) as $p) {
            $type = $p['typ'] ?? '';
            $id = isset($p['id']) ? (string) $p['id'] : null;
            $content = implode("\n", array_filter(is_array($p['obsah'] ?? null) ? $p['obsah'] : [], is_string(...)));
            if ($type === Elements\PageContent::TYPE) {
                $contentId ??= $id;
            } elseif ($type === Elements\Component::TYPE) {
                // what the component does with the title is not known here – no false alarm
                $component = $component || preg_match('/' . $title . '/', (string) json_encode($p['obsah'] ?? [])) === 1;
            } elseif ($type === Elements\Heading::TYPE ? ($p['znacka'] ?? '') === 'h1' : preg_match('/<h1\b/i', $content) === 1) {
                $headings[] = $id;
                if (preg_match($type === Elements\Heading::TYPE ? '/' . $title . '/' : '/<h1\b(?:(?!<\/h1).)*' . $title . '/is', $content) === 1) {
                    $titles[] = $id;
                }
            }
        }
        if (!NewsWrapper::withoutHeader($build)) {
            return $titles === [] ? [] : [['id' => $titles[0], 'zprava' => t('The news item prints its title too, so the page has two main headings (h1). Turn on “Without the news item’s own title, date, category, author and cover” in the Page content element.')]];
        }
        if ($titles === [] && !$component) {
            return [['id' => $contentId, 'zprava' => t('The news item is shown without its own title, but no main heading (h1) of the wrapper holds {{title}} – the page has no title. Add a Heading h1 with {{title}}.')]];
        }

        return count($headings) > 1 ? [['id' => $headings[1], 'zprava' => t('The page has more than one main heading (h1) – keep just one.')]] : [];
    }

    /**
     * 4.1.0: a Pre-order element shows nothing on the site until the feature is ready – the feature on, the menu chosen
     * (an administrator does it in Workspace → Pre-orders, never over MCP), a dish with a price and a pickup time. The
     * builder and Claude would otherwise publish a page with an empty spot. One finding for the first such element.
     *
     * @param array<string, mixed> $build sanitized build
     * @param string $language the language column of the page or part ('' = default) – the menu is the one of its language
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function preorders(\Kaleta\Core\App $app, array $build, string $language = ''): array
    {
        $first = null;
        $walk = static function (array $children) use (&$walk, &$first): void {
            foreach ($children as $p) {
                if ($first !== null || !is_array($p)) {
                    return;
                }
                if (($p['typ'] ?? '') === Elements\Preorder::TYPE) {
                    $first = isset($p['id']) ? (string) $p['id'] : '';

                    return;
                }
                $walk(is_array($p['deti'] ?? null) ? $p['deti'] : []);
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);
        if ($first === null) {
            return [];
        }
        $s = $app->settings();
        $message = match (true) {
            !\Kaleta\Core\Preorders::isOn($s) => t('The Pre-order element shows nothing: the Pre-orders feature is switched off (Features).'),
            \Kaleta\Core\Preorders::collection($app) === null => t('The Pre-order element shows nothing until an administrator chooses the menu collection in Pre-orders → Settings.'),
            \Kaleta\Core\Preorders::menu($app, $language) === [] => t('The Pre-order element shows nothing: the menu collection has no visible item with a price in the price field “%s”.', $s->get('preorder_price_field')),
            !$s->bool('preorder_paused') && !in_array(true, array_column(\Kaleta\Core\Preorders::days($app), 'open'), true)
                => t('The Pre-order form offers no pickup time: no day ahead has pickup hours (Opening hours or the pickup hours in Pre-orders → Settings).'),
            default => '',
        };

        return $message === '' ? [] : [['id' => $first === '' ? null : $first, 'zprava' => $message]];
    }

    /**
     * 4.1.2: a Booking element fixed to a service or a person that was switched off or deleted offers no time – the page
     * asks visitors to get in touch instead.
     *
     * @param array<string, mixed> $build sanitized build
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function bookings(\Kaleta\Core\App $app, array $build): array
    {
        if (!\Kaleta\Core\Booking::isOn($app->settings())) {
            return [];
        }
        $findings = [];
        $walk = static function (array $children) use (&$walk, &$findings, $app): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $dead = ($p['typ'] ?? '') === Elements\Booking::TYPE ? Elements\Booking::deadPin($app->db(), is_array($p['obsah'] ?? null) ? $p['obsah'] : []) : null;
                if ($dead !== null) {
                    $findings[] = ['id' => isset($p['id']) ? (string) $p['id'] : null, 'zprava' => $dead === 'service'
                        ? t('The Booking element is fixed to a service that is switched off or deleted, so visitors cannot book. Choose another one, or switch it on again.')
                        : t('The Booking element is fixed to a person who is switched off or deleted, so visitors cannot book. Choose another one, or switch them on again.')];
                }
                $walk(is_array($p['deti'] ?? null) ? $p['deti'] : []);
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);

        return $findings;
    }

    /** A server limit for people: "2 MB" for whole megabytes, otherwise as Core\Files::size writes it. */
    private static function megabytes(int $bytes): string
    {
        return $bytes % 1048576 === 0 ? intdiv($bytes, 1048576) . ' MB' : \Kaleta\Core\Files::size($bytes);
    }

    /**
     * Collection lists and item templates (3.9.2): a list of a missing collection or category shows only its empty text, and
     * {{key}} that the collection does not have stays empty on the site – both look fine in the draft JSON and break the page.
     * 3.56 (D2): a list filter {{key}} nothing fills (ListFilters::unfillable), a filter field the listed collection does not
     * have, and the condition "filled" on a key the place has no – the element never shows.
     *
     * @param array<string, mixed> $build sanitized build
     * @param ?array<string, mixed> $collection the collection whose item template this is (null = a page, a part…)
     * @param ?list<string> $placeKeys without a collection: the keys of the place's item – a category template's (the
     *     category's), a component's (its properties); null = no item here (a page, a site part, a pop-up)
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function collections(\Kaleta\Core\Db $db, array $build, ?array $collection, int $max = self::MAX, ?array $placeKeys = null): array
    {
        $findings = [];
        $known = $collection !== null ? self::collectionKeys($db, $collection) : $placeKeys;
        foreach (ListFilters::unfillable($build, $known) as $u) {
            $findings[] = ['id' => $u['id'], 'zprava' => match (true) {
                $u['why'] === ListFilters::NO_ITEM => t('The filter {{%s}} has nothing to read here – the list shows every item. Use it in an item template or inside another list.', $u['key']),
                $collection !== null => t('{{%s}} in the list’s filter is not a field of “%s” – the list will stay empty on item pages.', $u['key'], (string) $collection['nazev']),
                default => t('{{%s}} in the list’s filter has no value here – the list shows every item.', $u['key']),
            }];
        }
        $walk = static function (array $children, ?array $collection, ?array $known) use (&$walk, &$findings, $db): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $o = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
                $id = isset($p['id']) ? (string) $p['id'] : null;
                // 3.56 (A1): "show only when filled" reads the item of the place – met by none of its keys, the element never shows
                $filled = $p['podminky']['vyplneno'] ?? null;
                if (is_array($filled) && $filled !== [] && ($known === null || array_intersect($filled, $known) === [])) {
                    $findings[] = ['id' => $id, 'zprava' => t('The element shows only when “%s” is filled, but this place has no such field – it will never show.', implode('”, “', array_map('strval', $filled)))];
                }
                $inner = [$collection, $known];
                if (($p['typ'] ?? '') === Elements\CollectionList::TYPE && (string) ($o['kolekce'] ?? '') === '') {
                    // 4.0.13: e.g. the Store map section inserted before the site had a Branches collection – the list stays empty on the site
                    $findings[] = ['id' => $id, 'zprava' => t('The Collection list has no collection chosen – it shows nothing on the site.')];
                } elseif (($p['typ'] ?? '') === Elements\CollectionList::TYPE) {
                    $list = Collections::bySlug($db, (string) $o['kolekce']);
                    if ($list === null) {
                        $findings[] = ['id' => $id, 'zprava' => t('The collection list shows the collection “%s”, which does not exist.', (string) $o['kolekce'])];
                        continue;
                    }
                    $category = trim((string) ($o['kategorie'] ?? ''));
                    if ($category !== '' && $category !== '*') {
                        $row = CollectionCategories::bySlug($db, (int) $list['idk'], $category, '');
                        if ($row === null) {
                            $findings[] = ['id' => $id, 'zprava' => t('The collection list shows the category “%s”, which the collection does not have – it will stay empty.', $category)];
                        }
                    }
                    $byCategory = ($o['zdroj'] ?? 'polozky') === 'kategorie';
                    // 3.56 (A3): Collections::items filters by a field of the item data, the name or the address – any other key matches nothing
                    $field = (string) ($o['filtr_pole'] ?? '');
                    if (!$byCategory && preg_match(Collections::KEY_PATTERN, $field) === 1 && (string) ($o['filtr_hodnota'] ?? '') !== ''
                        && !in_array($field, [...array_column($list['pole'], 'klic'), ...array_keys(Collections::FILTER_COLUMNS)], true)) {
                        $findings[] = ['id' => $id, 'zprava' => t('The list filters by “%s”, which the collection “%s” does not have – it will stay empty.', $field, (string) $list['nazev'])];
                    }
                    // 4.0.13: a group field the collection lacks, or of a type that is no heading – the list shows no groups
                    $group = (string) ($o['skupina_pole'] ?? '');
                    if (!$byCategory && $group !== '' && !in_array($group, array_column(array_filter($list['pole'], static fn (array $f): bool => in_array($f['typ'], Elements\CollectionList::GROUP_FIELD_TYPES, true)), 'klic'), true)) {
                        $findings[] = ['id' => $id, 'zprava' => t('The list groups by “%s”, which the collection “%s” does not have as a short text, choice, number, date or item link – it shows the items without groups.', $group, (string) $list['nazev'])];
                    } elseif (!$byCategory && $group !== '' && (int) $db->value('SELECT MAX(n) FROM (SELECT COUNT(*) AS n FROM {kolekce_polozky} WHERE idk = ? AND zobrazit = 1 AND smazano IS NULL GROUP BY jazyk) AS c', [(int) $list['idk']]) > Collections::MAX_ITEMS) {
                        // a grouped list groups the first MAX_ITEMS items of its order – the rest never reach a group or a page;
                        // a page shows one language version, so the items are counted per language (300 cs + 300 en is no finding)
                        $findings[] = ['id' => $id, 'zprava' => t('The collection “%s” has more than %d items – a list in groups shows only the first %d in its order. Filter the list or split it.', (string) $list['nazev'], Collections::MAX_ITEMS, Collections::MAX_ITEMS)];
                    }
                    $inner = $byCategory ? [null, array_keys(CollectionCategories::sample())] : [$list, self::collectionKeys($db, $list)];
                } elseif (($p['typ'] ?? '') === Elements\StoreLocator::TYPE) {
                    $finding = self::storeLocator($db, $o);
                    if ($finding !== null) {
                        $findings[] = ['id' => $id, 'zprava' => $finding];
                    }
                } elseif ($collection !== null) {
                    preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/', (string) json_encode($o, JSON_UNESCAPED_UNICODE), $m);
                    foreach (array_unique($m[1]) as $key) {
                        if (!in_array($key, $known ?? [], true)) {
                            $findings[] = ['id' => $id, 'zprava' => t('{{%s}} is not a field of the collection “%s” – it will stay empty on the site.', $key, (string) $collection['nazev'])];
                        }
                    }
                }
                if (is_array($p['deti'] ?? null) && ($p['typ'] ?? '') !== Elements\Component::TYPE) {
                    $walk($p['deti'], ...$inner);
                }
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : [], $collection, $known);

        return array_slice($findings, 0, $max);
    }

    /**
     * 4.0.13: a Store locator with nothing to show on the site – no collection (none chosen and no Branches collection, or a
     * deleted one), or visible branches of which none has a location, while the map or "Nearest to me" is on (they stay
     * hidden then). A collection without visible items is not reported – a new site fills it later.
     *
     * @param array<string, mixed> $o the element's content
     */
    private static function storeLocator(\Kaleta\Core\Db $db, array $o): ?string
    {
        $slug = (string) ($o['kolekce'] ?? '');
        $collection = $slug !== '' ? Collections::bySlug($db, $slug) : Elements\StoreLocator::defaultCollection($db);
        if ($collection === null) {
            return t('The store locator has no collection to show – create a Branches collection or choose one.');
        }
        if (($o['mapa'] ?? true) === false && ($o['nejblizsi'] ?? true) === false) {
            return null;
        }
        // the location field as the element picks it: the one chosen, else the collection's first location field
        $locations = array_column(array_filter($collection['pole'], static fn (array $f): bool => $f['typ'] === 'poloha'), 'klic');
        $key = in_array($o['pole_poloha'] ?? 'location', $locations, true) ? (string) ($o['pole_poloha'] ?? 'location') : ($locations[0] ?? null);
        if ($key === null) { // no location field at all: nothing to decode, only whether a branch is shown
            return (int) $db->value('SELECT COUNT(*) FROM {kolekce_polozky} WHERE idk = ? AND zobrazit = 1 AND smazano IS NULL', [(int) $collection['idk']]) > 0
                ? t('No branch has a location yet – the map and “Nearest to me” stay hidden until one does.') : null;
        }
        $visible = 0;
        foreach ($db->all('SELECT data FROM {kolekce_polozky} WHERE idk = ? AND zobrazit = 1 AND smazano IS NULL', [(int) $collection['idk']]) as $row) {
            $data = json_decode((string) $row['data'], true);
            if (is_array($data) && is_string($data[$key] ?? null) && !in_array(Collections::cleanLocation($data[$key]), [null, ''], true)) {
                return null;
            }
            $visible++;
        }

        return $visible > 0 ? t('No branch has a location yet – the map and “Nearest to me” stay hidden until one does.') : null;
    }

    /**
     * The {{keys}} an item of the collection has (3.56: public for ListFilters): its fields, the keys derived from them
     * ({{file_name}}, {{date_iso}}…, from the values of an empty item), those of a preset (an event's place, a product's
     * price, from a real item when there is any) and a document library's file links.
     *
     * @param array<string, mixed> $collection
     * @return list<string>
     */
    public static function collectionKeys(\Kaleta\Core\Db $db, array $collection): array
    {
        $empty = ['idp' => 0, 'nazev' => '', 'seo_link' => '', 'datum' => date('Y-m-d H:i:s'), 'obrazek' => '', 'data' => []];
        $item = $db->one('SELECT * FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL ORDER BY zobrazit DESC, idp LIMIT 1', [(int) $collection['idk']]);
        if (is_array($item)) {
            $item['data'] = json_decode((string) ($item['data'] ?? ''), true) ?: [];
        }
        $values = Collections::sample($collection) + Collections::values($collection, $empty, static fn (string $p): string => $p, $db)
            + (is_array($item) ? Collections::values($collection, $item, static fn (string $p): string => $p, $db) : []);

        return array_map('strval', [...array_keys($values), 'latest', 'versions']); // + a document library's file links (Core\Documents::values)
    }

    /** 4.1.3: a label is this short; what is longer is a text of its own that happens to hold a field. */
    private const int LABEL_LENGTH = 60;

    /**
     * 4.1.3: a heading or a text such as "Phone: {{phone}}" prints its label alone for an item with the field empty – nothing
     * hides it, guessing what is a label would hide real sentences. One finding per element with the number of items and the
     * exact fix, the condition "filled". An item counts when it is visible, every {{field}} of the element is empty and no
     * such condition of the element or a parent already hides it. Judged only in an item template and in the rows of a
     * Collection list; a {{key}} the items do not have is collections()' finding. Each collection is read once, its first
     * MAX_ITEMS visible items (a save must not wait for thousands).
     *
     * @param array<string, mixed> $build sanitized build
     * @param ?array<string, mixed> $collection the collection whose item template this is (null = a page, a part…)
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function emptyLabels(\Kaleta\Core\Db $db, array $build, ?array $collection): array
    {
        $findings = [];
        $read = [];
        $items = static function (array $collection) use ($db, &$read): array {
            // of each value only its start is kept: what counts is whether there is any
            return $read[(int) $collection['idk']] ??= array_map(static function (array $item) use ($collection, $db): array {
                $item['data'] = json_decode((string) $item['data'], true) ?: [];
                unset($item['idp']); // without it Calendar::values() does not count the registrations, a query per event on every save
                $values = Collections::values($collection, $item, static fn (string $path): string => $path, $db);
                if (isset($values['event_status']) && Collections::anyFilled(['places_left'], $values)) {
                    $values['event_status'] = ['?', 'text']; // whether the event is full is not known here, so nothing is said about it
                }

                return array_combine(array_keys($values), array_map(static fn (string $key): array => [Collections::anyFilled([$key], $values) ? '1' : '', 'text'], array_map(strval(...), array_keys($values))));
            }, $db->all('SELECT * FROM {kolekce_polozky} WHERE idk = ? AND zobrazit = 1 AND smazano IS NULL ORDER BY idp LIMIT ' . Collections::MAX_ITEMS, [(int) $collection['idk']]));
        };
        // $conditions: the "filled" conditions between the item and the element, each a list of keys
        $walk = static function (array $children, ?array $collection, array $conditions) use (&$walk, &$findings, $items, $db): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $o = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
                $type = $p['typ'] ?? '';
                $own = is_array($p['podminky']['vyplneno'] ?? null) ? [...$conditions, $p['podminky']['vyplneno']] : $conditions;
                $html = (string) match ($type) {
                    Elements\Heading::TYPE => $o['text'] ?? '',
                    Elements\Text::TYPE => $o['html'] ?? '',
                    default => '',
                };
                $label = self::text(preg_replace(Collections::PLACEHOLDER_PATTERN, ' ', $html));
                if ($collection !== null && preg_match('/[\p{L}\p{N}]/u', $label) === 1 && !str_contains($label, '{{') && mb_strlen($label) <= self::LABEL_LENGTH
                    && preg_match_all(Collections::PLACEHOLDER_PATTERN, $html, $m) > 0) {
                    $keys = array_values(array_unique($m[1]));
                    $count = count(array_filter($items($collection), static fn (array $values): bool => array_diff($keys, array_keys($values)) === [] && !Collections::anyFilled($keys, $values)
                        && array_filter($own, static fn (array $filled): bool => !Collections::anyFilled($filled, $values)) === []));
                    if ($count > 0) {
                        $findings[] = ['id' => isset($p['id']) ? (string) $p['id'] : null, 'zprava' => t('The text “%s” prints its label even where the field is empty (visible items: %d). Set its display condition “Show only when filled” (conditions.filled) to: %s.',
                            $label, $count, implode(', ', array_slice($keys, 0, 5)))];
                    }
                }
                if ($type === Elements\CollectionList::TYPE) {
                    // a row is an item of its own: the conditions around the list are about the item outside
                    $list = ($o['zdroj'] ?? 'polozky') !== 'kategorie' && (string) ($o['kolekce'] ?? '') !== '' ? Collections::bySlug($db, (string) $o['kolekce']) : null;
                    $walk(is_array($p['deti'] ?? null) ? $p['deti'] : [], $list, []);
                } elseif ($type !== Elements\Component::TYPE) {
                    $walk(is_array($p['deti'] ?? null) ? $p['deti'] : [], $collection, $own);
                }
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : [], $collection, []);

        return $findings;
    }

    /**
     * 4.1.3: an anchor on an element of a component. A component can be on a page several times, so its elements are written
     * without an id (Build::renderElement) and a menu link to the anchor leads nowhere. Forms, bookings and pre-orders write
     * theirs (the page returns to it after sending). Pure.
     *
     * @param array<string, mixed> $build sanitized build of a component
     * @return list<array{id: ?string, zprava: string}>
     */
    public static function componentAnchors(array $build): array
    {
        $findings = [];
        $walk = static function (array $children) use (&$walk, &$findings): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                if (is_string($p['kotva'] ?? null) && $p['kotva'] !== '' && !in_array($p['typ'] ?? '', [Elements\Form::TYPE, Elements\Booking::TYPE, Elements\Preorder::TYPE], true)) {
                    $findings[] = ['id' => isset($p['id']) ? (string) $p['id'] : null, 'zprava' => t('The anchor “%s” inside a component is not written to the page, so a link to it leads nowhere. Set it on the Component element of the page.', $p['kotva'])];
                }
                $walk(is_array($p['deti'] ?? null) ? $p['deti'] : []);
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);

        return $findings;
    }

    private static function text(mixed $html): string
    {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5));
    }
}
