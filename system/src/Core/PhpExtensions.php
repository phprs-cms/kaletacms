<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 3.57: the PHP extensions a version of Kaleta needs – one source for the installer, System status and the updater. The
 * installed version's lists are KALETA_REQUIRED_EXTENSIONS and KALETA_RECOMMENDED_EXTENSIONS (system/bootstrap.php); an
 * offered release states its own in the signed manifest field "rozsireni" (tools/release.php, Core\Signature v3), and its
 * package in the same constant of its bootstrap.php, which install() reads before it writes a file.
 */
final class PhpExtensions
{
    /** @return list<string> the extensions the installed version cannot run without */
    public static function required(): array
    {
        return KALETA_REQUIRED_EXTENSIONS;
    }

    /** @return list<string> the extensions the installed version uses when they are there */
    public static function recommended(): array
    {
        return KALETA_RECOMMENDED_EXTENSIONS;
    }

    /** Does this server have the extension? sodium and fileinfo as Kaleta uses them (the functions, the class). */
    public static function loaded(string $extension): bool
    {
        return match ($extension) {
            'sodium' => Vault::hasSodium(),
            'fileinfo' => class_exists(\finfo::class),
            default => extension_loaded($extension),
        };
    }

    /**
     * The extensions of $names this server lacks ($loaded for tests).
     *
     * @param list<string> $names
     * @param (callable(string): bool)|null $loaded
     * @return list<string>
     */
    public static function missing(array $names, ?callable $loaded = null): array
    {
        $loaded ??= self::loaded(...);

        return array_values(array_filter($names, fn (string $name): bool => !$loaded($name)));
    }

    /**
     * The extensions a manifest states (pure): its field "rozsireni" {"required": […], "recommended": […]}; a field that is
     * missing or malformed states nothing (a release before 3.57, or a manifest whose field was not signed – Updater::verified).
     *
     * @param array<array-key, mixed> $manifest
     * @return array{required: list<string>, recommended: list<string>}
     */
    public static function fromManifest(array $manifest): array
    {
        $field = $manifest['rozsireni'] ?? null;

        return ['required' => self::names(is_array($field) ? ($field['required'] ?? null) : null) ?? [],
            'recommended' => self::names(is_array($field) ? ($field['recommended'] ?? null) : null) ?? []];
    }

    /**
     * A list of extension names (pure), or null when it is not one: a list of lower-case names (letters, digits, "_").
     *
     * @return list<string>|null
     */
    public static function names(mixed $list): ?array
    {
        if (!is_array($list) || !array_is_list($list)) {
            return null;
        }
        foreach ($list as $name) {
            if (!is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $name) !== 1) {
                return null;
            }
        }

        return $list;
    }

    /**
     * The extensions a package says it cannot run without – KALETA_REQUIRED_EXTENSIONS in its system/bootstrap.php (pure);
     * null when it does not say (a release before 3.57).
     *
     * @return list<string>|null
     */
    public static function packageRequired(string $bootstrapSource): ?array
    {
        return self::packageList($bootstrapSource, 'KALETA_REQUIRED_EXTENSIONS');
    }

    /**
     * A list constant of a package's system/bootstrap.php (pure) – KALETA_REQUIRED_EXTENSIONS or KALETA_RECOMMENDED_EXTENSIONS,
     * as tools/release.php writes them into the manifest; null when the file does not define it.
     *
     * @return list<string>|null
     */
    public static function packageList(string $bootstrapSource, string $constant): ?array
    {
        if (preg_match('/^const ' . preg_quote($constant, '/') . ' = \[([^\]]*)\];/m', $bootstrapSource, $found) !== 1) {
            return null;
        }
        preg_match_all("/'([a-z][a-z0-9_]{0,31})'/", $found[1], $names);

        return $names[1];
    }
}
