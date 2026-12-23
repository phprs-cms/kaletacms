<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\AgentJournal;
use Kaleta\Core\Db;

/**
 * What a Claude session changed, in the words of a site owner (4.3.3): the rows of the undo journal (Core\AgentJournal) as
 * "Page “Price list”" instead of a table and a key – for the result of an undo in the change log.
 */
final class JournalNames
{
    /** Journaled table => [what it is (an admin text), the column with its name]; a table that is not here is OTHER. */
    private const array KINDS = [
        'stranky' => ['Page', 'titulek'], 'novinky' => ['News item', 'titulek'], 'kategorie' => ['Category', 'nazev'], 'media' => ['File', 'nazev'], 'kolekce' => ['Collection', 'nazev'],
        'kolekce_polozky' => ['Item', 'nazev'], 'collection_category_texts' => ['Category', 'name'], 'presmerovani' => ['Redirect from', 'z_adresy'], 'tridy' => ['Class', 'nazev'], 'sekce' => ['Section', 'nazev'],
        'popupy' => ['Pop-up', 'nazev'], 'komponenty' => ['Component', 'nazev'], 'newsletters' => ['Newsletter', 'subject'], 'facts' => ['Fact', 'label'], 'notebook' => ['Notebook', 'title'],
        'stitky' => ['Tag', 'nazev'], 'casti' => ['Site parts', ''], 'menu' => ['Menus', ''], 'nastaveni' => ['Settings', ''], 'hours_exceptions' => ['Opening hours', 'date_from'], 'social_drafts' => ['Social posts', ''],
        'draft_comments' => ['Comment', 'name'], 'blueprints' => ['Blueprint', 'nazev'], 'kolekce_sablony' => ['Collection', ''], 'collection_category_templates' => ['Category', ''], 'media_slozky' => ['Media', 'nazev'],
    ];

    /** Versions, links between records and other rows that only follow a change named above. */
    public const string OTHER = 'Versions and other details';

    /** The settings that hold the look of the site rather than a setting. */
    private const array LOOK = ['design_system', 'look_draft'];

    /**
     * The changes a session has not been undone for yet: "table|key as JSON" => its name, in the order they were made.
     *
     * @return array<string, string>
     */
    public static function ofSession(Db $db, int $sessionId): array
    {
        $out = [];
        foreach ($db->all("SELECT tbl, row_key, before_row, after_row FROM {agent_journal} WHERE session_id = ? AND untracked IS NULL AND call_no > 0 AND tbl NOT IN ('requests', 'request_messages') ORDER BY id", [$sessionId]) as $e) {
            $key = (array) json_decode((string) $e['row_key'], true);
            $out[self::id((string) $e['tbl'], $key)] ??= self::name((string) $e['tbl'], $key, (array) json_decode((string) ($e['before_row'] ?? $e['after_row']), true));
        }

        return $out;
    }

    /** @param array<string, mixed> $key */
    public static function id(string $table, array $key): string
    {
        return $table . '|' . json_encode($key, JSON_UNESCAPED_UNICODE);
    }

    /**
     * One row in words: what it is and its name.
     *
     * @param array<string, mixed> $key
     * @param array<string, mixed> $row the row as the journal keeps it
     */
    public static function name(string $table, array $key, array $row): string
    {
        [$kind, $name] = self::parts($table, $key, $row);

        return $name !== '' ? t('%s “%s”', $kind, $name) : $kind;
    }

    /**
     * What the row is and its name apart – a list of changes shows the name first (4.4.0).
     *
     * @param array<string, mixed> $key
     * @param array<string, mixed> $row the row as the journal keeps it
     * @return array{string, string}
     */
    public static function parts(string $table, array $key, array $row): array
    {
        [$kind, $column] = self::KINDS[$table] ?? [self::OTHER, ''];
        if ($table === 'nastaveni' && in_array($key['promenna'] ?? '', self::LOOK, true)) {
            $kind = 'Site appearance';
        }
        $name = $column !== '' ? trim((string) ($row[$column] ?? '')) : '';
        if ($table === 'media' && $name === '') {
            $name = basename((string) ($row['obr_poloha'] ?? ''));
        }
        if ($table === 'casti') {
            $name = t(\Kaleta\Builder\SiteParts::TYPES[$row['typ'] ?? ''][0] ?? '');
        }
        if ($table === 'hours_exceptions' && $name !== '') {
            $name = format_date($name);
        }

        return [t($kind), $name];
    }

    /**
     * The name of a row as it is on the site now, or null when it is gone.
     *
     * @param array<string, mixed> $key
     */
    public static function current(Db $db, string $table, array $key): ?string
    {
        if (!AgentJournal::journaled($table) || $key === []) {
            return null;
        }
        $row = $db->one('SELECT * FROM {' . $table . '} WHERE ' . implode(' AND ', array_map(fn (string $c): string => '`' . str_replace('`', '', $c) . '` = ?', array_keys($key))), array_values($key));

        return $row === null ? null : self::name($table, $key, $row);
    }

    /** A write the journal could not follow ("kolekce: 2 items … (delete_collection)") in words. */
    public static function untracked(string $note): string
    {
        return t('%s – changed or deleted in a way that cannot be taken back', t(self::KINDS[explode(':', $note, 2)[0]][0] ?? self::OTHER));
    }
}
