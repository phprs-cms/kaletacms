<?php

declare(strict_types=1);

namespace Kaleta\Core;

use Kaleta\Builder\CollectionCategories;
use Kaleta\Builder\Publisher;

/**
 * Publishes one page, news item, collection item or proposed exception to the opening hours (4.4.0) – the one step behind
 * the bulk actions of the lists and the changes of a request. What a person was shown is named by its fingerprint: when
 * somebody has changed it since, nothing is published.
 *
 * Site parts, pop-ups, components and templates are published only from the builder (Builder\Publisher).
 *
 * @phpstan-type Result array{result: 'live'|'hidden'|'scheduled'|'changed'|'nothing'|'refused', title: string, reason: string, at: ?string, categories: list<string>, waiting: list<string>, samples: bool}
 */
final class PublishOne
{
    public const array KINDS = ['page', 'news', 'item', 'hours'];

    /** The results that changed something. */
    private const array WRITTEN = ['live', 'hidden', 'scheduled'];

    /** kind => [the section of the administration (Module::IDENT), table, key, the column with the title] */
    private const array SOURCES = [
        'page' => ['pages', 'stranky', 'ids', 'titulek'],
        'news' => ['news', 'novinky', 'idc', 'titulek'],
        'item' => ['collections', 'kolekce_polozky', 'idp', 'nazev'],
        'hours' => ['business', 'hours_exceptions', 'id', 'note'],
    ];

    /** May the signed-in person publish this kind: the permission to publish and the section it belongs to. */
    public static function may(App $app, string $kind): bool
    {
        return self::refusedTo($app, $kind) === '';
    }

    /** What the person was shown, 16 hex characters; null = there is nothing to publish. */
    public static function fingerprint(Db $db, string $kind, int $id): ?string
    {
        if (!isset(self::SOURCES[$kind])) {
            return null;
        }
        [, $table, $key] = self::SOURCES[$kind];
        $row = $db->one('SELECT * FROM {' . $table . '} WHERE ' . $key . ' = ?', [$id]);
        if ($row === null || self::isUntouched($db, $kind, $id) || ($kind === 'hours' && $row['date_to'] < Clock::today())) { // a day that is over is proposed no more (Hours::proposed)
            return null;
        }

        return self::digest($kind, $row);
    }

    /**
     * Publishes what the fingerprint names, or says why not. Checks the rights of the signed-in person.
     *
     * The fingerprint of a page may be followed by its pageState(): then a change of either leaves the page out.
     *
     * live = on the site, hidden = published but the page itself is hidden (at = when it shows by itself), scheduled = goes
     * out at the time in "at", changed = somebody has changed it since, nothing = there is nothing (more) to publish,
     * refused = see "reason". categories = hidden categories shown with an item, waiting = those left hidden for review.
     *
     * @return Result
     */
    public static function publish(App $app, string $kind, int $id, string $fingerprint): array
    {
        $reason = self::refusedTo($app, $kind);

        return $reason !== '' ? self::result('refused', reason: $reason) : self::many($app, $kind, [$id => $fingerprint])[$id];
    }

    /**
     * Publishes several of one kind; news are announced and hidden categories shown once, after the last of them. The caller
     * has checked the rights. null instead of a fingerprint = as it is now (a list that does not send what it showed).
     * categories and waiting are those of all the items together.
     *
     * @param array<int, ?string> $fingerprints id => fingerprint
     * @return array<int, Result>
     */
    public static function many(App $app, string $kind, array $fingerprints): array
    {
        if ($fingerprints === []) {
            return [];
        }
        $db = $app->db();
        [, $table, $key, $titleColumn] = self::SOURCES[$kind];
        $results = [];
        foreach ($fingerprints as $id => $fingerprint) {
            // null = locked by somebody else both times: somebody is saving it right now
            $results[$id] = $db->transactionTwice(fn (): array => self::write($app, $kind, $id, $fingerprint))
                ?? self::result('changed', (string) $db->value('SELECT ' . $titleColumn . ' FROM {' . $table . '} WHERE ' . $key . ' = ?', [$id]));
            if (in_array($results[$id]['result'], self::WRITTEN, true)) {
                self::written($app, $kind, $id, $results[$id]['title']);
            }
        }
        if (array_intersect(array_column($results, 'result'), self::WRITTEN) === []) {
            ChangeLog::nothingChanged(); // all of it is on the site already, or was left out
        }
        $live = array_keys(array_filter($results, fn (array $r): bool => $r['result'] === 'live'));
        if ($kind === 'item' && $live !== []) {
            $shown = CollectionCategories::showForItems($db, $live, $app); // 3.12: the first published items show their hidden categories
            foreach ($live as $id) {
                $results[$id] = ['categories' => $shown['shown'], 'waiting' => $shown['waiting']] + $results[$id];
            }
        }
        PageCache::clear(); // after the commit: a visitor who came meanwhile still read the old data
        if ($kind === 'news' && array_filter($results, fn (array $r): bool => $r['result'] !== 'changed') !== []) {
            Notifications::process($app); // newly published news items are announced (webhook, IndexNow)
        }

        return $results;
    }

    /** The sentence for a build the guard of job application forms refused (Publisher::guard); any other exception goes on. */
    public static function refusal(\DomainException $e): string
    {
        return match ($e->getMessage()) {
            Publisher::APPLICATION_FORM_REFUSED => t('Only a user who may open Applications can remove or replace a job application form. Nothing was published; your changes stay saved as a draft.'),
            Publisher::APPLICATION_RECIPIENTS_REFUSED => t('Only a user who may open Applications can change the recipients of a job application form. Nothing was published; your changes stay saved as a draft.'),
            Publisher::APPLICATION_FORM_SHADOWED => t('Only a user who may open Applications can hide a job application form or add another form with a file field beside it. Nothing was published; your changes stay saved as a draft.'),
            default => throw $e,
        };
    }

    /**
     * Inside the transaction: the row is locked first, so a save that is just running is waited for and seen by the comparison.
     *
     * @return Result
     */
    private static function write(App $app, string $kind, int $id, ?string $fingerprint): array
    {
        $db = $app->db();
        [, $table, $key, $titleColumn] = self::SOURCES[$kind];
        $row = $db->one('SELECT * FROM {' . $table . '} WHERE ' . $key . ' = ? FOR UPDATE', [$id]);
        if ($row === null) {
            return self::result('nothing');
        }
        $title = $kind === 'hours' ? (string) (($proposal = Hours::find($db, $id, true)) === null ? '' : Hours::describe($proposal)) : (string) $row[$titleColumn];
        $now = self::digest($kind, $row);
        if ($now === null || self::isUntouched($db, $kind, $id)) {
            return self::result('nothing', $title);
        }
        if ($fingerprint !== null && !hash_equals($now . ($kind === 'page' && strlen($fingerprint) > 16 ? self::pageState($row) : ''), $fingerprint)) {
            return self::result('changed', $title);
        }
        $time = date('Y-m-d H:i:s');
        switch ($kind) {
            case 'page':
                try {
                    Publisher::writePage($app, $row);
                } catch (\DomainException $e) {
                    return self::result('refused', $title, self::refusal($e));
                }
                $page = $db->one('SELECT zobrazit, zverejnit_od FROM {stranky} WHERE ids = ?', [$id]);
                $visible = (bool) ($page['zobrazit'] ?? false);

                return self::result($visible ? 'live' : 'hidden', $title, at: $visible ? null : ($page['zverejnit_od'] ?? null),
                    samples: Publisher::hasSamples((string) $row['stavba_koncept']));
            case 'news':
                $db->update('novinky', ['visible' => 1, 'zmeneno' => $time], ['idc' => $id]);

                return $row['datum'] > $time ? self::result('scheduled', $title, at: (string) $row['datum']) : self::result('live', $title);
            case 'item': // published now, also one that waited for its date
                $db->update('kolekce_polozky', ['zobrazit' => 1, 'zverejnit_od' => null, 'zmeneno' => $time], ['idp' => $id]);

                return self::result('live', $title);
            default:
                return self::result(Hours::apply($app, $id) ? 'live' : 'nothing', $title);
        }
    }

    /** After the commit of one record: its files and the change log – the log swallows errors, so it must not run inside a transaction. */
    private static function written(App $app, string $kind, int $id, string $title): void
    {
        switch ($kind) {
            case 'page':
                Publisher::pageWritten($app, $id, (string) $app->db()->value('SELECT stavba FROM {stranky} WHERE ids = ?', [$id]));
                ChangeLog::write($app, 'pages', 'build published', mb_substr($title, 0, 80));
                break;
            case 'news':
                ChangeLog::write($app, 'news', 'bulk published', mb_substr($title, 0, 80));
                break;
            case 'item':
                $collection = (string) $app->db()->value('SELECT k.seo_link FROM {kolekce} k JOIN {kolekce_polozky} p ON p.idk = k.idk WHERE p.idp = ?', [$id]);
                ChangeLog::write($app, 'collections', 'bulk shown', mb_substr($collection . ': ' . $title, 0, 80));
        } // hours: Hours::apply writes its own row
    }

    /**
     * The fingerprint of a row, null = nothing to publish. A page: its draft, as the list of pages sends it (SHA2). Anything
     * else: the whole row without what the site writes by itself (visits, the link check, the search text).
     *
     * @param array<string, mixed> $row
     */
    private static function digest(string $kind, array $row): ?string
    {
        if ($kind === 'page') {
            return $row['stavba_koncept'] === null || $row['smazano'] !== null ? null : substr(hash('sha256', $row['stavba_koncept']), 0, 16);
        }
        $waits = match ($kind) {
            'news' => !$row['visible'] && $row['smazano'] === null,
            'item' => !$row['zobrazit'] && $row['smazano'] === null,
            default => (bool) $row['proposed'],
        };
        if (!$waits) {
            return null;
        }
        $table = self::SOURCES[$kind][1];
        $row = AgentJournal::withoutDerived($table, AgentJournal::withoutStamps($table, $row));
        ksort($row);

        return substr(hash('sha256', serialize($row)), 0, 16);
    }

    /**
     * What publishing the layout of a page says and does besides the layout, 16 hex characters. A visible page is only visible;
     * a hidden one may go on the site with its title, texts, address and date, so any of them changed is another thing to publish.
     *
     * @param array<string, mixed> $row
     */
    public static function pageState(array $row): string
    {
        $columns = (int) $row['zobrazit'] === 1 ? ['zobrazit'] : ['zobrazit', 'titulek', 'text', 'popis', 'seo_titulek', 'seo_link', 'obrazek', 'show_on_publish', 'zverejnit_od'];

        return substr(hash('sha256', serialize(array_map(fn (string $c): string => (string) $row[$c], $columns))), 0, 16);
    }

    /** A page draft made only by opening the builder is nobody's change. */
    private static function isUntouched(Db $db, string $kind, int $id): bool
    {
        return $kind === 'page' && UntouchedDrafts::pages($db, [$id]) !== [];
    }

    /** Why the signed-in person may not publish this kind, '' = they may. */
    private static function refusedTo(App $app, string $kind): string
    {
        if (!$app->auth()->canPublish()) {
            return t('Only an editor or administrator can publish. Your changes stay saved as a draft.');
        }
        $module = self::SOURCES[$kind][0] ?? null;

        return $module !== null && ($kind !== 'news' || Extensions::isEnabled($app->settings(), 'novinky')) && $app->auth()->hasModule($module) ? '' : t('You do not have access to this module.');
    }

    /**
     * @param 'live'|'hidden'|'scheduled'|'changed'|'nothing'|'refused' $result
     * @return Result
     */
    private static function result(string $result, string $title = '', string $reason = '', ?string $at = null, bool $samples = false): array
    {
        return ['result' => $result, 'title' => $title, 'reason' => $reason, 'at' => $at, 'categories' => [], 'waiting' => [], 'samples' => $samples];
    }
}
