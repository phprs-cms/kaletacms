<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * The description an item page of a collection prints when nobody wrote one for it – one rule for the page (Front\Kernel) and
 * the migration report, which must not say that a page has no description while visitors and search engines get one (4.1.3).
 */
final class ItemDescription
{
    /**
     * The first longer text of the item that has words in it, as plain text; '' when there is none. 4.3.1: the opening hours
     * ("Mo-Fr 9-17") describe nothing, so they are passed over; a branch without another longer text says its note and address.
     *
     * @param array<int, array<string, mixed>> $fields the collection's fields
     * @param array<string, mixed> $data the item's values
     * @param string $schemaOrg the collection's structured data as stored (ka_kolekce.schema_org, Builder\CollectionSchema)
     */
    public static function derived(array $fields, array $data, string $schemaOrg = ''): string
    {
        $schema = json_decode($schemaOrg, true);
        $mapped = is_array($schema) ? (array) ($schema['pole'] ?? []) : []; // property => field key
        foreach ($fields as $field) {
            if ($field['klic'] === ($mapped['openingHours'] ?? null)) {
                continue;
            }
            $text = in_array($field['typ'], ['radky', 'html'], true) ? plain_text((string) ($data[$field['klic']] ?? ''), 300) : '';
            if ($text !== '') {
                return $text;
            }
        }

        if (($schema['typ'] ?? '') !== 'LocalBusiness') {
            return '';
        }
        $short = array_map(fn (string $key): string => plain_text((string) ($data[$key] ?? ''), 300), array_intersect(['note', $mapped['address'] ?? ''], array_column($fields, 'klic')));

        return mb_strimwidth(implode(' – ', array_unique(array_filter($short, fn (string $text): bool => $text !== ''))), 0, 300, '…');
    }
}
