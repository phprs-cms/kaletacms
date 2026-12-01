<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * The CSV exports of the administration (3.60, ADMIN-9: one copy instead of six – enquiries, subscribers, customers,
 * the notice log, internal prices, the fleet inventory). UTF-8 with a BOM and semicolons, so the file opens directly in
 * Excel; a cell starting with = + - @ (or a tab or a carriage return) would run as a formula in a spreadsheet, so it gets
 * a leading apostrophe. The header row is written as given. Sent with Response::csv. Pure.
 */
final class Csv
{
    /** The byte order mark at the start of the file: Excel reads the file as UTF-8 only with it. */
    public const string BOM = "\xEF\xBB\xBF";

    /**
     * @param list<string> $header the first row, written as it is
     * @param iterable<list<string|int|float|null>> $rows the data rows (a generator streams a long export batch by batch); every cell is protected by safe()
     */
    public static function build(array $header, iterable $rows): string
    {
        $f = fopen('php://temp', 'w+');
        if ($f === false) {
            throw new \RuntimeException('php://temp');
        }
        fwrite($f, self::BOM);
        fputcsv($f, $header, ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($f, self::safe(array_values($row)), ';', '"', '');
        }
        rewind($f);
        $csv = (string) stream_get_contents($f);
        fclose($f);

        return $csv;
    }

    /**
     * Cells of a CSV row: a cell starting with = + - @ (or a tab or a carriage return) would run as a formula in a
     * spreadsheet – it gets an apostrophe.
     *
     * @param list<string|int|float|null> $cells
     * @return list<string>
     */
    public static function safe(array $cells): array
    {
        return array_map(static fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 ? "'" . $v : (string) $v, $cells);
    }
}
