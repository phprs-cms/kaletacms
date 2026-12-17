<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Verification of publisher signatures (Ed25519). The file system/aktualizace.pub may hold SEVERAL public keys - one per line
 * (base64, an optional description after a space, lines with # are comments). A signature is valid when it matches any of them.
 *
 * Why several keys: besides the operational key there is a backup key that is kept offline and not used. If the operational
 * key is lost, it signs a release with a new operational key; if it leaks, a release that removes the compromised key from the file.
 * The procedure is in docs/RELEASING.md.
 */
final class Signature
{
    /** @return array<string, string> key identifier => public key (binary) */
    public static function keys(string $file): array
    {
        $keys = [];
        foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $row) {
            $row = trim($row);
            if ($row === '' || $row[0] === '#') {
                continue;
            }
            $key = base64_decode((string) strtok($row, " \t"), true);
            if ($key !== false && strlen($key) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $keys[self::id($key)] = $key;
            }
        }

        return $keys;
    }

    /** Short key identifier (the first 8 characters of the fingerprint) - for the manifest and the docs, so it is clear what signed it. */
    public static function id(string $publicKey): string
    {
        return substr(hash('sha256', $publicKey), 0, 8);
    }

    /**
     * Is the signature (base64) of the message valid against any of the keys in the file? With $keyId only the key with
     * that identifier counts (manifest signature v2 names its key in the signed field "klic").
     */
    public static function isValid(string $message, string $signatureBase64, string $file, ?string $keyId = null): bool
    {
        $signature = base64_decode($signatureBase64, true);
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || !function_exists('sodium_crypto_sign_verify_detached')) {
            return false;
        }
        foreach (self::keys($file) as $key) {
            if (($keyId === null || self::id($key) === $keyId) && sodium_crypto_sign_verify_detached($signature, $message, $key)) {
                return true;
            }
        }

        return false;
    }

    /** What exactly is signed for a package: the version, the ZIP fingerprint and the security-release flag (that one installs itself). */
    public static function packageMessage(string $version, string $sha256, bool $securityRelease): string
    {
        return $version . '|' . strtolower($sha256) . '|' . ($securityRelease ? 'bezpecnostni' : 'bezne');
    }

    /**
     * Manifest signature v2 (3.9, audit findings N38-3 and N37-4): the fields of the update manifest a site acts on, in
     * this order. The v1 signature (packageMessage, field "podpis") covers only the version, the package hash and the
     * security flag; v2 (field "podpis2") covers all of these. Fields not listed here are not signed by v2; a site acts on
     * "rozsireni" only under signature v3 and on "geocoding" only under signature v4 (4.0.14, manifestMessageV4).
     */
    public const array MANIFEST_FIELDS = ['verze', 'vydano', 'url', 'sha256', 'min_php', 'bezpecnostni', 'kanal', 'klic', 'zmeny'];

    /**
     * The exact bytes signature v2 covers: the header "kaleta-manifest-v2\n", then one line per field in MANIFEST_FIELDS
     * order, "<name>=<byte length>:<value>\n". Each value is the one the site reads: a missing string field is "", the
     * security flag "true" or "false" (missing = false), the package hash in lower case, the list of changes the
     * concatenation of "<byte length>:<text>" per change (missing = none). The lengths make the encoding unambiguous –
     * no value can end early or run into the next one, whatever characters it holds.
     *
     * Null = a field has a type no site reads (a number for the version, an object for the URL, a string for the flag):
     * such a manifest has no valid v2 signature.
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function manifestMessage(array $manifest): ?string
    {
        $message = "kaleta-manifest-v2\n";
        foreach (self::MANIFEST_FIELDS as $field) {
            $value = $manifest[$field] ?? null;
            if ($field === 'bezpecnostni') {
                if ($value !== null && !is_bool($value)) {
                    return null;
                }
                $value = $value === true ? 'true' : 'false';
            } elseif ($field === 'zmeny') {
                if ($value !== null && (!is_array($value) || !array_is_list($value))) {
                    return null;
                }
                $items = '';
                foreach ($value ?? [] as $item) {
                    if (!is_string($item)) {
                        return null;
                    }
                    $items .= strlen($item) . ':' . $item;
                }
                $value = $items;
            } elseif ($value === null) {
                $value = '';
            } elseif (!is_string($value)) {
                return null;
            } elseif ($field === 'sha256') {
                $value = strtolower($value);
            }
            $message .= $field . '=' . strlen($value) . ':' . $value . "\n";
        }

        return $message;
    }

    /**
     * 3.57: manifest signature v3 ("podpis3") – the bytes of v2 under the header "kaleta-manifest-v3", then the line
     * "rozsireni=<byte length>:required=<names, comma-separated>;recommended=<names>". The extensions a release needs are
     * signed apart from v2, so the sites before 3.57 still verify v2 as before (they ignore the field and podpis3); a site
     * of 3.57 or later reads the field only from a manifest with a valid v3 (Updater::verified). Null = a field no site reads
     * (no "rozsireni", or names that are not extension names).
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function manifestMessageV3(array $manifest): ?string
    {
        $v2 = self::manifestMessage($manifest);
        $field = $manifest['rozsireni'] ?? null;
        if ($v2 === null || !is_array($field) || array_diff(array_keys($field), ['required', 'recommended']) !== []) {
            return null;
        }
        $required = PhpExtensions::names($field['required'] ?? []);
        $recommended = PhpExtensions::names($field['recommended'] ?? []);
        if ($required === null || $recommended === null) {
            return null;
        }
        $value = 'required=' . implode(',', $required) . ';recommended=' . implode(',', $recommended);

        return "kaleta-manifest-v3\n" . substr($v2, strlen("kaleta-manifest-v2\n")) . 'rozsireni=' . strlen($value) . ':' . $value . "\n";
    }

    /**
     * 4.0.14: manifest signature v4 ("podpis4") – the bytes of v2 under the header "kaleta-manifest-v4", then the line
     * "geocoding=<byte length>:true|false". The switch of geocoding (Core\Updater::geocodingOff: the OpenStreetMap Foundation
     * asked Kaleta to stop) is signed apart from v2 and v3, so the sites before 4.0.14 still verify both as before (they ignore
     * the field and podpis4). An added or altered field never counts; a stripped one says nothing, so the site keeps what the
     * last signed statement said (Updater::geocodingState – tools/release.php signs the field into every manifest from 4.0.14).
     * Null = no boolean "geocoding".
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function manifestMessageV4(array $manifest): ?string
    {
        $v2 = self::manifestMessage($manifest);
        $field = $manifest['geocoding'] ?? null;
        if ($v2 === null || !is_bool($field)) {
            return null;
        }
        $value = $field ? 'true' : 'false';

        return "kaleta-manifest-v4\n" . substr($v2, strlen("kaleta-manifest-v2\n")) . 'geocoding=' . strlen($value) . ':' . $value . "\n";
    }

    /**
     * 4.0.14: does the manifest carry a valid signature v4 ("podpis4", manifestMessageV4)? The key as for v2: the one named in "klic".
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function manifestValidV4(array $manifest, string $file): bool
    {
        $message = self::manifestMessageV4($manifest);
        $signature = $manifest['podpis4'] ?? null;
        $keyId = $manifest['klic'] ?? null;

        return $message !== null && is_string($signature) && self::isValid($message, $signature, $file, is_string($keyId) && $keyId !== '' ? $keyId : null);
    }

    /**
     * 3.57: does the manifest carry a valid signature v3 ("podpis3", manifestMessageV3)? The key as for v2: the one named in "klic".
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function manifestValidV3(array $manifest, string $file): bool
    {
        $message = self::manifestMessageV3($manifest);
        $signature = $manifest['podpis3'] ?? null;
        $keyId = $manifest['klic'] ?? null;

        return $message !== null && is_string($signature) && self::isValid($message, $signature, $file, is_string($keyId) && $keyId !== '' ? $keyId : null);
    }

    /**
     * Does the manifest carry a valid signature v2 ("podpis2")? Only the key named in its signed field "klic" counts; a
     * manifest without "klic" may be signed by any key in the file.
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function manifestValid(array $manifest, string $file): bool
    {
        $message = self::manifestMessage($manifest);
        $signature = $manifest['podpis2'] ?? null;
        $keyId = $manifest['klic'] ?? null;

        return $message !== null && is_string($signature) && self::isValid($message, $signature, $file, is_string($keyId) && $keyId !== '' ? $keyId : null);
    }

    /**
     * Signs a manifest as tools/release.php publishes it: "klic" = the identifier of the key, "podpis" = signature v1 exactly
     * as before 3.9 (every installed version up to 3.8 checks only that one) and "podpis2" = signature v2 over every field
     * in MANIFEST_FIELDS; 3.57: "podpis3" = signature v3 when the manifest states the extensions ("rozsireni"); 4.0.14: "podpis4" =
     * signature v4 when it carries the switch of geocoding ("geocoding"). Used by tools/release.php and by the tests (with throwaway keys).
     *
     * @param array<string, mixed> $manifest verze, sha256 and the other fields filled in
     * @param non-empty-string $secretKey
     * @return array<string, mixed>
     */
    public static function signManifest(array $manifest, string $secretKey): array
    {
        $version = $manifest['verze'] ?? null;
        $sha256 = $manifest['sha256'] ?? null;
        if (!is_string($version) || !is_string($sha256)) {
            throw new \InvalidArgumentException('The manifest needs "verze" and "sha256".');
        }
        $manifest['klic'] = self::id(sodium_crypto_sign_publickey_from_secretkey($secretKey));
        $manifest['podpis'] = base64_encode(sodium_crypto_sign_detached(self::packageMessage($version, $sha256, !empty($manifest['bezpecnostni'])), $secretKey));
        $message = self::manifestMessage($manifest) ?? throw new \InvalidArgumentException('A manifest field has a type the sites do not read.');
        $manifest['podpis2'] = base64_encode(sodium_crypto_sign_detached($message, $secretKey));
        if (array_key_exists('rozsireni', $manifest)) {
            // 3.57: the extensions the release needs, under signature v3 (manifestMessageV3)
            $v3 = self::manifestMessageV3($manifest) ?? throw new \InvalidArgumentException('The field "rozsireni" is not a list of extension names.');
            $manifest['podpis3'] = base64_encode(sodium_crypto_sign_detached($v3, $secretKey));
        }
        if (array_key_exists('geocoding', $manifest)) {
            // 4.0.14: the switch of geocoding, under signature v4 (manifestMessageV4)
            $v4 = self::manifestMessageV4($manifest) ?? throw new \InvalidArgumentException('The field "geocoding" is not true or false.');
            $manifest['podpis4'] = base64_encode(sodium_crypto_sign_detached($v4, $secretKey));
        }

        return $manifest;
    }
}
