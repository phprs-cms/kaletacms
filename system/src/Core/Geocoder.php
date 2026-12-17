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
 *   so the same address is never asked twice; language versions of an item share the lookup.
 * - 403 or 429 stops the run (GeocoderRefused) – never a retry loop. So does the switch in the signed update manifest
 *   ("geocoding": false, Core\Updater::geocodingOff → setting geocoding_off): the OSMF can ask Kaleta to stop without a release.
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
     * The position of an address: from the cache, else Nominatim, else Nominatim with the fallback query (always "town").
     * Returns the position (null = not found) and the number of requests that went out (0 = the cache answered).
     *
     * @return array{0: array{lat: string, lng: string, accuracy: string}|null, 1: int}
     * @throws GeocoderRefused when the run must stop
     */
    public static function locate(App $app, string $address, string $country): array
    {
        $key = self::cacheKey($address, $country);
        $cache = self::readCache();
        if (isset($cache[$key]) && self::fresh($cache[$key])) {
            $entry = $cache[$key];

            return [isset($entry['lat'], $entry['lng'], $entry['a']) ? ['lat' => (string) $entry['lat'], 'lng' => (string) $entry['lng'], 'accuracy' => (string) $entry['a']] : null, 0];
        }
        if (self::isOff($app->settings())) {
            throw new GeocoderRefused(self::OFF);
        }
        $requests = 1;
        $hit = self::request($app, $address, $country);
        if ($hit !== null) {
            $hit['accuracy'] = self::accuracy($hit);
        } else {
            $fallback = self::fallbackQuery($address);
            if ($fallback !== '' && $fallback !== trim($address)) {
                $requests++;
                $hit = self::request($app, $fallback, $country);
                if ($hit !== null) {
                    $hit['accuracy'] = 'town';
                }
            }
        }
        $position = $hit === null ? null : ['lat' => $hit['lat'], 'lng' => $hit['lng'], 'accuracy' => (string) $hit['accuracy']];
        self::remember($key, $position);

        return [$position, $requests];
    }

    /** Is a cached answer for this address there and still good (a miss for MISS_DAYS days)? */
    public static function known(string $address, string $country): bool
    {
        $entry = self::readCache()[self::cacheKey($address, $country)] ?? null;

        return $entry !== null && self::fresh($entry);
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
     * or without a comma the address without its house-number tokens ("Bolešov 448" → "Bolešov"). '' = nothing to try.
     */
    public static function fallbackQuery(string $address): string
    {
        $address = trim((string) preg_replace('/\s+/u', ' ', $address));
        if (str_contains($address, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $address)), fn (string $p): bool => $p !== ''));

            return count($parts) > 1 ? $parts[count($parts) - 1] : '';
        }
        $words = array_filter(explode(' ', $address), fn (string $w): bool => preg_match('#^\d+[a-z]?(/\d+[a-z]?)?$#iuD', $w) !== 1);

        return trim(implode(' ', $words));
    }

    /** The cache key of an address: lower case, whitespace collapsed, with the country. */
    public static function cacheKey(string $address, string $country): string
    {
        return sha1(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $address))) . '|' . strtolower(trim($country)));
    }

    /** @param array<string, mixed> $entry */
    private static function fresh(array $entry): bool
    {
        return isset($entry['lat']) || (int) ($entry['t'] ?? 0) > Clock::time() - self::MISS_DAYS * 86400;
    }

    /** @return array<string, array<string, mixed>> */
    private static function readCache(): array
    {
        $file = self::folder() . '/cache.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? array_filter($data, 'is_array') : [];
    }

    /** @param array{lat: string, lng: string, accuracy: string}|null $position */
    private static function remember(string $key, ?array $position): void
    {
        if (!is_dir(self::folder()) && !@mkdir(self::folder(), 0775, true)) {
            return; // without a cache the run still ends: a miss is reported, a position is saved in the item
        }
        $file = self::folder() . '/cache.json';
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            return;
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
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data, JSON_UNESCAPED_SLASHES));
            fflush($handle);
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
            if ($status !== 200) {
                throw new GeocoderRefused(self::UNREACHABLE);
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
