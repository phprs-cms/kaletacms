<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 3.61 (CORE-7): the one way Kaleta works after the answer went out. admin.php and index.php call the after-response entry
 * points (Webhook, Mail, Contacts, QuoteIntake/Quotes ::afterResponse, Notifications::afterAdminResponse and
 * ::runInBackground); each checks whether it has anything to do and hands its work here as named jobs.
 *
 * run() sends the answer first where the server can (FastCGI, LiteSpeed – once per request), keeps the request running when
 * the visitor leaves, and runs the jobs in order, each on its own: a Throwable is written to the error log and the next job
 * runs, and whatever a job prints (a warning shown by display_errors on the development server) is dropped – the answer is
 * already out and must never get it appended.
 *
 * The entry points stay as they are until 4.1: admin.php and index.php of an older release call them by name during an
 * update (unit 5522), so those files do not call this class directly.
 */
final class AfterResponse
{
    /** Whether this request already finished its answer (fastcgi/litespeed_finish_request). */
    private static bool $finished = false;

    /**
     * Runs the jobs after the answer, in the given order.
     *
     * @param array<string, \Closure(): mixed> $jobs name => job; the name appears in the error log entry of a failed job
     * @return list<string> the names of the jobs that failed (tests)
     */
    public static function run(array $jobs): array
    {
        if ($jobs === []) {
            return [];
        }
        self::finish();
        $failed = [];
        foreach ($jobs as $name => $job) {
            $level = ob_get_level();
            ob_start();
            try {
                $job();
            } catch (\Throwable $e) {
                $failed[] = (string) $name;
                try {
                    ErrorLog::write('after the response (' . $name . '): ' . ErrorLog::exception($e));
                } catch (\Throwable) {
                    // the log itself failed – nothing more to do after the answer
                }
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean(); // also a buffer the job left open
                }
            }
        }

        return $failed;
    }

    /** Sends the answer now where the server can and keeps the request running when the visitor leaves. */
    public static function finish(): void
    {
        if (!self::$finished) {
            self::$finished = true;
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request(); // 3.24: LiteSpeed hosting sends the answer first too
            }
        }
        ignore_user_abort(true);
    }
}
