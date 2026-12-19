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
     * The first longer text of the item that has words in it, as plain text; '' when there is none.
     *
     * @param array<int, array<string, mixed>> $fields the collection's fields
     * @param array<string, mixed> $data the item's values
     */
    public static function derived(array $fields, array $data): string
    {
        foreach ($fields as $field) {
            $text = in_array($field['typ'], ['radky', 'html'], true) ? plain_text((string) ($data[$field['klic']] ?? ''), 300) : '';
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }
}
