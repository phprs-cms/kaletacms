<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\Db;

/**
 * The pages visitors see that still have sample content (4.7.0) – the row on the dashboard and its tab in Pages, with the same
 * finding as the site audit. What was found is remembered by the fingerprint of the content, which the database works out: a
 * page changed in any way has another fingerprint and is read again, a hidden or deleted one is not asked about. So nothing
 * has to be told about a change, and a dashboard costs one query (20 ms for 600 pages with 34 MB of builds).
 */
final class SamplePages
{
    private const string CACHE = KALETA_ROOT . '/storage/cache/sample-pages.json';

    /** So many pages are read at once when their content is new. */
    private const int BATCH = 50;

    private const string FINGERPRINT = "SHA2(CONCAT(stavba IS NULL, COALESCE(stavba, text, '')), 256)";

    /** @return list<int> numbers of the pages */
    public static function visible(Db $db): array
    {
        $pages = $db->pairs('SELECT ids, ' . self::FINGERPRINT . ' FROM {stranky} WHERE zobrazit = 1 AND smazano IS NULL ORDER BY ids');
        $stamp = SampleContent::stamp(); // a new release may know other sample texts
        $cached = is_file(self::CACHE) ? json_decode((string) @file_get_contents(self::CACHE), true) : null;
        $before = is_array($cached) && ($cached['stamp'] ?? null) === $stamp && is_array($cached['found'] ?? null) ? $cached['found'] : [];
        $found = array_intersect_key($before, array_flip($pages));
        foreach (array_chunk(array_keys(array_diff_key(array_flip($pages), $found)), self::BATCH) as $new) {
            // by the fingerprint read with the content: somebody may be saving the page right now
            foreach ($db->all('SELECT stavba, text, ' . self::FINGERPRINT . ' AS fingerprint FROM {stranky} WHERE ' . self::FINGERPRINT . ' IN (' . implode(', ', array_fill(0, count($new), '?')) . ')', $new) as $p) {
                $found[$p['fingerprint']] = SampleContent::inPage($p['stavba'], (string) $p['text']);
            }
        }
        if ($found !== $before) {
            @file_put_contents(self::CACHE, (string) json_encode(['stamp' => $stamp, 'found' => $found]), LOCK_EX);
        }

        return array_map(intval(...), array_keys(array_filter($pages, fn (string $fingerprint): bool => $found[$fingerprint] ?? false)));
    }
}
