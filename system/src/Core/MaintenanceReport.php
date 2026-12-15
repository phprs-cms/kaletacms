<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 4.0.12: a rollback that keeps the site in maintenance for good (the mark of Updater::restoreFailed – a rollback the host
 * killed, or one that left files behind) is still reported. App::boot answers every request but admin.php with the
 * maintenance page before config, database or routing, so the cron address never reached the background jobs and nobody heard.
 *
 * While that mark holds, the cron address (/ulohy or /tasks with the right tasks_token) runs exactly two things, at most once
 * per EVERY seconds: InterruptedUpdate::watch() (records update.interrupted once, or – when every file is verifiably the
 * installed release's – finishes and opens the site) and Alerts::run() (the alert e-mail, only when alert e-mails are on).
 * The e-mail gets one attempt: when the mail server refuses it, it waits in the mail queue (ka_posta), whose job does not run
 * here, until the site opens or an administrator's request runs the background jobs – the dashboard says it first meanwhile.
 * No other job, no migrations, no add-ons (the registry is never booted, so Events::record dispatches to none), no mail queue.
 * A visit never triggers it. The site may hold files of two releases here, so only methods whose signatures are stable since
 * 4.0.4 are called, App::boot guards with class_exists and catches every \Throwable.
 */
final class MaintenanceReport
{
    /**
     * When the last report ran (its time). Not "aktualizace-*" (the clean-up's names). InterruptedUpdate::remove() deletes
     * the same path by its own literal: an update may be cut off before this file is written, so a class must not need it.
     */
    public const string STAMP = KALETA_ROOT . '/storage/cache/udrzba-hlaseni';

    public const int EVERY = 300;

    /** Pure: the cron address with a token (the token itself is checked against tasks_token later). */
    public static function isCronCall(string $path, mixed $token): bool
    {
        return is_string($token) && trim($token) !== '' && preg_match('#^/(ulohy|tasks)(\.html|/)?$#D', $path) === 1;
    }

    /** Pure: a report is due – "a little early is fine", as Scheduler::isDue; a stamp in the future (a clock moved back) too. */
    public static function due(?int $stamp, int $now): bool
    {
        return $stamp === null || $now - $stamp >= self::EVERY - 30 || $stamp > $now;
    }

    /**
     * The plain-text answer for the cron address while the site is held in maintenance by a rollback's mark, or null – any
     * other request, a wrong token, an update or a restore running, a report run less than EVERY seconds ago, an error –
     * when the caller answers with the maintenance page as always. Called only by App::boot.
     */
    public static function forRequest(string $configFile): ?string
    {
        $request = Request::fromGlobals();
        if (!self::isCronCall($request->path(), $_GET['token'] ?? null)) {
            return null;
        }
        clearstatcache();
        if (Updater::installRunning() || is_file(RestoreLedger::STATE_FILE) || !self::due(is_file(self::STAMP) ? (int) filemtime(self::STAMP) : null, time())) {
            return null;
        }
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        @set_time_limit(90); // as the cron address of a running site: every core file is hashed, then the mail server waits
        set_error_handler(App::handleError(...));
        try {
            $app = new App(require $configFile, $request);
            $token = $app->settings()->get('tasks_token');
            if ($token === '' || !hash_equals($token, $request->get('token'))) {
                return null; // the stamp stays as it was: a wrong token does not hold back the right one
            }
            @touch(self::STAMP);
            $result = self::run($app);

            return 'MAINTENANCE ' . date('c') . ' ' . $result . "\n";
        } catch (\Throwable $e) {
            ErrorLog::write(ErrorLog::exception($e));

            return null;
        } finally {
            restore_error_handler();
        }
    }

    /** The two reporting jobs under the scheduler's lock (a cron call and an administrator's request never run them twice). */
    public static function run(App $app): string
    {
        $app->applyTimezone();
        $db = $app->db();
        $lock = Scheduler::lockName($db);
        if ((int) $db->value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return 'the background jobs are running';
        }
        try {
            // nothing is written to tasks_last_run, notification_check or ka_jobs: the background jobs did not run
            return 'update_check: ' . InterruptedUpdate::watch($app) . ', alerts: ' . Alerts::run($app);
        } finally {
            $db->run('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
