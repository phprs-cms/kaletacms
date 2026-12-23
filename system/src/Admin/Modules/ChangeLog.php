<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\JournalNames;
use Kaleta\Admin\Module;
use Kaleta\Core\Response;

/**
 * Change log - overview of actions in the admin (administrator only), and the Claude sessions that can be undone as a
 * whole (2.17, Core\AgentJournal).
 */
final class ChangeLog extends Module
{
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
        $conditions = [];
        $params = [];
        if ($by !== '') {
            $conditions[] = $by === 'claude' ? "via <> ''" : "via = ''"; // made through a Claude connection or by a person in the admin (2.2)
        }
        if ($who > 0) {
            $conditions[] = 'kdo = ?';
            $params[] = $who;
        }
        if ($whereParts !== '' && preg_match('/^[a-z_]{2,30}$/D', $whereParts)) {
            $conditions[] = 'modul = ?';
            $params[] = $whereParts;
        }
        if ($search !== '') {
            // 3.52 (A9): also the reason Claude gave and the name of who did it
            [$sql, $words] = \Kaleta\Core\Db::likeWords(['popis', 'duvod', 'jmeno'], $search);
            $conditions[] = $sql;
            array_push($params, ...$words);
        }
        $sql = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $total = (int) $this->db->value('SELECT COUNT(*) FROM {protokol}' . $sql, $params);
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $pageNumber = $this->pageNumber($total, self::PER_PAGE); // 3.52: past the end = the last page

        return $this->view('list', 'Change log', [
            'records' => $this->db->all('SELECT * FROM {protokol}' . $sql . ' ORDER BY idp DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($pageNumber - 1) * self::PER_PAGE), $params),
            'users' => $this->db->pairs("SELECT idu, IF(jmeno = '', user, jmeno) FROM {uzivatele} ORDER BY 2"),
            'modules' => array_column($this->db->all('SELECT DISTINCT modul FROM {protokol} ORDER BY modul'), 'modul'),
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
        $result = $this->app->session->get('undo_result');
        $this->app->session->set('undo_result', null);

        return $this->view('sessions', 'Claude sessions', ['sessions' => $sessions, 'result' => is_array($result) ? $result : null]);
    }

    /** Undo one session (POST): rows changed since by someone else are left alone unless "force" is ticked, also in a second undo. */
    protected function actionUndo(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', 'sessions');
        }
        $names = JournalNames::ofSession($this->db, $this->request->postInt('id')); // before the undo: it changes and deletes the rows
        try {
            $result = \Kaleta\Core\AgentJournal::undo($this->app, $this->request->postInt('id'), $this->request->postBool('force'));
        } catch (\InvalidArgumentException | \DomainException $e) {
            return $this->back($e->getMessage(), 'sessions', [], 'chyba');
        }
        // 4.3.3: what stayed and what went back by name; a row someone changed since is named as it is now
        $left = ['changed' => [], 'blocked' => []];
        foreach ($result['conflicts'] as $c) {
            $id = JournalNames::id($c['table'], $c['key']);
            $changed = $c['reason'] === \Kaleta\Core\AgentJournal::CHANGED;
            $left[$changed ? 'changed' : 'blocked'][] = ($changed ? JournalNames::current($this->db, $c['table'], $c['key']) : null) ?? $names[$id] ?? JournalNames::name($c['table'], $c['key'], []);
            unset($names[$id]);
        }
        // a deleted file never comes back: it is told by its name instead of the journal's note about "a file"
        $untracked = array_map(JournalNames::untracked(...), array_filter($result['untracked'], fn (string $note): bool => !str_starts_with($note, 'media: ' . \Kaleta\Core\AgentJournal::FILE_GONE)));
        foreach ($result['gone'] as $key) {
            $id = JournalNames::id('media', $key);
            $untracked[] = t('%s – deleted from the disk for good', $names[$id] ?? JournalNames::name('media', $key, []));
            unset($names[$id]);
        }
        $this->app->session->set('undo_result', array_map(fn (array $list): array => array_values(array_unique($list)), $left + ['untracked' => $untracked]));
        $names = array_values(array_unique($names));
        $names = array_values(array_diff($names, [t(JournalNames::OTHER)])) ?: $names; // the versions follow what is named
        $shown = implode(', ', array_slice($names, 0, 8));

        return $this->back(match (true) {
            !$result['undone'] => '', // the list says what is in the way
            $names === [] => 'The session is undone.',
            count($names) > 8 => t('The session is undone. Taken back: %s and %d more.', $shown, count($names) - 8),
            default => t('The session is undone. Taken back: %s.', $shown),
        }, 'sessions');
    }
}
