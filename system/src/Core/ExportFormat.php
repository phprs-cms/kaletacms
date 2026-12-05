<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * The versions of obsah.json, the content file of a site export (SiteExport writes it, SiteImport reads it).
 *
 * Format 2 (1.8 to 3.61): the header "format", "verze_formatu", "kaleta", "vytvoreno", "nastaveni", then one key per
 * table without the prefix ("stranky", "novinky", "stitky"…) holding a list of rows, one JSON object per line, with the
 * column names as keys.
 *
 * Format 3 (the default from 4.0): the same structure and the same values; the header and the table keys are English,
 * the column keys stay the column names (the data model is Czech, owner decision 5b of the 4.0 plan):
 * - header: "format": "kaleta-export", "format_version": 3, "kaleta", "created", "settings" (HEADER), and "time_zone" –
 *   the zone of the site's wall time all dates are written in (UTC instants come with 4.1);
 * - a table is under its English name from system/sql/names.php ("pages", "news", "tags", "redirects", "site_parts"…;
 *   Names::english), a table the map names the same ("facts", "media") keeps its key;
 * - rows keep the column names ("seo_link", "jazyk", "idc"), the news item's two values that are not columns too:
 *   "autor" (the author's name, accounts are never exported) and "stitky" (the ids of its tags); builds, menus and other
 *   JSON inside a column keep their Czech keys.
 *
 * SiteImport reads formats 2 and 3 (an export of Kaleta 1.0–1.7 has no format version and is refused): a format-3 file
 * is turned into the format-2 shape while it is split into tables, so every row goes through the same validators. The
 * format-3 files 3.14–3.61 wrote on request had English column keys too (COMPUTED + Names::columns); rowIn still maps
 * them back – no English key meets another column of its table (unit 1430). Kaleta 3.x refuses a 4.0 export as
 * "from a newer version" (the header's kaleta is above its own version).
 */
final class ExportFormat
{
    /** What SiteExport writes when nothing else is asked for (4.0: format 3). */
    public const int DEFAULT = 3;

    /** The oldest format SiteImport reads: format 1 (Kaleta 1.0–1.7) is refused – import it into 3.x and export it again. */
    public const int OLDEST = 2;

    /** The newest format SiteImport reads (and SiteExport writes). */
    public const int NEWEST = 3;

    /** Header keys of format 2 => format 3 ("format" and "kaleta" are the same in both). */
    public const array HEADER = ['verze_formatu' => 'format_version', 'vytvoreno' => 'created', 'nastaveni' => 'settings'];

    /**
     * Values of an exported row that are not columns of the table (or that mean something else than the column), as the
     * format-3 files of 3.14–3.61 named them: table => [column key => English key]. They win over the rename map
     * (novinky.autor is the author's name in the export, not the author_id the column holds). Read only (rowIn).
     */
    public const array COMPUTED = ['novinky' => ['autor' => 'author', 'stitky' => 'tag_ids']];

    /** The format version of a header in either form; 1 = an export from before the version was written. */
    public static function version(array $header): int
    {
        return (int) ($header['format_version'] ?? $header['verze_formatu'] ?? 1);
    }

    /** The key a table has in the given format: novinky → news in format 3. */
    public static function tableKey(string $table, int $format): string
    {
        return $format >= 3 ? Names::english($table) : $table;
    }

    /** The table a key of the given format names (news → novinky in format 3); an unknown key stays as it is. */
    public static function tableFromKey(string $key, int $format): string
    {
        return $format >= 3 ? Names::table($key) : $key;
    }

    /** @return array<string, string> column key => the English key a 3.14–3.61 format-3 file used for it (only those that differ) */
    public static function columnKeys(string $table): array
    {
        return array_filter((self::COMPUTED[$table] ?? []) + Names::columns($table), fn (string $english, string $key): bool => $english !== $key, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * A row of the physical table as the given format writes it: the column names in every format (decision 5b).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function rowOut(string $table, array $row, int $format): array
    {
        return $row;
    }

    /**
     * A row read from an export of the given format, with the keys of format 2 (= the columns of today). A row of 4.0
     * already has them; the English column keys of a 3.14–3.61 format-3 file are mapped back.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function rowIn(string $table, array $row, int $format): array
    {
        return $format >= 3 ? self::renameKeys($row, array_flip(self::columnKeys($table))) : $row;
    }

    /**
     * The header as the given format writes it.
     *
     * @param array<string, mixed> $header with the keys of format 2
     * @return array<string, mixed>
     */
    public static function headerOut(array $header, int $format): array
    {
        return $format >= 3 ? self::renameKeys($header, self::HEADER) : $header;
    }

    /**
     * A header of either format with the keys of format 2 (what SiteImport reads).
     *
     * @param array<string, mixed> $header
     * @return array<string, mixed>
     */
    public static function headerIn(array $header): array
    {
        return self::version($header) >= 3 ? self::renameKeys($header, array_flip(self::HEADER)) : $header;
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $names old key => new key
     * @return array<string, mixed>
     */
    private static function renameKeys(array $values, array $names): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $out[$names[$key] ?? $key] = $value;
        }

        return $out;
    }
}
