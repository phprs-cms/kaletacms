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

    /** How many waiting requests are read – and so the most the count says (the menu writes 99+). */
    private const int READ = 100;

    /** @param array<string, class-string<Module>> $modules the modules the person may open (without the Claude feature there are no requests) */
    public static function shown(array $modules): bool
    {
        return isset($modules['requests']) && !Demo::active();
    }

    /**
     * What waits is decided by Requests::waiting() alone, as on the dashboard – the menu and the dashboard name the same ones.
     *
     * @return array{items: list<array{id: int, title: string, words: string, waiting: bool}>, waiting: int}
     */
    public static function read(Db $db, int $userId): array
    {
        $waiting = Requests::waiting($db, $userId, self::READ);
        $missing = self::LIMIT - count($waiting);
        $rows = 'SELECT r.id, r.title, ' . Requests::stateSql() . ' AS state FROM {requests} r';
        $open = $missing <= 0 ? [] : $db->all("SELECT * FROM ({$rows}) q WHERE state IN ('new', 'in_progress')"
            . ($waiting === [] ? '' : ' AND id NOT IN (' . implode(', ', array_column($waiting, 'id')) . ')') . ' ORDER BY id DESC LIMIT ' . $missing);

        return self::pick($waiting, $waiting !== [] || $open !== [] ? $open : $db->all($rows . ' ORDER BY r.id DESC LIMIT ' . self::LIMIT));
    }

    /**
     * @param list<array<string, mixed>> $waiting id, title and state, from Requests::waiting()
     * @param list<array<string, mixed>> $others the ones after them, in the order of the menu
     * @return array{items: list<array{id: int, title: string, words: string, waiting: bool}>, waiting: int}
     */
    public static function pick(array $waiting, array $others): array
    {
        $item = static fn (array $r, bool $waits): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'],
            // an open request waits for a person only because Claude wrote last
            'words' => RequestState::short((string) $r['state'], $waits && in_array($r['state'], ['new', 'in_progress'], true)), 'waiting' => $waits];
        $items = [...array_map(fn (array $r): array => $item($r, true), $waiting), ...array_map(fn (array $r): array => $item($r, false), $others)];

        return ['items' => array_slice($items, 0, self::LIMIT), 'waiting' => count($waiting)];
    }
}
