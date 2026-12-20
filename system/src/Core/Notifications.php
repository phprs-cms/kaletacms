<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Notifications about a published news item: webhook and IndexNow. Called right after publishing in the admin and also after
 * visits to the site (at most once per minute) - thanks to that, news items scheduled for the future and news items published
 * through Claude (MCP) are announced as soon as their time comes. In the background the mail queue is also sent and links are checked.
 */
final class Notifications
{
    /** After the page is sent to the visitor (index.php). */
    public static function runInBackground(App $app): void
    {
        $s = $app->settings();
        if (RestoreLedger::$busy) {
            return; // 3.46 review M2: nothing is sent while another request restores the database
        }
        if (time() - $s->int('notification_check') < 60 || Updater::installedNow()) {
            return; // N3261-1: never right after an update in the same process – the next request runs them with the new code
        }
        $s->set('notification_check', (string) time());
        // 2.8: the same job list as cron, only the jobs that may run on a visit. Background work must not break the site; the
        // next attempt happens on the next visit – a failing job is recorded by Scheduler::runOne, AfterResponse logs what
        // fails around the jobs (the lock, the job table; 3.36, T3)
        AfterResponse::run(['scheduler' => fn () => Scheduler::run($app, 'visit', self::visitBudget(self::answersFirst()))]);
    }

    /**
     * 3.24 (T11): admin.php runs the same light jobs after its answer, so reminders, scheduled publishing and mail retries
     * keep their time on a site without cron where only the staff are active. The same once-a-minute pace and scheduler
     * lock as a visit (runInBackground); only where the answer is out before the jobs start (FastCGI, LiteSpeed, the
     * development server) – on a host that cannot finish the answer early a person would wait, so the visits and cron do
     * it there as before. The jobs write in the site's language, as on a visit, not in this person's admin language.
     */
    public static function afterAdminResponse(App $app): void
    {
        if (!self::answersFirst() || time() - $app->settings()->int('notification_check') < 60) {
            return;
        }
        AfterResponse::run(['admin background jobs' => function () use ($app): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close(); // the person's next click must not wait for the session these jobs would hold
            }
            // N324-2: the jobs are Kaleta's own changes, as on a visit – never logged as this person's (the change log, the
            // notice board's audit trail, automatic blocks and redirects)
            $app->auth()->forgetForBackground();
            Language::runWith(Language::defaults($app->settings()), fn () => self::runInBackground($app));
        }]);
    }

    /** Can this server send the answer before the background jobs run (no extra wait for the person)? */
    public static function answersFirst(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request') || PHP_SAPI === 'cli-server';
    }

    /** 4.0.4 (pure): seconds for the jobs of one visit – little where the visitor waits for them. */
    public static function visitBudget(bool $answersFirst): float
    {
        return $answersFirst ? 8.0 : 2.0;
    }

    /** 4.0.4 (pure): this server cannot answer before the background jobs and cron ($cronLast = its last call) has been silent for more than $silent seconds, so visitors wait and some work is not done. */
    public static function cronNeeded(bool $answersFirst, int $cronLast, int $now, int $silent = Mailing::CRON_MINUTES * 60): bool
    {
        return !$answersFirst && $now - $cronLast > $silent;
    }

    /**
     * Once a day: enquiries past the configured retention period and unconfirmed subscription sign-ups older than 30 days
     * (GDPR – without consent the address is not kept). Runs regardless of whether the extension is enabled: data from the
     * time when it was enabled is deleted too.
     *
     * 4.1.6: a clean-up that failed is marked so ("<time> failed") and runs again in an hour, not in a day.
     *
     * @return bool false when it was not its time yet and the last clean-up failed – the caller must not report it as working
     */
    public static function purgePersonalData(App $app, bool $immediately = false): bool
    {
        $s = $app->settings();
        if (!$immediately && time() - $s->int('data_cleanup') < 86400) {
            return !str_ends_with($s->get('data_cleanup'), ' failed');
        }
        $s->set('data_cleanup', (string) time()); // before the work: a run the server kills is not repeated by every visit
        try {
            self::runEach(self::cleanups($app));
        } catch (\Throwable $e) {
            $s->set('data_cleanup', (time() - 86400 + 3600) . ' failed');
            throw $e;
        }

        return true;
    }

    /**
     * 3.48 B: the steps of the daily personal-data clean-up by name – a period of Core\Retention (PERIODS or FIXED) or a
     * sweep that is no period (Retention::SWEEPS); unit 4330 holds every name to one of them. Each step reads its number
     * from the registry.
     *
     * @return array<string, \Closure(): mixed>
     */
    public static function cleanups(App $app): array
    {
        // each step opens the settings and the database itself – listing the steps touches neither (unit 4330)
        return [
            'job_enquiries' => fn () => Jobs::purgeApplications($app), // applications to job openings first: they usually have a shorter retention (2.11)
            'applications' => fn () => ApplicationRetention::purge($app), // 3.34: the applications apart from enquiries – after the decision or without activity, with their sealed CVs
            'talent_pool' => fn () => TalentPool::sendRenewals($app), // 3.40: before the consent for future openings lapses, the applicant may keep or delete the application
            'enquiries' => function () use ($app): void {
                \Kaleta\Admin\Modules\Enquiries::deleteExpired($app->db(), $app->settings());
            },
            'bookings' => fn () => Booking::purge($app), // bookings follow the same retention (3.0)
            'preorders' => fn () => Preorders::isOn($app->settings()) || $app->db()->value('SELECT 1 FROM {preorders} LIMIT 1') !== null ? Preorders::purge($app) : 0, // 4.1.0
            'quotes' => fn () => QuoteDelivery::purge($app), // 3.38 (A-11): quotes after quotes_months the way of old enquiries, drafts after 6 months
            'customers' => fn () => Contacts::purge($app), // 3.28: customers with no activity for contacts_months are anonymised
            'customer_imports' => function (): void {
                \Kaleta\Admin\Modules\Contacts::sweepImports(); // N328-5: an uploaded customers CSV nobody confirmed (personal data) goes after a day, not only when Import is opened again
            },
            'consents' => function () use ($app): void {
                if (($months = Retention::effective($app->settings(), 'consents')) > 0) {
                    // records of cookie consents should not be kept forever
                    $app->db()->run('DELETE FROM {souhlasy} WHERE cas < ?', [Clock::monthsAgo($months)]);
                }
            },
            'unconfirmed_signups' => fn () => $app->db()->run('DELETE FROM {odberatele} WHERE stav = 0 AND datum < ?', [Clock::at('-' . Retention::UNCONFIRMED_SIGNUP_DAYS . ' days')]),
            'search_queries' => fn () => SiteSearch::prune($app->db()), // 3.52 review: the searched terms of the Statistics after 400 days, every day
            'queues' => fn () => PersonalData::sweepQueues($app->db()), // 3.46 (N161): delivered and given-up webhook and connector bodies, every day – not only by chance
            'local_backups' => function (): void {
                if (!Backup::refusedInDemo()) {
                    Backup::prune(); // 3.46 (N157): no local backup older than Backup::KEEP_DAYS, also on a site that makes none
                }
            },
            'imports' => function (): void {
                // the states of imports and migration reports, the rows of item imports (3.7, N37-25) – never an uploaded export
                try {
                    WpFile::purgeOld(WpFile::folder(), time());
                } catch (\RuntimeException) {
                    // no storage/import folder and none can be made: nothing to clean
                }
            },
            // 3.46 (N165): internal file versions still without their own key, and leftovers of an interrupted run – last (review
            // H1): the retention deletions above never wait for it (the whistleblowing attachments: Whistleblowing::run)
            'sealing' => function () use ($app): void {
                InternalFiles::sealPending($app->settings(), microtime(true) + 10.0);
                SealedFiles::sweepLeftovers(InternalFiles::FOLDER);
            },
        ];
    }

    /**
     * 3.36 review L1: runs every step of a clean-up even when an earlier one fails – a database error in one retention
     * (applications, customers …) must not keep the others (enquiries, bookings, consents, sign-ups) from running. Each
     * failure is logged; the first is thrown on at the end, so the job is still recorded as failed and System status warns.
     *
     * @param array<array-key, callable(): mixed> $steps
     */
    public static function runEach(array $steps): void
    {
        $first = null;
        foreach ($steps as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                ErrorLog::write(ErrorLog::exception($e));
                $first ??= $e;
            }
        }
        if ($first !== null) {
            throw $first;
        }
    }

    /** Announces all published and not yet announced news items (at most 2 days old, so that the archive is not sent out after an outage). */
    public static function process(App $app): void
    {
        $db = $app->db();
        // scheduled pages: a hidden page publishes itself at the given time
        // scheduled collection items (1.9) likewise
        $now = Clock::now();
        $due = array_map(intval(...), array_column($db->all('SELECT idp FROM {kolekce_polozky} WHERE zverejnit_od IS NOT NULL AND zverejnit_od <= ? AND smazano IS NULL', [$now]), 'idp'));
        $items = $db->run('UPDATE {kolekce_polozky} SET zobrazit = 1, zverejnit_od = NULL WHERE zverejnit_od IS NOT NULL AND zverejnit_od <= ? AND smazano IS NULL', [$now])->rowCount();
        \Kaleta\Builder\CollectionCategories::showForItems($db, $due); // 3.12: their hidden categories too (logged as Kaleta's own change)
        if ($db->run('UPDATE {stranky} SET zobrazit = 1, zverejnit_od = NULL WHERE zverejnit_od IS NOT NULL AND zverejnit_od <= ? AND smazano IS NULL', [$now])->rowCount() + $items > 0) {
            \Kaleta\Core\PageCache::clear();
            MediaStaging::promotePublished($db); // 3.15: the files waiting for approval they use go public with them
        }
        $newsItems = $db->all('SELECT idc, seo_link, jazyk, noindex FROM {novinky} WHERE visible = 1 AND datum <= ? AND oznameno IS NULL ORDER BY datum LIMIT 5', [$now]);
        foreach ($newsItems as $c) {
            // mark first: if the notification fails, it must not repeat forever
            if ($db->run('UPDATE {novinky} SET oznameno = ? WHERE idc = ? AND oznameno IS NULL', [Clock::now(), $c['idc']])->rowCount() === 0) {
                continue;
            }
            \Kaleta\Core\PageCache::clear(); // a scheduled news item has just gone out - the cached listing does not know it yet
            try {
                SocialDrafts::prepare($app, (int) $c['idc']); // post drafts for the chosen networks (2.13) – a person posts them
            } catch (\Throwable $e) {
                // 4.0.11: logged; the drafts are made again when the news item is opened, the announcement below still goes out
                ErrorLog::write(ErrorLog::exception($e));
            }
            if ($c['noindex'] || (int) $db->value('SELECT datum < ? FROM {novinky} WHERE idc = ?', [Clock::at('-2 days'), $c['idc']]) === 1) {
                continue;
            }
            Webhook::articlePublished($app, (int) $c['idc']);
            GoogleBusiness::newsPublished($app, (int) $c['idc']); // a post on the Business Profile when the administrator opted in (2.13)
            (new \Kaleta\Front\Seo($app))->indexNow($app->newsItemUrl($c['seo_link'], $c['jazyk']));
        }
    }
}
