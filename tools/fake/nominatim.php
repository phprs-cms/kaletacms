<?php

// OpenStreetMap Nominatim (4.0.14, Core\Geocoder): GET /search?format=jsonv2&q=… answers from a fixed table – a house, a
// street, a village found only without its house number (the fallback), an address nobody knows, and "refuse me", which
// answers 429, "bad request" (400) and "not json" (a 200 that is no result list). The log keeps only what the policy cares about: the query, the country, the Referer and the User-Agent.
// The flag file kaleta-fake-<port>-nominatim-403 makes every answer 403 (a blocked site: the run stops).
if ($path !== '/search' || ($query['format'] ?? '') !== 'jsonv2') {
    return false;
}
$q = (string) ($query['q'] ?? '');
$log('nominatim', ['q' => $q, 'countrycodes' => (string) ($query['countrycodes'] ?? ''), 'referer' => (string) ($headers['referer'] ?? ''), 'ua' => (string) ($headers['user-agent'] ?? ''), 't' => round(microtime(true), 3)]);
if (is_file($fakeFile('nominatim-403'))) {
    return $reply(403, ['error' => 'Access blocked']);
}
if ($q === 'refuse me') {
    return $reply(429, ['error' => 'Too many requests']);
}
if ($q === 'bad request') { // 4.0.14 review: the service rejects one query – a miss of that address, the run goes on
    return $reply(400, ['error' => 'Bad request']);
}
if ($q === 'not json') { // 4.0.14 review: a proxy page with 200 – not an answer, the run stops and caches nothing
    http_response_code(200);
    header('Content-Type: text/html');
    echo '<html><body>Please log in to the hotel network</body></html>';

    return true;
}
$known = [
    'Hlavní 1, Zlín' => ['49.226512', '17.670734', 30],
    'Masarykova 5, Brno' => ['49.1951', '16.6080', 26],
    'Bolešov' => ['49.0094', '18.1786', 16],
    'Česká republika' => ['49.8175', '15.473', 4], // 4.0.14 review: a fallback that finds a country is a miss, never "town"
];
if (!isset($known[$q])) {
    return $reply(200, []);
}
[$lat, $lon, $rank] = $known[$q];

return $reply(200, [['place_id' => 1, 'lat' => $lat, 'lon' => $lon, 'place_rank' => $rank, 'display_name' => $q, 'licence' => 'Data © OpenStreetMap contributors, ODbL 1.0.']]);
