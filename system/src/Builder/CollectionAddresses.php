<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\Db;
use Kaleta\Core\Documents;
use Kaleta\Core\Language;
use Kaleta\Core\LinkHealing;
use Kaleta\Core\RedirectRules;
use Kaleta\Core\RedirectStore;
use Kaleta\Core\Settings;

/**
 * 4.1.5: what has to follow when a collection, one of its items or one of its categories gets a new address – everything on
 * the site that names it by the old one, and a redirect from the page visitors and search engines know (as for a page or a
 * news item). Every path that changes an address goes through here. The history of builds keeps what it was.
 */
final class CollectionAddresses
{
    /**
     * The collection moved: builds, the fields linking to it, the rules of pop-ups and of site part variants, and two
     * settings name a collection by its address (only keys named "kolekce" change, never a text that reads the same).
     * The pages of its items and categories redirect by one pattern in every language version; the address of the list
     * itself does not – that is a page of its own.
     */
    public static function collectionMoved(Db $db, string $old, string $new): void
    {
        $slug = fn (mixed $value): mixed => $value === $old ? $new : $value;
        LinkHealing::inBuilds($db, $old, function (array $node) use ($slug): array {
            if (isset($node['kolekce'])) {
                $node['kolekce'] = is_array($node['kolekce']) && array_is_list($node['kolekce']) ? array_map($slug, $node['kolekce']) : $slug($node['kolekce']);
            }

            return $node;
        }, ['kolekce' => ['pole'], 'popupy' => ['pravidla'], 'casti' => ['pravidla']]);
        $settings = new Settings($db);
        foreach (['preorder_collection', 'screen_collections'] as $key) {
            $stored = explode(',', $settings->get($key));
            $renamed = array_map(fn (string $s): string => (string) $slug(trim($s)), $stored);
            if (in_array($new, $renamed, true) && $renamed !== $stored) {
                $settings->set($key, implode(',', $renamed));
            }
        }
        self::redirectAll($db, $old, $new);
    }

    /**
     * Saves an item over $previous; with a new address the linked fields of other collections follow always,
     * the redirect is for an item that was on the site. $heal = false: a batch leaves the links in texts to the redirect (a scan per row).
     *
     * @param array<string, mixed> $collection
     * @param array<string, mixed> $previous the row before the save
     * @param array<string, mixed> $row the columns to save
     */
    public static function saveItem(Db $db, array $collection, array $previous, array $row, bool $heal = true): void
    {
        $db->transaction(function () use ($db, $collection, $previous, $row, $heal): void {
            $db->update('kolekce_polozky', $row, ['idp' => (int) $previous['idp']]);
            self::itemMoved($db, $collection, $previous, $row, $heal);
        });
    }

    /**
     * @param array<string, mixed> $collection
     * @param array<string, mixed> $previous
     * @param array<string, mixed> $row
     */
    private static function itemMoved(Db $db, array $collection, array $previous, array $row, bool $heal): void
    {
        [$old, $new] = [(string) $previous['seo_link'], (string) ($row['seo_link'] ?? $previous['seo_link'])];
        if ($old === '' || $new === '' || $old === $new) {
            return;
        }
        // another language version of the item (or another item) may still have the old address: links to it stay (a link with a language prefix names its version)
        $kept = $db->value('SELECT 1 FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND idp <> ? LIMIT 1', [(int) $collection['idk'], $old, (int) $previous['idp']]) !== null;
        if (!$kept) {
            self::relink($db, (string) $collection['seo_link'], $old, $new);
        }
        if (!$collection['detail'] || (int) $previous['zobrazit'] !== 1 || $previous['smazano'] !== null) {
            return;
        }
        $language = (string) ($row['jazyk'] ?? $previous['jazyk']);
        if ($language !== (string) $previous['jazyk']) {
            return; // moved to another language version: the old address has no counterpart there
        }
        foreach (['', ...(Documents::fileField($collection) !== null ? ['/latest'] : [])] as $end) {
            self::redirect($db, $language, $collection['seo_link'] . '/' . $old . $end, $collection['seo_link'] . '/' . $new . $end, $heal && ($language !== '' || !$kept));
        }
    }

    /**
     * The pages of the collection's visible categories: "language|id" => path. Read before and after a category is saved:
     * a subcategory moves with its parent too.
     *
     * @return array<string, string>
     */
    public static function categoryPaths(Db $db, int $idk): array
    {
        $collection = (string) $db->value('SELECT seo_link FROM {kolekce} WHERE idk = ?', [$idk]);
        $paths = [];
        foreach ($db->all('SELECT DISTINCT language FROM {collection_category_texts} WHERE idk = ?', [$idk]) as $r) {
            foreach (CollectionCategories::tree($db, $idk, (string) $r['language'], true) as $category) {
                $paths[$r['language'] . '|' . $category['id']] = CollectionCategories::path($collection, $category);
            }
        }

        return $paths;
    }

    /** A category of the collection was saved over $old (its address in the language); $before = categoryPaths() before the save. @param array<string, string> $before */
    public static function categoryMoved(Db $db, int $idk, string $old, string $new, array $before): void
    {
        $collection = (string) $db->value('SELECT seo_link FROM {kolekce} WHERE idk = ?', [$idk]);
        if ($old !== $new && $db->value('SELECT 1 FROM {collection_category_texts} WHERE idk = ? AND slug = ? LIMIT 1', [$idk, $old]) === null) {
            // the lists set to the category by its address
            LinkHealing::inBuilds($db, $old, fn (array $node): array => ($node['kolekce'] ?? null) === $collection && ($node['kategorie'] ?? null) === $old ? array_replace($node, ['kategorie' => $new]) : $node);
        }
        $after = self::categoryPaths($db, $idk);
        foreach ($before as $key => $path) {
            if (isset($after[$key]) && $after[$key] !== $path) {
                $language = explode('|', $key)[0];
                $kept = $language === '' && in_array($path, $after, true); // another language version still has the address
                self::redirect($db, $language, $path, $after[$key], !$kept);
            }
        }
    }

    /**
     * The redirect of one page. A page of a language version always redirects under its prefix: /ref/old may still be the
     * page of the default language, with one address for every language too.
     */
    private static function redirect(Db $db, string $language, string $from, string $to, bool $heal): void
    {
        $prefix = $language !== '' ? $language . '/' : '';
        RedirectStore::add($db, $prefix . $from, $prefix . $to, $heal);
    }

    /**
     * Every page under the old address of a collection: one pattern rule. Older redirects into it lead to the new address
     * at once. Of rules that would then lead in a circle (two collections that swapped their addresses) the older one goes.
     */
    private static function redirectAll(Db $db, string $old, string $new): void
    {
        // the collection's earlier addresses, $new among them when it is back at one
        $earlier = array_map(fn (array $r): string => substr((string) $r['z_adresy'], 0, -2), $db->all("SELECT z_adresy FROM {presmerovani} WHERE na_adresu = ? AND z_adresy LIKE '%/*' AND z_adresy NOT LIKE '%*%*'", [$old . '/*']));
        foreach (['', ...array_map(fn (string $l): string => $l . '/', Language::additional(new Settings($db)))] as $prefix) {
            [$from, $to] = [$prefix . $old . '/', $prefix . $new . '/'];
            $db->run('UPDATE {presmerovani} SET na_adresu = CONCAT(?, SUBSTRING(na_adresu, ?)) WHERE na_adresu LIKE ?', [$to, strlen($from) + 1, $from . '%']);
            $db->run('DELETE FROM {presmerovani} WHERE na_adresu = z_adresy AND z_adresy LIKE ?', [$to . '%']);
            foreach ($earlier as $address) {
                self::redirectRenamed($db, $from, $to, $prefix . $address . '/', $address);
            }
        }
        foreach ($db->all("SELECT idp, z_adresy, na_adresu FROM {presmerovani} WHERE z_adresy = ? OR (na_adresu = ? AND z_adresy LIKE '%*%') ORDER BY z_adresy = ? DESC, idp", array_fill(0, 3, $new . '/*')) as $r) {
            if (RedirectRules::refusal($db, (string) $r['z_adresy'], (string) $r['na_adresu']) === RedirectRules::LOOP) {
                $db->delete('presmerovani', ['idp' => (int) $r['idp']]);
            }
        }
        $public = $db->value('SELECT 1 FROM {kolekce} k WHERE k.seo_link = ? AND (EXISTS (SELECT 1 FROM {collection_categories} c WHERE c.idk = k.idk AND c.visible = 1)
            OR (k.detail = 1 AND EXISTS (SELECT 1 FROM {kolekce_polozky} p WHERE p.idk = k.idk AND p.zobrazit = 1 AND p.smazano IS NULL)))', [$new]) !== null;
        if ($public && RedirectRules::refusal($db, $old . '/*', $new . '/*') === null) {
            RedirectRules::store($db, $old . '/*', $new . '/*', 301);
        }
    }

    /**
     * An item renamed at the address the collection just left (reference/x → works/y) had its earlier one (ref/x) only through
     * the pattern rule, which now skips the rename – it gets a redirect of its own, unless an item or a rule has that address.
     */
    private static function redirectRenamed(Db $db, string $from, string $to, string $earlier, string $collection): void
    {
        foreach ($db->all("SELECT z_adresy, na_adresu FROM {presmerovani} WHERE z_adresy LIKE ? AND na_adresu LIKE ? AND z_adresy NOT LIKE '%*%'", [$from . '%', $to . '%']) as $r) {
            $first = $earlier . substr((string) $r['z_adresy'], strlen($from));
            if ($db->value('SELECT 1 FROM {presmerovani} WHERE z_adresy = ?', [$first]) === null
                && $db->value('SELECT 1 FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE k.seo_link = ? AND p.seo_link = ? LIMIT 1', [$collection, explode('/', substr($first, strlen($earlier)))[0]]) === null) {
                RedirectStore::add($db, $first, (string) $r['na_adresu'], false);
            }
        }
    }

    /** The items of other collections linking to the item by its address (a field "item of another collection"), and the lists with that address as the value of such a field. */
    private static function relink(Db $db, string $collection, string $old, string $new): void
    {
        $linking = []; // collection => its fields linking to the items of $collection
        foreach ($db->all('SELECT idk, seo_link, pole FROM {kolekce} WHERE pole LIKE ?', ['%"' . $collection . '"%']) as $r) {
            $keys = array_column(array_filter(json_decode((string) $r['pole'], true) ?: [], fn (mixed $f): bool => is_array($f) && ($f['typ'] ?? '') === 'polozka' && ($f['kolekce'] ?? '') === $collection), 'klic');
            if ($keys !== []) {
                $linking[(string) $r['seo_link']] = $keys;
            }
            foreach ($keys === [] ? [] : $db->all('SELECT idp, data FROM {kolekce_polozky} WHERE idk = ? AND data LIKE ?', [(int) $r['idk'], '%"' . $old . '"%']) as $item) {
                $data = json_decode((string) $item['data'], true) ?: [];
                $changed = $data;
                foreach ($keys as $key) {
                    if (($data[$key] ?? null) === $old) {
                        $changed[$key] = $new;
                    }
                }
                if ($changed !== $data) {
                    $db->update('kolekce_polozky', ['data' => (string) json_encode($changed, JSON_UNESCAPED_UNICODE)], ['idp' => (int) $item['idp']]);
                }
            }
        }
        if ($linking === []) {
            return;
        }
        // "Class of a row by a field" knows the linked item by its name, so only the filter is here
        LinkHealing::inBuilds($db, $old, function (array $node) use ($linking, $old, $new): array {
            $keys = is_string($node['kolekce'] ?? null) ? $linking[$node['kolekce']] ?? [] : [];
            if (in_array($node['filtr_pole'] ?? null, $keys, true) && ($node['filtr_hodnota'] ?? null) === $old) {
                $node['filtr_hodnota'] = $new;
            }

            return $node;
        });
    }
}
