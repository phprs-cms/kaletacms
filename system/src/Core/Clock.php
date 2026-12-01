<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * The site's clock (3.10, docs/design/4.0-data-model.md §6 step 1): one place for "now" and for converting moments to and
 * from DATETIME columns.
 *
 * In 3.x the database holds the site's wall time (the time_zone setting, App::applyTimezone), so every method returns what
 * date('Y-m-d H:i:s') did – nothing changes yet. New code writes through Clock and passes Clock::now() as a parameter
 * instead of NOW() in SQL; when a later release stores instants in UTC, the change is made here and in the converted tables,
 * not in every caller. Civil times (a booking at 10:00, opening hours, the days of statistics) stay local and do not need it.
 */
final class Clock
{
    /** The form of a DATETIME column. */
    public const string FORMAT = 'Y-m-d H:i:s';

    /** A fixed "now" (a Unix time) set by freeze() – only on a test copy (Core\TestSeams); null = the real clock. */
    private static ?int $frozen = null;

    /**
     * 3.36 (T4, Q4): fixes "now" of every method here at a moment on the site's clock ('2026-03-29 01:30:00'), so a test can
     * stand just before a change of summer time or a month's end; null lets the clock run again. Only on a test copy
     * (KALETA_TEST_SEAMS) – a real site refuses (LogicException).
     */
    public static function freeze(?string $moment): void
    {
        if ($moment !== null && !TestSeams::enabled()) {
            throw new \LogicException('Clock::freeze() is for the automated tests only (KALETA_TEST_SEAMS).');
        }
        self::$frozen = $moment === null ? null : (new \DateTimeImmutable($moment, self::zone()))->getTimestamp();
    }

    /** Now as a Unix time: time(), or the moment freeze() fixed. */
    public static function time(): int
    {
        return self::$frozen ?? time();
    }

    /** Now on the site's clock, in the form of a DATETIME column. */
    public static function now(): string
    {
        return date(self::FORMAT, self::time());
    }

    /** Today on the site's clock (a DATE column). */
    public static function today(): string
    {
        return date('Y-m-d', self::time());
    }

    /** Now in UTC, in the form of a DATETIME column – for what leaves the site (APIs, signatures) and for checks. */
    public static function nowUtc(): string
    {
        return gmdate(self::FORMAT, self::time());
    }

    /** A moment relative to now on the site's clock ('-1 hour', '+30 days'), for comparisons that would use NOW() - INTERVAL. */
    public static function at(string $modifier): string
    {
        return self::toDb(self::$frozen === null ? new \DateTimeImmutable($modifier, self::zone()) : self::current()->modify($modifier));
    }

    /** Now as a date object in the site's zone (the fixed moment of freeze(), if any). */
    private static function current(): \DateTimeImmutable
    {
        return self::$frozen === null ? new \DateTimeImmutable('now', self::zone()) : (new \DateTimeImmutable('@' . self::$frozen))->setTimezone(self::zone());
    }

    /**
     * Now minus whole months on the site's clock, as NOW() - INTERVAL n MONTH counts them: a day the shorter month does not
     * have becomes its last day (31 March minus one month = 28 February, where PHP's '-1 month' would give 3 March).
     */
    public static function monthsAgo(int $months): string
    {
        $now = self::current();
        $month = $now->modify('first day of this month')->modify('-' . $months . ' months');

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min((int) $now->format('j'), (int) $month->format('t')))->format(self::FORMAT);
    }

    /** A day relative to today on the site's clock ('-14 days', '+30 days'), for comparisons that would use CURDATE() - INTERVAL. */
    public static function day(string $modifier): string
    {
        return (self::$frozen === null ? new \DateTimeImmutable('today ' . $modifier, self::zone()) : self::current()->modify('today ' . $modifier))->format('Y-m-d');
    }

    /** The site's time zone (PHP's default zone, which App::applyTimezone sets from the time_zone setting). */
    public static function zone(): \DateTimeZone
    {
        return new \DateTimeZone(date_default_timezone_get());
    }

    /** The site's UTC offset now ('+02:00'): what each database connection sets as its session time_zone (Db::pdo). */
    public static function offset(): string
    {
        return date('P', self::time());
    }

    /**
     * The columns a person's edit stamps on a page (3.20, C11): when, and who (ka_stranky.zmenil; 0 = no signed-in person,
     * e.g. a scheduled job – NULL). Used wherever a page changes by someone's action: the form, the text editor, bulk
     * actions, a publish from the builder or MCP, update_page. Builder drafts are not stamped – the sitemap reads zmeneno
     * as lastmod and a draft changes nothing on the site; the "unpublished changes" badge and tab show the draft.
     * Admin\Modules\Pages::edited before 3.50.1 (the forward went in 3.60).
     *
     * @return array{zmeneno: string, zmenil: int|null}
     */
    public static function edited(int $who): array
    {
        return ['zmeneno' => date('Y-m-d H:i:s'), 'zmenil' => $who > 0 ? $who : null];
    }

    /** A moment (a date object or a Unix time) in the form of a DATETIME column on the site's clock. */
    public static function toDb(\DateTimeInterface|int $moment): string
    {
        $moment = is_int($moment) ? (new \DateTimeImmutable('@' . $moment)) : \DateTimeImmutable::createFromInterface($moment);

        return $moment->setTimezone(self::zone())->format(self::FORMAT);
    }

    /** A DATETIME (or DATE) value read from the database as a moment in the site's zone; null for an empty, zero or invalid value. */
    public static function fromDb(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        $moment = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $value, self::zone())
            ?: \DateTimeImmutable::createFromFormat('!Y-m-d', $value, self::zone());

        return $moment !== false && \DateTimeImmutable::getLastErrors() === false ? $moment : null;
    }
}
