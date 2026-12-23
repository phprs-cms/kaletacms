<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Db;
use Kaleta\Core\Demo;
use Kaleta\Core\Requests;

/**
 * The section "Ask Claude" of the left menu (4.5.0): the requests that wait for a person first, then the newest open ones, and
 * finished ones only when there is no other. Whoever may open the requests sees all of them, as in their list. It runs on every
 * screen, so it reads titles and states only – no text of a message and nothing of the undo journal.
 */
final class MenuRequests
{
    public const int LIMIT = 5;

    /** How many open requests are read – and so the most the count says (the menu writes 99+). */
    private const int READ = 100;

    /** @param array<string, class-string<Module>> $modules the modules the person may open (without the Claude feature there are no requests) */
    public static function shown(array $modules): bool
    {
        return isset($modules['requests']) && !Demo::active();
    }

    /** @return array{items: list<array{id: int, title: string, words: string, waiting: bool}>, waiting: int} */
    public static function read(Db $db): array
    {
        $rows = 'SELECT r.id, r.title, ' . Requests::stateSql() . " AS state, IF(r.status = 'in_progress', (SELECT m.sender FROM {request_messages} m WHERE m.request_id = r.id ORDER BY m.id DESC LIMIT 1), '') AS last FROM {requests} r";
        $open = $db->all("SELECT * FROM ({$rows}) q WHERE state NOT IN ('done', 'declined') ORDER BY state IN ('review', 'undone') OR (state = 'in_progress' AND last = 'claude') DESC, id DESC LIMIT " . self::READ);

        return self::pick($open !== [] ? $open : $db->all($rows . ' ORDER BY r.id DESC LIMIT ' . self::LIMIT));
    }

    /**
     * @param list<array<string, mixed>> $rows id, title, state and the sender of the last message, in the order of the menu
     * @return array{items: list<array{id: int, title: string, words: string, waiting: bool}>, waiting: int}
     */
    public static function pick(array $rows): array
    {
        $items = array_map(static function (array $r): array {
            $wrote = $r['state'] === 'in_progress' && $r['last'] === 'claude';

            return ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'words' => RequestState::short((string) $r['state'], $wrote), 'waiting' => $wrote || in_array($r['state'], ['review', 'undone'], true)];
        }, $rows);

        return ['items' => array_slice($items, 0, self::LIMIT), 'waiting' => count(array_filter(array_column($items, 'waiting')))];
    }
}
