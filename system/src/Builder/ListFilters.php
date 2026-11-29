<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\App;
use Kaleta\Core\Db;

/**
 * 3.56 (D): a Collection list filtered by {{key}} where nothing can fill the key. On a page, a site part or a pop-up there
 * is no item – such a list lists every item, forever; in an item template a key the collection does not have leaves the
 * filter empty, and since 3.56 (A2) the list then shows nothing on the item pages. A correct {{field}} filter in an item
 * template is not reported.
 *
 * The rule is unfillable() – the build check (Check::collections, every build save over MCP and the site audit) and the
 * System status row (Core\Health, from the stored result refresh() writes: Core may not call the builder) use the same.
 */
final class ListFilters
{
    public const string SETTING = 'list_filters_watch';
    public const string NO_ITEM = 'no_item';
    public const string UNKNOWN_FIELD = 'unknown_field';
    /** At most this many places are stored by name (the count covers them all). */
    public const int MAX_PLACES = 10;
    /** Only published builds that may hold a {{…}} filter value are read (builds are stored with unescaped unicode and slashes). */
    private const string PREFILTER = '%filtr_hodnota%{{%';

    /**
     * The lists of the build whose filter value holds a {{key}} nothing fills: $known = the keys of the item the place has
     * (an item template's collection, a category template's category, a component's properties), null = no item here.
     * Counted: a list of items (not of categories) with a filter field and no visitor filter buttons. A list nested in
     * another list is filled by the outer row and a component is a leaf – neither is judged. Pure.
     *
     * @param array<string, mixed> $build
     * @param ?list<string> $known
     * @return list<array{id: ?string, key: string, why: string}>
     */
    public static function unfillable(array $build, ?array $known): array
    {
        $out = [];
        $walk = static function (array $children) use (&$walk, &$out, $known): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $type = $p['typ'] ?? '';
                if ($type === Elements\CollectionList::TYPE) {
                    $o = is_array($p['obsah'] ?? null) ? $p['obsah'] : [];
                    if (($o['zdroj'] ?? 'polozky') !== 'kategorie' && empty($o['filtry']) && preg_match(Collections::KEY_PATTERN, (string) ($o['filtr_pole'] ?? '')) === 1
                        && preg_match_all(Collections::PLACEHOLDER_PATTERN, (string) ($o['filtr_hodnota'] ?? ''), $m) > 0) {
                        $id = isset($p['id']) ? (string) $p['id'] : null;
                        foreach (array_values(array_unique($m[1])) as $key) {
                            if ($known === null) {
                                $out[] = ['id' => $id, 'key' => $key, 'why' => self::NO_ITEM];
                                break; // one finding per list: nothing fills any of its keys
                            }
                            if (!in_array($key, $known, true)) {
                                $out[] = ['id' => $id, 'key' => $key, 'why' => self::UNKNOWN_FIELD];
                            }
                        }
                    }

                    continue; // the lists inside are filled by this list's rows
                }
                if ($type !== Elements\Component::TYPE && is_array($p['deti'] ?? null)) {
                    $walk($p['deti']);
                }
            }
        };
        $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);

        return $out;
    }

    /**
     * Scans the published builds when the stored result is older than $maxAge seconds (0 = always) and stores what it
     * found (list_filters_watch): System status calls it with 0, so an administrator sees the truth right after a fix; the
     * monitoring callers (get_health, /status.json, the fleet heartbeat) with an hour. A failed scan keeps the last result.
     */
    public static function refresh(App $app, int $maxAge): void
    {
        $s = $app->settings();
        try {
            $state = \Kaleta\Core\Health::listFilterState($s->get(self::SETTING));
            if ($maxAge > 0 && $state['at'] > 0 && time() - $state['at'] < $maxAge) {
                return;
            }
            $s->set(self::SETTING, self::encode(self::scan($app->db()), time()));
        } catch (\Throwable) {
            // System status and monitoring open without the row rather than fail
        }
    }

    /**
     * Every published page (visible, not in the trash), site part, pop-up, component, item template (of a collection with
     * item pages, each language's) and category template whose build holds unfillable lists: the number of such lists
     * and the places, in that order. Rows are read one at a time, only those passing PREFILTER; a table of a later
     * release that is missing is skipped.
     *
     * @return array{count: int, places: list<array{kind: string, title: string, link: string}>}
     */
    public static function scan(Db $db): array
    {
        $count = 0;
        $places = [];
        $take = static function (string $json, ?array $known, string $kind, string $title, string $link) use (&$count, &$places): void {
            $found = count(self::unfillable(Build::fromJson($json) ?? [], $known));
            if ($found > 0) {
                $count += $found;
                $places[] = ['kind' => $kind, 'title' => mb_substr($title, 0, 100), 'link' => $link];
            }
        };
        $keys = [];
        $collectionKeys = static function (int $idk) use ($db, &$keys): ?array {
            if (!array_key_exists($idk, $keys)) {
                $collection = Collections::byId($db, $idk);
                $keys[$idk] = $collection !== null ? Check::collectionKeys($db, $collection) : null;
            }

            return $keys[$idk];
        };
        $sources = [
            ['SELECT ids, titulek, stavba FROM {stranky} WHERE smazano IS NULL AND zobrazit = 1 AND stavba LIKE ?', static fn (array $r) => [null, 'page', (string) $r['titulek'], 'module=pages&action=builder&id=' . (int) $r['ids']]],
            ['SELECT typ, jazyk, varianta, nazev, stavba FROM {casti} WHERE stavba LIKE ?', static fn (array $r) => [null, 'part', ApplicationFormWatch::partTitle($r),
                'module=parts&action=builder&type=' . rawurlencode((string) $r['typ']) . '&language=' . rawurlencode((string) $r['jazyk']) . ((string) $r['varianta'] !== '' ? '&variant=' . rawurlencode((string) $r['varianta']) : '')]],
            ['SELECT idpp, nazev, stavba FROM {popupy} WHERE stavba LIKE ?', static fn (array $r) => [null, 'popup', (string) $r['nazev'], 'module=popups&action=builder&id=' . (int) $r['idpp']]],
            ['SELECT idm, nazev, vlastnosti, stavba FROM {komponenty} WHERE stavba LIKE ?', static fn (array $r) => [array_map('strval', array_column(array_filter((array) json_decode((string) $r['vlastnosti'], true), 'is_array'), 'klic')),
                'component', (string) $r['nazev'], 'module=components&action=builder&id=' . (int) $r['idm']]],
            ["SELECT idk, nazev, '' AS jazyk, stavba FROM {kolekce} WHERE detail = 1 AND stavba LIKE ?", static fn (array $r) => [$collectionKeys((int) $r['idk']), 'item', (string) $r['nazev'] . self::language($r),
                'module=collections&action=builder&id=' . (int) $r['idk']]],
            ['SELECT t.idk, k.nazev, t.jazyk, t.stavba FROM {kolekce_sablony} t JOIN {kolekce} k ON k.idk = t.idk WHERE k.detail = 1 AND t.stavba LIKE ?', static fn (array $r) => [$collectionKeys((int) $r['idk']),
                'item', (string) $r['nazev'] . self::language($r), 'module=collections&action=builder&id=' . (int) $r['idk'] . '&language=' . rawurlencode((string) $r['jazyk'])]],
            ['SELECT t.idk, k.nazev, t.jazyk, t.stavba FROM {collection_category_templates} t JOIN {kolekce} k ON k.idk = t.idk WHERE t.stavba LIKE ?', static fn (array $r) => [array_keys(CollectionCategories::sample()),
                'category', (string) $r['nazev'] . self::language($r), 'module=collections&action=builder&id=' . (int) $r['idk'] . ((string) $r['jazyk'] !== '' ? '&language=' . rawurlencode((string) $r['jazyk']) : '') . '&template=kategorie']],
        ];
        foreach ($sources as [$sql, $place]) {
            try {
                $stmt = $db->run($sql, [self::PREFILTER]);
                while (($r = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                    [$known, $kind, $title, $link] = $place($r);
                    if ($kind === 'item' && $known === null) {
                        continue;
                    }
                    $take((string) $r['stavba'], $known, $kind, $title, $link);
                }
                $stmt->closeCursor();
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e); // a table of a later release – nothing to find there
            }
        }

        return ['count' => $count, 'places' => $places];
    }

    /**
     * The stored result: when, how many lists, at most MAX_PLACES places (kind, title, the builder's query string) – the
     * shape Core\Health::listFilterState reads. Pure.
     *
     * @param array{count: int, places: list<array{kind: string, title: string, link: string}>} $result
     */
    public static function encode(array $result, int $at): string
    {
        return (string) json_encode(['at' => $at, 'count' => $result['count'], 'places' => array_slice($result['places'], 0, self::MAX_PLACES)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** " (en)" after the name of a language version's template, '' for the default one. */
    private static function language(array $r): string
    {
        return (string) $r['jazyk'] !== '' ? ' (' . $r['jazyk'] . ')' : '';
    }
}
