<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * What needs a person on the dashboard (4.2), in one list: problems, then new and unanswered enquiries and the drafts that wait
 * (Core\PendingReview), then reminders. When nothing does, one calm line with what is known to be in order.
 *
 * Admin\Kernel::desktop gathers the facts, of() only orders and words them – no database, no settings. Addresses are
 * relative to the site.
 *
 * 4.2.2: a count stands after its words ("New enquiries: 1") – right for every number in every language.
 *
 * @phpstan-type Row array{state: 'error'|'warning'|'neutral', kind: string, text: string, url: string, count?: int, title?: string, details?: string, action?: string, action_label?: string}
 */
final class Attention
{
    /** A backup older than this many days is a reminder. */
    public const int BACKUP_DAYS = 8;

    /** New and unanswered enquiries say how long the oldest one has waited from this many days on. */
    public const int WAITING_DAYS = 2;

    /**
     * Facts (each one missing or null = not known, or not for this person):
     *  - restore_failed (bool): an earlier update left files of two versions behind (Updater::restoreFailed);
     *  - health (list of the rows of Health::checks): administrators only;
     *  - enquiries (int), oldest (?string): new enquiries and the date of the oldest;
     *  - unanswered (int), unanswered_oldest (?string): enquiries that were read but not answered (4.3.3);
     *  - pending (list of PendingReview::all);
     *  - not_found (int): addresses that keep ending with "page not found";
     *  - backup (int): when the last backup was made (Unix time, 0 = never);
     *  - update ({version, days}): a release that has waited long enough for a reminder;
     *  - security_update (bool): a security release waits – the message above the page says so, so nothing here is "all right";
     *  - up_to_date (bool): the update source says there is nothing newer;
     *  - instructions (string): who changed the instructions for Claude;
     *  - visits (int): visits in 14 days.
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
        if (($facts['enquiries'] ?? 0) > 0) {
            $rows[] = ['state' => 'neutral', 'kind' => 'enquiries', 'url' => 'admin.php?module=enquiries', 'count' => (int) $facts['enquiries'],
                'text' => t('New enquiries'), 'details' => self::waited($facts['oldest'] ?? null, $now)];
        }
        if (($facts['unanswered'] ?? 0) > 0) {
            $rows[] = ['state' => 'neutral', 'kind' => 'unanswered', 'url' => 'admin.php?module=enquiries&status=unanswered', 'count' => (int) $facts['unanswered'],
                'text' => t('Enquiries waiting for your answer'), 'details' => self::waited($facts['unanswered_oldest'] ?? null, $now)];
        }
        foreach ($facts['pending'] ?? [] as $p) {
            $rows[] = ['state' => 'neutral', 'kind' => $p['kind'], 'count' => $p['count'], 'text' => t($p['label']), 'details' => self::examples($p),
                // the tab of the Pages list that holds exactly these pages
                'url' => $p['kind'] === 'page_drafts' ? 'admin.php?module=pages&status=draft' : $p['url']];
        }
        if (($facts['not_found'] ?? 0) > 0) {
            $rows[] = ['state' => 'warning', 'kind' => 'not_found', 'url' => 'admin.php?module=redirects#nenalezeno', 'count' => (int) $facts['not_found'],
                'text' => t('Addresses that ended with “page not found” this week'),
                'title' => t('Addresses on your site that repeatedly ended with “page not found” this week: %d. Visitors came from an old link or a typo – send each one to the right page with a redirect, or ignore it.', (int) $facts['not_found']),
                'action' => 'admin.php?module=redirects&action=ignore_all', 'action_label' => t('Ignore all')];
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
        if ($rows !== [] || !empty($facts['security_update'])) {
            return ['rows' => $rows, 'calm' => [], 'recommendations' => 0];
        }

        return ['rows' => [], 'calm' => array_values(array_filter([
            t('Everything is all right.'),
            $backup !== null ? t('Last backup %s', self::date($backup)) : null,
            !empty($facts['up_to_date']) ? t('Kaleta %s is up to date', KALETA_VERSION) : null,
            ($facts['visits'] ?? 0) > 0 ? t('visits in 14 days: %s', format_count((int) $facts['visits'])) : null,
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

    /** The examples of a kind of PendingReview – "Home (Draft by Jana, 21:05) · Contact …" (3.24, N-U6). */
    private static function examples(array $p): string
    {
        $examples = isset($p['drafted_by'])
            ? array_map(fn (array $d): string => $d['by'] !== null ? $d['title'] . ' (' . DraftAttribution::label(['by' => $d['by'], 'at' => (string) $d['at']]) . ')' : $d['title'], $p['drafted_by'])
            : $p['examples'];

        return implode(' · ', $examples) . ($examples !== [] && $p['count'] > count($p['examples']) && $p['kind'] !== 'draft_comments' ? ' …' : '');
    }

    private static function date(int $time): string
    {
        return format_date(date('Y-m-d H:i:s', $time));
    }
}
