<?php

declare(strict_types=1);

/* ---------- 4.0 REL-8, REL-1, REL-7: pre-releases, a fleet with two major versions, a Stable channel without the new major ---------- */

use Kaleta\Core\Updater;
use Kaleta\Fleet\Rollout;

// REL-8: a pre-release of the site's own line reaches only a site that runs one
check('4.0 REL-8: Updater::isPreRelease – a letter or a hyphen after X.Y.Z; a fourth number, an empty or odd text is none', [
    array_map(Updater::isPreRelease(...), ['4.0.0-beta.1', '4.0.0-rc1', '4.1.0.rc2', '4.0.1-1', '4.0.0.1-beta', '4.0.0', '4.10.12', '3.3.2.1', '', 'beta', '4.0-beta'])],
    [[true, true, true, true, true, false, false, false, false, false, false]]);
$u5870Offer = static function (string $version, string $current, bool $next = false, array $more = []): string {
    $c = Updater::choose($more + ['verze' => $version, 'min_php' => '8.3', 'rozsireni' => []], $more['kanal'] ?? 'latest', $current, '8.4.5', $next);

    return $c['nova']['verze'] ?? ($c['vyzaduje_php'] !== null ? 'php' : ($c['ahead_of'] !== null ? 'ahead' : '-'));
};
check('4.0 REL-8: choose() – a final version is not offered a pre-release of its line (nor a security one, nor one for a newer PHP, nor on Stable); it still gets the next final', [
    $u5870Offer('4.0.1-beta.1', '4.0.0'), $u5870Offer('4.1.0-beta.1', '4.0.0'), $u5870Offer('4.0.1-beta.1', '4.0.0', false, ['bezpecnostni' => true]),
    $u5870Offer('4.1.0-beta.1', '4.0.0', false, ['min_php' => '8.5']), $u5870Offer('4.1.0-beta.1', '4.0.0', false, ['kanal' => 'stable']), $u5870Offer('4.0.1', '4.0.0')],
    ['-', '-', '-', '-', '-', '4.0.1']);
check('4.0 REL-8: choose() – a site on a pre-release gets the next one and the final, never an older one; the next major is offered as a pre-release too', [
    $u5870Offer('4.0.0-beta.2', '4.0.0-beta.1'), $u5870Offer('4.0.0-rc.1', '4.0.0-beta.2'), $u5870Offer('4.0.0', '4.0.0-beta.1'), $u5870Offer('4.0.0', '4.0.0-rc.1'), $u5870Offer('4.0.1', '4.0.0-beta.1'),
    $u5870Offer('4.0.0-beta.1', '4.0.0-beta.1'), $u5870Offer('4.0.0-beta.1', '4.0.0-beta.2'), $u5870Offer('4.0.0-beta.2', '4.0.0'),
    $u5870Offer('4.0.0-beta.1', '3.61.0', true), $u5870Offer('5.0.0-beta.1', '4.2.0', true), $u5870Offer('5.0.0-beta.1', '4.2.0')],
    ['4.0.0-beta.2', '4.0.0-rc.1', '4.0.0', '4.0.0', '4.0.1', '-', '-', '-', '4.0.0-beta.1', '5.0.0-beta.1', '-']);
check('4.0 REL-8: a final released on the day of its pre-release is no replay of older update information', [
    Updater::isStale(['verze' => '4.0.0', 'vydano' => '2026-12-06'], ['verze' => '4.0.0-beta.2', 'vydano' => '2026-12-06']),
    Updater::isStale(['verze' => '4.0.0-beta.2', 'vydano' => '2026-12-06'], ['verze' => '4.0.0', 'vydano' => '2026-12-06'])], [false, true]);
check('4.0 REL-8: the offer of the next major says "pre-release" next to the version, a final says nothing more',
    array_map(static fn (string $language): array => Kaleta\Core\Language::runWith($language, static fn (): array => [Updater::versionLabel('5.0.0-beta.1'), Updater::versionLabel('5.0.0')], 'admin-'), ['en', 'cs', 'de']),
    [['5.0.0-beta.1 (pre-release)', '5.0.0'], ['5.0.0-beta.1 (předběžná verze)', '5.0.0'], ['5.0.0-beta.1 (Vorabversion)', '5.0.0']]);

// REL-1: a fleet half on 3.61 and half on 4.x
$u5870Now = 1_800_000_000;
$u5870Row = static fn (int $id, string $version, string $ring = 'normal', array $more = []): array => $more + ['id' => $id, 'version' => $version, 'ring' => $ring, 'manage_updates' => true,
    'update_allowed' => '', 'status' => 'ok', 'up' => true, 'version_since' => $u5870Now - 50 * 3600, 'update_problem' => false, 'last_seen' => $u5870Now - 600];
$u5870Decide = static function (array $site, array $sites, string $latest = '4.0.1', bool $security = false, int $knownHours = 60) use ($u5870Now): string {
    $d = Rollout::decide($site, $sites, $latest, $security, $u5870Now - $knownHours * 3600, $u5870Now, Rollout::DEFAULT_HOURS, null, new DateTimeZone('UTC'));

    return $d['state'] . ':' . $d['version'];
};
$u5870OldPilot = $u5870Row(1, '3.61.0', 'pilot');
check('4.0 REL-1: Rollout::decide – a site on an older major gets no version (not for a security release, not by hand, not as a pilot); a newer major counts as updated, a site that decides itself stays so', [
    $u5870Decide($u5870Row(2, '3.61.0'), []), $u5870Decide($u5870Row(2, '3.61.0'), [], '4.0.1', true), $u5870Decide($u5870Row(2, '3.61.0', 'normal', ['update_allowed' => '4.0.1']), []),
    $u5870Decide($u5870OldPilot, []), $u5870Decide($u5870Row(2, '4.0.0'), [], '3.61.1'), $u5870Decide($u5870Row(2, '3.61.0', 'normal', ['manage_updates' => false]), []), $u5870Decide($u5870Row(2, ''), [])],
    ['major:', 'major:', 'major:', 'major:', 'updated:', 'self:', 'allowed:4.0.1']);
check('4.0 REL-1: only pilots of the release\'s own major hold the others back – a 3.61 pilot does not (the ring delay counts from the release then), a 4.0.0 pilot does until it runs 4.0.1', [
    $u5870Decide($u5870Row(2, '4.0.0'), [$u5870OldPilot]), $u5870Decide($u5870Row(2, '4.0.0'), [$u5870OldPilot], '4.0.1', false, 12),
    $u5870Decide($u5870Row(2, '4.0.0'), [$u5870OldPilot, $u5870Row(3, '4.0.0', 'pilot')]), $u5870Decide($u5870Row(2, '4.0.0'), [$u5870OldPilot, $u5870Row(3, '4.0.1', 'pilot')]),
    $u5870Decide($u5870Row(2, '3.61.0'), [$u5870Row(3, '4.0.0', 'pilot', ['status' => 'error'])], '3.61.1')],
    ['allowed:4.0.1', 'waiting:', 'blocked:', 'allowed:4.0.1', 'allowed:3.61.1']);
check('4.0 REL-8: a console that runs a pre-release rolls it out only to the sites on one; a pilot on a final version does not hold them back', [
    $u5870Decide($u5870Row(2, '4.0.0'), [], '4.1.0-beta.1'), $u5870Decide($u5870Row(2, '4.0.0'), [], '4.1.0-beta.1', true), $u5870Decide($u5870Row(2, '4.0.0-beta.1'), [], '4.0.0-beta.2'),
    $u5870Decide($u5870Row(2, '4.0.0-beta.1'), [$u5870Row(1, '4.0.0', 'pilot')], '4.1.0-beta.1'), $u5870Decide($u5870Row(2, '4.0.0-beta.1'), [$u5870Row(1, '4.0.0', 'pilot')], '4.0.0-beta.2'),
    $u5870Decide($u5870Row(2, '4.0.0-beta.1'), [], '4.0.0')],
    ['updated:', 'updated:', 'allowed:4.0.0-beta.2', 'allowed:4.1.0-beta.1', 'allowed:4.0.0-beta.2', 'allowed:4.0.0']);
$u5870Site = static fn (int $id, string $version, string $ring): array => ['id' => $id, 'name' => 'Site ' . $id, 'url' => 'https://s' . $id . '.example', 'ring' => $ring, 'version' => $version, 'manage_updates' => 1,
    'update_allowed' => '', 'status' => 'ok', 'up' => 1, 'version_since' => null, 'heartbeat' => '{}', 'customer_id' => null, 'update_window' => null];
$u5870Overview = Rollout::overview([$u5870Site(1, '3.61.0', 'pilot'), $u5870Site(2, '3.61.0', 'normal'), $u5870Site(3, '4.0.1', 'normal')], [], '4.0.1', false, $u5870Now - 30 * 86400, $u5870Now, Rollout::DEFAULT_HOURS, new DateTimeZone('UTC'));
check('4.0 REL-1: Rollout::overview counts the state per ring and Today gets no "held back" item for it; every state has a name', [
    array_map(static fn (array $ring): array => array_filter($ring), $u5870Overview['rings']), Rollout::heldItem($u5870Overview, Rollout::DEFAULT_HOURS, $u5870Now), array_keys(Rollout::STATE_LABELS) === Rollout::STATES],
    [['pilot' => ['major' => 1], 'normal' => ['updated' => 1, 'major' => 1], 'careful' => []], null, true]);

// REL-7: the Stable channel of a line answers 404 – a local server that answers four requests and ends by itself
$u5870Server = proc_open([PHP_BINARY, '-n', '-r', '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n";
    for ($i = 0; $i < 5 && ($c = @stream_socket_accept($s, 10)); $i++) { $r = (string) fgets($c); while (trim((string) fgets($c)) !== "") {}
        fwrite($c, "HTTP/1.1 " . (str_contains($r, "/broken/") ? "500 Error" : "404 Not Found") . "\r\nContent-Length: 4\r\nConnection: close\r\n\r\nnone"); fclose($c); }'], [1 => ['pipe', 'w']], $u5870Pipes);
$u5870Base = 'http://' . trim((string) fgets($u5870Pipes[1]));
$u5870Line = Updater::majorOf(KALETA_VERSION);
$u5870Ask = static function (string $folder, string $channel, bool $major = false, string $seen = '') use ($u5870Base): array {
    $updater = new Updater(unit_settings_over_defaults(['update_url' => $u5870Base . $folder . '/aktualizace.json', 'update_channel' => $channel, 'update_seen' => $seen]), major: $major);
    try {
        Kaleta\Core\Language::runWith('en', static fn (): mixed => (new ReflectionMethod(Updater::class, 'manifest'))->invoke($updater), 'admin-');
    } catch (RuntimeException $e) {
        return [$e->getCode() === Updater::NO_STABLE, $e->getMessage()];
    }

    return [];
};
$u5870Unreachable = [false, 'The update source is not reachable (127.0.0.1).'];
check('4.0 REL-7: a site on Stable whose major has no stable manifest yet reads that Latest carries it; Latest, the next major, a server error and a manifest that was there before stay "not reachable"', [
    $u5870Ask('/new', 'stable'), $u5870Ask('/new', 'latest'), $u5870Ask('/new', 'stable', true), $u5870Ask('/broken', 'stable'),
    $u5870Ask('/new', 'stable', false, (string) json_encode([$u5870Base . '/new/' . Updater::manifestFile($u5870Line, 'stable') . '#stable' => ['verze' => $u5870Line . '.0.1', 'vydano' => '2026-12-01', 'at' => 1]]))],
    [[true, 'The Stable channel has no release of Kaleta ' . $u5870Line . ' yet, so nothing is offered, not even security fixes. The Latest channel carries it – switch to Latest to get updates.'],
        $u5870Unreachable, $u5870Unreachable, $u5870Unreachable, $u5870Unreachable]);
fclose($u5870Pipes[1]);
proc_close($u5870Server);
$u5870State = static fn (array $cache): array => array_intersect_key((new Updater(unit_settings_over_defaults(['update_channel' => 'stable',
    'update_cache' => (string) json_encode($cache + ['url' => 'https://kaletacms.com/' . Updater::manifestFile($u5870Line, 'stable'),
        'overeno' => time(), 'manifest' => null, 'chyba' => 'text'])])))->state(), ['no_stable' => 1, 'nova' => 1, 'chyba' => 1]);
// the check mostly runs after a visitor's page, in the site's language – the remembered text is that request's, the shown one the reader's
check('4.0 REL-7: state() keeps that answer from the remembered check and says it in the language of the request that shows it; a check remembered by an older release has no such mark', [
    array_map(static fn (string $language): array => Kaleta\Core\Language::runWith($language, static fn (): array => $u5870State(['no_stable' => true]), 'admin-'), ['en', 'cs', 'de']), $u5870State([])],
    [array_map(static fn (string $text): array => ['nova' => null, 'chyba' => $text, 'no_stable' => true], [
        'The Stable channel has no release of Kaleta ' . $u5870Line . ' yet, so nothing is offered, not even security fixes. The Latest channel carries it – switch to Latest to get updates.',
        'Stabilní kanál zatím nemá žádné vydání Kalety ' . $u5870Line . ', proto se nic nenabízí, ani bezpečnostní opravy. Vydává ji kanál Nejnovější – přepněte na něj, abyste dostávali aktualizace.',
        'Der Kanal „Stabil“ hat noch keine Version von Kaleta ' . $u5870Line . ', daher wird nichts angeboten, auch keine Sicherheitskorrekturen. Sie erscheint im Kanal „Neueste“ – wechseln Sie dorthin, um Updates zu erhalten.']),
        ['nova' => null, 'chyba' => 'text', 'no_stable' => false]]);
