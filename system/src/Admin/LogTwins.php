<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Db;

/**
 * One change by Claude is one row of the change log on the screen (4.7.0). A writing tool of Claude has its own row (area
 * "claude", with the reason), and what it changed often writes a second one ("Pages – draft edited"). The tool's row is folded
 * into the other one only when they certainly belong together: the same user and connection, one right after the other, the
 * same moment, a tool that writes just such a row (PAIRS), and record numbers that do not contradict. Otherwise both stay.
 * The rows in the table are never touched, and what is folded can be opened in the row.
 */
final class LogTwins
{
    /** [tools (every name the log has for them), the area of the row they cause, its actions] */
    private const array PAIRS = [
        [['stavba_uprav', 'edit_build', 'stavba_uloz', 'save_build', 'stavba_z_html', 'build_from_html', 'vloz_sekci', 'insert_section', 'obnov_verzi', 'restore_build_version'], 'pages', ['draft edited']],
        [['layout_queue'], 'pages', ['layout marked done']],
        [['vytvor_kolekci', 'create_collection'], 'collections', ['preset']], [['geocode_collection_items'], 'collections', ['positions found']],
        [['update_social_draft'], 'news', ['social draft']], [['publish_look'], 'appearance', ['publish look']],
        [['save_fact'], 'facts', ['create', 'update']], [['delete_fact'], 'facts', ['delete']],
        [['write_notebook'], 'notebook', ['create', 'update']], [['delete_notebook_entry'], 'notebook', ['delete']],
        [['save_hours_exception'], 'settings', ['hours_exception', 'hours_exception_proposed']], [['delete_hours_exception'], 'settings', ['hours_exception_delete']],
        [['apply_blueprint'], 'blueprints', ['apply']], [['remove_blueprint'], 'blueprints', ['remove']],
        [['reply_to_enquiry'], 'enquiries', ['reply']], [['request_testimonial'], 'enquiries', ['testimonial_request']], [['erase_personal_data'], 'enquiries', ['personal_data_erase']],
        [['save_contact'], 'contacts', ['create', 'save']], [['merge_contacts'], 'contacts', ['merge']],
        [['save_deal'], 'pipeline', ['create', 'save']], [['move_deal'], 'pipeline', ['move']],
        [['save_price'], 'quotes', ['price']], [['save_quote'], 'quotes', ['create', 'save']], [['mark_quote'], 'quotes', ['status']], [['send_quote'], 'quotes', ['send']],
        [['update_application'], 'applications', ['status', 'assign']], [['reply_to_application'], 'applications', ['reply']],
        [['save_interview'], 'applications', ['interview', 'interview_change', 'interview_cancel']],
        [['save_booking_service'], 'bookings', ['service_create', 'service_update']], [['save_booking_staff'], 'bookings', ['staff_create', 'staff_update']], [['cancel_booking'], 'bookings', ['cancel']],
        [['confirm_booking'], 'claude', ['confirm']], [['decline_booking'], 'claude', ['decline']], [['propose_booking_times'], 'claude', ['propose']],
        [['send_newsletter'], 'newsletters', ['send', 'pause', 'unschedule']],
        [['undo_agent_session'], 'changelog', ['undo_session']],
    ];

    /** How far apart in the log and in time (a tool that sends an e-mail takes a while) two rows of one change may be. */
    private const int ROWS = 50;
    private const int SECONDS = 30;

    /**
     * The tools' rows that are folded into another one, in the whole log. $shown is the condition of the screen's filter for that
     * other row (alias c) – a tool's row is never folded into a row the filter leaves out. The log is read through once here, so
     * one view of the screen asks once and uses the answer for its count and its page.
     *
     * @param list<mixed> $params of $shown
     * @return list<int>
     */
    public static function folded(Db $db, string $shown = '', array $params = []): array
    {
        return array_map(intval(...), $db->run('SELECT t.idp ' . self::twins() . ($shown !== '' ? ' AND ' . $shown : ''), $params)->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * The folded rows of these shown rows.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>> idp of the shown row => the tool's row
     */
    public static function of(Db $db, array $rows): array
    {
        $ids = array_map(fn (array $r): int => (int) $r['idp'], array_values(array_filter($rows, fn (array $r): bool => ($r['via'] ?? '') !== '')));
        if ($ids === []) {
            return [];
        }
        // a tool's row stands at most ROWS before its change, and the row before it as many again
        $out = [];
        foreach ($db->all('SELECT t.*, c.idp AS shown_row ' . self::twins(max(0, min($ids) - 2 * self::ROWS), max($ids)) . ' AND c.idp IN (' . implode(',', $ids) . ')') as $row) {
            $out[(int) $row['shown_row']] = $row;
        }

        return $out;
    }

    /**
     * FROM … WHERE: the tool's row t and the row c belong together. The neighbours come from one pass over Claude's rows
     * (a window) that carries only the numbers of the rows – with their texts it takes three times as long in a long log. $from and $to bound that pass to a part of the log.
     */
    private static function twins(int $from = 0, int $to = 0): string
    {
        $pairs = self::pairs();
        $results = [];
        foreach (self::PAIRS as [, $area, $actions]) {
            $results[] = "(z.modul = '$area' AND z.akce IN (" . self::list($actions) . '))';
        }
        // tools' rows and the rows tools cause, each with the one before and after it of the same user and connection
        $rows = 'SELECT z.idp, LAG(z.idp) OVER w AS before_row, LEAD(z.idp) OVER w AS after_row FROM {protokol} z'
            . " WHERE z.via <> ''" . ($to > 0 ? " AND z.idp BETWEEN $from AND $to" : '') . " AND (z.modul = 'claude' OR " . implode(' OR ', $results) . ') WINDOW w AS (PARTITION BY z.via, z.kdo ORDER BY z.idp)';
        // the tool's row holds a bare number ("5"), the other one "#5 …"; an interview is written under the number of its application
        $number = "SUBSTRING_INDEX(c.popis, ' ', 1) = CONCAT('#', t.popis)";
        $contradicts = "(t.popis REGEXP '^[0-9]+$' AND c.popis LIKE '#%' AND t.akce <> 'save_interview' AND NOT ($number))";
        $title = "(t.popis <> '' AND c.popis LIKE '#%' AND SUBSTRING(c.popis, LOCATE(' ', c.popis) + 1) = LEFT(t.popis, 80))";
        // "draft edited" is one row for an hour and its time moves with every save (Core\DraftAttribution) – there the record must be the same
        $moment = '(c.cas BETWEEN t.cas AND t.cas + INTERVAL ' . self::SECONDS . " SECOND OR (c.akce = 'draft edited' AND ($number OR $title) AND c.cas BETWEEN t.cas AND t.cas + INTERVAL 1 HOUR))";
        // two calls at once: the row before could have caused the same – then only an equal number decides
        $another = "(q.idp IS NOT NULL AND q.modul = 'claude' AND (q.akce, c.modul, c.akce) IN ($pairs) AND q.cas >= t.cas - INTERVAL " . self::SECONDS . ' SECOND)';

        return "FROM ($rows) n JOIN {protokol} t ON t.idp = n.idp JOIN {protokol} c ON c.idp = n.after_row LEFT JOIN {protokol} q ON q.idp = n.before_row"
            . " WHERE t.modul = 'claude' AND c.idp <= t.idp + " . self::ROWS . " AND (t.akce, c.modul, c.akce) IN ($pairs) AND NOT $contradicts AND $moment AND ($number OR NOT $another)";
    }

    private static function pairs(): string
    {
        $out = [];
        foreach (self::PAIRS as [$tools, $area, $actions]) {
            foreach ($tools as $tool) {
                foreach ($actions as $action) {
                    $out[] = '(' . self::list([$tool, $area, $action]) . ')';
                }
            }
        }

        return implode(', ', $out);
    }

    /** Constants of this class as SQL texts (letters, spaces and underscores only – a unit test checks it). @param list<string> $texts */
    private static function list(array $texts): string
    {
        return "'" . implode("', '", $texts) . "'";
    }

    /** @return list<array{list<string>, string, list<string>}> for the unit test: every tool and action must exist */
    public static function all(): array
    {
        return self::PAIRS;
    }
}
