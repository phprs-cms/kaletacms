<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\AgentJournal;

/**
 * Taking back a whole Claude session and telling it in names (4.4.0) – the one way behind Claude sessions in the change log and
 * "Take back" in a request. The caller has checked that an administrator asks.
 */
trait UndoSession
{
    /**
     * names = what went back, left = what stayed: changed by somebody since, blocked, not followed by the journal.
     *
     * @return array{undone: bool, names: list<string>, left: array{changed: list<string>, blocked: list<string>, untracked: list<string>}}
     * @throws \InvalidArgumentException|\DomainException the session does not exist, or was undone already
     */
    private function undoSession(int $id, bool $force = false): array
    {
        $names = JournalNames::ofSession($this->db, $id); // before the undo: it changes and deletes the rows
        $result = AgentJournal::undo($this->app, $id, $force);
        // 4.3.3: what stayed and what went back by name; a row someone changed since is named as it is now
        $left = ['changed' => [], 'blocked' => []];
        foreach ($result['conflicts'] as $c) {
            $row = JournalNames::id($c['table'], $c['key']);
            $changed = $c['reason'] === AgentJournal::CHANGED;
            $left[$changed ? 'changed' : 'blocked'][] = ($changed ? JournalNames::current($this->db, $c['table'], $c['key']) : null) ?? $names[$row] ?? JournalNames::name($c['table'], $c['key'], []);
            unset($names[$row]);
        }
        // a deleted file never comes back: it is told by its name instead of the journal's note about "a file"
        $untracked = array_map(JournalNames::untracked(...), array_filter($result['untracked'], fn (string $note): bool => !str_starts_with($note, 'media: ' . AgentJournal::FILE_GONE)));
        foreach ($result['gone'] as $key) {
            $row = JournalNames::id('media', $key);
            $untracked[] = t('%s – deleted from the disk for good', $names[$row] ?? JournalNames::name('media', $key, []));
            unset($names[$row]);
        }
        $unique = fn (array $list): array => array_values(array_unique($list));

        return ['undone' => $result['undone'], 'names' => self::told($names),
            'left' => ['changed' => $unique($left['changed']), 'blocked' => $unique($left['blocked']), 'untracked' => $unique($untracked)]];
    }

    /** What the last undo left as it is, once – for views/admin/undo_result.php. @return array{changed: list<string>, blocked: list<string>, untracked: list<string>}|null */
    private function undoResult(): ?array
    {
        $result = $this->app->session->get('undo_result');
        if ($result !== null) {
            $this->app->session->set('undo_result', null);
        }

        return is_array($result) ? $result : null;
    }

    /** @param list<string> $names */
    private static function undoneMessage(array $names): string
    {
        return $names === [] ? 'The session is undone.' : (count($names) > 8 ? t('The session is undone. Taken back: %s and %d more.', implode(', ', array_slice($names, 0, 8)), count($names) - 8)
            : t('The session is undone. Taken back: %s.', implode(', ', $names)));
    }

    /** Names for a person, each once; the versions only follow what is named. @param array<string> $names @return list<string> */
    private static function told(array $names): array
    {
        $names = array_values(array_unique($names));

        return array_values(array_diff($names, [t(JournalNames::OTHER)])) ?: $names;
    }
}
