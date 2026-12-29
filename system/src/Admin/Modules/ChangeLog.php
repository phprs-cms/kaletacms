<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\LogLinks;
use Kaleta\Admin\LogNames;
use Kaleta\Admin\LogTwins;
use Kaleta\Admin\Module;
use Kaleta\Admin\UndoSession;
use Kaleta\Core\Response;

/**
 * Change log - overview of actions in the admin (administrator only), and the Claude sessions that can be undone as a
 * whole (2.17, Core\AgentJournal).
 */
final class ChangeLog extends Module
{
    use UndoSession;

    public const string IDENT = 'changelog';
    public const string NAME = 'Change log';
    public const string GROUP = 'Site care';
    public const string ICON = 'protokol';
    public const bool ADMIN_ONLY = true;

    private const int PER_PAGE = 100;

    protected function actionList(): Response
    {
        $who = $this->request->getInt('user');
        $whereParts = $this->request->get('area');
        $search = mb_substr(trim($this->request->get('search')), 0, 100);
        $by = in_array($this->request->get('by'), ['people', 'claude'], true) ? $this->request->get('by') : '';
        $names = LogNames::areas(array_column($this->db->all('SELECT DISTINCT modul FROM {protokol} ORDER BY modul'), 'modul'));
        // 4.7.0: one option per name – an area renamed in an older version has more codes ("mcp" and "claude")
        $codes = array_values(array_filter($names, fn (array $codes): bool => in_array($whereParts, $codes, true)))[0] ?? [$whereParts];
        // the filter for one row of the log; $t = its alias in the query
        $filter = function (string $t) use ($who, $whereParts, $codes, $search, $by): array {
            $conditions = [];
            $params = [];
            if ($by !== '') {
                $conditions[] = $by === 'claude' ? "$t.via <> ''" : "$t.via = ''"; // made through a Claude connection or by a person in the admin (2.2)
            }
            if ($who > 0) {
                $conditions[] = "$t.kdo = ?";
                $params[] = $who;
            }
            if ($whereParts !== '' && preg_match('/^[a-z_]{2,30}$/D', $whereParts)) {
                $conditions[] = "$t.modul IN (" . implode(',', array_fill(0, count($codes), '?')) . ')';
                array_push($params, ...$codes);
            }
            if ($search !== '') {
                // 3.52 (A9): also the reason Claude gave and the name of who did it
                [$sql, $words] = \Kaleta\Core\Db::likeWords(["$t.popis", "$t.duvod", "$t.jmeno"], $search);
                $conditions[] = $sql;
                array_push($params, ...$words);
            }

            return [implode(' AND ', $conditions), $params];
        };
        // 4.7.0: the row of Claude's tool is folded into the row of what it changed – the count and the pages are of the shown rows
        [$own, $params] = $filter('p');
        [$twin, $twinParams] = $filter('c');
        // numbers only, read once for both: finding the folded rows goes through all that Claude has in the log
        $matching = $this->db->run('SELECT p.idp FROM {protokol} p' . ($own !== '' ? ' WHERE ' . $own : '') . ' ORDER BY p.idp DESC', $params)->fetchAll(\PDO::FETCH_COLUMN);
        $shown = array_keys(array_diff_key(array_flip($matching), array_flip(LogTwins::folded($this->db, $twin, $twinParams))));
        $total = count($shown);
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $pageNumber = $this->pageNumber($total, self::PER_PAGE); // 3.52: past the end = the last page
        $page = array_slice($shown, ($pageNumber - 1) * self::PER_PAGE, self::PER_PAGE);
        $records = $page === [] ? [] : $this->db->all('SELECT * FROM {protokol} WHERE idp IN (' . implode(',', $page) . ') ORDER BY idp DESC');
        $twins = LogTwins::of($this->db, $records);

        return $this->view('list', 'Change log', [
            'records' => $records, 'twins' => $twins, 'links' => LogLinks::of($this->kernel, $records, $twins), 'folded' => count($matching) - $total,
            'users' => $this->db->pairs("SELECT idu, IF(jmeno = '', user, jmeno) FROM {uzivatele} ORDER BY 2"),
            'modules' => $names,
            'who' => $who, 'by' => $by, 'whereParts' => $whereParts, 'search' => $search, 'pageNumber' => $pageNumber, 'pageCount' => $pageCount, 'total' => $total,
        ]);
    }

    /** Claude sessions: the changes one connection made in a row, each undoable as a whole (2.17). */
    protected function actionSessions(): Response
    {
        $sessions = [];
        try {
            $sessions = \Kaleta\Core\AgentJournal::sessions($this->db, 100);
        } catch (\PDOException $e) {
            \Kaleta\Core\Db::rethrowUnlessMissing($e);
            // before the migration
        }

        return $this->view('sessions', 'Claude sessions', ['sessions' => $sessions, 'result' => $this->undoResult()]);
    }

    /** Undo one session (POST): rows changed since by someone else are left alone unless "force" is ticked, also in a second undo. */
    protected function actionUndo(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', 'sessions');
        }
        try {
            $undone = $this->undoSession($this->request->postInt('id'), $this->request->postBool('force'));
        } catch (\InvalidArgumentException | \DomainException $e) {
            return $this->back($e->getMessage(), 'sessions', [], 'chyba');
        }
        $this->app->session->set('undo_result', $undone['left']);

        return $this->back($undone['undone'] ? self::undoneMessage($undone['names']) : '', 'sessions'); // '' = the list says what is in the way
    }
}
