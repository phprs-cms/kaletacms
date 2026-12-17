<?php

declare(strict_types=1);

namespace Kaleta\Mcp\Handlers;

use Kaleta\Builder\Collections;
use Kaleta\Builder\Geocoding;
use Kaleta\Mcp\Schema;
use Kaleta\Mcp\Untrusted;

/**
 * MCP tool geocode_collection_items (4.0.14, Builder\Geocoding): positions of collection items from their addresses, from
 * OpenStreetMap Nominatim – the Positions screen of a collection over MCP. A write tool (a drafts-only or read-only
 * connection never runs it), open-world, on demand (listed only by "all"). One call is one batch; the caller repeats it until
 * left is 0, as with import_wordpress. English only (no Translator row). Part of Mcp\Tools.
 *
 * @phpstan-ignore trait.unused
 */
trait GeocodeTools
{
    /**
     * The MCP definitions of the tools in this trait: stored name => [description, input schema].
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function geocodeToolsDefinitions(): array
    {
        return [
            'geocode_collection_items' => ['Finds the positions (latitude, longitude) of collection items that have an address and no location – the stores or branches of a store map (editors and administrators). '
                . 'It sends the item addresses from this site to OpenStreetMap Nominatim (OpenStreetMap Foundation), one per second, with the site\'s address as the referrer: only addresses of businesses, never of private persons, and only when the user asks. '
                . 'One call is one batch (about 20 seconds, at most 15 lookups); call it again until left is 0. A filled location is never overwritten. '
                . 'The first call adds the choice field location_accuracy (address, street, town, checked) – an administrator\'s connection makes it. '
                . 'The result lists approximate positions (street or town only) and not_found items: check them with the user and correct a position with save_collection_item (values {"location": "50.08, 14.42", "location_accuracy": "checked"}). '
                . 'dry_run: true sends nothing and says how many addresses a run would send.',
                Schema::object(['collection' => Schema::text('collection slug'),
                    'dry_run' => ['type' => 'boolean', 'description' => 'true = send nothing, only say what a run would do']], ['collection'])],
        ];
    }

    /** geocode_collection_items */
    private function toolGeocodeCollectionItems(string $name, array $a): mixed
    {
        $k = Collections::bySlug($this->app->db(), (string) ($a['collection'] ?? '')) ?? throw new \InvalidArgumentException('The collection does not exist. Use list_collections.');
        $refusal = Geocoding::refusal($this->app, $k);
        $mark = fn (array $list): array => array_map(fn (array $row): array => $row + Untrusted::mark(['name', 'address']), $list);
        if (filter_var($a['dry_run'] ?? false, FILTER_VALIDATE_BOOL)) {
            if ($refusal === Geocoding::ROLE_REFUSAL || $refusal === Geocoding::NO_FIELDS) {
                throw new \DomainException($refusal);
            }
            $plan = Geocoding::plan($this->app, $k);

            return ['dry_run' => true, 'missing' => $plan['missing'], 'left' => $plan['left'], 'would_send' => $plan['requests']]
                + ($plan['not_found'] !== [] ? ['not_found' => $mark($plan['not_found'])] : [])
                + ($plan['not_found_count'] > count($plan['not_found']) ? ['not_found_count' => $plan['not_found_count']] : [])
                + ($refusal !== null ? ['refused' => $refusal] : []);
        }
        if ($refusal !== null) {
            throw new \DomainException($refusal);
        }
        @set_time_limit(60);
        $r = Geocoding::step($this->app, $k, 20.0, 15);

        return ['found' => $r['found'], 'left' => $r['left'], 'sent' => $r['requests']]
            + ($r['approximate'] !== [] ? ['approximate' => $mark($r['approximate'])] : [])
            + ($r['not_found'] !== [] ? ['not_found' => $mark($r['not_found'])] : [])
            + ($r['field'] === 'added' ? ['field_added' => Geocoding::ACCURACY_KEY] : [])
            + ($r['field'] === 'full' ? ['field_note' => 'The collection has 30 fields, so the accuracy of the positions is not stored.'] : [])
            + ($r['field'] === 'taken' ? ['field_note' => 'The collection has a field location_accuracy that is not a choice, so the accuracy of the positions is not stored.'] : [])
            + ($r['stopped'] !== null ? ['stopped' => $r['stopped']] : [])
            + ['next' => match (true) {
                $r['stopped'] !== null => 'Stop here and tell the user; do not call again now.',
                $r['left'] > 0 => 'Call geocode_collection_items again with the same collection until left is 0.',
                default => 'Done. Check the approximate and not_found items with the user; the Positions screen of the collection in the administration has a review table with links to the map.',
            }];
    }
}
