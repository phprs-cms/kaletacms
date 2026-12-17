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

check('4.0.14 Geocoder::fallbackQuery – the last comma part, else the address without its house numbers; nothing to try is empty', array_map(Geocoder::fallbackQuery(...), [
    'Bolešov 448', 'Hlavná 12, 911 01 Trenčín', 'Zlín 12/3a', '  Bolešov  ', 'Hlavní, ', '', '448', 'Nám. Míru 1, 760 01 Zlín, ']),
    ['Bolešov', '911 01 Trenčín', 'Zlín', 'Bolešov', '', '', '', '760 01 Zlín']);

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

check('4.0.14 geocoding_off is an internal setting – 0 by default, never exported or offered over MCP; "geocoding" is not a v2 field', [
    Settings::DEFAULTS['geocoding_off'] ?? null, in_array('geocoding_off', Settings::keysWith('export'), true), in_array('geocoding_off', Settings::keysWith('mcp'), true),
    in_array('geocoding', Signature::MANIFEST_FIELDS, true)],
    ['0', false, false, false]);

// fix (4.0.14 review): the switch is signed (v4) – an unsigned or altered copy of the manifest can switch geocoding neither off nor on
if (function_exists('sodium_crypto_sign_seed_keypair')) {
    $g6750Pair = sodium_crypto_sign_seed_keypair(str_repeat("\x0e", 32));
    $g6750Pub = (string) tempnam(sys_get_temp_dir(), 'g6750');
    file_put_contents($g6750Pub, base64_encode(sodium_crypto_sign_publickey($g6750Pair)) . " provozni\n");
    $g6750Base = ['verze' => '4.0.14', 'vydano' => '2026-12-17', 'url' => 'https://example.com/k.zip', 'sha256' => str_repeat('a', 64), 'podpis' => '',
        'min_php' => '8.3', 'bezpecnostni' => false, 'zmeny' => ['x'], 'kanal' => 'latest'];
    $g6750Off = Signature::signManifest($g6750Base + ['geocoding' => false], sodium_crypto_sign_secretkey($g6750Pair));
    $g6750Plain = Signature::signManifest($g6750Base, sodium_crypto_sign_secretkey($g6750Pair));
    $g6750Verify = function (array $m) use ($g6750Pub): string {
        try {
            return Updater::geocodingOff(Updater::verified($m, $g6750Pub)) ? 'off' : 'on';
        } catch (RuntimeException) {
            return 'refused';
        }
    };
    $g6750Flipped = $g6750Off;
    $g6750Flipped['geocoding'] = true;
    $g6750Stripped = $g6750Off;
    unset($g6750Stripped['podpis4']);
    check('4.0.14 review: "geocoding": false counts only under a valid signature v4; v2 stays valid for older sites; an added, flipped or unsigned field does nothing or refuses', [
        isset($g6750Off['podpis4']), isset($g6750Plain['podpis4']), Signature::manifestValid($g6750Off, $g6750Pub),
        $g6750Verify($g6750Off), $g6750Verify($g6750Plain), $g6750Verify($g6750Plain + ['geocoding' => false]), $g6750Verify($g6750Stripped), $g6750Verify($g6750Flipped),
        Signature::manifestMessageV4($g6750Base + ['geocoding' => 'false'])],
        [true, false, true, 'off', 'on', 'on', 'on', 'refused', null]);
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

check('4.0.14 Geocoding::addressText – lines become one line, tags and extra spaces go', [
    Geocoding::addressText("Hlavní 1\r\n\r\n 760 01  Zlín "), Geocoding::addressText('<b>Brno</b>'), Geocoding::addressText("\n")],
    ['Hlavní 1, 760 01 Zlín', 'Brno', '']);

check('4.0.14 the accuracy field survives Collections::sanitizeFields as a choice with its four form values; the Branches preset does not have it', [
    Collections::sanitizeFields([['klic' => Geocoding::ACCURACY_KEY, 'popisek' => 'Location accuracy', 'typ' => 'volba', 'moznosti' => Geocoding::ACCURACY]]),
    Geocoding::hasAccuracyField($g6750Branches), array_keys(Geocoding::ACCURACY_LABELS) === Geocoding::ACCURACY],
    [[['klic' => 'location_accuracy', 'popisek' => 'Location accuracy', 'typ' => 'volba', 'moznosti' => ['address', 'street', 'town', 'checked']]], false, true]);

check('4.0.14 Geocoder: one request a second at most, HTTPS to the public endpoint, a small answer only', [
    Geocoder::MIN_INTERVAL >= 1.0, Geocoder::ENDPOINT, Geocoder::MAX_BYTES <= 200 * 1024, Geocoder::USER_AGENT_SUFFIX],
    [true, 'https://nominatim.openstreetmap.org/search', true, ' (+https://kaletacms.com)']);
