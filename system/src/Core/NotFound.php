<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Addresses visitors could not find (table ka_nenalezeno): what the administrator should redirect.
 *
 * The log keeps itself useful (1.9): probes of bots looking for other systems are never recorded, an address that works
 * again (the page was published, a translation added) or has a redirect drops out, and an address the administrator
 * ignored stays out of the warning and the list for good.
 */
final class NotFound
{
    /** Paths bots probe on every site: other systems' files, APIs and admin screens. */
    public const string BOTS = '#\.(php|asp|aspx|env|git|sql|bak|ini|xml|txt|js|css|map|png|jpe?g|gif|ico|webp)$|^(wp-|wp/|wordpress|oembed/|xmlrpc|\.|cgi-bin|vendor/|admin/|_next(/|$)|_nuxt|app$|api$|actuator|phpmyadmin|owa/|autodiscover|remote/|boaform|hnap1|solr|telescope|debug)'
        // ad-network crawlers (sellers.json next to ads.txt) and app APIs probed on every site (the public API of 1.x ended in 2.0)
        . '|^sellers\.json$|^api/'
        // path traversal (@fs/../../proc/self/environ – the Vite dev-server probe): never an address of the site
        . '|(^|/)\.\.(/|$)|^@fs/#i';

    /** At least this many visits in the period make an address worth a warning. */
    public const int HITS = 3;

    /** After this many requests of an address without a page an event is recorded once (2.8, notfound.spike). */
    public const int SPIKE = 20;

    /**
     * Is the address one that must never be kept among the addresses not found (3.38 review L2)? Anything under /quote/,
     * /application-consent/ (3.40 review M1), /_booking/, /_preorder/ or /_testimonial/ (4.1.7), also behind a language
     * prefix, in any case: a mangled customer's or applicant's link still carries a working token, and the list of
     * addresses not found is shown in Redirects.
     */
    public static function isPrivate(string $path): bool
    {
        return preg_match('#^/*(?:[a-z]{2,3}(?:-[a-z0-9]{2,8})?/+)?(?:quote|_booking|_preorder|_testimonial|' . TalentPool::PATH . ')/#i', $path) === 1;
    }

    public static function isBot(string $path): bool
    {
        return preg_match(self::BOTS, $path) === 1;
    }

    /** The log holds at most this many addresses besides the ignored ones. */
    public const int LIMIT = 2000;

    /** Days an address stays in the log after its last visit – the longest period a screen or a tool reads (ignore()). */
    public const int DAYS = 60;

    /** Adds one visit of an address without a page; the SPIKE-th one records an event. */
    public static function record(Db $db, string $path): void
    {
        if ($db->value('SELECT 1 FROM {nenalezeno} WHERE cesta = ?', [$path]) === null
            && (int) $db->value('SELECT COUNT(*) FROM {nenalezeno} WHERE ignorovano IS NULL') >= self::LIMIT) {
            // 4.1.7: a full log makes room, it never stops – the least visited addresses go first, then the oldest
            $db->run('DELETE FROM {nenalezeno} WHERE ignorovano IS NULL ORDER BY pocet, naposledy LIMIT 50');
        }
        $db->run('INSERT INTO {nenalezeno} (cesta, pocet, naposledy) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE pocet = pocet + 1, naposledy = VALUES(naposledy)', [$path, Clock::now()]);
        if ((int) $db->value('SELECT pocet FROM {nenalezeno} WHERE cesta = ?', [$path]) === self::SPIKE) {
            Events::record($db, 'notfound.spike', 'warning', t('/%s was requested %d times and there is no page or redirect.', mb_substr($path, 0, 150), self::SPIKE), ['path' => $path]);
        }
    }

    /** 4.1.7: the clean-up job removes addresses nobody asked for in DAYS; an ignored one stays, otherwise it would come back as new. */
    public static function prune(Db $db): void
    {
        $db->run('DELETE FROM {nenalezeno} WHERE ignorovano IS NULL AND naposledy < ?', [Clock::at('-' . self::DAYS . ' days')]);
    }

    /**
     * Addresses that still end in 404, were hit repeatedly in the last $days days and were not ignored. On the way, rows
     * that work again, have a redirect or are bot probes recorded by an older version are removed.
     *
     * @return list<array{cesta: string, pocet: int, naposledy: string}>
     */
    public static function pending(App $app, int $days = 7, int $limit = 100): array
    {
        $db = $app->db();
        $audit = new Audit($app);
        $out = [];
        foreach ($db->all('SELECT cesta, pocet, naposledy FROM {nenalezeno} WHERE ignorovano IS NULL AND naposledy > ? AND pocet >= ? ORDER BY pocet DESC, naposledy DESC LIMIT 500', [Clock::at('-' . $days . ' days'), self::HITS]) as $r) {
            $path = (string) $r['cesta'];
            if (self::isBot($path) || $audit->resolves('/' . $path)) {
                $db->delete('nenalezeno', ['cesta' => $path]); // nothing to do about it any more

                continue;
            }
            $out[] = ['cesta' => $path, 'pocet' => (int) $r['pocet'], 'naposledy' => (string) $r['naposledy']];
            if (count($out) >= $limit) {
                break; // 4.1.7: checking an address takes several queries – the rest waits for whoever asks for more
            }
        }

        return $out;
    }

    /** Hides addresses from the warning and the list; with no paths all addresses waiting now. Returns how many. */
    public static function ignore(App $app, ?array $paths = null): int
    {
        $db = $app->db();
        if ($paths === null) {
            $paths = array_column(self::pending($app, self::DAYS, 500), 'cesta');
        }
        $count = 0;
        foreach ($paths as $path) {
            $count += $db->run('UPDATE {nenalezeno} SET ignorovano = ? WHERE cesta = ? AND ignorovano IS NULL', [Clock::now(), trim((string) $path, '/')])->rowCount();
        }

        return $count;
    }
}
