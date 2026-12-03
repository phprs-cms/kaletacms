<?php
/**
 * 3.61 (CORE-7): the after-response work of Webhook, Mail, Contacts, QuoteIntake and Notifications runs through one
 * Core\AfterResponse::run – in order, each job on its own: a failing job is logged and the next one runs, and nothing a job
 * prints reaches the answer that already went out (the development server appended such output to the reply).
 */

declare(strict_types=1);

use Kaleta\Core\AfterResponse;
use Kaleta\Core\ErrorLog;

$u5740Log = sys_get_temp_dir() . '/kaleta-u5740-' . getmypid() . '.log';
@unlink($u5740Log);
$u5740OldPath = ErrorLog::$path;
ErrorLog::$path = $u5740Log;

$u5740Ran = [];
$u5740Level = ob_get_level();
ob_start();
$u5740Failed = AfterResponse::run([
    'first' => function () use (&$u5740Ran): void {
        $u5740Ran[] = 'first';
        echo 'printed after the answer';
    },
    'broken' => function () use (&$u5740Ran): void {
        $u5740Ran[] = 'broken';
        throw new RuntimeException('the job failed');
    },
    'left a buffer open' => function () use (&$u5740Ran): void {
        $u5740Ran[] = 'buffer';
        ob_start();
        echo 'never flushed';
    },
    'last' => function () use (&$u5740Ran): int {
        $u5740Ran[] = 'last';

        return 1;
    },
]);
$u5740Printed = (string) ob_get_clean();
$u5740LevelAfter = ob_get_level();
$u5740Entries = is_file($u5740Log) ? (string) file_get_contents($u5740Log) : '';

check('3.61 CORE-7: AfterResponse::run runs every job in order, a failing one does not stop the rest, and returns the failed names',
    [$u5740Ran, $u5740Failed], [['first', 'broken', 'buffer', 'last'], ['broken']]);
check('3.61 CORE-7: nothing a job prints reaches the answer, and a buffer a job left open is closed',
    [$u5740Printed, $u5740LevelAfter === $u5740Level], ['', true]);
check('3.61 CORE-7: the failure is in the error log with the job name and the exception, one entry',
    [substr_count($u5740Entries, "\n"), str_contains($u5740Entries, 'after the response (broken): RuntimeException: the job failed')], [1, true]);
check('3.61 CORE-7: no jobs, no work', AfterResponse::run([]), []);

ErrorLog::$path = $u5740OldPath;
@unlink($u5740Log);
