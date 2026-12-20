<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * System updates from the admin.
 *
 * The source is the file aktualizace.json: {"verze","vydano","url","sha256","podpis","min_php","bezpecnostni","zmeny":[...]}.
 * 3.8: the stable channel reads aktualizace-stable.json next to it instead (setting update_channel, see CHANNELS).
 * A release marked "bezpecnostni": true can install itself ("Nastavení -> Zálohy a aktualizace", Settings -> Backups and updates).
 * The package (ZIP) is accepted only when the SHA-256 and the Ed25519 signature (Core\Signature::packageMessage) match,
 * verified by one of the public keys in system/aktualizace.pub (operational + backup, see docs/RELEASING.md). Only the
 * publisher has the private key (tools/release.php).
 * 3.9: the manifest also carries signature v2 ("podpis2", Core\Signature::manifestMessage) over every field the site acts
 * on – the channel and min_php too. It is checked as soon as the manifest is read (verified()); since 4.0 a manifest
 * without it, or without min_php, is refused.
 * 3.10: freshness (audit N39-7) – the site remembers the newest signed manifest each update source gave it per channel
 * (setting update_seen) and refuses an older one, or one of the other channel, as an error, not as "no update" (admit(),
 * N310-1); System status warns when the newest one is older than FRESHNESS_DAYS (Core\Health). A date in the future is
 * never remembered, and the administrator can forget it all (forgetSeen(), N310-3).
 * 3.15 (the bridge to 4.0): each major version has its own manifest – aktualizace.json is the 3.x line (and stays on the
 * last 3.x release for good), aktualizace-4.json the 4.x line (manifestFile()). A site reads the manifest of its own line
 * for updates; from 3.15 on it also reads the one of the next major (new self(…, major: true)) only to offer it on
 * Settings -> Backups and updates and System status. A major version is installed only by an explicit administrator action
 * after a fresh backup – never in the background, never as a security release, never by the fleet console – and the
 * regular update refuses a manifest of another major version (choose(), install()). Sites before 3.15 read only
 * aktualizace.json, so they reach 3.15 first. behindDays() (3.15): how long a newer release of the line has waited.
 * config.php, media/, storage/, extensions/ (add-ons), install.php and layouts that are not part of the package are never overwritten.
 */
final class Updater
{
    /** For tests: replaces the HTTP requests of probe() – gets the address, returns [status, body]. */
    public ?\Closure $probeFetch = null;

    /** Default update source; to be filled in once the project website runs. Can be overridden in Settings. */
    public const string DEFAULT_URL = 'https://kaletacms.com/aktualizace.json';

    /**
     * 3.8 (D3): release channels, setting update_channel. "latest" (the default, also for every site from before 3.8) reads
     * aktualizace.json – a new minor every week. "stable" reads the second signed manifest next to it,
     * aktualizace-stable.json, which the publisher moves only for security releases of the stable line and for a
     * deliberate promotion to a newer minor (docs/RELEASING.md). Same key, same format, plus "kanal": "stable".
     */
    public const array CHANNELS = ['latest', 'stable'];

    public const string STABLE_FILE = 'aktualizace-stable.json';

    /**
     * 3.10 (N39-7): System status warns when the newest signed update information the site has received was published
     * longer ago than this. Releases come out weekly (the stable line about monthly) and the publisher re-signs the
     * manifests at least this often (docs/RELEASING.md), so 60 days is two missed stable cycles or eight missed weekly
     * releases – a source that is stuck or replays an old copy shows up, a quiet month or a holiday does not. A warning
     * only, never an expiry: the keys are offline with the publisher, nothing re-signs automatically, and an expired
     * manifest would stop the very update that fixes things.
     */
    public const int FRESHNESS_DAYS = 60;

    /** The exception codes of a manifest refused as stale or of the other channel (state() tells them from an unreachable source). */
    public const int STALE = 3910;
    public const int WRONG_CHANNEL = 3911;

    /**
     * 3.41 review L4: the exception code of a source the site may not use (not https, another port, an internal address).
     * 3.59 (CORE-10): its own code – until 3.58 it shared 3912 with RESTORE_FAILED, so a refused package address during
     * install() was reported as a rollback that left files behind (without "Nothing has changed on the site."). Every code
     * here is distinct (unit 5520).
     */
    public const int SOURCE_REFUSED = 3914;

    /**
     * 3.19.1 (N88): the exception code of an update whose rollback could not put every file back – the site is a mix of
     * two versions, the originals are kept and the maintenance page stays up (the message says what to do; "nothing has
     * changed on the site" would be untrue).
     */
    public const int RESTORE_FAILED = 3912;

    /**
     * 4.0 (REL-7): the exception code of a site on the Stable channel whose line has no stable manifest yet (the source answers
     * 404 and never gave one) – the message says that Latest carries the version, not that the source is unreachable.
     */
    public const int NO_STABLE = 3915;

    /** The exception code of install() when another installation holds the lock: nothing was tried (3.31.2). */
    public const int BUSY = 3913;

    /**
     * 3.31.2 (N103): a failed automatic installation of a version is tried again – after an hour, then after twelve –
     * and only the third failure is final. Before, one failure (a download that timed out, a server that answered 502
     * for the seconds of the check) left the site on the old release until a person came. The setting update_attempt
     * holds "<version>" when the version is done with (announced, or out of tries) and "<version>|<tries>|<next try, Unix
     * time>" while tries are left; emptying it starts over, as before.
     */
    public const array RETRY_DELAYS = [3600, 12 * 3600];

    /**
     * 3.31.2 (pre-release review): how long the background job waits when another installation holds the update lock (an
     * administrator's click, another request) – the attempt is postponed by this many seconds instead of staying due, so
     * the requests in between neither make a pre-update backup nor try again.
     */
    public const int BUSY_WAIT = 600;

    /** The file install() locks while it runs (relative to KALETA_ROOT). */
    private const string LOCK_FILE = '/storage/cache/aktualizace.zamek';

    /** How often the check after an update asks again when a proxy answers 502, 503 or 504, and how long it waits (seconds). */
    private const int PROBE_REPEATS = 2;
    private const int PROBE_WAIT = 3;

    /**
     * What update_attempt says (see RETRY_DELAYS).
     *
     * @return array{version: string, tries: int, next: int, final: bool}
     */
    public static function attempt(string $stored): array
    {
        $parts = explode('|', $stored);
        if (count($parts) === 3 && ctype_digit($parts[1]) && ctype_digit($parts[2])) {
            return ['version' => $parts[0], 'tries' => (int) $parts[1], 'next' => (int) $parts[2], 'final' => false];
        }

        return ['version' => $stored, 'tries' => 0, 'next' => 0, 'final' => $stored !== ''];
    }

    /**
     * 3.31.2 (N103): 502, 503 and 504 are what a proxy says while the server behind it is busy or restarting – the check
     * after an update asks such an address again (twice, a few seconds apart) before the answer counts. A failure that
     * stays still rolls the update back; the background job then tries the version again later (RETRY_DELAYS).
     *
     * @param \Closure(string): array{0: int, 1: string} $fetch
     * @return \Closure(string): array{0: int, 1: string}
     */
    public static function askingAgain(\Closure $fetch, int $wait = self::PROBE_WAIT): \Closure
    {
        return static function (string $url) use ($fetch, $wait): array {
            $answer = $fetch($url);
            for ($i = 0; $i < self::PROBE_REPEATS && in_array($answer[0], [502, 503, 504], true); $i++) {
                sleep($wait);
                $answer = $fetch($url);
            }

            return $answer;
        };
    }

    /**
     * What update_attempt holds once try number $try of $version has started: the version alone when it is the last one
     * (out of tries), otherwise the count and the time of the next try. A version only announced (nothing is installed) is
     * "<version>|0|0" (4.1.6): no try was made, so it installs once automatic updates are on or the console allows it.
     */
    public static function attemptAfter(string $version, int $try, bool $install, int $now): string
    {
        $delay = self::RETRY_DELAYS[$try - 1] ?? null;

        return match (true) {
            !$install => $version . '|0|0',
            $delay === null => $version,
            default => $version . '|' . $try . '|' . ($now + $delay),
        };
    }

    /**
     * What update_attempt holds when the try of $version found another installation running (3.31.2, pre-release review):
     * the tries made so far stay (this was no try), the next one comes BUSY_WAIT seconds later. $before is what it held
     * before this try started.
     */
    public static function postponed(string $before, string $version, int $now): string
    {
        $was = self::attempt($before);

        return $version . '|' . ($was['version'] === $version && !$was['final'] ? $was['tries'] : 0) . '|' . ($now + self::BUSY_WAIT);
    }

    /**
     * Whether another installation holds the update lock right now (3.31.2, pre-release review): the background job asks
     * before it makes the pre-update backup. The lock is taken and let go at once; install() takes it for real.
     */
    public static function installRunning(): bool
    {
        $lock = @fopen(KALETA_ROOT . self::LOCK_FILE, 'c');
        if ($lock === false) {
            return false; // install() reports what is wrong with the folder
        }
        $free = flock($lock, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($lock, LOCK_UN);
        }
        fclose($lock);

        return !$free;
    }

    /**
     * The update lock for work that must not meet an installation (4.0.4, Core\InterruptedUpdate); null when one runs or the
     * file cannot be opened. The system lets it go when the process ends, also by force.
     *
     * @return resource|null
     */
    public static function takeLock()
    {
        $lock = @fopen(KALETA_ROOT . self::LOCK_FILE, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return null;
        }

        return $lock;
    }

    /** @param resource $lock from takeLock() */
    public static function letLockGo($lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    /** The first line of storage/udrzba.lock after a failed rollback: the lock then holds until a person removes it (App::boot). */
    public const string RESTORE_FAILED_MARK = 'kaleta-restore-failed';

    /** 3.10 (N310-3): a signed release date more than this many days after today (UTC) is never remembered. */
    public const int FUTURE_DAYS = 2;

    /** How many entries update_seen keeps (source + channel: latest, stable, a custom source with both channels, the next major…). */
    private const int SEEN_SOURCES = 8;

    /**
     * 3.15: the administration prompts to update once a newer release of the site's line has been available for this many
     * days. Security fixes land only in the newest release (owner's decision: no support window for older ones), and a
     * release comes out about every week – two weeks behind is a site that has missed two of them.
     */
    public const int BEHIND_DAYS = 14;

    /** The signed release date of the manifest just read when it lies in the future (admit()), for state(). */
    private string $futureDate = '';

    /**
     * 3.26.1 (N3261-1): the files of a new version were installed in this PHP process. The process still runs the old code
     * (KALETA_VERSION, the classes already loaded) and would load new classes next to them, so no background job may run
     * after it – the update check in particular would read the old line's manifest and overwrite what the update
     * remembered (after a major update the site forgot its new line). The next request runs them with the new code.
     */
    private static bool $installedNow = false;

    /** Whether this PHP process installed a new version (N3261-1): the background jobs wait for the next request. */
    public static function installedNow(): bool
    {
        return self::$installedNow;
    }

    private const array PROTECTED_PATHS = ['config.php', 'install.php', 'media/', 'storage/', 'extensions/', 'image/ukazka/', 'tools/', '.git/']; // extensions/: add-ons (3.0)
    private const int MAX_BYTES = 60 * 1024 * 1024;

    /**
     * 4.0.4 (REL-2): the files that say which version this is, written after all others (and put back first): a site whose
     * update was killed in between still says the old version, so the update is offered and tried again.
     */
    private const array LAST_FILES = ['system/soubory.json', 'system/bootstrap.php'];

    /** 4.0.4 (REL-2): replaced in one step, never half a file after a kill: without them the site or the next try does not run. */
    private const array WHOLE_FILES = ['.htaccess', ...self::LAST_FILES];

    /** The end of the name of a file that is not whole yet. */
    private const string TEMPORARY = '.zapis';

    /** @var array<string, int> the paths (as keys) the update adds – files the last complete version does not have; a rollback removes them */
    private array $created = [];

    /**
     * @param bool $major 3.15: read the manifest of the NEXT major version (aktualizace-4.json next to aktualizace.json) – only
     *                    to offer it; install() then takes only that major, and only when the administrator starts it
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly string $root = KALETA_ROOT,
        private readonly string $keyFile = KALETA_SYSTEM . '/aktualizace.pub',
        private readonly bool $major = false,
    ) {
    }

    public function url(): string
    {
        if (Demo::active()) {
            return ''; // the public demo is reset every hour and never updates itself
        }

        $source = $this->settings->get('update_url') !== '' ? $this->settings->get('update_url') : self::DEFAULT_URL;
        // 3.15: the manifest of the line this updater reads, next to the configured one; a custom source with another file
        // name is followed as it is for the site's own line and has no next-major twin
        $source = self::lineUrl($source, $this->line()) ?? ($this->major ? '' : $source);
        if ($source === '') {
            return '';
        }

        return self::channel($this->settings) === 'stable' ? (self::stableUrl($source) ?? $source) : $source;
    }

    /** The major version of a version string: "3.15.2" → 3, "4.0.0-rc1" → 4 (0 for anything else). */
    public static function majorOf(string $version): int
    {
        return preg_match('/^(\d+)\./', $version, $m) === 1 ? (int) $m[1] : 0;
    }

    /**
     * Whether a version is a pre-release (4.0.0-beta.1, 4.1.0-rc1): anything after X.Y.Z with a letter or a hyphen. A fourth
     * number (3.3.2.1) is not one, nor is a text that is no version. Pure (4.0, REL-8).
     */
    public static function isPreRelease(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+[0-9.]*[A-Za-z-]/', $version) === 1;
    }

    /**
     * Whether a site running $current is kept from $version because that is a pre-release and the site runs a final version
     * (4.0, REL-8). A site already on a pre-release gets the next one, and the final. Only within the site's own line – the
     * next major is offered as a pre-release too, with the word next to it (versionLabel). Pure.
     */
    public static function heldPreRelease(string $version, string $current): bool
    {
        return self::isPreRelease($version) && !self::isPreRelease($current);
    }

    /** A version as the offer of the next major shows it: "5.0.0", "5.0.0-beta.1 (pre-release)" (4.0, REL-8). */
    public static function versionLabel(string $version): string
    {
        return $version . (self::isPreRelease($version) ? ' (' . t('pre-release') . ')' : '');
    }

    /** The major version whose manifest this updater reads: the running one, or the next one (3.15, $major). */
    public function line(): int
    {
        return self::majorOf(KALETA_VERSION) + ($this->major ? 1 : 0);
    }

    /**
     * The file name of the manifest of a major line (3.15): aktualizace.json for 3.x and older (every site before 3.15 reads
     * only this one, so it stays on the last 3.x release), aktualizace-4.json for 4.x, aktualizace-5.json…; the stable
     * channel's twin of each (stableUrl): aktualizace-stable.json, aktualizace-4-stable.json. tools/release.php writes them.
     */
    public static function manifestFile(int $major, string $channel = 'latest'): string
    {
        return 'aktualizace' . ($major > 3 ? '-' . $major : '') . ($channel === 'stable' ? '-stable' : '') . '.json';
    }

    /**
     * Whether a version starts a major line (X.0.0, a pre-release such as 4.0.0-beta.1 too): tools/release.php wants --major
     * for it. Pure.
     */
    public static function startsMajor(string $version): bool
    {
        return preg_match('/^[1-9]\d*\.0\.0(?:[.-]|$)/', $version) === 1;
    }

    /**
     * The release tags ("v<version>", newest first) whose removed classes a package carries as legacy copies (tools/release.php,
     * Updater::cleanUpRemoved). A 3.x release walks every tag; from 4.0 on (PKG) only the tags of its own major line and the
     * newest tag before them – the final release of the previous major, the only one that installs a major (majorBlocker,
     * Migration::BASELINE) and that still loads the classes the major deleted in the request that installs it. A tag that is
     * not a version is skipped. Pure.
     *
     * @param list<string> $tags
     * @return list<string>
     */
    public static function legacyTags(array $tags, string $version): array
    {
        $major = self::majorOf($version);
        if ($major <= 3) {
            return $tags;
        }
        $walk = [];
        foreach ($tags as $tag) {
            $tagMajor = self::majorOf(substr($tag, 0, 1) === 'v' ? substr($tag, 1) : $tag);
            if ($tagMajor === 0) {
                continue;
            }
            $walk[] = $tag;
            if ($tagMajor < $major) {
                break;
            }
        }

        return $walk;
    }

    /**
     * The manifest of a major line next to an update source (3.15): …/aktualizace.json (or …/aktualizace-N.json) →
     * …/aktualizace-4.json for 4. Null for a source with another file name (it has no twins).
     */
    public static function lineUrl(string $source, int $major): ?string
    {
        $line = preg_replace('#/aktualizace(-\d+)?\.json(?=$|[?\#])#', '/' . self::manifestFile($major), $source, 1, $count);

        return $count === 1 && is_string($line) ? $line : null;
    }

    /** The channel the site chose; anything but "stable" is the default "latest" (3.8). */
    public static function channel(Settings $settings): string
    {
        return $settings->get('update_channel') === 'stable' ? 'stable' : 'latest';
    }

    /**
     * The stable manifest lies next to the latest one: …/aktualizace.json → …/aktualizace-stable.json – for the project's
     * source as for a custom one (a mirror of both files). A custom source with another file name has no stable twin (null).
     */
    public static function stableUrl(string $source): ?string
    {
        // 3.15: the stable twin of a major line's manifest too (aktualizace-4.json → aktualizace-4-stable.json)
        $stable = preg_replace('#/aktualizace(-\d+)?\.json(?=$|[?\#])#', '/aktualizace$1-stable.json', $source, 1, $count);

        return $count === 1 && is_string($stable) ? $stable : null;
    }

    /**
     * Which channel the site really follows: "latest", "stable", or "custom" – a custom update source without a stable twin,
     * which the site follows whatever channel it chose.
     */
    public function effectiveChannel(): string
    {
        $custom = $this->settings->get('update_url');

        return $custom !== '' && self::stableUrl($custom) === null ? 'custom' : self::channel($this->settings);
    }

    /**
     * The version choice (pure, 3.8): what a site running $current on PHP $php is offered by the manifest of its channel.
     * Only a newer version is ever offered – a site that moved to the stable channel while it runs a newer minor than the
     * stable manifest gets no downgrade, it waits (ahead_of = the stable version) until the stable line passes it. A release
     * for a newer PHP is not offered, the site says which PHP it needs (3.7). On the stable channel the manifest must say
     * "kanal": "stable" – a latest manifest served there by mistake (a wrong redirect, a custom source) offers nothing.
     *
     * 3.15: only a release of the site's own major version is offered ($nextMajor false) – a regular manifest that offers
     * another major (4.0 at aktualizace.json by mistake) offers nothing; with $nextMajor only one of the next major version.
     *
     * 3.57: nor is a release that needs a PHP extension the server lacks (the signed field "rozsireni", Core\PhpExtensions) –
     * vyzaduje_rozsireni names the version and the missing extensions instead. $loaded only for tests.
     *
     * 4.0 (REL-8): a site on a final version is not offered a pre-release of its own line (heldPreRelease) – so neither the
     * automatic security updates nor the fleet console install one there; the next major is offered as a pre-release too.
     *
     * @param array<string, mixed>|null $manifest
     * @param (callable(string): bool)|null $loaded
     * @return array{nova: ?array<string, mixed>, vyzaduje_php: ?array{verze: string, min_php: string, bezpecnostni: bool}, vyzaduje_rozsireni: ?array{verze: string, rozsireni: list<string>, bezpecnostni: bool}, ahead_of: ?string, chyba: ?string}
     */
    public static function choose(?array $manifest, string $channel, string $current = KALETA_VERSION, string $php = PHP_VERSION, bool $nextMajor = false, ?callable $loaded = null): array
    {
        $choice = ['nova' => null, 'vyzaduje_php' => null, 'vyzaduje_rozsireni' => null, 'ahead_of' => null, 'chyba' => null];
        if ($manifest === null || !is_scalar($manifest['verze'] ?? null)) {
            return $choice;
        }
        if ($channel === 'stable' && ($manifest['kanal'] ?? null) !== 'stable') {
            $choice['chyba'] = self::notStableMessage();

            return $choice;
        }
        $version = (string) $manifest['verze'];
        if (self::majorOf($version) !== self::majorOf($current) + ($nextMajor ? 1 : 0)) {
            // 3.15: another major is never offered; an older one on the stable channel still says the site is ahead of it
            if (!$nextMajor && $channel === 'stable' && version_compare($version, $current, '<')) {
                $choice['ahead_of'] = $version;
            }

            return $choice;
        }
        if (!$nextMajor && self::heldPreRelease($version, $current)) {
            return $choice;
        }
        if (version_compare($version, $current, '>')) {
            // 3.7: a release that needs a newer PHP than the server runs is not offered (nor installed in the background
            // or by the fleet console) – the site says which PHP it needs instead
            if (self::phpTooOld($manifest, $php)) {
                $choice['vyzaduje_php'] = ['verze' => $version, 'min_php' => self::minPhp($manifest), 'bezpecnostni' => !empty($manifest['bezpecnostni'])];
            } elseif (($missing = PhpExtensions::missing(PhpExtensions::fromManifest($manifest)['required'], $loaded)) !== []) {
                // 3.57: nor one that needs an extension this server lacks – the site names it, as with PHP
                $choice['vyzaduje_rozsireni'] = ['verze' => $version, 'rozsireni' => $missing, 'bezpecnostni' => !empty($manifest['bezpecnostni'])];
            } else {
                $choice['nova'] = $manifest;
            }
        } elseif ($channel === 'stable' && !$nextMajor && version_compare($version, $current, '<')) {
            $choice['ahead_of'] = $version;
        }

        return $choice;
    }

    /** 4.0 (REL-7): what NO_STABLE means to the administrator. */
    private function noStableMessage(): string
    {
        return t('The Stable channel has no release of Kaleta %d yet, so nothing is offered, not even security fixes. The Latest channel carries it – switch to Latest to get updates.', $this->line());
    }

    private static function notStableMessage(): string
    {
        return t('The update source of the stable channel does not offer a stable-channel release, so nothing is offered. Switch to the Latest channel or check the custom update source.');
    }

    /**
     * The oldest PHP a release runs on, from its manifest. verified() refuses a manifest without a valid min_php (4.0); the
     * 8.4 here only answers for a remembered check of an older release.
     *
     * @param array<string, mixed> $manifest
     */
    public static function minPhp(array $manifest): string
    {
        $minPhp = $manifest['min_php'] ?? null;

        return is_string($minPhp) && preg_match('/^\d+\.\d+(\.\d+)?$/D', $minPhp) === 1 ? $minPhp : '8.4';
    }

    /** @param array<string, mixed> $manifest */
    public static function phpTooOld(array $manifest, string $php = PHP_VERSION): bool
    {
        return version_compare($php, self::minPhp($manifest), '<');
    }

    /**
     * 3.57: why a release is not installed – it needs PHP extensions this server lacks.
     *
     * @param list<string> $missing
     */
    public static function missingExtensionsText(string $version, array $missing, bool $installing = false): string
    {
        return t('Version %s needs the PHP extension %s, which this server lacks. Ask your hosting to enable it, then the update will be offered here.', $version, implode(', ', $missing))
            . ($installing ? ' ' . t('Nothing was installed.') : '');
    }

    /**
     * Update status; the result of the request is remembered for 12 hours.
     *
     * 3.8: channel = latest | stable | custom (effectiveChannel); ahead_of = on the stable channel, the stable version this
     * site is already past (it waits for the stable line, never downgrades).
     *
     * 3.10: stale = the source answered with older signed update information than it gave before (N39-7); refused = it was
     * refused as stale or as the other channel's (N310-1); failing_since = when the checks started failing (0 = they work);
     * newest = the newest signed manifest this source gave the site (version, release date); future_date = the signed date
     * of the manifest just read when it lies in the future, so it was not remembered (N310-3).
     *
     * 4.0 (REL-7): no_stable = the Stable channel has no release of this major version yet (NO_STABLE).
     *
     * 3.15: behind_since = since when a newer release of the site's line has been offered (0 = none; behindDays()).
     *
     * @return array{nastaveno:bool, aktualni:string, nova:?array<string, mixed>, vyzaduje_php:?array{verze:string, min_php:string, bezpecnostni:bool}, vyzaduje_rozsireni:?array{verze:string, rozsireni:list<string>, bezpecnostni:bool}, chyba:?string, overeno:int, channel:string, ahead_of:?string, stale:bool, refused:bool, source_refused:bool, no_stable:bool, failing_since:int, newest:?array{verze:string, vydano:string, at:int}, future_date:string, behind_since:int}
     */
    public function state(bool $force = false): array
    {
        $state = ['nastaveno' => $this->url() !== '', 'aktualni' => KALETA_VERSION, 'nova' => null, 'vyzaduje_php' => null, 'vyzaduje_rozsireni' => null, 'chyba' => null, 'overeno' => 0,
            'channel' => $this->effectiveChannel(), 'ahead_of' => null, 'stale' => false, 'refused' => false, 'source_refused' => false, 'no_stable' => false, 'failing_since' => 0, 'newest' => null, 'future_date' => '', 'behind_since' => 0];
        if (!$state['nastaveno']) {
            return $state;
        }
        $cache = json_decode($this->settings->get($this->cacheKey()), true);
        // a good answer is kept 12 hours, a failure only one – a source that was briefly unreachable is asked again soon;
        // the next major's manifest 12 hours either way (3.15: until it is published, its address answers 404 – the norm)
        $keep = is_array($cache) && ($cache['chyba'] ?? null) !== null && !$this->major ? 3600 : 12 * 3600;
        if (!$force && is_array($cache) && ($cache['url'] ?? '') === $this->url() && time() - (int) ($cache['overeno'] ?? 0) < $keep) {
            $manifest = $cache['manifest'] ?? null;
            $state['chyba'] = $cache['chyba'] ?? null;
            $state['overeno'] = (int) $cache['overeno'];
            $state['stale'] = ($cache['stale'] ?? false) === true;
            $state['refused'] = ($cache['refused'] ?? false) === true;
            $state['source_refused'] = ($cache['source_refused'] ?? false) === true;
            $state['no_stable'] = ($cache['no_stable'] ?? false) === true;
            $state['failing_since'] = (int) ($cache['failing_since'] ?? 0);
            $state['future_date'] = is_string($cache['future_date'] ?? null) ? $cache['future_date'] : '';
        } else {
            try {
                $manifest = $this->manifest();
            } catch (\RuntimeException $e) {
                $manifest = null;
                $state['chyba'] = $e->getMessage();
                $state['stale'] = $e->getCode() === self::STALE;
                $state['refused'] = in_array($e->getCode(), [self::STALE, self::WRONG_CHANNEL], true);
                $state['source_refused'] = $e->getCode() === self::SOURCE_REFUSED;
                $state['no_stable'] = $e->getCode() === self::NO_STABLE;
                // 3.10: since when the checks fail – carried over while they keep failing (System status says how long)
                $state['failing_since'] = is_array($cache) && ($cache['chyba'] ?? null) !== null && (int) ($cache['failing_since'] ?? 0) > 0 ? (int) $cache['failing_since'] : time();
            }
            $state['overeno'] = time();
            $state['future_date'] = $this->futureDate;
            $this->settings->set($this->cacheKey(), (string) json_encode(['url' => $this->url(), 'overeno' => time(), 'manifest' => $manifest, 'chyba' => $state['chyba'],
                'stale' => $state['stale'], 'refused' => $state['refused'], 'source_refused' => $state['source_refused'], 'no_stable' => $state['no_stable'], 'failing_since' => $state['failing_since'], 'future_date' => $state['future_date']], JSON_UNESCAPED_UNICODE));
        }
        if ($state['no_stable']) {
            $state['chyba'] = $this->noStableMessage(); // in this request's language: the check mostly runs after a visitor's page, where admin texts have no translation
        }
        $state['newest'] = self::newestOf($this->seen(), $this->url());
        $choice = self::choose(is_array($manifest) ? $manifest : null, $state['channel'], KALETA_VERSION, PHP_VERSION, $this->major);
        if (!$this->major && $state['chyba'] === null) {
            $this->noteBehind($choice['nova']);
        }

        return ['nova' => $choice['nova'], 'vyzaduje_php' => $choice['vyzaduje_php'], 'vyzaduje_rozsireni' => $choice['vyzaduje_rozsireni'], 'ahead_of' => $choice['ahead_of'], 'chyba' => $state['chyba'] ?? $choice['chyba'],
            'behind_since' => $this->settings->int('update_behind_since')] + $state;
    }

    /** The setting that keeps the last answer of this updater's source: the site's own line, or the next major (3.15). */
    private function cacheKey(): string
    {
        return $this->major ? 'update_major_cache' : 'update_cache';
    }

    /**
     * 3.15: remembers since when a newer release of the site's line has been offered (update_behind_since, a Unix time; 0 =
     * up to date) – written only when it changes, so the check costs nothing on an up-to-date site.
     *
     * @param array<string, mixed>|null $newVersion
     */
    private function noteBehind(?array $newVersion): void
    {
        $since = $this->settings->int('update_behind_since');
        if ($newVersion === null && $since !== 0) {
            $this->settings->set('update_behind_since', '0');
        } elseif ($newVersion !== null && $since === 0) {
            $this->settings->set('update_behind_since', (string) time());
        }
    }

    /**
     * 3.15: for how many days a newer release of the site's line has been available, or null when none is offered. The
     * site has been behind at least since it first saw the offer, and at least since the newest release came out (its
     * signed date) – a site that checks rarely, or that just installed 3.15, is not counted as up to date.
     *
     * @param array{nova: ?array<string, mixed>, behind_since?: int} $state from state()
     */
    public static function behindDays(array $state, ?int $now = null): ?int
    {
        if ($state['nova'] === null) {
            return null;
        }
        $now ??= time();
        $since = ($state['behind_since'] ?? 0) > 0 ? (int) $state['behind_since'] : $now;
        $released = self::releaseDate($state['nova']);
        if ($released !== '' && ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $released)) !== false) {
            $since = min($since, $date->getTimestamp());
        }

        return max(0, intdiv($now - $since, 86400));
    }

    /**
     * 3.15 (N315-3): why the next major version cannot be installed now, or null when this site runs the newest release of
     * its own line. $state is the line's state() – the update action asks for a fresh one (state(true)). Fails closed: the
     * newest release must be confirmed – a failing, refused or stale source says nothing, and a newer release of the line
     * counts even when it needs a newer PHP.
     *
     * 3.60 (CORE-2, SCHEMA-3, NEW-4): given the site's Settings, also while work of this site is unfinished (unfinishedWork()).
     *
     * @param array{nastaveno: bool, nova: ?array<string, mixed>, vyzaduje_php: ?array{verze: string, min_php: string, bezpecnostni: bool}, vyzaduje_rozsireni?: ?array{verze: string, rozsireni: list<string>, bezpecnostni: bool}, chyba: ?string, stale: bool, refused: bool} $state
     */
    public static function majorBlocker(array $state, string $current = KALETA_VERSION, ?Settings $settings = null, ?Db $db = null): ?string
    {
        $release = self::releaseBlocker($state, $current);
        if ($release !== null || $settings === null) {
            return $release;
        }
        $unfinished = self::unfinishedWork($settings, $db);

        return $unfinished === [] ? null : implode(' ', $unfinished);
    }

    /**
     * 3.60 (CORE-2 3.x half, SCHEMA-3 conditions, NEW-4): what this site has not finished yet and a new major version must not
     * inherit half-done – the database behind the files or data migrations not run yet, a run sealing private files of
     * before 3.46 that died on a file, any import in progress, a restore
     * running, saved dates still being converted to a new time zone, a newsletter in the middle of sending. One translated sentence per reason, empty when nothing is left. This is
     * what the last 3.x release runs when 4.0 is offered, so it never throws: a check that fails is itself a reason (fails
     * closed). Minor 3.x updates never ask it. $root only for tests (storage/import and storage/zalohy under it).
     *
     * @return list<string>
     */
    public static function unfinishedWork(Settings $settings, ?Db $db = null, string $root = KALETA_ROOT): array
    {
        $reasons = [];
        $failed = static function (\Throwable $e) use (&$reasons): void {
            $reasons[] = t('Kaleta could not check that no work is left unfinished on this site (%s), and a new major version is installed only when nothing is half-done. Try again in a moment.', $e->getMessage());
        };
        $databaseReady = false;
        try {
            // 4.0.4: the new files a cut-off update left are its own work, not this version's – its next run brings their migrations
            if (Migration::pending($settings, InterruptedUpdate::filesUnfinished() ? KALETA_DB_VERSION : Migration::latest())) {
                $reasons[] = t('The database of this site is not up to date with version %s yet. Open the administration once so the migrations finish, then try again.', KALETA_VERSION);
            } else {
                $databaseReady = true;
            }
            if ($settings->get(SealedFiles::SEALING) !== '') {
                $reasons[] = t('Private files from before version 3.46 are still being sealed. Open the administration or wait for cron, then try again.');
            }
        } catch (\Throwable $e) {
            $failed($e);
        }
        try {
            if (self::importRunning($root . substr(WpFile::FOLDER, strlen(KALETA_ROOT)), time())) {
                $reasons[] = t('An import into this site has not finished. Finish or cancel it in Import and export, then try again – an import left untouched for %d days no longer holds the update back.', WpFile::KEEP_DAYS);
            }
            if (RestoreLedger::$busy || is_file($root . substr(RestoreLedger::STATE_FILE, strlen(KALETA_ROOT)))) {
                $reasons[] = t('A restore from a backup has not finished yet. Wait until it is over (or open the administration so it finishes), then try again.');
            }
        } catch (\Throwable $e) {
            $failed($e);
        }
        if ($databaseReady) { // a database behind the files is reason enough – its tables may not be there yet
            try {
                if (TimeZoneConversion::running($db ?? $settings->db()) !== null) {
                    $reasons[] = t('Saved dates are still being converted to the new time zone. Wait until it is over (cron or the administration), then try again.');
                }
            } catch (\Throwable $e) {
                $failed($e);
            }
            try {
                $sending = (int) ($db ?? $settings->db())->value("SELECT COUNT(*) FROM {newsletters} n WHERE n.status IN ('sending', 'paused')
                    AND EXISTS (SELECT 1 FROM {newsletter_queue} q WHERE q.newsletter_id = n.id AND q.next_attempt IS NOT NULL)");
                if ($sending > 0) {
                    $reasons[] = t('A newsletter is in the middle of sending (%d). Wait until cron sends the rest, or cancel it in Newsletters, then try again.', $sending);
                }
            } catch (\Throwable $e) {
                $failed($e);
            }
        }

        return $reasons;
    }

    /**
     * The phases of an import state that write nothing yet or are over (WpImport, WebImport, SiteImport and Import\Batch –
     * 'hledani' is the website crawl, 'stahovani' the fetch from a system's API).
     */
    private const array IMPORT_IDLE = ['analyza', 'hledani', 'stahovani', 'priprava', 'nahled', 'hotovo', 'obrazky-hotovo'];

    /**
     * NEW-4: is any import in progress – a state file whose phase writes to the site? WordPress, website and Kaleta imports
     * keep it in storage/import (stav-, web-, kaleta-stav-), the structured importers of Import\Batch (Ghost, Blogger, Drupal,
     * Joomla, Webflow…) in storage/import/sources (stav-). A state that does not read as one cannot be continued and does not
     * count; one in an unknown phase does. A state untouched for WpFile::KEEP_DAYS is abandoned and does not count either: every
     * batch rewrites it, the daily clean-up (WpFile::purgeOld) deletes most of them after that time, and the Kaleta import's
     * state, which it keeps, would otherwise hold the new major version back for ever.
     */
    private static function importRunning(string $folder, int $now): bool
    {
        foreach ([...(glob($folder . '/*.json') ?: []), ...(glob($folder . '/sources/*.json') ?: [])] as $file) {
            if (preg_match('/^(stav|web|kaleta-stav)-[a-f0-9]{16}\.json$/D', basename($file)) !== 1) {
                continue; // the rows of an item import, a migration report (it changes nothing), an export…
            }
            if ($now - (int) @filemtime($file) > WpFile::KEEP_DAYS * 86400) {
                continue; // abandoned (the same age purgeOld deletes it at)
            }
            $state = json_decode((string) @file_get_contents($file), true);
            if (is_array($state) && !in_array((string) ($state['faze'] ?? ''), self::IMPORT_IDLE, true)) {
                return true;
            }
        }

        return false;
    }

    /** The release part of majorBlocker() (N315-3). */
    private static function releaseBlocker(array $state, string $current): ?string
    {
        return match (true) {
            $state['nova'] !== null => t('Install version %s first – a new major version is installed only from the newest release of the current one.', (string) $state['nova']['verze']),
            $state['vyzaduje_php'] !== null => t('Install version %s first – it needs PHP %s or newer, and a new major version is installed only from the newest release of the current one.',
                $state['vyzaduje_php']['verze'], $state['vyzaduje_php']['min_php']),
            ($state['vyzaduje_rozsireni'] ?? null) !== null => t('Install version %s first – it needs the PHP extension %s, and a new major version is installed only from the newest release of the current one.',
                $state['vyzaduje_rozsireni']['verze'], implode(', ', $state['vyzaduje_rozsireni']['rozsireni'])),
            !$state['nastaveno'] || $state['chyba'] !== null || $state['stale'] || $state['refused']
                => t('Kaleta could not confirm that this site runs the newest %d.x release, and a new major version is installed only from it. Press Check now and try again.', self::majorOf($current)),
            default => null,
        };
    }

    /**
     * 3.15: the next major version on offer – the release of the next major's manifest (4.0 for a 3.15 site) – or null.
     * Read from the remembered answer (12 hours), asked anew only when that is older; never throws.
     *
     * @return array<string, mixed>|null the verified manifest: verze, vydano, zmeny, min_php, bezpecnostni…
     */
    public static function nextMajor(Settings $settings): ?array
    {
        try {
            $state = (new self($settings, major: true))->state();
        } catch (\Throwable) {
            return null;
        }

        return $state['nova'] ?? null;
    }

    /**
     * The background job "updates" (2.9, Core\Scheduler): once every 12 hours checks for a new version and installs it when
     * that is allowed – a security release with automatic updates on, or the version the fleet console allowed (the site
     * lets the console decide, Fleet\Link). Otherwise a security release is announced to the site e-mail. A version is
     * announced once; an installation that fails is tried again later, three times in all (3.31.2, RETRY_DELAYS,
     * update_attempt). A failure is recorded as an event (update.failed / update.rolled_back), so it reaches the alert
     * e-mail. Two requests at once (index.php calls this after every page) cannot both try: the attempt is taken under a
     * database lock and re-read there.
     */
    public static function runInBackground(App $app): string
    {
        $s = $app->settings();
        $a = new self($s);
        if ($a->url() === '') {
            return 'no update source';
        }
        // 3.15: the next major version is only looked up here (remembered 12 hours) so the admin pages need not ask – it is
        // never installed from the background, whatever its manifest says
        self::nextMajor($s);
        $byConsole = $s->bool('fleet_updates') && \Kaleta\Fleet\Link::isPaired($s) ? $s->get('fleet_update_allowed') : '';
        $cache = json_decode($s->get('update_cache'), true);
        $fresh = is_array($cache) && ($cache['url'] ?? '') === $a->url() && time() - (int) ($cache['overeno'] ?? 0) < (($cache['chyba'] ?? null) !== null ? 3600 : 12 * 3600);
        $attempt = self::attempt($s->get('update_attempt'));
        // 3.31.2 (N103): a version waiting for another try is looked at again when its time comes, from the remembered manifest
        // (or a try postponed while another installation ran – then possibly with no try made yet)
        $retryDue = !$attempt['final'] && $attempt['next'] > 0 && $attempt['next'] <= time();
        if ($fresh && !$retryDue && ($byConsole === '' || !version_compare($byConsole, KALETA_VERSION, '>')
            || ($attempt['version'] === $byConsole && ($attempt['final'] || $attempt['tries'] > 0 || $attempt['next'] > 0)))) { // 4.1.6: one only announced is still to be tried
            return 'checked recently';
        }
        $newVersion = $a->state(!$fresh)['nova'];
        if ($newVersion === null) {
            return 'up to date';
        }
        $version = (string) $newVersion['verze'];
        $allowedByConsole = $byConsole !== '' && $byConsole === $version;
        if ((!$allowedByConsole && empty($newVersion['bezpecnostni'])) || ($attempt['final'] && $attempt['version'] === $version)) {
            return 'version ' . $version . ' available';
        }
        $install = $allowedByConsole || $s->bool('auto_updates');
        if (!$install && $attempt['version'] === $version) {
            return 'version ' . $version . ' available'; // announced (or tried while that was allowed): one e-mail is enough
        }
        $tries = $attempt['version'] === $version ? $attempt['tries'] : 0;
        if ($install && $attempt['version'] === $version && $attempt['next'] > time()) {
            return 'version ' . $version . ' waits for try ' . ($tries + 1);
        }
        // one request at a time decides and tries: a second visit in the same moment would install (or announce) the same
        // version again and e-mail a failure that never happened
        $db = $app->db();
        $lock = $db->lockName('update-attempt');
        if ((int) $db->value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return 'version ' . $version . ' is being handled';
        }
        $try = $tries + 1;
        $total = count(self::RETRY_DELAYS) + 1;
        $stored = self::attemptAfter($version, $try, $install, time());
        $last = $stored === $version; // nothing more is tried after this one
        try {
            $before = $s->get('update_attempt');
            if ((string) ($db->value('SELECT hodnota FROM {nastaveni} WHERE promenna = ?', ['update_attempt']) ?? '') !== $before) {
                return 'version ' . $version . ' is being handled'; // another request tried or announced it while this one was deciding
            }
            $s->set('update_attempt', $stored);
            // written to the site e-mail (an address without an account): admin texts in the site's default language. The task also
            // runs from the public site, where the admin dictionary is not loaded – Language::runWith() loads it just for this moment
            // (also for installation error messages).
            [$subject, $text, $result] = Language::runWith(Language::defaults($s), function () use ($app, $a, $s, $newVersion, $version, $install, $allowedByConsole, $before, $try, $total, $last): array {
                $result = 'announced';
                $message = t('Security update %s is available. Install it in the administration: Settings → Backups and updates.', $version);
                if ($install) {
                    try {
                        if (self::installRunning()) {
                            // 3.31.2 (pre-release review): another installation runs – no backup, no try (handled below)
                            throw new \RuntimeException('', self::BUSY);
                        }
                        Backup::create($app->db(), 'predaktualizaci');
                        // 3.3.2 (N40): the decision came from the cached manifest – install only that version with that flag
                        $a->install($app->db(), $version, $allowedByConsole ? null : !empty($newVersion['bezpecnostni']));
                        $result = 'installed';
                        $message = t('Security update %s was installed automatically. A database backup was created before the installation.', $version);
                        $s->set('update_attempt', $version);
                    } catch (\Throwable $e) {
                        if ($e->getCode() === self::BUSY) {
                            // another installation runs right now (an administrator's click): this was no try. It is
                            // postponed a little – left due, every request in between would back up and try again
                            $s->set('update_attempt', self::postponed($before, $version, time()));

                            return ['', '', 'busy'];
                        }
                        $result = 'failed';
                        $message .= ' ' . t('The automatic installation failed: %s', $e->getMessage()) . ' ' . ($last
                            ? t('That was the last automatic attempt (%d of %d) – the update now waits for an administrator.', $try, $total)
                            : t('Kaleta will try again by itself – this was attempt %d of %d.', $try, $total));
                    }
                }

                return [
                    t('Kaleta: security update %s', $version),
                    $message . "\n\n" . t('Changes:') . "\n- " . implode("\n- ", (array) $newVersion['zmeny']) . "\n\n" . $s->get('site_name'),
                    $result,
                ];
            }, 'admin-');
        } finally {
            $db->value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        // an update the console decided about is the console owner's business – the client is not e-mailed (a failure still
        // reaches the alert e-mail as an event). Of the failed tries the first and the last are e-mailed, not the one between.
        $recipient = $s->get('site_email');
        if ($recipient !== '' && $subject !== '' && !empty($newVersion['bezpecnostni']) && !$allowedByConsole && ($result !== 'failed' || $try === 1 || $last)) {
            Mail::send($s, $recipient, $subject, $text);
        }

        return $result . ' ' . $version . ($result === 'failed' && !$last ? ' (try ' . $try . ' of ' . $total . ')' : '');
    }

    /**
     * @param Db|null $db the site database: the new version's migrations run right after the files are uploaded, and when they
     *                    fail, the files are reverted too (so the site is not left with new code over an unmigrated database)
     * @param string|null $expectedVersion the version the decision was made for (3.3.2): the manifest downloaded now must offer
     *                    exactly it, otherwise nothing is installed
     * @param bool|null $expectedSecurity whether that version was announced as a security release: the signed flag of the
     *                    package must say the same (an automatic installation relies on it)
     * @return string the installed version
     */
    public function install(?Db $db = null, ?string $expectedVersion = null, ?bool $expectedSecurity = null): string
    {
        if (!class_exists(\ZipArchive::class) || !function_exists('sodium_crypto_sign_verify_detached')) {
            throw new \RuntimeException(t('The server lacks the zip or sodium extension – update manually by uploading the files over FTP.'));
        }
        // download, writing, migrations and the check after it may take longer than a page view is allowed to (2.10)
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        if ($this->major && $expectedVersion === null) {
            throw new \LogicException('A major version is installed only for the version the administrator chose.');
        }
        // 3.60 (CORE-2, NEW-4): a new major version never inherits unfinished work – whoever starts it, before the source is even asked
        if ($this->major && ($unfinished = self::unfinishedWork($this->settings, $db)) !== []) {
            throw new \RuntimeException(implode(' ', $unfinished));
        }
        $m = $this->manifest();
        if ($this->effectiveChannel() === 'stable' && ($m['kanal'] ?? null) !== 'stable') {
            throw new \RuntimeException(self::notStableMessage());
        }
        // 3.15 (defence in depth): a regular update never moves to another major version, the next-major update only to the next one
        if (self::majorOf((string) $m['verze']) !== $this->line()) {
            throw new \RuntimeException($this->major
                ? t('The update source of Kaleta %d offers version %s – nothing was installed.', $this->line(), (string) $m['verze'])
                : t('Version %s is a new major version of Kaleta. It is never installed as a regular update – Settings → Backups and updates offers it on its own, with a backup first.', (string) $m['verze']));
        }
        if (!version_compare((string) $m['verze'], KALETA_VERSION, '>') || (!$this->major && self::heldPreRelease((string) $m['verze'], KALETA_VERSION))) {
            throw new \RuntimeException(t('No newer version is available.'));
        }
        // the manifest is checked again against what was decided on; the signature below covers the version and the flag
        if ($expectedVersion !== null && (string) $m['verze'] !== $expectedVersion) {
            // 3.14: the screen shows what the source offers now – before, it kept the remembered version for up to 12 hours
            // and every further click failed the same way (the owner's report from kaletacms.com, 3.12.1 vs 3.13.1)
            $this->remember($m);
            throw new \RuntimeException(t('The update source now offers version %s instead of %s – nothing was installed. The screen now shows version %s; check what it brings and update again.', (string) $m['verze'], $expectedVersion, (string) $m['verze']));
        }
        if ($expectedSecurity !== null && !empty($m['bezpecnostni']) !== $expectedSecurity) {
            $this->remember($m);
            throw new \RuntimeException(t('The update source changed whether version %s is a security release – nothing was installed. Check for updates again.', (string) $m['verze']));
        }
        if (self::phpTooOld($m)) {
            throw new \RuntimeException(t('The new version requires PHP %s; the server runs %s.', self::minPhp($m), PHP_VERSION));
        }
        if (($missing = PhpExtensions::missing(PhpExtensions::fromManifest($m)['required'])) !== []) {
            throw new \RuntimeException(self::missingExtensionsText((string) $m['verze'], $missing, true));
        }
        if (!is_writable($this->root) || !is_writable($this->root . '/system')) {
            throw new \RuntimeException(t('The system files are not writable – update manually over FTP.'));
        }
        if (Signature::keys($this->keyFile) === []) {
            throw new \RuntimeException(t('The publisher\'s public key (system/aktualizace.pub) is missing, the package cannot be verified.'));
        }

        // lock: an automatic update from background tasks and an administrator's click (or two visits at once) must not overwrite files simultaneously
        $lock = self::takeLock();
        if ($lock === null) {
            throw new \RuntimeException(t('An update is already running. Try again in a moment.'), self::BUSY);
        }
        $workDir = KALETA_ROOT . '/storage/cache/aktualizace-' . bin2hex(random_bytes(4));
        $zip = $workDir . '.zip';
        $restoreFailed = false;
        $succeeded = false;
        // N3191-4: an earlier rollback left files of two versions behind – only an update that completes clears its maintenance
        // mark; one that fails or rolls back cleanly leaves the site as mixed as before and says so
        $stuckBefore = self::restoreFailed();
        try {
            $this->download((string) $m['url'], $zip);
            $sha = hash_file('sha256', $zip);
            if (!hash_equals(strtolower((string) $m['sha256']), $sha)) {
                throw new \RuntimeException(t('The package checksum does not match.'));
            }
            // the signature also covers the security-release flag: whoever controlled only the site with the manifest must not declare a regular release a security one
            if (!Signature::isValid(Signature::packageMessage((string) $m['verze'], $sha, !empty($m['bezpecnostni'])), (string) $m['podpis'], $this->keyFile)) {
                throw new \RuntimeException(t('The package signature is not valid – the package does not come from the Kaleta publisher.'));
            }
            $files = $this->extract($zip, $workDir);
            // 3.9 (N37-4): the PHP the package itself needs, before a file is written – the package decides, whatever the
            // manifest says
            $packageMinPhp = self::packageMinPhp((string) file_get_contents($workDir . '/system/bootstrap.php'));
            if ($packageMinPhp !== null && version_compare(PHP_VERSION, $packageMinPhp, '<')) {
                throw new \RuntimeException(t('The new version requires PHP %s; the server runs %s.', $packageMinPhp, PHP_VERSION));
            }
            // 3.57: and the extensions it cannot run without (its KALETA_REQUIRED_EXTENSIONS) – the manifest's field is signed, the
            // package decides
            $packageMissing = PhpExtensions::missing(PhpExtensions::packageRequired((string) file_get_contents($workDir . '/system/bootstrap.php')) ?? []);
            if ($packageMissing !== []) {
                throw new \RuntimeException(self::missingExtensionsText((string) $m['verze'], $packageMissing, true));
            }
            // 4.0.4 (REL-2): an earlier update was cut off by the server – its originals are the last complete version, the files on
            // the site a mix. They stay the originals of this try too: its rollback goes back to that version, not to the mix
            $earlier = InterruptedUpdate::unfinished($this->settings);
            if ($earlier === null && ($complete = InterruptedUpdate::read()) !== null) {
                InterruptedUpdate::finish($db, $this->settings, $complete); // the site is complete after all
                $stuckBefore = null;
            }
            $mixed = $earlier !== null && ($earlier['from'] === KALETA_VERSION || InterruptedUpdate::goingBack($earlier));
            $originals = $mixed ? InterruptedUpdate::originals($earlier) : null;
            $from = $mixed ? $earlier['from'] : KALETA_VERSION;
            $previous = $this->releaseFiles($originals);
            $releaseHashes = $this->releaseHashes();
            touch(KALETA_ROOT . '/storage/udrzba.lock');
            // every file being overwritten is set aside first: if writing fails halfway, the site returns to its original state (not a mix of versions)
            $setAside = $originals ?? $workDir . '-puvodni';
            $files = self::versionLast($files);
            $this->created = array_flip([...($originals !== null ? $earlier['created'] : []),
                ...array_filter([...$files, '.htaccess.kaleta-nova'], fn (string $path): bool => !is_file($this->root . '/' . $path) && !is_file($setAside . '/' . $path))]);
            // what the earlier try wrote is put back too, also a file this package does not have
            $written = $originals !== null ? [...self::filesIn($originals), ...$earlier['created']] : [];
            try {
                if (!is_dir($setAside) && !mkdir($setAside, 0775, true) || !InterruptedUpdate::write(['from' => $from, 'to' => (string) $m['verze'], 'folder' => basename($setAside), 'time' => time(),
                    'phase' => InterruptedUpdate::FILES, 'created' => array_keys($this->created), 'mark' => $originals !== null ? $earlier['mark'] : (string) $stuckBefore])) {
                    throw new \RuntimeException(t('Cannot write the file %s.', 'storage/cache'));
                }
                self::reached('start');
                // files an earlier, cut-off try of ANOTHER version added go first: its migrations must not run with this one's
                self::cleanUpObsolete($this->root, array_keys($this->created), [...$files, '.htaccess.kaleta-nova']);
                foreach ($files as $relativePath) {
                    $target = $this->root . '/' . $relativePath;
                    if ($relativePath === '.htaccess' && is_file($target) && isset($releaseHashes['.htaccess']) && !hash_equals($releaseHashes['.htaccess'], (string) hash_file('sha256', $target))) {
                        // 3.41 (N118): own rules outside an unchanged "# BEGIN Kaleta … # END Kaleta" block stay, the block is replaced
                        if ($this->htaccessKept($workDir . '/' . $relativePath, $setAside, $written)) {
                            continue;
                        }
                    }
                    // what the cut-off try managed to write stays: on a server with a time limit every try gets further
                    if ($mixed && is_file($target) && filesize($target) === filesize($workDir . '/' . $relativePath) && hash_file('sha256', $target) === hash_file('sha256', $workDir . '/' . $relativePath)) {
                        continue;
                    }
                    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true)) {
                        throw new \RuntimeException(t('Cannot create the folder %s.', dirname($relativePath)));
                    }
                    $this->keepOriginal($relativePath, $setAside);
                    // N3191-3: on the list before the copy – a copy that fails half-way (a full disk) leaves a truncated file,
                    // which the rollback must put back too
                    $written[] = $relativePath;
                    if (!$this->writeFile($workDir . '/' . $relativePath, $relativePath)) {
                        throw new \RuntimeException(t('Cannot write the file %s.', $relativePath));
                    }
                    self::reached($relativePath);
                }
                InterruptedUpdate::phase(InterruptedUpdate::DATABASE);
                if ($db !== null) {
                    // migrations read files from disk, i.e. already from the new version; the changes are additive only, the old code keeps running on them
                    Migration::apply($db, $this->settings);
                }
                self::reached('database');
            } catch (\Throwable $e) {
                $stuck = $this->rollBack($written, $setAside, $db, (string) $m['verze'], $from);
                $restoreFailed = $stuck !== null;
                if ($stuck === null) {
                    $stuckBefore = $this->afterRollback($earlier, $originals !== null, $stuckBefore);
                }
                if ($db !== null) {
                    Events::record($db, 'update.failed', 'error', mb_substr(t('Installing version %s failed: %s', (string) $m['verze'], $e->getMessage()), 0, 255), ['version' => (string) $m['verze']]);
                }
                throw new \RuntimeException($e->getMessage() . ' ' . ($stuck ?? t('The website files have been returned to their state before the update.') . ($stuckBefore !== null ? ' ' . $stuckBefore : '')),
                    $restoreFailed || $stuckBefore !== null ? self::RESTORE_FAILED : 0, $e);
            }
            // 2.8: does the site work on the new version? Maintenance ends, the site is asked; when it answers with an error,
            // the previous files come back (the database changes are additive, the old version keeps working on them)
            @unlink(KALETA_ROOT . '/storage/udrzba.lock');
            $answers = [];
            $problem = $db !== null ? $this->probe((string) $m['verze'], $answers) : null;
            if ($problem !== null) {
                $stuck = $this->rollBack($written, $setAside, $db, (string) $m['verze'], $from);
                $restoreFailed = $stuck !== null;
                if ($stuck === null) {
                    $stuckBefore = $this->afterRollback($earlier, $originals !== null, $stuckBefore);
                }
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                // 3.31.2 (N103): the version is no longer marked as done here – the background job counts its own tries
                // (runInBackground), and an administrator's failed click does not take them away
                if ($stuck !== null) {
                    // not rolled back: the monthly report and the heartbeat count it as a failed update, the event above names the files
                    Events::record($db, 'update.failed', 'error', mb_substr(t('Installing version %s failed: %s', (string) $m['verze'], $problem), 0, 255), ['version' => (string) $m['verze']]);
                    throw new \RuntimeException(t('Version %s was installed but the site did not work afterwards (%s).', (string) $m['verze'], $problem) . ' ' . $stuck, self::RESTORE_FAILED);
                }
                Events::record($db, 'update.rolled_back', 'error', mb_substr(t('Version %s did not work (%s), so the site went back to version %s.', (string) $m['verze'], $problem, $from), 0, 255),
                    ['version' => (string) $m['verze'], 'answers' => array_map(fn (array $a): array => [$a[0], mb_substr(trim(strip_tags($a[1])), 0, 80)], $answers)]);
                throw new \RuntimeException(t('Version %s was installed but the site did not work afterwards (%s). The website files have been returned to their state before the update.', (string) $m['verze'], $problem)
                    . ($stuckBefore !== null ? ' ' . $stuckBefore : ''), $stuckBefore !== null ? self::RESTORE_FAILED : 0);
            }
            self::reached('check');
            self::cleanUpObsolete($this->root, $previous, $files);
            InterruptedUpdate::remove(); // before the originals: a kill in between leaves only a folder for the daily clean-up
            self::deleteFolder($setAside);
            $succeeded = true;
            self::$installedNow = true;
        } finally {
            if ($succeeded || (!$restoreFailed && $stuckBefore === null)) {
                @unlink(KALETA_ROOT . '/storage/udrzba.lock');
            } elseif (!$restoreFailed && $stuckBefore !== null) {
                self::writeMark($stuckBefore); // N3191-4: the earlier mix of versions is still there – its maintenance page stays
            } // N88: after a rollback that left files behind, its own mark stays
            @unlink($zip);
            self::deleteFolder($workDir);
            self::letLockGo($lock);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        // the version just installed is the newest the source knows: the admin page right after the update need not ask again
        // (asking the source in that moment failed on sites that are their own update source and showed a red error, 2.10.2);
        // 3.15: after a major update this source is the new version's own line – remembered as the answer of its own check
        $this->remember($m, $this->major ? 'update_cache' : null);
        if ($this->major) {
            $this->settings->set('update_major_cache', '');
        }
        if ($db !== null) {
            Events::record($db, 'update.applied', 'info', t('Version %s was installed (from %s).', (string) $m['verze'], KALETA_VERSION), ['version' => (string) $m['verze'], 'from' => KALETA_VERSION]);
        }

        return (string) $m['verze'];
    }

    /**
     * 3.41 (N118): the site's own .htaccess. Own rules outside an unchanged "# BEGIN Kaleta … # END Kaleta" block stay and the
     * block is replaced ($new, the package's file, gets the merged text); custom edits inside Kaleta's rules (or a file from
     * before 3.41) are not overwritten – the new version is placed next to it as .htaccess.kaleta-nova for comparison, and
     * System status lists the lines to carry over. 3.60: that file is set aside like every other one the update writes or
     * removes, so a rollback deletes the copy this update made and puts back one that waited there before.
     *
     * @param list<string> $written
     * @return bool true when the site's .htaccess stays as it is
     */
    private function htaccessKept(string $new, string $setAside, array &$written): bool
    {
        $target = $this->root . '/.htaccess';
        $merged = self::mergeHtaccess((string) file_get_contents($target), (string) file_get_contents($new));
        if ($merged === null) {
            $this->setAside('.htaccess.kaleta-nova', $setAside, $written);
            copy($new, $target . '.kaleta-nova');

            return true;
        }
        file_put_contents($new, $merged);
        if (is_file($target . '.kaleta-nova')) { // an older copy waiting to be carried over is in place now
            $this->setAside('.htaccess.kaleta-nova', $setAside, $written);
            @unlink($target . '.kaleta-nova');
        }

        return false;
    }

    /**
     * Before the update writes (or removes) a file next to the package's own (3.60, .htaccess.kaleta-nova): the file as it is
     * goes to the set-aside folder and the path onto the list the rollback (restore()) goes through – a file that was not
     * there is removed again. The loop in install() does the same for the package's files.
     *
     * @param list<string> $written
     */
    private function setAside(string $relativePath, string $setAside, array &$written): void
    {
        $this->keepOriginal($relativePath, $setAside);
        $written[] = $relativePath;
    }

    /**
     * A copy of the site's file into the set-aside folder. 4.0.4 (REL-2): a copy already there is the original of an earlier,
     * cut-off try and wins over the file on the site (which may be of the new version); a file such a try added has no
     * original. The copy gets its name only when it is whole – a kill half-way must not leave half a file as the original.
     */
    private function keepOriginal(string $relativePath, string $setAside): void
    {
        $target = $this->root . '/' . $relativePath;
        $copy = $setAside . '/' . $relativePath;
        if (!is_file($target) || is_file($copy) || isset($this->created[$relativePath])) {
            return;
        }
        if (!is_dir(dirname($copy)) && !mkdir(dirname($copy), 0775, true) || !copy($target, $copy . self::TEMPORARY) || !rename($copy . self::TEMPORARY, $copy)) {
            throw new \RuntimeException(t('Cannot write the file %s.', 'storage/cache'));
        }
    }

    /**
     * Copies a file to its place on the site. WHOLE_FILES are written next to it and renamed (4.0.4); where that is not
     * possible (a folder that cannot be written, a link) the file is overwritten like the others. So is a file of another
     * owner: the renamed copy would belong to PHP and the FTP account could no longer overwrite it.
     */
    private function writeFile(string $from, string $relativePath): bool
    {
        $target = $this->root . '/' . $relativePath;
        if (in_array($relativePath, self::WHOLE_FILES, true) && !is_link($target)) {
            $new = $target . self::TEMPORARY;
            if (@copy($from, $new) && (!is_file($target) || (fileowner($new) === fileowner($target) && @chmod($new, (int) fileperms($target) & 0777))) && @rename($new, $target)) {
                return true;
            }
            @unlink($new);
        }

        return @copy($from, $target);
    }

    /** The half-written copies of WHOLE_FILES a kill may leave. */
    public static function removeTemporary(string $root): void
    {
        foreach (self::WHOLE_FILES as $relativePath) {
            @unlink($root . '/' . $relativePath . self::TEMPORARY);
        }
    }

    /**
     * @param list<string> $files
     * @return list<string> the same files, each once, those that say the version at the end (LAST_FILES)
     */
    private static function versionLast(array $files): array
    {
        return [...array_values(array_diff(array_unique($files), self::LAST_FILES)), ...array_values(array_intersect(self::LAST_FILES, $files))];
    }

    /** @return list<string> the files of a set-aside folder, as paths from the site root */
    private static function filesIn(string $folder): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1));
            if ($file->isFile() && !$file->isLink() && !str_ends_with($relativePath, self::TEMPORARY) && self::corePath($relativePath)) {
                $files[] = $relativePath;
            }
        }

        return $files;
    }

    /**
     * Every file came back: the note of this update goes (4.0.4, REL-2). When an earlier update had left a mix and its
     * originals were gone, the site is the same mix again – its note comes back.
     *
     * @param array{from: string, to: string, folder: string, time: int, phase: string, created: list<string>, mark: string}|null $earlier
     * @param string|null $stuckBefore the maintenance mark this update started with (restoreFailed())
     * @return string|null the mark that must stay: the state the site went back to is itself a mix of versions
     */
    private function afterRollback(?array $earlier, bool $hadOriginals, ?string $stuckBefore): ?string
    {
        if ($earlier !== null && !$hadOriginals) {
            InterruptedUpdate::write($earlier);

            return $stuckBefore;
        }
        InterruptedUpdate::remove();
        if ($earlier === null) {
            return $stuckBefore;
        }

        return $earlier['mark'] !== '' ? $earlier['mark'] : null; // back before the earlier try: what was true then counts
    }

    /** A point the installation got to: the tests end the process here by force (Core\TestSeams), a real site does nothing. */
    private static function reached(string $point): void
    {
        TestSeams::killAt('KALETA_UPDATE_KILL', $point);
    }

    /**
     * Files written by the update go back: each from the set-aside copy, a new one is removed. 3.19.1 (N88): a file that
     * cannot be put back (a full disk or quota, a file owned by another user – often the same cause that made the update
     * fail) is counted, and the set-aside folder is deleted only when every file came back; otherwise it is the only copy
     * of the originals and stays.
     *
     * @param list<string> $written
     * @return list<string> the files that could not be put back, in the order they were written
     */
    private function restore(array $written, string $setAside): array
    {
        $failed = [];
        // 4.0.4 (REL-2): the files that say the version go back first – a rollback cut off half-way leaves the old version, which
        // is offered the update again
        foreach (array_reverse(self::versionLast($written)) as $relativePath) {
            $original = $setAside . '/' . $relativePath;
            $target = $this->root . '/' . $relativePath;
            $back = is_file($original) ? $this->writeFile($original, $relativePath) && hash_file('sha256', $original) === hash_file('sha256', $target)
                : !file_exists($target) || @unlink($target);
            if (!$back) {
                $failed[] = $relativePath;
            }
            self::reached('back:' . $relativePath);
        }
        self::removeTemporary($this->root);
        if ($failed === []) {
            self::deleteFolder($setAside);
        }

        return array_reverse($failed);
    }

    /**
     * Rolls the written files back (restore). Null when every file came back. Otherwise (N88) the site is a mix of two
     * versions: the set-aside folder stays, storage/udrzba.lock is written with RESTORE_FAILED_MARK so visitors keep
     * getting the maintenance page until a person fixes the files (App::boot honours it however old it is), the event
     * update.restore_failed names the folder and the files (the alert e-mail carries it), and the text for the
     * administrator and the background job's e-mail comes back.
     *
     * @param list<string> $written
     */
    private function rollBack(array $written, string $setAside, ?Db $db, string $version, string $from = KALETA_VERSION): ?string
    {
        InterruptedUpdate::phase(InterruptedUpdate::ROLLBACK);
        $folder = str_starts_with($setAside, KALETA_ROOT . '/') ? substr($setAside, strlen(KALETA_ROOT) + 1) : $setAside;
        // N3191-5: the maintenance mark goes first – a rollback that stops half-way (a time limit, a crash) leaves visitors on
        // the maintenance page and the administrator a note, not a silent mix of versions
        $marked = self::writeMark(t('An update was being rolled back and did not finish – some files may be of the new version. The originals are in %s; upload the files of version %s over FTP, then delete storage/udrzba.lock.', $folder, $from));
        $failed = $this->restore($written, $setAside);
        // 4.0.10: visitors compiled files of the release that just went away (system/bootstrap.php with its KALETA_VERSION and
        // KALETA_DB_VERSION among them) – a PHP that never re-checks files would run them until it restarts. Only the cache of
        // the PHP that runs this install (the web server for the administration and the cron route)
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        if ($failed === []) {
            return null; // install() removes the mark (or puts back an earlier one)
        }
        InterruptedUpdate::phase(InterruptedUpdate::RESTORE_FAILED); // the note stays: the next update uses the originals, the clean-up leaves them
        $text = self::restoreFailedText(count($failed), $failed, $folder, $from);
        if (!self::writeMark($text) || !$marked) {
            $text .= ' ' . t('The maintenance page could not be switched on (storage/udrzba.lock cannot be written) – visitors may see errors until the files are fixed.');
        }
        if ($db !== null) {
            Events::record($db, 'update.restore_failed', 'error', mb_substr(t('Installing version %s failed and %d file(s) could not be put back – the originals are in %s.', $version, count($failed), $folder), 0, 255),
                ['version' => $version, 'from' => $from, 'folder' => $folder, 'count' => count($failed), 'files' => array_slice($failed, 0, 50)]);
        }

        return $text;
    }

    /**
     * What the administrator (and the background job's e-mail) reads after a rollback that left files behind (N88).
     *
     * @param list<string> $files
     */
    public static function restoreFailedText(int $count, array $files, string $folder, string $version): string
    {
        $shown = implode(', ', array_slice($files, 0, 5)) . (count($files) > 5 ? ', …' : '');

        return t('%d file(s) could not be put back (%s), so the site is a mix of two versions. The originals are in %s: copy them back over FTP, or upload the files of version %s over FTP, then delete storage/udrzba.lock. Until then visitors see the maintenance page.', $count, $shown, $folder, $version);
    }

    /** Writes storage/udrzba.lock with the mark of a rollback that left files behind (N88); false when it cannot be written. */
    private static function writeMark(string $text): bool
    {
        return @file_put_contents(KALETA_ROOT . '/storage/udrzba.lock', self::RESTORE_FAILED_MARK . "\n" . $text . "\n", LOCK_EX) !== false;
    }

    /** N88: the text of a rollback that left files behind while storage/udrzba.lock still says so; null otherwise. */
    public static function restoreFailed(string $lock = KALETA_ROOT . '/storage/udrzba.lock'): ?string
    {
        if (!is_file($lock)) {
            return null;
        }
        $content = (string) @file_get_contents($lock, false, null, 0, 4096);
        if (!str_starts_with($content, self::RESTORE_FAILED_MARK)) {
            return null;
        }

        return trim(substr($content, strlen(self::RESTORE_FAILED_MARK)));
    }

    /**
     * After the files are written: asks the site itself whether the new version runs – the cron address with a one-time
     * probe code must answer with the new version, and the home page and the administration must not end with a server
     * error. Returns the problem, or null when it works – also when the site cannot reach itself (some hostings block
     * that): an update is never undone without a clear sign that it broke the site.
     *
     * @param array<string, array{0: int, 1: string}> $answers what the site answered (for the event when the update is undone)
     * @param-out array<string, array{0: int, 1: string}> $answers
     */
    private function probe(string $version, array &$answers): ?string
    {
        $answers = [];
        $site = rtrim($this->settings->get('site_url'), '/');
        if ($site === '' || getenv('KALETA_UPDATE_PROBE') === 'off') {
            return null;
        }
        $code = bin2hex(random_bytes(12));
        $this->settings->set('update_probe', $code);
        // the web server must run the new files, not the cached old ones (a mix of both can fail where nothing is broken)
        $reset = function_exists('opcache_reset') && @opcache_reset();
        if (filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL)) {
            if (filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOL)) {
                // other PHP processes (and hostings that restrict opcache_reset) notice changed files after revalidate_freq
                sleep(min(10, max(0, (int) ini_get('opcache.revalidate_freq'))) + 1);
            } elseif (!$reset) {
                $this->settings->set('update_probe', '');

                return null; // files are never checked again and the cache cannot be cleared – the answers would say nothing
            }
        }
        /** @var \Closure(string): array{0: int, 1: string} $fetch */
        $fetch = $this->probeFetch ?? function (string $url): array {
            $context = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true, 'follow_location' => 1, 'max_redirects' => 3,
                'header' => "User-Agent: Kaleta-update-check/" . KALETA_VERSION . "\r\n"], 'ssl' => ['verify_peer' => true]]);
            $body = @file_get_contents($url, false, $context, 0, 200_000);
            $status = 0;
            foreach (last_response_headers($http_response_header ?? null) as $line) { // @phpstan-ignore nullCoalesce.variable (undefined on PHP 8.3 when the request fails)
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $s)) {
                    $status = (int) $s[1]; // the last one wins (after redirects)
                }
            }

            return [$status, $body === false ? '' : $body];
        };
        $fetch = self::askingAgain($fetch, $this->probeFetch === null ? self::PROBE_WAIT : 0);
        try {
            $probe = $fetch($site . '/ulohy?probe=' . $code);
            if (str_starts_with(trim($probe[1]), 'KALETA-PROBE ') && trim($probe[1]) !== 'KALETA-PROBE ' . $version) {
                // the old version answered: PHP still runs the cached old files (opcache checks them every few seconds)
                sleep(3);
                $probe = $fetch($site . '/ulohy?probe=' . $code);
            }
            // no answer at all: the site cannot reach itself (a hosting firewall, one PHP worker) – the rest would only wait
            $unreachable = $probe[0] === 0;
            $answers = [
                'probe' => $probe,
                'home' => $unreachable ? [0, ''] : $fetch($site . '/'),
                'admin' => $unreachable ? [0, ''] : $fetch($site . '/admin.php'),
            ];
        } finally {
            $this->settings->set('update_probe', '');
        }

        return self::probeVerdict($answers, $version, $this->settings->bool('maintenance'));
    }

    /**
     * Whether the answers say the new version is broken: only a server error counts. Nothing reachable, a refusal or an
     * answer of the old version (PHP still runs cached files, or a proxy answers) = unknown, not broken (null) – undoing
     * a working update would be worse than keeping it.
     *
     * In maintenance mode (3.31.2, N102) the home page answers 503 to everyone who is not signed in – that is the site
     * working as set, not an error: the answer of the home page then says nothing, the check itself (/ulohy, which runs in
     * maintenance mode too) and the administration decide. Any other status of the home page still counts.
     *
     * @param array{probe: array{0: int, 1: string}, home: array{0: int, 1: string}, admin: array{0: int, 1: string}} $answers [status, body]
     * @param bool $maintenance the site is in maintenance mode (the setting "maintenance")
     */
    public static function probeVerdict(array $answers, string $version, bool $maintenance = false): ?string
    {
        if ($answers['probe'][0] >= 500 && trim($answers['probe'][1]) !== 'KALETA-PROBE ' . $version) {
            return t('the site does not start');
        }
        foreach (['home' => t('the home page'), 'admin' => t('the administration')] as $key => $what) {
            if ($key === 'home' && $maintenance && $answers[$key][0] === 503) {
                continue;
            }
            if ($answers[$key][0] >= 500) {
                return t('%s ends with error %d', $what, $answers[$key][0]);
            }
        }

        return null;
    }

    /**
     * What of a downloaded manifest the site may act on (3.9, manifest signature v2; audit findings N38-3 and N37-4).
     *
     * "podpis2" must be there and valid (Signature::manifestValid), so every field the site acts on is the publisher's, the
     * channel and min_php included; a manifest without it, with an invalid one, or (4.0) without a valid min_php is refused:
     * nothing is offered or installed. The manifests from before 3.9, read under the v1 rules, are gone with 4.0 (SIG).
     * The v1 signature ("podpis") is checked at installation as before.
     *
     * @param array<array-key, mixed> $manifest the decoded manifest, before anything in it is changed
     * @return array<array-key, mixed>
     */
    public static function verified(array $manifest, string $keyFile): array
    {
        if (!array_key_exists('podpis2', $manifest) || !Signature::manifestValid($manifest, $keyFile)) {
            throw new \RuntimeException(t('The update information is not signed by the Kaleta publisher, so nothing is offered or installed.'));
        }
        if (!is_string($manifest['min_php'] ?? null) || preg_match('/^\d+\.\d+(\.\d+)?$/D', $manifest['min_php']) !== 1) {
            throw new \RuntimeException(t('The update information file is not in a valid format.'));
        }
        // 3.57: the extensions a release needs only under a valid signature v3; one that is there but does not match refuses the
        // manifest like v2, a manifest without it states no extensions (install() still reads the package's own list).
        // 3.57 review (4): a field this version cannot read (a key or a name a later release may add) is dropped, not refused –
        // nothing is signed over it here, and install() checks the package's own constant before a file is written
        if (array_key_exists('podpis3', $manifest) && Signature::manifestMessageV3($manifest) === null) {
            unset($manifest['podpis3']);
        }
        if (array_key_exists('podpis3', $manifest) && !Signature::manifestValidV3($manifest, $keyFile)) {
            throw new \RuntimeException(t('The update information is not signed by the Kaleta publisher, so nothing is offered or installed.'));
        }
        if (!array_key_exists('podpis3', $manifest)) {
            unset($manifest['rozsireni']);
        }
        // 4.0.14: the switch of geocoding only under a valid signature v4 – one that is there but does not match refuses the
        // manifest like v2 and v3; without it the field is dropped. A v4 this version cannot read (no boolean "geocoding" – a
        // later format, or the line deleted by hand) is dropped like an unreadable v3, so it never locks the site out of updates.
        // A manifest without a signed statement leaves the setting as it was (manifest()): stripping both keys from an "off"
        // manifest does not switch geocoding back on.
        if (array_key_exists('podpis4', $manifest) && Signature::manifestMessageV4($manifest) === null) {
            unset($manifest['podpis4']);
        }
        if (array_key_exists('podpis4', $manifest) && !Signature::manifestValidV4($manifest, $keyFile)) {
            throw new \RuntimeException(t('The update information is not signed by the Kaleta publisher, so nothing is offered or installed.'));
        }
        if (!array_key_exists('podpis4', $manifest)) {
            unset($manifest['geocoding']);
        }

        return $manifest;
    }

    /**
     * Is a verified manifest older than the newest signed one the same update source already gave this site (3.10, audit
     * N39-7)? A host or mirror that serves an older, validly signed manifest would otherwise freeze the site on it, or – on
     * a site that has not updated yet – offer an older release than the source really has.
     *
     * Order: the signed release date ("vydano", YYYY-MM-DD) first, the version on the same day (tools/release.php writes the
     * day only, and a patch can follow on the same day). A newer date wins even with a lower version: the publisher may
     * deliberately re-sign (docs/RELEASING.md). Without a valid date a manifest sorts below any dated one.
     *
     * @param array<array-key, mixed> $manifest the verified manifest (verified())
     * @param array{verze: string, vydano: string, at?: int}|null $seen the newest one the source gave before (null = none yet)
     */
    public static function isStale(array $manifest, ?array $seen): bool
    {
        if ($seen === null) {
            return false;
        }
        $date = self::releaseDate($manifest);
        if ($date !== $seen['vydano']) {
            return $date < $seen['vydano'];
        }

        return version_compare(is_scalar($manifest['verze'] ?? null) ? (string) $manifest['verze'] : '', $seen['verze'], '<');
    }

    /**
     * The signed release date of a manifest (YYYY-MM-DD) as a site orders by it; '' when it is missing or not a date.
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function releaseDate(array $manifest): string
    {
        $date = $manifest['vydano'] ?? null;

        return is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $d) === 1 && checkdate((int) $d[2], (int) $d[3], (int) $d[1]) ? $date : '';
    }

    /**
     * The newest signed manifest each update source gave this site, per channel: "<update source address>#<signed kanal>"
     * => version, release date and when it was received (setting update_seen, 3.10; the channel in the key since N310-1).
     *
     * @return array<string, array{verze: string, vydano: string, at: int}>
     */
    private function seen(): array
    {
        $seen = [];
        foreach ((array) json_decode($this->settings->get('update_seen'), true) as $key => $entry) {
            if (is_string($key) && is_array($entry) && is_string($entry['verze'] ?? null) && is_string($entry['vydano'] ?? null)) {
                $seen[$key] = ['verze' => $entry['verze'], 'vydano' => $entry['vydano'], 'at' => (int) ($entry['at'] ?? 0)];
            }
        }

        return $seen;
    }

    /**
     * Whether a site may act on a verified manifest, and what it then remembers (pure, 3.10; audit N39-7, N310-1, N310-3).
     *
     * 1. The channel first, before anything is remembered (N310-1): on the stable channel only a manifest that says
     *    "kanal": "stable" counts, on the latest channel never one that says "stable". A custom source without a stable twin
     *    takes both, as before. Otherwise the other channel's genuine manifest, served once at the wrong address, would make the right one
     *    look stale – a lasting block on Stable, a silent freeze on Latest.
     * 2. Freshness (N39-7): the newest one remembered for this source AND its channel (key "<url>#<kanal>") must not be
     *    newer (isStale).
     * 3. A manifest is remembered, but not one dated more than FUTURE_DAYS after today (N310-3): a wrong date (a
     *    typo, the clock of the signing machine – or of this server) would otherwise lock out every later release. It is
     *    still offered; System status reports the date.
     *
     * @param array<array-key, mixed> $manifest the verified manifest (verified())
     * @param string $channel effectiveChannel(): latest | stable | custom
     * @param array<string, array{verze: string, vydano: string, at: int}> $seen
     * @return array{refused: ?string, newest: ?array{verze: string, vydano: string, at: int}, seen: array<string, array{verze: string, vydano: string, at: int}>, future: ?string}
     *         refused = null | "channel" | "stale"; newest = the remembered one it was compared with; future = a date not remembered
     */
    public static function admit(array $manifest, string $channel, string $url, array $seen, ?int $now = null): array
    {
        $now ??= time();
        $result = ['refused' => null, 'newest' => null, 'seen' => $seen, 'future' => null];
        $kanal = is_string($manifest['kanal'] ?? null) && $manifest['kanal'] !== '' ? $manifest['kanal'] : 'latest';
        if ($channel !== 'custom' && ($channel === 'stable') !== ($kanal === 'stable')) {
            $result['refused'] = 'channel';

            return $result;
        }
        $key = $url . '#' . $kanal;
        if (self::isStale($manifest, $seen[$key] ?? null)) {
            return ['refused' => 'stale', 'newest' => $seen[$key]] + $result;
        }
        $date = self::releaseDate($manifest);
        if ($date > gmdate('Y-m-d', $now + self::FUTURE_DAYS * 86400)) {
            $result['future'] = $date;

            return $result;
        }
        unset($seen[$key]); // the source just used goes last, the oldest ones drop out
        $seen[$key] = ['verze' => (string) $manifest['verze'], 'vydano' => $date, 'at' => $now];
        $result['seen'] = array_slice($seen, -self::SEEN_SOURCES, null, true);

        return $result;
    }

    /**
     * How old the newest update information of the source is, in days, when it is older than FRESHNESS_DAYS – otherwise
     * null (3.11, UX310-3: System status and Backups and updates show the same warning from it).
     *
     * @param array{newest: ?array{verze: string, vydano: string, at: int}} $state from state()
     */
    public static function staleDays(array $state, ?int $now = null): ?int
    {
        $published = $state['newest'] !== null && $state['newest']['vydano'] !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $state['newest']['vydano']) : false;
        $now ??= time();
        if ($published === false || $published->getTimestamp() >= $now - self::FRESHNESS_DAYS * 86400) {
            return null;
        }

        // calendar days in the site's time zone: counting seconds would add a day late in the evening across a change of
        // summer time (a date published 70 days ago read as 71)
        return (int) $published->diff((new \DateTimeImmutable('@' . $now))->setTimezone($published->getTimezone()))->days;
    }

    /**
     * The newest manifest remembered for an update source, of any channel (a custom source may have both).
     *
     * @param array<string, array{verze: string, vydano: string, at: int}> $seen
     * @return array{verze: string, vydano: string, at: int}|null
     */
    public static function newestOf(array $seen, string $url): ?array
    {
        $newest = null;
        foreach ($seen as $key => $entry) {
            if (str_starts_with($key, $url . '#') && ($newest === null || $entry['vydano'] > $newest['vydano'] || ($entry['vydano'] === $newest['vydano'] && version_compare($entry['verze'], $newest['verze'], '>')))) {
                $newest = $entry;
            }
        }

        return $newest;
    }

    /**
     * Applies admit() to a downloaded manifest: refuses it with a message the administrator can act on, or remembers it.
     *
     * @param array<array-key, mixed> $manifest the verified manifest
     */
    private function admitManifest(array $manifest): void
    {
        $channel = $this->effectiveChannel();
        $seen = $this->seen();
        $verdict = self::admit($manifest, $channel, $this->url(), $seen);
        $version = is_scalar($manifest['verze'] ?? null) ? (string) $manifest['verze'] : '?';
        if ($verdict['refused'] === 'channel') {
            throw new \RuntimeException($channel === 'stable' ? self::notStableMessage()
                : t('The update source of the Latest channel answered with the stable-channel release (version %s) – usually a wrong redirect at the source. Nothing is offered or installed from it; the check repeats every hour.', $version), self::WRONG_CHANNEL);
        }
        if ($verdict['refused'] === 'stale' && $verdict['newest'] !== null) {
            throw new \RuntimeException(t('The update source answered with older update information (version %s, published %s) than it gave this site before (version %s, published %s) – an outdated copy of the file, or someone serving an old one on purpose. Nothing is offered or installed from it; the check repeats every hour.',
                $version, self::releaseDate($manifest) !== '' ? self::releaseDate($manifest) : '?', $verdict['newest']['verze'], $verdict['newest']['vydano'] !== '' ? $verdict['newest']['vydano'] : '?'), self::STALE);
        }
        $this->futureDate = $verdict['future'] ?? '';
        if ($verdict['seen'] !== $seen) {
            $this->settings->set('update_seen', (string) json_encode($verdict['seen'], JSON_UNESCAPED_SLASHES));
        }
    }

    /** Remembers a verified manifest as the answer of the last check, so the update screen shows it (3.14). */
    private function remember(array $manifest, ?string $key = null): void
    {
        // the warning about a manifest signed with a date in the future stays (N314-5)
        $this->settings->set($key ?? $this->cacheKey(), (string) json_encode(['url' => $this->url(), 'overeno' => time(), 'manifest' => $manifest, 'chyba' => null,
            'future_date' => $this->futureDate], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Forgets every remembered manifest and the last check (3.10, N310-3: Settings -> Backups and updates, "Forget
     * remembered update information"): the next check accepts whatever valid signed manifest the source gives.
     */
    public function forgetSeen(): void
    {
        $this->settings->set('update_seen', '');
        $this->settings->set('update_cache', '');
        $this->settings->set('update_major_cache', '');
    }

    /** The oldest PHP a package says it needs (KALETA_MIN_PHP in its system/bootstrap.php, 3.7 and later); null = it does not say. */
    public static function packageMinPhp(string $bootstrapSource): ?string
    {
        return preg_match("/^const KALETA_MIN_PHP = '(\\d+\\.\\d+(?:\\.\\d+)?)';/m", $bootstrapSource, $found) === 1 ? $found[1] : null;
    }

    /**
     * 4.0.14: does a verified manifest switch geocoding off for every site ("geocoding": false – Core\Geocoder, at the request
     * of the OpenStreetMap Foundation)? Only the boolean false does, and verified() keeps the field only under a valid
     * signature v4 (Signature::manifestMessageV4).
     *
     * @param array<array-key, mixed> $m
     */
    public static function geocodingOff(array $m): bool
    {
        return self::geocodingState($m) === false;
    }

    /**
     * 4.0.14 review: what a verified manifest says about geocoding – true (allowed), false (switched off), null (it says
     * nothing: a manifest before 4.0.14, or one whose signed field was stripped; the setting stays as it was).
     * tools/release.php signs the field into every manifest from 4.0.14 on.
     *
     * @param array<array-key, mixed> $m
     */
    public static function geocodingState(array $m): ?bool
    {
        return is_bool($m['geocoding'] ?? null) ? $m['geocoding'] : null;
    }

    /**
     * 4.0.14 review round 3 (F1): may this manifest's geocoding statement change the setting? Only when it is not older than
     * the newest manifest this source gave before, over both channels (newestOf) – admit() compares per channel, so on a
     * custom source (which takes both) an older Stable "on" would otherwise undo a newer Latest "off". A manifest without a
     * readable date never outranks a remembered one.
     *
     * @param array<array-key, mixed> $m the verified manifest
     * @param array<string, array{verze: string, vydano: string, at: int}> $seen remembered before this manifest was admitted
     */
    public static function geocodingApplies(array $m, array $seen, string $url): bool
    {
        $newest = self::newestOf($seen, $url);

        return $newest === null || self::releaseDate($m) >= $newest['vydano'];
    }

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        try {
            $json = $this->http($this->url(), 200 * 1024, 6); // short limit: the check runs after the page is sent, but not every server can detach it
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 404 && !$this->major && $this->effectiveChannel() === 'stable' && self::newestOf($this->seen(), $this->url()) === null) {
                throw new \RuntimeException($this->noStableMessage(), self::NO_STABLE, $e);
            }
            throw $e;
        }
        $m = json_decode($json, true);
        if (!is_array($m) || !isset($m['verze'], $m['url'], $m['sha256'], $m['podpis']) || !preg_match('/^\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?$/D', (string) $m['verze'])) {
            throw new \RuntimeException(t('The update information file is not in a valid format.'));
        }
        $m = self::verified($m, $this->keyFile); // 3.9: before anything else is read from it
        $seenBefore = $this->seen();
        $this->admitManifest($m); // 3.10 (N39-7, N310-1): of this channel, and not older than what this source gave before
        $geocoding = self::geocodingApplies($m, $seenBefore, $this->url()) ? self::geocodingState($m) : null;
        if (!$this->major && $geocoding !== null) { // 4.0.14: the kill switch of geocoding rides on the site's own line; a failed check, or a manifest that says nothing, changes nothing
            $this->settings->set('geocoding_off', $geocoding ? '0' : '1');
        }
        $m['zmeny'] = array_values(array_filter(array_map(fn ($z): string => mb_substr((string) $z, 0, 300), (array) ($m['zmeny'] ?? []))));

        return $m;
    }

    private function download(string $url, string $target): void
    {
        file_put_contents($target, $this->http($url, self::MAX_BYTES));
    }

    private function http(string $url, int $maxBytes, int $timeoutSeconds = 30): string
    {
        $testCopy = TestSeams::enabled();
        // 3.41 (N119): redirects are followed here, one hop at a time, and every hop is checked like the source itself – an
        // https source can no longer send the site to plain http or into the server's own network
        for ($hop = 0; ; $hop++) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (!self::sourceAllowed($url, $testCopy)) {
                throw new \RuntimeException($hop === 0 ? t('The update source must use an https:// address.') : t('The update source leads to an address that is not allowed (%s).', $host), self::SOURCE_REFUSED);
            }
            // 3.41 review L4: on a live site the name must resolve to public addresses only, on port 443 – and the request
            // is pinned to the checked address (Outbound::pin), so the name cannot be re-pointed between the check and the fetch
            $target = Links::target($url);
            if (!$testCopy && !is_array($target)) {
                throw new \RuntimeException(self::refusal($url, $target === false), self::SOURCE_REFUSED);
            }
            [$status, $location, $data] = function_exists('curl_init')
                ? self::curlGet(is_array($target) ? $target : null, $url, $maxBytes, $timeoutSeconds)
                : self::streamGet($url, $maxBytes, $timeoutSeconds);
            if ($status >= 300 && $status < 400 && $location !== '' && $hop < 5) {
                $url = self::redirectTarget($url, $location);
                continue;
            }
            if ($data === false || $data === '' || $status >= 300) {
                throw new \RuntimeException(t('The update source is not reachable (%s).', $host), $status === 404 ? 404 : 0); // 4.0 (REL-7): manifest() tells a missing file apart
            }
            if (strlen($data) > $maxBytes) {
                throw new \RuntimeException(t('The downloaded file is unexpectedly large.'));
            }

            return $data;
        }
    }

    /**
     * 3.41 review L4: why a live site refuses an https update source – said exactly, so an administrator with an intranet
     * mirror or a source on another port knows what to change. Pure apart from the name lookup of $unresolved = false.
     */
    public static function refusal(string $url, bool $unresolved): string
    {
        $target = Outbound::url($url);
        $host = $target['host'] ?? (string) parse_url($url, PHP_URL_HOST);
        if ($target !== null && $target['port'] !== 443) {
            return t('The update source must use the standard https port 443 – %s uses port %d. A custom update source must be an https address on a public server.', $host, $target['port']);
        }
        if ($unresolved) {
            return t('The name of the update source does not resolve (%s).', $host);
        }

        return t('The update source %s leads to an address in a private or internal network. A custom update source must be an https address on a public server.', $host);
    }

    /**
     * One request with curl, pinned to $target's checked address when there is one (a test copy's local source has none).
     *
     * @param array{url: string, host: string, port: int, scheme: string, ip: string}|null $target
     * @return array{0: int, 1: string, 2: string|false} status, Location, body (false = no answer)
     */
    private static function curlGet(?array $target, string $url, int $maxBytes, int $timeoutSeconds): array
    {
        $data = '';
        $location = '';
        $ch = curl_init($target['url'] ?? $url);
        if ($target !== null) {
            Outbound::pin($ch, $target['host'], $target['port'], $target['ip']);
        }
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false, // every hop is checked above
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeoutSeconds),
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_USERAGENT => 'Kaleta/' . KALETA_VERSION,
            CURLOPT_HEADERFUNCTION => function ($ch, string $row) use (&$location): int {
                if (stripos($row, 'Location:') === 0) {
                    $location = trim(substr($row, 9));
                }

                return strlen($row);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$data, $maxBytes): int {
                $data .= $chunk;

                return strlen($data) > $maxBytes ? -1 : strlen($chunk); // past the limit: curl stops, the length check refuses it
            },
        ]);
        $ok = curl_exec($ch) !== false || strlen($data) > $maxBytes;

        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $location, $ok ? $data : false];
    }

    /**
     * Without curl: the stream wrapper (no pinning possible – the check above still refuses an internal address).
     *
     * @return array{0: int, 1: string, 2: string|false}
     */
    private static function streamGet(string $url, int $maxBytes, int $timeoutSeconds): array
    {
        $data = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => $timeoutSeconds, 'follow_location' => 0, 'ignore_errors' => true,
            'header' => "User-Agent: Kaleta/" . KALETA_VERSION . "\r\n"]]), 0, $maxBytes + 1);
        $status = 0;
        $location = '';
        foreach (last_response_headers($http_response_header ?? null) as $line) { // @phpstan-ignore nullCoalesce.variable (undefined on PHP 8.3 when the request fails)
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            }
        }

        return [$status, $location, $data];
    }

    /**
     * 3.41 (N119): may the site fetch its update manifest or package from this address? Only https:// – plain http to
     * localhost or 127.0.0.1 only on a test copy (Core\TestSeams), never on a live site. No user name or password in it.
     */
    public static function sourceAllowed(string $url, bool $testCopy): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\s\x00-\x1f\x7f\\\\]/', $url)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return $scheme === 'https' || ($testCopy && $scheme === 'http' && in_array(strtolower($parts['host']), ['localhost', '127.0.0.1'], true));
    }

    /** 3.41 (N119): where a redirect leads – an absolute Location as it is, a path or a relative one against the current address. */
    public static function redirectTarget(string $from, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }
        $p = parse_url($from);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($p['scheme'] ?? 'https') . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = (string) ($p['path'] ?? '/');

        return $origin . substr($path, 0, (int) strrpos($path, '/') + 1) . $location;
    }

    /**
     * 3.41 (N118, pure): Kaleta's rules in the root .htaccess with the owner's own lines kept. Kaleta's lines sit between
     * "# BEGIN Kaleta" and "# END Kaleta sha256:<16 hex>", the hash of the lines between. When both files have exactly one
     * such block and the current block is unchanged (its hash matches), the result is the current file with the new block
     * in its place; otherwise null – an edit inside the block, or a file from before 3.41, is never overwritten.
     */
    public static function mergeHtaccess(string $current, string $new): ?string
    {
        $old = self::htaccessBlock($current);
        $fresh = self::htaccessBlock($new);
        if ($old === null || $fresh === null || !$old['intact'] || !$fresh['intact']) {
            return null;
        }

        return substr($current, 0, $old['start']) . substr($new, $fresh['start'], $fresh['end'] - $fresh['start']) . substr($current, $old['end']);
    }

    /**
     * Where Kaleta's block lies in a .htaccess (byte offsets: start of the BEGIN line, end of the END line with its line
     * break) and whether its lines still match the hash in the END line (line breaks compared as \n). null = not exactly one block.
     *
     * @return array{start: int, end: int, intact: bool}|null
     */
    public static function htaccessBlock(string $text): ?array
    {
        if (preg_match_all('/^# BEGIN Kaleta\r?$/m', $text, $begins, PREG_OFFSET_CAPTURE) !== 1
            || preg_match_all('/^# END Kaleta sha256:([a-f0-9]{16})\r?(?:\n|$)/m', $text, $ends, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $start = (int) $begins[0][0][1];
        $endLine = (int) $ends[0][0][1];
        $bodyStart = $start + strlen($begins[0][0][0]) + 1;
        if ($endLine < $bodyStart) {
            return null;
        }
        $body = str_replace("\r\n", "\n", substr($text, $bodyStart, $endLine - $bodyStart));

        return ['start' => $start, 'end' => $endLine + strlen($ends[0][0][0]), 'intact' => hash_equals((string) $ends[1][0][0], substr(hash('sha256', $body), 0, 16))];
    }

    /**
     * 3.41 (N118, pure): the rule lines of Kaleta's newer .htaccess that the current file lacks – what System status asks the
     * administrator to carry over while .htaccess.kaleta-nova waits. Comments and empty lines are left out.
     *
     * @return list<string>
     */
    public static function missingHtaccessLines(string $current, string $new): array
    {
        $have = array_flip(array_map('trim', preg_split('/\R/', $current) ?: []));
        $missing = [];
        foreach (preg_split('/\R/', $new) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && !str_starts_with($line, '#') && !isset($have[$line]) && !in_array($line, $missing, true)) {
                $missing[] = $line;
            }
        }

        return $missing;
    }

    /**
     * Extracts the package into a working folder and returns the list of files to overwrite (without protected paths).
     *
     * @return list<string>
     */
    private function extract(string $zipFile, string $destination): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new \RuntimeException(t('The package cannot be opened.'));
        }
        $fileNames = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $fileNames[] = (string) $zip->getNameIndex($i);
        }
        // the package may have everything in one top-level folder (as GitHub does) - it is stripped off
        $first = array_unique(array_map(fn (string $j): string => explode('/', $j, 2)[0], $fileNames));
        $prefix = count($first) === 1 && !in_array('index.php', $fileNames, true) ? $first[0] . '/' : '';

        $files = [];
        foreach ($fileNames as $i => $displayName) {
            $relativePath = substr($displayName, strlen($prefix));
            if ($relativePath === '' || str_ends_with($relativePath, '/')) {
                continue;
            }
            if (str_contains($relativePath, '..') || str_starts_with($relativePath, '/') || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')) {
                throw new \RuntimeException(t('The package contains an unsafe path.'));
            }
            foreach (self::PROTECTED_PATHS as $protectedPath) {
                if ($relativePath === $protectedPath || (str_ends_with($protectedPath, '/') && str_starts_with($relativePath, $protectedPath))) {
                    continue 2;
                }
            }
            $target = $destination . '/' . $relativePath;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0775, true);
            }
            file_put_contents($target, $zip->getFromIndex($i));
            $files[] = $relativePath;
        }
        $zip->close();
        if (!in_array('system/bootstrap.php', $files, true) || !in_array('index.php', $files, true)) {
            throw new \RuntimeException(t('The package does not contain Kaleta.'));
        }

        return $files;
    }

    /**
     * One-time cleanup after moving to a new version: deletes the legacy copies the package carried, but only when they are
     * exactly as released. A file the administrator edited is left alone. (4.0, PKG: the list of files 3.39 removed and the
     * 1.x class-aliases.php went – every site 4.0 installs over is a 3.61 that cleaned them up long ago.)
     *
     * @return int number of deleted files
     */
    public static function cleanUpRemoved(string $root): int
    {
        $deleted = 0;
        // files of the previous release that the package carries only for the update to run: the old code that installs it
        // still loads its classes in the same request (renamed classes would otherwise be missing) – the new version then deletes them
        $legacy = json_decode((string) @file_get_contents($root . '/system/soubory.json'), true)['legacy'] ?? [];
        foreach (is_array($legacy) ? $legacy : [] as $relativePath => $hash) {
            $file = $root . '/' . $relativePath;
            if (str_starts_with((string) $relativePath, 'system/src/') && !str_contains((string) $relativePath, '..') && is_file($file)
                && hash_equals((string) $hash, (string) hash_file('sha256', $file)) && @unlink($file)) {
                $deleted++;
                for ($folder = dirname($file); $folder !== $root . '/system/src' && @rmdir($folder); $folder = dirname($folder));
            }
        }

        return $deleted;
    }

    /** @return array<string, string> hashes of the files of the currently installed release (system/soubory.json) */
    private function releaseHashes(): array
    {
        $data = json_decode((string) @file_get_contents($this->root . '/system/soubory.json'), true);

        return is_array($data['soubory'] ?? null) ? array_map('strval', $data['soubory']) : [];
    }

    /**
     * @param string|null $originals the originals of a cut-off update (4.0.4): the list of the last complete version is there when it was already overwritten
     * @return list<string> core files per the list of the currently installed release (system/soubory.json); empty without the list
     */
    private function releaseFiles(?string $originals = null): array
    {
        $list = '/system/soubory.json';
        $data = json_decode((string) @file_get_contents(($originals !== null && is_file($originals . $list) ? $originals : $this->root) . $list), true);

        return is_array($data['soubory'] ?? null) ? array_map('strval', array_keys($data['soubory'])) : [];
    }

    /** Is it a path within the site that an update may write or delete – never the site's own files (PROTECTED_PATHS)? */
    public static function corePath(string $relativePath): bool
    {
        if ($relativePath === '' || str_contains($relativePath, '..') || str_starts_with($relativePath, '/') || str_contains($relativePath, '\\') || str_contains($relativePath, "\0")) {
            return false;
        }
        foreach (self::PROTECTED_PATHS as $protectedPath) {
            if ($relativePath === $protectedPath || (str_ends_with($protectedPath, '/') && str_starts_with($relativePath, $protectedPath))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deletes files that belonged to the old release and are no longer in the new one (renamed and removed parts of the system).
     * Deletes only what the old release itself brought - it does not touch custom files, templates, media or protected paths.
     *
     * @param list<string> $previous
     * @param list<string> $newItems
     * @return int number of deleted files
     */
    public static function cleanUpObsolete(string $root, array $previous, array $newItems): int
    {
        $deleted = 0;
        foreach (array_diff($previous, $newItems) as $relativePath) {
            if (!self::corePath($relativePath)) {
                continue;
            }
            $file = $root . '/' . $relativePath;
            if (is_file($file) && @unlink($file)) {
                $deleted++;
                @rmdir(dirname($file)); // the folder disappears only if it was left empty
            }
        }

        return $deleted;
    }

    public static function deleteFolder(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($folder);
    }
}
