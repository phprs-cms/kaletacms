<?php

declare(strict_types=1);

use Kaleta\Builder\Collections;
use Kaleta\Builder\Geocoding;
use Kaleta\Core\Geocoder;
use Kaleta\Core\Settings;
use Kaleta\Core\Signature;
use Kaleta\Core\Updater;

/* ---------- 4.0.14 (Lane G): positions of collection items from OpenStreetMap Nominatim – the pure parts ---------- */

check('4.0.14 Geocoder::accuracy – place_rank 28 and more is the address, 26–27 the street, anything lower (or none) the town', array_map(
    fn (array $r): string => Geocoder::accuracy($r),
    [['place_rank' => 30], ['place_rank' => 28], ['place_rank' => '27'], ['place_rank' => 26], ['place_rank' => 16], [], ['place_rank' => 'x']]),
    ['address', 'address', 'street', 'street', 'town', 'town', 'town']);

check('4.0.14 Geocoder::fallbackQuery – the last comma part, else the address without its house numbers; nothing to try (or no letter in it) is empty', array_map(Geocoder::fallbackQuery(...), [
    'Bolešov 448', 'Hlavná 12, 911 01 Trenčín', 'Zlín 12/3a', '  Bolešov  ', 'Hlavní, ', '', '448', 'Nám. Míru 1, 760 01 Zlín, ', 'Hlavní 1, 760 01']),
    ['Bolešov', '911 01 Trenčín', 'Zlín', 'Bolešov', '', '', '', '760 01 Zlín', '']);

check('4.0.14 review: a fallback hit counts only as a settlement (place_rank 13–25) – never a country (4), a region (8) or a street elsewhere (26+)',
    array_map(fn (int $rank): bool => $rank >= Geocoder::FALLBACK_RANKS[0] && $rank <= Geocoder::FALLBACK_RANKS[1], [4, 8, 12, 13, 16, 19, 21, 25, 26, 30]),
    [false, false, false, true, true, true, true, true, false, false]);

check('4.0.14 review: the fallback query has its own cache key – a cached "town" answer is never read back as the answer for the same text as a full address', [
    Geocoder::cacheKey('Bolešov', 'CZ', 'town') !== Geocoder::cacheKey('Bolešov', 'CZ'), Geocoder::cacheKey('Bolešov', 'CZ', '') === Geocoder::cacheKey('Bolešov', 'CZ')],
    [true, true]);

check('4.0.14 Geocoder::cacheKey – the case and the spaces of an address do not matter, the country does', [
    Geocoder::cacheKey('  Hlavní  1,   Zlín ', 'CZ') === Geocoder::cacheKey('hlavní 1, zlín', 'cz'),
    Geocoder::cacheKey('Hlavní 1, Zlín', 'CZ') === Geocoder::cacheKey('Hlavní 1, Zlín', 'SK'),
    strlen(Geocoder::cacheKey('x', ''))], [true, false, 40]);

check('4.0.14 Geocoder::parse – the first result rounded to six decimals with its rank; none, a non-number or a position out of range is no result', [
    Geocoder::parse('[{"lat":"49.2265123456","lon":"17.67","place_rank":30},{"lat":"1","lon":"1"}]'),
    Geocoder::parse('[]'), Geocoder::parse('{"lat":"1","lon":"2"}'), Geocoder::parse('[{"lat":"95","lon":"17"}]'), Geocoder::parse('[{"lat":"a","lon":"17"}]'), Geocoder::parse('<html>')],
    [['lat' => '49.226512', 'lng' => '17.67', 'place_rank' => 30], null, null, null, null, null]);

check('4.0.14 the kill switch: only "geocoding": false in a verified manifest switches geocoding off; a string, a zero, true or none does not', array_map(
    fn (array $m): bool => Updater::geocodingOff($m), [['geocoding' => false], ['geocoding' => 'false'], ['geocoding' => 0], ['geocoding' => true], ['verze' => '4.0.14']]),
    [true, false, false, false, false]);

check('4.0.14 review: Updater::geocodingState – true allows, false switches off, anything else says nothing (the setting stays)', array_map(
    fn (array $m): ?bool => Updater::geocodingState($m), [['geocoding' => false], ['geocoding' => true], ['geocoding' => 'false'], ['geocoding' => 0], ['verze' => '4.0.14']]),
    [false, true, null, null, null]);

// review round 3 (F1): on a custom source (both channels at one address) an older Stable "on" never undoes a newer Latest
// "off" – the statement counts only when the manifest is not older than the newest this source gave on either channel
$g6750Seen = Updater::admit(['verze' => '4.0.14', 'vydano' => '2026-12-19', 'kanal' => 'latest', 'geocoding' => false], 'custom', 'https://mirror.example/a.json', [], strtotime('2026-12-19'))['seen'];
$g6750Stable = ['verze' => '4.0.13', 'vydano' => '2026-12-10', 'kanal' => 'stable', 'geocoding' => true];
check('4.0.14 review round 3: Updater::geocodingApplies – the newest date of the source over both channels decides', [
    Updater::admit($g6750Stable, 'custom', 'https://mirror.example/a.json', $g6750Seen, strtotime('2026-12-20'))['refused'],
    Updater::geocodingApplies($g6750Stable, $g6750Seen, 'https://mirror.example/a.json'),
    Updater::geocodingApplies(['vydano' => '2026-12-19', 'geocoding' => true], $g6750Seen, 'https://mirror.example/a.json'),
    Updater::geocodingApplies(['vydano' => '2026-12-21', 'geocoding' => true], $g6750Seen, 'https://mirror.example/a.json'),
    Updater::geocodingApplies(['geocoding' => true], $g6750Seen, 'https://mirror.example/a.json'),
    Updater::geocodingApplies($g6750Stable, $g6750Seen, 'https://other.example/a.json'),
    Updater::geocodingApplies($g6750Stable, [], 'https://mirror.example/a.json')],
    [null, false, true, true, false, true, true]);

// review round 3 (F3): the review table sends the values it showed as one JSON field (503 variables for 500 rows, under
// max_input_vars) – ids whole numbers, values strings, everything else dropped
check('4.0.14 review round 3: PositionActions::shownPositions – ids and strings only, junk and broken JSON give nothing', [
    Kaleta\Admin\Modules\Collections::shownPositions('{"12":"49.1, 17.5","7":"","x":"a","0":"b","-3":"c","9":[1],"8":null,"5":5}'),
    Kaleta\Admin\Modules\Collections::shownPositions('["a"]'), Kaleta\Admin\Modules\Collections::shownPositions('not json'),
    Kaleta\Admin\Modules\Collections::shownPositions(''), Kaleta\Admin\Modules\Collections::shownPositions('"x"')],
    [[12 => '49.1, 17.5', 7 => ''], [], [], [], []]);

check('4.0.14 geocoding_off is an internal setting – 0 by default, never exported or offered over MCP; "geocoding" is not a v2 field', [
    Settings::DEFAULTS['geocoding_off'] ?? null, in_array('geocoding_off', Settings::keysWith('export'), true), in_array('geocoding_off', Settings::keysWith('mcp'), true),
    in_array('geocoding', Signature::MANIFEST_FIELDS, true)],
    ['0', false, false, false]);

// fix (4.0.14 review): the switch is signed (v4) – an added or altered field never counts; a stripped one says nothing, so
// the site keeps what the last signed statement said (Updater::manifest changes geocoding_off only for a true or false)
if (function_exists('sodium_crypto_sign_seed_keypair')) {
    $g6750Pair = sodium_crypto_sign_seed_keypair(str_repeat("\x0e", 32));
    $g6750Pub = (string) tempnam(sys_get_temp_dir(), 'g6750');
    file_put_contents($g6750Pub, base64_encode(sodium_crypto_sign_publickey($g6750Pair)) . " provozni\n");
    $g6750Base = ['verze' => '4.0.14', 'vydano' => '2026-12-17', 'url' => 'https://example.com/k.zip', 'sha256' => str_repeat('a', 64), 'podpis' => '',
        'min_php' => '8.3', 'bezpecnostni' => false, 'zmeny' => ['x'], 'kanal' => 'latest'];
    $g6750Off = Signature::signManifest($g6750Base + ['geocoding' => false], sodium_crypto_sign_secretkey($g6750Pair));
    $g6750On = Signature::signManifest($g6750Base + ['geocoding' => true], sodium_crypto_sign_secretkey($g6750Pair));
    $g6750Plain = Signature::signManifest($g6750Base, sodium_crypto_sign_secretkey($g6750Pair));
    $g6750Verify = function (array $m) use ($g6750Pub): string {
        try {
            $state = Updater::geocodingState(Updater::verified($m, $g6750Pub));

            return $state === null ? 'says nothing' : ($state ? 'on' : 'off');
        } catch (RuntimeException) {
            return 'refused';
        }
    };
    $g6750Flipped = $g6750Off;
    $g6750Flipped['geocoding'] = true;
    $g6750Stripped = $g6750Off;
    unset($g6750Stripped['podpis4'], $g6750Stripped['geocoding']);
    $g6750NoSignature = $g6750Off;
    unset($g6750NoSignature['podpis4']);
    $g6750LineDeleted = $g6750Off;
    unset($g6750LineDeleted['geocoding']);
    $g6750Later = $g6750Off;
    $g6750Later['geocoding'] = ['off' => true, 'reason' => 'a later format'];
    check('4.0.14 review: "geocoding" counts only under a valid signature v4; v2 stays valid for older sites; added, stripped or unreadable says nothing, altered refuses', [
        isset($g6750Off['podpis4'], $g6750On['podpis4']), isset($g6750Plain['podpis4']), Signature::manifestValid($g6750Off, $g6750Pub),
        $g6750Verify($g6750Off), $g6750Verify($g6750On), $g6750Verify($g6750Plain), $g6750Verify($g6750Plain + ['geocoding' => false]),
        $g6750Verify($g6750Stripped), $g6750Verify($g6750NoSignature), $g6750Verify($g6750Flipped), $g6750Verify($g6750LineDeleted), $g6750Verify($g6750Later),
        Signature::manifestMessageV4($g6750Base + ['geocoding' => 'false'])],
        [true, false, true, 'off', 'on', 'says nothing', 'says nothing', 'says nothing', 'says nothing', 'refused', 'says nothing', 'says nothing', null]);
    @unlink($g6750Pub);
}

// the fields a run reads: the Branches preset, a collection made by hand with Czech keys, and collections it cannot search
$g6750Preset = require KALETA_SYSTEM . '/presets/branches.php';
$g6750Branches = ['pole' => array_map(fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $g6750Preset['fields'])];
check('4.0.14 Geocoding::fields – the address (address, else adresa; short or longer text) and the first location field; null without either', [
    Geocoding::fields($g6750Branches),
    Geocoding::fields(['pole' => [['klic' => 'adresa', 'typ' => 'radky'], ['klic' => 'mapa', 'typ' => 'poloha'], ['klic' => 'druha', 'typ' => 'poloha']]]),
    Geocoding::fields(['pole' => [['klic' => 'address', 'typ' => 'text']]]),
    Geocoding::fields(['pole' => [['klic' => 'address', 'typ' => 'obrazek'], ['klic' => 'location', 'typ' => 'poloha']]]),
    Geocoding::fields(['pole' => [['klic' => 'adresa', 'typ' => 'text'], ['klic' => 'address', 'typ' => 'text'], ['klic' => 'location', 'typ' => 'poloha']]])],
    [['address' => 'address', 'location' => 'location'], ['address' => 'adresa', 'location' => 'mapa'], null, null, ['address' => 'address', 'location' => 'location']]);

check('4.0.14 Geocoding::addressText – lines become one line, tags and extra spaces go; a line break in HTML is a line, entities are decoded', [
    Geocoding::addressText("Hlavní 1\r\n\r\n 760 01  Zlín "), Geocoding::addressText('<b>Brno</b>'), Geocoding::addressText("\n"),
    Geocoding::addressText('Hlavní 1<br>Zlín'), Geocoding::addressText('<p>Hlavn&iacute; 1</p><p>Zl&iacute;n</p>'), Geocoding::addressText('A &amp; B 2<br />Brno')],
    ['Hlavní 1, 760 01 Zlín', 'Brno', '', 'Hlavní 1, Zlín', 'Hlavní 1, Zlín', 'A & B 2, Brno']);

check('4.0.14 review: the key location_accuracy decides – a field of another type with it is "taken" (no second field, no administrator needed)', [
    Geocoding::accuracyFieldType(['pole' => [['klic' => 'location_accuracy', 'typ' => 'volba']]]), Geocoding::accuracyFieldType(['pole' => [['klic' => 'location_accuracy', 'typ' => 'text']]]),
    Geocoding::accuracyFieldType(['pole' => [['klic' => 'location', 'typ' => 'poloha']]]), Geocoding::hasAccuracyField(['pole' => [['klic' => 'location_accuracy', 'typ' => 'text']]])],
    ['volba', 'text', '', false]);

check('4.0.14 the accuracy field survives Collections::sanitizeFields as a choice with its four form values; the Branches preset does not have it', [
    Collections::sanitizeFields([['klic' => Geocoding::ACCURACY_KEY, 'popisek' => 'Location accuracy', 'typ' => 'volba', 'moznosti' => Geocoding::ACCURACY]]),
    Geocoding::hasAccuracyField($g6750Branches), array_keys(Geocoding::ACCURACY_LABELS) === Geocoding::ACCURACY],
    [[['klic' => 'location_accuracy', 'popisek' => 'Location accuracy', 'typ' => 'volba', 'moznosti' => ['address', 'street', 'town', 'checked']]], false, true]);

check('4.0.14 Geocoder: one request a second at most, HTTPS to the public endpoint, a small answer only', [
    Geocoder::MIN_INTERVAL >= 1.0, Geocoder::ENDPOINT, Geocoder::MAX_BYTES <= 200 * 1024, Geocoder::USER_AGENT_SUFFIX],
    [true, 'https://nominatim.openstreetmap.org/search', true, ' (+https://kaletacms.com)']);
