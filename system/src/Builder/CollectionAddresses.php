<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\Db;
use Kaleta\Core\LinkHealing;
use Kaleta\Core\Settings;

/**
 * 4.1.5: what has to follow when a collection gets a new address – everything on the site that names it by the old one.
 * Called by the one path that writes it (Collections::update), inside its transaction. The history of builds keeps what it was.
 */
final class CollectionAddresses
{
    /**
     * The collection moved: builds, the fields linking to it, the rules of pop-ups and of site part variants, and two
     * settings name a collection by its address (only keys named "kolekce" change, never a text that reads the same).
     */
    public static function collectionMoved(Db $db, string $old, string $new): void
    {
        $slug = fn (mixed $value): mixed => $value === $old ? $new : $value;
        LinkHealing::inBuilds($db, $old, function (array $node) use ($slug): array {
            if (isset($node['kolekce'])) {
                $node['kolekce'] = is_array($node['kolekce']) && array_is_list($node['kolekce']) ? array_map($slug, $node['kolekce']) : $slug($node['kolekce']);
            }

            return $node;
        }, ['kolekce' => ['pole'], 'popupy' => ['pravidla'], 'casti' => ['pravidla']]);
        $settings = new Settings($db);
        foreach (['preorder_collection', 'screen_collections'] as $key) {
            $stored = explode(',', $settings->get($key));
            $renamed = array_map(fn (string $s): string => (string) $slug(trim($s)), $stored);
            if (in_array($new, $renamed, true) && $renamed !== $stored) {
                $settings->set($key, implode(',', $renamed));
            }
        }
    }
}
