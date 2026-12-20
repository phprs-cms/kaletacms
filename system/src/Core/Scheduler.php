<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Background jobs (2.8): one list of what the site does by itself, when each job runs, and what happened last time.
 *
 * Two triggers run the same list:
 *  - cron calling /tasks or the older /ulohy (every 5 minutes, the reliable way): every due job, with a larger time budget;
 *  - a visit to the site (Notifications::runInBackground, at most once a minute, after the page is sent): only jobs marked
 *    "any", with a small budget (4.0.4: smaller, and without leftToCron(), where the visitor waits for them), so a site without cron still publishes on time and sends its mail.
 * While a rollback's maintenance mark holds the site (Updater::restoreFailed), neither runs: the cron address runs only the
 * jobs update_check and alerts, under this lock (4.0.12, Core\MaintenanceReport).
 * A job is due when INTERVAL seconds passed since it last ran. Its result goes to ka_jobs (last run, last success, the
 * error, failures in a row); after FAILURES_TO_ALERT failures in a row the event task.failed is recorded (Core\Events),
 * and task.recovered when it works again. One run at a time: a database lock, so cron and a visit never run jobs twice.
 */
final class Scheduler
{
    /**
     * name => [interval in seconds, 'any' (also on visits) | 'cron' (only from cron), label]. Interval 0 = on every trigger:
     * the queues decide themselves what is due, and backups, links and the clean-up keep their own pace.
     */
    public const array JOBS = [
        // first, and the others wait while it runs: they would write the new clock into rows not converted yet (3.12); when it
        // fails, they run anyway and System status warns (3.12.1)
        'time_zone' => [0, 'any', 'Saved dates converted to a new time zone'],
        'notifications' => [0, 'any', 'Scheduled publishing and announcements'],
        // 3.27 (Core\Tasks): before the mail, so a reminder e-mail queued now goes out in the same run
        'tasks' => [300, 'any', 'Task and interview reminders'], // 4.0.8: Core\Interviews::remind too
        'mail' => [0, 'any', 'Sending e-mail'],
        'webhooks' => [0, 'any', 'Webhook deliveries'],
        // 3.52 (B1): no longer on every search of the site; 3.53 (A3, Core\SearchIndex): pages, items and news, after the mail
        // and the webhooks (they share the budget of a visit) with what is left of it
        'search_index' => [0, 'any', 'Search index filled in'],
        'newsletter_sync' => [0, 'any', 'Subscribers to the mailing service'],
        'newsletter_mailing' => [0, 'cron', 'Sending newsletters'],
        'media_sync' => [0, 'any', 'Off-site copy of the media'],
        'backup' => [0, 'cron', 'Automatic backups'],
        'links' => [0, 'any', 'Checking links'],
        'redirects' => [86400, 'any', 'Redirects for addresses visitors could not find'],
        'redirect_sources' => [0, 'any', 'Old addresses of redirects prepared for Kaleta 4.0'],
        // 3.16: the previous month's report is archived once the month has turned – before the clean-up deletes the oldest
        // firewall log of that month, and before the e-mail, which is written from it
        'report_archive' => [3600, 'any', 'Monthly report archive: the previous month stored, 24 months kept'],
        'cleanup' => [0, 'any', 'Deleting old personal data and events'],
        'trash' => [86400, 'any', 'Trash: news, pages and collection items deleted more than 30 days ago removed'], // T1 (Q5): no longer on admin requests or the Pages list
        'update_check' => [300, 'any', 'Updates cut off by the server'], // 4.0.4 (Core\InterruptedUpdate): before the alerts, so the e-mail goes out in the same run
        'alerts' => [300, 'any', 'Alert e-mails'],
        'domain_watch' => [86400, 'any', 'Domain, certificate and mail records'],
        'security' => [86400, 'any', 'Suspending unused accounts and connections'],
        'validity' => [3600, 'any', 'Content that expires or asks for review'],
        // 3.50.1: after the validity job hid what expired – a published job application form that can no longer be reached rings the bell of Applications
        'application_forms' => [3600, 'any', 'Job application forms that can no longer be reached on the site'],
        'events' => [3600, 'any', 'Repeating events move to their next date'],
        'triage' => [300, 'any', 'Sorting new enquiries with the writing assistant'],
        'contacts' => [300, 'any', 'Customers: enquiries, bookings and subscriptions linked to their contact'], // 3.28 (Core\Contacts::backfill)
        'connectors' => [0, 'any', 'Deliveries to connected services'],
        'agent_journal' => [86400, 'any', 'Undo journal of Claude sessions: older than 30 days removed'],
        'search_data' => [86400, 'any', 'Search Console and Bing data'],
        'gbp' => [86400, 'any', 'Google Business Profile: hours out, reviews in'],
        'notices' => [3600, 'any', 'Official notice board: postings and takedowns'],
        'updates' => [0, 'any', 'Updates'],
        'heartbeat' => [3600, 'any', 'Report to the fleet console'],
        'fleet_uptime' => [300, 'any', 'Fleet console: are the sites up'],
        // 3.17: what the console remembers and tells (Fleet\History, AlertRules, Digest, Report) – after the uptime check
        'fleet_history' => [3600, 'any', 'Fleet console: the day of each site recorded, 400 days kept'],
        'fleet_alerts' => [300, 'any', 'Fleet console: alert e-mails by the rules'],
        'fleet_digest' => [3600, 'any', 'Fleet console: the weekly digest on Monday'],
        'fleet_reports' => [3600, 'any', 'Fleet console: the monthly report per customer'],
        'fleet_expiry' => [3600, 'any', 'Fleet console: reminders of certificates and domains that end soon'], // 3.30 (Fleet\Calendar)
        'monthly_report' => [3600, 'any', 'Monthly report by e-mail'],
        'cookie_scan' => [86400, 'cron', 'What cookies the site sets'],
        'server_rules' => [86400, 'cron', 'Whether the server keeps storage/ and system/ from visitors'], // 3.41 (N120, Core\ServerRules)
        'whistleblowing' => [86400, 'any', 'Whistleblowing: due deadlines and the retention of closed cases'],
        'agent_runs' => [3600, 'any', 'Scheduled Claude runs: noticing runs nobody picked up'],
        'booking_reminders' => [3600, 'any', 'Online booking: reminders and closing requests without an answer'],
        'preorders' => [3600, 'any', 'Pre-orders: not collected after their slot, the list of the day for the kitchen'], // 4.1.0
        'quotes' => [3600, 'any', 'Quotes: expired after their validity, the customer\'s links ended, reminders'], // 3.38 (Core\QuoteDelivery::run)
        'media_staging' => [3600, 'any', 'Files waiting for approval: public with the content that uses them, deleted after 30 days'],
        'inbox' => [3600, 'any', 'Notifications: the daily e-mail summary at 8:00, kept 90 days'], // 3.26 (Core\Inbox)
    ];

    public const int FAILURES_TO_ALERT = 3;

    /** 4.1.6: what a job returns when its work failed last time and is not due yet – its recorded failure stays (runOne). */
    private const string SKIPPED = 'failed last time, not due yet';

    /** The end of the running run's budget (microtime), null outside run(). */
    private static ?float $end = null;

    /** Seconds left of the running run's budget (3.53, A3: the search index takes what is left); outside a run no limit. */
    public static function remaining(): float
    {
        return self::$end === null ? PHP_FLOAT_MAX : max(0.0, self::$end - microtime(true));
    }

    /**
     * One run at a time; a time zone conversion started from Settings holds it too (Admin\Modules\Settings::actionTimeZone).
     * 3.36 (T4): per site (Db::lockName – the database and the prefix) – one name for every site on a MySQL server made a
     * visit of one site skip its jobs while another site's ran (and the parallel test suites skip each other's).
     */
    public static function lockName(Db $db): string
    {
        return $db->lockName('scheduler');
    }

    /**
     * Every job with its implementation: it gets the app and the trigger (cron | visit) and returns a short result.
     *
     * @return array<string, array{0: int, 1: string, 2: string, 3: callable(App, string): string}>
     */
    public static function jobs(): array
    {
        $jobs = [
            'time_zone' => function (App $app, string $source): string {
                $state = TimeZoneConversion::run($app->db(), $source === 'cron' ? 20.0 : 3.0);
                if ($state !== null && $state['finished_now']) {
                    TimeZoneConversion::logFinished($app, $state);
                }

                return ($state === null ? 'not needed' : ($state['done'] ? 'done' : 'converted ' . $state['tables_done'] . ' of ' . $state['tables'] . ' tables'))
                    . ($state !== null && $state['failed'] !== [] ? ', not converted: ' . implode(', ', $state['failed']) : '');
            },
            'notifications' => function (App $app): string {
                Notifications::process($app);

                return 'ok';
            },
            'search_index' => function (App $app, string $source): string {
                // what is left of the run's budget: from cron at most 20 s, on a visit 1.5 s – 0.4 s where the host cannot
                // send the answer first (the visitor would wait)
                $cap = $source === 'cron' ? 20.0 : (Notifications::answersFirst() ? 1.5 : 0.4);

                return SearchIndex::run($app->db(), $app->settings(), min($cap, self::remaining()));
            },
            'tasks' => fn (App $app): string => Tasks::run($app) . ', interviews ' . Interviews::remind($app), // 3.27: due tasks notify their assignee once; 4.0.8: the day before an interview
            'mail' => function (App $app, string $source): string {
                $sent = Mail::processQueue($app->settings(), $source === 'cron' ? 30 : (Notifications::answersFirst() ? 10 : 2)); // 4.0.4: 2 where the visitor waits
                Testimonials::settle($app->db()); // 3.51 review: a request whose queued e-mail was given up is no longer e-mailed
                ReplyGivenUp::settle($app); // 4.0.4: whoever sent a reply or a quote the queue gave up on is told
                InterviewMail::settle($app); // 4.0.8: an interview e-mail that went out, or did not – the sender is told

                return 'sent ' . $sent;
            },
            'webhooks' => fn (App $app, string $source): string => 'delivered ' . Webhook::processQueue($app->settings(), $source === 'cron' ? 30 : 10),
            'newsletter_sync' => fn (App $app): string => 'synced ' . Newsletter::processQueue($app),
            'newsletter_mailing' => fn (App $app): string => 'sent ' . Mailing::processQueue($app),
            'media_sync' => function (App $app, string $source): string {
                RemoteBackup::syncMediaInBackground($app->settings(), $source === 'cron' ? 25 : 10);

                return 'ok';
            },
            'backup' => function (App $app): string {
                Backup::createAutomatic($app->db(), $app->settings());

                return 'ok';
            },
            'links' => function (App $app): string {
                Links::runInBackground($app);

                return 'ok';
            },
            'redirects' => fn (App $app): string => RedirectMatcher::run($app),
            'redirect_sources' => function (App $app, string $source): string {
                // 3.14 (data model §1.3): new and older redirects get their normal form; nothing to do once all have it
                $done = RedirectSources::fill($app->db(), $source === 'cron' ? 10.0 : 1.0);

                return $done['filled'] === 0 && !$done['left'] ? 'nothing to do' : 'normalised ' . $done['filled'] . ($done['left'] ? ', more left' : '');
            },
            'cleanup' => function (App $app, string $source): string {
                // 4.0.11: each step runs even when one before it fails (a failing retention no longer skips the rest); the job still fails
                $works = true;
                Notifications::runEach([
                    function () use ($app, $source, &$works): void {
                        $works = Notifications::purgePersonalData($app, $source === 'cron'); // from cron on every run, on visits once a day
                    },
                    fn () => Events::prune($app->db()),
                    fn () => Firewall::cleanUp($app->db()),
                    fn () => NotFound::prune($app->db()),
                    fn () => ImportLayout::prune($app->db()), // 3.33 review L4: a rebuilt page is never hashed again
                    fn () => InterruptedUpdate::cleanUp(), // 4.0.4: folders and packages a killed update left more than a day ago
                ]);

                return $works ? 'ok' : self::SKIPPED;
            },
            'trash' => function (App $app): string {
                $news = \Kaleta\Admin\Modules\News::emptyTrash($app->db());
                $pages = PageTrash::purgeExpired($app->db());
                \Kaleta\Admin\Modules\Collections::emptyTrash($app->db());
                Absences::prune($app->db()); // 3.42: ended absences after 30 days
                $threads = Comments::sweepContent($app->db()); // 3.26: the threads of pages, items and CRM records that are gone

                return 'news ' . $news . ', pages ' . $pages . ', threads ' . $threads;
            },
            'update_check' => fn (App $app): string => InterruptedUpdate::watch($app),
            'alerts' => fn (App $app): string => Alerts::run($app),
            'domain_watch' => function (App $app): string {
                $result = (new DomainWatch())->refresh($app);

                return !empty($result['local']) ? 'local address, skipped' : 'checked';
            },
            'security' => function (App $app): string {
                $done = SecurityHygiene::run($app);
                $clients = \Kaleta\Front\OAuth::purgeUnusedClients($app->db()); // registrations nobody approved within a day (3.3.4, N66)
                // 3.39 (N106): a secret written in plain text by older code or by hand is sealed with the key in config.php
                $sealed = Vault::sealStored($app->db(), $app->settings());

                return 'suspended ' . count($done['blocked']) . ', revoked ' . count($done['revoked']) . ', unused app registrations removed ' . $clients . ($sealed > 0 ? ', secrets encrypted ' . $sealed : '');
            },
            'validity' => fn (App $app): string => Validity::run($app),
            'application_forms' => fn (App $app): string => \Kaleta\Builder\ApplicationFormWatch::run($app),
            'events' => fn (App $app): string => Calendar::run($app),
            'triage' => fn (App $app): string => Triage::run($app),
            'contacts' => function (App $app, string $source): string {
                // 3.28: the rows from before 3.28 a few hundred per run, then anything an after-response link missed
                $done = Contacts::backfill($app, $source === 'cron' ? Contacts::BACKFILL_BATCH : 100);
                // 3.54 (A1): confirmed subscribers the cursor passed or a failed link left without a contact (customer audiences)
                $waiting = Contacts::linkWaitingSubscribers($app);

                return 'linked ' . $done['linked'] . ' of ' . $done['scanned'] . ($done['done'] ? '' : ', more left') . ($waiting > 0 ? ', ' . $waiting . ' waiting subscribers' : '');
            },
            'connectors' => fn (App $app): string => Connectors::processQueue($app),
            'agent_journal' => fn (App $app): string => AgentJournal::purge($app->db()),
            'search_data' => fn (App $app): string => SearchData::run($app),
            'gbp' => fn (App $app): string => GoogleBusiness::run($app),
            'notices' => fn (App $app): string => Notices::run($app),
            'updates' => fn (App $app): string => Updater::runInBackground($app), // keeps its own 12-hour pace
            'heartbeat' => fn (App $app): string => \Kaleta\Fleet\Link::send($app),
            'fleet_uptime' => fn (App $app): string => \Kaleta\Fleet\Console::checkUptime($app),
            'fleet_history' => fn (App $app): string => \Kaleta\Fleet\History::run($app),
            'fleet_alerts' => fn (App $app): string => \Kaleta\Fleet\AlertRules::run($app),
            'fleet_digest' => fn (App $app): string => \Kaleta\Fleet\Digest::runIfDue($app),
            'fleet_reports' => fn (App $app): string => \Kaleta\Fleet\Report::runIfDue($app),
            'fleet_expiry' => fn (App $app): string => \Kaleta\Fleet\Calendar::run($app),
            'report_archive' => fn (App $app): string => ReportArchive::runIfDue($app),
            'monthly_report' => fn (App $app): string => MonthlyReport::runIfDue($app),
            'cookie_scan' => function (App $app): string {
                $scan = Privacy::scan($app);

                return $scan['error'] !== '' ? $scan['error'] : 'pages ' . $scan['pages'] . ', cookies ' . count($scan['cookies']);
            },
            'server_rules' => function (App $app): string {
                $check = ServerRules::run($app->settings(), $app->request->origin() . $app->url(''));

                return $check['error'] !== '' ? $check['error'] : ($check['open'] === [] ? 'closed' : 'served to visitors: ' . implode(', ', $check['open']));
            },
            'whistleblowing' => fn (App $app): string => Whistleblowing::run($app),
            'agent_runs' => fn (App $app): string => 'missed ' . AgentSchedules::markMissed($app),
            'booking_reminders' => fn (App $app): string => Booking::remind($app),
            'preorders' => fn (App $app): string => Preorders::hourly($app),
            'quotes' => fn (App $app): string => QuoteDelivery::run($app), // 3.38: never an amount in the bell
            'media_staging' => fn (App $app): string => MediaStaging::cleanup($app->db()), // 3.15 (N10)
            'inbox' => fn (App $app): string => Inbox::run($app), // 3.26: the daily summary and the clean-up, once a day after 8:00
        ];
        $all = [];
        foreach (self::JOBS as $name => [$interval, $where, $label]) {
            $all[$name] = [$interval, $where, $label, $jobs[$name]];
        }

        return $all + \Kaleta\Extension\Registry::get()->jobs(); // jobs of add-ons (3.0), ext_<slug>_<name>
    }

    /**
     * Runs the due jobs within the time budget. Returns name => result for the jobs that ran.
     *
     * @param 'cron'|'visit' $source
     * @return array<string, string>
     */
    public static function run(App $app, string $source, float $budget): array
    {
        \Kaleta\Extension\Registry::boot($app);
        $db = $app->db();
        // a visit gives way at once; cron waits for a run started by a visit to finish, so its call is never skipped
        if ((int) $db->value('SELECT GET_LOCK(?, ?)', [self::lockName($db), $source === 'cron' ? 20 : 0]) !== 1) {
            return []; // another run is in progress
        }
        $end = self::$end = microtime(true) + $budget;
        $results = [];
        try {
            $state = [];
            foreach ($db->all('SELECT name, last_run, failures FROM {jobs}') as $r) {
                $state[(string) $r['name']] = $r;
            }
            foreach (self::jobs() as $name => [$interval, $where, , $job]) {
                if (microtime(true) > $end || Updater::installedNow()) {
                    break; // the rest stays due for the next run; N3261-1: after an update (the job "updates") with the new code
                }
                if (($source !== 'cron' && ($where === 'cron' || self::leftToCron($name, Notifications::answersFirst()))) || !self::applies($name, $app->settings())) {
                    continue;
                }
                $last = isset($state[$name]['last_run']) ? strtotime((string) $state[$name]['last_run']) : false;
                if (!self::isDue($last === false ? null : $last, $interval, time())) {
                    continue;
                }
                $results[$name] = self::runOne($app, $name, $job, $source, (int) ($state[$name]['failures'] ?? 0));
                if ($name === 'time_zone' && !str_starts_with($results[$name], 'error') && TimeZoneConversion::running($db) !== null) {
                    break; // saved dates are being converted: the other jobs wait for the next run – unless the conversion fails (3.12.1, N312-2)
                }
            }
        } finally {
            self::$end = null;
            $db->value('SELECT RELEASE_LOCK(?)', [self::lockName($db)]);
        }

        return $results;
    }

    /**
     * 4.0.4 (pure): a job of the visits that only cron runs where the server cannot answer first – the visitor would wait for
     * uploads to another server. System status and Settings → Backups say so when no cron runs (RemoteBackup::waitsForCron).
     */
    public static function leftToCron(string $name, bool $answersFirst): bool
    {
        return $name === 'media_sync' && !$answersFirst;
    }

    /** Jobs of a role the site may not have: the heartbeat only on a site paired with a console, the uptime checks only on a console (2.9). */
    public static function applies(string $name, Settings $s): bool
    {
        return match ($name) {
            'heartbeat' => \Kaleta\Fleet\Link::isPaired($s),
            'fleet_uptime', 'fleet_history', 'fleet_alerts', 'fleet_digest', 'fleet_reports', 'fleet_expiry' => Extensions::isEnabled($s, 'fleet'),
            default => true,
        };
    }

    /** Whether a job is due: never run, or its interval has passed (a little early is fine – cron is not exact). */
    public static function isDue(?int $lastRun, int $interval, int $now): bool
    {
        return $interval <= 0 || $lastRun === null || $now - $lastRun >= $interval - min(30, (int) ($interval / 10));
    }

    /** @param callable(App, string): string $job */
    private static function runOne(App $app, string $name, callable $job, string $source, int $failures): string
    {
        $db = $app->db();
        $start = microtime(true);
        $now = date('Y-m-d H:i:s');
        try {
            $result = mb_substr((string) $job($app, $source), 0, 120);
            if ($result === self::SKIPPED) {
                $db->run('UPDATE {jobs} SET last_run = ?, runs = runs + 1 WHERE name = ?', [$now, $name]);

                return $result;
            }
            $db->run('INSERT INTO {jobs} (name, last_run, last_ok, last_error, failures, runs, duration_ms) VALUES (?, ?, ?, \'\', 0, 1, ?)
                ON DUPLICATE KEY UPDATE last_run = VALUES(last_run), last_ok = VALUES(last_ok), last_error = \'\', failures = 0, runs = runs + 1, duration_ms = VALUES(duration_ms)',
                [$name, $now, $now, (int) ((microtime(true) - $start) * 1000)]);
            if ($failures >= self::FAILURES_TO_ALERT) {
                Events::record($db, 'task.recovered', 'info', t('The background job “%s” works again.', $name), ['job' => $name]);
            }

            return $result;
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 255);
            $db->run('INSERT INTO {jobs} (name, last_run, last_error, failures, runs, duration_ms) VALUES (?, ?, ?, 1, 1, ?)
                ON DUPLICATE KEY UPDATE last_run = VALUES(last_run), last_error = VALUES(last_error), failures = failures + 1, runs = runs + 1, duration_ms = VALUES(duration_ms)',
                [$name, $now, $error, (int) ((microtime(true) - $start) * 1000)]);
            if ($failures + 1 === self::FAILURES_TO_ALERT) {
                Events::record($db, 'task.failed', 'error', t('The background job “%s” failed %d times in a row: %s', $name, self::FAILURES_TO_ALERT, $error), ['job' => $name]);
            }

            return 'error: ' . $error;
        }
    }

    /** 3.32 review: System status warns when the daily clean-up (the retention of personal data) has not succeeded for this many days. */
    public const int CLEANUP_DAYS = 2;

    /**
     * The last success of the clean-up job when it is older than CLEANUP_DAYS (System status warns: on a host without cron
     * the retention must not stop silently), else null – also when it has not run yet (a new site) or never succeeded (the
     * failing job is reported by the "Background jobs" row). Pure.
     *
     * @param list<array{name: string, last_ok: ?string}> $jobs overview()
     */
    public static function cleanupStale(array $jobs, int $now): ?string
    {
        foreach ($jobs as $job) {
            if ($job['name'] === 'cleanup') {
                $ok = (string) ($job['last_ok'] ?? '');

                return $ok !== '' && (int) strtotime($ok) < $now - self::CLEANUP_DAYS * 86400 ? $ok : null;
            }
        }

        return null;
    }

    /**
     * The state of every job for System status and get_health.
     *
     * @return list<array{name: string, label: string, interval: int, where: string, last_run: ?string, last_ok: ?string, last_error: string, failures: int, runs: int}>
     */
    public static function overview(Db $db, ?Settings $s = null): array
    {
        $state = [];
        foreach ($db->all('SELECT * FROM {jobs}') as $r) {
            $state[(string) $r['name']] = $r;
        }
        $out = [];
        foreach (self::jobs() as $name => [$interval, $where, $label]) {
            if ($s !== null && !self::applies($name, $s)) {
                continue;
            }
            $r = $state[$name] ?? [];
            $out[] = ['name' => $name, 'label' => $label, 'interval' => $interval, 'where' => $where, 'last_run' => $r['last_run'] ?? null, 'last_ok' => $r['last_ok'] ?? null,
                'last_error' => (string) ($r['last_error'] ?? ''), 'failures' => (int) ($r['failures'] ?? 0), 'runs' => (int) ($r['runs'] ?? 0)];
        }

        return $out;
    }
}
