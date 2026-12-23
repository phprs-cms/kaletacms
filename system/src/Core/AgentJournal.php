<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Undo a whole Claude session (2.17). While a Claude connection runs a tool that changes the site, Core\Db hands every
 * write on a content table to this journal: the row before and after, by its primary key. The changes of one connection
 * that follow each other within SESSION_GAP minutes form a session; the administrator (or Claude, on the user's request)
 * can take a whole session back in one step.
 *
 *  - Undo restores, in reverse order, every row the session touched to its state before the session: rows it created are
 *    deleted, rows it changed or deleted are written back by their primary key (never REPLACE, which would cascade-delete children).
 *  - A row someone changed after the session (a person in the admin, another session) is a conflict: it is left alone and
 *    reported, unless the undo is forced. So is, also when forced, a row whose address another row has taken meanwhile, or
 *    a created row that other content depends on now (4.1.5), also content the database would delete along (DEPENDENTS).
 *  - A write the journal cannot follow (a raw INSERT … SELECT, a statement without a WHERE it can repeat) is recorded as
 *    untracked and named in the result – undo never pretends to be complete when it is not.
 *  - Only content tables are journaled (TABLES); logs, statistics, queues and security tables are not part of a session.
 *    Files uploaded to Media stay on disk; their Media rows go. A file deleted from the disk does not come back, nor does its row.
 *
 *  - The requests staff write to Claude are journaled only so that the session knows which ones it answered (4.3.3, CONVERSATION):
 *    undo never takes back what Claude wrote there – the request gets a message about the undo (Requests::sessionUndone).
 *
 * The journal is kept JOURNAL_DAYS days.
 */
final class AgentJournal
{
    public const int SESSION_GAP = 30;

    public const int JOURNAL_DAYS = 30;

    /**
     * Content tables a Claude session may change and undo may restore. Not the personal data of visitors (3.3.2): enquiries,
     * testimonial requests, bookings, subscribers and mail are never copied into the journal, so an erasure on request
     * (Core\PersonalData) cannot be undone and the person's data does not wait here for JOURNAL_DAYS.
     */
    public const array TABLES = ['nastaveni', 'kategorie', 'novinky', 'novinky_revize', 'novinky_koncepty', 'novinky_stitky', 'stitky', 'media', 'media_slozky',
        'media_pouziti', 'stranky', 'stranky_revize', 'casti', 'stavba_revize', 'tridy', 'presmerovani', 'kolekce', 'kolekce_polozky', 'kolekce_sablony',
        'collection_categories', 'collection_category_texts', 'collection_item_categories', 'collection_category_templates',
        'document_versions', 'menu', 'sekce', 'popupy', 'komponenty', 'newsletters', 'look_versions', 'facts', 'fact_history', 'hours_exceptions', 'blueprints',
        'social_drafts', 'notebook', 'requests', 'request_messages', 'draft_comments'];

    /** Tables with visitors' personal data: never journaled; rows an older release journaled are redacted by forget(). */
    public const array PERSONAL_TABLES = ['poptavky', 'testimonial_requests', 'bookings', 'preorders', 'odberatele', 'posta', 'odber_fronta', 'newsletter_queue', 'comments', 'tasks',
        'contacts', 'companies', 'contact_activities', 'deals', 'deal_stage_history', 'applications', // 3.34: job applications
        'interviews', 'interview_people', // 4.0.8: the interviews of job applications
        'price_lists', 'prices', 'quotes', 'quote_lines', 'quote_counters', 'quote_line_sets', // 3.38: internal prices are business secrets, quotes name customers – never journaled; 3.40: saved line sets hold prices
        'internal_folders', 'internal_files', 'internal_file_versions', // 3.42: internal files are company documents – never journaled (the bytes on disk could not be undone anyway)
        'internal_file_links']; // 3.49 B: links of files to records – live changes, never journaled (undo_agent_session does not take them back)

    /** 4.3.3: journaled, but never undone nor counted as changes – the conversation about the work, not the work (also in sessions recorded before). */
    private const array CONVERSATION = ['requests', 'request_messages'];

    /** Settings keys that are the site's own bookkeeping (timestamps of background work, versions) – never undone. */
    private const string BOOKKEEPING = '/^(db_version|data_migrations|notification_check)$|_(check|time|checked|seen|ts|at)$/';

    /**
     * 3.53 (A4): derived columns never copied into the journal – the search text (Core\SearchIndex) is made again from the
     * content, so a journal row does not carry up to 200 KB of it twice; undo empties it for the job to make again.
     */
    private const array DERIVED = ['stranky' => 'hledani', 'kolekce_polozky' => 'hledani', 'novinky' => 'hledani'];

    /**
     * 4.2.0: columns the site writes by itself after a change (the announcement of a published news item, the link check,
     * visitors' reads) – no later change of a person, so undo neither sees a conflict in them nor writes their old value back.
     */
    private const array STAMPS = ['novinky' => ['oznameno', 'odkazy_cas', 'visit'], 'stranky' => ['links_checked'], 'kolekce_polozky' => ['links_checked']];

    /**
     * A row without the columns the site stamps by itself (STAMPS).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function withoutStamps(string $table, array $row): array
    {
        return array_diff_key($row, array_flip(self::STAMPS[$table] ?? []));
    }

    /**
     * 4.1.5: what the database deletes along with a created row (ON DELETE CASCADE) – table => [its key, [table, column]…]. Undo takes
     * back the session's own rows first, so what is still there is newer. The name of a category goes only with the category.
     * A tag is not here: it only labels news, and news lose nothing but the label.
     */
    private const array DEPENDENTS = [
        'kolekce' => ['idk', ['kolekce_polozky', 'idk'], ['collection_categories', 'idk'], ['kolekce_sablony', 'idk'], ['collection_category_templates', 'idk']],
        'collection_categories' => ['id', ['collection_categories', 'parent_id'], ['collection_item_categories', 'category_id']],
        'collection_category_texts' => ['category_id', ['collection_categories', 'parent_id'], ['collection_item_categories', 'category_id']],
    ];

    /** Why undo left a row as it is (4.1.5, the reason of a conflict): a later change, or what the database refused. */
    public const string CHANGED = 'changed after the session';

    public const string ADDRESS_TAKEN = 'its address or name is used by another row';

    public const string IN_USE = 'other content depends on it, or what it belongs to no longer exists';

    /** The untracked note of a deleted file of Media – its row alone never comes back (4.1.5). */
    public const string FILE_GONE = 'the file was removed from the disk';

    /**
     * How many rows the undo of session s left as they are (4.1.7). An undo sets call_no to 0 for what it is done with, so the
     * rest can be taken later; a session undone by an older version has no such entry and stays closed.
     */
    private const string LEFT = '(SELECT IF(SUM(j.call_no = 0) > 0, COUNT(DISTINCT IF(j.call_no > 0, CONCAT(j.tbl, j.row_key), NULL)), 0) FROM {agent_journal} j WHERE j.session_id = s.id AND ' . self::SITE_ROWS . ')';

    /** The journal rows j that undo takes back – all but CONVERSATION. */
    private const string SITE_ROWS = "j.tbl NOT IN ('requests', 'request_messages')";

    /** Versions, histories, autosaves and where a file is used: they only follow a change of the content. */
    private const string FOLLOWING = '/(revize|versions|history|koncepty|pouziti)$/';

    /** The tags and categories of a record: table => [the table of the record, the column of its key in both]. */
    private const array LINKS = ['novinky_stitky' => ['novinky', 'idc'], 'collection_item_categories' => ['kolekce_polozky', 'idp']];

    /** @var array<string, list<string>> primary key columns by table */
    private static array $keys = [];

    private bool $busy = false;

    private function __construct(private readonly Db $db, public readonly int $session, private readonly string $tool, private readonly int $call)
    {
    }

    /**
     * The connection a session belongs to (3.43, N167): the connection's name and the user who connected it – every user's
     * "Claude" connector has its own session, so undoing one never takes back a colleague's concurrent work. Shown as is in
     * the list of sessions ("Claude · jana").
     */
    public static function connectionLabel(string $name, string $user): string
    {
        $name = trim($name) !== '' ? trim($name) : 'Claude';

        return $user === '' ? mb_substr($name, 0, 100) : mb_substr(mb_substr($name, 0, 60) . ' · ' . $user, 0, 100);
    }

    /**
     * Starts journaling one tool call of a connection: finds the connection's open session (a change within SESSION_GAP
     * minutes) or opens a new one. Returns null when the tables are not there yet (before the migration).
     */
    public static function start(Db $db, string $connection, string $tool): ?self
    {
        try {
            $now = Clock::now();
            $session = $db->one('SELECT id FROM {agent_sessions} WHERE connection = ? AND undone_at IS NULL AND last_at > ? ORDER BY id DESC LIMIT 1',
                [$connection, Clock::toDb(time() - self::SESSION_GAP * 60)]);
            $id = $session !== null ? (int) $session['id'] : $db->insert('agent_sessions', ['connection' => mb_substr($connection, 0, 100), 'started_at' => $now, 'last_at' => $now, 'calls' => 0]);
            $db->run('UPDATE {agent_sessions} SET last_at = ?, calls = calls + 1 WHERE id = ?', [$now, $id]);
            $call = (int) $db->value('SELECT calls FROM {agent_sessions} WHERE id = ?', [$id]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null;
        }

        return new self($db, $id, mb_substr($tool, 0, 60), $call);
    }

    /** Is a table journaled? It takes the English name too (pages = stranky, 3.10); the journal itself stores today's name. */
    public static function journaled(string $table): bool
    {
        return in_array(Names::table($table), self::TABLES, true);
    }

    /* ---------- called by Core\Db around its writes ---------- */

    /** The rows a write with this condition will touch, before it. @param array<string, mixed> $where @return list<array<string, mixed>> */
    public function rowsWhere(string $table, string $whereSql, array $params): array
    {
        $table = Names::table($table);
        return array_map(fn (array $row): array => self::withoutDerived($table, $row), $this->quietly(fn (): array => $this->db->all('SELECT * FROM {' . $table . '} WHERE ' . $whereSql, $params)));
    }

    /**
     * A row without its derived columns (DERIVED).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function withoutDerived(string $table, array $row): array
    {
        if (isset(self::DERIVED[$table])) {
            unset($row[self::DERIVED[$table]]);
        }

        return $row;
    }

    /**
     * Records the change of rows: $before are the rows before the write (empty for an insert), $after is looked up by their
     * keys now (or by $insertedKey for an insert).
     *
     * @param list<array<string, mixed>> $before
     * @param array<string, mixed>|null $insertedKey
     */
    public function record(string $table, array $before, ?array $insertedKey = null): void
    {
        $table = Names::table($table); // the undo, the bookkeeping rule below and the key lookup know the table by today's name
        $this->quietly(function () use ($table, $before, $insertedKey): void {
            $keyColumns = self::primaryKey($this->db, $table);
            if ($keyColumns === []) {
                $this->untracked($table, 'a table without a primary key');

                return;
            }
            $targets = $insertedKey !== null ? [[$insertedKey, null]] : array_map(fn (array $row): array => [array_intersect_key($row, array_flip($keyColumns)), $row], $before);
            foreach ($targets as [$key, $old]) {
                if (count($key) !== count($keyColumns)) {
                    $this->untracked($table, 'a row without its full key');

                    continue;
                }
                if ($table === 'nastaveni' && preg_match(self::BOOKKEEPING, (string) ($key['promenna'] ?? '')) === 1) {
                    continue;
                }
                $new = $this->db->one('SELECT * FROM {' . $table . '} WHERE ' . self::condition(array_keys($key)), array_values($key));
                $new = $new === null ? null : self::withoutDerived($table, $new);
                if ($old === $new) {
                    continue; // nothing changed (an update to the same values)
                }
                $this->db->insert('agent_journal', ['session_id' => $this->session, 'call_no' => $this->call, 'tool' => $this->tool, 'tbl' => $table,
                    'row_key' => (string) json_encode($key, JSON_UNESCAPED_UNICODE), 'before_row' => $old === null ? null : (string) json_encode($old, JSON_UNESCAPED_UNICODE),
                    'after_row' => $new === null ? null : (string) json_encode($new, JSON_UNESCAPED_UNICODE), 'created_at' => Clock::now()]);
            }
        });
    }

    /**
     * A row inserted by Core\Db::insert(): its key is the auto-increment id, or the key columns from the inserted data.
     *
     * @param array<string, mixed> $data
     */
    public function inserted(string $table, array $data, int $id): void
    {
        $table = Names::table($table);
        $keyColumns = $this->quietly(fn (): array => self::primaryKey($this->db, $table));
        $key = count($keyColumns) === 1 && $id > 0 ? [$keyColumns[0] => $id] : array_intersect_key($data, array_flip($keyColumns));
        $this->record($table, [], $key);
    }

    /** A write the journal cannot follow – named in the session and in the undo result. */
    public function untracked(string $table, string $why): void
    {
        $table = Names::table($table);
        $this->quietly(fn (): int => $this->db->insert('agent_journal', ['session_id' => $this->session, 'call_no' => $this->call, 'tool' => $this->tool, 'tbl' => $table,
            'row_key' => '', 'before_row' => null, 'after_row' => null, 'untracked' => mb_substr($why, 0, 120), 'created_at' => Clock::now()]));
    }

    /**
     * A raw statement given to Core\Db::run(): UPDATE/DELETE with a WHERE is repeated as a SELECT to find its rows; an
     * INSERT … ON DUPLICATE KEY UPDATE with the full primary or unique key in its columns is followed by that key. Returns
     * a closure to call after the statement ran, or null when there is nothing to journal.
     *
     * @param array<int|string, scalar|null> $params
     */
    public function aroundRaw(string $sql, array $params): ?\Closure
    {
        if ($this->busy || preg_match('/^\s*(UPDATE|DELETE\s+FROM|INSERT\s+INTO|REPLACE\s+INTO)\s+\{([a-z0-9_]+)\}/i', $sql, $m) !== 1 || !self::journaled($table = Names::table($m[2]))) {
            return null;
        }
        $verb = strtoupper(substr(ltrim($m[1]), 0, 6));
        if (($verb === 'UPDATE' || $verb === 'DELETE') && array_is_list($params) && preg_match('/\sWHERE\s(.+)$/is', $sql, $w) === 1 && stripos($w[1], 'SELECT') === false) {
            $whereSql = (string) preg_replace('/\s+(ORDER\s+BY|LIMIT)\s.*$/is', '', $w[1]);
            $count = substr_count($whereSql, '?');
            $before = $this->rowsWhere($table, $whereSql, $count > 0 ? array_slice($params, -$count) : []);

            return fn () => $this->record($table, $before);
        }
        if ($verb === 'INSERT' && array_is_list($params) && preg_match('/^\s*INSERT\s+INTO\s+\{[a-z0-9_]+\}\s*\(([^)]+)\)\s*VALUES\s*\(([^)]*)\)\s*ON\s+DUPLICATE/is', $sql, $i) === 1) {
            $columns = array_map(fn (string $c): string => trim($c, " `\t\n"), explode(',', $i[1]));
            if (count($columns) === count($params)) {
                $values = array_combine($columns, $params);
                foreach ($this->quietly(fn (): array => self::uniqueKeys($this->db, $table)) as $key) {
                    if (array_diff($key, $columns) === []) {
                        $where = array_intersect_key($values, array_flip($key));
                        $before = $this->rowsWhere($table, self::condition(array_keys($where)), array_values($where));
                        $primary = self::primaryKey($this->db, $table);

                        return fn () => $before !== [] ? $this->record($table, $before) : $this->record($table, [], array_intersect_key(
                            (array) $this->quietly(fn (): ?array => $this->db->one('SELECT * FROM {' . $table . '} WHERE ' . self::condition(array_keys($where)), array_values($where))),
                            array_flip($primary)));
                    }
                }
            }
        }

        return fn () => $this->untracked($table, strtolower($verb) . ' that cannot be followed row by row');
    }

    /* ---------- sessions and undo ---------- */

    /** @return list<array<string, mixed>> the newest sessions with their counts */
    public static function sessions(Db $db, int $limit = 50): array
    {
        return $db->all('SELECT s.*, (SELECT COUNT(*) FROM {agent_journal} j WHERE j.session_id = s.id AND j.untracked IS NULL AND ' . self::SITE_ROWS . ') AS rows_changed,
            (SELECT COUNT(*) FROM {agent_journal} j WHERE j.session_id = s.id AND j.untracked IS NOT NULL) AS rows_untracked,
            IF(s.undone_at IS NULL, 0, ' . self::LEFT . ') AS rows_left,
            (SELECT GROUP_CONCAT(DISTINCT j.tool ORDER BY j.tool SEPARATOR \', \') FROM {agent_journal} j WHERE j.session_id = s.id) AS tools
            FROM {agent_sessions} s ORDER BY s.id DESC LIMIT ' . max(1, min(200, $limit)));
    }

    /**
     * What undoing these sessions – the newest first, each without $force – would put back and what would stay, because somebody
     * changed or published it since or newer content depends on it (4.4.0). Changes nothing. One row is read at a time: builds
     * may be large. An address taken by another row meanwhile shows only in the undo itself.
     *
     * @param list<int> $sessions
     * @return array<int, array{content: bool, back: array<string, array{table: string, key: array<string, mixed>, last: int, row: array<string, mixed>, created: bool}>, stays: array<string, array{table: string, key: array<string, mixed>, last: int, row: array<string, mixed>, created: bool}>}>
     *         session => its rows by rowName(); content = something else than versions would go back; last = the last journal
     *         entry; row = the short columns of the record, for its name
     */
    public static function undoPlan(Db $db, array $sessions): array
    {
        rsort($sessions);
        $plan = $was = [];
        $journal = fn (string $column, int $id): ?array => ($json = $db->value('SELECT ' . $column . ' FROM {agent_journal} WHERE id = ?', [$id])) === null ? null : (array) json_decode((string) $json, true);
        $short = fn (?array $row): array => array_filter($row ?? [], fn (mixed $v): bool => strlen((string) $v) <= 1000);
        foreach ($sessions as $session) {
            $plan[$session] = ['content' => false, 'back' => [], 'stays' => []];
            foreach ($db->all('SELECT j.tbl, j.row_key, MIN(j.id) AS first, MAX(j.id) AS last FROM {agent_journal} j WHERE j.session_id = ? AND j.untracked IS NULL AND j.call_no > 0 AND ' . self::SITE_ROWS . ' GROUP BY j.tbl, j.row_key ORDER BY first', [$session]) as $e) {
                [$table, $key] = [(string) $e['tbl'], (array) json_decode((string) $e['row_key'], true)];
                $id = self::rowName($table, $key);
                $now = isset($was[$id]) ? $journal('before_row', $was[$id]) : $db->one('SELECT * FROM {' . $table . '} WHERE ' . self::condition(array_keys($key)), array_values($key));
                $before = $journal('before_row', (int) $e['first']);
                $after = $journal('after_row', (int) $e['last']);
                if ($table === 'media' && $before !== null && $now === null && !Files::stillOnDisk((string) ($before['obr_poloha'] ?? ''))) {
                    continue; // the file is deleted for good: it neither goes back nor stays
                }
                $back = self::same($now, $after, $table);
                $plan[$session][$back ? 'back' : 'stays'][$id] = ['table' => $table, 'key' => $key, 'last' => (int) $e['last'], 'row' => $short($back ? $before ?? $after : $now ?? $before ?? $after), 'created' => $before === null];
                if ($back) {
                    $was[$id] = (int) $e['first'];
                }
            }
            // a created record stays when something that stays depends on it – again and again, a subcategory keeps its parent
            do {
                $kept = array_filter($plan[$session]['back'], fn (array $row): bool => $row['created'] && isset(self::DEPENDENTS[$row['table']]) && self::isNeeded($db, $row, $was));
                foreach ($kept as $id => $row) {
                    unset($plan[$session]['back'][$id], $was[$id]);
                    $plan[$session]['stays'][$id] = $row;
                }
            } while ($kept !== []);
            $plan[$session]['content'] = self::hasContent($plan[$session]['back'], $plan[$session]['stays']);
        }

        return $plan;
    }

    /**
     * Would something that depends on a created record be left after the undo? The name of a category goes with the category.
     *
     * @param array{table: string, key: array<string, mixed>} $row
     * @param array<string, int> $back the rows that go back, by rowName()
     */
    private static function isNeeded(Db $db, array $row, array $back): bool
    {
        $dependents = self::DEPENDENTS[$row['table']];
        $id = (int) $row['key'][array_shift($dependents)];
        if ($row['table'] === 'collection_category_texts' && !isset($back[self::rowName('collection_categories', ['id' => $id])])) {
            return false; // a translation added to an older category
        }
        foreach ($dependents as [$table, $column]) {
            $columns = self::primaryKey($db, $table);
            foreach ($db->all('SELECT ' . implode(', ', array_map(Db::quoteName(...), $columns)) . ' FROM {' . $table . '} WHERE ' . $column . ' = ?', [$id]) as $dependent) {
                if (!isset($back[self::rowName($table, $dependent)])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** One name for a row, however its key was written. @param array<string, mixed> $key */
    private static function rowName(string $table, array $key): string
    {
        ksort($key);

        return $table . '|' . json_encode(array_map(strval(...), $key), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Is there any content among the rows that went back? A version is none, nor is a tag or category of a record that stays.
     *
     * @param array<array{table: string, key: array<string, mixed>}> $back
     * @param array<array{table: string, key: array<string, mixed>}> $stays
     */
    private static function hasContent(array $back, array $stays): bool
    {
        foreach ($back as $row) {
            if (preg_match(self::FOLLOWING, $row['table']) === 1) {
                continue;
            }
            [$table, $column] = self::LINKS[$row['table']] ?? ['', ''];
            if ($table === '' || array_filter($stays, fn (array $s): bool => $s['table'] === $table && (int) $s['key'][$column] === (int) $row['key'][$column]) === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Takes a session back. Returns what happened: rows restored, rows of the session deleted, conflicts left alone (with
     * table and key) and writes it could not follow. 4.1.7: an undone session can be undone again with $force – only the rows
     * the undo before left; an undo that put nothing back leaves the session as it was.
     *
     * @return array{restored: int, removed: int, conflicts: list<array{table: string, key: array<string, mixed>, reason: string}>, untracked: list<string>, undone: bool, left: int, gone: list<array<string, mixed>>} gone (4.3.3, the administration only): the keys of Media rows whose file is deleted for good
     */
    public static function undo(App $app, int $sessionId, bool $force = false): array
    {
        $db = $app->db();
        $session = $db->one('SELECT s.*, ' . self::LEFT . ' AS rows_left FROM {agent_sessions} s WHERE s.id = ?', [$sessionId]) ?? throw new \InvalidArgumentException('The session does not exist.');
        if ($session['undone_at'] !== null && (!$force || (int) $session['rows_left'] === 0)) {
            throw new \DomainException('This session was already undone.');
        }
        $entries = $db->all('SELECT * FROM {agent_journal} WHERE session_id = ?' . ($session['undone_at'] !== null ? ' AND call_no > 0' : '') . ' ORDER BY id', [$sessionId]);
        // 4.3.3: the requests the session answered stay with their conversation; [id => when the session finished it, null: it only wrote there or declined it]
        $requests = [];
        foreach ($entries as $i => $e) {
            if (!in_array($e['tbl'], self::CONVERSATION, true)) {
                continue;
            }
            $after = (array) json_decode((string) ($e['after_row'] ?? $e['before_row']), true);
            $id = (int) ($after[$e['tbl'] === 'requests' ? 'id' : 'request_id'] ?? 0);
            if ($id > 0 && $e['untracked'] === null) {
                $requests[$id] ??= null;
                if ($e['tbl'] === 'requests' && ($after['status'] ?? '') !== 'done') {
                    $requests[$id] = null;
                } elseif ($e['tbl'] === 'requests' && (((array) json_decode((string) $e['before_row'], true))['status'] ?? '') !== 'done') {
                    $requests[$id] = (string) ($after['done_at'] ?? '');
                }
            }
            unset($entries[$i]);
        }
        $untracked = array_values(array_unique(array_map(fn (array $e): string => $e['tbl'] . ': ' . $e['untracked'] . ' (' . $e['tool'] . ')',
            array_filter($entries, fn (array $e): bool => $e['untracked'] !== null))));
        // per row: the state before the session (the first entry) and after it (the last one), in the order they were first touched
        $rows = [];
        foreach ($entries as $e) {
            if ($e['untracked'] !== null) {
                continue;
            }
            $id = $e['tbl'] . '|' . $e['row_key'];
            $rows[$id] ??= ['table' => $e['tbl'], 'key' => (array) json_decode((string) $e['row_key'], true), 'before' => $e['before_row']];
            $rows[$id]['after'] = $e['after_row'];
            $rows[$id]['tool'] = $e['tool'];
        }
        $handled = array_column($entries, 'id', 'id'); // entry ids, without those of the rows left as they are
        $result = ['restored' => 0, 'removed' => 0, 'conflicts' => [], 'untracked' => $untracked, 'undone' => false, 'left' => 0, 'gone' => []];
        // 3.53 (A4): a restored page, item or news item gets its search text emptied – the job makes it from the restored
        // content (the column of pages and items exists from migration 0141, that of news always did)
        $derived = SearchIndex::ready($app->settings()) ? self::DERIVED : ['novinky' => 'hledani'];
        $components = []; // 3.53 (B5): a restored or removed component changes the text of the pages that use it
        $collections = []; // 3.53: restored fields of a collection change the text of its items – [idk, fields now, fields restored]
        // 4.1.5: one row back to its state before the session. It is found and written by its primary key only – an upsert would
        // overwrite another row that got its address (a second unique key) meanwhile. The database refuses such a write.
        $back = []; // the rows that went back
        $putBack = function (Db $db, array $row) use ($force, $derived, &$result, &$components, &$collections, &$back): void {
            $current = $db->one('SELECT * FROM {' . $row['table'] . '} WHERE ' . self::condition(array_keys($row['key'])), array_values($row['key']));
            $expected = $row['after'] !== null ? json_decode((string) $row['after'], true) : null;
            if (!$force && !self::same($current, $expected, $row['table'])) {
                $result['conflicts'][] = ['table' => $row['table'], 'key' => $row['key'], 'reason' => self::CHANGED];

                return;
            }
            $before = $row['before'] !== null ? self::withoutDerived($row['table'], (array) json_decode((string) $row['before'], true)) : null; // a journal before 3.53 has it
            if ($row['table'] === 'media' && $before !== null && $current === null && !Files::stillOnDisk((string) ($before['obr_poloha'] ?? ''))) {
                $result['untracked'][] = 'media: ' . self::FILE_GONE . ' (' . $row['tool'] . ')'; // 4.1.5: Media would list a file that is gone
                $result['gone'][] = $row['key'];

                return;
            }
            if ($before === null) {
                if ($current !== null) {
                    $db->delete($row['table'], $row['key']);
                    $result['removed']++;
                }
            } else {
                if (isset($derived[$row['table']])) {
                    $before[$derived[$row['table']]] = null;
                }
                if ($current === null) {
                    $db->insert($row['table'], $before);
                } elseif (($values = self::withoutStamps($row['table'], array_diff_key($before, $row['key']))) !== []) {
                    $db->update($row['table'], $values, $row['key']);
                }
                $result['restored']++;
            }
            if ($row['table'] === 'komponenty' && isset($row['key']['idm'])) {
                $components[] = (int) $row['key']['idm'];
            }
            if ($row['table'] === 'kolekce' && isset($row['key']['idk'])) {
                $fields = fn (?array $r): array => array_values(array_filter((array) (json_decode((string) ($r['pole'] ?? ''), true) ?: []), 'is_array'));
                $collections[] = [(int) $row['key']['idk'], $fields($current), $fields($before)];
            }
            $back[] = ['table' => $row['table'], 'key' => $row['key']];
        };
        // 4.1.5: rows of the session that would take other content with them
        $inUse = function (array $row) use ($db, $rows): bool {
            if ($row['before'] !== null || !isset(self::DEPENDENTS[$row['table']])) {
                return false;
            }
            $dependents = self::DEPENDENTS[$row['table']];
            $id = (int) $row['key'][array_shift($dependents)];
            if ($row['table'] === 'collection_category_texts' && array_filter($rows, fn (array $r): bool => $r['table'] === 'collection_categories' && $r['before'] === null && (int) $r['key']['id'] === $id) === []) {
                return false; // a translation added to an older category
            }
            foreach ($dependents as [$table, $column]) {
                if ($db->value('SELECT 1 FROM {' . $table . '} WHERE ' . $column . ' = ? LIMIT 1', [$id]) !== null) {
                    return true;
                }
            }

            return false;
        };
        $db->transaction(function (Db $db) use ($rows, $putBack, $inUse, &$result): void {
            // a refused row is tried again while others move: a row of the same session may still hold its address. What stays
            // refused is left as it is and reported (InnoDB takes back only the refused statement, not the transaction)
            $left = array_reverse($rows);
            do {
                $tried = count($left);
                $refused = [];
                foreach ($left as $row) {
                    if ($inUse($row)) {
                        $refused[] = $row + ['reason' => self::IN_USE];
                        continue;
                    }
                    try {
                        $putBack($db, $row);
                    } catch (\PDOException $e) {
                        if ((string) $e->getCode() !== '23000') {
                            throw $e;
                        }
                        $refused[] = $row + ['reason' => (int) ($e->errorInfo[1] ?? 0) === 1062 ? self::ADDRESS_TAKEN : self::IN_USE];
                    }
                }
                $left = array_map(fn (array $row): array => array_diff_key($row, ['reason' => true]), $refused);
            } while ($left !== [] && count($left) < $tried);
            foreach ($refused as $row) {
                $result['conflicts'][] = ['table' => $row['table'], 'key' => $row['key'], 'reason' => $row['reason']];
            }
        });
        $result['untracked'] = array_values(array_unique($result['untracked'])); // sessions since 4.1.5 carry the note of a deleted file themselves
        foreach (array_unique($components) as $idm) {
            SearchIndex::componentChanged($db, $idm);
        }
        foreach ($collections as [$idk, $now, $restored]) {
            SearchIndex::fieldsChanged($db, $idk, $now, $restored); // the raw restore bypassed Builder\Collections::update
        }
        $name = fn (string $table, array $key): string => $table . '|' . json_encode($key, JSON_UNESCAPED_UNICODE);
        $left = array_flip(array_map(fn (array $c): string => $name($c['table'], $c['key']), $result['conflicts']));
        foreach ($entries as $e) {
            if ($e['untracked'] === null && isset($left[$name($e['tbl'], (array) json_decode((string) $e['row_key'], true))])) {
                unset($handled[$e['id']]);
            }
        }
        $result['left'] = count($left);
        if ($handled === [] && $left !== []) {
            return $result;
        }
        foreach (array_chunk(array_values($handled), 500) as $ids) {
            $db->run('UPDATE {agent_journal} SET call_no = 0 WHERE id IN (' . implode(',', array_map(intval(...), $ids)) . ')');
        }
        $user = $app->auth()->user();
        $name = (string) ($user['jmeno'] ?? '') ?: (string) ($user['user'] ?? '');
        if (self::hasContent($back, $result['conflicts'])) { // an undo that took back nothing, or only old versions, changes nothing about the requests
            // what undo cannot follow stayed too – but not the old versions, which the site trims by itself with every change
            Requests::sessionUndone($app, $requests, $sessionId, $name, $left !== []
                || $db->value("SELECT 1 FROM {agent_journal} j WHERE j.session_id = ? AND j.untracked IS NOT NULL AND j.tbl NOT REGEXP '(revize|versions|history)$' LIMIT 1", [$sessionId]) !== null);
        }
        $db->update('agent_sessions', ['undone_at' => Clock::now(), 'undone_by' => mb_substr($name, 0, 100)], ['id' => $sessionId]);
        $result['undone'] = true;
        \Kaleta\Core\PageCache::clear();
        \Kaleta\Core\ChangeLog::write($app, 'changelog', 'undo_session', '#' . $sessionId . ' ' . $session['connection'] . ': ' . $result['restored'] . '/' . $result['removed'] . '/' . count($result['conflicts']));
        Events::record($db, 'claude.session_undone', 'info', t('A Claude session was undone: %d rows restored, %d removed, %d left as they are.', $result['restored'], $result['removed'], count($result['conflicts'])),
            ['session' => $sessionId, 'restored' => $result['restored'], 'removed' => $result['removed'], 'conflicts' => count($result['conflicts'])]);

        return $result;
    }

    /**
     * Forgets an e-mail address in the journal (3.3.2, Core\PersonalData::erase): every entry of a personal-data table that
     * names it loses its rows and becomes an untracked write, so the session still says something was there but undo
     * cannot write it back and nobody can read it from the journal. Returns how many entries were redacted.
     */
    public static function forget(Db $db, string $email): int
    {
        $like = '%' . addcslashes(mb_strtolower($email), '%_\\') . '%';
        try {
            return $db->run("UPDATE {agent_journal} SET row_key = '', before_row = NULL, after_row = NULL, untracked = 'personal data erased on request' WHERE tbl IN ("
                . implode(',', array_fill(0, count(self::PERSONAL_TABLES), '?')) . ') AND (LOWER(before_row) LIKE ? OR LOWER(after_row) LIKE ?)', [...self::PERSONAL_TABLES, $like, $like])->rowCount();
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0; // before the 2.17 migration
        }
    }

    /** Deletes journal entries and sessions older than JOURNAL_DAYS (a daily job). */
    public static function purge(Db $db): string
    {
        $before = Clock::toDb(time() - self::JOURNAL_DAYS * 86400);
        $n = $db->run('DELETE FROM {agent_sessions} WHERE last_at < ?', [$before])->rowCount();

        return 'sessions removed ' . $n;
    }

    /** Two rows equal by value (the database gives strings; a JSON round trip may give numbers), apart from what the site stamps in $table. */
    public static function same(?array $a, ?array $b, string $table = ''): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        [$a, $b] = [self::withoutStamps($table, $a), self::withoutStamps($table, $b)];
        // without the derived search text on both sides (3.53, A4): the job fills it after a session, and journals written
        // before 3.53 still carry it – neither is a change by a person
        unset($a['hledani'], $b['hledani']);
        $norm = fn (array $r): array => array_map(fn (mixed $v): ?string => $v === null ? null : (string) $v, $r);

        return $norm($a) == $norm($b);
    }

    /** @param list<string> $columns */
    private static function condition(array $columns): string
    {
        return implode(' AND ', array_map(fn (string $c): string => '`' . str_replace('`', '', $c) . '` = ?', $columns));
    }

    /** @return list<string> */
    private static function primaryKey(Db $db, string $table): array
    {
        return self::$keys[$table] ??= array_map(fn (mixed $c): string => (string) $c, array_column($db->all("SHOW KEYS FROM {" . $table . "} WHERE Key_name = 'PRIMARY'"), 'Column_name'));
    }

    /** The primary key and every unique key, each as its columns. @return list<list<string>> */
    private static function uniqueKeys(Db $db, string $table): array
    {
        $keys = [];
        foreach ($db->all('SHOW KEYS FROM {' . $table . '} WHERE Non_unique = 0') as $k) {
            $keys[(string) $k['Key_name']][(int) $k['Seq_in_index']] = (string) $k['Column_name'];
        }

        return array_values(array_map(fn (array $c): array => array_values($c), $keys));
    }

    /** Runs the journal's own queries without journaling them. */
    private function quietly(callable $fn): mixed
    {
        $journal = $this->db->journal;
        $this->db->journal = null;
        $this->busy = true;
        try {
            return $fn();
        } finally {
            $this->busy = false;
            $this->db->journal = $journal;
        }
    }
}
