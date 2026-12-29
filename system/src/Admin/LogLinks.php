<?php

declare(strict_types=1);

namespace Kaleta\Admin;

/**
 * From a row of the change log to its record (4.7.0): only where the row itself says which record it is about – the number the
 * code wrote in front ("#5 …") or the id a tool of Claude was given. Never by a title. The record must still exist and the
 * signed-in person may open its section; a page, a news item and an item of a collection also lead to their versions.
 */
final class LogLinks
{
    /** What a number means: kind => [module, action of its screen, table, id column, name column, condition] */
    private const array KINDS = [
        'page' => ['pages', 'edit', 'stranky', 'ids', 'titulek', 'smazano IS NULL'],
        'news' => ['news', 'edit', 'novinky', 'idc', 'titulek', 'smazano IS NULL'],
        'collection' => ['collections', 'items', 'kolekce', 'idk', 'nazev', '1 = 1'],
        'item' => ['collections', 'item', 'kolekce_polozky', 'idp', 'nazev', 'smazano IS NULL'],
        'category' => ['categories', 'edit', 'kategorie', 'idt', 'nazev', '1 = 1'],
        'popup' => ['popups', 'edit', 'popupy', 'idpp', 'nazev', '1 = 1'],
        'component' => ['components', 'edit', 'komponenty', 'idm', 'nazev', '1 = 1'],
        'newsletter' => ['newsletters', 'edit', 'newsletters', 'id', 'subject', '1 = 1'],
        'enquiry' => ['enquiries', 'detail', 'poptavky', 'idp', "''", '1 = 1'],
        'contact' => ['contacts', 'detail', 'contacts', 'id', 'name', '1 = 1'],
        'company' => ['contacts', 'company', 'companies', 'id', 'name', '1 = 1'],
        'deal' => ['pipeline', 'detail', 'deals', 'id', 'title', '1 = 1'],
        'quote' => ['quotes', 'detail', 'quotes', 'id', 'title', '1 = 1'],
        'application' => ['applications', 'detail', 'applications', 'id', "''", '1 = 1'],
        'booking' => ['bookings', 'detail', 'bookings', 'id', "''", '1 = 1'],
        'preorder' => ['preorders', 'detail', 'preorders', 'id', "''", '1 = 1'],
        'file' => ['internal_files', 'file', 'internal_files', 'id', 'name', '1 = 1'],
        'request' => ['requests', 'detail', 'requests', 'id', 'title', '1 = 1'],
        'schedule' => ['schedules', 'edit', 'agent_schedules', 'id', 'name', '1 = 1'],
        'note' => ['notebook', 'edit', 'notebook', 'id', 'title', '1 = 1'],
        'user' => ['users', 'edit', 'uzivatele', 'idu', 'user', '1 = 1'],
        'role' => ['roles', 'edit', 'role', 'idr', 'nazev', '1 = 1'],
    ];

    /** Rows whose first number is the record, written by the code: area => [action => kind] */
    private const array NUMBERED = [
        'pages' => ['draft edited' => 'page', 'responsible person' => 'page', 'duplicate' => 'page', 'restore' => 'page', 'build_text' => 'page', 'accessibility_statement' => 'page',
            'comment added' => 'page', 'comment edited' => 'page', 'comment deleted' => 'page', 'task added' => 'page', 'task done' => 'page', 'task reopened' => 'page', 'task edited' => 'page'],
        'news' => ['duplicate' => 'news', 'social draft' => 'news'],
        'collections' => ['duplicate_item' => 'item', 'restore_item' => 'item', 'restore_item_version' => 'item',
            'comment added' => 'item', 'comment edited' => 'item', 'comment deleted' => 'item', 'task added' => 'item', 'task done' => 'item', 'task reopened' => 'item', 'task edited' => 'item'],
        'popups' => ['toggle' => 'popup', 'reset' => 'popup'],
        'newsletters' => ['save' => 'newsletter', 'duplicate' => 'newsletter', 'test' => 'newsletter'],
        'enquiries' => ['reply' => 'enquiry', 'testimonial_request' => 'enquiry', 'triage' => 'enquiry', 'note added' => 'enquiry', 'status' => 'enquiry', 'waiting' => 'enquiry', 'customer answered' => 'enquiry', 'bulk' => 'enquiry',
            'anonymise' => 'enquiry', 'reopened' => 'enquiry', 'task follow-up added' => 'enquiry', 'comment added' => 'enquiry', 'comment edited' => 'enquiry', 'comment deleted' => 'enquiry',
            'task added' => 'enquiry', 'task done' => 'enquiry', 'task reopened' => 'enquiry', 'task edited' => 'enquiry'],
        'contacts' => ['contact saved' => 'contact', 'contact created' => 'contact', 'create' => 'contact', 'save' => 'contact', 'activity logged' => 'contact', 'activity deleted' => 'contact', 'company saved' => 'company', 'company created' => 'company'],
        'pipeline' => ['create' => 'deal', 'save' => 'deal', 'move' => 'deal', 'comment added' => 'deal', 'comment edited' => 'deal', 'comment deleted' => 'deal', 'task added' => 'deal', 'task done' => 'deal', 'task reopened' => 'deal', 'task edited' => 'deal'],
        'applications' => ['status' => 'application', 'assign' => 'application', 'reply' => 'application', 'interview' => 'application', 'interview_change' => 'application', 'interview_cancel' => 'application', 'consent_renewed' => 'application'],
        'bookings' => ['create' => 'booking', 'confirm' => 'booking', 'decline' => 'booking', 'propose' => 'booking', 'cancel' => 'booking', 'done' => 'booking', 'no_show' => 'booking'],
        'preorders' => ['status' => 'preorder', 'hand' => 'preorder', 'packaging' => 'preorder', 'no_show' => 'preorder', 'undo_hand' => 'preorder', 'undo_no_show' => 'preorder', 'cancel' => 'preorder'],
        'internal_files' => ['upload' => 'file', 'download' => 'file', 'preview' => 'file', 'sent' => 'file', 'link' => 'file', 'unlink' => 'file'],
        'requests' => ['reply' => 'request', 'status' => 'request', 'publish' => 'request', 'undo' => 'request', 'reviewed' => 'request', 'again' => 'request'],
        'schedules' => ['toggle' => 'schedule'], 'notebook' => ['pin' => 'note'], 'my_work' => ['enquiry_taken' => 'enquiry'],
        'users' => ['password_link' => 'user', 'reactivate' => 'user', 'unblock_revoke' => 'user', 'block' => 'user', 'handover' => 'user', 'absence_add' => 'user', 'absence_delete' => 'user'],
        'claude' => ['confirm' => 'booking', 'decline' => 'booking', 'propose' => 'booking'],
    ];

    /**
     * Rows of a saved form: "#5 Price list". A new record has no number there, and its own name could begin with one – so the
     * rest of the row must be the record's name of today, otherwise there is no link.
     */
    private const array NAMED = [
        'pages' => ['save' => 'page'], 'news' => ['save' => 'news'], 'collections' => ['save' => 'collection', 'save_item' => 'item'], 'categories' => ['save' => 'category'],
        'popups' => ['save' => 'popup'], 'components' => ['save' => 'component'], 'users' => ['save' => 'user'], 'roles' => ['save' => 'role'],
    ];

    /** Tools of Claude whose row holds nothing but the id they were given (one that also takes a name writes the name). */
    private const array TOOLS = [
        'stavba_uprav' => 'page', 'edit_build' => 'page', 'stavba_uloz' => 'page', 'save_build' => 'page', 'vloz_sekci' => 'page', 'insert_section' => 'page', 'publikuj_stavbu' => 'page', 'publish_build' => 'page',
        'obnov_verzi' => 'page', 'restore_build_version' => 'page', 'zahod_koncept' => 'page', 'discard_draft' => 'page', 'restore_item_version' => 'item', 'save_component' => 'component',
        'update_enquiry' => 'enquiry', 'reply_to_enquiry' => 'enquiry', 'request_testimonial' => 'enquiry', 'save_contact' => 'contact', 'save_deal' => 'deal', 'move_deal' => 'deal',
        'save_quote' => 'quote', 'mark_quote' => 'quote', 'send_quote' => 'quote', 'update_application' => 'application', 'reply_to_application' => 'application', 'cancel_booking' => 'booking', 'confirm_booking' => 'booking',
        'decline_booking' => 'booking', 'propose_booking_times' => 'booking', 'draft_newsletter' => 'newsletter', 'send_test_newsletter' => 'newsletter', 'send_newsletter' => 'newsletter',
        'update_request' => 'request', 'save_internal_file' => 'file', 'write_notebook' => 'note',
    ];

    /**
     * Which record the row is about, by the row alone.
     *
     * @param array<string, mixed> $row
     * @return array{kind: string, id: int, name: ?string}|null name = what the record must be called today (null = the number alone is certain)
     */
    public static function record(array $row): ?array
    {
        [$area, $action, $text] = [(string) $row['modul'], (string) $row['akce'], (string) $row['popis']];
        if ($area === 'claude' && isset(self::TOOLS[$action])) {
            return preg_match('/^[1-9]\d{0,9}$/D', $text) ? ['kind' => self::TOOLS[$action], 'id' => (int) $text, 'name' => null] : null;
        }
        if (isset(self::NAMED[$area][$action])) {
            return preg_match('/^#([1-9]\d{0,9}) (.+)$/Dsu', $text, $m) ? ['kind' => self::NAMED[$area][$action], 'id' => (int) $m[1], 'name' => trim($m[2])] : null;
        }
        $kind = self::NUMBERED[$area][$action] ?? null;
        $pattern = match (true) {
            $kind === null => null,
            $kind === 'file' => '/^\D{0,40}(\d{1,10})(?!\d)/u', // "Internal file #5 downloaded", "Interní soubor č. 5 stažen"
            $action === 'accessibility_statement' => '/^(?:updated|created) #(\d{1,10})$/D',
            $action === 'social draft' => '/^[a-z]+ #(\d{1,10})$/D',
            default => '/^#(\d{1,10})(?![^\s])/', // pre-orders write "#0005"
        };

        return $pattern !== null && preg_match($pattern, $text, $m) && (int) $m[1] > 0 ? ['kind' => $kind, 'id' => (int) $m[1], 'name' => null] : null;
    }

    /**
     * Links of the rows of one page of the log – one query per kind of record, not per row. A row that does not say its record
     * ("Quote 2026-001: Won") takes it from the row of Claude's tool folded into it: the two are one change.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $twins idp of a row => the tool's row folded into it (LogTwins::of)
     * @return array<int, array{url: string, versions: string, name: string}> idp of the row => its links and the record's name of today ('' = it has none)
     */
    public static function of(Kernel $kernel, array $rows, array $twins = []): array
    {
        $app = $kernel->app;
        $modules = $kernel->modules();
        $records = [];
        $ids = [];
        foreach ($rows as $row) {
            $record = self::record($row) ?? (isset($twins[(int) $row['idp']]) ? self::record($twins[(int) $row['idp']]) : null);
            if ($record !== null && isset($modules[self::KINDS[$record['kind']][0]])) {
                $records[(int) $row['idp']] = $record;
                $ids[$record['kind']][$record['id']] = $record['id'];
            }
        }
        $found = [];
        foreach ($ids as $kind => $wanted) {
            $found[$kind] = self::existing($kernel, $kind, $wanted);
        }
        $versions = self::versions($app->db(), array_map(array_keys(...), array_intersect_key($found, ['page' => 1, 'news' => 1, 'item' => 1])));
        $out = [];
        foreach ($records as $idp => $record) {
            $row = $found[$record['kind']][$record['id']] ?? null;
            if ($row === null || ($record['name'] !== null && $record['name'] !== trim((string) $row['name']))) {
                continue;
            }
            [$module, $action] = self::KINDS[$record['kind']];
            $url = 'admin.php?module=' . $module . '&action=' . $action . '&id=' . ($record['kind'] === 'item' ? (int) $row['idk'] . '&item=' : '') . $record['id'];
            $version = $versions[$record['kind']][$record['id']] ?? '';
            $out[$idp] = ['url' => $app->url($url), 'name' => trim((string) $row['name']), 'versions' => match ($version) {
                '' => '',
                'builder' => $app->url('admin.php?module=pages&action=builder&id=' . $record['id'] . '#versions'),
                default => $app->url($url . '#versions'),
            }];
        }

        return $out;
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>> id => row with "name" (and the collection of an item)
     */
    private static function existing(Kernel $kernel, string $kind, array $ids): array
    {
        [, , $table, $id, $name, $condition] = self::KINDS[$kind];
        if ($kind === 'file') { // a file of a folder this person may not see has no link
            $folders = array_map(intval(...), array_column(\Kaleta\Core\InternalFiles::folders($kernel->app), 'id'));
            $condition = 'folder_id IN (' . implode(',', $folders ?: [0]) . ')';
        }
        try {
            $rows = $kernel->app->db()->all("SELECT $id AS id, $name AS name" . ($kind === 'item' ? ', idk' : '') . ' FROM {' . $table . "} WHERE $condition AND $id IN (" . implode(',', $ids) . ')');
        } catch (\PDOException $e) {
            \Kaleta\Core\Db::rethrowUnlessMissing($e);

            return []; // before the migration
        }

        return array_column($rows, null, 'id');
    }

    /**
     * Which of the records have versions: '' none, 'builder' in the builder of the page, 'form' on the record's own screen.
     *
     * @param array<string, list<int>> $ids kind => ids of existing records
     * @return array<string, array<int, string>>
     */
    private static function versions(\Kaleta\Core\Db $db, array $ids): array
    {
        $out = [];
        $have = function (string $kind, string $where, string $sql, array $params) use ($db, &$out): void {
            foreach ($db->all($sql, $params) as $r) {
                $out[$kind][(int) $r['id']] ??= $where;
            }
        };
        $marks = fn (string $kind): string => implode(',', array_fill(0, count($ids[$kind]), '?'));
        if (($ids['page'] ?? []) !== []) {
            $have('page', 'builder', 'SELECT DISTINCT r.ids AS id FROM {stavba_revize} r JOIN {stranky} s ON s.ids = r.ids WHERE (s.stavba IS NOT NULL OR s.stavba_koncept IS NOT NULL) AND r.ids IN (' . $marks('page') . ')', $ids['page']);
            $have('page', 'form', 'SELECT DISTINCT ids AS id FROM {stranky_revize} WHERE ids IN (' . $marks('page') . ')', $ids['page']);
        }
        if (($ids['news'] ?? []) !== []) {
            $have('news', 'form', 'SELECT DISTINCT idc AS id FROM {novinky_revize} WHERE idc IN (' . $marks('news') . ')', $ids['news']);
        }
        if (($ids['item'] ?? []) !== []) {
            $have('item', 'form', 'SELECT DISTINCT SUBSTRING(cast, 9) AS id FROM {stavba_revize} WHERE cast IN (' . $marks('item') . ')', array_map(fn (int $id): string => 'polozka:' . $id, $ids['item']));
        }

        return $out;
    }

    /** @return array<string, array<string, string>> for the unit test: every row kind => [action => kind of record] */
    public static function all(): array
    {
        return array_merge_recursive(self::NUMBERED, self::NAMED, ['claude' => self::TOOLS]);
    }
}
