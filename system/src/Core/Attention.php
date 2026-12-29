<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * "Waiting for you" on the dashboard (4.2, one list since 4.5.0): problems and reminders, then the requests to Claude that
 * wait for a person, new and unanswered enquiries, the drafts (Core\PendingReview) and every other count of the sections the
 * person may open – nothing twice. When nothing waits, one calm line with what is known to be in order.
 *
 * Admin\Kernel::desktop gathers the facts, of() only orders and words them – no database, no settings. Addresses are
 * relative to the site.
 *
 * 4.2.2: a count stands after its words ("New enquiries: 1") – right for every number in every language.
 *
 * @phpstan-type Row array{state: 'error'|'warning'|'neutral', kind: string, text: string, url: string, count?: int, title?: string, details?: string, chip?: array{state: string, words: string}, action?: string, action_label?: string}
 */
final class Attention
{
    /** A backup older than this many days is a reminder. */
    public const int BACKUP_DAYS = 8;

    /** New and unanswered enquiries say how long the oldest one has waited from this many days on. */
    public const int WAITING_DAYS = 2;

    /** So many requests stand before the enquiries and drafts; the rest come after everything else. */
    public const int REQUESTS_FIRST = 5;

    /** So many requests have a row with their name; the others are one row that leads to the list of requests. */
    public const int REQUESTS_NAMED = 20;

    /**
     * Facts (each one missing or null = not known, or not for this person):
     *  - restore_failed (bool): an earlier update left files of two versions behind (Updater::restoreFailed);
     *  - health (list of the rows of Health::checks): administrators only;
     *  - requests (list of Requests::waiting with their words and what to do, Admin\RequestState); null = not read, their number from pending stays;
     *  - enquiries (int), oldest (?string): new enquiries and the date of the oldest;
     *  - unanswered (int), unanswered_oldest (?string): enquiries that were read but not answered (4.3.3);
     *  - assigned ({new, unanswered, other}): the open enquiries this person handles – part of the two counts above, and the rest;
     *  - pending (list of PendingReview::all); news_awaiting (int): how many of its news drafts are of news authors;
     *  - news_drafts (int): a news author's own drafts, which pending leaves out;
     *  - bookings, preorders, whistleblowing (int): what the menu counts there;
     *  - my_work (int): what else My work has – tasks, quotes, reviews that are due;
     *  - not_found (int): addresses that keep ending with "page not found";
     *  - samples (int): pages visitors see that still have sample texts (4.7.0, Builder\SamplePages);
     *  - backup (int): when the last backup was made (Unix time, 0 = never);
     *  - update ({version, days}): a release that has waited long enough for a reminder;
     *  - security_update (bool): a security release waits – the message above the page says so, so nothing here is "all right";
     *  - up_to_date (bool): the update source says there is nothing newer;
     *  - instructions (string): who changed the instructions for Claude.
     *
     * @param array<string, mixed> $facts
     * @return array{rows: list<Row>, calm: list<string>, recommendations: int} calm and recommendations are filled only without rows
     */
    public static function of(array $facts, int $now): array
    {
        $rows = [];
        $backups = 'admin.php?module=settings&tab=backups';
        $restoreFailed = !empty($facts['restore_failed']);
        if ($restoreFailed) {
            // 4.0.12: a rollback that keeps visitors on the maintenance page (a killed one too) is said first, where the owner lands
            $rows[] = ['state' => 'error', 'kind' => 'update_failed', 'url' => $backups,
                'text' => t('An earlier update could not put every file back, so visitors see the maintenance page. An update that installs completely clears it; a failed one leaves it as it is.')];
        }
        $health = $facts['health'] ?? [];
        // the failed update has its own row above
        $problems = count(array_filter($health, fn (array $r): bool => $r['stav'] === 'chyba' && !($restoreFailed && $r['nazev'] === t('Update rollback'))));
        if ($problems > 0) {
            $rows[] = ['state' => 'error', 'kind' => 'health', 'url' => 'admin.php?module=status', 'count' => $problems, 'text' => t('Problems in System status to fix')];
        }
        if (($facts['not_found'] ?? 0) > 0) {
            $rows[] = ['state' => 'warning', 'kind' => 'not_found', 'url' => 'admin.php?module=redirects#nenalezeno', 'count' => (int) $facts['not_found'],
                'text' => t('Addresses that ended with “page not found” this week'),
                'title' => t('Addresses on your site that repeatedly ended with “page not found” this week: %d. Visitors came from an old link or a typo – send each one to the right page with a redirect, or ignore it.', (int) $facts['not_found']),
                'action' => 'admin.php?module=redirects&action=ignore_all', 'action_label' => t('Ignore all')];
        }
        if (($facts['samples'] ?? 0) > 0) {
            $rows[] = ['state' => 'warning', 'kind' => 'samples', 'url' => 'admin.php?module=pages&status=sample', 'count' => (int) $facts['samples'],
                'text' => t('Pages on the website with sample texts'),
                'title' => t('Visitors see the sample texts a page starts with. Write your own or delete them, then publish the page.')];
        }
        $backup = $facts['backup'] ?? null;
        if ($backup !== null && $now - $backup > self::BACKUP_DAYS * 86400) {
            $rows[] = ['state' => 'warning', 'kind' => 'backup', 'url' => $backups,
                'text' => $backup === 0 ? t('The site has no database backup yet.') : t('The last database backup is from %s.', self::date($backup))];
        }
        if (($facts['update'] ?? null) !== null) {
            ['version' => $version, 'days' => $days] = $facts['update'];
            $rows[] = ['state' => 'warning', 'kind' => 'update_age', 'url' => $backups, 'text' => t('Version %s has been available for %d days', $version, $days),
                'title' => t('Version %s has been available for %d days and this site still runs %s. Security fixes come out only in the newest release, so keep the site up to date.', $version, $days, KALETA_VERSION)];
        }
        if (($facts['instructions'] ?? null) !== null) {
            // 3.15 (N44): every connection gets the instructions – a change by anyone (a Claude connection too) is checked by a person
            $rows[] = ['state' => 'warning', 'kind' => 'claude_instructions', 'url' => 'admin.php?module=claude_settings#zmena-pokynu',
                'text' => trim(t('The instructions for Claude changed – check them.') . ' ' . $facts['instructions']),
                'action' => 'admin.php?module=claude_settings&action=instructions_seen', 'action_label' => t('Dismiss')];
        }
        $requests = array_map(fn (array $r): array => ['state' => 'neutral', 'kind' => 'request', 'url' => 'admin.php?module=requests&action=detail&id=' . $r['id'], 'text' => $r['title'],
            'details' => $r['todo'] . ' · ' . format_date($r['updated_at'], true), 'chip' => ['state' => $r['state'], 'words' => $r['words']]], $facts['requests'] ?? []);
        array_push($rows, ...array_slice($requests, 0, self::REQUESTS_FIRST));
        $mine = fn (string $which): string => ($facts['assigned'][$which] ?? 0) > 0 ? t('%d assigned to you', $facts['assigned'][$which]) : '';
        $facts['assigned_other'] = $facts['assigned']['other'] ?? 0;
        $count = function (string $kind, string $text, string $url, string ...$details) use (&$rows, $facts): void {
            if (($facts[$kind] ?? 0) > 0) {
                $rows[] = ['state' => 'neutral', 'kind' => $kind, 'url' => $url, 'count' => (int) $facts[$kind], 'text' => $text, 'details' => implode(' · ', array_filter($details))];
            }
        };
        $count('enquiries', t('New enquiries'), 'admin.php?module=enquiries', self::waited($facts['oldest'] ?? null, $now), $mine('new'));
        $count('unanswered', t('Enquiries waiting for your answer'), 'admin.php?module=enquiries&status=unanswered', self::waited($facts['unanswered_oldest'] ?? null, $now), $mine('unanswered'));
        $authors = (int) ($facts['news_awaiting'] ?? 0);
        foreach ($facts['pending'] ?? [] as $p) {
            if ($p['kind'] === 'requests_done' && isset($facts['requests'])) {
                continue; // each one is a row above
            }
            $rows[] = ['state' => 'neutral', 'kind' => $p['kind'], 'count' => $p['count'], 'text' => t($p['label']),
                'details' => implode(' · ', array_filter([self::examples($p), $p['kind'] === 'news_drafts' && $authors > 0 ? t('from authors, awaiting publication: %d', $authors) : ''])),
                'url' => match (true) {
                    $p['kind'] === 'page_drafts' => 'admin.php?module=pages&status=draft', // the tab of the Pages list that holds exactly these pages
                    $p['kind'] === 'news_drafts' && $authors >= $p['count'] => 'admin.php?module=news&status=ke_vydani',
                    default => $p['url'],
                }];
        }
        $count('news_drafts', t('News drafts'), 'admin.php?module=news&status=koncepty');
        $count('assigned_other', t('Other enquiries assigned to you'), 'admin.php?module=enquiries&status=moje');
        $count('bookings', t('Booking requests waiting'), 'admin.php?module=bookings&status=pending&view=vse');
        $count('preorders', t('Pre-orders for today'), 'admin.php?module=preorders');
        $count('whistleblowing', t('New whistleblowing reports'), 'admin.php?module=whistleblowing');
        $count('my_work', t('Also in My work'), 'admin.php?module=my_work');
        array_push($rows, ...array_slice($requests, self::REQUESTS_FIRST, self::REQUESTS_NAMED - self::REQUESTS_FIRST));
        if (count($requests) > self::REQUESTS_NAMED) { // without a number when there may be more of them than were read
            $rows[] = ['state' => 'neutral', 'kind' => 'requests_more', 'url' => 'admin.php?module=requests', 'text' => t('More requests waiting for you')]
                + (count($requests) < Requests::WAITING_LIMIT ? ['count' => count($requests) - self::REQUESTS_NAMED] : []);
        }
        if ($rows !== [] || !empty($facts['security_update'])) {
            return ['rows' => $rows, 'calm' => [], 'recommendations' => 0];
        }

        return ['rows' => [], 'calm' => array_values(array_filter([
            t('Everything is all right.'),
            $backup !== null ? t('Last backup %s', self::date($backup)) : null,
            !empty($facts['up_to_date']) ? t('Kaleta %s is up to date', KALETA_VERSION) : null,
        ], is_string(...))),
            // the backup and the update speak for themselves: as rows above, or in the calm line
            'recommendations' => count(array_filter($health, fn (array $r): bool => $r['stav'] === 'varovani' && !in_array($r['nazev'], [t('Database backup'), t('Updates')], true)))];
    }

    /** "the oldest has waited 9 days", '' within the first WAITING_DAYS. */
    private static function waited(?string $oldest, int $now): string
    {
        $days = intdiv(max(0, $now - (strtotime((string) $oldest) ?: $now)), 86400);

        return $days >= self::WAITING_DAYS ? t('the oldest has waited %d days', $days) : '';
    }

    /** The examples of a kind of PendingReview by name – who made a draft and when is in its list (4.6.1). */
    private static function examples(array $p): string
    {
        return implode(' · ', $p['examples']) . ($p['examples'] !== [] && $p['count'] > count($p['examples']) && $p['kind'] !== 'draft_comments' ? ' …' : '');
    }

    private static function date(int $time): string
    {
        return format_date(date('Y-m-d H:i:s', $time));
    }
}
