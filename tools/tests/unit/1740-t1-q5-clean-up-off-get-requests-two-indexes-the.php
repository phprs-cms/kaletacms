<?php

declare(strict_types=1);

/* ---------- T1 (Q5): clean-up off GET requests, two indexes, the customers' order ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$adminCs = require KALETA_SYSTEM . '/jazyky/admin-cs.php';
$adminDe = require KALETA_SYSTEM . '/jazyky/admin-de.php';
$a3312Es = require KALETA_SYSTEM . '/jazyky/admin-es.php';
$t5Enq = (string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Enquiries.php');
$t5List = substr($t5Enq, (int) strpos($t5Enq, 'protected function actionList('), 3000);
$t5Kernel = (string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Kernel.php');
$t5Schema = (string) file_get_contents(KALETA_SYSTEM . '/sql/schema.sql');
$t5Pages = (string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Pages.php');
check('[source-pin] T1 Q5: the Enquiries list, the Pages list and the admin kernel delete nothing on a GET; the daily jobs do it (trash and threads once a day, retention in the clean-up)', [
    str_contains($t5List, 'deleteExpired('), str_contains($t5List, 'purgeApplications('), str_contains($t5Kernel, 'emptyTrash(') || str_contains(substr($t5Pages, (int) strpos($t5Pages, 'protected function actionList('), 2000), 'sweepContent('),
    Kaleta\Core\Scheduler::JOBS['trash'][0], Kaleta\Core\Scheduler::JOBS['trash'][1], isset(Kaleta\Core\Scheduler::jobs()['trash']),
    isset($adminCs[Kaleta\Core\Scheduler::JOBS['trash'][2]], $adminDe[Kaleta\Core\Scheduler::JOBS['trash'][2]], $a3312Es[Kaleta\Core\Scheduler::JOBS['trash'][2]]),
    isset(Kaleta\Core\Notifications::cleanups(new Kaleta\Core\App([]))['enquiries'])], // 3.48 B: the clean-up's steps by name (Enquiries::deleteExpired is 'enquiries')
    [false, false, false, 86400, 'any', true, true, true]);
check('[source-pin] T1 Q5: the schema has ix_poptavky_datum and ix_notifications_target (migration 0118, part of the 4.0 baseline); the customers sort by activity without a filesort term', [
    str_contains($t5Schema, 'KEY ix_poptavky_datum (datum)'), str_contains($t5Schema, 'KEY ix_notifications_target (target)'), Kaleta\Core\Contacts::SORTS['activity']],
    [true, true, 'c.last_activity_at DESC, c.id DESC']);

