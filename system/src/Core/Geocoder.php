<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Positions of addresses from OpenStreetMap Nominatim (4.0.14) – one address at a time, only when a person starts it
 * (Builder\Geocoding: the Positions screen of a collection, or the MCP tool geocode_collection_items on a full connection).
 * Nothing here runs by itself: no job, no cron, nothing on save or import (the Nominatim usage policy: no periodic or bulk
 * geocoding, at most one request a second from one application, results cached, a way to switch it off).
 *
 * - Only the address text and the country code leave the server, with "Kaleta/<version> (+https://kaletacms.com)" as the
 *   User-Agent and the site's address as the Referer, so the OpenStreetMap Foundation can tell sites apart and block one.
 * - One request at a time per site, at least MIN_INTERVAL apart (throttle(): a lock file in storage/geocode).
 * - Every answer – a position or a miss – is cached in storage/geocode/cache.json (CACHE_MAX entries, a miss MISS_DAYS days),
 *   so the same address is never asked twice; language versions of an item share the lookup, and the fallback query (the
 *   town) is cached under its own key, so twenty branches in one town ask for the town once. The file is read once a request.
 *   An answer that cannot be stored stops the run (NO_CACHE): without the cache the same addresses would be sent again.
 * - 403 or 429 stops the run (GeocoderRefused) – never a retry loop; so does an answer that is not a result list, which is
 *   never cached as a miss. 400, 404 and 414 are a miss of that one address. So does the switch in the signed update manifest
 *   ("geocoding": false, Core\Updater::geocodingState → setting geocoding_off): the OSMF can ask Kaleta to stop without a release.
 * - HTTPS only, no redirects, at most MAX_BYTES. Tests: Connectors::url() turns the address into the fake service
 *   (KALETA_CONNECTORS_FAKE) – only then is plain http allowed.
 */
final class Geocoder
{
    public const string ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    /** Seconds between two requests of this site (the policy: an absolute maximum of one a second). */
    public const float MIN_INTERVAL = 1.1;

    public const int TIMEOUT = 8;

    public const int MAX_BYTES = 200 * 1024;

    /** Entries the cache keeps (the oldest go first). */
    public const int CACHE_MAX = 5000;

    /** Days a miss stays cached – an address the map did not know may be added to it later. */
    public const int MISS_DAYS = 30;

    public const string USER_AGENT_SUFFIX = ' (+https://kaletacms.com)';

    /** English messages (MCP); the administration shows them through t(). */
    public const string OFF = 'Geocoding is switched off for all Kaleta sites at the request of the OpenStreetMap Foundation.';

    public const string REFUSED = 'OpenStreetMap Nominatim refused the request (too many requests, or this site is blocked). The search stopped; try again later, or enter the positions by hand.';

    public const string UNREACHABLE = 'OpenStreetMap Nominatim could not be reached from this server. The search stopped; try again later, or enter the positions by hand.';

    public const string NO_CACHE = 'The answers of OpenStreetMap Nominatim could not be stored on this server (storage/geocode is not writable, or the disk is full). The search stopped, so the same addresses are not sent again.';

    /** The place_rank of a settlement (a town, a village, a district, a postcode area): the only hit a fallback query may give. */
    public const array FALLBACK_RANKS = [13, 25];

    /** The cache of this request (readCache), null = not read yet. @var array<string, array<string, mixed>>|null */
    private static ?array $cache = null;

    /** Is geocoding switched off for every Kaleta site (the signed update manifest said "geocoding": false)? */
    public static function isOff(Settings $s): bool
    {
        return $s->get('geocoding_off') === '1';
    }

    public static function folder(): string
    {
        return KALETA_ROOT . '/storage/geocode';
    }

    /** Has this site ever asked Nominatim (the processing record says so)? */
    public static function used(): bool
    {
        return is_file(self::folder() . '/cache.json');
    }

    /**
     * The position of an address: from the cache, else Nominatim, else Nominatim with the fallback query (a settlement only,
     * always "town"; cached under its own key). Returns the position (null = not found) and the number of requests that went
     * out (0 = the cache answered).
     *
     * @return array{0: array{lat: string, lng: string, accuracy: string}|null, 1: int}
     * @throws GeocoderRefused when the run must stop
     */
    public static function locate(App $app, string $address, string $country): array
    {
        $key = self::cacheKey($address, $country);
        $cached = self::cached($key);
        if ($cached !== false) {
            return [$cached, 0];
        }
        if (self::isOff($app->settings())) {
            throw new GeocoderRefused(self::OFF);
        }
        $requests = 1;
        $hit = self::request($app, $address, $country);
        $position = $hit === null ? null : ['lat' => $hit['lat'], 'lng' => $hit['lng'], 'accuracy' => self::accuracy($hit)];
        $fallback = $hit === null ? self::fallbackQuery($address) : '';
        if ($fallback !== '' && mb_strtolower($fallback) !== mb_strtolower(trim($address))) {
            $townKey = self::cacheKey($fallback, $country, 'town');
            $position = self::cached($townKey);
            if ($position === false) {
                $requests++;
                $town = self::request($app, $fallback, $country);
                // review (4.0.14): only a settlement – a country, a region or a street found by the last comma part is a miss
                $position = $town !== null && $town['place_rank'] >= self::FALLBACK_RANKS[0] && $town['place_rank'] <= self::FALLBACK_RANKS[1]
                    ? ['lat' => $town['lat'], 'lng' => $town['lng'], 'accuracy' => 'town'] : null;
                self::remember($townKey, $position);
            }
        }
        self::remember($key, $position);

        return [$position, $requests];
    }

    /**
     * Is a cached answer for this address there and still good (a miss for MISS_DAYS days)? 'hit' (a position the next run
     * writes without asking), 'miss' (the map did not know it), null (not asked yet).
     */
    public static function known(string $address, string $country): ?string
    {
        $answer = self::cached(self::cacheKey($address, $country));

        return $answer === false ? null : ($answer === null ? 'miss' : 'hit');
    }

    /**
     * The good cached answer under a key: a position, null (a miss), false (none).
     *
     * @return array{lat: string, lng: string, accuracy: string}|null|false
     */
    private static function cached(string $key): array|null|false
    {
        $entry = self::readCache()[$key] ?? null;
        if ($entry === null || !self::fresh($entry)) {
            return false;
        }

        return isset($entry['lat'], $entry['lng'], $entry['a']) ? ['lat' => (string) $entry['lat'], 'lng' => (string) $entry['lng'], 'accuracy' => (string) $entry['a']] : null;
    }

    /**
     * How precise a Nominatim result is, by its place_rank: 28 and more is a house (address), 26–27 a street, anything
     * lower a town or an area.
     *
     * @param array<string, mixed> $result
     */
    public static function accuracy(array $result): string
    {
        $rank = (int) (is_numeric($result['place_rank'] ?? null) ? $result['place_rank'] : 0);

        return $rank >= 28 ? 'address' : ($rank >= 26 ? 'street' : 'town');
    }

    /**
     * The second try for an address the map did not find: its last comma part ("Hlavná 12, 911 01 Trenčín" → "911 01 Trenčín"),
     * or without a comma the address without its house-number tokens ("Bolešov 448" → "Bolešov"). '' = nothing to try, also
     * a part without a letter (a postcode alone). Whatever it finds counts only as a settlement (locate, FALLBACK_RANKS).
     */
    public static function fallbackQuery(string $address): string
    {
        $address = trim((string) preg_replace('/\s+/u', ' ', $address));
        if (str_contains($address, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $address)), fn (string $p): bool => $p !== ''));

            $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';

            return preg_match('/\p{L}/u', $last) === 1 ? $last : '';
        }
        $words = array_filter(explode(' ', $address), fn (string $w): bool => preg_match('#^\d+[a-z]?(/\d+[a-z]?)?$#iuD', $w) !== 1);
        $rest = trim(implode(' ', $words));

        return preg_match('/\p{L}/u', $rest) === 1 ? $rest : '';
    }

    /** The cache key of an address: lower case, whitespace collapsed, with the country ($kind 'town' = a fallback query). */
    public static function cacheKey(string $address, string $country, string $kind = ''): string
    {
        return sha1(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $address))) . '|' . strtolower(trim($country)) . ($kind !== '' ? '|' . $kind : ''));
    }

    /** @param array<string, mixed> $entry */
    private static function fresh(array $entry): bool
    {
        return isset($entry['lat']) || (int) ($entry['t'] ?? 0) > Clock::time() - self::MISS_DAYS * 86400;
    }

    /**
     * The cache, read from the file once a request (review 4.0.14: a plan of a big collection asks it for every item).
     *
     * @return array<string, array<string, mixed>>
     */
    private static function readCache(): array
    {
        if (self::$cache === null) {
            $file = self::folder() . '/cache.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$cache = is_array($data) ? array_filter($data, 'is_array') : [];
        }

        return self::$cache;
    }

    /**
     * Stores an answer (null = a miss) under the lock, merged with what other requests stored meanwhile.
     *
     * @param array{lat: string, lng: string, accuracy: string}|null $position
     * @throws GeocoderRefused (NO_CACHE) when it cannot be stored – the run stops instead of sending the same address again
     */
    private static function remember(string $key, ?array $position): void
    {
        if (!is_dir(self::folder()) && !@mkdir(self::folder(), 0775, true)) {
            throw new GeocoderRefused(self::NO_CACHE);
        }
        $handle = @fopen(self::folder() . '/cache.json', 'c+');
        if ($handle === false) {
            throw new GeocoderRefused(self::NO_CACHE);
        }
        try {
            flock($handle, LOCK_EX);
            $data = json_decode((string) stream_get_contents($handle), true);
            $data = is_array($data) ? array_filter($data, 'is_array') : [];
            unset($data[$key]);
            $data[$key] = ($position === null ? [] : ['lat' => $position['lat'], 'lng' => $position['lng'], 'a' => $position['accuracy']]) + ['t' => Clock::time()];
            if (count($data) > self::CACHE_MAX) {
                uasort($data, fn (array $a, array $b): int => (int) ($a['t'] ?? 0) <=> (int) ($b['t'] ?? 0));
                $data = array_slice($data, count($data) - self::CACHE_MAX, null, true);
            }
            $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
            if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                throw new GeocoderRefused(self::NO_CACHE);
            }
            self::$cache = $data;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * One search at Nominatim, at most one a MIN_INTERVAL per site (the lock is held over the request, so the admin and an
     * MCP call never ask at the same time). Null = not found.
     *
     * @return array{lat: string, lng: string, place_rank: int}|null
     */
    private static function request(App $app, string $query, string $country): ?array
    {
        $s = $app->settings();
        $params = ['format' => 'jsonv2', 'limit' => 1, 'q' => mb_substr($query, 0, 300)]
            + ($country !== '' ? ['countrycodes' => strtolower($country)] : [])
            + ['accept-language' => Language::defaults($s)];
        $endpoint = Connectors::url(self::ENDPOINT);
        $referer = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $s->get('site_url') !== '' ? $s->get('site_url') : $app->request->origin()); // one header line

        return self::throttle(function () use ($endpoint, $params, $referer): ?array {
            [$status, $body] = self::fetch($endpoint . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), $endpoint !== self::ENDPOINT, $referer);
            if ($status === 403 || $status === 429) {
                throw new GeocoderRefused(self::REFUSED);
            }
            if (in_array($status, [400, 404, 414], true)) {
                return null; // the service rejects this one query – a miss of this address, the run goes on (review 4.0.14)
            }
            $data = $status === 200 ? json_decode($body, true) : null;
            if (!is_array($data) || !array_is_list($data)) {
                throw new GeocoderRefused(self::UNREACHABLE); // not an answer (a proxy page, an error object) – never cached as a miss
            }

            return self::parse($body);
        });
    }

    /**
     * The first result of a Nominatim answer, or null when there is none or it is not a position.
     *
     * @return array{lat: string, lng: string, place_rank: int}|null
     */
    public static function parse(string $body): ?array
    {
        $data = json_decode($body, true);
        $first = is_array($data) && array_is_list($data) && is_array($data[0] ?? null) ? $data[0] : null;
        if ($first === null || !is_numeric($first['lat'] ?? null) || !is_numeric($first['lon'] ?? null)) {
            return null;
        }
        [$lat, $lng] = [(float) $first['lat'], (float) $first['lon']];
        if (abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }
        $round = fn (float $v): string => rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');

        return ['lat' => $round($lat), 'lng' => $round($lng), 'place_rank' => (int) (is_numeric($first['place_rank'] ?? null) ? $first['place_rank'] : 0)];
    }

    /**
     * @template T
     * @param callable(): T $request
     * @return T
     */
    private static function throttle(callable $request): mixed
    {
        if (!is_dir(self::folder()) && !@mkdir(self::folder(), 0775, true)) {
            throw new GeocoderRefused(self::UNREACHABLE);
        }
        $lock = fopen(self::folder() . '/zamek', 'c+');
        if ($lock === false) {
            throw new GeocoderRefused(self::UNREACHABLE);
        }
        try {
            flock($lock, LOCK_EX);
            $last = (float) stream_get_contents($lock);
            $wait = $last + self::MIN_INTERVAL - microtime(true);
            if ($wait > 0) {
                usleep((int) (min($wait, self::MIN_INTERVAL) * 1_000_000));
            }
            try {
                return $request();
            } finally {
                ftruncate($lock, 0);
                rewind($lock);
                fwrite($lock, sprintf('%.4f', microtime(true)));
                fflush($lock);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{0: int, 1: string} status and body */
    private static function fetch(string $url, bool $fake, string $referer): array
    {
        if (!function_exists('curl_init')) {
            throw new GeocoderRefused(self::UNREACHABLE);
        }
        $ch = curl_init($url);
        $body = '';
        curl_setopt_array($ch, [
            // the body is collected here and the transfer stops past MAX_BYTES – CURLOPT_MAXFILESIZE alone needs a Content-Length
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body): int {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => self::TIMEOUT, CURLOPT_TIMEOUT => self::TIMEOUT,
            // https only; plain http only to the fake service of the tests (Connectors::url changed the address)
            CURLOPT_PROTOCOLS => $fake ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => self::MAX_BYTES,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: Kaleta/' . KALETA_VERSION . self::USER_AGENT_SUFFIX, 'Referer: ' . $referer],
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); // no curl_close(): a no-op since PHP 8.0 and deprecated in 8.5
        if ($ok !== true || strlen($body) > self::MAX_BYTES) {
            throw new GeocoderRefused(self::UNREACHABLE);
        }

        return [$status, $body];
    }
}
