<?php

declare(strict_types=1);

namespace Kaleta\Core;

/** The first category of News (4.1.7 moved down from Admin\Modules\Categories: settings saved over MCP need it too). */
final class NewsCategories
{
    /**
     * News needs at least one category. When there is none (news enabled only after installation), it creates the default
     * "Aktuality" in the site language, as the installation does. Returns the id of the new category, or null when one exists.
     */
    public static function createDefault(Db $db, Settings $s): ?int
    {
        if ($db->value('SELECT 1 FROM {kategorie} LIMIT 1') !== null) {
            return null;
        }
        $name = Language::runWith(Language::defaults($s), fn (): string => t('Aktuality'));

        return $db->insert('kategorie', ['nazev' => $name, 'seo_link' => slugify($name), 'popis' => '']);
    }
}
