<?php

declare(strict_types=1);

namespace Kaleta\Core;

use Kaleta\Admin\Modules\Media;
use Kaleta\Admin\Modules\Pages;
use Kaleta\Builder\CollectionCategories;
use Kaleta\Builder\Presets;

/**
 * Import from WordPress: pages, posts (→ news), categories, tags, redirects from old URLs and (separately) images.
 * Comments are not carried over – a company site does not have them.
 *
 * How it holds together:
 *  - The file is read as a stream (Core\WpFile) and the work is done IN BATCHES – at most BATCH posts or SECONDS seconds per request,
 *    so that the import survives the time limits of shared hosting. Where it stopped (which <item>) is kept in the state file
 *    storage/import/stav-<hash>.json; the next request continues from there.
 *  - The table ka_import_mapa remembers which foreign record became which of ours. So the same file can be run again without
 *    duplicates (an already converted news item is skipped and later edits are not overwritten) and images are not downloaded twice.
 *  - There are three passes: preview (only counts, does not touch the database), content import and – only on explicit request –
 *    downloading images.
 *  - No accounts are created: a news item belongs to whoever runs the import – or, when the WordPress author's e-mail is the
 *    e-mail of an existing user here (or the options map the author to a user), to that user (3.6). News items have no
 *    free-text author, so the WordPress name itself is not kept; the summary says so.
 *  - Imported news items are "announced" right away – hundreds of old texts must not trigger the webhook or IndexNow.
 *  - Navigation menus (3.6) are collected while the file is read and built when the content is in, so their links point to
 *    the new addresses; they go to the draft look (Core\Look) and change the site only when the look is published.
 *  - The option "skryte" (always on over MCP, 3.6) brings everything in hidden: news as drafts, pages and items hidden.
 *  - The admin (Admin\Modules\Transfer) and MCP (import_wordpress) share one code path: options(), run(), advance() and summary().
 *  - A multilingual site (3.9, Polylang or WPML – Core\WpLanguages): each post, page, item and category goes to its language
 *    version (the site's default language = the main one; a missing version is added), translations point to their
 *    original in the default language (preklad_z; collection items share the original's address), menus go to the
 *    language of what they link to, and old /en/… and ?lang=en addresses redirect. Slugs stay unique across languages
 *    until slugs_per_language is on: a clash gets a number and is listed in the report.
 *  - A WooCommerce shop (3.12, Core\WpWooCommerce): products go to a collection with the fields of the Products preset (code,
 *    price, availability, parameters, image…), product categories become categories of the collection in every language
 *    and their old /product-category/… addresses redirect to the category pages.
 */
final class WpImport
{
    public const int BATCH = 100;
    /**
     * Images per batch (3.12: 30, was 10): a shop with hundreds of products took a call per ten images over MCP; one image
     * is processed at a time, so the count does not raise the memory, and SECONDS still ends a batch of slow downloads.
     */
    public const int IMAGE_BATCH = 30;
    public const int SECONDS = 8;

    /**
     * Default import options (the Preview step). 3.6: menu = navigation menus into the draft look, menu_umisteni = WordPress
     * menu slug => hlavni | paticka | '' (skip), autori = WordPress login => our user id, skryte = everything arrives hidden,
     * obrazky = images are downloaded right after the content (MCP; the admin has its own button for it).
     */
    public const array DEFAULT_OPTIONS = ['jazyk' => '', 'koncepty' => true, 'stranky' => true, 'stavitel' => true, 'presmerovani' => true, 'rubrika' => 0, 'kolekce' => true,
        'menu' => true, 'menu_umisteni' => [], 'autori' => [], 'skryte' => false, 'obrazky' => false, 'jazyky_pridat' => false,
        'ponechat_vzory' => [], // 3.33 (M2): the starter pages the preview's choice keeps (Core\StarterPages)
        'nahradit_vzory' => []]; // 3.33 review H1: pages recognised only by the legacy rule the person chose to replace

    /** At most this many menu items are kept from one file (Core\Menu takes 80 per menu). */
    public const int MAX_MENU_ITEMS = 500;

    /** At most this many redirects and skipped addresses are listed in the state (all of them are counted). */
    private const int MAX_LISTED = 200;

    /** Post types we can handle; the preview only lists the others (menus, custom types of add-ons…). */
    private const array TYPES = ['post', 'page', 'attachment'];

    private string $source = 'wp';

    /** @var array{nazev:string, adresa:string, jazyk:string, autori:array<string,string>, emaily:array<string,string>, rubriky:array<string,array{nazev:string, predek:string}>, stitky:array<string,string>, menu:array<string,string>, terminy:array<int,array{0:string, 1:string}>, jazyky:array<string,string>, jazyk_terminu:array<int,string>, skupina_terminu:array<int,string>, nazev_terminu:array<int,string>, predek_terminu:array<int,string>, plugin:string} */
    private array $header = ['nazev' => '', 'adresa' => '', 'jazyk' => '', 'autori' => [], 'emaily' => [], 'rubriky' => [], 'stitky' => [], 'menu' => [], 'terminy' => [],
        'jazyky' => [], 'jazyk_terminu' => [], 'skupina_terminu' => [], 'nazev_terminu' => [], 'predek_terminu' => [], 'plugin' => ''];

    /** @var array<string, bool> table => it still has the unique key on seo_link alone (globalSlugKey) */
    private array $globalKeys = [];

    /** @var array<string, int> WordPress author login => our user the news items belong to (3.6) */
    private array $authors = [];

    /** @var array<string, int> categories converted in this request (category slug in WordPress => our idt) */
    private array $categories = [];

    /** @var array<string, ?int> collection categories (3.12) converted in this request: map key|language => category id */
    private array $itemCategories = [];

    /** @var array<string, array<string, list<int>>> term numbers by kind and slug (termId) */
    private array $termsBySlug = [];

    private int $downloadsLeft = 0;
    private float $end = 0.0;

    /**
     * @param string $base the site folder for image URLs in the text (Request::basePath(), empty for a site in the root)
     * @param int $author the account the imported articles will belong to
     */
    public function __construct(private readonly Db $db, private readonly Settings $settings, private readonly string $base, private readonly int $author)
    {
    }

    /* ---------- state file ---------- */

    /** @return array<string, mixed> */
    public static function newState(string $file): array
    {
        return [
            'soubor' => $file, 'otisk' => '', 'faze' => 'analyza', 'pozice' => 0, 'celkem' => 0, 'web' => ['nazev' => '', 'adresa' => ''],
            'prehled' => ['clanky' => [], 'stranky' => [], 'rubriky' => 0, 'stitky' => 0, 'autori' => 0, 'prilohy' => 0, 'obrazky' => 0, 'jine' => [], 'zkratky' => [], 'seo' => [], 'typy' => [],
                'menu' => [], 'menu_bez' => 0, 'prispevky_autoru' => [], 'stavitele' => [], 'stavitele_nazvy' => [], 'odkazy' => [],
                'cile_stranek' => [], // 3.33: where the pages land (always there since 3.33 – its absence marks an older analysis, review L7)
                'galerie' => ['chybi' => 0, 'bez_cisel' => 0, 'odkazy' => 0, 'popisky' => 0, 'ikony' => 0]], // 4.1.3: what of the photo galleries cannot come over
            'galerie_fotky' => [], // 4.1.3: photo numbers of [gallery ids], only until the whole file is read
            'prilohy' => [], 'volby' => self::DEFAULT_OPTIONS, 'nahledy' => [],
            'menu' => [], // items of the navigation menus (tallyMenuItem), built after the content (menus())
            // 3.9: the languages of a multilingual export (Polylang, WPML – Core\WpLanguages): the plugin, Polylang slug => our code
            // ('' = a language this site cannot offer), items per language, the unavailable ones, each item's [code, type, slug]
            // and the translation groups (group => WordPress ids); pridano = the language versions the import added to the site
            'jazyky' => ['plugin' => '', 'kody' => [], 'nalezeno' => [], 'nepodporovane' => [], 'polozky' => [], 'skupiny' => [], 'pridano' => []],
            'vysledek' => ['clanky' => 0, 'stranky' => 0, 'rubriky' => 0, 'presmerovani' => 0, 'preskoceno' => 0, 'seo' => 0, 'polozky' => 0, 'skryto' => 0, 'preklady' => 0, 'kolize' => 0, 'kategorie_kolekce' => 0],
            'kolize' => [], // 3.9: slugs another language version already has – [address it would have, address it got, the other one]
            // 3.6: what was left out and why (reason => count), the redirects made and refused, the menus and authors
            'vynechano' => [], 'presmerovani' => ['nove' => [], 'odmitnute' => []], 'menu_vysledek' => [], 'autori_vysledek' => [],
            'obr' => ['typ' => 'clanek', 'id' => 0, 'hotovo' => 0, 'celkem' => 0, 'stazeno' => 0, 'chyb' => 0, 'chyby' => []],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function loadState(string $file): ?array
    {
        $path = self::stateFile($file);
        $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($state) && ($state['soubor'] ?? '') === $file ? array_replace_recursive(self::newState($file), $state) : null;
    }

    /** @param array<string, mixed> $state */
    public static function saveState(array $state): void
    {
        $path = self::stateFile((string) $state['soubor']);
        // invalid UTF-8 from the file (a percent-encoded slug) is replaced, never lost with the whole state (N312-4); a state that
        // cannot be encoded at all is refused loudly – the last good one stays
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            throw new \RuntimeException('The import state could not be saved (' . json_last_error_msg() . ') – the import stopped where it was; start it again.');
        }
        // first next to it, then rename: an interrupted write must not leave a half-written file
        if (file_put_contents($path . '.tmp', $json, LOCK_EX) !== strlen($json) || !rename($path . '.tmp', $path)) {
            @unlink($path . '.tmp');
            throw new \RuntimeException('The import state could not be saved – check write permissions for storage/import.');
        }
    }

    public static function deleteState(string $file): void
    {
        @unlink(self::stateFile($file));
    }

    /**
     * The records the import has created so far – news items, pages, categories, collections and their items, redirects
     * and downloaded images; MCP counts the difference of one step against Claude's hourly change limit (3.7, N37-26).
     *
     * @param array<string, mixed> $state
     */
    public static function created(array $state): int
    {
        $v = is_array($state['vysledek'] ?? null) ? $state['vysledek'] : [];
        $images = is_array($state['obr'] ?? null) ? $state['obr'] : [];

        return array_sum(array_map(intval(...), array_values(array_intersect_key($v, array_flip(['clanky', 'stranky', 'rubriky', 'polozky', 'kolekce', 'presmerovani', 'kategorie_kolekce'])))))
            + intval($images['stazeno'] ?? 0);
    }

    private static function stateFile(string $file): string
    {
        return WpFile::folder() . '/stav-' . substr(sha1($file), 0, 16) . '.json';
    }

    /* ---------- pass 1: preview (writes nothing to the database) ---------- */

    /**
     * Goes through the next part of the file and adds it to the overview. When it reaches the end, it switches the phase to "nahled".
     *
     * @param array<string, mixed> $state
     */
    public static function analyze(array &$state, float $seconds = self::SECONDS, ?string $path = null): void
    {
        $wp = new WpFile($path ?? (string) WpFile::path((string) $state['soubor'])); // $path only for tests; otherwise always the file from storage/import
        if ($state['pozice'] === 0) {
            $h = $wp->header();
            $state['web'] = ['nazev' => $h['nazev'], 'adresa' => $h['adresa'], 'jazyk' => $h['jazyk']]; // 3.12: the language for the preview's check
            $state['prehled']['rubriky'] = count($h['rubriky']);
            $state['prehled']['stitky'] = count($h['stitky']);
            $state['prehled']['autori'] = count($h['autori']);
            // 3.9: the multilingual plugin and Polylang's languages (slug => our code, '' = a language this site cannot offer)
            $state['jazyky']['plugin'] = $h['plugin'];
            foreach ($h['jazyky'] as $slug => $locale) {
                $state['jazyky']['kody'][(string) $slug] = WpLanguages::code((string) $slug, $locale, (array) ($state['jazyky']['web'] ?? [])) ?? '';
            }
        }
        $end = microtime(true) + $seconds;
        foreach ($wp->items((int) $state['pozice']) as $order => $p) {
            self::tally($state, $p);
            $state['pozice'] = $order + 1;
            if (microtime(true) > $end) {
                return;
            }
        }
        $state['celkem'] = $state['pozice'];
        $state['pozice'] = 0;
        $state['faze'] = 'nahled';
        // 4.1.3: an export without Media has no addresses of the photos in [gallery ids]
        $state['prehled']['galerie']['chybi'] = count(array_diff_key($state['galerie_fotky'], $state['prilohy']));
        $state['galerie_fotky'] = [];
        arsort($state['prehled']['zkratky']);
        $state['prehled']['zkratky'] = array_slice($state['prehled']['zkratky'], 0, 15, true);
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $p a post from WpFile::item()
     */
    private static function tally(array &$state, array $p): void
    {
        $overview = &$state['prehled'];
        if ($p['typ'] === 'attachment') {
            $overview['prilohy']++;
            if ($p['priloha_url'] !== '') {
                $state['prilohy'][(int) $p['id']] = $p['priloha_url']; // for [gallery ids] and the featured images of articles
            }
        } elseif ($p['typ'] === 'nav_menu_item') {
            self::tallyMenuItem($state, $p);
            self::tallyLinks($state, '<a href="' . e((string) ($p['meta']['_menu_item_url'] ?? '')) . '">');
        } elseif ($p['typ'] === 'post' || $p['typ'] === 'page') {
            $destination = $p['typ'] === 'post' ? 'clanky' : 'stranky';
            if ($p['typ'] === 'page' && self::articleStatus($p['stav']) !== null && count($overview['cile_stranek'] ?? []) < 5000) {
                // 3.33 (M2): where the page will land – the preview shows the starter pages of this site it replaces
                $code = (string) self::itemLanguage($p, $state)[0];
                $overview['cile_stranek'][] = [self::oldPath((string) $p['odkaz']), ImportPath::plan(self::pagePath((string) $p['odkaz']), self::plannedSlug($p), $code)[0], $code, self::isHomeLink((string) $p['odkaz'])];
            }
            $overview[$destination][$p['stav']] = ($overview[$destination][$p['stav']] ?? 0) + 1;
            if ($p['typ'] === 'post' && $p['autor'] !== '' && self::articleStatus($p['stav']) !== null) {
                $overview['prispevky_autoru'][$p['autor']] = ($overview['prispevky_autoru'][$p['autor']] ?? 0) + 1;
            }
            self::tallyLanguage($state, $p);
            if ($p['stavitel'] !== '') {
                // a page builder's layout is not in the post text – only the text there is comes over (3.6)
                $overview['stavitele'][$p['stavitel']] = ($overview['stavitele'][$p['stavitel']] ?? 0) + 1;
                if (count($overview['stavitele_nazvy'][$p['stavitel']] ?? []) < 10) { // 3.12: the preview names them
                    $overview['stavitele_nazvy'][$p['stavitel']][] = mb_substr((string) $p['titulek'], 0, 120);
                }
            }
            $overview['obrazky'] += substr_count(strtolower($p['obsah']), '<img');
            self::tallyGalleries($state, $p);
            self::tallyLinks($state, (string) $p['obsah']);
            foreach (WpContent::unknownShortcodes($p['obsah']) as $shortcode) {
                $overview['zkratky'][$shortcode] = ($overview['zkratky'][$shortcode] ?? 0) + 1;
            }
            // SEO plugin data (Core\WpSeo): how many items carry a custom title, description, noindex or canonical URL, per plugin
            $seo = WpSeo::raw($p['meta'] ?? []);
            if ($seo['plugin'] !== '') {
                $counts = $overview['seo'][$seo['plugin']] ?? ['title' => 0, 'description' => 0, 'noindex' => 0, 'canonical' => 0];
                $counts['title'] += (int) ($seo['title'] !== '' && !WpSeo::isDefaultPattern($seo['title']));
                $counts['description'] += (int) ($seo['description'] !== '' && !WpSeo::isDefaultPattern($seo['description']));
                $counts['noindex'] += (int) $seo['noindex'];
                $counts['canonical'] += (int) ($seo['canonical'] !== '');
                $overview['seo'][$seo['plugin']] = $counts;
            }
        } elseif (WpTypes::isCustomType($p['typ']) && self::articleStatus($p['stav']) !== null) {
            // a custom post type becomes a collection (2.7): count its items, vote on the type of each field, remember the address
            $t = $overview['typy'][$p['typ']] ?? ['pocet' => 0, 'predpony' => [], 'pole' => [], 'vynechano' => [], 'obsah' => false, 'perex' => false, 'woo' => false, 'kategorie' => []];
            $t['pocet']++;
            // 3.12: a WooCommerce product goes to the Products preset; its categories become categories of the collection
            $t['woo'] = ($t['woo'] ?? false) || WpWooCommerce::isProduct($p);
            foreach (array_keys((array) $p['kategorie']) as $slug) {
                if (count($t['kategorie'] ?? []) < 2000) {
                    $t['kategorie'][(string) $slug] = true;
                }
            }
            self::tallyLanguage($state, $p);
            self::tallyGalleries($state, $p);
            $prefix = WpTypes::prefix($p['odkaz']);
            if ($prefix !== '') {
                $t['predpony'][$prefix] = ($t['predpony'][$prefix] ?? 0) + 1;
            }
            $t['obsah'] = $t['obsah'] || trim(strip_tags($p['obsah'])) !== '' || str_contains($p['obsah'], '<img');
            $t['perex'] = $t['perex'] || trim($p['perex']) !== '';
            foreach (WpTypes::fields($p['pole'] ?? []) as $key => $value) {
                if (!isset($t['pole'][$key]) && count($t['pole']) >= WpTypes::MAX_FIELDS) {
                    continue;
                }
                $type = WpTypes::guessType($key, $value, $state['prilohy']);
                if ($type === null) {
                    $t['vynechano'][$key] = true;
                    continue;
                }
                $t['pole'][$key][$type] = ($t['pole'][$key][$type] ?? 0) + ($value === '' ? 0 : 1);
                if ($type === 'cislo' && WpTypes::outOfRange($key, $value)) {
                    $t['mimo_rozsah'][$key] = true; // 4.0.13: such a latitude or longitude stays a number, never half of a location
                }
            }
            $overview['typy'][$p['typ']] = $t;
        } elseif (!in_array($p['typ'], self::TYPES, true)) {
            $overview['jine'][$p['typ']] = ($overview['jine'][$p['typ']] ?? 0) + 1;
        }
    }

    /**
     * Links to the old site's own pages (3.12), at most 2,000 different paths: the import finds the shop's product category
     * base among them (WpWooCommerce::categoryBase).
     *
     * @param array<string, mixed> $state
     */
    private static function tallyLinks(array &$state, string $html): void
    {
        $paths = &$state['prehled']['odkazy'];
        foreach (WpWooCommerce::ownPaths($html, ImageDownloader::domainFromUrl((string) $state['web']['adresa'])) as $path) {
            if (count((array) $paths) >= 2000) {
                return;
            }
            $paths[$path] = true;
        }
    }

    /**
     * One item of a navigation menu (3.6): kept in the state as it is in the file, because the pages and posts it points to
     * may come later in the file. menus() builds the menus once the content is in. Items not in a menu, unpublished
     * ones (left over in the Customizer) and items over MAX_MENU_ITEMS are only counted.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $p a post from WpFile::item()
     */
    private static function tallyMenuItem(array &$state, array $p): void
    {
        $meta = $p['meta'];
        if ($p['menu'] === '' || $p['stav'] !== 'publish' || count($state['menu']) >= self::MAX_MENU_ITEMS) {
            $state['prehled']['menu_bez']++;

            return;
        }
        $state['menu'][] = [
            'id' => (int) $p['id'], 'menu' => (string) $p['menu'], 'nadrazena' => (int) ($meta['_menu_item_menu_item_parent'] ?? 0), 'poradi' => (int) $p['poradi'],
            'druh' => (string) ($meta['_menu_item_type'] ?? 'custom'), 'objekt' => (string) ($meta['_menu_item_object'] ?? ''),
            'objekt_id' => (int) ($meta['_menu_item_object_id'] ?? 0), 'url' => trim((string) ($meta['_menu_item_url'] ?? '')),
            'text' => mb_substr((string) $p['titulek'], 0, 80), 'nove_okno' => ($meta['_menu_item_target'] ?? '') === '_blank',
        ];
        $menu = $state['prehled']['menu'][$p['menu']] ?? ['nazev' => (string) $p['menu_nazev'], 'polozky' => 0];
        $menu['polozky']++;
        $state['prehled']['menu'][$p['menu']] = $menu;
    }

    /**
     * The language and the translation group of a post, a page or an item of a custom post type (3.9): items per language,
     * the languages this site cannot offer, and for linking the translations after the content each item's code, type and
     * WordPress slug plus the members of each group.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $p a post from WpFile::item()
     */
    private static function tallyLanguage(array &$state, array $p): void
    {
        if ($state['jazyky']['plugin'] === '' && $p['jazyk_plugin'] !== '') {
            $state['jazyky']['plugin'] = (string) $p['jazyk_plugin'];
        }
        [$code, $unavailable] = self::itemLanguage($p, $state);
        $imported = self::articleStatus((string) $p['stav']) !== null;
        if ($unavailable !== '') {
            if ($imported) {
                $state['jazyky']['nepodporovane'][$unavailable] = ($state['jazyky']['nepodporovane'][$unavailable] ?? 0) + 1;
            }

            return;
        }
        if ($code !== '' && $imported) {
            $state['jazyky']['nalezeno'][$code] = ($state['jazyky']['nalezeno'][$code] ?? 0) + 1;
        }
        if ($code !== '' || $p['skupina'] !== '') {
            $state['jazyky']['polozky'][(int) $p['id']] = [$code, (string) $p['typ'], mb_substr(rawurldecode((string) $p['adresa']), 0, 160)];
        }
        if ($p['skupina'] !== '' && count($state['jazyky']['skupiny'][$p['skupina']] ?? []) < 50) {
            $state['jazyky']['skupiny'][(string) $p['skupina']][] = (int) $p['id'];
        }
    }

    /**
     * The language of a post (3.9): our code by the plugin's own name of it (a Polylang slug through its locale, a WPML
     * code), else – in an export of a multilingual site – by its address (/en/…, ?lang=en); '' = not known (the site's
     * default language, or the language chosen in the options). The second value is the plugin's name of a language this
     * site cannot offer – such a post is left out and reported.
     *
     * @param array<string, mixed> $p a post from WpFile::item()
     * @param array<string, mixed> $state
     * @return array{0: string, 1: string}
     */
    public static function itemLanguage(array $p, array $state): array
    {
        $raw = (string) ($p['jazyk_wp'] ?? '');
        $codes = (array) ($state['jazyky']['kody'] ?? []);
        if ($raw !== '') {
            $code = array_key_exists($raw, $codes) ? (string) $codes[$raw] : (WpLanguages::code($raw, '', (array) ($state['jazyky']['web'] ?? [])) ?? '');

            return $code === '' ? ['', $raw] : [$code, ''];
        }
        if (($state['jazyky']['plugin'] ?? '') !== '' || ($p['jazyk_plugin'] ?? '') !== '') {
            return [Language::forSite(WpLanguages::urlLanguage((string) ($p['odkaz'] ?? ''), array_keys(Language::AVAILABLE)), (array) ($state['jazyky']['web'] ?? [])), ''];
        }

        return ['', ''];
    }

    /* ---------- pure conversions (covered by tools/unit-tests.php) ---------- */

    /**
     * Post status in WordPress → our news item; null = not imported (private, trash, auto-drafts, revisions).
     * A scheduled post is a published news item with a future date for us; "pending review" is a draft.
     *
     * @return array{visible:int}|null
     */
    public static function articleStatus(string $wpStatus, bool $passwordProtected = false): ?array
    {
        $state = match ($wpStatus) {
            'publish', 'future' => ['visible' => 1],
            'draft', 'pending' => ['visible' => 0],
            default => null,
        };

        // a password-protected post has no equivalent here – it must not be published silently, it stays a draft
        return $state !== null && $passwordProtected ? ['visible' => 0] : $state;
    }

    /**
     * Publish date: the old site's local time; drafts often have it zeroed, then the GMT time, the RSS date and finally today are used.
     *
     * @param array<string, mixed> $p
     */
    public static function date(array $p, ?int $now = null): string
    {
        foreach ([$p['datum'] ?? '', $p['datum_gmt'] ?? '', $p['vydano'] ?? ''] as $i => $value) {
            $time = $value === '' || str_starts_with((string) $value, '0000') ? false : strtotime($value . ($i === 1 ? ' UTC' : ''));
            if ($time !== false && $time > 0) {
                return date('Y-m-d H:i:s', $time);
            }
        }

        return date('Y-m-d H:i:s', $now ?? time());
    }

    /**
     * A free slug (seo_link): when the base is taken, it gets a sequence number – the same as in the admin.
     *
     * @param callable(string): bool $isTaken
     */
    public static function availableSlug(string $base, callable $isTaken): string
    {
        return Slug::makeUnique($base, $isTaken, 120);
    }

    /**
     * The address a WordPress page asks for here, before a number makes it free (3.33: shared with the preview).
     *
     * @param array<string, mixed> $p a post from WpFile::item()
     */
    public static function plannedSlug(array $p): string
    {
        $slug = rawurldecode((string) ($p['adresa'] ?? ''));
        $title = (string) ($p['titulek'] ?? '');

        return slugify($slug !== '' ? $slug : mb_substr($title !== '' ? $title : t('(untitled)'), 0, 200), 110);
    }

    /** The old path of a page's link for its address here: '' for a link with a query (?page_id= of an unpublished page). */
    public static function pagePath(string $link): string
    {
        return parse_url($link, PHP_URL_QUERY) === null ? self::oldPath($link) : '';
    }

    /** Is the link of a WordPress page the site's front page (the root address, no ?page_id=)? (3.33) */
    public static function isHomeLink(string $link): bool
    {
        return $link !== '' && self::oldPath($link) === '' && parse_url($link, PHP_URL_QUERY) === null && parse_url($link, PHP_URL_HOST) !== null;
    }

    /**
     * The starter pages of this site the import's pages would land on, for the preview (3.33, M2).
     *
     * @param array<string, mixed> $state
     * @return list<array{old: string, page_id: int, title: string, address: string, replace: bool, why: string, how: string}>
     */
    public static function starterChoices(Db $db, Settings $settings, array $state): array
    {
        $fallback = Language::column($settings, (string) ($state['volby']['jazyk'] ?? ''));
        $targets = [];
        foreach ((array) ($state['prehled']['cile_stranek'] ?? []) as $t) {
            $targets[] = ['old' => (string) $t[0], 'slug' => (string) $t[1], 'language' => (string) $t[2] !== '' ? Language::column($settings, (string) $t[2]) : $fallback, 'home' => (bool) $t[3]];
        }

        return StarterPages::choices($db, $settings, $targets, array_values(array_map('intval', (array) ($state['volby']['ponechat_vzory'] ?? []))),
            array_values(array_map('intval', (array) ($state['volby']['nahradit_vzory'] ?? []))));
    }

    /**
     * Whether the preview of this import could show the starter pages (3.33 review L7): an export analysed by 3.32 or older
     * has no cile_stranek, its preview listed none, so confirming it on 3.33 replaces no starter page.
     *
     * @param array<string, mixed> $state
     */
    public static function previewedStarters(array $state): bool
    {
        return is_array($state['prehled'] ?? null) && array_key_exists('cile_stranek', $state['prehled']);
    }

    /** Path of the old URL for a redirect (without the domain and the slashes at the ends); empty = nothing to redirect. */
    public static function oldPath(string $link): string
    {
        // a sitemap may write an emoji or an accented letter raw: parse_url() would turn the bytes 0x80–0x9F into "_" (it takes them
        // for control characters), so everything outside ASCII is percent-encoded first and decoded back below (3.18.2)
        $link = (string) preg_replace_callback('/[^\x00-\x7F]+/', fn (array $m): string => rawurlencode($m[0]), $link);
        $path = trim(rawurldecode((string) parse_url($link, PHP_URL_PATH)), '/ ');

        return mb_strlen($path) > 255 || !mb_check_encoding($path, 'UTF-8') ? '' : $path;
    }

    /** Image URL without the thumbnail size and without parameters: foto-300x200.jpg?x=1 → foto.jpg (WordPress inserts downsized copies into the text). */
    public static function withoutSize(string $url): string
    {
        $url = (string) preg_replace('/[?#].*$/', '', $url);

        return (string) preg_replace('#-\d{2,5}x\d{2,5}(?=\.(?:jpe?g|png|gif|webp)$)#i', '', $url);
    }

    /** Source label in ka_import_mapa: two different old sites have the same post numbers, which is why it contains the domain. */
    public static function source(string $siteUrl): string
    {
        $domain = ImageDownloader::domainFromUrl($siteUrl);

        return mb_substr($domain === '' ? 'wp' : 'wp:' . $domain, 0, 40);
    }

    /* ---------- pass 2: content import ---------- */

    /**
     * Converts the next batch of posts. Each post is one transaction: it is either in the database completely (with comments and the map), or not at all.
     *
     * @param array<string, mixed> $state
     */
    public function import(array &$state, ?string $path = null, int $batch = self::BATCH): void
    {
        $end = microtime(true) + self::SECONDS;
        $this->importBatch($state, $path, $batch, $end);
        SearchIndex::afterBatch($this->db, $end, $state['faze'] === 'hotovo'); // 3.54 (D3): what it wrote is searchable soon
    }

    /** @param array<string, mixed> $state */
    private function importBatch(array &$state, ?string $path, int $batch, float $end): void
    {
        $wp = new WpFile($path ?? (string) WpFile::path((string) $state['soubor']));
        $this->header = $wp->header();
        $this->source = self::source((string) $state['web']['adresa']);
        $this->authors = $this->authorMap($state);
        // 3.9 N39-3: new language versions only when the owner chose it in the preview (or add_languages over MCP) – an added
        // language shows in the switcher, hreflang and the sitemap at once; without it, posts in such a language are left out
        if ($state['volby']['jazyky_pridat'] ?? false) {
            $this->ensureLanguages($state);
        }
        $count = 0;
        foreach ($wp->items((int) $state['pozice']) as $order => $p) {
            $before = $state;
            try {
                $this->db->transaction(function () use ($p, &$state): void {
                    // HTML over a limit of HtmlLimits stops the post at once (3.8): nothing of it is stored
                    HtmlLimits::guard(function () use ($p, &$state): void {
                        match ($p['typ']) {
                            'post' => $this->article($p, $state),
                            'page' => $state['volby']['stranky'] ? $this->page($p, $state) : self::leftOut($state, 'pages_off'),
                            default => !isset($state['prehled']['typy'][$p['typ']]) ? null
                                : (($state['volby']['kolekce'] ?? true) ? $this->collectionItem($p, $state) : self::leftOut($state, 'collections_off')),
                        };
                    });
                });
            } catch (HtmlTooLarge $e) {
                $state = $before; // counted as left out, with its title and the limit in the report
                self::leftOut($state, 'too_large');
                $state['prilis_velke'] = array_slice([...(array) ($state['prilis_velke'] ?? []),
                    ['titulek' => mb_substr($p['titulek'] !== '' ? $p['titulek'] : '#' . $p['id'], 0, 120), 'limit' => $e->violation]], -15);
            } catch (\Throwable $e) {
                // 3.12: the transaction rolled the post back, so the state forgets it too (a collection created with it would
                // otherwise stay in the state without its row) – the next batch starts again at this post
                $state = $before;
                $this->itemCategories = [];
                throw $e;
            }
            $state['pozice'] = $order + 1;
            if ((++$count >= $batch || microtime(true) > $end) && $state['pozice'] < $state['celkem']) {
                return; // the rest next time; the import knows the number of posts (celkem) from the preview
            }
        }
        // the translations are linked once every language version is in (an original may come after its translation)
        $this->linkTranslations($state);
        ImportPath::linkParents($this->db); // 3.33 (M3): a child page listed before its parent
        // the menus last: now every page and post they point to has its new address
        $state['menu_vysledek'] =($state['volby']['menu'] ?? true) ? $this->menus($state) : [];
        $state['faze'] = 'hotovo';
    }

    /**
     * Counts a record that is not imported, by its reason (summary() explains each reason).
     *
     * @param array<string, mixed> $state
     */
    private static function leftOut(array &$state, string $reason): void
    {
        $state['vynechano'][$reason] = ($state['vynechano'][$reason] ?? 0) + 1;
    }

    /**
     * The visibility a new record gets: as on the old site, unless the import brings everything in hidden (skryte – always
     * over MCP). A record that was public on the old site and arrives hidden is counted, so the summary can say how many
     * wait for publishing.
     *
     * @param array{visible:int} $status
     * @param array<string, mixed> $state
     * @return array{visible:int}
     */
    private static function hidden(array $status, array &$state): array
    {
        if ($status['visible'] === 1 && ($state['volby']['skryte'] ?? false)) {
            $state['vysledek']['skryto']++;

            return ['visible' => 0];
        }

        return $status;
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function article(array $p, array &$state): void
    {
        $articleStatus = self::articleStatus($p['stav'], $p['heslo'] !== '');
        if ($articleStatus === null || (!$articleStatus['visible'] && !$state['volby']['koncepty'])) {
            self::leftOut($state, $articleStatus === null ? 'status' : 'drafts_off');

            return;
        }
        $language = $this->itemColumn($p, $state);
        if ($language === null) {
            self::leftOut($state, 'language_unavailable');

            return;
        }
        $idc = $this->convertedId('clanek', (string) $p['id'], 'novinky', 'idc');
        if ($idc !== null) {
            $state['vysledek']['preskoceno']++; // an already converted news item stays as it is – someone may have edited it in the meantime
        } else {
            $idc = $this->createArticle($p, self::hidden($articleStatus, $state), $state, $language);
        }
        $this->archiveRedirects($p, $state, $language);
        // for now we only note the featured image – it is downloaded in a separate step (also for a previously converted news item that does not have it yet)
        $preview = (string) ($state['prilohy'][$p['nahled']] ?? '');
        if ($preview !== '' && (string) $this->db->value('SELECT obrazek FROM {novinky} WHERE idc = ?', [$idc]) === '') {
            $state['nahledy'][$idc] = $preview;
        }
    }

    /**
     * @param array<string, mixed> $p
     * @param array{visible:int} $articleStatus
     * @param array<string, mixed> $state
     */
    private function createArticle(array $p, array $articleStatus, array &$state, string $postLanguage): int
    {
        [$home, $text] = WpContent::introAndText($p['perex'], $p['obsah'], $state['prilohy']);
        $colorScheme = $p['rubriky'] === [] ? $this->defaultCategory($state, $postLanguage) : $this->category((string) array_key_first($p['rubriky']), (string) reset($p['rubriky']), $state, $postLanguage);
        $language = (string) $this->db->value('SELECT jazyk FROM {kategorie} WHERE idt = ?', [$colorScheme]); // the news item takes over the category's language, as when saving in the admin
        $title = mb_substr($p['titulek'] !== '' ? $p['titulek'] : t('(untitled)'), 0, 255);
        $now = date('Y-m-d H:i:s');

        $seo = $this->freeSlug('novinky', slugify(rawurldecode($p['adresa']) !== '' ? rawurldecode($p['adresa']) : $title, 150), $language, 'novinky/', $state, 160);
        $plugin = $this->seo($p, (string) (reset($p['rubriky']) ?: ''), 255, 320, $state);
        $idc = $this->db->insert('novinky', [
            'seo_link' => $seo, 'titulek' => $title, 'uvod' => $home, 'text' => $text, 'tema' => $colorScheme, 'jazyk' => $language,
            'autor' => $this->authors[(string) $p['autor']] ?? $this->author,
            'datum' => self::date($p),
            'visible' => $articleStatus['visible'],
            'seo_titulek' => $plugin['title'], 'seo_popis' => $plugin['description'], 'noindex' => $plugin['noindex'], 'canonical_url' => $plugin['canonical'],
            'zmeneno' => $now,
            'oznameno' => $now, // an old news item is not announced (webhook, IndexNow)
        ]);
        $seo = Slug::fromId($this->db, 'novinky', $idc); // a title with nothing to transliterate: news-<id>, not n-a
        foreach (array_slice($p['stitky'], 0, 20, true) as $url => $name) {
            $this->tag($idc, (string) $url, $name !== '' ? $name : (string) ($this->header['stitky'][$url] ?? $url), $language);
        }
        Search::index($this->db, $idc);
        Media::recordUsage($this->db, $idc, '', $home, $text);
        $this->writeMap('clanek', (string) $p['id'], $idc);
        $state['vysledek']['clanky']++;

        if ($state['volby']['presmerovani']) {
            // the public address (3.18.2): under a custom news slug (/aktuality) the old WordPress address may be the new one
            // itself – a redirect to the internal novinky/… would send it back to itself while the news item is still hidden
            $public = Routes::publicPath('novinky/' . $seo, Language::ofContent($this->settings, $language), $this->db);
            $state['vysledek']['presmerovani'] += $this->redirect($p, ($language !== '' ? $language . '/' : '') . $public, $state);
        }

        return $idc;
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function page(array $p, array &$state): void
    {
        $articleStatus = self::articleStatus($p['stav'], $p['heslo'] !== '');
        if ($articleStatus === null || (!$articleStatus['visible'] && !$state['volby']['koncepty'])) {
            self::leftOut($state, $articleStatus === null ? 'status' : 'drafts_off');

            return;
        }
        if ($this->convertedId('stranka', (string) $p['id'], 'stranky', 'ids') !== null) {
            $state['vysledek']['preskoceno']++;

            return;
        }
        $language = $this->itemColumn($p, $state);
        if ($language === null) {
            self::leftOut($state, 'language_unavailable');

            return;
        }
        $articleStatus = self::hidden($articleStatus, $state);
        $title = mb_substr($p['titulek'] !== '' ? $p['titulek'] : t('(untitled)'), 0, 200);
        // 3.33 (M2): an untouched starter page at the address (or the starter home page for the old front page) makes room
        $state['vzory'] = is_array($state['vzory'] ?? null) ? $state['vzory'] : [];
        // 3.33 (M3): the old path is kept, parents and all (Core\ImportPath); the parent page is linked now or at the end
        $target = ImportPath::target($this->db, self::pagePath((string) $p['odkaz']), self::plannedSlug($p), $language, (string) self::itemLanguage($p, $state)[0]);
        // 3.33 review L7: an export analysed before 3.33 showed no starter pages in its preview – it replaces none
        $starter = !self::previewedStarters($state) ? null : StarterPages::makeRoom($this->db, $this->settings, self::oldPath((string) $p['odkaz']), $target['slug'], $language, self::isHomeLink((string) $p['odkaz']),
            array_values(array_map('intval', (array) ($state['volby']['ponechat_vzory'] ?? []))), $state['vzory'], array_values(array_map('intval', (array) ($state['volby']['nahradit_vzory'] ?? []))),
            (bool) $articleStatus['visible']); // 3.33 review M2: a hidden imported front page leaves the starter home page in place
        // a page directly under the site root must not take a slug the system uses (Routes::slugReserved; a nested one never collides)
        $seo = $this->freeSlug('stranky', $target['slug'], $language, '', $state, 120);
        $text = WpContent::sanitize($p['obsah'], $state['prilohy']);
        $plugin = $this->seo($p, '', 200, 300, $state);
        $build = ($state['volby']['stavitel'] ?? false) ? self::pageBuild($this->db, $title, $text) : null;
        $ids = $this->db->insert('stranky', [
            'seo_link' => $seo, 'titulek' => $title, 'text' => $text,
            'stavba' => $build,
            'popis' => $plugin['description'] !== '' ? $plugin['description'] : mb_substr(trim(html_entity_decode(strip_tags($p['perex']), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 300),
            'seo_titulek' => $plugin['title'], 'noindex' => $plugin['noindex'], 'canonical_url' => $plugin['canonical'],
            'zobrazit' => $articleStatus['visible'],
            'v_menu' => 0, // dozens of old pages would flood the navigation; the administrator adds them to the menu themselves
            'zmeneno' => date('Y-m-d H:i:s'), 'jazyk' => $language, 'nadrazena' => $target['parent'],
        ]);
        $seo = Slug::fromId($this->db, 'stranky', $ids); // a title with nothing to transliterate: page-<id>, not n-a
        if ($starter !== null && $starter['home']) {
            $this->settings->set('home_page', (string) $ids);
        }
        if (self::isHomeLink((string) $p['odkaz']) && isset($state['vzory']['domov']) && is_array($state['vzory']['domov'])) {
            $state['vzory']['domov'][3] = $ids;
            $state['vzory']['domov'][4] = '/' . ($language !== '' ? $language . '/' : '') . $seo;
        }
        if ($target['note'] !== '' && count($state['zmenene_adresy'] ?? []) < self::MAX_LISTED) {
            $state['zmenene_adresy'][] = ['/' . self::oldPath((string) $p['odkaz']), '/' . ($language !== '' ? $language . '/' : '') . $seo, $target['note']]; // shortened or flattened
        }
        $this->writeMap('stranka', (string) $p['id'], $ids);
        ImportLayout::remember($this->db, $ids, $build); // 3.33: "layout not rebuilt yet" until the build is edited
        $state['vysledek']['stranky']++;
        if ($state['volby']['presmerovani']) {
            $state['vysledek']['presmerovani'] += $this->redirect($p, ($language !== '' ? $language . '/' : '') . $seo, $state);
        }
    }

    /**
     * An item of a custom post type as a collection item (2.7). The collection is created with the first item: fields from the
     * preview's votes, the old address prefix as its address (so the items keep their addresses), item pages on.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function collectionItem(array $p, array &$state): void
    {
        $articleStatus = self::articleStatus($p['stav'], $p['heslo'] !== '');
        if ($articleStatus === null || (!$articleStatus['visible'] && !$state['volby']['koncepty'])) {
            self::leftOut($state, $articleStatus === null ? 'status' : 'drafts_off');

            return;
        }
        if ($this->convertedId('polozka', (string) $p['id'], 'kolekce_polozky', 'idp') !== null) {
            $state['vysledek']['preskoceno']++;

            return;
        }
        $language = $this->itemColumn($p, $state);
        if ($language === null) {
            self::leftOut($state, 'language_unavailable');

            return;
        }
        $articleStatus = self::hidden($articleStatus, $state);
        $collection = $this->collectionFor((string) $p['typ'], $state);
        $pairs = (array) ($collection['polohy'] ?? []); // 4.0.13: latitude key => longitude key, joined into one location field
        // 3.12: a WooCommerce product fills the fields of the Products preset; the availability in the product's language
        $input = ($collection['woo'] ?? false) ? WpWooCommerce::values($p, $state['prilohy'], $this->categoryParents(),
            fn (string $text): string => Language::runWith(Language::ofContent($this->settings, $language), fn (): string => t($text))) : [];
        foreach ($collection['mapa'] as $old => $new) {
            $value = (string) ($p['pole'][$old] ?? '');
            if (isset($pairs[$old])) {
                $location = WpTypes::joinLocation($value, (string) ($p['pole'][$pairs[$old]] ?? ''));
                if ($location === null || \Kaleta\Builder\Collections::cleanLocation($location) === null) {
                    // only one half, or not a position (48°, swapped halves): no location, reported in the summary
                    $state['polohy_neuplne'] = (int) ($state['polohy_neuplne'] ?? 0) + 1;
                    $location = '';
                }
                $input[$new] = $location;
                continue;
            }
            $input[$new] = match ($collection['typy'][$new]) {
                'datum' => WpTypes::date($value),
                'obrazek' => ctype_digit(trim($value)) ? (string) ($state['prilohy'][(int) $value] ?? '') : trim($value),
                'html' => WpContent::sanitize($value, $state['prilohy']),
                default => $value,
            };
        }
        if (isset($collection['typy']['obsah']) && !($collection['woo'] ?? false)) {
            $input['obsah'] = WpContent::sanitize($p['obsah'], $state['prilohy']);
        }
        if (isset($collection['typy']['perex']) && !($collection['woo'] ?? false)) {
            $input['perex'] = trim(html_entity_decode(strip_tags($p['perex']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $data = \Kaleta\Builder\Collections::sanitizeData($collection['pole'], $input);
        $title = mb_substr($p['titulek'] !== '' ? $p['titulek'] : t('(untitled)'), 0, 200);
        $idk = (int) $collection['idk'];
        // 3.9: items in two languages are each other's translation when they have the same address in the same collection (the
        // switcher and hreflang pair them so) – a translation takes the address of its original; its old address redirects
        $original = $language !== '' ? $this->originalSlug($p, $state) : '';
        $seo = \Kaleta\Builder\CollectionCategories::freeItemSlug($this->db, $idk, $language, $original !== '' ? $original : slugify(rawurldecode($p['adresa']) !== '' ? rawurldecode($p['adresa']) : $title, 150), 0, '', 120);
        $plugin = $this->seo($p, '', 200, 300, $state);
        $row = [
            'idk' => $idk, 'nazev' => $title, 'seo_link' => $seo, 'data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'seo_titulek' => $plugin['title'], 'popis' => $plugin['description'], 'noindex' => $plugin['noindex'], 'canonical_url' => $plugin['canonical'],
            'zobrazit' => $articleStatus['visible'], 'jazyk' => $language, 'datum' => self::date($p), 'zmeneno' => date('Y-m-d H:i:s'),
        ];
        $idp = $this->db->insert('kolekce_polozky', $row);
        $seo = Slug::fromId($this->db, 'kolekce_polozky', $idp); // a name with nothing to transliterate: item-<id>
        $this->writeMap('polozka', (string) $p['id'], $idp);
        if ($p['kategorie'] !== []) {
            // 3.12: product categories as categories of the collection, created with their first product
            $ids = [];
            foreach ($p['kategorie'] as $slug => $name) {
                $ids[] = $this->itemCategory($collection, (string) $p['typ'], (string) $slug, (string) $name, $language, $state);
            }
            CollectionCategories::assign($this->db, $idp, $idk, array_values(array_filter($ids)));
            // a visible item in a category an earlier hidden import made shows it (3.12)
            $state['vysledek']['kategorie_zobrazeny'] = (int) ($state['vysledek']['kategorie_zobrazeny'] ?? 0) + count(CollectionCategories::showForItems($this->db, [$idp])['shown']);
        }
        // an imported notice of an official notice board (2.11, Core\Notices) starts its audit trail
        $board = \Kaleta\Builder\Collections::byId($this->db, $idk);
        if ($board !== null && Notices::isNotices($board)) {
            Notices::log($this->db, $idp, 'created', Notices::changes($board, null, $row), 'import');
        }
        if ($p['nahled'] > 0 && isset($state['prilohy'][(int) $p['nahled']])) {
            $state['nahledy']['p' . $idp] = $state['prilohy'][(int) $p['nahled']]; // the featured image as the item's share image
        }
        $state['vysledek']['polozky']++;
        if ($state['volby']['presmerovani']) {
            $state['vysledek']['presmerovani'] += $this->redirect($p, ($language !== '' ? $language . '/' : '') . $collection['seo_link'] . '/' . $seo, $state);
        }
    }

    /**
     * The collection of a custom post type: created on first use, remembered in the state.
     *
     * @param array<string, mixed> $state
     * @return array{idk: int, seo_link: string, pole: list<array{klic: string, popisek: string, typ: string}>, mapa: array<string, string>, typy: array<string, string>, woo?: bool, polohy?: array<string, string>}
     */
    private function collectionFor(string $type, array &$state): array
    {
        if (isset($state['kolekce'][$type])) {
            return $state['kolekce'][$type];
        }
        $t = $state['prehled']['typy'][$type];
        // 3.12: WooCommerce products take the fields of the Products preset (labels in the site's default language), their
        // custom fields follow
        $preset = ($t['woo'] ?? false) ? Presets::get(WpWooCommerce::PRESET) : null;
        $definitions = $preset !== null ? Language::runWith(Language::defaults($this->settings), fn (): array => Presets::fields($this->db, $preset)) : [];
        // 4.0.13: a latitude and a longitude field become one location field, in the place of the latitude
        $pairs = WpTypes::locationPairs($t['pole'], array_map('strval', array_keys((array) ($t['mimo_rozsah'] ?? []))));
        [$fields, $map] = $this->collectionFields($t, $definitions, $pairs, $preset === null);
        arsort($t['predpony']);
        $wanted = (string) (array_key_first($t['predpony']) ?? '') ?: slugify($type, 100);
        $earlier = $this->convertedId('kolekce', $type, 'kolekce', 'idk');
        $existing = $earlier !== null ? $this->db->one('SELECT idk, seo_link, pole FROM {kolekce} WHERE idk = ?', [$earlier]) : null;
        if ($existing !== null) {
            $idk = (int) $existing['idk']; // the same collection from an earlier run of this import
            $seo = (string) $existing['seo_link'];
            $stored = json_decode((string) $existing['pole'], true);
            $stored = is_array($stored) && $stored !== [] ? $stored : $fields;
            // a collection made before 4.0.13 keeps the latitude and the longitude as two fields: a pair whose location
            // field it does not have is not joined, so its items get both numbers as before (never a silent loss)
            $locations = array_column(array_filter($stored, fn (mixed $f): bool => is_array($f) && ($f['typ'] ?? '') === 'poloha'), 'klic');
            $kept = array_filter($pairs, fn (string $old): bool => in_array($map[$old] ?? '', $locations, true), ARRAY_FILTER_USE_KEY);
            if ($kept !== $pairs) {
                $pairs = $kept;
                [, $map] = $this->collectionFields($t, $definitions, $pairs, $preset === null);
            }
            $fields = $stored;
        } else {
            $seo = self::availableSlug($wanted, fn (string $url): bool => in_array($url, Routes::RESERVED_SLUGS, true) || isset(Language::AVAILABLE[$url])
                || $this->db->value('SELECT idk FROM {kolekce} WHERE seo_link = ?', [$url]) !== null || $this->db->value('SELECT ids FROM {stranky} WHERE seo_link = ?', [$url]) !== null);
            $name = $preset !== null ? Language::runWith(Language::defaults($this->settings), fn (): string => t((string) $preset['name'])) : WpTypes::label($type);
            // a product catalogue keeps the preset (the enquiry basket and comparison find its fields), its structured data and item template
            $schema = $preset !== null && is_array($preset['schema']) ? \Kaleta\Builder\CollectionSchema::sanitize($preset['schema'], $fields) : null;
            $idk = $this->db->insert('kolekce', ['nazev' => mb_substr($name, 0, 100), 'seo_link' => $seo, 'detail' => 1,
                'pole' => (string) json_encode($fields, JSON_UNESCAPED_UNICODE), 'zmeneno' => date('Y-m-d H:i:s')] + ($preset === null ? [] : [
                    'preset' => WpWooCommerce::PRESET, 'schema_org' => $schema === null ? null : (string) json_encode($schema, JSON_UNESCAPED_UNICODE),
                    'stavba' => \Kaleta\Builder\Build::toJson(Language::runWith(Language::defaults($this->settings), fn (): array => Presets::itemTemplate($preset, $fields))),
                ]));
            $this->writeMap('kolekce', $type, $idk);
            $state['vysledek']['kolekce'] = ($state['vysledek']['kolekce'] ?? 0) + 1;
        }

        return $state['kolekce'][$type] = ['idk' => $idk, 'seo_link' => $seo, 'pole' => $fields, 'mapa' => $map,
            'typy' => array_column($fields, 'typ', 'klic'), 'woo' => $preset !== null] + ($pairs !== [] ? ['polohy' => $pairs] : []);
    }

    /**
     * The fields of a collection for a custom post type and the map old meta key => field key: the preset's fields first,
     * then one field per meta (a paired latitude as one location field, labelled by its prefix when there are more pairs,
     * its longitude left out), then the excerpt and the content.
     *
     * @param array<string, mixed> $t the preview of the type
     * @param list<array<string, mixed>> $definitions the preset's fields
     * @param array<string, string> $pairs latitude key => longitude key
     * @return array{0: list<array{klic: string, popisek: string, typ: string}>, 1: array<string, string>}
     */
    private function collectionFields(array $t, array $definitions, array $pairs, bool $ownText): array
    {
        $first = count($definitions);
        $oldKeys = [];
        $location = Language::runWith(Language::defaults($this->settings), fn (): string => t('Location'));
        foreach ((array) $t['pole'] as $old => $votes) {
            if (in_array((string) $old, $pairs, true)) {
                continue;
            }
            $prefix = trim((string) (WpTypes::coordinate((string) $old)[1] ?? ''), '_-');
            $definitions[] = isset($pairs[$old]) ? ['klic' => 'location', 'popisek' => count($pairs) > 1 && $prefix !== '' ? $location . ' – ' . WpTypes::label($prefix) : $location, 'typ' => 'poloha']
                : ['popisek' => WpTypes::label((string) $old), 'typ' => WpTypes::fieldType((array) $votes)];
            $oldKeys[] = (string) $old;
        }
        if ($t['perex'] && $ownText) {
            $definitions[] = ['klic' => 'perex', 'popisek' => t('Excerpt'), 'typ' => 'radky'];
        }
        if ($t['obsah'] && $ownText) {
            $definitions[] = ['klic' => 'obsah', 'popisek' => t('Content'), 'typ' => 'html'];
        }
        $fields = \Kaleta\Builder\Collections::sanitizeFields($definitions);
        $map = [];
        foreach ($oldKeys as $i => $old) {
            if (isset($fields[$first + $i])) {
                $map[$old] = $fields[$first + $i]['klic'];
            }
        }

        return [$fields, $map];
    }

    /**
     * A category of a collection (3.12) for a product category of an item: one category per translation group (Polylang
     * term_translations, WPML term groups) with a name and an address in each language, created with its first item, the
     * parent first. Two levels like Builder\CollectionCategories: a deeper category goes under the top-level one. The old
     * addresses of the category (WooCommerce's /product-category/…) redirect to its page. Null = it could not be created.
     *
     * @param array<string, mixed> $collection from collectionFor()
     * @param array<string, mixed> $state
     */
    private function itemCategory(array $collection, string $type, string $slug, string $name, string $language, array &$state, array $path = []): ?int
    {
        $term = $this->termId('polozky', $slug, $language);
        $group = $term !== null ? (string) ($this->header['skupina_terminu'][$term] ?? '') : '';
        $key = mb_substr($type . ':' . ($group !== '' ? $group : self::categoryKey($slug, $language)), 0, 190);
        if (array_key_exists($key . '|' . $language, $this->itemCategories)) {
            return $this->itemCategories[$key . '|' . $language];
        }
        $idk = (int) $collection['idk'];
        $id = $this->convertedId('kategorie_kolekce', $key, 'collection_categories', 'id');
        if ($id !== null && $this->db->value('SELECT 1 FROM {collection_category_texts} WHERE category_id = ? AND language = ?', [$id, $language]) !== null) {
            return $this->itemCategories[$key . '|' . $language] = $id; // an earlier run of this file, or a product before this one
        }
        $parentSlug = $term !== null ? (string) ($this->header['predek_terminu'][$term] ?? '') : '';
        $parent = null;
        $path[$slug] = true;
        if ($parentSlug !== '' && isset($path[$parentSlug])) {
            // a parent cycle in the export (A under B under A, N312-6): broken here, each category is created once
            $state['kategorie_cykly'] = array_slice(array_values(array_unique([...(array) ($state['kategorie_cykly'] ?? []), WpWooCommerce::readableSlug($slug) . ' → ' . WpWooCommerce::readableSlug($parentSlug)])), 0, 50);
            $parentSlug = '';
        }
        if ($parentSlug !== '' && count($path) < 50) {
            $parentTerm = $this->termId('polozky', $parentSlug, $language);
            $parent = $this->itemCategory($collection, $type, $parentSlug, $parentTerm !== null ? (string) ($this->header['nazev_terminu'][$parentTerm] ?? '') : '', $language, $state, $path);
            $grandparent = $parent !== null ? $this->db->value('SELECT parent_id FROM {collection_categories} WHERE id = ?', [$parent]) : null;
            $parent = $grandparent !== null ? (int) $grandparent : $parent; // two levels only
            // the parent's chain may have created this category meanwhile (N312-6): never a second one
            $id ??= $this->convertedId('kategorie_kolekce', $key, 'collection_categories', 'id');
            if ($id !== null && $this->db->value('SELECT 1 FROM {collection_category_texts} WHERE category_id = ? AND language = ?', [$id, $language]) !== null) {
                return $this->itemCategories[$key . '|' . $language] = $id;
            }
        }
        [$sameLanguage, $languageParams] = Slug::scope($this->db, $language);
        $address = Slug::makeUnique(slugify(WpWooCommerce::readableSlug($slug), 150) ?: 'category', fn (string $s): bool => in_array($s, CollectionCategories::RESERVED_SLUGS, true)
            || $this->db->value('SELECT 1 FROM {collection_category_texts} WHERE idk = ? AND language = ? AND slug = ? AND category_id <> ?', [$idk, $language, $s, (int) $id]) !== null
            || $this->db->value('SELECT 1 FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ?' . $sameLanguage . ' LIMIT 1', [$idk, $s, ...$languageParams]) !== null, 160);
        $title = $term !== null && ($this->header['nazev_terminu'][$term] ?? '') !== '' ? (string) $this->header['nazev_terminu'][$term] : ($name !== '' ? $name : WpWooCommerce::readableSlug($slug));
        $new = $id === null;
        try {
            $id = CollectionCategories::save($this->db, $idk, $id, $language, ['name' => $title, 'slug' => $address]
                + ($new ? ['parent_id' => $parent ?? 0, 'visible' => !($state['volby']['skryte'] ?? false)] : []));
        } catch (\InvalidArgumentException) {
            return $this->itemCategories[$key . '|' . $language] = null;
        }
        if ($new) {
            $this->writeMap('kategorie_kolekce', $key, $id);
            $state['vysledek']['kategorie_kolekce'] = (int) ($state['vysledek']['kategorie_kolekce'] ?? 0) + 1;
        }
        if ($state['volby']['presmerovani']) {
            $category = CollectionCategories::bySlug($this->db, $idk, $address, $language);
            $prefix = $language !== '' ? $language . '/' : '';
            $state['vysledek']['presmerovani'] += $category === null ? 0 : $this->redirectPaths(WpWooCommerce::oldCategoryPaths($slug, $parentSlug, rtrim($prefix, '/'), $this->categoryBase($state)),
                $prefix . CollectionCategories::path((string) $collection['seo_link'], $category), $state);
        }

        return $this->itemCategories[$key . '|' . $language] = $id;
    }

    /** The shop's own product category base found in the export's links ('' = only the default one), once per request. */
    private ?string $categoryBase = null;

    /** @param array<string, mixed> $state */
    private function categoryBase(array &$state): string
    {
        if ($this->categoryBase === null) {
            $slugs = array_values(array_map(fn (array $t): string => (string) $t[1], array_filter($this->header['terminy'], fn (array $t): bool => $t[0] === 'polozky')));
            $this->categoryBase = WpWooCommerce::categoryBase(array_map('strval', array_keys((array) ($state['prehled']['odkazy'] ?? []))), $slugs, array_map('strval', array_keys(Language::AVAILABLE)));
            $state['zaklad_kategorii'] = $this->categoryBase;
        }

        return $this->categoryBase;
    }

    /**
     * Product category slug => the slug of its parent (3.12), from the export's header.
     *
     * @return array<string, string>
     */
    private function categoryParents(): array
    {
        $parents = [];
        foreach ($this->header['predek_terminu'] as $term => $parent) {
            $parents[(string) ($this->header['terminy'][$term][1] ?? '')] = (string) $parent;
        }

        return $parents;
    }

    /**
     * The number of a category or tag term by its slug (3.12): the term of the given language when the export names the
     * terms' languages (Polylang may share a slug between languages), else the first with the slug.
     */
    private function termId(string $kind, string $slug, string $language): ?int
    {
        if ($this->termsBySlug === []) {
            foreach ($this->header['terminy'] as $id => [$k, $s]) {
                $this->termsBySlug[(string) $k][(string) $s][] = (int) $id;
            }
        }
        $ids = $this->termsBySlug[$kind][$slug] ?? [];
        foreach ($ids as $id) {
            if (($this->termLanguage($id) ?? $language) === $language) {
                return $id;
            }
        }

        return $ids[0] ?? null;
    }

    /**
     * SEO title, description and noindex from the SEO plugin meta of the post (Core\WpSeo), with the plugin variables filled in
     * from the new site and the post; trimmed to the columns of the target table. Since 3.22 (C13) the canonical address the
     * plugin set too (Core\CanonicalUrl::fromImport): one on the old site becomes a path here, the post's own address none.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     * @return array{title:string, description:string, noindex:int, canonical:string}
     */
    private function seo(array $p, string $category, int $titleLimit, int $descriptionLimit, array &$state): array
    {
        $raw = WpSeo::raw($p['meta'] ?? []);
        if ($raw['plugin'] === '') {
            return ['title' => '', 'description' => '', 'noindex' => 0, 'canonical' => ''];
        }
        $plain = fn (string $html): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('/\[[^\]]*\]/', '', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $excerpt = $plain($p['perex']);
        $context = [
            'title' => $p['titulek'], 'sitename' => $this->settings->get('site_name'), 'sitedesc' => $this->settings->get('site_description'),
            'excerpt' => mb_strimwidth($excerpt !== '' ? $excerpt : $plain($p['obsah']), 0, 160, '…'), 'category' => $category,
        ];
        $result = ['title' => WpSeo::title($raw['title'], $context, $titleLimit), 'description' => WpSeo::description($raw['description'], $context, $descriptionLimit), 'noindex' => (int) $raw['noindex'],
            'canonical' => CanonicalUrl::fromImport($raw['canonical'], (string) ($state['web']['adresa'] ?? ''), (string) ($p['odkaz'] ?? ''))];
        if ($result['title'] !== '' || $result['description'] !== '' || $result['noindex'] === 1 || $result['canonical'] !== '') {
            $state['vysledek']['seo']++;
        }

        return $result;
    }

    /**
     * Category by the category slug in WordPress (the tree is flattened); creates it when it does not exist yet. Only categories with posts are created.
     *
     * @param array<string, mixed> $state
     */
    private function category(string $url, string $name, array &$state, string $language): int
    {
        // 3.9: a category belongs to the language version of its posts (Polylang and WPML keep both in one language); two
        // languages may share a slug in WordPress, so a category of another version than the default one is mapped as slug@code
        $key = self::categoryKey($url, $language);
        if (isset($this->categories[$key])) {
            return $this->categories[$key];
        }
        $idt = $this->convertedId('rubrika', $key, 'kategorie', 'idt');
        if ($idt === null) {
            $description = $this->header['rubriky'][$url] ?? ['nazev' => $name, 'predek' => ''];
            $name = mb_substr($this->termName($url, $language) ?? ($description['nazev'] !== '' ? $description['nazev'] : ($name !== '' ? $name : $url)), 0, 100);
            $seo = slugify(rawurldecode($url), 110);
            // the same slug, name and language = the same category that is already on the site; otherwise a new one with a free slug
            $idt = $this->db->value('SELECT idt FROM {kategorie} WHERE seo_link = ? AND jazyk = ? AND LOWER(nazev) = LOWER(?)', [$seo, $language, $name]);
            if ($idt === null) {
                $idt = $this->db->insert('kategorie', [
                    'nazev' => $name, 'popis' => '', 'jazyk' => $language,
                    'seo_link' => $this->freeSlug('kategorie', $seo, $language, 'novinky/kategorie/', $state, 120),
                ]);
                Slug::fromId($this->db, 'kategorie', (int) $idt); // nothing to transliterate: category-<id>
                $state['vysledek']['rubriky']++;
            }
            $this->writeMap('rubrika', $key, (int) $idt);
        }

        return $this->categories[$key] = (int) $idt;
    }

    /** The import map key of a category: its WordPress slug, with @code for a language version other than the default (3.9). */
    public static function categoryKey(string $slug, string $language): string
    {
        return $language === '' ? $slug : $slug . '@' . $language;
    }

    /**
     * The name of a category in a language version, when the export names the language of its term (Polylang lets two
     * languages share a slug, and the header then holds the name of only one of them); null = no such term.
     */
    private function termName(string $slug, string $language): ?string
    {
        foreach ($this->header['terminy'] as $id => [$kind, $termSlug]) {
            if ($kind === 'rubrika' && $termSlug === $slug && ($this->header['nazev_terminu'][$id] ?? '') !== '' && $this->termLanguage((int) $id) === $language) {
                return $this->header['nazev_terminu'][$id];
            }
        }

        return null;
    }

    /** The language column of a category or a tag by its term number (3.9); null = the export does not name it. */
    private function termLanguage(int $term): ?string
    {
        $raw = $this->header['jazyk_terminu'][$term] ?? '';
        $code = $raw === '' ? null : WpLanguages::code($raw, $this->header['jazyky'][$raw] ?? '', [Language::defaults($this->settings), ...Language::additional($this->settings)]);

        return $code === null ? null : Language::column($this->settings, $code);
    }

    /**
     * Category for posts without a category: the one chosen in the preview, otherwise 'Nezařazené' (Uncategorized) is created.
     *
     * @param array<string, mixed> $state
     */
    private function defaultCategory(array &$state, string $language): int
    {
        $idt = (int) $state['volby']['rubrika'];
        $chosen = $idt > 0 ? $this->db->value('SELECT jazyk FROM {kategorie} WHERE idt = ?', [$idt]) : null;
        $multilingual = ($state['jazyky']['nalezeno'] ?? []) !== [];
        if ($chosen !== null && (!$multilingual || (string) $chosen === $language)) {
            return $idt;
        }
        if ($multilingual) {
            // 3.9: posts of each language version without a category get that version's own "Uncategorised"
            return $this->category('nezarazene', Language::runWith(Language::ofContent($this->settings, $language), fn (): string => t('Nezařazené'), 'admin-'), $state, $language);
        }

        return $state['volby']['rubrika'] = $this->category('nezarazene', t('Nezařazené'), $state, $language);
    }

    /** A tag is looked up by the slug made from its name and an unknown one is created in the post's language version – the same as when saving a news item in the admin. */
    private function tag(int $idc, string $wpSlug, string $name, string $language): void
    {
        $name = mb_substr(trim($name), 0, 80);
        if ($name === '') {
            return;
        }
        [$ids] = \Kaleta\Admin\Modules\Tags::findOrCreate($this->db, $name, $language);
        $this->db->run('INSERT IGNORE INTO {novinky_stitky} (idc, ids) VALUES (?, ?)', [$idc, $ids]);
        $this->writeMap('stitek', $wpSlug, $ids);
    }

    /**
     * Redirect from the old URL (both the pretty and the numeric /?p=123) to the new one. RedirectStore::add skips an identical URL by itself.
     * 3.6: an old address that already is a page or an item of this site, or that already redirects somewhere else, is left
     * alone and listed – RedirectStore::add would otherwise take it over and rewrite every link to it on the live site
     * (Core\LinkHealing) to the new, possibly hidden record.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function redirect(array $p, string $newVersion, array &$state): int
    {
        return $this->redirectPaths([self::oldPath($p['odkaz']), $p['id'] > 0 ? '?p=' . (int) $p['id'] : ''], $newVersion, $state);
    }

    /** @var array<string, true> archives whose redirects this request already looked after */
    private array $archives = [];

    /**
     * Redirects from the old archives of a post's category and tags to the imported ones (4.1.8): WordPress's default bases
     * /category/<parents>/<slug>, /category/<slug> and /tag/<slug>, behind the language prefix of a translation. Also for a
     * post imported earlier, so the same export run again adds the ones a version before 4.1.8 did not.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function archiveRedirects(array $p, array &$state, string $language): void
    {
        if (!$state['volby']['presmerovani']) {
            return;
        }
        $archives = array_map(fn (int|string $slug): array => ['stitek', (string) $slug], array_keys(array_slice($p['stitky'], 0, 20, true)));
        if ($p['rubriky'] !== []) {
            $archives[] = ['rubrika', (string) array_key_first($p['rubriky'])];
        }
        $prefix = $language !== '' ? $language . '/' : '';
        foreach ($archives as [$type, $slug]) {
            $key = $type . ':' . self::categoryKey($slug, $language);
            if ($slug === '' || isset($this->archives[$key])) {
                continue;
            }
            $this->archives[$key] = true;
            [$table, $id, $path] = $type === 'rubrika' ? ['kategorie', 'idt', 'novinky/kategorie/'] : ['stitky', 'ids', 'novinky/stitek/'];
            $ourId = $this->convertedId($type, $type === 'rubrika' ? self::categoryKey($slug, $language) : $slug, $table, $id);
            $row = $ourId === null ? null : $this->db->one('SELECT seo_link, jazyk FROM {' . $table . '} WHERE ' . $id . ' = ?', [$ourId]);
            // the map keeps one tag per WordPress slug: a tag of another version with the same slug is not this one's
            if ($row === null || ((string) $row['jazyk'] !== $language && Slug::perLanguage($this->db))) {
                continue;
            }
            $old = $type === 'rubrika' ? [$this->oldCategoryPath($slug), $slug] : [$slug];
            $state['vysledek']['presmerovani'] += $this->redirectPaths(array_map(fn (string $s): string => $prefix . ($type === 'rubrika' ? 'category/' : 'tag/') . rawurldecode($s), $old),
                $prefix . Routes::publicPath($path . $row['seo_link'], Language::ofContent($this->settings, $language), $this->db), $state);
        }
    }

    /** The slug of a news category behind the slugs of its parents, as in its old address; a cycle in the export ends it. */
    private function oldCategoryPath(string $slug): string
    {
        $path = [$slug];
        while (($parent = (string) ($this->header['rubriky'][$path[0]]['predek'] ?? '')) !== '' && !in_array($parent, $path, true)) {
            array_unshift($path, $parent);
        }

        return implode('/', $path);
    }

    /**
     * Redirects from old paths to one new address (redirect(); 3.12 also the old addresses of product categories).
     *
     * @param list<string> $oldPaths without the slashes at the ends; '' is skipped
     * @param array<string, mixed> $state
     */
    private function redirectPaths(array $oldPaths, string $newVersion, array &$state): int
    {
        $count = 0;
        foreach (array_unique($oldPaths) as $old) {
            if ($old === '' || $old === $newVersion) {
                continue;
            }
            $refused = self::redirectRefusal($this->db, $this->settings, $old, $newVersion);
            if ($refused !== '') {
                self::listRedirect($state, 'odmitnute', ['/' . self::shownPath($old), '/' . $newVersion, $refused]);
                continue;
            }
            if ($this->db->value('SELECT 1 FROM {presmerovani} WHERE z_adresy = ?', [$old]) === null) {
                RedirectStore::add($this->db, $old, $newVersion);
                self::listRedirect($state, 'nove', ['/' . $old, '/' . $newVersion]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Why an old address of an import must not redirect to its new one, or '' when it may (3.50, N125 – every importer asks
     * this: WordPress, any website, Blogger and the other exports):
     *  - not_literal: a pattern rule (*), invalid UTF-8, control or direction characters, or longer than the column (literalPath);
     *  - redirect_exists: the old address already redirects elsewhere – that redirect is kept;
     *  - address_in_use: the old address is a page, item or anything else the site answers here (addressInUse) – a redirect
     *    would hide it, and healing would rewrite every link to it.
     * An old address that already redirects to the same new one answers '' (nothing to add).
     */
    public static function redirectRefusal(Db $db, Settings $settings, string $old, string $new): string
    {
        if (!self::literalPath($old)) {
            return 'not_literal';
        }
        $existing = $db->value('SELECT na_adresu FROM {presmerovani} WHERE z_adresy = ?', [$old]);

        return match (true) {
            $existing !== null && trim((string) $existing, '/') !== trim($new, '/') => 'redirect_exists',
            $existing === null && self::addressInUse($db, $settings, $old) => 'address_in_use',
            default => '',
        };
    }

    /** An old path as it can be listed: invalid UTF-8 replaced (a refused not_literal address may carry it). */
    public static function shownPath(string $path): string
    {
        return mb_check_encoding($path, 'UTF-8') ? $path : mb_convert_encoding($path, 'UTF-8', 'UTF-8');
    }

    /**
     * May an old address of an import become a redirect source (N312-4, N312-5)? Valid UTF-8, at most 255 characters, no
     * "*" (a pattern rule in Core\RedirectRules would catch other addresses), no control or direction characters, and a
     * query only as ?p=<number> or ?lang=<code>, which the import writes itself.
     */
    public static function literalPath(string $path): bool
    {
        return $path !== '' && mb_check_encoding($path, 'UTF-8') && mb_strlen($path) <= 255 && !str_contains($path, '*')
            && preg_match('/[\p{Cc}\p{Cf}]/u', $path) !== 1 && (!str_starts_with($path, '?') || preg_match('/^\?(p=\d+|lang=[a-z0-9-]{2,35})$/D', $path) === 1);
    }

    /**
     * Does the old path already lead somewhere here – a page or an item (also hidden ones), or anything the site routes: a page
     * of a language version, the news list, a news item, a category or tag (3.6, N36-1)? Then it must not become a redirect
     * (see redirect()).
     */
    private static function addressInUse(Db $db, Settings $settings, string $path): bool
    {
        // 3.9: an old /en/… address (Polylang, WPML) belongs to the English version. A page address there is in use only when
        // that version has the page (or a redirect) – the router looks pages up by slug and language, so the default
        // language's /kontakt does not answer /en/kontakt, whatever slugs_per_language says
        $prefix = Language::splitPrefix('/' . $path);
        $language = $prefix !== null && in_array($prefix[0], Language::additional($settings), true) ? $prefix[0] : '';
        $slug = $language !== '' ? trim((string) $prefix[1], '/') : $path;
        if ($language !== '' && $slug !== '' && !str_contains($slug, '/') && !Routes::slugReserved($slug, $db)) {
            return $db->value('SELECT 1 FROM {stranky} WHERE seo_link = ? AND jazyk = ? AND smazano IS NULL', [$slug, $language]) !== null
                || $db->value('SELECT 1 FROM {presmerovani} WHERE z_adresy = ?', [$path]) !== null;
        }
        [$sameLanguage, $languageParams] = Slug::scope($db, $language);
        [$sameItemLanguage] = Slug::scope($db, $language, 'p.jazyk');
        if ($db->value('SELECT 1 FROM {stranky} WHERE seo_link = ? AND smazano IS NULL' . $sameLanguage, [$slug, ...$languageParams]) !== null
            || (!str_starts_with($path, '?') && Audit::pathResolves($db, $settings, '/' . $path))) {
            return true;
        }
        $parts = explode('/', $slug);

        return count($parts) === 2 && $db->value('SELECT 1 FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE k.seo_link = ? AND p.seo_link = ? AND p.smazano IS NULL' . $sameItemLanguage, [...$parts, ...$languageParams]) !== null;
    }

    /**
     * @param array<string, mixed> $state
     * @param list<string> $row [old, new] or [old, new, reason]
     */
    private static function listRedirect(array &$state, string $list, array $row): void
    {
        if (count($state['presmerovani'][$list]) < self::MAX_LISTED && !in_array($row, $state['presmerovani'][$list], true)) { // an archive is looked at once per batch
            $state['presmerovani'][$list][] = $row;
        }
    }

    /* ---------- language versions and translations (3.9, Core\WpLanguages) ---------- */

    /**
     * The value of the "jazyk" column for a post, page or item: by its own language (Polylang, WPML or its address), else
     * the language chosen in the options. Null = its language is one this site cannot offer, or one the import could not add.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function itemColumn(array $p, array $state): ?string
    {
        [$code, $unavailable] = self::itemLanguage($p, $state);
        if ($unavailable !== '') {
            return null;
        }
        if ($code === '') {
            return Language::column($this->settings, (string) $state['volby']['jazyk']);
        }
        $column = Language::column($this->settings, $code);

        return $column === '' && $code !== Language::defaults($this->settings) ? null : $column;
    }

    /**
     * The language versions of the export that this site does not have yet are added (the Language versions feature is
     * switched on, the codes appended to additional_languages) before the first post, so each post lands in its own
     * version. Only languages of Language::AVAILABLE; the rest are left out and reported. The report names the added
     * versions (added_to_site); with a page as the home page, a version shows in the language switcher only once its
     * translation of the home page is published (Language::published).
     *
     * @param array<string, mixed> $state
     */
    private function ensureLanguages(array &$state): void
    {
        $default = Language::defaults($this->settings);
        $wanted = array_values(array_diff(array_map('strval', array_keys((array) $state['jazyky']['nalezeno'])), [$default, '']));
        $missing = array_values(array_diff($wanted, Language::additional($this->settings)));
        if ($missing === []) {
            return;
        }
        if (!Extensions::isEnabled($this->settings, 'jazyky')) {
            Extensions::save($this->settings, [...Extensions::enabled($this->settings), 'jazyky']);
        }
        $current = array_filter(explode(',', $this->settings->get('additional_languages')), fn (string $c): bool => isset(Language::AVAILABLE[$c]) && $c !== $default);
        $this->settings->set('additional_languages', implode(',', array_values(array_unique([...$current, ...$missing]))));
        $state['jazyky']['pridano'] = array_values(array_unique([...(array) $state['jazyky']['pridano'], ...$missing]));
    }

    /**
     * A free slug for a new page, news item or category in its language version. While slugs are unique across all
     * languages (the setting slugs_per_language is off, or the database still has the global key – the 4.0 data model §3),
     * a slug another language version already has gets the usual suffix, and the clash is listed in the report with both
     * addresses, so the owner sees which addresses will change once slugs are per language. With slugs per language the
     * translation keeps its slug.
     *
     * @param string $path the address in front of the slug (novinky/, novinky/kategorie/ or '' for a page)
     * @param array<string, mixed> $state
     */
    private function freeSlug(string $table, string $base, string $language, string $path, array &$state, int $max): string
    {
        $reserved = fn (string $slug): bool => $table === 'stranky' && Routes::slugReserved($slug, $this->db);
        $inLanguage = fn (string $slug): bool => $this->db->value('SELECT 1 FROM {' . $table . '} WHERE seo_link = ? AND jazyk = ?', [$slug, $language]) !== null;
        if (Slug::perLanguage($this->db) && !$this->globalSlugKey($table)) {
            return Slug::makeUnique($base, fn (string $slug): bool => $reserved($slug) || Slug::taken($this->db, $table, $slug, $language), $max);
        }
        $slug = $table === 'stranky' ? Pages::freeSlug($this->db, $base, 0, '', $max)
            : self::availableSlug($base, fn (string $a): bool => $this->db->value('SELECT 1 FROM {' . $table . '} WHERE seo_link = ?', [$a]) !== null);
        $other = $slug === $base || $reserved($base) || $inLanguage($base) ? null : $this->db->value('SELECT jazyk FROM {' . $table . '} WHERE seo_link = ? LIMIT 1', [$base]);
        if ($other !== null) {
            $address = fn (string $code, string $s): string => '/' . ($code !== '' ? $code . '/' : '') . $path . $s;
            $state['vysledek']['kolize'] = (int) ($state['vysledek']['kolize'] ?? 0) + 1;
            if (count((array) $state['kolize']) < self::MAX_LISTED) {
                $state['kolize'][] = [$address($language, $base), $address($language, $slug), $address((string) $other, $base)];
            }
        }

        return $slug;
    }

    /** Does the table still have the unique key on seo_link alone (slugs unique across all languages)? */
    private function globalSlugKey(string $table): bool
    {
        return $this->globalKeys[$table] ??= $this->db->value(
            "SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0
             GROUP BY INDEX_NAME HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'seo_link'",
            [$this->db->tableName($table)],
        ) !== null;
    }

    /**
     * The WordPress ids of a translation group with their language code and type: [code, type, slug] by id. A WPML
     * duplicate's group (dup:<id>) includes its original.
     *
     * @param array<string, mixed> $state
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private static function groupMembers(string $group, array $state): array
    {
        $ids = (array) ($state['jazyky']['skupiny'][$group] ?? []);
        if (str_starts_with($group, 'dup:')) {
            $ids[] = (int) substr($group, 4);
        }
        $members = [];
        foreach ($ids as $id) {
            $item = $state['jazyky']['polozky'][(int) $id] ?? null;
            if (is_array($item)) {
                $members[(int) $id] = [(string) ($item[0] ?? ''), (string) ($item[1] ?? ''), (string) ($item[2] ?? '')];
            }
        }

        return $members;
    }

    /**
     * The WordPress id of the original in a translation group: the member in the site's default language (a member
     * without a known language counts as default when there is none with it explicitly); null = none.
     *
     * @param array<int, array{0: string, 1: string, 2: string}> $members
     */
    private function original(array $members): ?int
    {
        $default = Language::defaults($this->settings);
        $fallback = null;
        foreach ($members as $id => [$code]) {
            if ($code === $default) {
                return $id;
            }
            $fallback ??= $code === '' ? $id : null;
        }

        return $fallback;
    }

    /**
     * The address of the original of a collection item's translation: the original's address here when it is imported,
     * else the slug it will get from its WordPress slug; '' = the item is not a translation.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $state
     */
    private function originalSlug(array $p, array $state): string
    {
        if ($p['skupina'] === '') {
            return '';
        }
        $members = self::groupMembers((string) $p['skupina'], $state);
        $original = $this->original($members);
        if ($original === null || $original === (int) $p['id']) {
            return '';
        }
        $idp = $this->convertedId('polozka', (string) $original, 'kolekce_polozky', 'idp');
        if ($idp !== null) {
            return (string) $this->db->value('SELECT seo_link FROM {kolekce_polozky} WHERE idp = ?', [$idp]);
        }

        return $members[$original][2] !== '' ? slugify($members[$original][2], 150) : '';
    }

    /**
     * After the content: every translation points to its original in the default language (preklad_z of pages, news items
     * and categories – hreflang and the language switcher follow it), and Polylang's language home ?lang=en redirects to
     * /en/. A link set by hand earlier is never overwritten.
     *
     * @param array<string, mixed> $state
     */
    private function linkTranslations(array &$state): void
    {
        $tables = ['post' => ['clanek', 'novinky', 'idc'], 'page' => ['stranka', 'stranky', 'ids']];
        $linked = 0;
        foreach (array_keys((array) $state['jazyky']['skupiny']) as $group) {
            $members = self::groupMembers((string) $group, $state);
            $original = $this->original($members);
            if ($original === null || !isset($tables[$members[$original][1]])) {
                continue;
            }
            [$map, $table, $key] = $tables[$members[$original][1]];
            $ours = $this->convertedId($map, (string) $original, $table, $key);
            foreach ($members as $id => [$code, $type]) {
                $translation = $id === $original || $type !== $members[$original][1] ? null : $this->convertedId($map, (string) $id, $table, $key);
                if ($ours !== null && $translation !== null && $code !== '') {
                    $linked += $this->db->run('UPDATE {' . $table . '} SET preklad_z = ? WHERE ' . $key . " = ? AND preklad_z IS NULL AND jazyk <> ''", [$ours, $translation])->rowCount();
                }
            }
        }
        // categories: Polylang term_translations and WPML term groups, by term number
        $groups = [];
        foreach ($this->header['skupina_terminu'] as $term => $group) {
            [$kind, $slug] = $this->header['terminy'][$term] ?? ['', ''];
            $language = $this->termLanguage((int) $term);
            if ($kind === 'rubrika' && $language !== null) {
                $groups[$group][$language] = $this->convertedId('rubrika', self::categoryKey($slug, $language), 'kategorie', 'idt');
            }
        }
        foreach ($groups as $byLanguage) {
            $ours = $byLanguage[''] ?? null;
            foreach ($byLanguage as $language => $idt) {
                if ($ours !== null && $idt !== null && $language !== '') {
                    $linked += $this->db->run("UPDATE {kategorie} SET preklad_z = ? WHERE idt = ? AND preklad_z IS NULL AND jazyk <> ''", [$ours, $idt])->rowCount();
                }
            }
        }
        $state['vysledek']['preklady'] = (int) ($state['vysledek']['preklady'] ?? 0) + $linked;
        if ($state['volby']['presmerovani']) {
            foreach (array_intersect(array_map('strval', array_keys((array) $state['jazyky']['nalezeno'])), Language::additional($this->settings)) as $code) {
                if ($this->db->value('SELECT 1 FROM {presmerovani} WHERE z_adresy = ?', ['?lang=' . $code]) === null) {
                    RedirectStore::add($this->db, '?lang=' . $code, $code, false); // Polylang's /?lang=en – the home of the version
                    self::listRedirect($state, 'nove', ['/?lang=' . $code, '/' . $code . '/']);
                    $state['vysledek']['presmerovani']++;
                }
            }
        }
    }

    /* ---------- pass 3: images from the old site ---------- */

    /**
     * Start (or restart) of downloading images: counters from zero; what failed to download last time gets a second chance.
     *
     * @param array<string, mixed> $state
     */
    public function startImages(array &$state): void
    {
        $this->source = self::source((string) $state['web']['adresa']);
        $this->db->run("DELETE FROM {import_mapa} WHERE zdroj = ? AND typ = 'obrazek' AND nase_id = 0", [$this->source]);
        $total = (int) $this->db->value("SELECT COUNT(*) FROM {import_mapa} WHERE zdroj = ? AND typ IN ('clanek', 'stranka', 'polozka')", [$this->source]);
        $state['obr'] = ['typ' => 'clanek', 'id' => 0, 'hotovo' => 0, 'celkem' => $total, 'stazeno' => 0, 'chyb' => 0, 'chyby' => []];
        $state['faze'] = 'obrazky';
    }

    /**
     * Downloads the next batch of images: the article's featured image and the images in the text that are on the old site's domain.
     * Works on already converted records (not on the file); position = the last finished article or page.
     *
     * @param array<string, mixed> $state
     */
    public function images(array &$state, ImageDownloader $downloader): void
    {
        $this->source = self::source((string) $state['web']['adresa']);
        $this->downloadsLeft = self::IMAGE_BATCH;
        $this->end = microtime(true) + self::SECONDS;
        $this->imageBatch($state, $downloader);
        // 3.54 (D3): a text with its images rewritten waits for its search text again – filled within what the batch has left
        SearchIndex::afterBatch($this->db, $this->end, $state['faze'] === 'obrazky-hotovo');
    }

    /** @param array<string, mixed> $state */
    private function imageBatch(array &$state, ImageDownloader $downloader): void
    {
        while (true) {
            $id = $this->db->value('SELECT MIN(nase_id) FROM {import_mapa} WHERE zdroj = ? AND typ = ? AND nase_id > ?', [$this->source, $state['obr']['typ'], (int) $state['obr']['id']]);
            if ($id === null && $state['obr']['typ'] !== 'polozka') {
                $state['obr'] = ['typ' => $state['obr']['typ'] === 'clanek' ? 'stranka' : 'polozka', 'id' => 0] + $state['obr']; // pages after the articles, collection items last
                continue;
            }
            if ($id === null) {
                $state['faze'] = 'obrazky-hotovo';

                return;
            }
            if (!$this->recordImages((string) $state['obr']['typ'], (int) $id, $state, $downloader)) {
                return; // the batch ran out in the middle of a record – next time it continues with the same one
            }
            $state['obr']['id'] = (int) $id;
            $state['obr']['hotovo']++;
            if ($this->downloadsLeft <= 0 || microtime(true) > $this->end) {
                return;
            }
        }
    }

    /**
     * @param array<string, mixed> $state
     * @return bool false = the batch budget ran out, the record is not complete yet
     */
    private function recordImages(string $type, int $id, array &$state, ImageDownloader $downloader): bool
    {
        if ($type === 'polozka') {
            return $this->itemImages($id, $state, $downloader);
        }
        $record = $type === 'clanek'
            ? $this->db->one('SELECT idc, titulek, uvod, text, obrazek FROM {novinky} WHERE idc = ?', [$id])
            : $this->db->one("SELECT ids, titulek, '' AS uvod, text, '' AS obrazek FROM {stranky} WHERE ids = ?", [$id]);
        if ($record === null) {
            return true; // someone deleted the record in the meantime
        }
        $complete = true;
        $newItems = ['uvod' => (string) $record['uvod'], 'text' => (string) $record['text'], 'obrazek' => (string) $record['obrazek']];
        foreach (['uvod', 'text'] as $field) {
            $newItems[$field] = self::rewriteImages($newItems[$field], function (string $src, string $alt) use ($downloader, &$state, &$complete, $record): ?array {
                if (!$complete || !$downloader->isAllowedUrl($src)) {
                    return null; // foreign images (another domain) stay as they are – they are never downloaded
                }
                $image = $this->image($src, $alt !== '' ? $alt : (string) $record['titulek'], $state, $downloader);
                if ($image === false) {
                    $complete = false;
                }

                return is_array($image) ? self::mediaImage($this->base, $image, $alt) : null;
            });
        }
        $preview = (string) ($state['nahledy'][$id] ?? '');
        if ($type === 'clanek' && $complete && $preview !== '') {
            $image = $this->image($preview, (string) $record['titulek'], $state, $downloader);
            $complete = $image !== false;
            if (is_array($image) && $newItems['obrazek'] === '') {
                $newItems['obrazek'] = (string) $image['obr_poloha'];
            }
            if ($complete) {
                unset($state['nahledy'][$id]);
            }
        }
        if ($type === 'clanek' && $newItems !== ['uvod' => $record['uvod'], 'text' => $record['text'], 'obrazek' => $record['obrazek']]) {
            $this->db->update('novinky', $newItems, ['idc' => $id]);
            Media::recordUsage($this->db, $id, $newItems['obrazek'], $newItems['uvod'], $newItems['text']);
        } elseif ($type === 'stranka' && $newItems['text'] !== $record['text']) {
            // the images are already in Media: the build of the imported page is converted again so that it refers to them
            $before = $this->db->value('SELECT stavba FROM {stranky} WHERE ids = ?', [$id]);
            $build = $before !== null && $this->db->value('SELECT stavba_koncept FROM {stranky} WHERE ids = ?', [$id]) === null
                ? ['stavba' => self::pageBuild($this->db, (string) $record['titulek'], $newItems['text'])] : [];
            $this->db->update('stranky', ['text' => $newItems['text']] + $build, ['ids' => $id]);
            if ($build !== []) {
                ImportLayout::replaced($this->db, $id, (string) $before, $build['stavba']); // 3.33: the waiting page keeps waiting
            }
        }

        return $complete;
    }

    /**
     * Images of a collection item (2.7): image fields and images in its formatted fields from the old site go to Media, the
     * featured image of the post becomes the item's share image.
     *
     * @param array<string, mixed> $state
     * @return bool false = the batch budget ran out, the item is not complete yet
     */
    private function itemImages(int $id, array &$state, ImageDownloader $downloader): bool
    {
        $item = $this->db->one('SELECT p.idp, p.nazev, p.data, p.obrazek, k.pole, k.preset FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.idp = ?', [$id]);
        if ($item === null) {
            return true;
        }
        $data = json_decode((string) $item['data'], true) ?: [];
        $share = (string) $item['obrazek'];
        $complete = true;
        foreach (json_decode((string) $item['pole'], true) ?: [] as $field) {
            $key = (string) $field['klic'];
            $value = (string) ($data[$key] ?? '');
            if ($field['typ'] === 'obrazek' && $value !== '' && $complete && $downloader->isAllowedUrl($value)) {
                $image = $this->image($value, (string) $item['nazev'], $state, $downloader);
                $complete = $image !== false;
                $data[$key] = is_array($image) ? (string) $image['obr_poloha'] : ($image === null ? '' : $value);
            } elseif ($field['typ'] === 'html' && str_contains($value, '<img')) {
                $data[$key] = self::rewriteImages($value, function (string $src, string $alt) use ($downloader, &$state, &$complete, $item): ?array {
                    if (!$complete || !$downloader->isAllowedUrl($src)) {
                        return null;
                    }
                    $image = $this->image($src, $alt !== '' ? $alt : (string) $item['nazev'], $state, $downloader);
                    $complete = $image !== false;

                    return is_array($image) ? self::mediaImage($this->base, $image, $alt) : null;
                });
            }
        }
        $preview = (string) ($state['nahledy']['p' . $id] ?? '');
        if ($complete && $preview !== '') {
            $image = $this->image($preview, (string) $item['nazev'], $state, $downloader);
            $complete = $image !== false;
            if (is_array($image) && $share === '') {
                $share = (string) $image['obr_poloha'];
            }
            // 3.12: a product's featured image is its picture too (the image field of the Products preset), also when the
            // old site's address could not be kept in the field (only https addresses and Media paths are)
            $field = Presets::field(['preset' => $item['preset'], 'pole' => json_decode((string) $item['pole'], true) ?: []], WpWooCommerce::PRESET, 'image', ['obrazek']);
            if (is_array($image) && $field !== null && (string) ($data[$field] ?? '') === '') {
                $data[$field] = (string) $image['obr_poloha'];
            }
            if ($complete) {
                unset($state['nahledy']['p' . $id]);
            }
        }
        $this->db->update('kolekce_polozky', ['data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'obrazek' => $share], ['idp' => $id]);

        return $complete;
    }

    /**
     * Points the images of imported HTML at Media on the DOM (Core\Html::rewriteImages – never a regular expression over the
     * markup) and, when anything changed, sanitizes the result once more as the very last step before it is stored.
     * Shared with the structured importers (Import\Batch).
     *
     * @param callable(string, string): (array<string, string|int>|false|null) $image gets src and alt, see Html::rewriteImages
     */
    public static function rewriteImages(string $html, callable $image): string
    {
        try {
            return HtmlLimits::guard(function () use ($html, $image): string {
                $rewritten = Html::rewriteImages($html, $image);

                return $rewritten === $html ? $html : WpContent::safeHtml($rewritten);
            });
        } catch (HtmlTooLarge) {
            return $html; // stored content over a limit of HtmlLimits (an import before 3.8) stays as it is, with its images
        }
    }

    /**
     * The attributes of an imported image that is in Media now.
     *
     * @param array<string, mixed> $image a ka_media row
     * @return array<string, string|int>
     */
    public static function mediaImage(string $base, array $image, string $alt): array
    {
        return ['src' => $base . '/' . $image['obr_poloha'], 'alt' => $alt, 'width' => (int) $image['obr_width'], 'height' => (int) $image['obr_height'],
            'loading' => 'lazy', 'data-id' => (int) $image['ido']];
    }

    /**
     * An imported page as a build (Builder\HtmlConverter): heading and content in a narrow section, Gutenberg blocks as elements,
     * WordPress classes without a style removed. Converted as for a non-administrator: imported content never becomes Custom HTML,
     * whoever runs the import. Shared with the structured importers (Import\Batch), so every imported page looks the same in the builder.
     */
    public static function pageBuild(Db $db, string $title, string $html): ?string
    {
        $conversion = \Kaleta\Builder\HtmlConverter::convert('<h1>' . e($title) . '</h1>' . $html, false);
        $build = \Kaleta\Builder\HtmlConverter::withoutClasses($conversion['stavba'], array_column($db->all('SELECT nazev FROM {tridy}'), 'nazev'));
        foreach ($build['deti'] as &$section) {
            if ($section['typ'] === 'sekce' && !isset($section['kotva'])) {
                $section['obsah']['sirka'] = 'uzka'; // page text reads better in a narrower column
            }
        }
        unset($section);
        [$clean] = \Kaleta\Builder\Build::sanitize($build, false);

        return $clean['deti'] === [] ? null : \Kaleta\Builder\Build::toJson($clean);
    }

    /**
     * One image: from the map (already downloaded), or from the old site through Core\Images into Media.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>|null|false a ka_media row; null = cannot be downloaded; false = the batch has run out
     */
    private function image(string $url, string $name, array &$state, ImageDownloader $downloader): array|null|false
    {
        $original = self::withoutSize($url);
        $key = sha1($original);
        $ido = $this->db->value("SELECT nase_id FROM {import_mapa} WHERE zdroj = ? AND typ = 'obrazek' AND cizi_id = ?", [$this->source, $key]);
        $row = $ido === null ? null : $this->db->one('SELECT * FROM {media} WHERE ido = ?', [(int) $ido]);
        if ($row !== null || ($ido !== null && (int) $ido === 0)) {
            return $row; // done earlier, or it already failed once (null)
        }
        if ($this->downloadsLeft <= 0 || microtime(true) > $this->end) {
            return false;
        }
        $this->downloadsLeft--;
        $temporary = WpFile::folder() . '/obrazek-' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            try {
                $data = $downloader->download($original);
            } catch (\RuntimeException $e) {
                if ($original === $url) {
                    throw $e;
                }
                $data = $downloader->download((string) preg_replace('/[?#].*$/', '', $url)); // the original is missing, try at least the downsized copy from the text
            }
            file_put_contents($temporary, $data);
            $saved = Images::saveFile($temporary, basename((string) parse_url($original, PHP_URL_PATH)));
            $saved['nazev'] = mb_substr($name !== '' ? $name : $saved['nazev'], 0, 150);
            $saved['ido'] = $this->db->insert('media', $saved + ['vlastnik' => $this->author, 'datum' => date('Y-m-d H:i:s')]);
            $this->writeMap('obrazek', $key, (int) $saved['ido']);
            $state['obr']['stazeno']++;

            return $saved;
        } catch (\RuntimeException $e) {
            $this->writeMap('obrazek', $key, 0); // do not retry for every article that uses the image
            $state['obr']['chyb']++;
            $state['obr']['chyby'] = array_slice(array_merge($state['obr']['chyby'], [mb_substr($original, 0, 200) . ' – ' . t($e->getMessage()) . ($e->getCode() > 0 ? ' ' . $e->getCode() : '')]), -10);

            return null;
        } finally {
            @unlink($temporary);
        }
    }

    /* ---------- the flow shared by the admin and MCP import_wordpress (3.6) ---------- */

    /** The largest export downloaded from an address (MCP import_wordpress); a larger one goes over FTP or the admin form. */
    public const int MAX_DOWNLOAD = 50 * 1024 * 1024;

    /**
     * A new import of a file in storage/import: the first step reads the file (the preview).
     *
     * @param list<string> $siteLanguages the site's languages (default and additional)
     * @return array<string, mixed>
     */
    public static function begin(string $file, array $siteLanguages = []): array
    {
        $state = self::newState($file);
        $state['jazyky']['web'] = $siteLanguages; // 3.10: a regional language of the export folds into the version the site has (Language::forSite)
        // the fingerprint of the file that was previewed: every later batch refuses a file replaced in the meantime (3.6, N36-2)
        $path = WpFile::path($file);
        $state['otisk'] = $path !== null ? (string) hash_file('sha256', $path) : '';
        self::saveState($state);

        return $state;
    }

    /**
     * Valid import options from the admin form or from MCP, in the internal keys of DEFAULT_OPTIONS: a language only of a
     * language version the site has, the default category only an existing one, authors only existing users, menu
     * locations only those of Core\Menu. Missing keys keep their defaults.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function options(array $input, Db $db, Settings $settings): array
    {
        $options = self::DEFAULT_OPTIONS;
        foreach (['koncepty', 'stranky', 'stavitel', 'presmerovani', 'kolekce', 'menu', 'skryte', 'obrazky', 'jazyky_pridat'] as $key) {
            if (array_key_exists($key, $input)) {
                $options[$key] = (bool) $input[$key];
            }
        }
        $language = (string) ($input['jazyk'] ?? '');
        $options['jazyk'] = in_array($language, Language::additional($settings), true) ? $language : '';
        $category = (int) ($input['rubrika'] ?? 0);
        $options['rubrika'] = $category > 0 && $db->value('SELECT idt FROM {kategorie} WHERE idt = ?', [$category]) !== null ? $category : 0;
        $locations = [];
        foreach (is_array($input['menu_umisteni'] ?? null) ? $input['menu_umisteni'] : [] as $slug => $location) {
            if (is_string($location) && ($location === '' || isset(Menu::LOCATIONS[$location])) && count($locations) < 50) {
                $locations[mb_substr((string) $slug, 0, 190)] = $location;
            }
        }
        $authors = [];
        foreach (is_array($input['autori'] ?? null) ? $input['autori'] : [] as $login => $user) {
            $user = is_int($user) || (is_string($user) && ctype_digit($user)) ? (int) $user : 0;
            if ($user > 0 && count($authors) < 200 && $db->value('SELECT idu FROM {uzivatele} WHERE idu = ?', [$user]) !== null) {
                $authors[mb_substr((string) $login, 0, 60)] = $user;
            }
        }
        $options['menu_umisteni'] = $locations;
        $options['autori'] = $authors;
        $options['ponechat_vzory'] = array_values(array_unique(array_map('intval', array_filter(is_array($input['ponechat_vzory'] ?? null) ? $input['ponechat_vzory'] : [], is_numeric(...)))));
        $options['nahradit_vzory'] = array_values(array_unique(array_map('intval', array_filter(is_array($input['nahradit_vzory'] ?? null) ? $input['nahradit_vzory'] : [], is_numeric(...)))));

        return $options;
    }

    /**
     * After the preview: the chosen options, and the content import starts from the first item.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $options from options()
     */
    public static function run(array &$state, array $options): void
    {
        $fresh = self::newState((string) $state['soubor']);
        $state['volby'] = $options;
        $state['faze'] = 'import';
        $state['pozice'] = 0;
        $state['vzory'] = ['nahrazeno' => [], 'ponechano' => []]; // 3.33 (M2)
        $state['zmenene_adresy'] = []; // 3.33 (M3): [old, new, shortened | flattened]
        foreach (['vysledek', 'vynechano', 'presmerovani', 'menu_vysledek', 'autori_vysledek', 'kolize'] as $key) {
            $state[$key] = $fresh[$key];
        }
    }

    /**
     * One request's worth of work under the import lock: reading the file, importing the content or downloading images,
     * by the phase. The admin progress page and MCP import_wordpress both call it; when another window or connection holds
     * the lock, the state comes back unchanged.
     *
     * @param array<string, mixed> $state
     * @return array{0: array<string, mixed>, 1: ?\RuntimeException} the fresh state and the error that stopped the batch
     */
    public static function advance(Db $db, Settings $settings, string $base, int $author, array $state): array
    {
        if (!in_array($state['faze'], ['analyza', 'import', 'obrazky'], true)) {
            return [$state, null];
        }
        $lock = fopen(WpFile::folder() . '/import.zamek', 'c');
        if ($lock === false) {
            return [$state, null];
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            return [$state, null];
        }
        $error = null;
        try {
            @set_time_limit(60);
            $state = self::loadState((string) $state['soubor']) ?? $state; // fresh state only under the lock
            $path = WpFile::path((string) $state['soubor']);
            if ($state['otisk'] !== '' && ($path === null || !hash_equals((string) $state['otisk'], (string) hash_file('sha256', $path)))) {
                throw new \RuntimeException(t('The export file changed after the preview, so the import stopped. Start it again with the file you want to import.'));
            }
            $import = new self($db, $settings, $base, $author);
            match ($state['faze']) {
                'analyza' => self::analyze($state),
                'import' => $import->import($state),
                'obrazky' => $import->images($state, new ImageDownloader((string) $state['web']['adresa'])),
                default => null,
            };
        } catch (\RuntimeException $e) {
            $error = $e;
        } finally {
            try {
                self::saveState($state);
            } catch (\RuntimeException $e) {
                $error = $e; // the last good state stays on disk (N312-4)
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return [$state, $error];
    }

    /**
     * Downloads a WordPress export from an address into storage/import (MCP import_wordpress): only http(s) and only from
     * public addresses, through Core\ImageDownloader with its SSRF rules (verified and pinned IP, every redirect checked
     * again), at most MAX_DOWNLOAD; the file is kept only when it is a WordPress export (WpFile::verifyContent).
     *
     * @return string the file name in storage/import
     * @throws \RuntimeException with an English message
     */
    public static function download(string $url): string
    {
        $domain = ImageDownloader::domainFromUrl($url);
        if (preg_match('#^https?://#i', $url) !== 1 || $domain === '') {
            throw new \RuntimeException('Give the http(s) address of the WordPress export file.');
        }
        $data = (new ImageDownloader($url, true, self::MAX_DOWNLOAD, 60))->download($url, false);
        $name = WpFile::uploadName($domain . '-' . pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME));
        $temporary = WpFile::folder() . '/stahovani-' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            file_put_contents($temporary, $data);
            unset($data);
            (new WpFile($temporary))->verifyContent();
            if (!rename($temporary, WpFile::folder() . '/' . $name)) {
                throw new \RuntimeException('The file could not be saved – check write permissions for storage/import.');
            }
        } finally {
            @unlink($temporary);
        }

        return $name;
    }

    /** Reasons a record is left out (leftOut()), in English for the summary. */
    private const array LEFT_OUT = [
        'status' => 'private posts, trash, revisions and auto-drafts are never imported',
        'drafts_off' => 'drafts and posts pending review – the drafts option is off',
        'pages_off' => 'pages – the pages option is off',
        'collections_off' => 'items of custom post types – the collections option is off',
        'too_large' => 'posts whose HTML is over a safety limit (size, nesting or number of elements) – nothing of them was imported; too_large lists them',
        'language_unavailable' => 'posts in a language this site does not have (languages.not_available lists the ones Kaleta cannot offer; others need add_languages: true or the language added in Settings first) – nothing of them was imported',
    ];

    /** What of the photo galleries does not come over (4.1.3): what and why, in English for the summary. */
    private const array GALLERY_LOSSES = [
        'chybi' => ['gallery_photos', 'photos of [gallery ids] that are not in the export – export Media too (Tools → Export → All content) and import that file'],
        'bez_cisel' => ['galleries_without_photos', '[gallery] without photo numbers – the export does not say which photos it shows; put the gallery together again from Media'],
        'odkazy' => ['gallery_links', 'links of gallery photos – a photo in a Gallery opens full screen'],
        'popisky' => ['gallery_captions', 'captions of gallery photos that already have their own description'],
        'ikony' => ['icon_links_without_name', 'links that are only an icon and have no name (aria-label, title) – nothing of them shows; write a text for them'], // 4.1.4
    ];

    /** Post types of WooCommerce without a counterpart here (3.12), in English for the summary. */
    private const array OTHER_TYPES = [
        'product_variation' => 'WooCommerce variations – each product came over without them; list the sizes or colours in its Variants field (name | code | price per line)',
        'shop_order' => 'WooCommerce orders – a catalogue has no checkout, so orders stay in WordPress (export them there if you need them)',
        'shop_order_refund' => 'WooCommerce refunds – they stay in WordPress with the orders',
        'shop_coupon' => 'WooCommerce coupons – a catalogue has no checkout',
    ];

    /** Why a redirect was not made or a menu was not put into the draft look, in English for the summary. */
    private const array REFUSED = [
        'address_in_use' => 'the old address is a page or item of this site already – it keeps working and no link is rewritten',
        'redirect_exists' => 'the old address already redirects elsewhere – that redirect was kept',
        'not_literal' => 'the old address has a "*", invalid characters or is too long – an import never writes a pattern rule; add it by hand if you need it',
        'no_location' => 'this site has a main and a footer menu, and the other WordPress menus took them; choose with menu_locations',
        'empty' => 'none of its links lead to anything that was imported',
        'draft_taken' => 'the draft look already holds a different menu for this location – nothing was overwritten; the items are here for save_menu',
        'already_imported' => 'imported by an earlier run of this file; the items are here for save_menu if you want them again',
    ];

    /**
     * What an import found and did, in English (MCP import_wordpress). The admin shows the same state in its own views.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    public static function summary(array $state): array
    {
        $p = $state['prehled'];
        $v = $state['vysledek'];
        $skipped = [];
        foreach ($state['vynechano'] as $reason => $count) {
            $skipped[] = ['what' => $reason, 'count' => (int) $count, 'why' => self::LEFT_OUT[$reason] ?? $reason];
        }
        if ((int) ($state['polohy_neuplne'] ?? 0) > 0) {
            $skipped[] = ['what' => 'half_location', 'count' => (int) $state['polohy_neuplne'], 'why' => 'items with only a latitude or only a longitude, or with halves that are not a position – they were imported without a location; add it with save_collection_items'];
        }
        if ((int) $v['preskoceno'] > 0) {
            $skipped[] = ['what' => 'already_imported', 'count' => (int) $v['preskoceno'], 'why' => 'converted by an earlier run of this file and left as they are, so later edits stay'];
        }
        foreach ($p['jine'] as $type => $count) {
            $skipped[] = ['what' => 'type:' . $type, 'count' => (int) $count, 'why' => self::OTHER_TYPES[$type] ?? 'a content type of WordPress or of a plugin without a counterpart here'];
        }
        foreach ($p['stavitele'] ?? [] as $builder => $count) {
            $skipped[] = ['what' => 'layout:' . $builder, 'count' => (int) $count, 'why' => 'the ' . $builder . ' layout is not in the export – only the text in the post content came over; rebuild these pages from the live site (build_from_html)'];
        }
        foreach ($p['zkratky'] as $code => $count) {
            $skipped[] = ['what' => 'shortcode:' . $code, 'count' => (int) $count, 'why' => 'a plugin shortcode – the tag is removed, the text inside stays'];
        }
        foreach (self::GALLERY_LOSSES as $key => [$what, $why]) {
            if ((int) ($p['galerie'][$key] ?? 0) > 0) {
                $skipped[] = ['what' => $what, 'count' => (int) $p['galerie'][$key], 'why' => $why];
            }
        }
        if ((int) ($p['menu_bez'] ?? 0) > 0) {
            $skipped[] = ['what' => 'menu_items', 'count' => (int) $p['menu_bez'], 'why' => 'menu items outside a menu, not published, or over ' . self::MAX_MENU_ITEMS];
        }
        $skipped[] = ['what' => 'comments', 'count' => null, 'why' => 'comments are not imported – a company site has none'];
        $skipped[] = ['what' => 'author_names', 'count' => (int) $p['autori'], 'why' => 'news items have no free-text author here, so the WordPress author name is not kept: each item belongs to a user of this site (see authors); no sign-in account is created for a WordPress author'];
        if ((int) $p['prilohy'] > 0) {
            $skipped[] = ['what' => 'media_library', 'count' => (int) $p['prilohy'], 'why' => 'the media library is not copied as such: the images used in texts and the featured images are downloaded in the images phase'];
        }
        $redirect = fn (array $r): array => ['from' => (string) $r[0], 'to' => (string) $r[1]] + (isset($r[2]) ? ['why' => self::REFUSED[$r[2]] ?? (string) $r[2]] : []);
        $locations = ['hlavni' => 'main', 'paticka' => 'footer'];

        return [
            'found' => [
                'posts' => $p['clanky'], 'pages' => $p['stranky'], 'categories' => (int) $p['rubriky'], 'tags' => (int) $p['stitky'], 'authors' => (int) $p['autori'],
                'media_files' => (int) $p['prilohy'], 'images_in_texts' => (int) $p['obrazky'],
                'menus' => array_map(fn (string $slug, array $m): array => ['slug' => $slug, 'name' => (string) $m['nazev'], 'items' => (int) $m['polozky']], array_keys($p['menu']), array_values($p['menu'])),
                'custom_post_types' => array_map(fn (array $t): int => (int) $t['pocet'], $p['typy']),
                'seo_plugins' => array_keys($p['seo']),
                'language' => (string) ($state['web']['jazyk'] ?? ''), // 3.12: as the export names it (cs-CZ) – compare with the site's language
            ],
            'result' => [
                'news' => (int) $v['clanky'], 'pages' => (int) $v['stranky'], 'categories' => (int) $v['rubriky'], 'collection_items' => (int) $v['polozky'],
                'collections' => (int) ($v['kolekce'] ?? 0), 'seo_fields' => (int) $v['seo'], 'redirects' => (int) $v['presmerovani'],
                'already_imported' => (int) $v['preskoceno'], 'hidden_but_public_on_wordpress' => (int) $v['skryto'],
                'collection_categories' => (int) ($v['kategorie_kolekce'] ?? 0),
            ],
            'skipped' => $skipped,
            'redirects' => [
                'created' => array_map($redirect, array_slice($state['presmerovani']['nove'], 0, 50)),
                'more_created' => max(0, (int) $v['presmerovani'] - 50),
                'not_created' => array_map($redirect, array_slice($state['presmerovani']['odmitnute'], 0, 50)),
            ],
            'menus' => array_map(fn (array $m): array => [
                'name' => $m['nazev'], 'slug' => $m['slug'], 'location' => $locations[$m['umisteni']] ?? null, 'language' => $m['jazyk'], 'items' => $m['polozky'],
                'status' => $m['stav'] === 'koncept' ? 'in_draft_look' : 'skipped', 'why' => $m['duvod'] !== '' ? (self::REFUSED[$m['duvod']] ?? $m['duvod']) : null,
                'replaces' => $m['nahrazuje'] ?? null, 'warnings' => $m['upozorneni'],
            ] + (isset($m['deti']) ? ['items_for_save_menu' => $m['deti']] : []), $state['menu_vysledek']),
            'authors' => array_map(fn (string $login, array $a): array => ['login' => $login, 'name' => $a['jmeno'], 'posts' => $a['prispevky'],
                'news_belong_to' => ['user_id' => $a['uzivatel'], 'name' => $a['uzivatel_jmeno']],
                'why' => ['volba' => 'chosen in the options', 'email' => 'a user here has the same e-mail', 'import' => 'no user here has the author\'s e-mail – the user who runs the import'][$a['jak']] ?? $a['jak']],
                array_map('strval', array_keys($state['autori_vysledek'])), array_values($state['autori_vysledek'])),
            'images' => ['downloaded' => (int) $state['obr']['stazeno'], 'failed' => (int) $state['obr']['chyb'], 'recent_failures' => $state['obr']['chyby']],
            'starter_pages' => StarterPages::summary((array) ($state['vzory'] ?? [])), // 3.33 (M2): the starter pages replaced and kept
            'addresses_changed' => ImportPath::summary((array) ($state['zmenene_adresy'] ?? [])), // 3.33 (M3): old paths that could not be kept as they were
        ] + (($state['prilis_velke'] ?? []) !== [] ? ['too_large' => self::tooLarge($state, HtmlLimits::english(...))] : [])
            + (($p['typy'][WpWooCommerce::TYPE]['woo'] ?? false) ? ['woocommerce' => [
                'products' => (int) $p['typy'][WpWooCommerce::TYPE]['pocet'], 'product_categories' => count((array) ($p['typy'][WpWooCommerce::TYPE]['kategorie'] ?? [])),
                'collection' => (string) ($state['kolekce'][WpWooCommerce::TYPE]['seo_link'] ?? ''),
                'category_cycles_broken' => array_values((array) ($state['kategorie_cykly'] ?? [])),
                'category_base' => (string) ($state['zaklad_kategorii'] ?? '') !== '' ? '/' . $state['zaklad_kategorii'] . '/ (found in the export\'s links) and /' . WpWooCommerce::CATEGORY_BASE . '/' : '/' . WpWooCommerce::CATEGORY_BASE . '/',
                'how' => 'Products arrive in a catalogue made from the Products preset (an enquiry basket instead of a checkout): code (SKU), price, availability, '
                    . 'parameters (attributes), summary, description and the featured image as its picture. Product categories are categories of the collection '
                    . 'with their own pages (/<collection>/<category>) in every language, and the old /' . WpWooCommerce::CATEGORY_BASE . '/… addresses redirect to them '
                    . '(WooCommerce\'s default category base – a shop with another base needs a pattern redirect, migration_report shows it). '
                    . 'An import that brings everything in hidden hides the categories too: show them with the products (save_collection_category visible). '
                    . 'Put a Collection list of the products on the old shop page.',
            ]] : [])
            + (self::isMultilingual($state) ? ['languages' => self::languageSummary($state)] : []);
    }

    /**
     * Is the export from a multilingual site (Polylang or WPML, or posts with a language)? (3.9)
     *
     * @param array<string, mixed> $state
     */
    public static function isMultilingual(array $state): bool
    {
        $languages = (array) ($state['jazyky'] ?? []);

        return ($languages['plugin'] ?? '') !== '' || ($languages['nalezeno'] ?? []) !== [] || ($languages['nepodporovane'] ?? []) !== [];
    }

    /**
     * The languages of a multilingual export and what the import did with them (3.9), in English.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private static function languageSummary(array $state): array
    {
        $languages = (array) $state['jazyky'];
        $v = $state['vysledek'];
        $unavailable = [];
        foreach ((array) $languages['nepodporovane'] as $language => $count) {
            $unavailable[] = ['language' => (string) $language, 'items' => (int) $count, 'why' => 'this site cannot offer the language yet – its posts and pages are left out'];
        }

        return [
            'plugin' => $languages['plugin'] !== '' ? (string) $languages['plugin'] : null,
            'items_per_language' => array_map(intval(...), (array) $languages['nalezeno']),
            'not_available' => $unavailable,
            'translation_groups' => count((array) $languages['skupiny']),
            'added_to_site' => array_values((array) $languages['pridano']),
            'translations_linked' => (int) ($v['preklady'] ?? 0),
            'slug_clashes' => array_map(fn (array $r): array => ['address' => (string) $r[1], 'wanted' => (string) $r[0], 'taken_by' => (string) $r[2]], array_slice((array) $state['kolize'], 0, 50)),
            'more_slug_clashes' => max(0, (int) ($v['kolize'] ?? 0) - 50),
            'how' => 'Each post, page and item arrives in its language version (the site\'s default language in the main one; a missing version is added to the site, '
                . 'see added_to_site) and is linked to its original in the default language. '
                . 'Slugs are unique across languages until per-language slugs are on: a slug another language version already has got a number '
                . '(slug_clashes – these addresses change once slugs are per language), and the old address redirects to the new one.',
        ];
    }

    /**
     * The photo galleries of a post that will be imported (4.1.3): the photos they need and what cannot be kept of them.
     *
     * @param array<string, mixed> $state
     * @param array<string, mixed> $p
     */
    private static function tallyGalleries(array &$state, array $p): void
    {
        if (self::articleStatus($p['stav']) === null) {
            return;
        }
        $losses = WpContent::galleryLosses((string) $p['obsah']);
        $state['galerie_fotky'] += array_fill_keys($losses['ids'], true);
        $state['prehled']['galerie']['bez_cisel'] += $losses['without_ids'];
        $state['prehled']['galerie']['odkazy'] += $losses['links'];
        $state['prehled']['galerie']['popisky'] += $losses['captions'];
        $state['prehled']['galerie']['ikony'] = (int) ($state['prehled']['galerie']['ikony'] ?? 0) + WpContent::namelessIconLinks((string) $p['obsah']); // 4.1.4
    }

    /**
     * What is missing in the imported photo galleries (4.1.3) and icon links without a name (4.1.4), one sentence each, for the preview and the result.
     *
     * @param array<string, mixed> $state
     * @return list<string>
     */
    public static function galleryNotes(array $state): array
    {
        $galleries = (array) ($state['prehled']['galerie'] ?? []);
        $count = fn (string $key): int => (int) ($galleries[$key] ?? 0);

        return array_values(array_filter([
            $count('chybi') > 0 ? t('Gallery photos that are not in the export: %s – export Media too (in WordPress, Tools → Export → All content).', $count('chybi')) : '',
            $count('bez_cisel') > 0 ? t('Galleries that do not say which photos they show: %s – they are left out, put them together again from Media.', $count('bez_cisel')) : '',
            $count('odkazy') > 0 ? t('Links of gallery photos that are left out: %s – a photo in a gallery opens full screen.', $count('odkazy')) : '',
            $count('popisky') > 0 ? t('Captions of gallery photos that are left out, because the photo has its own description: %s.', $count('popisky')) : '',
            $count('ikony') > 0 ? t('Links that are only an icon and have no name: %s – nothing of them shows, write a text for them.', $count('ikony')) : '',
        ]));
    }

    /**
     * The posts left out because their HTML is over a limit of HtmlLimits (3.8), as "title – reason".
     *
     * @param array<string, mixed> $state
     * @param callable(array{limit: string, value: int, max: int}): string $describe HtmlLimits::english or HtmlLimits::message
     * @return list<string>
     */
    public static function tooLarge(array $state, callable $describe): array
    {
        $rows = [];
        foreach ((array) ($state['prilis_velke'] ?? []) as $row) {
            if (is_array($row) && is_array($row['limit'] ?? null)) {
                $limit = $row['limit'];
                $rows[] = (string) ($row['titulek'] ?? '') . ' – ' . $describe(['limit' => (string) ($limit['limit'] ?? ''), 'value' => (int) ($limit['value'] ?? 0), 'max' => (int) ($limit['max'] ?? 0)]);
            }
        }

        return $rows;
    }

    /* ---------- navigation menus (3.6) ---------- */

    /**
     * The menus of the file into the draft look (Core\Look), so the live navigation changes only when the look is published.
     * Each WordPress menu goes to a menu location here (menuLocations); links to imported pages, posts, categories and tags
     * point to their new addresses, custom links stay (a link to the old site's own domain becomes a path here, through the
     * redirect when there is one), and the hierarchy is kept as deep as Core\Menu allows. A location whose draft already
     * holds a different menu is left alone, and so is a menu imported by an earlier run – their items come back for save_menu.
     *
     * @param array<string, mixed> $state
     * @return list<array<string, mixed>> per WordPress menu: slug, nazev, umisteni, jazyk, polozky, stav (koncept | preskoceno), duvod, nahrazuje, upozorneni, deti
     */
    private function menus(array $state): array
    {
        $byMenu = [];
        foreach ($state['menu'] as $item) {
            $byMenu[(string) $item['menu']][] = $item;
        }
        $names = [];
        foreach (array_keys($byMenu) as $slug) {
            $names[(string) $slug] = (string) (($this->header['menu'][$slug] ?? '') ?: ($state['prehled']['menu'][$slug]['nazev'] ?? $slug));
        }
        // 3.9: a multilingual site has a menu per language (Polylang assigns them to the theme locations per language in its
        // options, which the export lacks) – each menu goes to the language of what it links to, and the locations are
        // chosen within each language version
        $menuLanguages = [];
        foreach ($byMenu as $slug => $items) {
            $menuLanguages[(string) $slug] = $this->menuLanguage($items, $state);
        }
        $locations = [];
        foreach (array_unique($menuLanguages) as $language) {
            $inLanguage = array_filter($names, fn (string $slug): bool => $menuLanguages[$slug] === $language, ARRAY_FILTER_USE_KEY);
            $locations += self::menuLocations($inLanguage, array_map('count', array_intersect_key($byMenu, $inLanguage)), (array) ($state['volby']['menu_umisteni'] ?? []));
        }
        $draft = Look::draft($this->settings)['menus'] ?? [];
        $result = [];
        foreach ($byMenu as $slug => $items) {
            $slug = (string) $slug;
            $language = $menuLanguages[$slug];
            $warnings = [];
            $tree = Menu::sanitize($this->menuTree($items, $state, $warnings));
            $location = $locations[$slug];
            $key = $location . '|' . $language;
            $earlier = $this->db->value("SELECT 1 FROM {import_mapa} WHERE zdroj = ? AND typ = 'menu' AND cizi_id = ?", [$this->source, mb_substr($slug, 0, 190)]) !== null;
            $reason = match (true) {
                $location === '' => 'no_location',
                $tree === [] => 'empty',
                $earlier => 'already_imported',
                array_key_exists($key, $draft) && $draft[$key] !== $tree => 'draft_taken',
                default => '',
            };
            $live = $location === '' ? null : $this->db->value('SELECT polozky FROM {menu} WHERE umisteni = ? AND jazyk = ?', [$location, $language]);
            if ($reason === '') {
                Look::setMenu($this->settings, $location, $language, $tree);
                $this->writeMap('menu', $slug, 1);
            }
            $result[] = ['slug' => $slug, 'nazev' => $names[$slug], 'umisteni' => $location, 'jazyk' => $language, 'polozky' => count(Menu::flatten($tree)),
                'stav' => $reason === '' ? 'koncept' : 'preskoceno', 'duvod' => $reason,
                // publishing the look replaces what visitors see now: a saved menu, or the automatic one built from the pages
                'nahrazuje' => $location === '' ? null : ($live === null ? 'the automatic menu' : sprintf('a saved menu with %d items', count(Menu::flatten(Menu::sanitize(json_decode((string) $live, true)))))),
                'upozorneni' => $warnings] + ($reason !== '' && $tree !== [] ? ['deti' => $tree] : []);
        }

        return $result;
    }

    /**
     * The language column of a WordPress menu (3.9): the language most of its items link to – posts and pages by their
     * language, categories by their term's, custom links by their address (/en/…) – else the language of the options.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $state
     */
    private function menuLanguage(array $items, array $state): string
    {
        $fallback = Language::column($this->settings, (string) $state['volby']['jazyk']);
        if (!self::isMultilingual($state)) {
            return $fallback;
        }
        $codes = array_map('strval', array_keys((array) $state['jazyky']['nalezeno']));
        $votes = [];
        foreach ($items as $item) {
            $votes[] = match ((string) $item['druh']) {
                'post_type' => is_array($found = $state['jazyky']['polozky'][(int) $item['objekt_id']] ?? null) ? (string) ($found[0] ?? '') : '',
                'taxonomy' => ($term = $this->termLanguage((int) $item['objekt_id'])) === null ? '' : ($term === '' ? Language::defaults($this->settings) : $term),
                default => WpLanguages::urlLanguage((string) $item['url'], $codes),
            };
        }
        $code = WpLanguages::majority($votes);
        $column = $code === '' ? null : Language::column($this->settings, $code);

        return $column === null || ($column === '' && $code !== Language::defaults($this->settings)) ? $fallback : $column;
    }

    /**
     * The preview's guess of each menu's language and location (3.9): the language most of its links to posts and pages
     * (or addresses) have – the import decides again with the categories too (menuLanguage) – and the locations chosen
     * within each language, as the import does.
     *
     * @param array<string, mixed> $state
     * @param string $default the site's default language
     * @return array<string, array{0: string, 1: string}> menu slug => [location hlavni | paticka | '', language code ('' = the default or not known)]
     */
    public static function previewMenus(array $state, string $default): array
    {
        $codes = array_map('strval', array_keys((array) ($state['jazyky']['nalezeno'] ?? [])));
        $votes = [];
        foreach ((array) $state['menu'] as $item) {
            $found = $state['jazyky']['polozky'][(int) $item['objekt_id']] ?? null;
            $votes[(string) $item['menu']][] = (string) $item['druh'] === 'post_type' ? (is_array($found) ? (string) ($found[0] ?? '') : '')
                : ((string) $item['druh'] === 'custom' ? WpLanguages::urlLanguage((string) $item['url'], $codes) : '');
        }
        $menus = (array) $state['prehled']['menu'];
        $languages = [];
        foreach (array_keys($menus) as $slug) {
            $language = self::isMultilingual($state) ? WpLanguages::majority($votes[(string) $slug] ?? []) : '';
            $languages[(string) $slug] = $language === $default ? '' : $language;
        }
        $result = [];
        foreach (array_unique($languages) as $language) {
            $names = $counts = [];
            foreach ($menus as $slug => $m) {
                if ($languages[(string) $slug] === $language) {
                    $names[(string) $slug] = (string) $m['nazev'];
                    $counts[(string) $slug] = (int) $m['polozky'];
                }
            }
            foreach (self::menuLocations($names, $counts, (array) ($state['volby']['menu_umisteni'] ?? [])) as $slug => $location) {
                $result[$slug] = [$location, $language];
            }
        }

        return $result;
    }

    /**
     * Which location each WordPress menu goes to: the options first (hlavni | paticka | '' = leave out), then by its name or
     * slug (footer, patička, Fußzeile… / main, primary, header…), and the largest menu still without a place becomes the
     * main menu. Each location takes one menu; the rest stay without a place. WordPress keeps its theme locations in the
     * theme settings, which an export does not contain – hence the names.
     *
     * @param array<string, string> $names slug => name
     * @param array<string, int> $counts slug => number of items
     * @param array<array-key, mixed> $chosen slug => location from the options
     * @return array<string, string> slug => hlavni | paticka | ''
     */
    public static function menuLocations(array $names, array $counts, array $chosen): array
    {
        $result = array_fill_keys(array_map('strval', array_keys($names)), '');
        $taken = [];
        $decided = [];
        foreach (array_keys($result) as $slug) {
            $location = $chosen[$slug] ?? null;
            if (is_string($location) && ($location === '' || isset(Menu::LOCATIONS[$location]))) {
                $decided[$slug] = true;
                if ($location !== '' && !isset($taken[$location])) {
                    $result[$slug] = $location;
                    $taken[$location] = true;
                }
            }
        }
        foreach ($names as $slug => $name) {
            $slug = (string) $slug;
            $text = mb_strtolower($slug . ' ' . $name);
            $location = match (true) {
                isset($decided[$slug]) => '',
                preg_match('/foot|pati[cč]k|zápatí|zapati|fu(ss|ß)|bottom/u', $text) === 1 => 'paticka',
                preg_match('/main|primary|hlavn|header|haupt|navig/u', $text) === 1 => 'hlavni',
                default => '',
            };
            if ($location !== '') {
                $decided[$slug] = true; // a footer menu never becomes the main menu, even when the footer is taken
                if (!isset($taken[$location])) {
                    $result[$slug] = $location;
                    $taken[$location] = true;
                }
            }
        }
        if (!isset($taken['hlavni'])) {
            $rest = array_diff_key($counts, $decided);
            arsort($rest);
            $first = array_key_first($rest);
            if ($first !== null) {
                $result[(string) $first] = 'hlavni';
            }
        }

        return $result;
    }

    /**
     * The items of one WordPress menu as Core\Menu items, in their order and hierarchy. An item that cannot be carried over
     * hands its sub-items to its parent; levels deeper than Core\Menu allows move up.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $state
     * @param list<string> $warnings what could not be carried over
     * @return list<array<string, mixed>>
     */
    private function menuTree(array $items, array $state, array &$warnings): array
    {
        usort($items, fn (array $a, array $b): int => [(int) $a['poradi'], (int) $a['id']] <=> [(int) $b['poradi'], (int) $b['id']]);
        $ids = array_flip(array_map(fn (array $i): int => (int) $i['id'], $items));
        $children = [];
        foreach ($items as $item) {
            $parent = (int) $item['nadrazena'];
            $children[isset($ids[$parent]) && $parent !== (int) $item['id'] ? $parent : 0][] = $item;
        }
        $convert = function (int $parent, int $depth) use (&$convert, $children, $state, &$warnings): array {
            $out = [];
            foreach ($depth > 10 ? [] : $children[$parent] ?? [] as $item) {
                $converted = $this->menuItem($item, $state, $warnings);
                $sub = $convert((int) $item['id'], $depth + 1);
                if ($converted === null) {
                    array_push($out, ...$sub);
                    continue;
                }
                $out[] = $converted + ($sub !== [] ? ['deti' => $sub] : []);
            }

            return $out;
        };

        return self::fitMenuDepth($convert(0, 0), $warnings);
    }

    /**
     * Core\Menu has one level of submenu, and below it only a group (a column of a mega menu) has items of its own. Deeper
     * WordPress levels move up: the sub-items of a link in a submenu follow it in the same submenu.
     *
     * @param list<array<string, mixed>> $tree
     * @param list<string> $warnings
     * @return list<array<string, mixed>>
     */
    public static function fitMenuDepth(array $tree, array &$warnings): array
    {
        $flatten = function (array $items) use (&$flatten): array {
            $out = [];
            foreach ($items as $item) {
                $sub = is_array($item['deti'] ?? null) ? $item['deti'] : [];
                unset($item['deti']);
                $out[] = $item;
                array_push($out, ...$flatten($sub));
            }

            return $out;
        };
        $moved = false;
        foreach ($tree as &$top) {
            $level = [];
            foreach (is_array($top['deti'] ?? null) ? $top['deti'] : [] as $child) {
                $sub = is_array($child['deti'] ?? null) ? $child['deti'] : [];
                unset($child['deti']);
                if ($sub !== [] && $child['typ'] === 'skupina') {
                    $flat = $flatten($sub);
                    $moved = $moved || count($flat) !== count($sub);
                    $level[] = $child + ['deti' => $flat];
                    continue;
                }
                $level[] = $child;
                if ($sub !== []) {
                    array_push($level, ...$flatten($sub));
                    $moved = true;
                }
            }
            unset($top['deti']);
            if ($level !== []) {
                $top['deti'] = $level;
            }
        }
        unset($top);
        if ($moved) {
            $warnings[] = 'Menu levels deeper than this site shows were moved up into the submenu above them.';
        }

        return $tree;
    }

    /**
     * One WordPress menu item as a Core\Menu item; null = it cannot be carried over (the reason goes to $warnings).
     *
     * @param array<string, mixed> $item from tallyMenuItem()
     * @param array<string, mixed> $state
     * @param list<string> $warnings
     * @return array<string, mixed>|null
     */
    private function menuItem(array $item, array $state, array &$warnings): ?array
    {
        $text = trim((string) $item['text']);
        $object = (string) $item['objekt'];
        $id = (string) $item['objekt_id'];
        $link = fn (string $url, string $fallback): array => ['typ' => 'odkaz', 'url' => $url, 'text' => $text !== '' ? $text : $fallback, 'nove_okno' => (bool) $item['nove_okno']];
        // 3.9: a link to a news item, a category or an item of another language version than the default one names the version
        $prefix = fn (array $row): string => (string) ($row['jazyk'] ?? '') !== '' ? '/' . $row['jazyk'] : '';
        if ((string) $item['druh'] === 'custom' && str_starts_with((string) $item['url'], '#pll_switcher')) {
            $warnings[] = sprintf('“%s” (the Polylang language switcher) was left out: this site shows its own language switcher.', $text);

            return null;
        }
        $found = match ((string) $item['druh']) {
            'post_type' => match (true) {
                $object === 'page' => ($ids = $this->convertedId('stranka', $id, 'stranky', 'ids')) !== null ? ['typ' => 'stranka', 'ids' => $ids, 'text' => $text] : null,
                $object === 'post' => ($row = $this->db->one('SELECT seo_link, titulek, jazyk FROM {novinky} WHERE idc = ?', [(int) $this->convertedId('clanek', $id, 'novinky', 'idc')])) !== null
                    ? $link($prefix($row) . '/novinky/' . $row['seo_link'], (string) $row['titulek']) : null,
                default => ($row = $this->db->one('SELECT p.seo_link, p.nazev, p.jazyk, k.seo_link AS kolekce FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.idp = ?',
                    [(int) $this->convertedId('polozka', $id, 'kolekce_polozky', 'idp')])) !== null ? $link($prefix($row) . '/' . $row['kolekce'] . '/' . $row['seo_link'], (string) $row['nazev']) : null,
            },
            'taxonomy' => ($this->header['terminy'][(int) $id][0] ?? '') === 'polozky' ? $this->menuItemCategory((int) $id, $link)
                : $this->menuTerm($this->header['terminy'][(int) $id] ?? ['', ''], $link, $this->termLanguage((int) $id) ?? ''),
            'post_type_archive' => $object === 'post' ? ['typ' => 'novinky', 'text' => $text]
                : (($row = $this->db->one('SELECT seo_link, nazev FROM {kolekce} WHERE idk = ?', [(int) $this->convertedId('kolekce', $object, 'kolekce', 'idk')])) !== null
                    ? $link('/' . $row['seo_link'], (string) $row['nazev']) : null),
            default => $this->menuCustom($item, $text, $state),
        };
        if ($found === null) {
            $warnings[] = sprintf('“%s” was left out: what it links to was not imported.', $text !== '' ? $text : $object . ' ' . $id);
        } elseif (($found['typ'] === 'odkaz' && ($found['text'] === '' || !Menu::isValidUrl((string) $found['url']))) || ($found['typ'] === 'skupina' && $found['text'] === '')) {
            $warnings[] = sprintf('“%s” was left out: the link %s cannot be used in a menu.', $text, (string) ($found['url'] ?? ''));
            $found = null;
        }

        return $found;
    }

    /**
     * A menu item linking to a category or a tag.
     *
     * @param array{0: string, 1: string} $term [rubrika | stitek, WordPress slug]
     * @param callable(string, string): array<string, mixed> $link
     * @return array<string, mixed>|null
     */
    private function menuTerm(array $term, callable $link, string $language): ?array
    {
        [$kind, $slug] = $term;
        // a category whose term names no language went to the language of its posts (category())
        $category = $this->convertedId('rubrika', self::categoryKey($slug, $language), 'kategorie', 'idt')
            ?? ($language === '' ? (int) $this->db->value("SELECT nase_id FROM {import_mapa} WHERE zdroj = ? AND typ = 'rubrika' AND cizi_id LIKE ? ORDER BY nase_id LIMIT 1", [$this->source, addcslashes($slug, '%_\\') . '@%']) : 0);
        $row = match ($kind) {
            'rubrika' => $this->db->one('SELECT seo_link, nazev, jazyk FROM {kategorie} WHERE idt = ?', [$category]),
            'stitek' => $this->db->one('SELECT seo_link, nazev, jazyk FROM {stitky} WHERE ids = ?', [(int) $this->convertedId('stitek', $slug, 'stitky', 'ids')]),
            default => null,
        };

        return $row === null ? null : $link(($row['jazyk'] !== '' ? '/' . $row['jazyk'] : '') . '/novinky/' . ($kind === 'rubrika' ? 'kategorie/' : 'stitek/') . $row['seo_link'], (string) $row['nazev']);
    }

    /**
     * A menu item linking to a product category (3.12): the page of the collection category it became, in its language.
     *
     * @param callable(string, string): array<string, mixed> $link
     * @return array<string, mixed>|null
     */
    private function menuItemCategory(int $term, callable $link): ?array
    {
        $slug = (string) ($this->header['terminy'][$term][1] ?? '');
        $language = $this->termLanguage($term) ?? '';
        $group = (string) ($this->header['skupina_terminu'][$term] ?? '');
        $id = $this->convertedId('kategorie_kolekce', mb_substr(WpWooCommerce::TYPE . ':' . ($group !== '' ? $group : self::categoryKey($slug, $language)), 0, 190), 'collection_categories', 'id');
        $idk = $this->convertedId('kolekce', WpWooCommerce::TYPE, 'kolekce', 'idk');
        $address = $id !== null ? $this->db->value('SELECT slug FROM {collection_category_texts} WHERE category_id = ? AND language = ?', [$id, $language]) : null;
        $category = $address !== null && $idk !== null ? CollectionCategories::bySlug($this->db, $idk, (string) $address, $language) : null;
        $collection = $idk !== null ? (string) $this->db->value('SELECT seo_link FROM {kolekce} WHERE idk = ?', [$idk]) : '';

        return $category === null || $collection === '' ? null
            : $link(($language !== '' ? '/' . $language : '') . '/' . CollectionCategories::path($collection, $category), $category['name']);
    }

    /**
     * A custom link: a link without a target (#) becomes a group; the old site's own address becomes a path here – the new
     * address when the import redirected it – and any other link stays as it is.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function menuCustom(array $item, string $text, array $state): array
    {
        $url = (string) $item['url'];
        if ($url === '' || $url === '#') {
            return ['typ' => 'skupina', 'text' => $text];
        }
        $domain = ImageDownloader::domainFromUrl((string) $state['web']['adresa']);
        $own = (str_starts_with($url, '/') && !str_starts_with($url, '//'))
            || (preg_match('#^https?://#i', $url) === 1 && $domain !== '' && ImageDownloader::domainFromUrl($url) === $domain);
        if ($own) {
            $parts = parse_url($url);
            $path = trim(rawurldecode((string) ($parts['path'] ?? '')), '/');
            $query = isset($parts['query']) ? '?' . $parts['query'] : '';
            $target = $path . $query === '' ? null : $this->db->value('SELECT na_adresu FROM {presmerovani} WHERE z_adresy = ?', [$path . $query]);
            $url = '/' . ($target !== null ? trim((string) $target, '/') : $path . $query) . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
        }

        return ['typ' => 'odkaz', 'url' => $url, 'text' => $text, 'nove_okno' => (bool) $item['nove_okno']];
    }

    /* ---------- authors (3.6) ---------- */

    /**
     * WordPress author login => the user here the news items belong to: the user the options name, else the user with the
     * author's e-mail – an existing account, none is ever created – else whoever runs the import. Kept in the state for the summary.
     *
     * @param array<string, mixed> $state
     * @return array<string, int>
     */
    private function authorMap(array &$state): array
    {
        $users = [];
        $byEmail = [];
        foreach ($this->db->all('SELECT idu, user, jmeno, email FROM {uzivatele} WHERE blokovat = 0') as $u) {
            $users[(int) $u['idu']] = (string) ($u['jmeno'] !== '' ? $u['jmeno'] : $u['user']);
            $email = mb_strtolower(trim((string) $u['email']));
            if ($email !== '' && !isset($byEmail[$email])) {
                $byEmail[$email] = (int) $u['idu'];
            }
        }
        $map = [];
        $result = [];
        foreach ($this->header['autori'] as $login => $name) {
            $login = (string) $login;
            $chosen = (int) ($state['volby']['autori'][$login] ?? 0);
            $email = (string) ($this->header['emaily'][$login] ?? '');
            [$user, $how] = match (true) {
                $chosen > 0 && isset($users[$chosen]) => [$chosen, 'volba'],
                $email !== '' && isset($byEmail[$email]) => [$byEmail[$email], 'email'],
                default => [$this->author, 'import'],
            };
            $map[$login] = $user;
            $result[$login] = ['jmeno' => $name, 'uzivatel' => $user, 'uzivatel_jmeno' => $users[$user] ?? '', 'jak' => $how,
                'prispevky' => (int) ($state['prehled']['prispevky_autoru'][$login] ?? 0)];
        }
        $state['autori_vysledek'] = $result;

        return $map;
    }

    /* ---------- map of foreign and our records ---------- */

    /** The id of our record the foreign one was already converted into – only if it still exists (a deleted one is imported again). */
    private function convertedId(string $type, string $foreignId, string $table, string $key): ?int
    {
        $ourId = $this->db->value('SELECT nase_id FROM {import_mapa} WHERE zdroj = ? AND typ = ? AND cizi_id = ?', [$this->source, $type, mb_substr($foreignId, 0, 190)]);
        if ($ourId === null || $this->db->value('SELECT ' . $key . ' FROM {' . $table . '} WHERE ' . $key . ' = ?', [(int) $ourId]) === null) {
            return null;
        }

        return (int) $ourId;
    }

    private function writeMap(string $type, string $foreignId, int $ourId): void
    {
        $this->db->run(
            'INSERT INTO {import_mapa} (zdroj, typ, cizi_id, nase_id) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE nase_id = VALUES(nase_id)',
            [$this->source, $type, mb_substr($foreignId, 0, 190), $ourId],
        );
    }
}
