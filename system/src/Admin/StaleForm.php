<?php

declare(strict_types=1);

namespace Kaleta\Admin;

/**
 * A form opened before a colleague saved the same record (4.1.8: deals, customers, companies). The form carries the values it
 * was opened with (inputs()), only the fields changed in it are written (changed()), and a field both people changed is
 * refused with the value saved meanwhile (refuse()). Values are compared as text: null is '', an id of nobody is 0.
 */
final class StaleForm
{
    /** The name of the hidden fields: was[title], was[owner_id]… */
    public const string FIELD = 'was';

    /** The fields holding a number of a person, a customer or a company (vat_id is none of them). */
    private const array IDS = ['owner_id', 'contact_id', 'company_id'];

    /**
     * The hidden fields with the stored values of a record; nothing for a new one.
     *
     * @param array<string, mixed> $record
     * @param list<string> $keys
     */
    public static function inputs(array $record, array $keys): string
    {
        $html = '';
        foreach ((int) ($record['id'] ?? 0) > 0 ? $keys : [] as $key) {
            $html .= '<input type="hidden" name="' . self::FIELD . '[' . e($key) . ']" value="' . e(self::text($key, $record[$key] ?? null)) . '">';
        }

        return $html;
    }

    /**
     * The posted fields the person changed. A field the form sent no original of stays (the one-field forms of the panels);
     * the keys of $together are one fact – a value and its currency: when one changed, all of them count.
     *
     * @param array<string, mixed> $posted
     * @param array<string, string> $was
     * @param list<string> $together
     * @return array<string, mixed>
     */
    public static function changed(array $posted, array $was, array $together = []): array
    {
        $touched = array_filter($posted, fn (mixed $value, string $key): bool => !isset($was[$key]) || self::text($key, $value) !== self::text($key, $was[$key]), ARRAY_FILTER_USE_BOTH);
        if (array_intersect_key($touched, array_flip($together)) !== []) {
            $touched += array_intersect_key($posted, array_flip($together));
        }

        return $touched;
    }

    /**
     * Refuses a change of a field that someone else changed since the form was opened (unless both wrote the same).
     *
     * @param array<string, mixed> $changed changed()
     * @param array<string, string> $was
     * @param array<string, mixed> $now the record as it is stored
     * @param array<string, string> $labels field => its English label
     * @throws \DomainException naming the fields and their saved values
     */
    public static function refuse(array $changed, array $was, array $now, array $labels): void
    {
        $theirs = [];
        foreach ($changed as $key => $value) {
            $saved = self::text($key, $now[$key] ?? null);
            if (isset($was[$key]) && $saved !== self::text($key, $was[$key]) && $saved !== self::text($key, $value)) {
                $shown = mb_strlen($saved) > 120 ? mb_substr($saved, 0, 120) . '…' : (preg_match('/^\d{4}-\d\d-\d\d$/', $saved) === 1 ? format_date($saved) : $saved);
                $theirs[] = t($labels[$key] ?? $key) . (in_array($key, self::IDS, true) ? '' : ': ' . ($shown !== '' ? $shown : '—')); // a person or a company is in the form's panel, not as a number here
            }
        }
        if ($theirs !== []) {
            throw new \DomainException(t('Someone else has changed this in the meantime – %s. Nothing was saved: what you typed is still in the form, and saving it again replaces theirs.', implode('; ', $theirs)));
        }
    }

    private static function text(string $key, mixed $value): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", is_scalar($value) ? (string) $value : ''));

        return in_array($key, self::IDS, true) ? (string) (int) $text : $text;
    }
}
