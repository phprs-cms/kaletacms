<?php

declare(strict_types=1);

namespace Kaleta\Mcp\Handlers;

use Kaleta\Core\Language;
use Kaleta\Core\Notices;
use Kaleta\Builder\Collections;
use Kaleta\Builder\CollectionCategories;
use Kaleta\Mcp\Schema;

/**
 * MCP tools: collections (one method per tool, see Mcp\Catalog). Part of Mcp\Tools.
 *
 * @phpstan-ignore trait.unused
 */
trait CollectionTools
{
    /**
     * The MCP definitions of the tools in this trait (3.49 P0): stored name => [description, input schema]. Tools::definitions()
     * lists them in the order of Tools::ORDER; the English names and texts are in Translator, the annotations in Catalog.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function collectionToolsDefinitions(): array
    {
        return [
            'seznam_kolekci' => ['Kolekce webu (reference, tým, produkty…) s poli a počty položek. Na web je dostane prvek „kolekce“ (Výpis kolekce) ve stavbě; uvnitř se {{klic}} nahradí hodnotou položky ({{nazev}}, {{url}} = detail, {{datum}}, {{obrazek}} = obrázek stránky položky, jinak její první obrázkové pole, a vlastní pole).', Schema::object([])],
            'vytvor_kolekci' => ['Založí kolekci (správce). Pole: seznam {popisek, typ}; typ = ' . implode(' | ', array_keys(Collections::FIELD_TYPES)) . '. Klíč pole vznikne z popisku.',
                Schema::object(['nazev' => Schema::text('Název, např. Reference'), 'adresa' => Schema::text('Adresa kolekce v URL (nepovinné, jinak z názvu), např. guide'),
                    'pole' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"popisek":"Citát","typ":"radky"},{"popisek":"Logo","typ":"obrazek"}]'],
                    'detail' => ['type' => 'boolean', 'description' => 'true = každá položka má vlastní stránku /<kolekce>/<položka>'],
                    'admin_menu' => ['type' => 'boolean', 'description' => 'Vlastní položka v levém menu administrace – přímý odkaz na položky kolekce (3.18.3; výchozí true)'],
                    'icon' => Schema::text('Ikona v menu administrace a v seznamu kolekcí (3.19; nepovinné): klíč vestavěné sady ikon (Builder\\Icons), prázdná = ikona seznamu'), 'schema_org' => ['type' => 'object', 'description' => 'Structured data of item pages (1.9): {"type":"Service|Person|Product|Event|FAQPage|LocalBusiness","fields":{"price":"price_field_key",…},"currency":"EUR"}; properties per type in builder_schema collection_schema; {} or {"type":""} = none']], ['nazev'])],
            'uprav_kolekci' => ['Změní název, adresu, stránky položek nebo pole kolekce (správce). Pole = celý nový seznam; u stávajících pošli i "klic" (hodnoty položek zůstanou), pole bez klíče je nové, vynechané pole zmizí z formuláře.',
                Schema::object(['kolekce' => Schema::text('současná adresa (seo_link) kolekce'), 'nazev' => Schema::text('nový název (nepovinné)'), 'adresa' => Schema::text('nová adresa v URL (nepovinné)'),
                    'detail' => ['type' => 'boolean', 'description' => 'stránky položek zapnuté / vypnuté (nepovinné)'],
                    'admin_menu' => ['type' => 'boolean', 'description' => 'vlastní položka v levém menu administrace zapnutá / vypnutá (3.18.3; nepovinné)'],
                    'icon' => Schema::text('ikona v menu administrace (3.19; nepovinné); prázdná = ikona seznamu'),
                    'pole' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"klic":"citat","popisek":"Citát","typ":"radky"},{"popisek":"Nové pole","typ":"text"}] (nepovinné)'], 'schema_org' => ['type' => 'object', 'description' => 'Structured data of item pages (1.9): {"type":"Service|Person|Product|Event|FAQPage|LocalBusiness","fields":{"price":"price_field_key",…},"currency":"EUR"}; properties per type in builder_schema collection_schema; {} or {"type":""} = none']], ['kolekce'])],
            'seznam_polozek_kolekce' => ['Položky kolekce včetně hodnot polí, po 50 na stránku (celkem vrací počet). Filtr: hledaný text v názvu a hodnotách, pole=hodnota, jazyk, jen zobrazené. In a document library (preset documents) every item also carries downloads {last_30_days, total} and latest_url – the stable address of its current file.', Schema::object([
                'kolekce' => Schema::text('adresa (seo_link) kolekce'), 'hledat' => Schema::text('text v názvu nebo hodnotách polí (nepovinné)'),
                'pole' => Schema::text('klíč pole pro přesnou shodu (nepovinné)'), 'hodnota' => Schema::text('hodnota pole pro přesnou shodu'),
                'jazyk' => Schema::text('jazyková verze (prázdné = výchozí; nepovinné)'), 'jen_zobrazene' => ['type' => 'boolean', 'description' => 'jen položky zobrazené na webu'],
                'strana' => Schema::number('stránka od 1'), 'kategorie' => Schema::text('only items in the category with this slug, its subcategories included (optional)'),
            ], ['kolekce'])],
            'uloz_polozku_kolekce' => ['Přidá položku do kolekce, nebo změní existující (s id). Bez "zobrazit": true zůstane skrytá.',
                Schema::object(['kolekce' => Schema::text('adresa (seo_link) kolekce'), 'id' => Schema::number('ID položky – jen při úpravě'), 'nazev' => Schema::text('Název položky (u nové povinný, při úpravě jen když se mění)'),
                    'adresa' => Schema::text('Adresa položky v URL (nepovinné, jinak z názvu), např. install'), 'jazyk' => Schema::text('jazyková verze položky u vícejazyčného webu (prázdné = výchozí); překlad má stejnou adresu jako originál – přepínač jazyků a hreflang je propojí'),
                    'data' => ['type' => 'object', 'description' => 'Hodnoty polí podle klíčů ze seznam_kolekci, např. {"citat":"…","logo":"media/…"}'],
                    'poradi' => Schema::number('Pořadí, menší = dřív'), 'zobrazit' => ['type' => 'boolean', 'description' => 'true = položka je na webu (jen na pokyn uživatele)'],
                    'seo_titulek' => Schema::text('Title for search engines (optional, otherwise the name)'), 'popis' => Schema::text('Description for search engines, up to 160 characters (optional, otherwise from the first longer text field)'),
                    'obrazek' => Schema::text('Image for sharing on social networks (path from Media; optional, otherwise the first image field)'),
                    'noindex' => ['type' => 'boolean', 'description' => 'true = keep the item page out of search engines, the sitemap, llms.txt and site search'], 'canonical_url' => Schema::text('Canonical URL: https://… or /path on the site; empty = this page'),
                    'zverejnit_od' => Schema::text('Scheduled publishing of a hidden item YYYY-MM-DD HH:MM (only when the user explicitly asks; empty = cancel)'),
                    'valid_until' => Schema::text('True until YYYY-MM-DD: after this day it hides itself; empty string = always (optional)'), 'review_by' => Schema::text('Review by YYYY-MM-DD: on this day the site audit and the event content.review ask the user to check it; empty string = none (optional)'),
                    'kategorie' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Category slugs of the collection (list_collection_categories) – the whole new list; [] = none; leave it out to keep them']], ['kolekce'])],
            'delete_collection_item' => ['Moves a collection item to the trash (only when the user explicitly asks). It disappears from the site and can be restored for 30 days.',
                Schema::object(['collection' => Schema::text('collection slug'), 'id' => Schema::number('item ID')], ['collection', 'id'])],
            'delete_collection' => ['Deletes a whole collection with all its items and its item template, for good (administrators; only when the user explicitly asks for this collection). Lists and pages that show it become empty.',
                Schema::object(['collection' => Schema::text('collection slug')], ['collection'])],
            'save_collection_items' => ['Saves many collection items at once (3.7, editors and administrators) – the products, references or people of a site being moved. Up to ' . \Kaleta\Builder\ItemBatch::MAX_ITEMS . ' items per call; send more in further calls. '
                . 'Each item is {"name":"…","slug":"…","values":{"field key":"value"},"language":"en","visible":false} with the optional id, order, seo_title, description, share_image, noindex, media and categories (slugs; [] removes all). An item with id changes that item; with a slug it changes the item with that slug in its language, or creates it; without either a new item is created. '
                . 'The rules are those of save_collection_item: values by the field keys of list_collections (fields left out keep their value), a new item stays hidden unless visible is true (only when the user asks), and a drafts-only connection creates hidden items and changes hidden ones only. '
                . 'media fills image and file fields from https addresses: {"photo":"https://old-site.example/img/a.jpg"} – the file is downloaded into Media (images JPEG, PNG, GIF or WebP; never SVG), at most ' . \Kaleta\Builder\ItemBatch::MAX_DOWNLOADS . ' downloads per call (the rest is reported as media_deferred – send those items again), and a file downloaded before is reused; only a full connection downloads. '
                . 'Every item is checked and saved on its own: the result says per item (index in your list) added, changed, unchanged or refused with the reason, and lists invalid_fields, unknown_keys (keys in values that are no field), unknown_item_keys (keys of the item this tool does not know – they are ignored) and media_failed. dry_run: true only checks and saves nothing – use it first to show the user what would change.',
                Schema::object(['collection' => Schema::text('collection slug'), 'items' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"name":"Oak table","slug":"oak-table","values":{"price":"1200"},"media":{"photo":"https://old.example/oak.jpg"}},{"id":12,"values":{"price":"990"}}]'],
                    'dry_run' => ['type' => 'boolean', 'description' => 'true = only check the items and say what would happen, save nothing']], ['collection', 'items'])],
            'list_item_versions' => ['Earlier versions of a collection item (the last 20 saves: name, address, field values and SEO fields). restore_item_version brings one back.',
                Schema::object(['collection' => Schema::text('collection slug'), 'id' => Schema::number('item ID')], ['collection', 'id'])],
            'restore_item_version' => ['Brings an earlier version of a collection item back (the current one goes to the history first). Only when the user asks.',
                Schema::object(['collection' => Schema::text('collection slug'), 'id' => Schema::number('item ID'), 'version' => Schema::number('version ID from list_item_versions')], ['collection', 'id', 'version'])],
            'get_email_signature' => ['E-mail signature of a person from a people collection: HTML with inline styles in the brand look – photo, name, role, phone, e-mail, company, website and logo – and a plain-text version, always current from the record; the on-leave and about fields never get in. '
                . 'Give the user the HTML to paste into Gmail, Outlook or Apple Mail; the admin has a Copy button at the person\'s item. Hidden people only with the Collections section. '
                . 'Without collection, the connected user\'s own current signature – the one replies from the site carry: from their Team record (source team), otherwise the site\'s fallback signature from their account and the company details (source fallback).',
                Schema::object(['collection' => Schema::text('collection slug; leave out for your own signature'), 'id' => Schema::number('item ID (from list_collection_items)'), 'slug' => Schema::text('item address instead of the ID')], [])],
            'list_collection_presets' => ['Ready-made collections (read-only, 2.11): a team, events, jobs, documents, branches… – each with its fields, item pages, structured data and how to use it on the site. create_collection with preset creates one.',
                Schema::object([])],
            'list_notice_log' => ['Audit trail of an official notice board (read-only, administrators, 2.11): every creation and change of a notice – field keys with the old and new value, who (user, Claude or system) and when – and the days the board posted and took down each notice. Append-only: nothing in it can be edited or deleted. Notices are never deleted (delete_collection_item refuses them) and cannot be hidden once posted – change the takedown date instead.',
                Schema::object(['collection' => Schema::text('collection slug of the notice board (preset notices)'), 'id' => Schema::number('only one notice (item ID from list_collection_items)')], ['collection'])],
            // collection categories (3.7, Builder\CollectionCategories)
            'list_collection_categories' => ['Categories of a collection (3.7): two levels – categories and their subcategories – each with its own page /<collection>/<category>[/<subcategory>], drawn by the collection\'s category template (the *_build tools with collection and category_template). With the name, slug, description, image, order, visibility, SEO texts, the number of items and the languages it has texts in.',
                Schema::object(['collection' => Schema::text('collection slug'), 'language' => Schema::text('language version of the texts (empty = default)')], ['collection'])],
            'save_collection_category' => ['Creates or changes a category of a collection (3.7; people with the Collections section). The texts (name, slug, description, SEO) belong to one language – a translation is the same id with another language; the parent, image, order and visibility are shared. A slug never equals an item slug of the collection (refused). Without "visible": true a new category stays hidden. A drafts-only connection creates hidden categories and changes hidden ones only. Assign items with save_collection_item categories.',
                Schema::object(['collection' => Schema::text('collection slug'), 'id' => Schema::number('category ID – only when changing it or adding a language version'), 'language' => Schema::text('language of the texts (empty = default)'),
                    'name' => Schema::text('name (required for a new category or language version)'), 'slug' => Schema::text('address in URLs (optional, otherwise from the name)'), 'description' => Schema::text('description as HTML (shown on the category page)'),
                    'parent' => Schema::text('slug or ID of the top-level category this one goes under (empty or 0 = a top-level category)'), 'image' => Schema::text('image path from Media or https address'),
                    'order' => Schema::number('order, lower = first'), 'visible' => ['type' => 'boolean', 'description' => 'true = the category page is on the site (only when the user asks)'],
                    'seo_title' => Schema::text('title for search engines (optional, otherwise the name)'), 'seo_description' => Schema::text('description for search engines, up to 160 characters (optional, otherwise from the description)')], ['collection'])],
            'delete_collection_category' => ['Deletes a category of a collection for good (only when the user explicitly asks; people with the Collections section): its page disappears, its items stay in the collection. A category with subcategories is refused – delete or move them first. With language only that language version is removed.',
                Schema::object(['collection' => Schema::text('collection slug'), 'id' => Schema::number('category ID from list_collection_categories'), 'language' => Schema::text('only this language version (optional)')], ['collection', 'id'])],
        ];
    }

    /** list_collections (seznam_kolekci) */
    private function toolListCollections(string $name, array $a): mixed
    {
        $db = $this->app->db();

        return array_map(fn (array $k): array => ['kolekce' => $k['seo_link'], 'nazev' => $k['nazev'], 'detail' => (bool) $k['detail'], 'presmerovat_skryte' => (string) ($k['hidden_redirect'] ?? ''), 'pole' => $k['pole'],
            'preset' => (string) ($k['preset'] ?? ''), 'admin_menu' => (bool) ($k['admin_menu'] ?? true), 'icon' => self::collectionIconOut($k['icon'] ?? null),
            'polozek' => (int) $db->value('SELECT COUNT(*) FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL', [$k['idk']])]
            + (($sd = \Kaleta\Builder\CollectionSchema::of($k)) !== null ? ['structured_data' => ['type' => $sd['typ'], 'fields' => $sd['pole'], 'currency' => $sd['mena']]] : []), Collections::all($db));
    }

    /** list_collection_presets (2.11) */
    private function toolListCollectionPresets(string $name, array $a): mixed
    {
        $existing = $this->app->db()->pairs("SELECT preset, seo_link FROM {kolekce} WHERE preset <> '' ORDER BY idk DESC");

        return ['presets' => array_map(fn (array $p): array => $p + ['existing_collection' => $existing[$p['preset']] ?? ''], Language::runWith('en', \Kaleta\Builder\Presets::describe(...), 'admin-')), // in English like the rest of MCP, not in the site language
            'next' => 'create_collection {"preset":"<key>","name":"…"} creates one; then add items with save_collection_item and put a Collection list on a page.'];
    }

    /** create_collection (vytvor_kolekci) */
    private function toolCreateCollection(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $adminOnly = function () use ($auth): void {
            if (!$auth->isAdmin()) {
                throw new \DomainException('Tento nástroj smí použít jen správce webu.');
            }
        };

        $adminOnly();
        if (($a['preset'] ?? '') !== '') {
            // N319-8: the icon is checked before the collection and its hidden list page exist – a refused call creates nothing
            $icon = array_key_exists('icon', $a) ? self::collectionIconIn($a['icon']) : null;
            // a ready-made collection (2.10 people, 2.11 Builder\Presets)
            [$id, $pageId, $extraPages] = \Kaleta\Builder\Presets::createWithPage($this->app, (string) $a['preset'], (string) ($a['nazev'] ?? '')) ?? [null, null, []];
            if ($id === null) {
                throw new \InvalidArgumentException('Unknown preset – use one of: ' . implode(', ', array_keys(\Kaleta\Builder\Presets::all())) . ' (list_collection_presets).');
            }
            if (array_key_exists('admin_menu', $a)) { // 3.18.3: a ready-made collection can leave the admin menu too
                $db->update('kolekce', ['admin_menu' => empty($a['admin_menu']) ? 0 : 1], ['idk' => $id]);
            }
            if (array_key_exists('icon', $a)) { // 3.19
                $db->update('kolekce', ['icon' => $icon], ['idk' => $id]);
            }
            $created = (array) Collections::byId($db, $id);
            $preset = (array) \Kaleta\Builder\Presets::get((string) $a['preset']);

            return ['kolekce' => $created['seo_link'], 'nazev' => $created['nazev'], 'pole' => $created['pole'], 'presmerovat_skryte' => $created['hidden_redirect'], 'preset' => (string) $a['preset'], 'admin_menu' => (bool) $created['admin_menu'], 'icon' => self::collectionIconOut($created['icon'] ?? null),
                'list_page' => $pageId !== null ? ['id' => $pageId, 'path' => '/' . $created['seo_link'], 'visible' => false, 'note' => 'A hidden page listing the items; add an intro, then publish it with update_page visible=true when the user wants.'] : null]
                // 3.11 (UX310-5): say why there is no list page – the address is already a page
                + ($pageId === null ? ['list_page_note' => 'No list page was added: /' . $created['seo_link'] . ' is already taken. Add a Collection list element (type collection) to that page, or create a page at another address.'] : [])
                // further hidden list pages of the preset (2.11): a notice board's archive
                + ($extraPages !== [] ? ['more_pages' => array_map(fn (array $p): array => $p + ['visible' => false], $extraPages)] : [])
                + ['how_to_use' => (string) ($preset['claude'] ?? '')];
        }
        $collectionName = mb_substr(trim((string) ($a['nazev'] ?? '')), 0, 100);
        if ($collectionName === '') {
            throw new \InvalidArgumentException('Chybí název kolekce.');
        }
        $seo = $this->availableCollectionSlug((string) ($a['adresa'] ?? '') !== '' ? (string) $a['adresa'] : $collectionName, 0);
        $field = Collections::sanitizeFields($a['pole'] ?? []);
        $redirect = Collections::cleanRedirect((string) ($a['presmerovat_skryte'] ?? ''));
        if ($redirect === null) {
            throw new \InvalidArgumentException('redirect_hidden_to must be an address on the site (/team) or https://…');
        }
        $icon = self::collectionIconIn($a['icon'] ?? null); // 3.19: checked before anything is written
        $db->insert('kolekce', ['nazev' => $collectionName, 'seo_link' => $seo, 'detail' => empty($a['detail']) ? 0 : 1, 'admin_menu' => array_key_exists('admin_menu', $a) && empty($a['admin_menu']) ? 0 : 1, 'icon' => $icon, 'hidden_redirect' => $redirect, 'pole' => (string) json_encode($field, JSON_UNESCAPED_UNICODE), 'zmeneno' => date('Y-m-d H:i:s'),
            'schema_org' => self::collectionSchema($a['schema_org'] ?? null, $field)]);

        return ['kolekce' => $seo, 'pole' => $field, 'admin_menu' => !(array_key_exists('admin_menu', $a) && empty($a['admin_menu'])), 'icon' => self::collectionIconOut($icon)];
    }

    /**
     * 3.19: the icon of a collection from MCP – the English name (home, car, people…, Mcp\Vocabulary) or the stored key of
     * Builder\Icons::SET; null or '' = no icon of its own (the list icon). Anything else is refused with the list.
     */
    private static function collectionIconIn(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $key = is_string($value) ? (array_flip(\Kaleta\Mcp\Vocabulary::VALUES['ikona'])[$value] ?? $value) : '';

        return Collections::icon($key) ?? throw new \InvalidArgumentException('Unknown icon – use one of: ' . implode(', ', \Kaleta\Mcp\Vocabulary::VALUES['ikona']) . ', or "" for the list icon.');
    }

    /** The English name of a stored collection icon (3.19), null = none. */
    private static function collectionIconOut(mixed $key): ?string
    {
        $key = Collections::icon($key);

        return $key === null ? null : (\Kaleta\Mcp\Vocabulary::VALUES['ikona'][$key] ?? $key);
    }

    /** update_collection (uprav_kolekci) */
    private function toolUpdateCollection(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $adminOnly = function () use ($auth): void {
            if (!$auth->isAdmin()) {
                throw new \DomainException('Tento nástroj smí použít jen správce webu.');
            }
        };

        $adminOnly();
        $collection = $this->collection((string) ($a['kolekce'] ?? ''));
        $changes = ['zmeneno' => date('Y-m-d H:i:s')];
        if (isset($a['nazev']) && trim((string) $a['nazev']) !== '') {
            $changes['nazev'] = mb_substr(trim((string) $a['nazev']), 0, 100);
        }
        if (isset($a['adresa']) && trim((string) $a['adresa']) !== '') {
            $changes['seo_link'] = $this->availableCollectionSlug((string) $a['adresa'], (int) $collection['idk']);
        }
        if (array_key_exists('detail', $a)) {
            $changes['detail'] = empty($a['detail']) ? 0 : 1;
        }
        if (array_key_exists('admin_menu', $a)) {
            $changes['admin_menu'] = empty($a['admin_menu']) ? 0 : 1;
        }
        if (array_key_exists('icon', $a)) { // 3.19
            $changes['icon'] = self::collectionIconIn($a['icon']);
        }
        if (array_key_exists('presmerovat_skryte', $a)) {
            $changes['hidden_redirect'] = Collections::cleanRedirect((string) $a['presmerovat_skryte'])
                ?? throw new \InvalidArgumentException('redirect_hidden_to must be an address on the site (/team) or https://…');
        }
        if (is_array($a['pole'] ?? null)) {
            $changes['pole'] = (string) json_encode(Collections::sanitizeFields($a['pole']), JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('schema_org', $a)) {
            $changes['schema_org'] = self::collectionSchema($a['schema_org'], json_decode($changes['pole'] ?? '', true) ?: $collection['pole']);
        }
        Collections::update($db, $collection, $changes); // 3.53 (A4): a change of the searched fields empties the items' search text
        \Kaleta\Core\PageCache::clear();
        $newVersion = (array) $db->one('SELECT * FROM {kolekce} WHERE idk = ?', [$collection['idk']]);

        return ['kolekce' => $newVersion['seo_link'], 'nazev' => $newVersion['nazev'], 'detail' => (bool) $newVersion['detail'], 'admin_menu' => (bool) $newVersion['admin_menu'], 'icon' => self::collectionIconOut($newVersion['icon'] ?? null), 'presmerovat_skryte' => (string) $newVersion['hidden_redirect'], 'pole' => json_decode((string) $newVersion['pole'], true) ?: []];
    }

    /** delete_collection */
    private function toolDeleteCollection(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $need = function (bool $allowed, string $message): void {
            if (!$allowed) {
                throw new \DomainException($message);
            }
        };
        $collection = function () use ($a, $db): array {
            return \Kaleta\Builder\Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        };

        $need($auth->isAdmin(), 'Collections can be deleted only by an administrator.');
        $k = $collection();
        $notices = Notices::count($db, $k); // an official notice board keeps its notices for good (2.11)
        $need($notices === 0, sprintf(Notices::REFUSAL_COLLECTION, $notices));
        \Kaleta\Builder\Collections::delete($db, (int) $k['idk']); // items, categories and templates go with it, step by step (3.12)
        \Kaleta\Core\PageCache::clear();

        return ['deleted' => $k['seo_link']];
    }

    /** list_collection_items (seznam_polozek_kolekce) */
    private function toolListCollectionItems(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();

        $collection = $this->collection((string) ($a['kolekce'] ?? ''));

        // the trash is in list_trash; without the Collections section only published items (Auth::collectionItemListScope)
        $whereParts = ['idk = ?', 'smazano IS NULL' . $auth->collectionItemListScope()];
        $args = [$collection['idk']];
        if (isset($a['jazyk']) && is_string($a['jazyk'])) {
            $whereParts[] = 'jazyk = ?';
            $args[] = $a['jazyk'];
        }
        if (!empty($a['jen_zobrazene'])) {
            $whereParts[] = 'zobrazit = 1';
        }
        if (is_scalar($a['hledat'] ?? null) && trim((string) $a['hledat']) !== '') {
            // 3.52 (A1, A6): every word in the name, the address or the fields – the same search as the admin list of items
            // (3.53, B4: by the search index; a number is a search too)
            [$sql, $words] = \Kaleta\Builder\Collections::itemSearch((string) $a['hledat'], \Kaleta\Core\SearchIndex::ready($this->app->settings()));
            $whereParts[] = $sql;
            array_push($args, ...$words);
        }
        // 3.7 (N37-9): without the Collections section only the categories on the site – a hidden one is neither listed on an
        // item nor accepted as a filter (the same answer as an unknown one, so the filter tells nothing about hidden ones)
        $allCategories = $auth->hasModule('collections');
        if (is_string($a['kategorie'] ?? null) && trim($a['kategorie']) !== '') {
            // 3.7: the items of a category and of its subcategories
            $category = CollectionCategories::idsFromSlugs($db, (int) $collection['idk'], [trim($a['kategorie'])], is_string($a['jazyk'] ?? null) ? Language::column($this->app->settings(), $a['jazyk']) : '')[0] ?? null;
            if ($category === null || (!$allCategories && !CollectionCategories::isPublicId($db, $category))) {
                throw new \InvalidArgumentException('The category is not in this collection. Use list_collection_categories.');
            }
            $ids = CollectionCategories::withChildren($db, $category, !$allCategories);
            $whereParts[] = 'idp IN (SELECT idp FROM {collection_item_categories} WHERE category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . '))';
            $args = [...$args, ...$ids];
        }
        $rows = $db->all('SELECT ' . \Kaleta\Core\SearchIndex::columns($db, 'kolekce_polozky') . ' FROM {kolekce_polozky} WHERE ' . implode(' AND ', $whereParts) . ' ORDER BY poradi, ' . $db->sortText('nazev') . ' LIMIT 5000', $args);
        $withCategories = CollectionCategories::has($db, (int) $collection['idk']);
        if (is_string($a['pole'] ?? null) && $a['pole'] !== '') {
            // exact match of a field value (JSON in the database – filtered here, without depending on the MySQL version)
            $rows = array_values(array_filter($rows, fn (array $r): bool => (string) ((json_decode((string) $r['data'], true) ?: [])[$a['pole']] ?? '') === (string) ($a['hodnota'] ?? '')));
        }
        $pageNumber = max(1, (int) ($a['strana'] ?? 1));
        // an events calendar (2.11): how many registered for the next occurrence and whether registration is open – counts only
        $calendar = \Kaleta\Core\Calendar::fields($collection) !== null && $auth->hasModule('enquiries');
        $registration = function (array $r) use ($calendar, $collection, $db): array {
            if (!$calendar) {
                return [];
            }
            $r['data'] = json_decode((string) $r['data'], true) ?: [];
            $v = \Kaleta\Core\Calendar::values($db, $collection, $r, fn (string $p): string => $p, date('Y-m-d H:i'));

            return ['registration' => ['state' => $v['_registration'][0], 'registered' => \Kaleta\Core\Calendar::registered($db, $collection, $r, (array) \Kaleta\Core\Calendar::fields($collection)),
                'places_left' => $v['places_left'][0] !== '' ? (int) $v['places_left'][0] : null]];
        };

        // a document library (2.11): how often each document was downloaded, and the stable address of its file
        $downloads = \Kaleta\Core\Documents::fileField($collection) !== null ? \Kaleta\Core\Documents::counts($db, (int) $collection['idk']) : null;
        $documentOutput = fn (array $r): array => $downloads === null ? [] : ['downloads' => ['last_30_days' => $downloads[(int) $r['idp']][0] ?? 0, 'total' => $downloads[(int) $r['idp']][1] ?? 0]]
            + ($collection['detail'] ? ['latest_url' => $this->app->request->origin() . $this->app->url(($r['jazyk'] !== '' ? $r['jazyk'] . '/' : '') . $collection['seo_link'] . '/' . $r['seo_link'] . '/latest')] : []);

        // 3.35 (N105): an item made from a testimonial a customer wrote (Core\Testimonials) carries the customer's words
        $shownRows = array_slice($rows, ($pageNumber - 1) * 50, 50);
        $testimonials = \Kaleta\Core\Testimonials::itemsFromAnswers($db, array_map(fn (array $r): int => (int) $r['idp'], $shownRows));

        return ['celkem' => count($rows), 'strana' => $pageNumber, 'stran' => max(1, (int) ceil(count($rows) / 50)), 'polozky' => array_map(fn (array $r): array => ['id' => (int) $r['idp'], 'nazev' => $r['nazev'], 'seo_link' => $r['seo_link'], 'poradi' => (int) $r['poradi'], 'zobrazit' => (bool) $r['zobrazit'],
            'jazyk' => $r['jazyk'], 'data' => json_decode((string) $r['data'], true) ?: new \stdClass()]
            + array_filter(['seo_titulek' => $r['seo_titulek'], 'popis' => $r['popis'], 'obrazek' => $r['obrazek'], 'noindex' => (bool) $r['noindex'], 'canonical_url' => (string) ($r['canonical_url'] ?? ''), 'zverejnit_od' => $r['zverejnit_od']]) + self::validityOutput($r) + $registration($r) + $documentOutput($r)
            + ($withCategories ? ['kategorie' => CollectionCategories::slugsOfItem($db, (int) $r['idp'], (string) $r['jazyk'], !$allCategories)] : [])
            + (($r['owner_id'] ?? null) !== null ? ['owner' => \Kaleta\Core\Handover::person($db, $r['owner_id'])] : []) // 3.24: the responsible person
            + (in_array((int) $r['idp'], $testimonials, true) ? \Kaleta\Mcp\Untrusted::mark(['nazev', 'data']) : []), $shownRows)];
    }

    /** 3.35 (N107): the way on for a user whose role does not publish. */
    private const string ROLE_HIDDEN_ONLY = 'Save new items and categories hidden and change hidden ones; an editor or administrator publishes them (Collections, or Waiting for you on the dashboard).';

    /** save_collection_item (uloz_polozku_kolekce) */
    private function toolSaveCollectionItem(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $siteSettings = $this->app->settings();

        if (!$auth->hasModule('collections')) {
            throw new \DomainException('Kolekce smí upravovat editor nebo správce.');
        }
        $collection = $this->collection((string) ($a['kolekce'] ?? ''));
        $previous = isset($a['id']) ? $db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ?', [(int) $a['id'], $collection['idk']]) : null;
        if (isset($a['id']) && $previous === null) {
            throw new \InvalidArgumentException('Položka v kolekci není. Použij seznam_polozek_kolekce.');
        }
        if ($previous !== null && $previous['smazano'] !== null) {
            // saving would put it back on the site while it still waits in the trash to be deleted
            throw new \InvalidArgumentException('The item is in the trash. Bring it back with restore_from_trash first.');
        }
        // a drafts-only connection (3.2) creates hidden items and changes hidden ones – what visitors see stays a person's call;
        // 3.35 (N107): so does a user whose role does not publish (an author-level role), over any connection
        $draftsOnly = $auth->draftsOnly();
        if (!$auth->canPublish()) {
            $proposeInstead = $draftsOnly ? ' Write the change you propose (the item and its values) into the note of the request or the summary of the run for a person to apply – or the user connects Claude with full access.'
                : ' ' . self::ROLE_HIDDEN_ONLY;
            $who = $draftsOnly ? 'This connection can only save drafts' : 'This user\'s role does not publish';
            if ($previous !== null && ((int) $previous['zobrazit'] === 1 || $previous['zverejnit_od'] !== null)) {
                throw new \DomainException($who . ', and this item is on the site (or scheduled to be published), so it cannot be changed here.' . $proposeInstead);
            }
            if ($previous !== null && !empty($a['zobrazit'])) {
                throw new \DomainException($who . ': it cannot make an item visible.' . $proposeInstead);
            }
            if (is_string($a['zverejnit_od'] ?? null) && trim($a['zverejnit_od']) !== '') {
                throw new \DomainException($who . ': it cannot schedule an item to be published.' . $proposeInstead);
            }
            unset($a['zobrazit']); // a new item stays hidden whatever visible says
            $draftsOnly = true; // from here on the same as a drafts-only connection: saved hidden, said so
        }
        // on update the name is optional – the current one stays
        $itemName = mb_substr(trim((string) ($a['nazev'] ?? $previous['nazev'] ?? '')), 0, 200);
        if ($itemName === '') {
            throw new \InvalidArgumentException('Položka musí mít název.');
        }
        if (isset($a['data']) && !is_array($a['data'])) {
            throw new \InvalidArgumentException('Parametr data musí být objekt {"klic":"hodnota"} podle polí kolekce.');
        }
        $errors = [];
        $tooLarge = null;
        $data = Collections::sanitizeData($collection['pole'], (is_array($a['data'] ?? null) ? $a['data'] : []) + (json_decode((string) ($previous['data'] ?? '{}'), true) ?: []), $errors, $tooLarge);
        if ($tooLarge !== null) {
            throw new \Kaleta\Core\HtmlTooLarge($tooLarge); // a rich text field over a limit: nothing is saved, the error says which limit
        }
        $url = trim((string) ($a['adresa'] ?? ''));
        $seo = $url !== '' ? slugify($url, 150) : ($previous['seo_link'] ?? slugify($itemName, 150));
        if ($seo === '' || $seo === '_ukazka') {
            throw new \InvalidArgumentException('Neplatná adresa položky.');
        }
        // the slug is unique within a language: an item's translation should have the same one (the language
        // switcher and hreflang find it by the slug)
        $itemLanguage = array_key_exists('jazyk', $a) ? Language::column($siteSettings, (string) $a['jazyk']) : (string) ($previous['jazyk'] ?? '');
        // 3.7: never a category's address – a given one is refused, one made from the name gets a number
        $storedSlug = (string) ($previous['seo_link'] ?? '');
        if ($url !== '' && $seo !== $storedSlug && CollectionCategories::slugIsCategory($db, (int) $collection['idk'], $seo, $itemLanguage)) {
            throw new \InvalidArgumentException(Language::runWith('en', fn (): string => CollectionCategories::itemSlugRefusal($seo), 'admin-'));
        }
        $seo = CollectionCategories::freeItemSlug($db, (int) $collection['idk'], $itemLanguage, $seo, (int) ($previous['idp'] ?? 0), $storedSlug);
        // 3.7: the categories by their slugs (in the item's language, else the default one); checked before anything is saved
        $unknownCategories = [];
        $categoryIds = null;
        if (array_key_exists('kategorie', $a)) {
            $slugs = is_array($a['kategorie']) ? array_map(fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $a['kategorie']) : explode(',', is_scalar($a['kategorie']) ? (string) $a['kategorie'] : '');
            $categoryIds = CollectionCategories::idsFromSlugs($db, (int) $collection['idk'], array_values(array_filter(array_map('trim', $slugs), fn (string $v): bool => $v !== '')), $itemLanguage, $unknownCategories);
        }
        $row = ['nazev' => $itemName, 'seo_link' => $seo, 'data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE), 'zmeneno' => date('Y-m-d H:i:s')]
            + (array_key_exists('jazyk', $a) ? ['jazyk' => $itemLanguage] : [])
            + (array_key_exists('poradi', $a) ? ['poradi' => max(-9999, min(9999, (int) $a['poradi']))] : [])
            + (array_key_exists('zobrazit', $a) ? ['zobrazit' => (int) (bool) $a['zobrazit']] : []);
        // SEO and scheduled publishing (1.9): only what was sent changes, the rest stays
        $pageKeys = ['seo_titulek', 'popis', 'obrazek', 'noindex', 'zverejnit_od'];
        if (array_intersect($pageKeys, array_keys($a)) !== []) {
            $fields = Collections::pageFields(array_intersect_key($a, array_flip($pageKeys)) + ($previous ?? []), (bool) ($row['zobrazit'] ?? $previous['zobrazit'] ?? 0));
            $row = array_intersect_key($fields, array_flip(array_intersect(['seo_titulek', 'popis', 'obrazek', 'noindex'], array_keys($a)))) + $row;
            if (array_key_exists('zverejnit_od', $a)) {
                $row['zverejnit_od'] = $fields['zverejnit_od'];
                $row['zobrazit'] = $fields['zobrazit'];
            }
        }
        if (array_key_exists('canonical_url', $a)) { // 3.22 (C13): the item page's canonical address, '' = the item itself
            $row['canonical_url'] = \Kaleta\Core\CanonicalUrl::clean($a['canonical_url']) ?? throw new \InvalidArgumentException(\Kaleta\Core\CanonicalUrl::REFUSAL);
        }
        $row += self::validityDates($a); // true until and review by (2.10)
        // a notice that is (or was) on the board cannot be hidden (2.11, Core\Notices)
        if (Notices::refusesHiding($collection, $data, (bool) ($row['zobrazit'] ?? $previous['zobrazit'] ?? 0))) {
            throw new \DomainException(Notices::REFUSAL_HIDE . ($draftsOnly ? ' This connection can only save hidden drafts: give a posting date in the future, or propose the notice in the note for a person.' : ' Pass visible true, or a posting date in the future.'));
        }
        if ($previous !== null) {
            Collections::saveVersion($this->app, $previous, $row);
            $db->update('kolekce_polozky', $row, ['idp' => $previous['idp']]);
            $idp = (int) $previous['idp'];
        } else {
            $row += ['idk' => $collection['idk'], 'datum' => date('Y-m-d H:i:s'), 'zobrazit' => 0];
            $idp = $db->insert('kolekce_polozky', $row);
            \Kaleta\Core\Slug::fromId($db, 'kolekce_polozky', $idp); // a name with nothing to transliterate: item-<id>
        }
        \Kaleta\Core\SearchIndex::item($db, $idp); // 3.53 (A4): found by search_site in the same session
        if ($categoryIds !== null) {
            CollectionCategories::assign($db, $idp, (int) $collection['idk'], $categoryIds);
        }
        // 3.12: the first published item shows its hidden categories; the result names them (N312-3)
        $shown = (int) ($row['zobrazit'] ?? $previous['zobrazit'] ?? 0) === 1 && (int) ($previous['zobrazit'] ?? 0) === 0
            ? CollectionCategories::showForItems($db, [$idp], $this->app) : ['shown' => [], 'waiting' => []];
        Notices::recordSave($this->app, $collection, $previous, $row, $idp); // the audit trail of a notice board (2.11)
        \Kaleta\Core\PageCache::clear(); // item pages, lists, the sitemap and llms.txt show the change at once (as after a save in the admin)

        // a key the collection does not have (a typo, „nazev“ in data instead of the parameter) would otherwise be silently dropped
        $unknownKeys = array_values(array_diff(array_keys(is_array($a['data'] ?? null) ? $a['data'] : []), array_column($collection['pole'], 'klic')));

        // 3.44 (N168 b): the item's address is its code in the price list – a changed address is said (additive key)
        // 3.44 review L4 (b): only for someone who may open Quotes – the warning says that the item has an internal price
        $priceWarning = $previous !== null && \Kaleta\Core\Prices::mayRead($db, $this->app->settings(), $this->app->auth()->id())
            ? \Kaleta\Core\Prices::addressChangeWarning($db, $idp, (string) $previous['seo_link'], $seo) : null;

        return ['id' => $idp, 'kolekce' => $collection['seo_link'], 'neplatna_pole' => array_keys($errors)] + ($unknownKeys !== [] ? ['nezname_klice' => $unknownKeys] : []) + self::validityOutput($row)
            + ($priceWarning !== null ? ['price_warning' => $priceWarning] : [])
            + ($categoryIds !== null ? ['kategorie' => CollectionCategories::slugsOfItem($db, $idp, $itemLanguage)] : [])
            + ($unknownCategories !== [] ? ['nezname_kategorie' => $unknownCategories, 'next' => 'Some category slugs are not categories of this collection (list_collection_categories); the item is in the others.'] : [])
            + self::categoriesShown($shown)
            + ($draftsOnly ? ['zobrazit' => false, 'next' => 'Saved hidden: a person reviews the item and makes it visible (Collections, or Waiting for you on the dashboard).'] : []) + [
            'adresa' => $collection['detail'] ? $this->app->request->origin() . $this->app->url(($itemLanguage !== '' ? $itemLanguage . '/' : '') . $collection['seo_link'] . '/' . $seo) : null]
            // a document (2.11): the stable address of its current file, for links and buttons
            + ($collection['detail'] && \Kaleta\Core\Documents::fileField($collection) !== null ? ['latest_url' => $this->app->request->origin() . $this->app->url(($itemLanguage !== '' ? $itemLanguage . '/' : '') . $collection['seo_link'] . '/' . $seo . '/latest')] : []);
    }

    /**
     * save_collection_items (3.7): up to 200 items in one call – created, or changed by id or by slug – with the rules of
     * save_collection_item (Builder\ItemBatch), media by https address, a result per item; dry_run only says what would happen.
     */
    private function toolSaveCollectionItems(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        if (!$auth->hasModule('collections')) {
            throw new \DomainException('Collection items are saved by an editor or an administrator.');
        }
        $collection = $this->collection((string) ($a['collection'] ?? ''));
        $items = is_array($a['items'] ?? null) ? array_values($a['items']) : [];
        if ($items === [] || count($items) > \Kaleta\Builder\ItemBatch::MAX_ITEMS) {
            throw new \InvalidArgumentException('Send 1–' . \Kaleta\Builder\ItemBatch::MAX_ITEMS . ' items: [{"name":"…","slug":"…","values":{"field key":"value"}}]; more in further calls.');
        }
        $rows = array_map(\Kaleta\Builder\ItemBatch::fromMcp(...), $items);
        $dryRun = !empty($a['dry_run']);
        $options = ['drafts_only' => !$auth->canPublish()]; // 3.2 drafts-only connections; 3.35 (N107) roles that do not publish
        $shown = ['shown' => [], 'waiting' => []];
        $plan = $dryRun ? \Kaleta\Builder\ItemBatch::plan($this->app, $collection, $rows, $options) : \Kaleta\Builder\ItemBatch::save($this->app, $collection, $rows, $options, $shown);
        $counts = array_count_values(array_column($plan, 'status')) + ['added' => 0, 'changed' => 0, 'unchanged' => 0, 'refused' => 0];
        $media = ['downloaded' => 0, 'failed' => 0, 'deferred' => 0, 'to_download' => 0];
        $results = [];
        foreach ($plan as $p) {
            $media['downloaded'] += count($p['media_downloaded'] ?? []);
            $media['failed'] += count($p['media_failed']);
            $media['deferred'] += count($p['media_deferred'] ?? []);
            $media['to_download'] += $dryRun && $p['status'] !== 'refused' ? count($p['media']) : 0;
            $results[] = array_filter(['index' => $p['index'], 'status' => $p['status'], 'reason' => $p['reason'], 'note' => $p['note'] !== [] ? sprintf(...$p['note']) : '', 'id' => $p['id'] ?: null, 'slug' => $p['slug'],
                'language' => $p['language'], 'visible' => $p['status'] !== 'refused' ? $p['visible'] : null,
                'invalid_fields' => $p['invalid'], 'unknown_keys' => $p['unknown'], 'unknown_item_keys' => $p['unknown_item'], 'media_downloaded' => $p['media_downloaded'] ?? [], 'media_failed' => $p['media_failed'],
                'media_deferred' => $p['media_deferred'] ?? []], fn (mixed $v): bool => $v !== '' && $v !== null && $v !== [])
                // 3.58 (C5): the categories a row sent ([] = removed) and the slugs that are no category of the collection
                + ($p['categories'] !== null && $p['status'] !== 'refused' ? ['categories' => $p['category_slugs']] : [])
                + ($p['unknown_categories'] !== [] ? ['unknown_categories' => $p['unknown_categories']] : []);
        }
        $media = array_filter($media);

        return ['dry_run' => $dryRun, 'collection' => $collection['seo_link'], 'added' => $counts['added'], 'changed' => $counts['changed'], 'unchanged' => $counts['unchanged'], 'refused' => $counts['refused']]
            + ($media !== [] ? ['media' => $media] : []) + ['results' => $results] + self::categoriesShown($shown)
            + (($media['deferred'] ?? 0) > 0 ? ['next' => 'Some media were not downloaded in this call (at most ' . \Kaleta\Builder\ItemBatch::MAX_DOWNLOADS . ' downloads per call): send those items again (by id or slug) with media only to download the rest.'] : [])
            + (!$auth->canPublish() && !$dryRun && $counts['added'] + $counts['changed'] > 0 ? ['note' => 'Saved hidden: a person reviews the items and makes them visible (Collections, or Waiting for you on the dashboard).'] : []);
    }

    /**
     * The hidden categories published items showed, and those left for review (3.12, N312-3), for a save result.
     *
     * @param array{shown: list<string>, waiting: list<string>} $shown from CollectionCategories::showForItems
     * @return array<string, mixed>
     */
    private static function categoriesShown(array $shown): array
    {
        return ($shown['shown'] !== [] ? ['categories_shown' => $shown['shown']] : [])
            + ($shown['waiting'] !== [] ? ['categories_waiting_review' => $shown['waiting'],
                'categories_note' => 'These hidden categories got their first published item but stay hidden: their texts come from a drafts-only connection and wait for a person to review and show them (Collections → Categories).'] : []);
    }

    /** delete_collection_item */
    private function toolDeleteCollectionItem(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $id = (int) ($a['id'] ?? 0);
        $need = function (bool $allowed, string $message): void {
            if (!$allowed) {
                throw new \DomainException($message);
            }
        };
        $collection = function () use ($a, $db): array {
            return \Kaleta\Builder\Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        };

        $need($auth->hasModule('collections'), 'Collection items can be deleted only by users with the Collections section.');
        $k = $collection();
        // the permanent archive of an official notice board (2.11, Core\Notices)
        $need(!Notices::isNotices($k), Notices::REFUSAL_DELETE . ' (save_collection_item with values {"taken_down": "YYYY-MM-DD"}; the notice then moves to the archive.)');
        // 3.35 (N107): a user whose role does not publish moves only hidden items to the trash
        $stored = $db->one('SELECT zobrazit, zverejnit_od FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$id, $k['idk']]);
        $need($auth->canPublish() || $stored === null || \Kaleta\Admin\Modules\Collections::isDraft($stored), 'This user\'s role does not publish, and this item is on the site (or scheduled to be published), so it cannot be deleted here. ' . self::ROLE_HIDDEN_ONLY);
        if (!\Kaleta\Admin\Modules\Collections::trashItem($db, $id, (int) $k['idk'])) {
            throw new \InvalidArgumentException('The item is not in this collection (or it is already in the trash). Use list_collection_items.');
        }

        return ['trashed' => $id, 'restore' => 'restore_from_trash with type collection_item within 30 days'];
    }

    /** list_item_versions and restore_item_version */
    private function toolListItemVersions(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $id = (int) ($a['id'] ?? 0);
        $need = function (bool $allowed, string $message): void {
            if (!$allowed) {
                throw new \DomainException($message);
            }
        };
        $collection = function () use ($a, $db): array {
            return \Kaleta\Builder\Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        };

        $need($auth->hasModule('collections'), 'Collection items can be changed only by an editor or an administrator.');
        $k = $collection();
        $item = $db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$id, $k['idk']]) ?? throw new \InvalidArgumentException('The item is not in the collection. Use list_collection_items.');
        if ($name === 'list_item_versions') {
            return ['versions' => array_map(fn (array $v): array => ['id' => (int) $v['idr'], 'saved' => substr((string) $v['datum'], 0, 16), 'by' => (string) ($v['kdo'] ?? '')],
                \Kaleta\Builder\Publisher::listAll($db, ['cast' => 'polozka:' . $id]))];
        }
        // 3.35 (N107): an item on the site changes only with the permission to publish
        $need($auth->canPublish() || \Kaleta\Admin\Modules\Collections::isDraft($item), 'This user\'s role does not publish, and this item is on the site (or scheduled to be published), so an earlier version cannot be restored here. ' . self::ROLE_HIDDEN_ONLY);
        $version = \Kaleta\Builder\Collections::loadVersion($db, $id, (int) ($a['version'] ?? 0)) ?? throw new \InvalidArgumentException('The version does not exist. Use list_item_versions.');
        $kept = null;
        if (isset($version['seo_link']) && !CollectionCategories::itemSlugFree($db, (int) $k['idk'], (string) $item['jazyk'], (string) $version['seo_link'], $id, (string) $item['seo_link'])) {
            $kept = 'The address ' . $version['seo_link'] . ' of that version is taken by another item or a category now, so the item keeps ' . $item['seo_link'] . '.';
            unset($version['seo_link']); // the address is taken by another item or a category meanwhile (3.7, N37-8)
        }
        \Kaleta\Builder\Collections::saveVersion($this->app, $item, $version);
        $db->update('kolekce_polozky', $version + ['zmeneno' => date('Y-m-d H:i:s')], ['idp' => $id]);
        \Kaleta\Core\SearchIndex::item($db, $id); // 3.53 (A4)
        Notices::recordSave($this->app, $k, $item, $version, $id);
        \Kaleta\Core\PageCache::clear();

        return ['restored' => $id, 'name' => $version['nazev'] ?? $item['nazev']] + ($kept !== null ? ['note' => $kept] : []);
    }

    /** list_notice_log (2.11, Core\Notices): the append-only audit trail of an official notice board – administrators */
    private function toolListNoticeLog(string $name, array $a): mixed
    {
        if (!$this->app->auth()->isAdmin()) {
            throw new \DomainException('The notice log is read by administrators.');
        }
        $db = $this->app->db();
        $k = Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        if (!Notices::isNotices($k)) {
            throw new \InvalidArgumentException('The collection is not an official notice board (preset notices). Use list_collections.');
        }
        $entries = Notices::entries($db, (int) $k['idk'], isset($a['id']) ? (int) $a['id'] : null);

        return ['collection' => $k['seo_link'], 'count' => count($entries),
            'entries' => array_map(fn (array $r): array => ['id' => (int) $r['id'], 'item' => (int) $r['idp'], 'name' => (string) ($r['nazev'] ?? ''), 'action' => (string) $r['action'],
                'at' => (string) $r['at'], 'by' => (string) $r['by'], 'fields' => $r['fields'] !== [] ? $r['fields'] : new \stdClass()], array_slice($entries, -500)),
            'note' => 'Oldest first (the last 500). fields: key => [old, new] for created and changed; {posted: date} and {taken_down: date} are written by the hourly job once each. Nothing in the log can be edited or deleted.'];
    }

    /**
     * get_email_signature (2.10, Builder\EmailSignature): the signature of one person by the item id or slug; 3.37: without
     * a collection, the connected user's own (Builder\UserSignature – the Team record or the fallback)
     */
    private function toolGetEmailSignature(string $name, array $a): mixed
    {
        $db = $this->app->db();
        if (trim((string) ($a['collection'] ?? '')) === '' && (int) ($a['id'] ?? 0) <= 0 && trim((string) ($a['slug'] ?? '')) === '') {
            $user = (array) $db->one('SELECT * FROM {uzivatele} WHERE idu = ?', [$this->app->auth()->id()]);
            $own = \Kaleta\Builder\UserSignature::forUser($this->app, $user);

            // 3.49 A: the firm's saved replies come with the signature a reply carries – with their placeholders, which
            // reply_to_enquiry fills; only for a person with Enquiries, and only when there are some
            $saved = $this->app->auth()->hasModule('enquiries') && \Kaleta\Core\Extensions::isEnabled($this->app->settings(), 'poptavky')
                ? \Kaleta\Core\SavedReplies::forClaude($db, $this->app->settings()) : [];

            return ['name' => \Kaleta\Builder\UserSignature::values($user, \Kaleta\Builder\EmailSignature::site($this->app))['name'], 'source' => $own['source']]
                + ($own['record'] !== null ? ['collection' => (string) $own['record']['collection']['seo_link'], 'item' => (int) $own['record']['item']['idp']] : [])
                + ['html' => $own['html'], 'text' => $own['text']] + ($saved !== [] ? ['saved_replies' => $saved] : []);
        }
        $k = Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        $id = (int) ($a['id'] ?? 0);
        $slug = trim((string) ($a['slug'] ?? ''));
        $visible = $this->app->auth()->hasModule('collections') ? '' : ' AND zobrazit = 1'; // without the Collections section only people on the site
        $item = match (true) {
            $id > 0 => $db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL' . $visible, [$id, $k['idk']]),
            $slug !== '' => $db->one('SELECT * FROM {kolekce_polozky} WHERE seo_link = ? AND idk = ? AND smazano IS NULL' . $visible . ' ORDER BY jazyk LIMIT 1', [$slug, $k['idk']]),
            default => null,
        };
        if ($item === null) {
            throw new \InvalidArgumentException('The item is not in the collection. Give its id or slug from list_collection_items.');
        }
        $item['data'] = json_decode((string) $item['data'], true) ?: [];

        return ['name' => $item['nazev'], 'people_collection' => \Kaleta\Builder\EmailSignature::isPeople($k), 'fields' => array_filter(\Kaleta\Builder\EmailSignature::fields($k))]
            + \Kaleta\Builder\EmailSignature::forItem($this->app, $k, $item);
    }

    /* ---------- collection categories (3.7, Builder\CollectionCategories) ---------- */

    /** The language of a category tool: '' for the default one, an additional language of the site, anything else refused. */
    private function categoryLanguage(array $a): string
    {
        $siteSettings = $this->app->settings();
        $code = trim((string) ($a['language'] ?? ''));
        if ($code === '' || $code === Language::defaults($siteSettings)) {
            return '';
        }
        if (!in_array($code, Language::additional($siteSettings), true)) {
            throw new \InvalidArgumentException('The language version "' . $code . '" is not switched on (Features → Language versions, languages in Settings).');
        }

        return $code;
    }

    /** list_collection_categories */
    private function toolListCollectionCategories(string $name, array $a): mixed
    {
        $db = $this->app->db();
        $k = Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        $language = $this->categoryLanguage($a);
        $all = $this->app->auth()->hasModule('collections'); // without the Collections section only categories on the site
        $languages = [];
        foreach ($db->all('SELECT category_id, language FROM {collection_category_texts} WHERE idk = ? ORDER BY language', [$k['idk']]) as $t) {
            $languages[(int) $t['category_id']][] = $t['language'] === '' ? Language::defaults($this->app->settings()) : (string) $t['language'];
        }
        $out = [];
        $visible = [];
        foreach (CollectionCategories::tree($db, (int) $k['idk'], $language, !$all) as $c) {
            $visible[$c['id']] = $c['visible']; // a top-level category comes before its subcategories
            $public = CollectionCategories::isPublic($c + ['parent_visible' => $c['parent_id'] === null || ($visible[$c['parent_id']] ?? false)]);
            $out[] = ['id' => $c['id'], 'name' => $c['name'], 'slug' => $c['slug']] + ($c['parent_id'] !== null ? ['parent' => $c['parent_slug'], 'parent_id' => $c['parent_id']] : [])
                + array_filter(['description' => $c['description'], 'image' => $c['image'], 'seo_title' => $c['seo_title'], 'seo_description' => $c['seo_description']])
                + ['order' => $c['sort_order'], 'visible' => $c['visible'], 'items' => CollectionCategories::countItems($db, CollectionCategories::withChildren($db, $c['id'], false), $language),
                    'languages' => $languages[$c['id']] ?? [],
                    'url' => $this->app->request->origin() . $this->app->url(($language !== '' ? $language . '/' : '') . CollectionCategories::path((string) $k['seo_link'], $c))]
                + ($public ? [] : ['note' => 'hidden – not on the site']);
        }
        $missing = $language === '' ? 0 : (int) $db->value('SELECT COUNT(*) FROM {collection_categories} c WHERE c.idk = ? AND NOT EXISTS (SELECT 1 FROM {collection_category_texts} t WHERE t.category_id = c.id AND t.language = ?)', [$k['idk'], $language]);

        return ['collection' => $k['seo_link'], 'language' => $language === '' ? Language::defaults($this->app->settings()) : $language, 'categories' => $out]
            + ($missing > 0 ? ['without_this_language' => $missing, 'note' => 'Categories without texts in this language have no page in it – add them with save_collection_category (id + language).'] : [])
            + ($out === [] ? ['next' => 'save_collection_category creates one; the category pages are drawn by the category template (get_build/save_build with collection and category_template).'] : []);
    }

    /** save_collection_category */
    private function toolSaveCollectionCategory(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        if (!$auth->hasModule('collections')) {
            throw new \DomainException('Collection categories can be changed only by users with the Collections section.');
        }
        $k = Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        $language = $this->categoryLanguage($a);
        $id = isset($a['id']) && (int) $a['id'] > 0 ? (int) $a['id'] : null;
        $previous = $id !== null ? CollectionCategories::byId($db, $id) : null;
        if ($id !== null && ($previous === null || $previous['idk'] !== (int) $k['idk'])) {
            throw new \InvalidArgumentException('The category is not in this collection. Use list_collection_categories.');
        }
        // a drafts-only connection (3.2) creates hidden categories and changes hidden ones – a category page is public;
        // 3.35 (N107): so does a user whose role does not publish
        $draftsOnly = $auth->draftsOnly();
        if (!$auth->canPublish()) {
            $proposeInstead = $draftsOnly ? ' Write the change you propose into the note of the request or the summary of the run for a person to apply – or the user connects Claude with full access.'
                : ' ' . self::ROLE_HIDDEN_ONLY;
            $who = $draftsOnly ? 'This connection can only save drafts' : 'This user\'s role does not publish';
            if ($previous !== null && $previous['visible']) {
                throw new \DomainException($who . ', and this category is on the site, so it cannot be changed here.' . $proposeInstead);
            }
            if (!empty($a['visible'])) {
                throw new \DomainException($who . ': it cannot make a category visible.' . $proposeInstead);
            }
            $draftsOnly = true;
        }
        $input = [];
        foreach (['name' => 'name', 'slug' => 'slug', 'description' => 'description', 'seo_title' => 'seo_title', 'seo_description' => 'seo_description', 'image' => 'image', 'order' => 'sort_order', 'visible' => 'visible'] as $from => $to) {
            if (array_key_exists($from, $a)) {
                $input[$to] = $a[$from];
            }
        }
        if ($previous === null && !array_key_exists('visible', $input)) {
            $input['visible'] = false; // a new category waits hidden until the user wants it on the site
        }
        if (array_key_exists('parent', $a)) {
            $parent = trim((string) (is_scalar($a['parent']) ? $a['parent'] : ''));
            $input['parent_id'] = match (true) {
                $parent === '' || $parent === '0' => 0,
                ctype_digit($parent) => (int) $parent,
                default => CollectionCategories::idsFromSlugs($db, (int) $k['idk'], [$parent], $language)[0] ?? throw new \InvalidArgumentException('The parent category "' . $parent . '" is not in this collection. Use list_collection_categories.'),
            };
        }
        $id = Language::runWith('en', fn (): int => CollectionCategories::save($db, (int) $k['idk'], $id, $language, $input), 'admin-');
        // texts from a drafts-only connection wait for a person (N312-3): never shown with an item, only by a person
        CollectionCategories::markReview($this->app->settings(), $id, $draftsOnly || !$auth->canPublish());
        \Kaleta\Core\PageCache::clear();
        $saved = CollectionCategories::bySlug($db, (int) $k['idk'], (string) (CollectionCategories::byId($db, $id)['texts'][$language]['slug'] ?? ''), $language);
        $path = $saved !== null ? CollectionCategories::path((string) $k['seo_link'], $saved) : '';

        return ['id' => $id, 'collection' => $k['seo_link'], 'language' => $language === '' ? Language::defaults($this->app->settings()) : $language, 'slug' => $saved['slug'] ?? '',
            'visible' => $saved !== null && CollectionCategories::isPublic($saved), 'url' => $this->app->request->origin() . $this->app->url(($language !== '' ? $language . '/' : '') . $path)]
            + ($draftsOnly ? ['next' => 'Saved hidden and marked for review: it stays hidden – also when one of its items is published – until a person checks it and makes it visible (Collections → Categories).'] : []);
    }

    /** delete_collection_category */
    private function toolDeleteCollectionCategory(string $name, array $a): mixed
    {
        $db = $this->app->db();
        if (!$this->app->auth()->hasModule('collections')) {
            throw new \DomainException('Collection categories can be deleted only by users with the Collections section.');
        }
        $k = Collections::bySlug($db, (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        $id = (int) ($a['id'] ?? 0);
        // 3.35 (N107): a user whose role does not publish deletes only hidden categories (a category page is public)
        if (!$this->app->auth()->canPublish() && (CollectionCategories::byId($db, $id)['visible'] ?? false)) {
            throw new \DomainException('This user\'s role does not publish, and this category is on the site, so it cannot be deleted here. ' . self::ROLE_HIDDEN_ONLY);
        }
        $language = array_key_exists('language', $a) && (string) $a['language'] !== '' ? $this->categoryLanguage($a) : null;
        Language::runWith('en', function () use ($db, $k, $id, $language): void {
            if ($language !== null && $language !== '') {
                CollectionCategories::deleteLanguage($db, (int) $k['idk'], $id, $language);
            } else {
                CollectionCategories::delete($db, (int) $k['idk'], $id);
            }
        }, 'admin-');
        \Kaleta\Core\PageCache::clear();

        return ['deleted' => $id] + ($language !== null && $language !== '' ? ['language' => $language] : []) + ['note' => 'The items of the category stay in the collection.'];
    }

    /** restore_item_version: the same as list_item_versions */
    private function toolRestoreItemVersion(string $name, array $a): mixed
    {
        return $this->toolListItemVersions($name, $a);
    }
}
