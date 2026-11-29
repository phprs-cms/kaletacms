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
    /**
     * The builds the scan lists by their keys: a filter value and a {{ somewhere after it. The exact test is in PHP, on each
     * build read on its own (FILTER_VALUE, then unfillable()): a REGEXP in SQL timed out on a build of a few MB under MySQL's
     * regexp_time_limit and the error ended the whole scan, and "[^"]*" missed a value holding an escaped quote (3.56 review 2).
     */
    private const string PREFILTER = '%"filtr_hodnota":"%{{%';
    /** A filter value of the stored JSON that holds a {{ – escaped characters included, possessive (no backtracking). */
    public const string FILTER_VALUE = '/"filtr_hodnota":"(?:[^"\\\\{]++|\\\\.|\{(?!\{))*+\{\{/';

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
     * monitoring callers (/status.json, the fleet heartbeat, the monthly report) with an hour, get_health with a minute.
     * The attempt is noted before the scan, so a scan that dies (memory, time) is not repeated on every poll; a failed scan
     * keeps the last result. A publish marks the result stale (invalidate()), so the next poll scans again.
     */
    public static function refresh(App $app, int $maxAge): void
    {
        $s = $app->settings();
        try {
            $state = \Kaleta\Core\Health::listFilterState($s->get(self::SETTING));
            if ($maxAge > 0 && $state['at'] > 0 && time() - $state['at'] < $maxAge) {
                return;
            }
            $s->set(self::SETTING, self::encode($state, time()));
            $s->set(self::SETTING, self::encode(self::scan($app->db()), time()));
        } catch (\Throwable) {
            // System status and monitoring open without the row rather than fail; a failed scan is not shown as a current
            // one – the result keeps the time it had (3.56 review 2)
            if (isset($state)) {
                try {
                    $s->set(self::SETTING, self::encode($state, $state['at']));
                } catch (\Throwable) {
                }
            }
        }
    }

    /**
     * 3.56 review: a build was published – the stored result is kept (System status keeps its row until the next scan) but
     * marked stale, so get_health, /status.json, the heartbeat and the monthly report scan again on their next read instead
     * of repeating it for up to an hour. Never scans here.
     */
    public static function invalidate(\Kaleta\Core\Settings $s): void
    {
        try {
            $state = \Kaleta\Core\Health::listFilterState($s->get(self::SETTING));
            if ($state['at'] > 0) {
                $s->set(self::SETTING, self::encode($state, 0));
            }
        } catch (\Throwable) {
            // a publish never fails over the status row
        }
    }

    /**
     * Every published page (visible, not in the trash), site part, pop-up, component, item template (of a collection with
     * item pages, each language's) and category template whose build holds unfillable lists: the number of such lists
     * and the places, in that order. Only the keys of the builds passing PREFILTER are listed, then each build is read on
     * its own (a buffered query of every matching build at once could exhaust the memory); a table of a later release that
     * is missing is skipped. A site part is stored by the untranslated label of its type and a suffix (language, variant):
     * Core\Health translates it when the row is shown, in the language of whoever reads it.
     *
     * @return array{count: int, places: list<array{kind: string, title: string, link: string, suffix?: string}>}
     */
    public static function scan(Db $db): array
    {
        $count = 0;
        $places = [];
        $take = static function (string $json, ?array $known, string $kind, string $title, string $link, string $suffix) use (&$count, &$places): void {
            $found = count(self::unfillable(Build::fromJson($json) ?? [], $known));
            if ($found > 0) {
                $count += $found;
                $places[] = ['kind' => $kind, 'title' => mb_substr($title, 0, 100), 'link' => $link] + ($suffix !== '' ? ['suffix' => mb_substr($suffix, 0, 120)] : []);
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
        $match = 'stavba LIKE ?';
        $matchT = 't.stavba LIKE ?';
        // [the keys of the matching builds, the build by those keys, the key columns, what the place is]
        $sources = [
            ["SELECT ids, titulek FROM {stranky} WHERE smazano IS NULL AND zobrazit = 1 AND $match", 'SELECT stavba FROM {stranky} WHERE ids = ?', ['ids'],
                static fn (array $r) => [null, 'page', (string) $r['titulek'], 'module=pages&action=builder&id=' . (int) $r['ids'], '']],
            ["SELECT typ, jazyk, varianta, nazev FROM {casti} WHERE $match", 'SELECT stavba FROM {casti} WHERE typ = ? AND jazyk = ? AND varianta = ?', ['typ', 'jazyk', 'varianta'],
                static fn (array $r) => [null, 'part', SiteParts::TYPES[(string) $r['typ']][0] ?? (string) $r['typ'],
                    'module=parts&action=builder&type=' . rawurlencode((string) $r['typ']) . '&language=' . rawurlencode((string) $r['jazyk']) . ((string) $r['varianta'] !== '' ? '&variant=' . rawurlencode((string) $r['varianta']) : ''),
                    ((string) $r['jazyk'] !== '' ? ' (' . $r['jazyk'] . ')' : '') . ((string) $r['varianta'] !== '' ? ' – ' . ((string) $r['nazev'] !== '' ? $r['nazev'] : $r['varianta']) : '')]],
            ["SELECT idpp, nazev FROM {popupy} WHERE $match", 'SELECT stavba FROM {popupy} WHERE idpp = ?', ['idpp'],
                static fn (array $r) => [null, 'popup', (string) $r['nazev'], 'module=popups&action=builder&id=' . (int) $r['idpp'], '']],
            ["SELECT idm, nazev, vlastnosti FROM {komponenty} WHERE $match", 'SELECT stavba FROM {komponenty} WHERE idm = ?', ['idm'],
                static fn (array $r) => [array_map('strval', array_column(array_filter((array) json_decode((string) $r['vlastnosti'], true), 'is_array'), 'klic')),
                    'component', (string) $r['nazev'], 'module=components&action=builder&id=' . (int) $r['idm'], '']],
            ["SELECT idk, nazev, '' AS jazyk FROM {kolekce} WHERE detail = 1 AND $match", 'SELECT stavba FROM {kolekce} WHERE idk = ?', ['idk'],
                static fn (array $r) => [$collectionKeys((int) $r['idk']), 'item', (string) $r['nazev'] . self::language($r), 'module=collections&action=builder&id=' . (int) $r['idk'], '']],
            ['SELECT t.idk, k.nazev, t.jazyk FROM {kolekce_sablony} t JOIN {kolekce} k ON k.idk = t.idk WHERE k.detail = 1 AND ' . $matchT,
                'SELECT stavba FROM {kolekce_sablony} WHERE idk = ? AND jazyk = ?', ['idk', 'jazyk'],
                static fn (array $r) => [$collectionKeys((int) $r['idk']), 'item', (string) $r['nazev'] . self::language($r),
                    'module=collections&action=builder&id=' . (int) $r['idk'] . '&language=' . rawurlencode((string) $r['jazyk']), '']],
            ['SELECT t.idk, k.nazev, t.jazyk FROM {collection_category_templates} t JOIN {kolekce} k ON k.idk = t.idk WHERE ' . $matchT,
                'SELECT stavba FROM {collection_category_templates} WHERE idk = ? AND jazyk = ?', ['idk', 'jazyk'],
                static fn (array $r) => [array_keys(CollectionCategories::sample()), 'category', (string) $r['nazev'] . self::language($r),
                    'module=collections&action=builder&id=' . (int) $r['idk'] . ((string) $r['jazyk'] !== '' ? '&language=' . rawurlencode((string) $r['jazyk']) : '') . '&template=kategorie', '']],
        ];
        foreach ($sources as [$listSql, $rowSql, $keyColumns, $place]) {
            try {
                foreach ($db->all($listSql, [self::PREFILTER]) as $r) {
                    [$known, $kind, $title, $link, $suffix] = $place($r);
                    if ($kind === 'item' && $known === null) {
                        continue;
                    }
                    $json = $db->value($rowSql, array_map(static fn (string $c) => $r[$c], $keyColumns));
                    if ($json !== null && self::filterHoldsKey((string) $json)) {
                        $take((string) $json, $known, $kind, $title, $link, $suffix);
                    }
                }
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e); // a table of a later release – nothing to find there
            }
        }

        return ['count' => $count, 'places' => $places];
    }

    /** Whether a stored build has a filter value with a {{ (a cheap test before decoding it); unsure (a PCRE error) = yes. Pure. */
    public static function filterHoldsKey(string $json): bool
    {
        return preg_match(self::FILTER_VALUE, $json) !== 0;
    }

    /**
     * The stored result: when, how many lists, at most MAX_PLACES places (kind, title, the builder's query string) – the
     * shape Core\Health::listFilterState reads. Pure.
     *
     * @param array{count: int, places: list<array{kind: string, title: string, link: string, suffix?: string}>} $result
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
