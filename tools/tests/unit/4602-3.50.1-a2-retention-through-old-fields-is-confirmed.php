<?php

declare(strict_types=1);

/* ---------- 3.50.1 A2: a consequence of a shorter period is no setting of the proposal (4.0: the old field names of the sections' forms are gone) ---------- */
use Kaleta\Core\Retention as A602Retention;

$a602Stored = ['enquiries_months' => '12', 'job_applications_months' => '0', 'quotes_months' => '36', 'whistleblowing_retention_months' => '24', 'enquiries_expiry' => 'anonymise'];
$a602Before = fn (string $k): string => $a602Stored[$k] ?? '';
check('3.50.1 A2: changesWith – a consequence alone (bookings, pre-orders, an inheriting period not posted) is no setting of the proposal', [
    array_column(A602Retention::changesWith($a602Before, fn (string $k): string => $k === 'enquiries_months' ? '6' : $a602Before($k), ['enquiries_months' => '6']), 'consequence', 'key')],
    [['enquiries' => false, 'job_enquiries' => true, 'bookings' => true, 'preorders' => true]]);
