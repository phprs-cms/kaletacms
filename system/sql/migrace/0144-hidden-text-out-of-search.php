<?php
/**
 * Kaleta 3.57.1: the text a page's display conditions hide from an anonymous visitor (shown only to signed-in people, only
 * with a URL parameter, only from or until a date – Core\BuildText::hides) leaves the texts made before the update.
 *  1. ka_stranky.text of every page whose published build has such an element is made again from the build (what the
 *     search snippets, llms.txt, the .md version and the API read) – by the rule of Builder\Publisher::page: an empty text
 *     keeps the text of before only when the build has no text at all, hidden or not.
 *  2. The search text (hledani) of those pages, and of the pages that use a component holding such an element
 *     (Core\SearchIndex::componentChanged), is emptied: the index job and the search page fill it again from the build.
 *
 * Only pages and components whose build mentions "podminky" are read. Under the code of an older release (the update
 * request of 3.57.0 or older runs this file with its own classes, whose BuildText still writes the hidden text) nothing
 * is written: the name goes into data_migrations_unfinished and the first request of the new code does the work (the
 * 0120 pattern). Safe to run again: the text is made from the build each time, and an emptied search text is filled again.
 */

declare(strict_types=1);

use Kaleta\Core\Db;
use Kaleta\Core\Settings;

return static function (Db $db, Settings $settings): void {
    $name = '0144-hidden-text-out-of-search';
    $others = array_values(array_filter(explode(',', $settings->get('data_migrations_unfinished')), static fn (string $n): bool => $n !== '' && $n !== $name));
    $finish = static function (bool $left) use ($settings, $name, $others): void {
        $settings->set('data_migrations_unfinished', implode(',', $left ? [...$others, $name] : $others));
    };
    $current = !defined('KALETA_MIGRATION_AS_OLD_CODE') && in_array($name, \Kaleta\Core\Migration::DATA, true)
        && method_exists(\Kaleta\Core\BuildText::class, 'hides') && method_exists(\Kaleta\Core\SearchIndex::class, 'componentChanged');
    if (!$current) {
        $finish(true);

        return;
    }

    // does a tree hold an element the conditions hide (at any depth)?
    $hides = static function (array $children) use (&$hides): bool {
        foreach ($children as $p) {
            if (is_array($p) && (\Kaleta\Core\BuildText::hides($p) || (is_array($p['deti'] ?? null) && $hides($p['deti'])))) {
                return true;
            }
        }

        return false;
    };
    $search = (int) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'db_version'") >= \Kaleta\Core\SearchIndex::DB_VERSION;

    foreach ($db->all("SELECT ids, text, stavba FROM {stranky} WHERE stavba IS NOT NULL AND stavba LIKE '%podminky%'") as $row) {
        $build = json_decode((string) $row['stavba'], true);
        if (!is_array($build) || !is_array($build['deti'] ?? null) || !$hides($build['deti'])) {
            continue;
        }
        $text = \Kaleta\Core\BuildText::of($build);
        if ($text === '' && \Kaleta\Core\BuildText::of($build, true) === '') {
            $text = (string) $row['text'];
        }
        $db->run('UPDATE {stranky} SET text = ?' . ($search ? ', hledani = NULL' : '') . ' WHERE ids = ?', [$text, (int) $row['ids']]);
    }
    if ($search) {
        foreach ($db->all("SELECT idm, stavba FROM {komponenty} WHERE stavba IS NOT NULL AND stavba LIKE '%podminky%'") as $row) {
            $build = json_decode((string) $row['stavba'], true);
            if (is_array($build) && is_array($build['deti'] ?? null) && $hides($build['deti'])) {
                \Kaleta\Core\SearchIndex::componentChanged($db, (int) $row['idm']);
            }
        }
    }
    $finish(false);
};
