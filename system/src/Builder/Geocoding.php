<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\App;
use Kaleta\Core\Clock;
use Kaleta\Core\Db;
use Kaleta\Core\Geocoder;
use Kaleta\Core\GeocoderRefused;

/**
 * Positions of collection items from their addresses (4.0.14) – the run over one collection behind the Positions screen
 * (Admin\PositionActions) and the MCP tool geocode_collection_items. It keeps no state of its own: what is left is whatever
 * still has an address and no location, so a closed page or a new call just continues.
 *
 * - Only a person starts it (a button under the notice, or Claude on a full connection): nothing runs on save or import.
 * - A filled location is never overwritten; every written item keeps its previous version (Collections::saveVersion).
 * - How precise each position is goes to the choice field location_accuracy (address, street, town, checked), which the
 *   first run adds to the collection – a definition change, so that first run is an administrator's (FIRST_RUN_ADMIN).
 *   A collection with 30 fields gets no such field, nor one whose key location_accuracy is taken by a field of another type
 *   ('taken'); the run goes on without it.
 * - A position a person cleared in the review table is "checked" and empty: no run fills it again (missing()).
 */
final class Geocoding
{
    public const string ACCURACY_KEY = 'location_accuracy';

    /** The options of the accuracy field (form values, never translated): Nominatim's place_rank, or a person's check. */
    public const array ACCURACY = ['address', 'street', 'town', 'checked'];

    /** Labels of the options for the administration (t()). */
    public const array ACCURACY_LABELS = ['address' => 'Exact address', 'street' => 'Street', 'town' => 'Town only', 'checked' => 'Checked by hand'];

    /** At most this many fields a collection has (Collections::sanitizeFields). */
    public const int MAX_FIELDS = 30;

    /** At most this many items of a list in a result (not found, approximate). */
    public const int LIST_MAX = 50;

    public const string FIRST_RUN_ADMIN = 'An administrator runs the first search for positions of this collection (it adds the field Location accuracy).';

    public const string ROLE_REFUSAL = 'Positions are searched for by an editor or an administrator with the Collections section – the search changes items on the site.';

    public const string NO_FIELDS = 'This collection has no address and location fields to search positions for (a short or longer text field with the key address or adresa, and a location field).';

    /**
     * The address field and the location field of a collection: the first location field, and the address the way the
     * Store locator finds it (the key address, else adresa; a short or longer text). Null = nothing to search for.
     *
     * @param array<string, mixed> $collection Collections::byId()
     * @return array{address: string, location: string}|null
     */
    public static function fields(array $collection): ?array
    {
        $pole = (array) ($collection['pole'] ?? []);
        $location = array_values(array_filter($pole, fn (mixed $f): bool => is_array($f) && ($f['typ'] ?? '') === 'poloha'))[0]['klic'] ?? null;
        $address = null;
        foreach (['address', 'adresa'] as $key) {
            foreach ($pole as $f) {
                if (is_array($f) && ($f['klic'] ?? '') === $key && in_array($f['typ'] ?? '', ['text', 'radky'], true)) {
                    $address ??= $key;
                }
            }
        }

        return is_string($location) && $address !== null ? ['address' => $address, 'location' => $location] : null;
    }

    /** @param array<string, mixed> $collection */
    public static function hasAccuracyField(array $collection): bool
    {
        return self::accuracyFieldType($collection) === 'volba';
    }

    /**
     * The type of the collection's field with the key location_accuracy ('' = there is none). Review (4.0.14): the key decides –
     * a field of another type with it is left alone, never a second one added beside it.
     *
     * @param array<string, mixed> $collection
     */
    public static function accuracyFieldType(array $collection): string
    {
        foreach ((array) ($collection['pole'] ?? []) as $f) {
            if (is_array($f) && ($f['klic'] ?? '') === self::ACCURACY_KEY) {
                return (string) ($f['typ'] ?? '');
            }
        }

        return '';
    }

    /**
     * The items of a collection with an address, outside the trash, in every language: missing positions first.
     *
     * @param array<string, mixed> $collection
     * @return list<array{id: int, name: string, language: string, address: string, location: string, accuracy: string}>
     */
    public static function rows(Db $db, array $collection): array
    {
        $fields = self::fields($collection);
        if ($fields === null) {
            return [];
        }
        $rows = [];
        foreach ($db->all('SELECT idp, nazev, jazyk, data FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL ORDER BY poradi, idp', [(int) $collection['idk']]) as $r) {
            $data = json_decode((string) $r['data'], true);
            $data = is_array($data) ? $data : [];
            $address = self::addressText(is_scalar($data[$fields['address']] ?? null) ? (string) $data[$fields['address']] : '');
            if ($address === '') {
                continue;
            }
            $rows[] = ['id' => (int) $r['idp'], 'name' => (string) $r['nazev'], 'language' => (string) $r['jazyk'], 'address' => $address,
                'location' => trim(is_scalar($data[$fields['location']] ?? null) ? (string) $data[$fields['location']] : ''),
                'accuracy' => is_scalar($data[self::ACCURACY_KEY] ?? null) ? (string) $data[self::ACCURACY_KEY] : ''];
        }

        return $rows;
    }

    /**
     * The items with an address and no location – except those a person cleared on purpose (checked and empty).
     *
     * @param array<string, mixed> $collection
     * @param list<array{id: int, name: string, language: string, address: string, location: string, accuracy: string}>|null $rows rows() when the caller has them
     * @return list<array{id: int, name: string, language: string, address: string, location: string, accuracy: string}>
     */
    public static function missing(Db $db, array $collection, ?array $rows = null): array
    {
        return array_values(array_filter($rows ?? self::rows($db, $collection), fn (array $r): bool => $r['location'] === '' && $r['accuracy'] !== 'checked'));
    }

    /** The address as one line for the search ("Hlavní 1\nZlín" → "Hlavní 1, Zlín"; "Hlavní 1<br>Zlín" too, entities decoded). */
    public static function addressText(string $address): string
    {
        $address = (string) preg_replace('#<br\s*/?>|</(p|div|li)>#iu', "\n", $address);
        $address = html_entity_decode(strip_tags($address), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $address) ?: []), fn (string $l): bool => $l !== ''));

        return mb_substr((string) preg_replace('/\s+/u', ' ', implode(', ', $lines)), 0, 300);
    }

    /**
     * Why this person may not run the search on this collection (an English message, the admin shows it through t()), or null.
     *
     * @param array<string, mixed> $collection
     */
    public static function refusal(App $app, array $collection): ?string
    {
        $auth = $app->auth();
        if (!$auth->canPublish() || !$auth->hasModule('collections')) {
            return self::ROLE_REFUSAL;
        }
        if (self::fields($collection) === null) {
            return self::NO_FIELDS;
        }
        if (Geocoder::isOff($app->settings())) {
            return Geocoder::OFF;
        }
        if (self::accuracyFieldType($collection) === '' && count((array) $collection['pole']) < self::MAX_FIELDS && !$auth->isAdmin()) {
            return self::FIRST_RUN_ADMIN;
        }

        return null;
    }

    /**
     * Adds the field Location accuracy (a choice, labelled in the site's default language) when the collection has room.
     * Returns the collection as it is now and what happened: 'added', 'full' (30 fields, none added), 'taken' (the key belongs
     * to a field of another type, none added) or '' (it was there).
     *
     * @param array<string, mixed> $collection
     * @return array{0: array<string, mixed>, 1: string}
     */
    public static function ensureAccuracyField(App $app, array $collection): array
    {
        $type = self::accuracyFieldType($collection);
        if ($type !== '') {
            return [$collection, $type === 'volba' ? '' : 'taken'];
        }
        $pole = (array) $collection['pole'];
        if (count($pole) >= self::MAX_FIELDS) {
            return [$collection, 'full'];
        }
        $label = \Kaleta\Core\Language::runWith(\Kaleta\Core\Language::defaults($app->settings()), fn (): string => t('Location accuracy'));
        $pole[] = ['klic' => self::ACCURACY_KEY, 'popisek' => $label, 'typ' => 'volba', 'moznosti' => self::ACCURACY];
        $clean = Collections::sanitizeFields($pole);
        Collections::update($app->db(), $collection, ['pole' => (string) json_encode($clean, JSON_UNESCAPED_UNICODE)]);
        \Kaleta\Core\ChangeLog::write($app, 'collections', 'field added', mb_substr($collection['seo_link'] . ': ' . self::ACCURACY_KEY, 0, 80));

        $now = Collections::byId($app->db(), (int) $collection['idk']) ?? $collection;

        return [$now, self::hasAccuracyField($now) ? 'added' : 'taken'];
    }

    /**
     * What a run would do now (dry run, the screen): items without a position still to fill (left – a cached position is filled
     * without a request), the items and distinct addresses that would be sent (the cache answers the rest), and the items whose
     * address the map did not know.
     *
     * @param array<string, mixed> $collection
     * @param list<array{id: int, name: string, language: string, address: string, location: string, accuracy: string}>|null $rows rows() when the caller has them
     * @return array{missing: int, left: int, send: int, requests: int, not_found: list<array{id: int, name: string, address: string}>, not_found_count: int}
     */
    public static function plan(App $app, array $collection, ?array $rows = null): array
    {
        $country = $app->settings()->get('company_country');
        $left = 0;
        $send = 0;
        $addresses = [];
        $notFound = [];
        $missing = self::missing($app->db(), $collection, $rows);
        foreach ($missing as $r) {
            $known = Geocoder::known($r['address'], $country);
            if ($known === 'miss') {
                $notFound[] = ['id' => $r['id'], 'name' => $r['name'], 'address' => $r['address']];
                continue;
            }
            $left++; // review (4.0.14): a cached position not written yet (a batch ran out of time) is still to do, not "not found"
            if ($known === null) {
                $send++;
                $addresses[Geocoder::cacheKey($r['address'], $country)] = true;
            }
        }

        return ['missing' => count($missing), 'left' => $left, 'send' => $send, 'requests' => count($addresses), 'not_found' => array_slice($notFound, 0, self::LIST_MAX), 'not_found_count' => count($notFound)];
    }

    /**
     * One batch: the items with an address and no location, one lookup at a time, until $seconds or $maxRequests run out
     * (an address answered by the cache costs nothing, so those are written to the end). The caller checked refusal(). A
     * refusal of the service (or the switch) stops the batch with its message; so does an answer the cache did not keep.
     *
     * @param array<string, mixed> $collection
     * @return array{found: int, approximate: list<array{id: int, name: string, address: string, accuracy: string}>, not_found: list<array{id: int, name: string, address: string}>,
     *               left: int, requests: int, stopped: ?string, field: string}
     */
    public static function step(App $app, array $collection, float $seconds, int $maxRequests): array
    {
        $started = microtime(true);
        $fields = self::fields($collection) ?? throw new \InvalidArgumentException(self::NO_FIELDS);
        [$collection, $field] = self::ensureAccuracyField($app, $collection);
        $withAccuracy = self::hasAccuracyField($collection);
        $country = $app->settings()->get('company_country');
        $found = 0;
        $requests = 0;
        $approximate = [];
        $asked = [];
        $stopped = null;
        foreach (self::missing($app->db(), $collection) as $r) {
            // a lookup may send two requests (the address, then its town): never past $maxRequests
            if (Geocoder::known($r['address'], $country) === null && ($requests + 2 > $maxRequests || microtime(true) - $started >= $seconds)) {
                continue;
            }
            try {
                [$position, $sent] = Geocoder::locate($app, $r['address'], $country);
            } catch (GeocoderRefused $e) {
                $stopped = $e->getMessage();
                break;
            }
            if ($sent > 0) {
                $asked[] = $r['address'];
            }
            $requests += $sent;
            if ($position === null) {
                continue;
            }
            $location = Collections::cleanLocation($position['lat'] . ', ' . $position['lng']);
            if ($location !== null && $location !== '' && self::write($app, $collection, $fields['location'], $r['id'], $location, $withAccuracy ? $position['accuracy'] : null, false)) {
                $found++;
                if ($position['accuracy'] !== 'address' && count($approximate) < self::LIST_MAX) {
                    $approximate[] = ['id' => $r['id'], 'name' => $r['name'], 'address' => $r['address'], 'accuracy' => $position['accuracy']];
                }
            }
        }
        // review (4.0.14): an address asked in this batch that the cache does not know now would be asked again by every next
        // batch (the page submits itself) – stop instead
        if ($stopped === null && array_filter($asked, fn (string $a): bool => Geocoder::known($a, $country) === null) !== []) {
            $stopped = Geocoder::NO_CACHE;
        }
        if ($found > 0) {
            \Kaleta\Core\PageCache::clear(); // item pages, lists and the store map show the positions at once
            \Kaleta\Core\ChangeLog::write($app, 'collections', 'positions found', mb_substr($collection['seo_link'] . ': ' . $found, 0, 80));
        }
        $plan = self::plan($app, $collection);

        return ['found' => $found, 'approximate' => $approximate, 'not_found' => $plan['not_found'], 'left' => $plan['left'], 'requests' => $requests, 'stopped' => $stopped, 'field' => $field];
    }

    /**
     * Writes a position to one item of the collection (and its accuracy, when the collection has the field; null = leave it).
     * A run ($byHand false) never overwrites a filled location; a person's save does – and a position a person clears stays
     * "checked", so no later run fills it again. The previous version is kept.
     * Returns whether the item changed.
     *
     * @param array<string, mixed> $collection
     */
    public static function write(App $app, array $collection, string $locationKey, int $idp, string $location, ?string $accuracy, bool $byHand): bool
    {
        $db = $app->db();
        $item = $db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$idp, (int) $collection['idk']]);
        if ($item === null) {
            return false;
        }
        $data = json_decode((string) $item['data'], true);
        $data = is_array($data) ? $data : [];
        $before = trim(is_scalar($data[$locationKey] ?? null) ? (string) $data[$locationKey] : '');
        if (!$byHand && $before !== '') {
            return false;
        }
        $data[$locationKey] = $location;
        if ($accuracy !== null) {
            $data[self::ACCURACY_KEY] = $location === '' && !$byHand ? '' : $accuracy;
        }
        $json = (string) json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($json === (string) $item['data']) {
            return false;
        }
        $row = ['data' => $json, 'zmeneno' => Clock::now()];
        Collections::saveVersion($app, $item, $row);
        $db->update('kolekce_polozky', $row, ['idp' => $idp]);
        \Kaleta\Core\SearchIndex::item($db, $idp);
        \Kaleta\Core\Notices::recordSave($app, $collection, $item, $row, $idp);

        return true;
    }
}
