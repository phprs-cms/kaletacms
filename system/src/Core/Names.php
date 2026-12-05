<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * English names of the data model (3.10), read from the map system/sql/names.php.
 *
 * Nothing is renamed: the tables and columns keep their Czech names (owner decisions of 21 and 22 October 2026, docs/ROADMAP.md
 * "Path to 4.0"). table() lets SQL name a table either way ({news} and {novinky} are both `ka_novinky`), english() gives
 * the English alias. New code may write the English placeholders; old code and add-ons keep working. 4.0 removed the 3.15
 * bridge for databases with English table names (no release ever renamed one): table() is the name in every database.
 */
final class Names
{
    /** @var array<string, array{0: string, 1: array<string, string>}>|null */
    private static ?array $map = null;

    /** @var array<string, string>|null English name => today's name, only where they differ */
    private static ?array $aliases = null;

    /** @return array<string, array{0: string, 1: array<string, string>}> table (without the prefix) => [English name, [column => English column]] */
    public static function map(): array
    {
        // without the file (an update half copied) every name is its own: today's placeholders work as before
        $file = dirname(__DIR__, 2) . '/sql/names.php';

        return self::$map ??= is_file($file) ? require $file : [];
    }

    /**
     * The name of a table for a placeholder name: today's name ({news} → novinky). Kept until 4.1 with its 3.15 signature,
     * because the Migration::statements of 3.61 calls it in the request that installs 4.0 (unit 5522); $renamed is ignored.
     */
    public static function physical(string $name, ?bool $renamed = null): string
    {
        return self::table($name);
    }

    /**
     * The name of a table in the database: an English alias ({news} → novinky), anything else as it is. The agent journal,
     * the export and the backup compare tables by it.
     */
    public static function table(string $name): string
    {
        if (self::$aliases === null) {
            self::$aliases = [];
            foreach (self::map() as $table => [$english]) {
                if ($english !== $table) {
                    self::$aliases[$english] = $table;
                }
            }
        }

        return self::$aliases[$name] ?? $name;
    }

    /** The English name of a table (novinky → news); a table the map does not know (an add-on's own) as it is. */
    public static function english(string $table): string
    {
        return self::map()[$table][0] ?? $table;
    }

    /**
     * English names of a table's columns that differ from today's (the most-read ones; the rest keep their name).
     *
     * @return array<string, string>
     */
    public static function columns(string $table): array
    {
        return self::map()[self::table($table)][1] ?? [];
    }
}
