<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 3.61 (ADMIN-8): the trash of pages in one place – the admin delete, the bulk action of the page list, MCP trash_page and
 * restore_from_trash, permanent deletion and the scheduled emptying (Core\Scheduler, task "trash"). Every write here touches
 * only the rows on the right side of the trash (smazano IS NULL / IS NOT NULL), so a page already in the trash keeps the date
 * it went there and a live page is never "restored". Permissions, messages and the change log stay with each caller.
 */
final class PageTrash
{
    /** The code of the \DomainException trash() throws for the home page; any other refusal is the caller's $guard. */
    public const int HOME_PAGE = 1;

    /**
     * Moves a page to the trash: hidden, off the publish queue, with the date. The home page never goes there. $guard gets
     * the published build of the page before the move and refuses with a \DomainException – the callers pass
     * Builder\Publisher::guardRemoval (a page with a published job application form only for a user who may open
     * Applications, 3.50.1 review); Core does not name Builder (unit 3100). Returns false when no page outside the trash has the id.
     *
     * @param callable(?string): void $guard
     * @throws \DomainException code HOME_PAGE for the home page, otherwise the refusal of $guard
     */
    public static function trash(App $app, int $ids, callable $guard): bool
    {
        if ($ids === $app->settings()->int('home_page')) {
            throw new \DomainException('The home page cannot go to the trash.', self::HOME_PAGE);
        }
        $db = $app->db();
        $build = $db->value('SELECT stavba FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$ids]);
        $guard(is_string($build) ? $build : null);
        $moved = $db->run('UPDATE {stranky} SET smazano = ?, zobrazit = 0, show_on_publish = 0 WHERE ids = ? AND smazano IS NULL', [Clock::now(), $ids])->rowCount() > 0;
        if ($moved) {
            PageCache::clear();
        }

        return $moved;
    }

    /**
     * Brings a page back from the trash. It stays hidden (trash() hid it) – only the user publishes it, so the time it was
     * scheduled for goes too (4.1.5: past by now, the background job would publish it at once). Returns the address
     * it had, null = not in the trash. The caller then gives it a free address when the news or the system took the old one
     * meanwhile (Admin\Modules\Pages::freeRestoredSlug – Core stays below the admin layer, unit 3100).
     */
    public static function restore(Db $db, int $ids): ?string
    {
        $old = (string) $db->value('SELECT seo_link FROM {stranky} WHERE ids = ? AND smazano IS NOT NULL', [$ids]);
        if ($db->run('UPDATE {stranky} SET smazano = NULL, zverejnit_od = NULL WHERE ids = ? AND smazano IS NOT NULL', [$ids])->rowCount() === 0) {
            return null;
        }
        PageCache::clear();

        return $old;
    }

    /** Deletes a page in the trash permanently, with its team thread (3.26). False = no such page in the trash. */
    public static function purge(Db $db, int $ids): bool
    {
        if ($db->run('DELETE FROM {stranky} WHERE ids = ? AND smazano IS NOT NULL', [$ids])->rowCount() === 0) {
            return false;
        }
        Comments::forget($db, [Comments::page($ids)]);

        return true;
    }

    /** Pages in the trash longer than Retention::TRASH_DAYS are deleted permanently, with their team threads. Returns how many. */
    public static function purgeExpired(Db $db): int
    {
        $before = Clock::at('-' . Retention::TRASH_DAYS . ' days');
        $ids = array_map(fn (array $r): int => (int) $r['ids'], $db->all('SELECT ids FROM {stranky} WHERE smazano < ?', [$before]));
        if ($ids === []) {
            return 0;
        }
        $deleted = $db->run('DELETE FROM {stranky} WHERE smazano < ?', [$before])->rowCount();
        Comments::forget($db, array_map(Comments::page(...), $ids));

        return $deleted;
    }
}
