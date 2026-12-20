<?php

declare(strict_types=1);

namespace Kaleta\Core;

use Kaleta\Builder\Collections;
use Kaleta\Builder\Products;

/**
 * Internal prices (3.38, design A1–A4; tables ka_price_lists and ka_prices, migration 0123): what a firm charges for its
 * products and own rows (installation, transport, training), in one or more price lists of one currency each – prices
 * nobody outside sees. The feature EXTENSION is off until an administrator switches it on; SECTION (Admin\Modules\Quotes)
 * reads prices and works with quotes, the area Auth::PRICES_AREA changes them. Administrators have both; an update gives
 * them to nobody else.
 *
 *  - Never public, by construction: a price is not part of the item, so no read path of the site (pages, item pages,
 *    structured data, the basket, search, sitemap, llms.txt, .md), no export, blueprint, page package, item version or
 *    undo journal can print it. Only Prices, Quotes, PersonalData, Privacy, Admin\Modules\Quotes, Mcp\Handlers\QuoteTools,
 *    Front\QuotePage and the clean-up name the tables (tools/tests/unit/2800-… checks the whole tree).
 *  - A row: a product (item_id, '' = the product itself or a variant's code) or an own row (item_id NULL, a code unique in
 *    its list and a label); unit price without VAT, unit, VAT rate (NULL = the default quote_vat_rate), an internal note.
 *  - forItem(): the price of a product in a list – the item itself, then its default-language counterpart (same
 *    collection, same address – the pairing of item translations), then the product code.
 *  - The change log names the item or the code, never an amount; the CSV export and import live in Quotes → Internal
 *    prices. The first default list is created on first use (defaultList) in the site's default currency.
 *  - Products (3.42): the items of a products preset collection and of every collection an administrator maps in Quotes →
 *    Settings (mapping(), setting MAPPING_SETTING – the collection, its code field or the item's address, its variants
 *    field). Only the mapping is a setting; the prices of mapped items live in the same tables as every other price.
 *
 * Messages of \DomainException are translated (t()); MCP calls them inside Language::runWith('en').
 */
final class Prices
{
    /** The feature (Core\Extensions) and the admin section (Admin\Modules\Quotes, a row in ka_uzivatele_prava). */
    public const string EXTENSION = 'quotes';
    public const string SECTION = 'quotes';

    /** The longest values of a row and of a list. */
    public const int CODE_MAX = 60;
    public const int LABEL_MAX = 200;
    public const int UNIT_MAX = 20;
    public const int NOTE_MAX = 200;
    public const int LIST_NAME_MAX = 100;
    public const int LIST_NOTE_MAX = 300;

    /** Rows of one CSV import and of one batch of save_price. */
    public const int IMPORT_MAX = 5000;
    public const int BATCH_MAX = 200;

    /** Products per page of the grid. */
    public const int PAGE = 50;

    /** The columns of the CSV export and import (machine names, in this order). */
    public const array CSV_COLUMNS = ['code', 'variant', 'price', 'unit', 'vat', 'note', 'name'];

    public static function isOn(Settings $settings): bool
    {
        return Extensions::isEnabled($settings, self::EXTENSION);
    }

    /** May this account read internal prices: the feature on, an active administrator or one with the section? */
    public static function mayRead(Db $db, Settings $siteSettings, int $userId): bool
    {
        return self::isOn($siteSettings) && self::hasRight($db, $userId, self::SECTION);
    }

    /** May this account change internal prices: mayRead and (an administrator or) the area Auth::PRICES_AREA? */
    public static function mayEdit(Db $db, Settings $siteSettings, int $userId): bool
    {
        return self::mayRead($db, $siteSettings, $userId) && self::hasRight($db, $userId, Auth::PRICES_AREA);
    }

    /* ---------- price lists ---------- */

    /**
     * The price lists, the default first, then by name; archived ones only with $archived.
     *
     * @return list<array{id: int, name: string, currency: string, is_default: bool, note: string, archived_at: ?string, prices: int}>
     */
    public static function lists(Db $db, bool $archived = false): array
    {
        try {
            $rows = $db->all('SELECT l.*, (SELECT COUNT(*) FROM {prices} p WHERE p.price_list_id = l.id) AS prices FROM {price_lists} l'
                . ($archived ? '' : ' WHERE l.archived_at IS NULL') . ' ORDER BY l.is_default DESC, ' . $db->sortText('l.name') . ', l.id');
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before migration 0123
        }

        return array_map(self::listRow(...), $rows);
    }

    /** @return array{id: int, name: string, currency: string, is_default: bool, note: string, archived_at: ?string, prices: int}|null */
    public static function priceList(Db $db, int $id): ?array
    {
        $row = $id > 0 ? $db->one('SELECT l.*, (SELECT COUNT(*) FROM {prices} p WHERE p.price_list_id = l.id) AS prices FROM {price_lists} l WHERE l.id = ?', [$id]) : null;

        return $row === null ? null : self::listRow($row);
    }

    /**
     * The default price list; a site without one gets it now – "Standard" in the site's default currency (Deals::
     * defaultCurrency) – or, when lists exist but none is the default, the first one that is not archived becomes it.
     *
     * @return array{id: int, name: string, currency: string, is_default: bool, note: string, archived_at: ?string, prices: int}
     */
    public static function defaultList(Db $db, Settings $s): array
    {
        $row = $db->one('SELECT id FROM {price_lists} WHERE is_default = 1 AND archived_at IS NULL ORDER BY id LIMIT 1');
        if ($row === null) {
            $first = $db->value('SELECT id FROM {price_lists} WHERE archived_at IS NULL ORDER BY id LIMIT 1');
            if ($first !== null) {
                $db->run('UPDATE {price_lists} SET is_default = (id = ?)', [(int) $first]);
                $row = ['id' => (int) $first];
            } else {
                $now = Clock::now();
                $row = ['id' => $db->insert('price_lists', ['name' => 'Standard', 'currency' => Deals::defaultCurrency($s), 'is_default' => 1, 'note' => '', 'archived_at' => null,
                    'created_at' => $now, 'updated_at' => $now])];
            }
        }

        return self::priceList($db, (int) $row['id']) ?? throw new \LogicException('The default price list vanished.');
    }

    /**
     * Creates a price list or renames one / changes its note. The currency of a list that already has prices or quotes
     * does not change (one quote has one currency, prices have no exchange rate).
     *
     * @throws \DomainException with a translated reason; nothing is saved
     */
    public static function saveList(App $app, ?int $id, string $name, string $currency, string $note = ''): int
    {
        $db = $app->db();
        $name = self::line($name, self::LIST_NAME_MAX);
        if ($name === '') {
            throw new \DomainException(t('Give the price list a name.'));
        }
        $currency = Deals::currency($currency);
        if ($currency === '') {
            throw new \DomainException(t('Choose the currency of the price list.'));
        }
        $note = self::line($note, self::LIST_NOTE_MAX);
        $now = Clock::now();
        if ($id === null || $id <= 0) {
            $default = $db->value('SELECT 1 FROM {price_lists} WHERE is_default = 1 AND archived_at IS NULL') === null;
            $id = $db->insert('price_lists', ['name' => $name, 'currency' => $currency, 'is_default' => $default ? 1 : 0, 'note' => $note, 'archived_at' => null, 'created_at' => $now, 'updated_at' => $now]);
            \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price list', t('Price list created: %s', $name));

            return $id;
        }
        $list = self::priceList($db, $id) ?? throw new \DomainException(t('The price list does not exist.'));
        if ($currency !== $list['currency'] && ($list['prices'] > 0 || $db->value('SELECT 1 FROM {quotes} WHERE price_list_id = ? LIMIT 1', [$id]) !== null)) {
            throw new \DomainException(t('The currency of a price list with prices or quotes cannot change – create a new list for %s.', $currency));
        }
        $db->update('price_lists', ['name' => $name, 'currency' => $currency, 'note' => $note, 'updated_at' => $now], ['id' => $id]);
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price list', t('Price list changed: %s', $name));

        return $id;
    }

    /**
     * Archives a list (not offered for new quotes; its prices and quotes stay) or brings it back. The default list is not
     * archived – make another one the default first.
     *
     * @throws \DomainException
     */
    public static function archiveList(App $app, int $id, bool $archive): void
    {
        $db = $app->db();
        $list = self::priceList($db, $id) ?? throw new \DomainException(t('The price list does not exist.'));
        if ($archive && $list['is_default']) {
            throw new \DomainException(t('The default price list cannot be archived – make another list the default first.'));
        }
        $db->update('price_lists', ['archived_at' => $archive ? Clock::now() : null, 'updated_at' => Clock::now()], ['id' => $id]);
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price list', ($archive ? t('Price list archived: %s', $list['name']) : t('Price list restored: %s', $list['name'])));
    }

    /** Makes a list that is not archived the default one. @throws \DomainException */
    public static function makeDefault(App $app, int $id): void
    {
        $db = $app->db();
        $list = self::priceList($db, $id) ?? throw new \DomainException(t('The price list does not exist.'));
        if ($list['archived_at'] !== null) {
            throw new \DomainException(t('An archived price list cannot be the default.'));
        }
        $db->run('UPDATE {price_lists} SET is_default = (id = ?)', [$id]);
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price list', t('Default price list: %s', $list['name']));
    }

    /**
     * A price list given by id, name or currency code (MCP); null/''/0 = the default list.
     *
     * @return array{id: int, name: string, currency: string, is_default: bool, note: string, archived_at: ?string, prices: int}
     * @throws \DomainException
     */
    public static function resolveList(Db $db, Settings $s, mixed $value): array
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '' || $text === '0') {
            return self::defaultList($db, $s);
        }
        if (ctype_digit($text)) {
            return self::priceList($db, (int) $text) ?? throw new \DomainException(t('The price list does not exist.'));
        }
        foreach (self::lists($db, true) as $list) {
            if (mb_strtolower($list['name']) === mb_strtolower($text)) {
                return $list;
            }
        }
        $byCurrency = array_values(array_filter(self::lists($db), fn (array $l): bool => $l['currency'] === strtoupper($text)));
        if (count($byCurrency) === 1) {
            return $byCurrency[0];
        }

        throw new \DomainException(t('The price list does not exist.'));
    }

    /* ---------- products ---------- */

    /** 3.42: the setting that maps further collections to the price list (JSON, see mapping()). */
    public const string MAPPING_SETTING = 'quote_price_collections';

    /** 3.42: the most collections the mapping holds. */
    public const int MAPPED_MAX = 30;

    /** 3.42: the field types a mapped collection's code and variants may come from. */
    public const array CODE_TYPES = ['text', 'cislo'];
    public const array VARIANT_TYPES = ['varianty', 'radky'];

    /**
     * The collections whose items are products: every collection made from the products preset (its code and variants
     * fields, '' when the field is gone – unchanged since 3.38) and, since 3.42, every collection an administrator mapped
     * in Quotes → Settings (mapping(): any collection, with an optional code field – without one the item's address
     * stands for its code – and an optional variants field). "preset" says which of the two it is.
     *
     * @return list<array{idk: int, nazev: string, seo_link: string, code: string, variants: string, preset: bool}>
     */
    public static function productCollections(Db $db): array
    {
        $mapped = array_column(self::mapping($db), null, 'collection');
        $out = [];
        foreach (Collections::all($db) as $c) {
            $fields = self::fieldsOf($c, $mapped);
            if ($fields !== null) {
                $out[] = ['idk' => (int) $c['idk'], 'nazev' => (string) $c['nazev'], 'seo_link' => (string) $c['seo_link'], 'code' => $fields['code'], 'variants' => $fields['variants'],
                    'preset' => $fields['preset']];
            }
        }

        return $out;
    }

    /**
     * 3.42: the collections an administrator mapped to the price list (setting MAPPING_SETTING): collection id, the key of
     * the code field ('' = the item's address is its code) and of the variants field ('' = none). A collection made from
     * the products preset needs no entry – it is always a products collection.
     *
     * @return list<array{collection: int, code: string, variants: string, basket?: bool}>
     */
    public static function mapping(Db $db): array
    {
        try {
            $raw = (string) ($db->value('SELECT hodnota FROM {nastaveni} WHERE promenna = ?', [self::MAPPING_SETTING]) ?? '');
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // a database without settings (the installer)
        }

        return self::parseMapping($raw);
    }

    /**
     * The mapping as stored – a JSON list of {collection, code, variants}; anything else is dropped (pure).
     *
     * @return list<array{collection: int, code: string, variants: string, basket?: bool}>
     */
    public static function parseMapping(string $json): array
    {
        $list = json_decode($json, true);
        $out = [];
        foreach (is_array($list) ? $list : [] as $entry) {
            $id = is_array($entry) && is_scalar($entry['collection'] ?? null) ? (int) $entry['collection'] : 0;
            if ($id <= 0 || isset($out[$id])) {
                continue;
            }
            $key = fn (string $k): string => is_string($entry[$k] ?? null) && preg_match('/^[a-z0-9_]{1,40}$/D', $entry[$k]) === 1 ? $entry[$k] : '';
            $out[$id] = ['collection' => $id, 'code' => $key('code'), 'variants' => $key('variants')]
                + (is_bool($entry['basket'] ?? null) ? ['basket' => $entry['basket']] : []); // 3.44 review M1: offered in the enquiry basket (none = only with public item pages)
            if (count($out) >= self::MAPPED_MAX) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * 3.42: saves the mapping (administrators, Quotes → Settings): only collections that exist and are not products
     * collections already, a code field of a text or number type, a variants field of the variants or longer-text type.
     * One change-log line. Returns what was stored.
     *
     * @param list<array{collection: int, code?: string, variants?: string, basket?: bool}> $entries
     * @return list<array{collection: int, code: string, variants: string, basket?: bool}>
     */
    public static function saveMapping(App $app, array $entries): array
    {
        $db = $app->db();
        $collections = array_column(Collections::all($db), null, 'idk');
        $clean = [];
        foreach (self::parseMapping((string) json_encode($entries)) as $e) {
            $c = $collections[$e['collection']] ?? null;
            if ($c === null || Products::fields($c) !== null) {
                continue;
            }
            $options = self::mappableFields($c);
            $clean[] = ['collection' => $e['collection'], 'code' => in_array($e['code'], array_column($options['code'], 'key'), true) ? $e['code'] : '',
                'variants' => in_array($e['variants'], array_column($options['variants'], 'key'), true) ? $e['variants'] : ''] + (isset($e['basket']) ? ['basket' => $e['basket']] : []);
        }
        $app->settings()->set(self::MAPPING_SETTING, $clean === [] ? '' : (string) json_encode($clean, JSON_UNESCAPED_UNICODE));
        self::$codeMemo = null;
        self::$mappingMemo = null;
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'settings', t('Collections in the price list: %d', count($clean)));

        return $clean;
    }

    /**
     * 3.42: the fields of a collection that can be its code (short text, number) and its variants (variants, longer text).
     *
     * @param array<string, mixed> $collection a row of Collections::all (pole decoded)
     * @return array{code: list<array{key: string, label: string}>, variants: list<array{key: string, label: string}>}
     */
    public static function mappableFields(array $collection): array
    {
        $out = ['code' => [], 'variants' => []];
        foreach ((array) ($collection['pole'] ?? []) as $f) {
            $key = (string) ($f['klic'] ?? '');
            $type = (string) ($f['typ'] ?? '');
            foreach (['code' => self::CODE_TYPES, 'variants' => self::VARIANT_TYPES] as $role => $types) {
                if ($key !== '' && in_array($type, $types, true)) {
                    $out[$role][] = ['key' => $key, 'label' => (string) ($f['popisek'] ?? $key)];
                }
            }
        }

        return $out;
    }

    /** @var array{0: int, 1: array<int, array{collection: int, code: string, variants: string, basket?: bool}>, 2: bool}|null mapping() by collection for one database, and whether Quotes is on (mappedFields) */
    private static ?array $mappingMemo = null;

    /**
     * 3.44: the code and variants fields of a collection an administrator mapped to the price list – not one made from the
     * products preset (Builder\Products::fields covers those) – or null. The site's pages ask for every item of a list, so
     * the mapping is read once per request; saveMapping() forgets it.
     *
     * @param array<string, mixed> $collection idk, preset, pole (decoded)
     * @return array{code: string, variants: string}|null
     */
    public static function mappedFields(Db $db, array $collection): ?array
    {
        if (($collection['preset'] ?? '') === 'products' || (int) ($collection['idk'] ?? 0) <= 0) {
            return null;
        }
        if (self::$mappingMemo === null || self::$mappingMemo[0] !== spl_object_id($db)) {
            $extensions = (string) ($db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'extensions'") ?? '');
            self::$mappingMemo = [spl_object_id($db), array_column(self::mapping($db), null, 'collection'), in_array('quotes', explode(',', $extensions), true)];
        }
        // 3.44 review M1: only while Quotes is on, and only a collection offered in the basket – by default one with public item
        // pages (detail); otherwise ?product=<collection>/<item> would list the names of an internal-only list to any visitor
        $entry = self::$mappingMemo[1][(int) $collection['idk']] ?? null;
        if (!self::$mappingMemo[2] || $entry === null || !self::offeredInBasket($entry, $collection)) {
            return null;
        }
        $fields = self::fieldsOf($collection, self::$mappingMemo[1]);

        return $fields === null || $fields['preset'] ? null : ['code' => $fields['code'], 'variants' => $fields['variants']];
    }

    /**
     * 3.44 review M1: is a mapped collection offered in the enquiry basket – its own choice, by default only with public item pages?
     *
     * @param array{basket?: bool} $entry
     * @param array<string, mixed> $collection
     */
    public static function offeredInBasket(array $entry, array $collection): bool
    {
        return $entry['basket'] ?? (int) ($collection['detail'] ?? 0) === 1;
    }

    /**
     * 3.44 (N163): the labels of the basket fields of the form an enquiry was sent with – from its PUBLISHED build, by the
     * enquiry's source, element and page (the site version of an item template); [] when the form or its basket is gone.
     * Kept as the one Core door to Builder\Products (3.60): Core\QuoteIntake calls it here and stays below the Builder layer.
     *
     * @return list<string>
     */
    public static function basketLabels(Db $db, string $source, string $element, string $page): array
    {
        return Products::basketLabels($db, $source, $element, $page);
    }

    /**
     * 3.44 (N168 b): the warning after an item's address changed while it has a price and its address is its code in the
     * price list (a collection mapped without a code field, or its code field empty) – a later price import by code would
     * reach the item now at the old address. null when nothing changed, the item has no price or a code of its own.
     */
    public static function addressChangeWarning(Db $db, int $itemId, string $before, string $after): ?string
    {
        if ($before === '' || $before === $after) {
            return null;
        }
        $item = self::item($db, $itemId);
        if ($item === null || !$item['product'] || $item['code'] !== mb_substr($after, 0, self::CODE_MAX)) {
            return null;
        }
        try {
            $priced = $db->value('SELECT 1 FROM {prices} WHERE item_id = ? LIMIT 1', [$itemId]) !== null;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null; // before migration 0123
        }

        return $priced ? t('This item has an internal price and its address is its code in the price list: the code changed from “%s” to “%s”. Check the codes in the CSV files you import.', $before, $after) : null;
    }

    /**
     * One item of any collection, not in the trash, with its code and variants (when its collection is a products one;
     * an item of a mapped collection without a code field has its address – or #id – as its code, 3.42). "product" says
     * whether its collection is a products collection.
     *
     * @return array{idp: int, idk: int, name: string, slug: string, language: string, visible: bool, code: string, variants: list<array{name: string, code: string}>, product: bool}|null
     */
    public static function item(Db $db, int $itemId): ?array
    {
        $row = $itemId > 0 ? $db->one('SELECT p.idp, p.idk, p.nazev, p.seo_link, p.jazyk, p.zobrazit, p.data, k.preset, k.pole FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.idp = ? AND p.smazano IS NULL', [$itemId]) : null;
        if ($row === null) {
            return null;
        }

        return self::itemRow($row, ($row['preset'] ?? '') === 'products' ? [] : array_column(self::mapping($db), null, 'collection'));
    }

    /**
     * 3.42: every item of a collection not in the trash, as item() gives it – the default language first, then by id.
     *
     * @return list<array{idp: int, idk: int, name: string, slug: string, language: string, visible: bool, code: string, variants: list<array{name: string, code: string}>, product: bool}>
     */
    public static function itemsOf(Db $db, int $idk): array
    {
        $mapped = array_column(self::mapping($db), null, 'collection');

        return array_map(fn (array $r): array => self::itemRow($r, $mapped), $db->all("SELECT p.idp, p.idk, p.nazev, p.seo_link, p.jazyk, p.zobrazit, p.data, k.preset, k.pole FROM {kolekce_polozky} p"
            . " JOIN {kolekce} k ON k.idk = p.idk WHERE p.idk = ? AND p.smazano IS NULL ORDER BY p.jazyk = '' DESC, p.idp", [$idk]));
    }

    /**
     * The price of a product (or of one of its variants) in a price list ($priceListId 0 = the default list; none yet =
     * null): the row of the item and variant; for a variant without its own price, the product's (matched "product"); then
     * the item's default-language counterpart – the same collection and address (matched "translation"); then, by code
     * (matched "code"), an own row of the list or an item with the same product code – for a variant its row of the same
     * variant. 4.1.2: a variant's code alone never matches another product (sizes like M repeat). null = no price.
     *
     * @return array{id: int, price_list_id: int, currency: string, item_id: ?int, variant_code: string, code: string, label: string, unit_price: string, minor: int, unit: string, vat_rate: ?string, note: string, updated_at: string, matched: string}|null
     */
    public static function forItem(Db $db, int $itemId, string $variantCode = '', int $priceListId = 0): ?array
    {
        try {
            $listId = $priceListId > 0 ? $priceListId : (int) $db->value('SELECT id FROM {price_lists} WHERE is_default = 1 ORDER BY archived_at IS NOT NULL, id LIMIT 1');
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null; // before migration 0123
        }
        $item = self::item($db, $itemId);
        if ($listId <= 0 || $item === null) {
            return null;
        }
        $candidates = [[$item['idp'], 'item']];
        if ($item['language'] !== '') {
            $original = $db->value("SELECT idp FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND jazyk = '' AND smazano IS NULL LIMIT 1", [$item['idk'], $item['slug']]);
            if ($original !== null) {
                $candidates[] = [(int) $original, 'translation'];
            }
        }
        foreach ($candidates as [$id, $how]) {
            foreach (array_unique([$variantCode, '']) as $variant) {
                $row = $db->one('SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.price_list_id = ? AND p.item_id = ? AND p.variant_code = ?',
                    [$listId, $id, $variant]);
                if ($row !== null) {
                    return self::priceRow($row, $how === 'item' && $variant !== $variantCode ? 'product' : $how);
                }
            }
        }
        if ($item['code'] !== '') {
            // p.code is the code at the time of saving, so the item of each row is asked for the code it has now
            $mapped = array_column(self::mapping($db), null, 'collection');
            foreach ($db->all('SELECT p.*, l.currency, i.idp, i.idk, i.nazev, i.seo_link, i.jazyk, i.zobrazit, i.data, k.preset, k.pole FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id'
                . ' JOIN {kolekce_polozky} i ON i.idp = p.item_id JOIN {kolekce} k ON k.idk = i.idk WHERE p.price_list_id = ? AND '
                . ($variantCode !== '' ? 'p.variant_code = ?' : "p.code = ? AND p.variant_code IN ('', p.code)") . " ORDER BY p.variant_code <> '', i.smazano IS NOT NULL, p.id",
                [$listId, $variantCode !== '' ? $variantCode : $item['code']]) as $row) {
                if (mb_strtolower(self::itemRow($row, $mapped)['code']) === mb_strtolower($item['code'])) {
                    return self::priceRow($row, 'code');
                }
            }
        }
        $code = $variantCode !== '' ? $variantCode : $item['code'];
        $row = $code !== '' ? self::ownRow($db, $listId, $code) : null;

        return $row === null ? null : self::priceRow($row, 'code');
    }

    /** The own row of a list (not a product) with this code, with the list's currency. @return array<string, mixed>|null */
    private static function ownRow(Db $db, int $priceListId, string $code): ?array
    {
        return $db->one('SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.price_list_id = ? AND p.item_id IS NULL AND p.code = ? ORDER BY p.id LIMIT 1',
            [$priceListId, $code]);
    }

    /**
     * A row of a price list by its code: an own row first, then the row of the product or variant the code names
     * (findCode, 4.1.2); for a product without a price of its own also its variant with the same code. A code no product
     * has any more finds the row saved with it.
     *
     * @return array{id: int, price_list_id: int, currency: string, item_id: ?int, variant_code: string, code: string, label: string, unit_price: string, minor: int, unit: string, vat_rate: ?string, note: string, updated_at: string, matched: string}|null
     */
    public static function byCode(Db $db, int $priceListId, string $code): ?array
    {
        $code = trim($code);
        if ($code === '' || $priceListId <= 0) {
            return null;
        }
        $row = self::ownRow($db, $priceListId, $code);
        $named = $row === null ? self::findCode($db, $code) : null;
        if ($row === null && ($named !== null || !self::isSharedVariant($db, $code))) {
            $select = 'SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.price_list_id = ?';
            $row = $named === null
                ? $db->one($select . ' AND (p.code = ? OR p.variant_code = ?) ORDER BY p.variant_code = ?, p.id LIMIT 1', [$priceListId, $code, $code, $code])
                : $db->one($select . " AND p.item_id = ? AND p.variant_code IN (?, ?) ORDER BY p.variant_code <> '' LIMIT 1",
                    [$priceListId, $named['item_id'], $named['variant_code'], self::namesOnly($db, $code, $named['item_id'], $named['variant_code']) ? $named['variant_code'] : $code]);
        }

        return $row === null ? null : self::priceRow($row, 'code');
    }

    /**
     * Finds the product a code names: the item whose code field or one of whose variants has it, in a products collection
     * (a variant code that several products share names none of them, 4.1.2).
     *
     * @return array{item_id: int, variant_code: string}|null
     */
    public static function findCode(Db $db, string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        return self::codeIndex($db)[mb_strtolower($code)] ?? null;
    }

    /**
     * 4.1.2: the variant a product's code and a variant's code name together; by the variant's code alone (given twice)
     * when one product has it. null = no such variant.
     *
     * @return array{item_id: int, variant_code: string}|null
     */
    public static function findPair(Db $db, string $code, string $variant): ?array
    {
        ['pairs' => $pairs, 'variants' => $variants] = self::codes($db);
        [$owner, $key] = [mb_strtolower(trim($code)), mb_strtolower(trim($variant))];

        return $pairs[$owner][$key] ?? ($owner === $key ? $variants[$key] ?? null : null);
    }

    /**
     * 4.1.2: does the code say exactly this product (variant '') or variant, and nothing else? Not when another product or
     * several variants have it, nor when the product and one of its own variants do – a list then offers the item instead.
     */
    public static function namesOnly(Db $db, string $code, int $itemId, string $variant): bool
    {
        $key = mb_strtolower(trim($code));
        ['index' => $index, 'pairs' => $pairs] = self::codes($db);

        return ($index[$key] ?? null) === ['item_id' => $itemId, 'variant_code' => $variant] && ($variant !== '' || !isset($pairs[$key][$key]));
    }

    /** 4.1.2: do variants of several products have this code (M, L…)? Then only the product with it says which is meant. */
    public static function isSharedVariant(Db $db, string $code): bool
    {
        return isset(self::codes($db)['shared'][mb_strtolower(trim($code))]);
    }

    /**
     * Every code that names one product: lower-case code => [item, variant code ('' = the product's own code)]. The first
     * item with a code wins (the default language before a translation) and a product's own code before a variant's; a
     * variant code of several products is not here (4.1.2, isSharedVariant).
     *
     * @return array<string, array{item_id: int, variant_code: string}>
     */
    public static function codeIndex(Db $db): array
    {
        return self::codes($db)['index'];
    }

    /**
     * The codes of the products read once: index (codeIndex), variants (variant codes of one product, also those that are a
     * product's own code), shared (variant codes of several products) and pairs (the product code, then the variant code). Two items are one product when they share the product code, or the collection
     * and address (a translation).
     *
     * @return array{index: array<string, array{item_id: int, variant_code: string}>, variants: array<string, array{item_id: int, variant_code: string}>, shared: array<string, true>, pairs: array<string, array<string, array{item_id: int, variant_code: string}>>}
     */
    private static function codes(Db $db): array
    {
        if (self::$codeScope > 0 && self::$codeMemo !== null) {
            return self::$codeMemo;
        }
        $products = $variants = $owners = $shared = $pairs = [];
        foreach (self::productCollections($db) as $c) {
            if (!self::hasCodes($c)) {
                continue;
            }
            foreach ($db->all("SELECT idp, seo_link, data FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL ORDER BY jazyk = '' DESC, idp", [$c['idk']]) as $r) {
                $data = json_decode((string) $r['data'], true) ?: [];
                $own = mb_strtolower(self::codeOf($c, $data, (string) $r['seo_link'], (int) $r['idp']));
                $address = $c['idk'] . '/' . ((string) $r['seo_link'] !== '' ? $r['seo_link'] : '#' . $r['idp']);
                if ($own !== '') {
                    $products[$own] ??= ['item_id' => (int) $r['idp'], 'variant_code' => ''];
                }
                foreach ($c['variants'] !== '' ? Products::variants((string) ($data[$c['variants']] ?? '')) : [] as $v) {
                    if ($v['code'] === '') {
                        continue;
                    }
                    $key = mb_strtolower($v['code']);
                    $hit = ['item_id' => (int) $r['idp'], 'variant_code' => $v['code']];
                    if ($own !== '') {
                        $pairs[$own][$key] ??= $hit;
                    }
                    $variants[$key] ??= $hit;
                    $owners[$key] ??= [$own, $address];
                    if ($owners[$key][1] !== $address && ($own === '' || $owners[$key][0] !== $own)) {
                        $shared[$key] = true;
                    }
                }
            }
        }
        $variants = array_diff_key($variants, $shared);
        $codes = ['index' => $products + $variants, 'variants' => $variants, 'shared' => $shared, 'pairs' => $pairs];
        if (self::$codeScope > 0) {
            self::$codeMemo = $codes;
        }

        return $codes;
    }

    /** @var array{index: array<string, array{item_id: int, variant_code: string}>, variants: array<string, array{item_id: int, variant_code: string}>, shared: array<string, true>, pairs: array<string, array<string, array{item_id: int, variant_code: string}>>}|null codes() inside withCodeIndex() */
    private static ?array $codeMemo = null;

    private static int $codeScope = 0;

    /**
     * 3.42 review M1: runs $work with codeIndex() built at most once – every findCode() inside reads the same index
     * (an enquiry, a quote's lines, a batch of prices). The index is forgotten when the outermost call ends, so nothing
     * saved later in the request (an item's code, the mapping) can be read stale; nothing inside may change codes.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function withCodeIndex(callable $work): mixed
    {
        self::$codeScope++;
        try {
            return $work();
        } finally {
            if (--self::$codeScope === 0) {
                self::$codeMemo = null;
            }
        }
    }

    /* ---------- saving ---------- */

    /**
     * Saves one price of a list and returns what it was and what it is (the previous values let a wrong batch be put back).
     * $row: item_id (a product) or code (an own row; with label to create one), variant_code, unit_price (null or '' =
     * remove the price), unit, vat_rate ('' or null = the default rate), note. A product row takes the product's (or the
     * variant's) current code. The change log names the item or the code – never an amount.
     *
     * @param array<string, mixed> $row
     * @return array{action: 'created'|'changed'|'removed'|'unchanged', before: ?array<string, mixed>, after: ?array<string, mixed>}
     * @throws \DomainException with a translated reason; nothing is saved
     */
    public static function save(App $app, int $priceListId, array $row, int $byUserId, bool $log = true): array
    {
        $db = $app->db();
        $list = self::priceList($db, $priceListId) ?? throw new \DomainException(t('The price list does not exist.'));
        $itemId = (int) (is_scalar($row['item_id'] ?? null) ? $row['item_id'] : 0);
        $variant = self::line($row['variant_code'] ?? '', self::CODE_MAX);
        if ($itemId > 0) {
            $item = self::item($db, $itemId) ?? throw new \DomainException(t('The product does not exist.'));
            if ($variant !== '' && !in_array($variant, array_column($item['variants'], 'code'), true)) {
                throw new \DomainException(t('The product has no variant with the code %s.', $variant));
            }
            $code = $variant !== '' ? $variant : $item['code'];
            $where = ['price_list_id' => $list['id'], 'item_id' => $itemId, 'variant_code' => $variant];
            $existing = $db->one('SELECT * FROM {prices} WHERE price_list_id = ? AND item_id = ? AND variant_code = ?', [$list['id'], $itemId, $variant]);
            $label = '';
            $what = t('item #%d', $itemId) . ($variant !== '' ? ' (' . $variant . ')' : '');
        } else {
            $code = self::line($row['code'] ?? '', self::CODE_MAX);
            if ($code === '') {
                throw new \DomainException(t('An own row needs a code.'));
            }
            $existing = $db->one('SELECT * FROM {prices} WHERE price_list_id = ? AND item_id IS NULL AND code = ?', [$list['id'], $code]);
            $label = array_key_exists('label', $row) ? self::line($row['label'], self::LABEL_MAX) : (string) ($existing['label'] ?? '');
            if ($existing === null && $label === '') {
                throw new \DomainException(t('An own row needs a name.'));
            }
            $where = null;
            $what = $code;
        }
        $before = $existing === null ? null : self::priceRow($existing + ['currency' => $list['currency']], 'item');
        $price = Money::parse($row['unit_price'] ?? null);
        if ($price === null) {
            if ($existing === null) {
                return ['action' => 'unchanged', 'before' => null, 'after' => null];
            }
            $db->delete('prices', ['id' => (int) $existing['id']]);
            if ($log) {
                \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price', t('Internal price removed: %s', $what));
            }

            return ['action' => 'removed', 'before' => $before, 'after' => null];
        }
        $vat = array_key_exists('vat_rate', $row) ? $row['vat_rate'] : ($existing['vat_rate'] ?? null);
        $data = ['code' => $code, 'label' => $label, 'unit_price' => Money::toDecimal($price),
            'unit' => array_key_exists('unit', $row) ? self::line($row['unit'], self::UNIT_MAX) : (string) ($existing['unit'] ?? ''),
            'vat_rate' => $vat === null || (is_string($vat) && trim($vat) === '') ? null : Money::percentText(Money::percent($vat)),
            'note' => array_key_exists('note', $row) ? self::line($row['note'], self::NOTE_MAX) : (string) ($existing['note'] ?? '')];
        if ($existing !== null) {
            $same = Money::fromDecimal($existing['unit_price']) === $price && (string) $existing['code'] === $data['code'] && (string) $existing['label'] === $data['label']
                && (string) $existing['unit'] === $data['unit'] && ($existing['vat_rate'] === null ? null : Money::percentText((int) Money::fromDecimal($existing['vat_rate']))) === $data['vat_rate']
                && (string) $existing['note'] === $data['note'];
            if ($same) {
                return ['action' => 'unchanged', 'before' => $before, 'after' => $before];
            }
            $db->update('prices', $data + ['updated_at' => Clock::now(), 'updated_by' => $byUserId > 0 ? $byUserId : null], ['id' => (int) $existing['id']]);
            $id = (int) $existing['id'];
            $action = 'changed';
        } else {
            $id = $db->insert('prices', ($where ?? ['price_list_id' => $list['id'], 'item_id' => null, 'variant_code' => '']) + $data + ['updated_at' => Clock::now(), 'updated_by' => $byUserId > 0 ? $byUserId : null]);
            $action = 'created';
        }
        if ($log) {
            \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price', t('Internal price changed: %s', $what));
        }
        $after = $db->one('SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.id = ?', [$id]);

        return ['action' => $action, 'before' => $before, 'after' => $after === null ? null : self::priceRow($after, 'item')];
    }

    /**
     * The prices of the items in a list: item id => variant code ('' = the product) => row.
     *
     * @param list<int> $itemIds
     * @return array<int, array<string, array<string, mixed>>>
     */
    public static function ofItems(Db $db, int $priceListId, array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), fn (int $id): bool => $id > 0)));
        if ($itemIds === [] || $priceListId <= 0) {
            return [];
        }
        $out = [];
        foreach ($db->all('SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.price_list_id = ? AND p.item_id IN (' . implode(',', array_fill(0, count($itemIds), '?')) . ')',
            [$priceListId, ...$itemIds]) as $r) {
            $out[(int) $r['item_id']][(string) $r['variant_code']] = self::priceRow($r, 'item');
        }

        return $out;
    }

    /**
     * The prices of one item in every list (the box on the item form): list => variant code => row.
     *
     * @return array<int, array<string, array<string, mixed>>>
     */
    public static function ofItem(Db $db, int $itemId): array
    {
        $out = [];
        try {
            foreach ($db->all('SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.item_id = ?', [$itemId]) as $r) {
                $out[(int) $r['price_list_id']][(string) $r['variant_code']] = self::priceRow($r, 'item');
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e); // before migration 0123
        }

        return $out;
    }

    /** @return list<array<string, mixed>> the own rows of a list (not products), by code */
    public static function ownRows(Db $db, int $priceListId): array
    {
        return array_map(fn (array $r): array => self::priceRow($r, 'item'),
            $db->all('SELECT p.*, l.currency FROM {prices} p JOIN {price_lists} l ON l.id = p.price_list_id WHERE p.price_list_id = ? AND p.item_id IS NULL ORDER BY p.code', [$priceListId]));
    }

    /**
     * The grid of a price list: the products of one collection (or of all products collections) with their variants and
     * prices. Filter keys: collection (idk; 0 = all products collections), search (a word in the name or code), missing
     * (only products with a row – the product or a variant – without a price). Variants that no longer exist in the item
     * but still have a price come as "gone" rows.
     *
     * @param array{collection?: int, search?: string, missing?: bool} $filter
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, missing: int} missing = products (of the filter's collection and
     *         search) still without a price – 3.42
     */
    public static function grid(Db $db, int $priceListId, array $filter = [], int $page = 1, int $perPage = self::PAGE): array
    {
        $collections = self::productCollections($db);
        $chosen = (int) ($filter['collection'] ?? 0);
        $ids = array_column($chosen > 0 ? array_filter($collections, fn (array $c): bool => $c['idk'] === $chosen) : $collections, 'idk');
        if ($ids === []) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'missing' => 0];
        }
        $where = 'p.smazano IS NULL AND p.idk IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params = $ids;
        $search = trim((string) ($filter['search'] ?? ''));
        if ($search !== '') {
            [$sql, $words] = Db::likeWords(['p.nazev'], $search, ['p.data']);
            $where .= ' AND ' . $sql;
            array_push($params, ...$words);
        }
        $rows = [];
        $mapped = array_column(self::mapping($db), null, 'collection');
        $originals = [];
        foreach ($db->all('SELECT p.idp, p.idk, p.nazev, p.seo_link, p.jazyk, p.zobrazit, p.data, k.preset, k.pole FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE ' . $where
            . ' ORDER BY ' . $db->sortText('k.nazev') . ', p.jazyk, p.poradi, ' . $db->sortText('p.nazev') . ', p.idp', $params) as $r) {
            // 3.42: a translation collapses into its default-language item (forItem() gives it that item's price) unless it
            // has a price of its own
            $key = $r['idk'] . '/' . $r['seo_link'];
            if ((string) $r['jazyk'] === '') {
                $originals[$key] = true;
            }
            $rows[] = self::itemRow($r, $mapped) + ['collapse' => (string) $r['jazyk'] !== '' && (isset($originals[$key])
                || $db->value("SELECT 1 FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND jazyk = '' AND smazano IS NULL LIMIT 1", [$r['idk'], $r['seo_link']]) !== null)];
        }
        $prices = self::ofItems($db, $priceListId, array_column($rows, 'idp'));
        $out = [];
        $missing = 0;
        foreach ($rows as $item) {
            $own = $prices[$item['idp']] ?? [];
            if ($item['collapse'] && $own === []) {
                continue;
            }
            unset($item['collapse']);
            $lines = [['variant' => '', 'name' => '', 'code' => $item['code'], 'price' => $own[''] ?? null, 'gone' => false]];
            foreach ($item['variants'] as $v) {
                if ($v['code'] !== '') {
                    $lines[] = ['variant' => $v['code'], 'name' => $v['name'], 'code' => $v['code'], 'price' => $own[$v['code']] ?? null, 'gone' => false];
                }
            }
            foreach (array_diff(array_keys($own), array_column($lines, 'variant')) as $gone) {
                $lines[] = ['variant' => (string) $gone, 'name' => '', 'code' => (string) $gone, 'price' => $own[$gone], 'gone' => true];
            }
            $needs = array_filter($lines, fn (array $l): bool => $l['price'] === null && !$l['gone']) !== [];
            $missing += $needs ? 1 : 0;
            if (($filter['missing'] ?? false) && !$needs) {
                continue;
            }
            $out[] = $item + ['lines' => $lines];
        }
        $total = count($out);
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        $page = max(1, min($page, $pages));

        return ['rows' => array_slice($out, ($page - 1) * $perPage, $perPage), 'total' => $total, 'page' => $page, 'pages' => $pages, 'missing' => $missing];
    }

    /* ---------- CSV ---------- */

    /**
     * The whole price list as CSV (UTF-8 with BOM, semicolons – opens in a spreadsheet): CSV_COLUMNS, one row per price –
     * products by their code (the one they have now) and variant, own rows by their code and name; without products in the
     * trash, whose codes another product may have by now (4.1.2). A cell starting with = + - @ is quoted so a
     * spreadsheet never runs it. One change-log line (without amounts).
     */
    public static function exportCsv(App $app, int $priceListId): string
    {
        $db = $app->db();
        $list = self::priceList($db, $priceListId) ?? throw new \DomainException(t('The price list does not exist.'));
        $rows = $db->all('SELECT p.*, i.nazev FROM {prices} p LEFT JOIN {kolekce_polozky} i ON i.idp = p.item_id WHERE p.price_list_id = ?'
            . ' AND (p.item_id IS NULL OR i.smazano IS NULL) ORDER BY p.item_id IS NULL, i.nazev, p.item_id, p.variant_code, p.code', [$list['id']]);
        $out = [];
        $own = [];
        foreach ($rows as $r) {
            $isProduct = $r['item_id'] !== null;
            $item = $isProduct ? self::item($db, (int) $r['item_id']) : null;
            if ($isProduct && ($item === null || ($item['code'] === '' && $r['variant_code'] !== '' && !in_array((string) $r['variant_code'], array_column($item['variants'], 'code'), true)))) {
                continue; // a variant that is gone from a product without a code: the import could only find someone else's
            }
            $code = $item !== null ? $item['code'] : (string) $r['code'];
            $cells = [$code, (string) $r['variant_code'], (string) $r['unit_price'], (string) $r['unit'], $r['vat_rate'] === null ? '' : Money::short((string) $r['vat_rate']), (string) $r['note'],
                $isProduct ? (string) ($r['nazev'] ?? '') : (string) $r['label']];
            if ($isProduct) {
                $out[] = $cells;
            } else {
                $own[] = $cells;
            }
        }
        // 3.42: every product still without a price, with an empty price to fill in and import back (one with no code
        // cannot be matched by an import and is left out)
        foreach (self::grid($db, $list['id'], ['missing' => true], 1, PHP_INT_MAX)['rows'] as $item) {
            foreach ($item['lines'] as $line) {
                if ($line['price'] === null && !$line['gone'] && ($line['variant'] !== '' || $item['code'] !== '')) {
                    $out[] = [$item['code'], $line['variant'], '', '', '', '', $item['name'] . ($line['name'] !== '' ? ' – ' . $line['name'] : '')];
                }
            }
        }
        $csv = Csv::build(self::CSV_COLUMNS, [...$out, ...$own]);
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price export', t('Internal prices exported: %s', $list['name']));

        return $csv;
    }

    /**
     * The rows of an uploaded CSV: the header names the columns (CSV_COLUMNS, any order; a missing optional column keeps
     * the value saved); semicolon, comma or tab; a BOM and a leading quote of a cell are dropped.
     *
     * @return list<array<string, string>> column => value, with "line" (the line number in the file)
     * @throws \DomainException
     */
    public static function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $header = '';
        while ($lines !== [] && trim($header) === '') {
            $header = (string) array_shift($lines);
        }
        $counts = [';' => substr_count($header, ';'), ',' => substr_count($header, ','), "\t" => substr_count($header, "\t")];
        arsort($counts);
        $separator = (string) array_key_first($counts);
        $names = array_map(fn (?string $h): string => strtolower(trim((string) $h, " \t\"'")), str_getcsv($header, $separator, '"', '')); // an empty file: [null]
        if (!in_array('code', $names, true) || !in_array('price', $names, true)) {
            throw new \DomainException(t('The file needs a header with at least the columns code and price (%s).', implode(';', self::CSV_COLUMNS)));
        }
        $out = [];
        foreach ($lines as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (count($out) >= self::IMPORT_MAX) {
                throw new \DomainException(t('The file has more than %d rows – split it.', self::IMPORT_MAX));
            }
            $cells = str_getcsv($line, $separator, '"', '');
            $row = ['line' => (string) ($n + 2)];
            foreach ($names as $i => $name) {
                if (in_array($name, self::CSV_COLUMNS, true)) {
                    $value = trim((string) ($cells[$i] ?? ''));
                    $row[$name] = str_starts_with($value, "'") && preg_match('/^\'[=+\-@]/', $value) === 1 ? substr($value, 1) : $value;
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * What an import would do, row by row, without writing: each row matched to a product (by its code and variant
     * code together – 4.1.2: by the variant code alone only when the row's code is no product's and one product has it), an
     * own row of the list, or nothing ("unknown", with a reason when the code is not clear); new (no price yet), changed, the
     * same, or refused with the reason (a bad price or rate). An unknown code with a name and no variant becomes a new own
     * row, but not one that variants of several products have. A code of both an own row and a product goes by the name.
     *
     * @param list<array<string, string>> $rows from parseCsv()
     * @return array{new: int, changed: int, same: int, unknown: int, invalid: int, rows: list<array<string, mixed>>}
     */
    public static function importPreview(Db $db, int $priceListId, array $rows): array
    {
        ['index' => $index, 'variants' => $variants, 'shared' => $shared, 'pairs' => $pairs] = self::codes($db);
        $counts = ['new' => 0, 'changed' => 0, 'same' => 0, 'unknown' => 0, 'invalid' => 0];
        $planned = [];
        foreach ($rows as $row) {
            $code = trim($row['code'] ?? '');
            $variant = trim($row['variant'] ?? '');
            $name = trim($row['name'] ?? '');
            $owner = mb_strtolower($code);
            $key = mb_strtolower($variant);
            $target = null;
            $reason = '';
            if ($variant !== '') {
                $named = $owner !== $key && ($index[$owner]['variant_code'] ?? null) === ''; // the row's code is a product's: only that product's variant
                $target = $pairs[$owner][$key] ?? ($named ? null : $variants[$key] ?? null);
                $reason = $target === null && !$named && isset($shared[$key]) ? t('several products have a variant with this code – fill in the code of the product too') : '';
            } elseif ($code !== '') {
                $own = self::ownRow($db, $priceListId, $code);
                $target = $hit = $index[$owner] ?? null;
                if ($own !== null) {
                    $target = ['own' => $code];
                    if ($hit !== null && $hit['variant_code'] === '' && $name !== '') {
                        $isProduct = $name === (self::item($db, $hit['item_id'])['name'] ?? '');
                        $isOwn = $name === (string) $own['label'];
                        $target = $isProduct === $isOwn ? null : ($isProduct ? $hit : $target);
                        $reason = $target === null ? t('a product and an own row have this code and the name does not say which is meant') : '';
                    }
                } elseif ($hit === null && isset($shared[$owner])) {
                    $reason = t('several products have a variant with this code – fill in the code of the product too');
                } elseif ($hit === null && $name !== '') {
                    $target = ['own' => $code, 'label' => $name];
                }
            }
            $status = 'unknown';
            if ($target !== null) {
                try {
                    $price = Money::parse($row['price'] ?? '');
                    if (isset($row['vat']) && trim($row['vat']) !== '') {
                        Money::percent($row['vat']);
                    }
                    $existing = isset($target['own'])
                        ? $db->one('SELECT * FROM {prices} WHERE price_list_id = ? AND item_id IS NULL AND code = ?', [$priceListId, $target['own']])
                        : $db->one('SELECT * FROM {prices} WHERE price_list_id = ? AND item_id = ? AND variant_code = ?', [$priceListId, $target['item_id'], $target['variant_code']]);
                    $vat = isset($row['vat']) ? (trim($row['vat']) === '' ? null : Money::percentText(Money::percent($row['vat']))) : false;
                    $same = $existing !== null && $price !== null && Money::fromDecimal($existing['unit_price']) === $price
                        && (!isset($row['unit']) || (string) $existing['unit'] === $row['unit']) && (!isset($row['note']) || (string) $existing['note'] === $row['note'])
                        && ($vat === false || ($existing['vat_rate'] === null ? null : Money::percentText((int) Money::fromDecimal($existing['vat_rate']))) === $vat);
                    $status = match (true) {
                        $price === null => $existing === null ? 'same' : 'changed',
                        $existing === null => 'new',
                        $same => 'same',
                        default => 'changed',
                    };
                } catch (\DomainException $e) {
                    $status = 'invalid';
                    $reason = $e->getMessage();
                }
            }
            $counts[$status]++;
            $planned[] = ['line' => (int) ($row['line'] ?? 0), 'code' => $code, 'variant' => $variant, 'price' => (string) ($row['price'] ?? ''), 'status' => $status, 'reason' => $reason,
                'target' => $target, 'row' => $row];
        }

        return $counts + ['rows' => $planned];
    }

    /**
     * Writes an import that importPreview() planned: the new and changed rows (an empty price removes the row); unknown
     * and refused rows are skipped. One change-log line with the counts – never an amount.
     *
     * @param list<array<string, string>> $rows from parseCsv()
     * @return array{saved: int, removed: int, skipped: int}
     */
    public static function import(App $app, int $priceListId, array $rows, int $byUserId): array
    {
        $db = $app->db();
        $list = self::priceList($db, $priceListId) ?? throw new \DomainException(t('The price list does not exist.'));
        $plan = self::importPreview($db, $list['id'], $rows);
        $result = ['saved' => 0, 'removed' => 0, 'skipped' => 0];
        $db->transaction(function () use ($app, $list, $plan, $byUserId, &$result): void {
            foreach ($plan['rows'] as $p) {
                if (!in_array($p['status'], ['new', 'changed'], true) || !is_array($p['target'])) {
                    $result['skipped'] += $p['status'] === 'same' ? 0 : 1;
                    continue;
                }
                $row = $p['row'];
                $values = ['unit_price' => $row['price'] ?? ''] + array_filter(['unit' => $row['unit'] ?? null, 'vat_rate' => $row['vat'] ?? null, 'note' => $row['note'] ?? null], fn (mixed $v): bool => $v !== null);
                $values += isset($p['target']['own']) ? ['code' => $p['target']['own']] + (isset($p['target']['label']) ? ['label' => $p['target']['label']] : [])
                    : ['item_id' => $p['target']['item_id'], 'variant_code' => $p['target']['variant_code']];
                $done = self::save($app, $list['id'], $values, $byUserId, false);
                $result[$done['action'] === 'removed' ? 'removed' : 'saved'] += in_array($done['action'], ['created', 'changed', 'removed'], true) ? 1 : 0;
            }
        });
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'price import', t('Internal prices imported into %1$s: %2$d saved, %3$d removed, %4$d skipped', $list['name'], $result['saved'], $result['removed'], $result['skipped']));

        return $result;
    }

    /**
     * Removes the prices of items that left the trash for good (Collections: "Delete permanently" and the trash clean-up).
     *
     * @param list<int> $itemIds
     */
    public static function forgetItems(Db $db, array $itemIds): int
    {
        $itemIds = array_values(array_filter(array_map('intval', $itemIds), fn (int $id): bool => $id > 0));
        if ($itemIds === []) {
            return 0;
        }
        try {
            return $db->run('DELETE FROM {prices} WHERE item_id IN (' . implode(',', array_fill(0, count($itemIds), '?')) . ')', $itemIds)->rowCount();
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0; // before migration 0123
        }
    }

    /* ---------- VAT ---------- */

    /** The default VAT rate as "21.00", or null while the administrator has not set it. */
    public static function defaultVatRate(Settings $s): ?string
    {
        $raw = trim($s->get('quote_vat_rate'));
        if ($raw === '') {
            return null;
        }
        try {
            return Money::percentText(Money::percent($raw));
        } catch (\DomainException) {
            return null; // a damaged setting – the settings screen refuses it
        }
    }

    /**
     * The rates offered on a line: the short list of the settings with the default rate, as "21.00", highest first.
     *
     * @return list<string>
     */
    public static function vatRates(Settings $s): array
    {
        $rates = [];
        foreach (preg_split('/[\s,;]+/', $s->get('quote_vat_rates')) ?: [] as $raw) {
            try {
                if (trim($raw) !== '') {
                    $rates[] = Money::percentText(Money::percent($raw));
                }
            } catch (\DomainException) {
                continue;
            }
        }
        $default = self::defaultVatRate($s);
        if ($default !== null) {
            $rates[] = $default;
        }
        $rates = array_values(array_unique($rates));
        usort($rates, fn (string $a, string $b): int => (int) Money::fromDecimal($b) <=> (int) Money::fromDecimal($a));

        return $rates;
    }

    /* ---------- helpers ---------- */

    private static function hasRight(Db $db, int $userId, string $ident): bool
    {
        return $userId > 0 && $db->value('SELECT 1 FROM {uzivatele} u WHERE idu = ? AND blokovat = 0 AND (admin = ? OR EXISTS (SELECT 1 FROM {uzivatele_prava} p WHERE p.fk_id_user = u.idu AND p.ident_modulu = ?))',
            [$userId, Auth::ADMIN, $ident]) !== null;
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, name: string, currency: string, is_default: bool, note: string, archived_at: ?string, prices: int}
     */
    private static function listRow(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'currency' => (string) $r['currency'], 'is_default' => (bool) $r['is_default'], 'note' => (string) $r['note'],
            'archived_at' => $r['archived_at'] === null ? null : (string) $r['archived_at'], 'prices' => (int) ($r['prices'] ?? 0)];
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, price_list_id: int, currency: string, item_id: ?int, variant_code: string, code: string, label: string, unit_price: string, minor: int, unit: string, vat_rate: ?string, note: string, updated_at: string, matched: string}
     */
    private static function priceRow(array $r, string $matched): array
    {
        $minor = (int) Money::fromDecimal($r['unit_price']);

        return ['id' => (int) $r['id'], 'price_list_id' => (int) $r['price_list_id'], 'currency' => (string) ($r['currency'] ?? ''), 'item_id' => $r['item_id'] === null ? null : (int) $r['item_id'],
            'variant_code' => (string) $r['variant_code'], 'code' => (string) $r['code'], 'label' => (string) $r['label'], 'unit_price' => Money::toDecimal($minor), 'minor' => $minor,
            'unit' => (string) $r['unit'], 'vat_rate' => $r['vat_rate'] === null ? null : Money::percentText((int) Money::fromDecimal($r['vat_rate'])), 'note' => (string) $r['note'],
            'updated_at' => (string) $r['updated_at'], 'matched' => $matched];
    }

    /**
     * The code and variants fields of a collection when it is a products collection (the preset, or mapped – 3.42), null
     * otherwise. A mapped collection without a code field takes the item's address as its code (codeOf).
     *
     * @param array<string, mixed> $collection idk, preset, pole (decoded)
     * @param array<int, array{collection: int, code: string, variants: string}> $mapped mapping() by collection
     * @return array{code: string, variants: string, preset: bool}|null
     */
    private static function fieldsOf(array $collection, array $mapped): ?array
    {
        $fields = Products::fields($collection);
        if ($fields !== null) {
            return ['code' => $fields['code'], 'variants' => $fields['variants'], 'preset' => true];
        }
        $entry = $mapped[(int) ($collection['idk'] ?? 0)] ?? null;
        if ($entry === null) {
            return null;
        }
        $options = self::mappableFields($collection);
        $code = in_array($entry['code'], array_column($options['code'], 'key'), true) ? $entry['code'] : '';

        return ['code' => $code, 'variants' => in_array($entry['variants'], array_column($options['variants'], 'key'), true) ? $entry['variants'] : '', 'preset' => false];
    }

    /** Does a products collection give its items codes (a code field, variants, or the address of a mapped one)? @param array<string, mixed> $c */
    private static function hasCodes(array $c): bool
    {
        return $c['code'] !== '' || $c['variants'] !== '' || !$c['preset'];
    }

    /**
     * The code of an item: its code field; for a mapped collection without one or with it empty (3.42) its address, or
     * "#id" without one.
     *
     * @param array<string, mixed> $c a row of productCollections() or fieldsOf()
     * @param array<string, mixed> $data the item's values
     */
    private static function codeOf(array $c, array $data, string $slug, int $idp): string
    {
        $own = $c['code'] !== '' ? mb_substr(trim((string) ($data[$c['code']] ?? '')), 0, self::CODE_MAX) : '';

        return $own !== '' || $c['preset'] ? $own : mb_substr($slug !== '' ? $slug : '#' . $idp, 0, self::CODE_MAX);
    }

    /**
     * @param array<string, mixed> $r an item row joined with its collection's preset and fields
     * @param array<int, array{collection: int, code: string, variants: string}> $mapped mapping() by collection
     * @return array{idp: int, idk: int, name: string, slug: string, language: string, visible: bool, code: string, variants: list<array{name: string, code: string}>, product: bool}
     */
    private static function itemRow(array $r, array $mapped): array
    {
        $fields = self::fieldsOf(['idk' => (int) $r['idk'], 'preset' => (string) $r['preset'], 'pole' => json_decode((string) $r['pole'], true) ?: []], $mapped);
        $data = json_decode((string) $r['data'], true) ?: [];
        $variants = $fields !== null && $fields['variants'] !== '' ? array_map(fn (array $v): array => ['name' => $v['name'], 'code' => $v['code']], Products::variants((string) ($data[$fields['variants']] ?? ''))) : [];

        return ['idp' => (int) $r['idp'], 'idk' => (int) $r['idk'], 'name' => (string) $r['nazev'], 'slug' => (string) $r['seo_link'], 'language' => (string) $r['jazyk'], 'visible' => (bool) $r['zobrazit'],
            'code' => $fields !== null ? self::codeOf($fields, $data, (string) $r['seo_link'], (int) $r['idp']) : '', 'variants' => $variants, 'product' => $fields !== null];
    }

    /** One line of plain text, at most $max characters (tags and control characters out). */
    private static function line(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($text))), 0, $max);
    }
}
