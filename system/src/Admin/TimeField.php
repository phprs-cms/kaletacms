<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Request;

/**
 * The one field for a time of day in the whole administration (4.7.0). The browser's own time picker follows the language
 * and region of the computer, so a Czech company could get AM and PM; this one is always 24-hour. It is a text field: the
 * time is typed (14:30, 14.30, 1430, 930, 9) or chosen from the list of quarter hours that image/admin.js opens
 * (input[data-time]). Without the script it stays a text field and the server reads the same forms (parse).
 *
 * A date with a time is a date field and this field side by side: the date keeps the name the form always had, the time
 * comes under a second name ("datum" + "datum_time", "data[k]" + "data_time[k]"). moment() joins them to the value the
 * single field used to send; a request without the second name is read as before.
 */
final class TimeField
{
    public const string NOT_UNDERSTOOD = 'The time “%s” is not understood – write it like 14:30.';
    public const string DATE_MISSING = 'Fill in the date as well, not only the time.';
    public const string TIME_MISSING = 'Fill in the time as well, not only the date.';

    /** A typed time as "HH:MM"; '' for an empty one, null for something that is no time of day. image/admin.js reads it the same way. */
    public static function parse(string $typed): ?string
    {
        $typed = trim($typed);
        if ($typed === '') {
            return '';
        }

        return preg_match('/^([01]?\d|2[0-3])(?:[:.]?([0-5]\d)(?::[0-5]\d)?)?$/D', $typed, $m) === 1 ? sprintf('%02d:%s', (int) $m[1], $m[2] ?? '00') : null;
    }

    /** As parse(), but a time that is not understood is a message for the person. @throws \DomainException */
    public static function read(string $typed): string
    {
        return self::parse($typed) ?? throw new \DomainException(t(self::NOT_UNDERSTOOD, mb_strimwidth(trim($typed), 0, 20, '…')));
    }

    /** The two fields of a date with a time as posted: the date and the time, null when the request has no second field. @return array{0: string, 1: ?string} */
    public static function posted(Request $request, string $name): array
    {
        return [$request->post($name), $request->hasPost($name . '_time') ? $request->post($name . '_time') : null];
    }

    /**
     * The date and the time of one moment: "YYYY-MM-DDTHH:MM", the date alone without a time, '' for nothing. $time null =
     * the request has only the old single field, which goes on as it came.
     *
     * @throws \DomainException a time that is not understood, a time without a date, or a date without a time when it is needed
     */
    public static function moment(string $date, ?string $time, bool $timeNeeded = true): string
    {
        $date = trim($date);
        if ($time === null) {
            return $date;
        }
        $time = self::read($time);
        if ($date === '') {
            return $time === '' ? '' : throw new \DomainException(t(self::DATE_MISSING));
        }
        if ($time === '') {
            return $timeNeeded ? throw new \DomainException(t(self::TIME_MISSING)) : $date;
        }

        return $date . 'T' . $time;
    }

    /**
     * "Publish the hidden page (or item) automatically at" (zverejnit_od) of a posted form: the joined moment, '' for none or
     * for one refused in $errors. A form with "published" ticked needs none, so it is never refused for it.
     *
     * @param array<string, string> $errors
     */
    public static function publishAt(Request $request, array &$errors): string
    {
        try {
            return self::moment(...self::posted($request, 'zverejnit_od'));
        } catch (\DomainException $e) {
            if (!$request->postBool('zobrazit')) {
                $errors['zverejnit_od'] = $e->getMessage();
            }

            return '';
        }
    }

    /** What was typed in both fields, for a refused form (dateAndTime() shows it again). */
    public static function typed(string $date, ?string $time): string
    {
        return $time === null || $date . $time === '' ? $date : mb_substr($date, 0, 10) . ' ' . mb_substr($time, 0, 20);
    }

    /** @param array<string, string|bool> $attributes id, required, form, aria-label… (true = an attribute without a value, false = none) */
    public static function html(string $name, string $value, array $attributes = []): string
    {
        return '<span class="vyber vyber-cas"><input class="textpole" type="text" inputmode="numeric" autocomplete="off" maxlength="20" placeholder="' . e(t('e.g. 14:30')) . '" name="' . e($name) . '" value="' . e($value) . '"' . self::attributes($attributes) . ' data-time></span>';
    }

    /** @param array<string, string|bool> $attributes */
    private static function attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $content) {
            $html .= $content === false ? '' : ' ' . $name . ($content === true ? '' : '="' . e($content) . '"');
        }

        return $html;
    }

    /**
     * A date with a time side by side. $value = a stored or typed moment: "Y-m-d H:i(:s)", with T, or only a date.
     *
     * @param array<string, string|bool> $attributes of the date field (id, required, aria-label…); required holds for both
     */
    public static function dateAndTime(string $name, string $value, array $attributes = []): string
    {
        [$date, $time] = preg_split('/[ T]/', $value, 2) + ['', ''];

        return '<span class="datum-cas"><input class="textpole" type="date" name="' . e($name) . '" value="' . e($date) . '"' . self::attributes($attributes) . '> '
            . self::html(preg_replace('/^[^\[]+/', '$0_time', $name), self::parse($time) ?? $time, ['aria-label' => t('Time'), 'required' => $attributes['required'] ?? false]) . '</span>';
    }
}
