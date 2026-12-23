<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Build;
use Kaleta\Builder\CollectionCategories;
use Kaleta\Builder\Collections;
use Kaleta\Builder\SiteParts;
use Kaleta\Core\AgentJournal;
use Kaleta\Core\App;
use Kaleta\Core\Auth;
use Kaleta\Core\Clock;
use Kaleta\Core\Db;
use Kaleta\Core\Diff;
use Kaleta\Core\Facts;
use Kaleta\Core\Hours;
use Kaleta\Core\Look;
use Kaleta\Core\Preview;
use Kaleta\Core\PublishOne;
use Kaleta\Core\SearchIndex;
use Kaleta\Core\UntouchedDrafts;

/**
 * What Claude changed for one request (4.4.0): the rows of the undo journal (AgentJournal) between the start and the finish of
 * the request, folded to one row per record and told in words – what is on the website already, what is a draft and what
 * publishing it will do. Reads only; publishing is Core\PublishOne, the screen is the detail of a request. It is here and not in
 * Core because it needs the builder and the names of JournalNames (docs/design/code-layers.md), and only the administration shows it.
 *
 *  - The journal has no request number. The work belongs to the request only when one connection both started and finished it and
 *    worked on no other request between; otherwise the list is the whole Claude session, and says so (turns()).
 *  - A request finished more than once shows its last turn, and what still waits from the turns before it.
 *  - The group follows the state of the record now, not what the tool did: a draft somebody published since is on the website.
 *  - A draft is compared with what visitors see, because the whole draft is what gets published – also a colleague's part of it.
 *  - Who may not open the section of a record gets its kind and nothing else – no name, no value, no link.
 */
final class RequestChanges
{
    /** The longest value of a row. */
    private const int LENGTH = 300;

    /** How many records are read at once: their builds may be large, so never all of a long session. */
    private const int BATCH = 5;

    /** How long the signed preview of a hidden collection item works (minutes) – as the previews Claude gets. */
    private const int PREVIEW_MINUTES = 60;

    /**
     * Records with a row of their own: table => [kind, the section that opens it ('admin' = administrators only), the fields
     * told by name: column => label]. What else changed in a record is not told in detail, but the row is there.
     */
    private const array RECORDS = [
        'stranky' => ['page', 'pages', ['titulek' => 'Title', 'text' => 'Text', 'popis' => 'Description', 'seo_titulek' => 'Search engine title', 'obrazek' => 'Image']],
        'novinky' => ['news', 'news', ['titulek' => 'Title', 'uvod' => 'Lead', 'text' => 'Text', 'seo_titulek' => 'Search engine title', 'seo_popis' => 'Description', 'obrazek' => 'Image', 'datum' => 'Publish date']],
        'kolekce_polozky' => ['item', 'collections', ['nazev' => 'Name', 'data' => '', 'popis' => 'Description', 'seo_titulek' => 'Search engine title', 'obrazek' => 'Image']],
        'hours_exceptions' => ['hours', 'business', []],
        'casti' => ['part', Auth::APPEARANCE_AREA, []],
        'popupy' => ['popup', Auth::APPEARANCE_AREA, ['nazev' => 'Name']],
        'komponenty' => ['component', Auth::APPEARANCE_AREA, ['nazev' => 'Name']],
        'kolekce' => ['collection', 'admin', ['nazev' => 'Name']],
        'kolekce_sablony' => ['collection', 'admin', []],
        'collection_category_templates' => ['collection', 'admin', []],
        'collection_categories' => ['category', 'collections', ['image' => 'Image']],
        'collection_category_texts' => ['category', 'collections', ['name' => 'Name', 'description' => 'Description']],
        'kategorie' => ['news_category', 'categories', ['nazev' => 'Name', 'popis' => 'Description']],
        'menu' => ['menu', Auth::APPEARANCE_AREA, []],
        'tridy' => ['look', 'admin', []],
        'facts' => ['fact', 'business', ['value' => 'Value']],
        'presmerovani' => ['redirect', 'admin', ['na_adresu' => 'Address']],
        'media' => ['file', 'media', ['nazev' => 'Name', 'popis' => 'Description']],
        'newsletters' => ['newsletter', 'newsletters', ['subject' => 'Title', 'intro' => 'Text']],
        'nastaveni' => ['settings', 'admin', []],
    ];

    /** Records named like another table's: a template goes by its collection, a category by its texts. */
    private const array TITLES = ['kolekce_sablony' => 'kolekce', 'collection_category_templates' => 'kolekce', 'collection_categories' => 'collection_category_texts'];

    /** Rows that say something about another record: table => [its table, the key column of both]. */
    private const array BELONGS_TO = ['novinky_stitky' => ['novinky', 'idc'], 'collection_item_categories' => ['kolekce_polozky', 'idp']];

    /** What visitors never see – named under the list, without a row. */
    private const array ASIDE = ['stitky', 'sekce', 'blueprints', 'notebook', 'media_slozky', 'social_drafts', 'draft_comments'];

    /** Versions, histories, autosaves and the conversation itself: they only follow a change named elsewhere. */
    private const array SILENT = ['novinky_revize', 'novinky_koncepty', 'media_pouziti', 'stranky_revize', 'stavba_revize', 'document_versions', 'look_versions', 'fact_history', 'requests', 'request_messages'];

    /** Columns that say when, by whom or where in the process a record is – no change of what it says. */
    private const array BOOKKEEPING = ['zmeneno', 'zmenil', 'updated_at', 'aktualizovano', 'hledani', 'show_on_publish', 'preklad_z', 'zobrazeni', 'zavreni', 'konverze', 'source_norm', 'pocet', 'barva'];

    /** The columns publishing itself changes – a draft published since was not edited. */
    private const array PUBLISHING = ['zobrazit', 'visible', 'zverejnit_od', 'proposed', 'staged_at', 'aktivni', 'stavba', 'stavba_koncept'];

    /** The order of the public rows: what is gone or moved first. */
    private const array ORDER = ['deleted' => 0, 'trashed' => 1, 'address' => 2];

    private readonly Db $db;

    /** @var array<int, array<string, mixed>|null> collections by id */
    private array $collections = [];

    private function __construct(private readonly App $app)
    {
        $this->db = $app->db();
    }

    /**
     * The changes of a request as the signed-in person may see them.
     *
     * scope: request = between its start and its finish; session = the whole sessions in which Claude worked on it (the list may
     * hold other work); none = the journal knows nothing of it. A row's title says what it is and its name (Page “Price list”),
     * without a name when the person may not open it. does = what publishing will do (drafts only): live, hidden (the page stays
     * hidden), scheduled (at), elsewhere (published on its own screen, edit). A row without a fingerprint is nothing to tick.
     * name and type = the title apart (name is empty when there is none to show).
     * waits = a person still has to do something with the draft; false for one that appears by itself at its date.
     * shows = hidden categories that appear together with a collection item.
     * state = for a page, what else publishing it does (PublishOne::pageState) – sent and compared with the fingerprint.
     *
     * @param array<string, mixed> $request from Requests::get()
     * @return array{scope: 'request'|'session'|'none', public: list<array<string, mixed>>, drafts: list<array<string, mixed>>, note: list<string>, sessions: list<int>}
     *         a row: array{kind: string, id: int, title: string, name: string, type: string, what: 'deleted'|'trashed'|'address'|'created'|'changed'|'draft', before: string, after: string, does: 'live'|'hidden'|'scheduled'|'elsewhere'|'',
     *         at: ?string, fingerprint: ?string, state: string, older: bool, since: bool, may_open: bool, may_publish: bool, waits: bool, preview: ?string, live: ?string, edit: string, shows: list<string>}
     */
    public static function of(App $app, array $request): array
    {
        return (new self($app))->list($request);
    }

    /** @param array<string, mixed> $request @return array{scope: 'request'|'session'|'none', public: list<array<string, mixed>>, drafts: list<array<string, mixed>>, note: list<string>, sessions: list<int>} */
    private function list(array $request): array
    {
        $note = [t('Work with enquiries, contacts, bookings, quotes and internal files is not recorded here.')];
        $turns = self::turns($this->statusRows((string) ($request['created_at'] ?? '')), (int) $request['id']);
        if ($turns === []) {
            $finished = (string) ($request['done_at'] ?? '');
            if ($finished !== '' && $finished < Clock::at('-' . AgentJournal::JOURNAL_DAYS . ' days')) {
                $note[] = t('The record of changes is kept for %d days. What Claude did is in its note and links.', AgentJournal::JOURNAL_DAYS);
            }

            return ['scope' => 'none', 'public' => [], 'drafts' => [], 'note' => $note, 'sessions' => []];
        }
        $note[] = t('The list may also hold other work Claude did at that time.'); // two chats over one connection cannot be told apart
        $earlier = $scopes = $sessions = [];
        $last = ['records' => [], 'notes' => []];
        foreach ($turns as $n => $turn) {
            if ($turn['scope'] === 'request') {
                // one connection has one session at a time, so its sessions between the two are the following ones
                $turn['sessions'] = array_map(intval(...), array_column($this->db->all('SELECT id FROM {agent_sessions} WHERE connection = ? AND id BETWEEN ? AND ? ORDER BY id',
                    [$turn['connection'], min($turn['sessions']), max($turn['sessions'])]), 'id'));
            }
            $sessions = [...$sessions, ...$turn['sessions']];
            $last = $this->records($turn);
            if ($n < count($turns) - 1) {
                $earlier = self::joined($earlier, $last['records']);
                $scopes += array_fill_keys($turn['scope'] === 'session' ? array_keys($last['records']) : [], true);
            }
        }
        $sessions = array_values(array_unique($sessions));
        sort($sessions);
        $scope = $turns[count($turns) - 1]['scope'];
        $whole = self::categoriesOnce(self::joined($earlier, $last['records']));
        $rows = ['public' => [], 'drafts' => []];
        // a draft from an earlier turn, from where that turn began: Claude's own work on it is nothing "from before this request"
        foreach ($this->rowsOf(array_intersect_key($whole, $earlier)) as $name => $told) {
            if (isset($told['drafts']) && ($told['drafts']['waits'] || isset($last['records'][$name]))) {
                $rows['drafts'][] = $told['drafts'];
                $scope = isset($scopes[$name]) ? 'session' : $scope;
            }
        }
        foreach ($this->rowsOf(self::categoriesOnce($last['records'])) as $name => $told) {
            if (isset($told['public'])) {
                $rows['public'][] = $told['public'];
            }
            if (isset($told['drafts'], $whole[$name]) && !isset($earlier[$name])) {
                $rows['drafts'][] = $told['drafts'];
            }
        }
        $public = self::oneLook($rows['public']);
        // an address moved by Claude is told by its record, not once more by the redirect the site made for it
        $moved = array_column(array_filter($public, fn (array $r): bool => $r['what'] === 'address'), 'from');
        $public = array_values(array_filter($public, fn (array $r): bool => $r['kind'] !== 'redirect' || $r['what'] !== 'created' || !in_array($r['from'], $moved, true)));
        usort($public, fn (array $a, array $b): int => (self::ORDER[$a['what']] ?? 9) <=> (self::ORDER[$b['what']] ?? 9));
        $clean = fn (array $r): array => array_diff_key($r, ['from' => 1]);

        return ['scope' => $scope, 'public' => array_map($clean, $public), 'drafts' => array_map($clean, self::oneLook($rows['drafts'])),
            'note' => [...$note, ...$last['notes']], 'sessions' => $sessions];
    }

    /**
     * The rows of the records, a few records at a time.
     *
     * @param array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}> $records
     * @return array<string, array<'public'|'drafts', array<string, mixed>>>
     */
    private function rowsOf(array $records): array
    {
        $out = [];
        foreach (array_chunk($records, self::BATCH, true) as $batch) {
            foreach ($this->read($batch) as $name => $record) {
                $out[$name] = $this->rows($record);
            }
        }

        return $out;
    }

    /**
     * The records of two turns as one: the first row of the older one, the last row of the newer one.
     *
     * @param array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}> $older
     * @param array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}> $newer
     * @return array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}>
     */
    private static function joined(array $older, array $newer): array
    {
        foreach ($newer as $name => $record) {
            $was = $older[$name] ?? $record;
            $older[$name] = ['first' => $was['first'] ?: $record['first'], 'last' => $record['last'] ?: $was['last'], 'linked' => $was['linked'] || $record['linked']] + $record;
        }

        return $older;
    }

    /**
     * A category is told by its texts; its own row (the picture, the order) only when they did not change.
     *
     * @param array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}> $records
     * @return array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}>
     */
    private static function categoriesOnce(array $records): array
    {
        foreach ($records as $record) {
            if ($record['table'] === 'collection_category_texts') {
                unset($records[JournalNames::id('collection_categories', ['id' => $record['key']['category_id']])]);
            }
        }

        return $records;
    }

    /* ---------- which journal rows belong to the request ---------- */

    /** Every write of a status or a note of any request, oldest first – only in the sessions that ran since this request exists. @return list<array<string, mixed>> */
    private function statusRows(string $since): array
    {
        // the ids first: a query that names before_row or after_row reads these large texts of every row it looks at, not only of the requests
        $ids = array_column($this->db->all("SELECT j.id FROM {agent_journal} j JOIN {agent_sessions} s ON s.id = j.session_id
            WHERE GREATEST(s.started_at, s.last_at) >= ? AND j.tbl = 'requests' AND j.untracked IS NULL", [$since ?: '2000-01-01']), 'id');

        return $ids === [] ? [] : array_map(fn (array $r): array => ['request' => (int) (((array) json_decode((string) $r['row_key'], true))['id'] ?? 0)] + $r,
            $this->db->all("SELECT j.id, j.session_id, j.call_no, j.row_key, s.connection, JSON_UNQUOTE(JSON_EXTRACT(j.before_row, '$.status')) AS was, JSON_UNQUOTE(JSON_EXTRACT(j.after_row, '$.status')) AS now
                FROM {agent_journal} j JOIN {agent_sessions} s ON s.id = j.session_id WHERE j.id IN (" . implode(', ', array_map(intval(...), $ids)) . ') ORDER BY j.id'));
    }

    /**
     * The times Claude worked on a request, oldest first: each from its first word as "in progress" (after an earlier finish, when
     * a person replied) to the finish. Work after a finish is shown once it is finished too. scope request only when one connection did both and touched no other request between, nor left one
     * open that it had taken up in the same session. A question left open in an earlier session is no work going on.
     *
     * @param list<array<string, mixed>> $rows from statusRows()
     * @return list<array{scope: 'request'|'session', from: int, to: int, sessions: list<int>, call: int, connection: string}>
     */
    private static function turns(array $rows, int $request): array
    {
        $turns = $turn = [];
        foreach ($rows as $row) {
            if ($row['request'] !== $request) {
                continue;
            }
            $turn[] = $row;
            if (in_array($row['now'], ['done', 'declined'], true) && $row['now'] !== $row['was']) {
                $turns[] = self::turn($rows, $request, $turn, $row);
                $turn = [];
            }
        }

        return $turns === [] && $turn !== [] ? [self::turn($rows, $request, $turn, null)] : $turns;
    }

    /**
     * @param list<array<string, mixed>> $rows from statusRows()
     * @param non-empty-list<array<string, mixed>> $turn the rows of the request in this turn
     * @param array<string, mixed>|null $finish the last of them, when it finished the request
     * @return array{scope: 'request'|'session', from: int, to: int, sessions: list<int>, call: int, connection: string}
     */
    private static function turn(array $rows, int $request, array $turn, ?array $finish): array
    {
        $sessions = array_values(array_unique(array_map(fn (array $r): int => (int) $r['session_id'], $turn)));
        $out = ['scope' => 'session', 'from' => 0, 'to' => 0, 'sessions' => $sessions, 'call' => 0, 'connection' => ''];
        $start = array_values(array_filter($turn, fn (array $r): bool => $r['now'] === 'in_progress'))[0] ?? null;
        // a note written together with the finish is no start: what was done before it is not known
        if ($finish === null || $start === null || $start['connection'] !== $finish['connection'] || [$start['session_id'], $start['call_no']] === [$finish['session_id'], $finish['call_no']]) {
            return $out;
        }
        $open = [];
        foreach ($rows as $row) {
            if ($row['request'] === $request || $row['connection'] !== $start['connection'] || $row['id'] > $finish['id']) {
                continue;
            }
            if ($row['id'] > $start['id']) {
                return $out;
            }
            $open[$row['request']] = $row['now'] === 'in_progress' && $row['session_id'] === $start['session_id'];
        }

        return in_array(true, $open, true) ? $out
            : ['scope' => 'request', 'from' => (int) $start['id'], 'to' => (int) $finish['id'], 'call' => (int) $start['call_no'], 'connection' => (string) $start['connection']] + $out;
    }

    /**
     * The changed records: the journal id of the first row (its before) and of the last one (its after), and in words what has no
     * row of its own. Without the rows themselves – they may be large.
     *
     * @param array{scope: string, from: int, to: int, sessions: list<int>, call: int, connection: string} $turn
     * @return array{records: array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}>, notes: list<string>}
     */
    private function records(array $turn): array
    {
        $sessions = implode(', ', $turn['sessions']);
        // the call that started the work counts whole: it puts the attached files into Media before the status changes
        $window = $turn['scope'] === 'request' ? ' AND (id BETWEEN ' . $turn['from'] . ' AND ' . $turn['to'] . ' OR (session_id = ' . $turn['sessions'][0] . ' AND call_no = ' . $turn['call'] . '))' : '';
        $records = $notes = $aside = [];
        foreach ($this->db->all('SELECT id, tbl, row_key, untracked FROM {agent_journal} WHERE session_id IN (' . $sessions . ') AND call_no > 0' . $window . ' ORDER BY id') as $e) {
            $table = (string) $e['tbl'];
            $id = (int) $e['id'];
            if ($e['untracked'] !== null) {
                if (!in_array($table, self::SILENT, true)) { // the oldest versions of a text removed with a save are no change to tell
                    $notes[] = JournalNames::untracked($table . ':');
                }
                continue;
            }
            $key = (array) json_decode((string) $e['row_key'], true);
            if (isset(self::BELONGS_TO[$table])) {
                [$table, $column] = self::BELONGS_TO[$table];
                $key = [$column => $key[$column] ?? 0];
                $id = 0;
            }
            if (isset(self::RECORDS[$table])) {
                $name = JournalNames::id($table, $key);
                // new tags of a news item are written past the journal (INSERT IGNORE), so a saved item always counts as changed
                $records[$name] ??= ['table' => $table, 'key' => $key, 'first' => 0, 'last' => 0, 'linked' => $table === 'novinky'];
                $records[$name]['first'] = $records[$name]['first'] ?: $id;
                $records[$name]['last'] = $id ?: $records[$name]['last'];
                $records[$name]['linked'] = $records[$name]['linked'] || $id === 0;
            } elseif (in_array($table, self::ASIDE, true)) {
                $aside[] = JournalNames::name($table, [], []);
            }
        }
        if ($aside !== []) {
            $notes[] = t('Also changed, not part of the website: %s.', implode(', ', array_unique($aside)));
        }

        return ['records' => $records, 'notes' => array_values(array_unique($notes))];
    }

    /**
     * The records with their rows: before (null = Claude created it), after (null = Claude deleted it) and now (null = it is gone);
     * linked = its tags or categories changed.
     *
     * @param array<string, array{table: string, key: array<string, mixed>, first: int, last: int, linked: bool}> $batch
     * @return array<string, array{table: string, key: array<string, mixed>, before: ?array<string, mixed>, after: ?array<string, mixed>, now: ?array<string, mixed>, linked: bool}>
     */
    private function read(array $batch): array
    {
        $ids = array_filter(array_merge(array_column($batch, 'first'), array_column($batch, 'last')));
        $firsts = array_flip(array_filter(array_column($batch, 'first')));
        $journal = [];
        foreach ($ids === [] ? [] : $this->db->all('SELECT id, IF(id IN (' . implode(', ', array_keys($firsts) ?: [0]) . '), before_row, NULL) AS before_row, after_row FROM {agent_journal} WHERE id IN (' . implode(', ', array_unique($ids)) . ')') as $e) {
            $journal[(int) $e['id']] = $e;
        }
        $row = fn (int $id, string $side): ?array => ($json = $journal[$id][$side] ?? null) === null ? null : (array) json_decode((string) $json, true);
        $now = [];
        foreach (array_unique(array_column($batch, 'table')) as $table) {
            $keys = array_column(array_filter($batch, fn (array $r): bool => $r['table'] === $table), 'key');
            $columns = array_keys($keys[0]);
            $one = '(' . implode(' AND ', array_map(fn (string $c): string => Db::quoteName($c) . ' = ?', $columns)) . ')';
            $select = in_array($table, ['stranky', 'kolekce_polozky'], true) ? SearchIndex::columns($this->db, $table) : '*';
            foreach ($this->db->all('SELECT ' . $select . ' FROM {' . $table . '} WHERE ' . implode(' OR ', array_fill(0, count($keys), $one)), array_merge(...array_map(array_values(...), $keys))) as $r) {
                $now[$table . '|' . implode('|', array_intersect_key($r, $keys[0]))] = $r;
            }
        }
        $out = [];
        foreach ($batch as $name => $record) {
            $present = $now[$record['table'] . '|' . implode('|', $record['key'])] ?? null;
            $untouched = $record['first'] === 0; // only its tags or categories changed
            $out[$name] = ['table' => $record['table'], 'key' => $record['key'], 'before' => $untouched ? $present : $row($record['first'], 'before_row'),
                'after' => $untouched ? $present : $row($record['last'], 'after_row'), 'now' => $present, 'linked' => $record['linked']];
        }

        return $out;
    }

    /* ---------- one record in words ---------- */

    /**
     * The rows of one record: none, one, or two – a page whose title is public and whose layout is a draft.
     *
     * @param array{table: string, key: array<string, mixed>, before: ?array<string, mixed>, after: ?array<string, mixed>, now: ?array<string, mixed>, linked: bool} $r
     * @return array<'public'|'drafts', array<string, mixed>>
     */
    private function rows(array $r): array
    {
        ['table' => $table, 'before' => $before, 'after' => $after, 'now' => $now] = $r;
        if ($table === 'nastaveni') {
            return $this->setting($r);
        }
        if ($before === null && ($now === null || (($now['smazano'] ?? null) !== null))) {
            return []; // created and gone again: nothing changed
        }
        [$kind, $section, $fields] = self::RECORDS[$table];
        $open = $this->mayOpen($table, $section, $now ?? $before);
        $named = $open ? $this->named($table, $now ?? $before) : [];
        [$type, $name] = JournalNames::parts(self::TITLES[$table] ?? $table, $r['key'], $named);
        $row = ['kind' => $kind, 'id' => (int) (count($r['key']) === 1 || isset($r['key']['category_id']) || isset($r['key']['idk']) ? array_values($r['key'])[0] : 0), 'title' => JournalNames::name(self::TITLES[$table] ?? $table, $r['key'], $named), 'name' => $kind === 'hours' ? $type : $name, 'type' => $kind === 'hours' ? '' : $type, // the days stand in the row itself
            'what' => 'changed', 'before' => '', 'after' => '', 'does' => '', 'at' => null, 'fingerprint' => null, 'state' => '', 'older' => false, 'since' => false, 'may_open' => $open, 'may_publish' => false, 'waits' => false,
            'preview' => null, 'live' => null, 'edit' => $open ? $this->editAddress($table, $now ?? $before, $now !== null) : '', 'shows' => [], 'from' => ''];
        if ($now === null || ($now['smazano'] ?? null) !== null) {
            if ($table === 'hours_exceptions' && (int) $before['proposed'] === 1) {
                return []; // a proposal the website never used
            }
            $row['since'] = $after !== null && ($after['smazano'] ?? null) === null; // a person did it
            $row['before'] = $open && $now === null ? $this->summary($table, $before) : '';

            return ['public' => ['what' => $now === null ? 'deleted' : 'trashed'] + $row];
        }
        $after ??= $now; // deleted by Claude and brought back by a person since
        $row['since'] = self::fieldsSince($table, $after, $now);
        $row['from'] = $table === 'presmerovani' ? basename((string) $now['z_adresy']) : '';
        // a component that was never published shows its draft wherever it is placed (Builder\Elements\Component)
        if ($table === 'komponenty' && $now['stavba'] === null && $this->isPlaced((int) $now['idm'])) {
            return ['public' => ['what' => $before === null ? 'created' : 'changed', 'after' => $open ? $this->summary($table, $now) : ''] + $row];
        }
        $isPublic = fn (?array $v): bool => $v !== null && match ($table) {
            'stranky', 'kolekce_polozky' => (int) $v['zobrazit'] === 1, 'novinky' => (int) $v['visible'] === 1 && $v['datum'] <= Clock::now(), 'hours_exceptions' => (int) $v['proposed'] === 0,
            'collection_categories' => (int) $v['visible'] === 1, 'collection_category_texts' => (int) $this->db->value('SELECT visible FROM {collection_categories} WHERE id = ?', [$v['category_id']]) === 1,
            'casti', 'komponenty', 'kolekce_sablony', 'collection_category_templates' => $v['stavba'] !== null, 'media' => $v['staged_at'] === null, 'newsletters' => !in_array($v['status'], ['draft', 'scheduled', 'paused'], true), 'popupy' => (int) $v['aktivni'] === 1 && $v['stavba'] !== null, default => true,
        };
        $rows = [];
        $published = $isPublic($now);
        $draft = array_key_exists('stavba_koncept', $now) && $now['stavba_koncept'] !== null && $now['stavba_koncept'] !== $now['stavba'] && ($before['stavba_koncept'] ?? null) !== ($after['stavba_koncept'] ?? null)
            ? $this->draftOfBuild($table, $row, $before, $after, $now) : null;
        if ($draft !== null) {
            $rows['drafts'] = $draft;
        }
        if ($published || $isPublic($before) && !$isPublic($after)) {
            $was = $isPublic($before) ? $before : null;
            $is = $published ? $after : null;
            // what Claude left as a draft and a person published since is what is public now
            if ($is !== null && ($after['stavba_koncept'] ?? null) !== null && ($now['stavba'] ?? null) !== ($before['stavba'] ?? null)) {
                $is = ['stavba' => $after['stavba_koncept']] + $is;
            }
            $changes = $was === null || $is === null ? [] : $this->changes($table, $was, $is);
            if ($was !== null && $is !== null && $changes === null && !$r['linked']) {
                return $rows; // the public side is as it was
            }
            $row['what'] = $before === null ? 'created' : 'changed';
            [$from, $to] = [$was === null ? '' : $this->address($table, $was), $is === null ? '' : $this->address($table, $is)];
            if ($from !== '' && $to !== '' && $from !== $to) {
                $row['what'] = 'address';
                $row['from'] = basename((string) $was['seo_link']);
                $changes = [['', $from, $to], ...($changes ?? [])];
            }
            if ($open) {
                [$row['before'], $row['after']] = match (true) {
                    $was === null => [$before === null ? '' : t('not on the website'), $this->summary($table, $is)],
                    $is === null => [t('on the website'), t('not on the website')],
                    default => self::told($changes ?? []),
                };
                $row['live'] = $published && $this->mayLink($table) ? $this->liveAddress($table, $now) : null;
            }
            $rows['public'] = $row;
        } elseif ($draft === null && ($table !== 'hours_exceptions' || $now['date_to'] >= Clock::today())) { // proposed hours that are over are proposed no more
            $rows['drafts'] = $this->draftOfRecord($table, $row, $before, $now);
        }

        return $rows;
    }

    /**
     * A draft layout: of a page (published here) or of a part, a pop-up, a component or a template (on its own screen).
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $now
     * @return array<string, mixed>|null null = nobody worked on it, it was only made by opening the builder
     */
    private function draftOfBuild(string $table, array $row, ?array $before, array $after, array $now): ?array
    {
        $row['what'] = 'draft';
        $row['waits'] = true;
        $row['since'] = ($after['stavba_koncept'] ?? null) !== $now['stavba_koncept'];
        $row['older'] = ($before['stavba_koncept'] ?? null) !== null && $before['stavba_koncept'] !== $before['stavba']
            && !($before['stavba'] === null && str_ends_with((string) $before['stavba_koncept'], UntouchedDrafts::STARTING_END));
        $hidden = $table === 'stranky' && (int) $now['zobrazit'] === 0;
        if ($row['may_open']) {
            $public = $hidden ? '' : ($now['stavba'] !== null ? self::buildText($now['stavba']) : (string) ($now['text'] ?? ''));
            [$row['before'], $row['after']] = self::passages($public, self::buildText($now['stavba_koncept']));
        }
        if ($table !== 'stranky') {
            if ($table === 'casti' && $now['stavba'] === null && in_array(SiteParts::versionKey((string) $now['typ'], (string) $now['jazyk'], (string) $now['varianta']), UntouchedDrafts::parts($this->db, $this->app->settings()), true)) {
                return null;
            }

            return ['does' => 'elsewhere'] + $row;
        }
        $fingerprint = PublishOne::fingerprint($this->db, 'page', (int) $now['ids']);
        if ($fingerprint === null) {
            return null;
        }
        // publishing shows a hidden page only when it waits for its first layout, and never before a date somebody set (Builder\Publisher::page)
        $scheduled = $hidden && $now['zverejnit_od'] !== null && $now['zverejnit_od'] > Clock::now();
        $row['does'] = $scheduled ? 'scheduled' : ($hidden && (int) $now['show_on_publish'] === 0 ? 'hidden' : 'live');
        $row['at'] = $scheduled ? (string) $now['zverejnit_od'] : null;
        $row['state'] = PublishOne::pageState($now);
        if ($row['may_open']) {
            $row['edit'] = 'admin.php?module=pages&action=builder&id=' . $now['ids'];
            $row['preview'] = $this->app->urlIn((string) $now['jazyk'], (string) $now['seo_link']) . '?build=koncept';
            $row['live'] = $hidden ? null : $this->liveAddress($table, $now);
        }

        return $this->ticked($row, $fingerprint);
    }

    /**
     * A whole record visitors do not see yet: a hidden page, a news draft, a hidden item, proposed hours – or one that is made
     * public on its own screen.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $now
     * @return array<string, mixed>
     */
    private function draftOfRecord(string $table, array $row, ?array $before, array $now): array
    {
        $row['what'] = 'draft';
        $row['older'] = $before !== null && in_array($table, ['novinky', 'kolekce_polozky', 'hours_exceptions'], true);
        $row['after'] = $row['may_open'] ? $this->summary($table, $now) : '';
        $at = (string) ($now[$table === 'novinky' ? 'datum' : 'zverejnit_od'] ?? '');
        $scheduled = $at !== '' && $at > Clock::now();
        $row['at'] = $scheduled ? $at : null;
        $row['does'] = match ($table) {
            'stranky' => $scheduled ? 'scheduled' : 'hidden', // without a draft layout there is nothing to publish here
            'novinky', 'kolekce_polozky' => $scheduled ? 'scheduled' : 'live',
            'hours_exceptions' => 'live',
            default => 'elsewhere',
        };
        if ($row['may_open']) {
            $row['preview'] = $this->previewAddress($table, $now);
        }
        // a published news item with a future date, an item and a hidden page with one appear by themselves
        $row['waits'] = !$scheduled || ($table === 'novinky' && (int) $now['visible'] === 0);
        if ($table === 'kolekce_polozky' && $row['may_open']) {
            $row['shows'] = $this->hiddenCategories((int) $now['idp']);
        }

        return in_array($row['kind'], ['news', 'item', 'hours'], true) ? $this->ticked($row, PublishOne::fingerprint($this->db, $row['kind'], $row['id'])) : $row;
    }

    /** The fingerprint and the tick, for whoever may see and publish it. @param array<string, mixed> $row @return array<string, mixed> */
    private function ticked(array $row, ?string $fingerprint): array
    {
        $row['fingerprint'] = $row['may_open'] ? $fingerprint : null;
        $row['may_publish'] = $row['fingerprint'] !== null && PublishOne::may($this->app, $row['kind']);

        return $row;
    }

    /**
     * The settings: the draft look and its menus wait on their own screens, a company detail and any other setting is public at once.
     *
     * @param array{table: string, key: array<string, mixed>, before: ?array<string, mixed>, after: ?array<string, mixed>, now: ?array<string, mixed>, linked: bool} $r
     * @return array<'public'|'drafts', array<string, mixed>>
     */
    private function setting(array $r): array
    {
        $name = (string) $r['key']['promenna'];
        $was = (string) ($r['before']['hodnota'] ?? '');
        $is = (string) ($r['after']['hodnota'] ?? '');
        $now = (string) ($r['now']['hodnota'] ?? '');
        if ($name === CollectionCategories::REVIEW_SETTING) {
            return []; // which categories wait for a review – the site's own list
        }
        $row = ['kind' => 'settings', 'id' => 0, 'title' => t('Settings'), 'name' => '', 'type' => '', 'what' => 'changed', 'before' => '', 'after' => '', 'does' => '', 'at' => null, 'fingerprint' => null, 'state' => '', 'older' => false, 'since' => $is !== $now,
            'may_open' => false, 'may_publish' => false, 'waits' => false, 'preview' => null, 'live' => null, 'edit' => '', 'shows' => [], 'from' => ''];
        if ($name === 'look_draft') {
            if ($now === '' || !Look::hasDraft($this->app->settings())) {
                return []; // published or discarded since
            }
            // the menus are part of the draft look; whoever works on menus only may open them
            $onlyMenus = array_keys(Look::draft($this->app->settings())) === ['menus'];
            $open = $onlyMenus ? $this->app->auth()->hasAppearanceArea() : $this->app->auth()->isAdmin();
            $text = !$open ? '' : ($onlyMenus ? implode("\n", array_map(Look::menuChangeText(...), Look::menuChanges($this->app))) : implode("\n", Look::summary($this->db, $this->app->settings())));

            return ['drafts' => ['kind' => $onlyMenus ? 'menu' : 'look', 'title' => t($onlyMenus ? 'Menus' : 'Site appearance'), 'what' => 'draft', 'does' => 'elsewhere', 'waits' => true, 'older' => !in_array($was, ['', '[]', '{}'], true),
                'may_open' => $open, 'after' => self::short($text), 'edit' => $open ? 'admin.php?module=' . ($onlyMenus ? 'menu' : 'appearance') : ''] + $row];
        }
        if ($name === 'design_system') {
            $open = $this->app->auth()->isAdmin();

            return ['public' => ['kind' => 'look', 'title' => t('Site appearance'), 'may_open' => $open, 'edit' => $open ? 'admin.php?module=appearance' : ''] + $row];
        }
        $company = str_starts_with($name, 'company_');
        $open = $company ? $this->app->auth()->hasModule('business') : $this->app->auth()->isAdmin();
        $label = Facts::BUILT_IN[$name] ?? ($name === 'company_hours' ? 'Opening hours' : null);

        return ['public' => ['kind' => $company ? 'company' : 'settings', 'may_open' => $open, 'edit' => $open ? 'admin.php?module=' . ($company ? 'business' : 'settings') : '',
            'title' => $open && $label !== null ? t('%s “%s”', t($company ? 'Business details' : 'Settings'), t($label)) : t($company ? 'Business details' : 'Settings'), 'name' => $open && $label !== null ? t($label) : '', 'type' => t($company ? 'Business details' : 'Settings'),
            // a setting without a name for people would show a code, so only the row tells it
            'before' => $open && $label !== null ? self::short($was) : '', 'after' => $open && $label !== null ? self::short($is) : ''] + $row];
    }

    /**
     * Several classes and the design system are one thing for a person: the look. @param list<array<string, mixed>> $rows @return list<array<string, mixed>>
     */
    private static function oneLook(array $rows): array
    {
        $seen = false;

        return array_values(array_filter($rows, function (array $r) use (&$seen): bool {
            $keep = $r['kind'] !== 'look' || !$seen;
            $seen = $seen || $r['kind'] === 'look';

            return $keep;
        }));
    }

    /* ---------- values ---------- */

    /**
     * The changed fields as [label, before, after]; null = nothing a visitor could notice changed.
     *
     * @param array<string, mixed> $was
     * @param array<string, mixed> $is
     * @return list<array{0: string, 1: string, 2: string}>|null
     */
    private function changes(string $table, array $was, array $is): ?array
    {
        if ($table === 'hours_exceptions') {
            [$a, $b] = [self::hours($was), self::hours($is)];

            return $a === $b && $was['notice_days'] === $is['notice_days'] ? null : [['', $a, $b]];
        }
        $ignored = array_flip([...self::BOOKKEEPING, 'stavba_koncept', ...(($is['stavba'] ?? null) !== null ? ['text'] : [])]);
        if (AgentJournal::same(array_diff_key($was, $ignored), array_diff_key($is, $ignored), $table)) {
            return null;
        }
        $out = [];
        foreach (array_diff_key(self::RECORDS[$table][2], $ignored) as $column => $label) {
            [$a, $b] = [$was[$column] ?? '', $is[$column] ?? ''];
            if ((string) $a === (string) $b) {
                continue;
            }
            foreach ($column === 'data' ? $this->itemChanges($was, $is) : [[t($label), self::plain($column, $a), self::plain($column, $b)]] as $change) {
                $out[] = $change;
            }
        }
        if (($was['stavba'] ?? null) !== ($is['stavba'] ?? null)) {
            $out[] = ['', ...self::passages(($was['stavba'] ?? null) !== null ? self::buildText($was['stavba']) : (string) ($was['text'] ?? ''), ($is['stavba'] ?? null) !== null ? self::buildText($is['stavba']) : (string) ($is['text'] ?? ''))];
        }

        return $out;
    }

    /** The changed values of a collection item under the labels of its fields. @param array<string, mixed> $was @param array<string, mixed> $is @return list<array{0: string, 1: string, 2: string}> */
    private function itemChanges(array $was, array $is): array
    {
        [$a, $b] = [(array) json_decode((string) ($was['data'] ?? ''), true), (array) json_decode((string) ($is['data'] ?? ''), true)];
        $out = [];
        foreach ($this->collection((int) $is['idk'])['pole'] ?? [] as $field) {
            [$x, $y] = [$a[$field['klic']] ?? '', $b[$field['klic']] ?? ''];
            if ($x !== $y) {
                $out[] = [(string) $field['popisek'], self::plain((string) $field['typ'], $x), self::plain((string) $field['typ'], $y)];
            }
        }

        return $out;
    }

    /** What a record says, for one that is new or gone: its texts without its name, which is in the title. @param array<string, mixed> $row */
    private function summary(string $table, array $row): string
    {
        if ($table === 'hours_exceptions') {
            return self::hours($row);
        }
        if (($row['stavba'] ?? $row['stavba_koncept'] ?? null) !== null) {
            return self::short(implode(' ', Diff::paragraphs(self::buildText($row['stavba'] ?? $row['stavba_koncept']))));
        }
        $empty = ['stavba' => null] + array_fill_keys(array_keys($row), '');
        $fields = $this->changes($table, ['idk' => $row['idk'] ?? 0] + $empty, array_diff_key($row, ['titulek' => 1, 'nazev' => 1, 'name' => 1, 'subject' => 1, 'datum' => 1])) ?? [];

        return self::told($fields)[1];
    }

    /** One value as plain text: a picture and a file by its name, a date as people write it. */
    private static function plain(string $type, mixed $value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return match (true) {
            $value === '' => '',
            in_array($type, ['obrazek', 'image', 'soubor'], true) => basename($value),
            in_array($type, ['datum', 'termin'], true) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 => format_date(str_replace('T', ' ', $value), strlen($value) > 10),
            default => plain_text($value),
        };
    }

    /**
     * [before, after] of the changed fields. One changed text shows its changed passages, more fields a line each.
     *
     * @param list<array{0: string, 1: string, 2: string}> $changes
     * @return array{0: string, 1: string}
     */
    private static function told(array $changes): array
    {
        $sides = [[], []];
        foreach ($changes as [$label, $a, $b]) {
            foreach (self::aroundChange($a, $b, count($changes) === 1 ? self::LENGTH : intdiv(self::LENGTH, 2)) as $side => $text) {
                if ($text !== '') {
                    $sides[$side][] = ($label !== '' ? $label . ': ' : '') . $text;
                }
            }
        }

        return [self::short(implode("\n", $sides[0])), self::short(implode("\n", $sides[1]))];
    }

    /**
     * The paragraphs that are only in one of two texts (HTML), at most LENGTH characters of each side.
     *
     * @return array{0: string, 1: string}
     */
    private static function passages(string $was, string $is): array
    {
        $cells = fn (string $html): string => str_replace(['</td>', '</th>'], [' </td>', ' </th>'], $html); // "Rate 720", not "Rate720"
        [$a, $b] = [Diff::paragraphs($cells($was)), Diff::paragraphs($cells($is))];
        [$gone, $new] = [implode(' ', array_diff($a, $b)), implode(' ', array_diff($b, $a))];

        if ($a === [] && $b === []) {
            return ['', '']; // no texts on either side
        }

        return $gone === '' && $new === '' ? ['', t('The texts are the same – the layout, pictures or links changed.')] : self::aroundChange($gone, $new, self::LENGTH);
    }

    /**
     * Two texts from a few words before the place where they start to differ, so that a change late in a long text is seen.
     *
     * @return array{0: string, 1: string}
     */
    private static function aroundChange(string $a, string $b, int $length): array
    {
        if (mb_strlen($a) > $length || mb_strlen($b) > $length) {
            [$x, $y] = [explode(' ', $a), explode(' ', $b)];
            for ($same = 0; isset($x[$same], $y[$same]) && $x[$same] === $y[$same]; $same++);
            if ($same > 8 && isset($x[$same], $y[$same])) {
                [$a, $b] = ['… ' . implode(' ', array_slice($x, $same - 5)), '… ' . implode(' ', array_slice($y, $same - 5))];
            }
        }

        return [self::short($a, $length), self::short($b, $length)];
    }

    private static function short(string $text, int $length = self::LENGTH): string
    {
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }

    private static function buildText(mixed $json): string
    {
        return Build::asText(Build::fromJson($json) ?? [], true);
    }

    /** @param array<string, mixed> $row of ka_hours_exceptions */
    private static function hours(array $row): string
    {
        return self::short(Hours::describe(['from' => (string) $row['date_from'], 'to' => (string) $row['date_to'], 'closed' => (bool) $row['closed'], 'hours' => (string) $row['hours'], 'note' => (string) $row['note']]));
    }

    /**
     * Did somebody change the record, apart from its draft layout, after Claude's last word? Publishing what Claude left is no edit.
     *
     * @param array<string, mixed> $after
     * @param array<string, mixed> $now
     */
    private static function fieldsSince(string $table, array $after, array $now): bool
    {
        $layout = $now['stavba'] ?? null;
        $skip = array_flip([...self::BOOKKEEPING, ...self::PUBLISHING, ...($layout !== null ? ['text'] : [])]);

        return ($layout !== ($after['stavba'] ?? null) && $layout !== ($after['stavba_koncept'] ?? null)) || !AgentJournal::same(array_diff_key($after, $skip), array_diff_key($now, $skip), $table);
    }

    /* ---------- who may see it, and where it is ---------- */

    /** @param array<string, mixed> $row */
    private function mayOpen(string $table, string $section, array $row): bool
    {
        $auth = $this->app->auth();

        return match (true) {
            $table === 'novinky' => $this->app->auth()->canPreviewArticle($row), // an author only their own
            $section === 'admin' => $auth->isAdmin(),
            default => $auth->hasModule($section, $section === 'media'),
        };
    }

    /** The row whose name the title says: a template of a collection has the name of the collection. @param array<string, mixed> $row @return array<string, mixed> */
    private function named(string $table, array $row): array
    {
        if (in_array($table, ['kolekce_sablony', 'collection_category_templates'], true)) {
            return ['nazev' => $this->collection((int) $row['idk'])['nazev'] ?? ''] + $row;
        }

        return $table === 'collection_categories' ? ['name' => $this->db->value("SELECT name FROM {collection_category_texts} WHERE category_id = ? ORDER BY language <> '' LIMIT 1", [$row['id']]) ?? ''] + $row : $row;
    }

    /** Is the component on a page, a part, a pop-up or a template visitors may see? */
    private function isPlaced(int $idm): bool
    {
        $uses = array_map(fn (string $table): string => 'EXISTS (SELECT 1 FROM {' . $table . '} WHERE stavba LIKE ?)', ['stranky', 'casti', 'popupy', 'kolekce', 'kolekce_sablony', 'collection_category_templates', 'komponenty']);

        return (int) $this->db->value('SELECT ' . implode(' OR ', $uses), array_fill(0, count($uses), '%"typ":"komponenta"%"komponenta":"' . $idm . '"%')) === 1;
    }

    private function mayLink(string $table): bool
    {
        return in_array($table, ['stranky', 'novinky', 'kolekce_polozky'], true);
    }

    /** The path of a record on the website; '' = it has no page of its own. @param array<string, mixed> $row */
    private function address(string $table, array $row): string
    {
        if ($table === 'kolekce_polozky' && empty($this->collection((int) $row['idk'])['detail'])) {
            return '';
        }

        return match ($table) {
            'stranky' => $this->app->urlIn((string) $row['jazyk'], (string) $row['seo_link']),
            'novinky' => $this->app->newsItemUrl((string) $row['seo_link'], (string) $row['jazyk']),
            'kolekce_polozky' => $this->app->urlIn((string) $row['jazyk'], $this->collection((int) $row['idk'])['seo_link'] . '/' . $row['seo_link']),
            'kategorie', 'kolekce' => '/' . $row['seo_link'],
            default => '',
        };
    }

    /** @param array<string, mixed> $row */
    private function liveAddress(string $table, array $row): ?string
    {
        if ($table === 'stranky' && (string) $row['ids'] === $this->app->settings()->get('home_page')) {
            return $this->app->urlIn((string) $row['jazyk'], '');
        }

        return $this->address($table, $row) ?: null;
    }

    /** Where a record visitors do not see yet can be seen. @param array<string, mixed> $row */
    private function previewAddress(string $table, array $row): ?string
    {
        $address = $this->mayLink($table) ? $this->address($table, $row) : '';
        if ($address === '') {
            return null;
        }
        if ($table !== 'kolekce_polozky') {
            return $address . ($table === 'stranky' ? '?build=koncept' : '?preview=1');
        }
        $target = Collections::templateKey(Collections::inLanguage($this->db, (array) $this->collection((int) $row['idk']), (string) $row['jazyk']));

        return $address . '?build=koncept&preview_key=' . rawurlencode(Preview::key($this->db, $this->app->settings(), $target, self::PREVIEW_MINUTES));
    }

    /** The screen of the record; the list of the trash for one that is in it. @param array<string, mixed> $row */
    private function editAddress(string $table, array $row, bool $exists): string
    {
        if (!$exists) {
            return '';
        }
        $trash = ($row['smazano'] ?? null) !== null;
        $module = fn (string $query): string => 'admin.php?module=' . $query;
        $builder = array_key_exists('stavba_koncept', $row) && $row['stavba_koncept'] !== null;

        return match ($table) {
            'stranky' => $module($trash ? 'pages&status=kos' : 'pages&action=edit&id=' . $row['ids']),
            'novinky' => $module($trash ? 'news&status=kos' : 'news&action=edit&id=' . $row['idc']),
            'kolekce_polozky' => $module($trash ? 'collections&action=items&id=' . $row['idk'] . '&status=kos' : 'collections&action=item&id=' . $row['idk'] . '&item=' . $row['idp']),
            'hours_exceptions' => $module('business' . ((int) $row['proposed'] === 1 ? '#proposed-hours' : '')),
            'casti' => $module('parts&action=builder&type=' . $row['typ'] . '&language=' . $row['jazyk'] . '&variant=' . $row['varianta']),
            'popupy' => $module('popups&action=' . ($builder ? 'builder' : 'edit') . '&id=' . $row['idpp']),
            'komponenty' => $module('components&action=builder&id=' . $row['idm']),
            'kolekce', 'kolekce_sablony' => $module('collections&action=' . ($builder ? 'builder' : 'edit') . '&id=' . $row['idk']),
            'collection_categories', 'collection_category_texts', 'collection_category_templates' => $module('collections&action=categories&id=' . $row['idk']),
            'kategorie' => $module('categories&action=edit&id=' . $row['idt']),
            'tridy' => $module('appearance'),
            'media' => $module('media' . ($row['staged_at'] !== null ? '&staged=1' : '')),
            'menu' => $module('menu'),
            'facts' => $module('facts'),
            'presmerovani' => $module('redirects'),
            'newsletters' => $module('newsletters&action=edit&id=' . $row['id']),
            default => '',
        };
    }

    /** @return array<string, mixed>|null */
    private function collection(int $idk): ?array
    {
        return $this->collections[$idk] ??= Collections::byId($this->db, $idk);
    }

    /** The hidden categories the item brings to the website with it, and their hidden parents (CollectionCategories::showForItems shows them). @return list<string> */
    private function hiddenCategories(int $idp): array
    {
        $waiting = CollectionCategories::pendingReview($this->db); // they wait for a person's review and stay hidden
        $name = fn (string $id): string => "(SELECT t.name FROM {collection_category_texts} t WHERE t.category_id = $id ORDER BY t.language <> '' LIMIT 1)";
        $parents = $own = [];
        foreach ($this->db->all('SELECT c.id, ' . $name('c.id') . ' AS name, p.id AS parent, ' . $name('p.id') . ' AS parent_name
            FROM {collection_item_categories} ic JOIN {collection_categories} c ON c.id = ic.category_id LEFT JOIN {collection_categories} p ON p.id = c.parent_id AND p.visible = 0 WHERE ic.idp = ? AND c.visible = 0
            AND NOT EXISTS (SELECT 1 FROM {collection_item_categories} oc JOIN {kolekce_polozky} o ON o.idp = oc.idp WHERE oc.category_id = c.id AND o.zobrazit = 1 AND o.smazano IS NULL) ORDER BY c.id', [$idp]) as $r) {
            if (in_array((int) $r['id'], $waiting, true)) {
                continue;
            }
            $own[(int) $r['id']] = (string) $r['name'];
            if ($r['parent'] !== null && !in_array((int) $r['parent'], $waiting, true)) {
                $parents[(int) $r['parent']] = (string) $r['parent_name'];
            }
        }

        return array_values($parents + $own);
    }
}
