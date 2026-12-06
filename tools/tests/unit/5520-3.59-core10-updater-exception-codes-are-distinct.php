<?php
/**
 * 3.59 (CORE-10): the exception codes of Core\Updater tell the caller what happened – Admin\Modules\Settings::updateFailure()
 * says "Nothing has changed on the site." unless the code is RESTORE_FAILED, Updater::state() marks a refused or stale source
 * by its code, the background job waits on BUSY. Until 3.58 SOURCE_REFUSED and RESTORE_FAILED were both 3912, so a package
 * address the site refused (before a file was written) was reported as a rollback that left files behind.
 */

declare(strict_types=1);

use Kaleta\Core\Updater;

// every int constant in the 39xx range is an exception code (STALE, WRONG_CHANNEL, SOURCE_REFUSED, RESTORE_FAILED, BUSY …)
$u5520Codes = array_filter((new ReflectionClass(Updater::class))->getConstants(), static fn (mixed $value): bool => is_int($value) && $value >= 3900 && $value <= 3999);
ksort($u5520Codes);
check('3.59 CORE-10: the exception codes of Core\Updater are known and every one is distinct', [
    array_keys($u5520Codes), count(array_unique($u5520Codes)) === count($u5520Codes), Updater::SOURCE_REFUSED,
], [['BUSY', 'NO_STABLE', 'RESTORE_FAILED', 'SOURCE_REFUSED', 'STALE', 'WRONG_CHANNEL'], true, 3914]);

// what the administrator reads: a refused source changed nothing, a rollback that left files behind says what to do
$u5520Failure = new ReflectionMethod(Kaleta\Admin\Modules\Settings::class, 'updateFailure');
$u5520Says = static fn (int $code): bool => str_contains(Kaleta\Core\Language::runWith('en', static fn (): string => (string) $u5520Failure->invoke(null, new RuntimeException('Something.', $code)), 'admin-'),
    'Nothing has changed on the site.');
check('3.59 CORE-10: a refused update source, a busy update and a plain failure say "Nothing has changed on the site."; a failed rollback does not', [
    $u5520Says(Updater::SOURCE_REFUSED), $u5520Says(Updater::BUSY), $u5520Says(0), $u5520Says(Updater::RESTORE_FAILED),
], [true, true, true, false]);
