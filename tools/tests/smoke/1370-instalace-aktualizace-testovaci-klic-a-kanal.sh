echo "== instalace aktualizace (testovací klíč a kanál)"
cat > "$WORK/vydani-test.php" <<'PHP'
<?php
[$site, $port] = [$argv[1], $argv[2]];
// 4.0: the test releases follow the running major N (Updater::majorOf): the line's releases are N.99.x on its own manifest
// (Updater::manifestFile – aktualizace.json for 3.x, aktualizace-4.json for 4.x), the next major (N+1).0.0 on the next one
[$major, $lineFile, $lineStable, $nextFile, $nextStable] = [(int) $argv[3], $argv[4], $argv[5], $argv[6], $argv[7]];
$v = fn (int $patch): string => $major . '.99.' . $patch;
$nextVersion = ($major + 1) . '.0.0';
require $site . '/system/src/Core/Signature.php';
require $site . '/system/src/Core/PhpExtensions.php'; // 3.57: signature v3 reads the extension names
$pair = sodium_crypto_sign_keypair();
$sk = sodium_crypto_sign_secretkey($pair);
file_put_contents($site . '/system/aktualizace.pub', base64_encode(sodium_crypto_sign_publickey($pair)) . " test\n");
// seznam souborů „nainstalované verze“: podle otisku .htaccess aktualizace pozná, že ho správce upravil
file_put_contents($site . '/system/soubory.json', json_encode(['verze' => '1.0.0-dev', 'soubory' => ['.htaccess' => hash_file('sha256', $site . '/.htaccess')]]));
@mkdir(dirname($site) . '/kanal');
$zip = new ZipArchive();
$zip->open(dirname($site) . '/kanal/k.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('image/test-aktualizace.txt', "nova verze\n");
$zip->addFromString('.htaccess', "# htaccess nove verze\n");
// the core of the package says it is N.99.9 – the check after the update (2.8) asks the site which version runs
$bootstrap = (string) preg_replace("/const KALETA_VERSION = '[^']*';/", "const KALETA_VERSION = '" . $v(9) . "';", (string) file_get_contents($site . '/system/bootstrap.php'));
$zip->addFromString('system/bootstrap.php', $bootstrap); // balíček musí nést jádro
$zip->addFromString('index.php', (string) file_get_contents($site . '/index.php'));
$zip->addFromString('system/aktualizace.pub', (string) file_get_contents($site . '/system/aktualizace.pub')); // the same test key: tools/check-channel.php checks the keys of the package
$zip->close();
$sha = hash_file('sha256', dirname($site) . '/kanal/k.zip');
// signed as tools/release.php signs: v1 ("podpis"), v2 over every field ("podpis2", 3.9) and v3 with the PHP extensions ("podpis3", 3.57 –
// tools/check-channel.php requires it from 3.57.0 on)
$m = Kaleta\Core\Signature::signManifest(['verze' => $v(9), 'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/k.zip", 'sha256' => $sha, 'min_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'zmeny' => ['test'],
    'rozsireni' => ['required' => ['pdo_mysql'], 'recommended' => []], 'geocoding' => true], $sk); // 4.0.14: every 4.x release states it (signature v4)
file_put_contents(dirname($site) . '/kanal/ok.json', json_encode($m));
// 3.3.2 (N40): the same release, genuinely signed as a security release (the source changes its answer between check and installation)
file_put_contents(dirname($site) . '/kanal/ok-bezpecnostni.json', json_encode(Kaleta\Core\Signature::signManifest(['bezpecnostni' => true] + $m, $sk)));
// 3.9: the security flag turned on after signing – signature v2 no longer holds, the check refuses the manifest at once
file_put_contents(dirname($site) . '/kanal/prepnuty.json', json_encode(['bezpecnostni' => true] + $m));
// 3.9: signature v2 removed from a 3.9+ manifest (to get around it) – refused too
file_put_contents(dirname($site) . '/kanal/bezv2.json', json_encode(array_diff_key($m, ['podpis2' => 1])));
// 3.9 (N37-4): a package whose own bootstrap needs a newer PHP than its (here signed) manifest says – refused before a file is written
$newPhp = new ZipArchive();
$newPhp->open(dirname($site) . '/kanal/p.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$newPhp->addFromString('image/test-novephp.txt', "nove php\n");
$newPhp->addFromString('system/bootstrap.php', (string) preg_replace("/const KALETA_MIN_PHP = '[^']*';/", "const KALETA_MIN_PHP = '99.0';", $bootstrap));
$newPhp->addFromString('index.php', (string) file_get_contents($site . '/index.php'));
$newPhp->close();
$shaP = hash_file('sha256', dirname($site) . '/kanal/p.zip');
file_put_contents(dirname($site) . '/kanal/balicekphp.json', json_encode(Kaleta\Core\Signature::signManifest(['url' => "http://127.0.0.1:$port/p.zip", 'sha256' => $shaP] + $m, $sk)));
// 2.8: a package that installs fine but breaks the home page – the update must undo itself
$broken = new ZipArchive();
$broken->open(dirname($site) . '/kanal/b.zip', ZipArchive::CREATE);
$broken->addFromString('image/test-rozbita.txt', "rozbita verze\n");
$broken->addFromString('system/bootstrap.php', $bootstrap);
$broken->addFromString('index.php', "<?php\nif (str_starts_with((string) parse_url((string) (\$_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/ulohy')) { require __DIR__ . '/system/bootstrap.php'; \$app = Kaleta\\Core\\App::boot(); (new Kaleta\\Front\\Kernel(\$app))->handle()->send(); exit; }\nhttp_response_code(500);\necho 'broken';\n");
$broken->close();
$shaB = hash_file('sha256', dirname($site) . '/kanal/b.zip');
file_put_contents(dirname($site) . '/kanal/rozbity.json', json_encode(Kaleta\Core\Signature::signManifest(['url' => "http://127.0.0.1:$port/b.zip", 'sha256' => $shaB] + $m, $sk)));
// 3.31.2 (N103): a security release N.99.11 whose package is not on the server yet (the download fails) – the test puts
// it there later, so a later try of the same version succeeds
$retry = new ZipArchive();
$retry->open(dirname($site) . '/kanal/retry-package.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$retry->addFromString('image/test-retry.txt', "retried\n");
$retry->addFromString('system/bootstrap.php', str_replace("const KALETA_VERSION = '" . $v(9) . "';", "const KALETA_VERSION = '" . $v(11) . "';", $bootstrap));
$retry->addFromString('index.php', (string) file_get_contents($site . '/index.php'));
$retry->close();
file_put_contents(dirname($site) . '/kanal/retry-bezpecnostni.json', json_encode(Kaleta\Core\Signature::signManifest(['verze' => $v(11), 'bezpecnostni' => true,
    'url' => "http://127.0.0.1:$port/retry.zip", 'sha256' => hash_file('sha256', dirname($site) . '/kanal/retry-package.zip')] + $m, $sk)));
// a foreign v1 signature (v2 holds): the installation checks v1 as before and refuses
file_put_contents(dirname($site) . '/kanal/zly.json', json_encode(['podpis' => base64_encode(random_bytes(64))] + $m));
// 3.7: a correctly signed release for a PHP newer than the server runs
file_put_contents(dirname($site) . '/kanal/novephp.json', json_encode(Kaleta\Core\Signature::signManifest(['min_php' => '99.0'] + $m, $sk)));
// 3.8 (D3): release channels – folders with aktualizace.json (latest) and aktualizace-stable.json next to it, one key
$signed = fn (string $version, string $channel): array => Kaleta\Core\Signature::signManifest(['verze' => $version, 'kanal' => $channel] + $m, $sk);
$channelsOf = fn (callable $v): array => [
    'kanaly' => [$signed($v(10), 'latest'), $signed($v(9), 'stable')],   // latest N.99.10, stable N.99.9
    'pozadu' => [$signed($v(10), 'latest'), $signed('1.0.0', 'stable')],   // the stable line is behind the site
    'spatne' => [$signed($v(10), 'latest'), $signed($v(10), 'latest')],  // a wrong redirect: the latest manifest at the stable address
    'bez' => [$signed($v(10), 'latest'), null],                            // no stable channel published yet
    // 3.9 (N38-3): a genuine latest release relabelled "stable" at the stable address – the channel is signed, v2 fails
    'podvrh' => [$signed($v(10), 'latest'), ['kanal' => 'stable'] + $signed($v(10), 'latest')],
    // the manifest published today (3.8.0, written before v2 existed): the daily check keeps passing on its v1 signature
    'stary' => [array_diff_key($signed('3.8.0', 'latest'), ['podpis2' => 1]), null],
    // 3.57 (review): a 3.57+ manifest without v3, and one whose extensions changed after signing (v3 fails)
    'bezv3' => [array_diff_key($signed($v(10), 'latest'), ['podpis3' => 1]), null],
    'podvrhv3' => [['rozsireni' => ['required' => [], 'recommended' => []]] + $signed($v(10), 'latest'), null],
    // 3.10 (N39-7): a manifest signed 50 days ago (sites warn at 60, the check two weeks earlier) and one without a signed date
    'zastaraly' => [Kaleta\Core\Signature::signManifest(['verze' => $v(10), 'kanal' => 'latest', 'vydano' => date('Y-m-d', strtotime('-50 days'))] + $m, $sk), null],
    'nedatovany' => [Kaleta\Core\Signature::signManifest(['verze' => $v(10), 'kanal' => 'latest', 'vydano' => ''] + $m, $sk), null],
    'budouci' => [Kaleta\Core\Signature::signManifest(['verze' => $v(10), 'kanal' => 'latest', 'vydano' => '2099-12-31'] + $m, $sk), null],
];
// 3.10 (N39-7): one source answering with a newer, then an older signed manifest (a replay), a v1-only one, and one
// published 70 days ago (System status warns after 60)
$replay = [
    'novy' => $signed($v(10), 'latest'),
    'starsi' => Kaleta\Core\Signature::signManifest(['verze' => $v(9), 'kanal' => 'latest', 'vydano' => date('Y-m-d', strtotime('-7 days'))] + $m, $sk),
    'v1' => array_diff_key($signed($v(8), 'latest'), ['podpis2' => 1]), // 4.0: refused as unsigned
    'stary-datum' => Kaleta\Core\Signature::signManifest(['verze' => $v(10), 'kanal' => 'latest', 'vydano' => date('Y-m-d', strtotime('-70 days'))] + $m, $sk),
];
foreach ($replay as $name => $manifest) {
    file_put_contents(dirname($site) . '/kanal/replay-' . $name . '.json', json_encode($manifest));
}
// 3.10 (N310-1): genuine manifests of both channels to serve at the wrong address; (N310-3) one dated far in the future
$dated = fn (string $version, string $channel, int $daysAgo): array => Kaleta\Core\Signature::signManifest(['verze' => $version, 'kanal' => $channel, 'vydano' => date('Y-m-d', strtotime('-' . $daysAgo . ' days'))] + $m, $sk);
@mkdir(dirname($site) . '/kanal/krizem');
foreach (['latest-10' => $dated($v(10), 'latest', 10), 'latest-0' => $dated($v(10), 'latest', 0), 'stable-20' => $dated($v(9), 'stable', 20), 'stable-5' => $dated($v(11), 'stable', 5),
    'budouci' => Kaleta\Core\Signature::signManifest(['verze' => $v(10), 'kanal' => 'latest', 'vydano' => '2099-12-31'] + $m, $sk)] as $name => $manifest) {
    file_put_contents(dirname($site) . '/kanal/krizem-' . $name . '.json', json_encode($manifest));
}
// the publisher's 3.x line at aktualizace.json (tools/check-channel.php reads it first), then the site's own line (the same
// files on a 3.x site)
foreach ([['aktualizace.json', 'aktualizace-stable.json', fn (int $patch): string => '3.99.' . $patch], [$lineFile, $lineStable, $v]] as [$latestFile, $stableFile, $versions]) {
    foreach ($channelsOf($versions) as $folder => [$latest, $stable]) {
        @mkdir(dirname($site) . '/kanal/' . $folder);
        file_put_contents(dirname($site) . '/kanal/' . $folder . '/' . $latestFile, json_encode($latest));
        if ($stable !== null) {
            file_put_contents(dirname($site) . '/kanal/' . $folder . '/' . $stableFile, json_encode($stable));
        }
    }
}// 3.15: a major version has its own manifest next to the line's – a (N+1).0.0 package (its bootstrap says so)
$next = new ZipArchive();
$next->open(dirname($site) . '/kanal/k4.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$next->addFromString('image/test-aktualizace4.txt', "kaleta 4\n");
$next->addFromString('system/bootstrap.php', (string) preg_replace("/const KALETA_VERSION = '[^']*';/", "const KALETA_VERSION = '" . $nextVersion . "';", (string) file_get_contents($site . '/system/bootstrap.php')));
$next->addFromString('index.php', (string) file_get_contents($site . '/index.php'));
$next->addFromString('system/aktualizace.pub', (string) file_get_contents($site . '/system/aktualizace.pub'));
$next->close();
$m4 = Kaleta\Core\Signature::signManifest(['verze' => $nextVersion, 'kanal' => 'latest', 'url' => "http://127.0.0.1:$port/k4.zip", 'sha256' => hash_file('sha256', dirname($site) . '/kanal/k4.zip'),
    'zmeny' => ['Tables renamed to their English names']] + $m, $sk);
foreach ([
    'velka' => [$signed($v(10), 'latest'), Kaleta\Core\Signature::signManifest(['bezpecnostni' => true] + $m4, $sk)], // the line has a newer release; (N+1).0.0 even marked security
    'velka2' => [$signed($v(9), 'latest'), $m4],                                                                      // the site runs the newest N.x
    'velka3' => [$m4, null],                                                                                          // (N+1).0.0 at the line's address by mistake
    'velka4' => [null, $m4],                                                                                             // N315-3: the line's own source is broken
] as $folder => [$regular, $next]) {
    @mkdir(dirname($site) . '/kanal/' . $folder);
    file_put_contents(dirname($site) . '/kanal/' . $folder . '/' . $lineFile, $regular === null ? '{' : json_encode($regular));
    if ($next !== null) {
        file_put_contents(dirname($site) . '/kanal/' . $folder . '/' . $nextFile, json_encode($next));
    }
}
// tools/check-channel.php reads velka2 from aktualizace.json, the publisher's 3.x line (on a 3.x site the line's own file)
if ($lineFile !== 'aktualizace.json') {
    file_put_contents(dirname($site) . '/kanal/velka2/aktualizace.json', json_encode($signed('3.99.9', 'latest')));
}
// N315-8: a new major's release in the stable file of the 3.x line (read by stable sites 3.8–3.14, which have no major guard)
// and a 3.x release in the stable file of the next major's line – tools/check-channel.php must refuse both
@mkdir(dirname($site) . '/kanal/velka5');
file_put_contents(dirname($site) . '/kanal/velka5/aktualizace.json', json_encode($signed('3.99.9', 'latest')));
file_put_contents(dirname($site) . '/kanal/velka5/aktualizace-stable.json', json_encode(Kaleta\Core\Signature::signManifest(['kanal' => 'stable'] + $m4, $sk)));
file_put_contents(dirname($site) . '/kanal/velka5/' . $nextFile, json_encode($m4));
file_put_contents(dirname($site) . '/kanal/velka5/' . $nextStable, json_encode($signed('3.99.9', 'stable')));
// 4.0 (REL-4): the running major's own manifest is gone (a Latest release without it) while the 3.x line is fine
@mkdir(dirname($site) . '/kanal/bezrady');
file_put_contents(dirname($site) . '/kanal/bezrady/aktualizace.json', json_encode($signed('3.99.9', 'latest')));
// 4.0 (REL-4): the signed 3.x manifest a 4.x release carries (tools/channel/aktualizace.json) in a small release tree of its own,
// the packages of a 4.x and a 3.x release, and the throwaway key for tools/release.php
$tree = dirname($site) . '/release-tree';
mkdir($tree . '/tools/channel', 0777, true);
copy($site . '/tools/release.php', $tree . '/tools/release.php');
copy($site . '/tools/check-channel.php', $tree . '/tools/check-channel.php');
file_put_contents(dirname($site) . '/release-test.key', base64_encode($sk));
$copyOf = fn (array $changes): string => json_encode(Kaleta\Core\Signature::signManifest($changes + ['verze' => '3.99.8', 'kanal' => 'latest', 'url' => 'https://example.invalid/k3.zip'] + $m, $sk), JSON_PRETTY_PRINT) . "\n";
@mkdir(dirname($site) . '/kanal/kopie');
foreach (['good' => $copyOf([]), 'major' => $copyOf(['verze' => $nextVersion]), 'tampered' => str_replace('k3.zip', 'k9.zip', $copyOf([])), 'old' => $copyOf(['vydano' => date('Y-m-d', strtotime('-50 days'))]),
    'stable' => $copyOf(['kanal' => 'stable']), 'patch' => $copyOf(['verze' => '3.99.9', 'vydano' => date('Y-m-d', strtotime('-2 days'))])] as $name => $json) {
    file_put_contents(dirname($site) . '/kanal/kopie/' . $name . '.json', $json);
}
copy(dirname($site) . '/kanal/kopie/good.json', $tree . '/tools/channel/aktualizace.json');
foreach (['k3.zip' => '3.99.9', 'k3-older.zip' => '3.99.8'] as $file => $version) {
    $three = new ZipArchive();
    $three->open(dirname($site) . '/kanal/' . $file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $three->addFromString('system/bootstrap.php', str_replace("const KALETA_VERSION = '" . $v(9) . "';", "const KALETA_VERSION = '$version';", $bootstrap));
    $three->close();
}
PHP
# the channel on its own server: the built-in PHP server handles only one request at a time, it could not download from itself
CHANNEL_PORT=$((PORT + 1))
# 4.0: the running major N and the manifest files of its line and of the next major (Updater::majorOf, Updater::manifestFile);
# the test releases are N.99.8–N.99.11 (UPD_V8…UPD_V11) and (N+1).0.0 (UPD_NEXT_V) – also for 1380 and 1390
read -r UPD_MAJOR UPD_LINE_FILE UPD_LINE_STABLE UPD_NEXT_FILE UPD_NEXT_STABLE <<< "$(php -r 'require $argv[1] . "/system/bootstrap.php"; use Kaleta\Core\Updater;
  $n = Updater::majorOf(KALETA_VERSION); echo implode(" ", [$n, Updater::manifestFile($n), Updater::manifestFile($n, "stable"), Updater::manifestFile($n + 1), Updater::manifestFile($n + 1, "stable")]);' -- "$WORK/web")"
UPD_NEXT=$((UPD_MAJOR + 1)); UPD_NEXT_V="$UPD_NEXT.0.0"
UPD_V8="$UPD_MAJOR.99.8"; UPD_V9="$UPD_MAJOR.99.9"; UPD_V10="$UPD_MAJOR.99.10"; UPD_V11="$UPD_MAJOR.99.11"
php "$WORK/vydani-test.php" "$WORK/web" "$CHANNEL_PORT" "$UPD_MAJOR" "$UPD_LINE_FILE" "$UPD_LINE_STABLE" "$UPD_NEXT_FILE" "$UPD_NEXT_STABLE"
(cd "$WORK/kanal" && exec php -S "127.0.0.1:$CHANNEL_PORT" > /dev/null 2>&1) & CHANNEL_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$CHANNEL_PORT/ok.json" && break; sleep 0.2; done
echo "# vlastni uprava spravce" >> "$WORK/web/.htaccess"
# the background jobs below run with the suite's tasks token (0160 sets it too – a partial run may leave 0160 out)
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('tasks_token', 'testtoken123')" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"; TOKEN=$(csrf)
update_from() { "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/$1') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN"; }
update_from zly.json
[ ! -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     balíček s cizím podpisem se nenainstaluje" || { echo "  CHYBA  nainstalován balíček s neplatným podpisem"; ERRORS=$((ERRORS+1)); }
# 3.7: a site on an older PHP than the release needs is not offered it (it says which PHP it needs) and cannot install it
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/novephp.json') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
contains -F 'PHP 99.0' "$WORK/response" && ! contains -F "value=\"${UPD_V9}\"" "$WORK/response" && echo "  ok     3.7: a release for a newer PHP is not offered, the page names the PHP it needs" || { echo "  CHYBA  3.7: release for a newer PHP offered"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
contains -F '99.0' "$WORK/response" && echo "  ok     3.7: system health names the PHP the new version needs" || { echo "  CHYBA  3.7: health does not say which PHP the update needs"; ERRORS=$((ERRORS+1)); }
update_from novephp.json
[ ! -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     3.7: a release for a newer PHP does not install" || { echo "  CHYBA  3.7: release for a newer PHP installed"; ERRORS=$((ERRORS+1)); }
# 3.9 (N38-3, N37-4): manifest signature v2 – a field changed after signing, or v2 removed from a 3.9+ manifest, is refused
# as soon as the site reads the manifest: nothing is offered, nothing installs
for f in prepnuty bezv2; do
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/$f.json') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'"
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
  contains -F 'Informace o aktualizaci není podepsaná vydavatelem Kalety' "$WORK/response" && ! contains -F "value=\"${UPD_V9}\"" "$WORK/response" && echo "  ok     3.9 manifest v2 ($f): the manifest is refused, nothing is offered" || { echo "  CHYBA  3.9 manifest v2 ($f): offered"; ERRORS=$((ERRORS+1)); }
  update_from "$f.json"
  [ ! -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     3.9 manifest v2 ($f): nothing installs" || { echo "  CHYBA  3.9 manifest v2 ($f): installed"; ERRORS=$((ERRORS+1)); }
done
# 3.9 (N37-4): the package's own KALETA_MIN_PHP decides before a file is written, whatever the manifest says
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/balicekphp.json') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN"
[ ! -f "$WORK/web/image/test-novephp.txt" ] && contains -F 'vyžaduje PHP 99.0' "$WORK/response" && echo "  ok     3.9: a package that needs a newer PHP is refused before a file is written" || { echo "  CHYBA  3.9: package PHP requirement"; ERRORS=$((ERRORS+1)); }
# 2.8: the check after an update asks the site itself – a second server on the same files, since this one is busy installing
PROBE_PORT=$((PORT + 11)); (cd "$WORK/web" && exec php -S "127.0.0.1:$PROBE_PORT" system/dev-router.php > /dev/null 2>&1) & PROBE_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$PROBE_PORT/" && break; sleep 0.2; done
SITE_URL_BEFORE=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_url'")
sq "INSERT INTO ka_nastaveni VALUES ('site_url','http://127.0.0.1:$PROBE_PORT') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)" > /dev/null
update_from rozbity.json
[ ! -f "$WORK/web/image/test-rozbita.txt" ] && ! grep -q "echo 'broken'" "$WORK/web/index.php" && [ "$(sq "SELECT COUNT(*) FROM ka_events WHERE type = 'update.rolled_back'")" = 1 ] \
  && sq "SELECT message FROM ka_events WHERE type = 'update.rolled_back'" | contains '500' && echo "  ok     2.8: an update that breaks the site undoes itself (event update.rolled_back)" || { echo "  CHYBA  rozbitá aktualizace se nevrátila"; sq "SELECT message, data FROM ka_events WHERE type LIKE 'update.%'"; ERRORS=$((ERRORS+1)); }
expect "3.31.2 N103: an administrator's update that was rolled back does not mark the version as done for the background job" "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_attempt'")" ""
sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_attempt'" > /dev/null
# 3.3.2 (N40): the version the administrator saw must be the one the source offers when installing
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/ok.json') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" -d verze=${UPD_V8}
[ ! -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     3.3.2: an update offering another version than the one shown is not installed" || { echo "  CHYBA  installed a version the administrator did not choose"; ERRORS=$((ERRORS+1)); }
# 3.14: … and the screen then shows the version the source offers, so the next click installs it (kaletacms.com kept
# offering 3.12.1 for 12 hours while the source had 3.13.1, and every click failed the same way)
expect "3.14: after a refused update the screen shows the version the source offers now" "$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.manifest.verze')) FROM ka_nastaveni WHERE promenna = 'update_cache'")" "${UPD_V9}"
# the automatic installation decided on a manifest that called N.99.9 a security release; when installing, the source answers
# with the genuine regular release (signed without the flag) – nothing may be installed
cat > "$WORK/kanal/flip.php" <<'PHP'
<?php
$n = (int) @file_get_contents(__DIR__ . '/flip.n');
file_put_contents(__DIR__ . '/flip.n', (string) ($n + 1));
// both answers are genuinely signed (3.9: a flag changed after signing is refused at the check already, see prepnuty.json)
header('Content-Type: application/json');
echo file_get_contents(__DIR__ . ($n === 0 ? '/ok-bezpecnostni.json' : '/ok.json'));
PHP
sq "INSERT INTO ka_nastaveni VALUES ('auto_updates', '1') ON DUPLICATE KEY UPDATE hodnota = '1';
  INSERT INTO ka_nastaveni VALUES ('update_url', 'http://127.0.0.1:$CHANNEL_PORT/flip.php') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota);
  UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_attempt');
  UPDATE ka_jobs SET last_run = NULL WHERE name = 'updates'" > /dev/null
curl -s -o "$WORK/tasks.txt" "$B/ulohy?token=testtoken123"
[ ! -f "$WORK/web/image/test-aktualizace.txt" ] && grep -q "updates: failed ${UPD_V9}" "$WORK/tasks.txt" && echo "  ok     3.3.2: a security flag the signed package does not carry stops the automatic installation" || { echo "  CHYBA  automatic installation on an unverified security flag"; grep updates "$WORK/tasks.txt" || true; ERRORS=$((ERRORS+1)); }
expect "3.31.2 N103: a failed automatic installation says which try it was and waits an hour for the next" "$(grep -o 'updates: [^,]*' "$WORK/tasks.txt" | head -1)|$(s3312_shape)" "updates: failed ${UPD_V9} (try 1 of 3)|${UPD_V9}|1|1h"
# 3.31.2 (pre-release review): the next try is due, but another installation holds the update lock – no pre-update backup,
# and the try is postponed by 10 minutes (the tries so far stay), so the requests in between neither back up nor try again
# the source offers the security release again (flip.php answers it to the first request) and the manifest is looked at anew
s3312_due; echo 0 > "$WORK/kanal/flip.n"; sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'" > /dev/null
(cd "$WORK/web" && exec php -r '$f = fopen("storage/cache/aktualizace.zamek", "c"); flock($f, LOCK_EX); sleep(60);') & S3312_HOLDER=$!
sleep 1
s3312_backups() { find "$WORK/web/storage/zalohy" -name '*predaktualizaci*' 2>/dev/null | wc -l | tr -d ' '; }
S3312_BACKUPS=$(s3312_backups)
S3312_BUSY=$(s3312_updates)
S3312_SHAPE=$(s3312_attempt | php -r '$p = explode("|", trim((string) stream_get_contents(STDIN))); echo $p[0], "|", $p[1] ?? "-", "|", isset($p[2]) ? (int) round(((int) $p[2] - time()) / 60) . "min" : "-";')
expect "3.31.2 review: a due try that finds another installation running makes no backup and waits 10 minutes, keeping its count; the next request waits too" \
  "$S3312_BUSY|$S3312_SHAPE|$(s3312_backups)|$(s3312_updates | grep -c 'busy\|failed\|installed')|$(s3312_backups)" "updates: busy ${UPD_V9}|${UPD_V9}|1|10min|$S3312_BACKUPS|0|$S3312_BACKUPS"
kill "$S3312_HOLDER" 2>/dev/null || true; wait "$S3312_HOLDER" 2>/dev/null || true
sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_attempt', 'update_cache'); UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'auto_updates'" > /dev/null
# 3.8 (D3): release channels – Latest (default) reads aktualizace.json, Stable the signed aktualizace-stable.json next to it
channel_source() { sq "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/$1') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'" > /dev/null; }
channel_source kanaly/aktualizace.json; backups_page
expect "3.8 channels: an existing site stays on Latest" "$(sq "SELECT COALESCE((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_channel'), 'latest')")|$(contains -F 'name="update_channel" value="latest" checked' "$WORK/response" && echo checked)" "latest|checked"
contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo "  ok     3.8 channels: Latest offers the newest version (${UPD_V10})" || { echo "  CHYBA  3.8 channels: Latest does not offer ${UPD_V10}"; ERRORS=$((ERRORS+1)); }
TOKEN=$(csrf)
# the channel is chosen on the Backups and updates tab; the checkboxes of the tab are sent as they are
backups_save() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=save" -d "_csrf=$TOKEN" -d tab=backups -d "update_channel=$1" \
  $( [ "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'auto_backups'")" = 0 ] || echo "-d auto_backups=1" ) $( [ "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'backup_media'")" = 0 ] || echo "-d backup_media=1" ); }
backups_save beta; backups_page # the refused value is shown back once for correction
expect "3.8 channels: an unknown channel is not saved" "$(sq "SELECT COUNT(*) FROM ka_nastaveni WHERE promenna = 'update_channel' AND hodnota = 'beta'")" "0"
backups_save stable; sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'" > /dev/null; backups_page
expect "3.8 channels: the site switched to Stable" "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_channel'")" "stable"
contains -F "value=\"${UPD_V9}\"" "$WORK/response" && ! contains -F "value=\"${UPD_V10}\"" "$WORK/response" && contains -F 'name="update_channel" value="stable" checked' "$WORK/response" \
  && echo "  ok     3.8 channels: Stable offers the stable manifest (${UPD_V9}), never the newer latest one" || { echo "  CHYBA  3.8 channels: Stable offers the wrong version"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
contains -F 'Kanál aktualizací' "$WORK/response" && contains -F 'Stabilní – jen bezpečnostní opravy' "$WORK/response" && echo "  ok     3.8 channels: System status names the channel" || { echo "  CHYBA  3.8 channels: System status does not name the channel"; ERRORS=$((ERRORS+1)); }
mcp get_health '{}' > "$WORK/response"; GH="$(mcp_value update channel)|$(mcp_value update available)"
mcp site_info '{}' > "$WORK/response"; expect "3.8 channels: MCP get_health and site_info say the channel and the offered version" "$GH|$(mcp_value update_channel)" "stable|${UPD_V9}|stable"
# a site that switched to Stable while it runs a newer version than the stable line: no downgrade, it waits and says so
channel_source pozadu/aktualizace.json; backups_page
contains -F 'novější než stabilní kanál (1.0.0)' "$WORK/response" && ! contains -F 'value="1.0.0"' "$WORK/response" && echo "  ok     3.8 channels: a site ahead of the stable line is offered no downgrade and told why" || { echo "  CHYBA  3.8 channels: ahead of the stable line"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" -d verze=1.0.0
mcp get_health '{}' > "$WORK/response"
expect "3.8 channels: no downgrade is installed; get_health says the site is ahead of the stable line" "$([ -f "$WORK/web/image/test-aktualizace.txt" ] && echo installed || echo kept)|$(mcp_value update ahead_of_stable)" "kept|1.0.0"
# the latest manifest at the stable address (a wrong redirect): nothing is offered nor installed
channel_source spatne/aktualizace.json; backups_page
contains -F 'nenabízí vydání stabilního kanálu' "$WORK/response" && ! contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo "  ok     3.8 channels: a latest manifest at the stable address offers nothing" || { echo "  CHYBA  3.8 channels: wrong manifest on the stable channel"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" -d verze=${UPD_V10}
[ ! -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     3.8 channels: a latest manifest at the stable address does not install" || { echo "  CHYBA  3.8 channels: installed a latest release on the stable channel"; ERRORS=$((ERRORS+1)); }
# 3.9 (N38-3): a genuine latest release relabelled "stable" at the stable address – the channel is signed (v2), so it is refused
channel_source podvrh/aktualizace.json; backups_page
contains -F 'není podepsaná vydavatelem Kalety' "$WORK/response" && ! contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo "  ok     3.9 channels: a latest release relabelled stable is refused (the channel is signed)" || { echo "  CHYBA  3.9 channels: relabelled stable manifest offered"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" -d verze=${UPD_V10}
[ ! -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     3.9 channels: a latest release relabelled stable does not install" || { echo "  CHYBA  3.9 channels: installed a relabelled release on the stable channel"; ERRORS=$((ERRORS+1)); }
# a custom source with another file name has no stable twin: the site follows it as before, whatever the channel
channel_source ok.json; backups_page
contains -F 'nemá proto stabilní protějšek' "$WORK/response" && contains -F "value=\"${UPD_V9}\"" "$WORK/response" && echo "  ok     3.8 channels: a custom source without a stable twin keeps working on Stable" || { echo "  CHYBA  3.8 channels: custom source on Stable"; ERRORS=$((ERRORS+1)); }
# tools/check-channel.php checks both manifests (signature, package, keys, the channel mark) and skips a stable one not yet published
for c in kanaly spatne bez podvrh stary bezv3 podvrhv3; do
  if php "$WORK/web/tools/check-channel.php" "http://127.0.0.1:$CHANNEL_PORT/$c/aktualizace.json" > "$WORK/channel-$c.txt" 2>&1; then echo ok >> "$WORK/channel-$c.txt"; else echo failed >> "$WORK/channel-$c.txt"; fi
done
expect "3.8 check-channel: both manifests pass, a latest one at the stable address fails, a missing stable one is skipped" \
  "$(tail -1 "$WORK/channel-kanaly.txt")|$(contains -F 'aktualizace-stable.json – nabízená verze: 3.99.9' "$WORK/channel-kanaly.txt" && echo stable)|$(tail -1 "$WORK/channel-spatne.txt")|$(contains -F '"kanal": "stable"' "$WORK/channel-spatne.txt" && echo why)|$(tail -1 "$WORK/channel-bez.txt")|$(contains -F '404' "$WORK/channel-bez.txt" && echo skipped)" \
  "ok|stable|failed|why|ok|skipped"
[ "$(tail -1 "$WORK/channel-kanaly.txt")" = ok ] || cat "$WORK/channel-kanaly.txt"
expect "3.57 review check-channel: a 3.57+ manifest without signature v3 fails, one whose extensions changed after signing fails" \
  "$(tail -1 "$WORK/channel-bezv3.txt")|$(contains -F 'podpis3) with the PHP extensions (rozsireni) is missing' "$WORK/channel-bezv3.txt" && echo why)|$(tail -1 "$WORK/channel-podvrhv3.txt")|$(contains -F 'signature v3 (podpis3) does NOT hold' "$WORK/channel-podvrhv3.txt" && echo why)" \
  "failed|why|failed|why"
expect "3.9 check-channel: a relabelled stable manifest fails on signature v2; 4.0: a pre-3.9 manifest without v2 fails too (sites refuse it)" \
  "$(tail -1 "$WORK/channel-podvrh.txt")|$(contains -F 'podpis v2 (podpis2) NEPLATÍ' "$WORK/channel-podvrh.txt" && echo why)|$(tail -1 "$WORK/channel-stary.txt")|$(contains -F 'chybí podpis v2' "$WORK/channel-stary.txt" && echo why)" \
  "failed|why|failed|why"
if php "$WORK/web/tools/check-channel.php" "http://127.0.0.1:$CHANNEL_PORT/velka2/aktualizace.json" > "$WORK/channel-velka2.txt" 2>&1; then echo ok >> "$WORK/channel-velka2.txt"; else echo failed >> "$WORK/channel-velka2.txt"; fi
if php "$WORK/web/tools/check-channel.php" "http://127.0.0.1:$CHANNEL_PORT/velka5/aktualizace.json" > "$WORK/channel-velka5.txt" 2>&1; then echo ok >> "$WORK/channel-velka5.txt"; else echo failed >> "$WORK/channel-velka5.txt"; fi
expect "3.15 check-channel (N315-8): a 3.x line with its own 4.x line passes; a 4.x release in aktualizace-stable.json and a 3.x one in aktualizace-4-stable.json fail" \
  "$(tail -1 "$WORK/channel-velka2.txt")|$(contains -F "$UPD_NEXT_STABLE: the stable channel of Kaleta $UPD_NEXT is not published yet" "$WORK/channel-velka2.txt" && echo skipped)|$(tail -1 "$WORK/channel-velka5.txt")|$(contains -F 'must never be in aktualizace-stable.json' "$WORK/channel-velka5.txt" && echo stable3)|$(contains -F "$UPD_NEXT_STABLE: offers 3.99.9" "$WORK/channel-velka5.txt" && echo stable4)" \
  "ok|skipped|failed|stable3|stable4"
[ "$(tail -1 "$WORK/channel-velka2.txt")" = ok ] || cat "$WORK/channel-velka2.txt"
for c in zastaraly nedatovany budouci; do
  if php "$WORK/web/tools/check-channel.php" "http://127.0.0.1:$CHANNEL_PORT/$c/aktualizace.json" > "$WORK/channel-$c.txt" 2>&1; then echo ok >> "$WORK/channel-$c.txt"; else echo failed >> "$WORK/channel-$c.txt"; fi
done
# (the fresh manifest is dated in the site's zone, its age counted in UTC – -1, 0 or 1 day around midnight, never the shell's date)
expect "3.10 check-channel: a manifest signed 50 days ago fails (re-sign two weeks before sites warn), one without a signed date fails, a fresh one says its date" \
  "$(tail -1 "$WORK/channel-zastaraly.txt")|$(contains -F 'sign the manifest again' "$WORK/channel-zastaraly.txt" && echo why)|$(tail -1 "$WORK/channel-nedatovany.txt")|$(contains -F 'release date (vydano' "$WORK/channel-nedatovany.txt" && echo why)|$(contains -E "published [0-9]{4}-[0-9]{2}-[0-9]{2} \(-?[01] days ago\)" "$WORK/channel-kanaly.txt" && echo dated)" \
  "failed|why|failed|why|dated"
expect "3.10 check-channel (N310-3): a signed date in the future fails" "$(tail -1 "$WORK/channel-budouci.txt")|$(contains -F 'lies in the future' "$WORK/channel-budouci.txt" && echo why)" "failed|why"
# 4.0 (REL-4): the release rule of 4.x – the line's own manifest must be there, the 3.x manifest is the committed copy
if php "$WORK/web/tools/check-channel.php" "http://127.0.0.1:$CHANNEL_PORT/bezrady/aktualizace.json" > "$WORK/channel-bezrady.txt" 2>&1; then echo ok >> "$WORK/channel-bezrady.txt"; else echo failed >> "$WORK/channel-bezrady.txt"; fi
expect "4.0 REL-4 check-channel: a 404 of the running major's manifest fails; the next major and the stable twins may be missing" \
  "$(tail -1 "$WORK/channel-bezrady.txt")|$(contains -F "sites on Kaleta $UPD_MAJOR get no update" "$WORK/channel-bezrady.txt" && echo why)|$(contains -F "$UPD_NEXT_FILE: Kaleta $UPD_NEXT is not published yet" "$WORK/channel-bezrady.txt" && echo next)|$(contains -F "Note: $UPD_LINE_STABLE: the stable channel" "$WORK/channel-bezrady.txt" && echo note)|$(grep -c '^- ' "$WORK/channel-bezrady.txt")" \
  "failed|why|next|note|1"
REL_TREE="$WORK/release-tree"; cp -R "$WORK/web/system" "$REL_TREE/system"
rel_check() { if php "$REL_TREE/tools/check-channel.php" "$@" > "$WORK/release-check.txt" 2>&1; then echo ok; else echo failed; fi; }
expect "4.0 REL-4 check-channel --copy: a fresh signed 3.x manifest passes; a new major, a changed file, an old date, the stable channel and a missing file fail" \
  "$(rel_check --copy)|$(for c in major tampered old stable none; do rel_check "--copy=$WORK/kanal/kopie/$c.json"; done | tr '\n' ' ')" "ok|failed failed failed failed failed "
cp "$WORK/kanal/kopie/good.json" "$WORK/kanal/kopie/aktualizace.json"
REL_LIVE="$(rel_check "http://127.0.0.1:$CHANNEL_PORT/kopie/aktualizace.json" --copy --live)"
cp "$WORK/kanal/kopie/old.json" "$WORK/kanal/kopie/aktualizace.json"
REL_LIVE="$REL_LIVE|$(rel_check "http://127.0.0.1:$CHANNEL_PORT/kopie/aktualizace.json" --copy --live)|$(contains -F 'the copy is newer' "$WORK/release-check.txt" && echo upload)"
expect "4.0 REL-4 check-channel --copy --live: the published file must be the copy, byte for byte; it says which one is newer" "$REL_LIVE" "ok|failed|upload"
# an older 3.x release signed again has a newer date than the patch that replaced it: never the one to publish
cp "$WORK/kanal/kopie/patch.json" "$WORK/kanal/kopie/aktualizace.json"
REL_LIVE="$(rel_check "http://127.0.0.1:$CHANNEL_PORT/kopie/aktualizace.json" "--copy=$WORK/kanal/kopie/good.json" --live)|$(contains -F 'the copy would take 3.99.9 away' "$WORK/release-check.txt" && echo downgrade)|$(contains -F 'gh release upload' "$WORK/release-check.txt" || echo 'no upload')"
cp "$WORK/kanal/kopie/good.json" "$WORK/kanal/kopie/aktualizace.json"
REL_LIVE="$REL_LIVE|$(rel_check "http://127.0.0.1:$CHANNEL_PORT/kopie/aktualizace.json" "--copy=$WORK/kanal/kopie/patch.json" --live)|$(contains -F 'sign 3.99.9 again' "$WORK/release-check.txt" && echo resign)|$(contains -F 'commit the published' "$WORK/release-check.txt" || echo 'no commit')"
expect "4.0 REL-4 check-channel: an older version with a newer date is a downgrade – the copy is not to be uploaded, a published one not to be committed" "$REL_LIVE" "failed|downgrade|no upload|failed|resign|no commit"
# release.php with the throwaway key on ready packages (--offline: never asks the project website)
rel_sign() { KALETA_KLIC="$(cat "$WORK/release-test.key")" php "$REL_TREE/tools/release.php" "$@" --offline > "$WORK/release-sign.txt" 2>&1 || true; }
REL_TAG="v$UPD_V9"; REL_URL="https://example.invalid/releases/download/$REL_TAG/kaleta-$UPD_V9.zip"
cp "$WORK/kanal/kopie/tampered.json" "$REL_TREE/tools/channel/aktualizace.json"; rel_sign "$UPD_V9" "--package=$WORK/kanal/k.zip" "--url=$REL_URL"
REL_REFUSED="$([ -d "$REL_TREE/dist" ] || echo nothing)|$(contains -F 'Nothing was built' "$WORK/release-sign.txt" && echo why)"
cp "$WORK/kanal/kopie/good.json" "$REL_TREE/tools/channel/aktualizace.json"; rel_sign "$UPD_V9" "--package=$WORK/kanal/k.zip" "--url=$REL_URL"
expect "4.0 REL-4 release.php: refuses a damaged 3.x copy before it signs; with a valid one dist/ holds the line's manifest and the copy byte for byte, and it prints the upload of all three" \
  "$REL_REFUSED|$(cmp "$WORK/kanal/kopie/good.json" "$REL_TREE/dist/aktualizace.json" && echo same)|$([ -f "$REL_TREE/dist/$UPD_LINE_FILE" ] && echo line)|$(contains -F "dist/$UPD_LINE_FILE dist/aktualizace.json --clobber" "$WORK/release-sign.txt" && echo upload)" "nothing|why|same|line|upload"
rel_sign "$UPD_MAJOR.99.12-beta.1" --bezpecnostni "--url=$REL_URL"
expect "4.0 REL-4 release.php: a pre-release is never a security release (sites would install it by themselves)" "$(contains -F 'is a pre-release' "$WORK/release-sign.txt" && echo refused)" "refused"
# the assets of a release, through a stand-in for gh that serves a folder
mkdir -p "$WORK/release-bin" "$WORK/release-assets"
cat > "$WORK/release-bin/gh" <<'SH'
#!/usr/bin/env bash
if [ "$2" = view ]; then
  (cd "$REL_ASSETS" && php -r 'echo json_encode(["isDraft" => true, "isPrerelease" => getenv("REL_PRE") === "1", "assets" => array_map(fn ($f) => ["name" => $f], glob("*"))]);')
else cp "$REL_ASSETS"/* "$5"/; fi
SH
chmod +x "$WORK/release-bin/gh"
rel_assets() { PATH="$WORK/release-bin:$PATH" REL_ASSETS="$WORK/release-assets" REL_PRE="${2:-0}" rel_check "--release=$1"; }
cp "$WORK/kanal/k.zip" "$WORK/release-assets/kaleta-$UPD_V9.zip"; cp "$REL_TREE/dist/$UPD_LINE_FILE" "$REL_TREE/dist/aktualizace.json" "$WORK/release-assets/"
REL_RESULT="$(rel_assets "$REL_TAG")"; [ "$REL_RESULT" = ok ] || cat "$WORK/release-check.txt"
REL_RESULT="$REL_RESULT|$(rel_assets "$REL_TAG" 1)"
cp "$WORK/kanal/kopie/old.json" "$WORK/release-assets/aktualizace.json"; REL_RESULT="$REL_RESULT|$(rel_assets "$REL_TAG")|$(contains -F 'is not the committed copy' "$WORK/release-check.txt" && echo copy)"
cp "$REL_TREE/dist/aktualizace.json" "$WORK/release-assets/"; echo x >> "$WORK/release-assets/kaleta-$UPD_V9.zip"; REL_RESULT="$REL_RESULT|$(rel_assets "$REL_TAG")|$(contains -F 'otisk' "$WORK/release-check.txt" && echo hash)"
rm "$WORK/release-assets/$UPD_LINE_FILE"; REL_RESULT="$REL_RESULT|$(rel_assets "$REL_TAG")|$(contains -F "the asset $UPD_LINE_FILE is missing" "$WORK/release-check.txt" && echo missing)"
expect "4.0 REL-4 check-channel --release: the three assets pass; a pre-release, another 3.x manifest, another package and a missing manifest fail" "$REL_RESULT" "ok|failed|failed|copy|failed|hash|failed|missing"
# last: signing a 3.x release here makes its manifest the new copy
rel_sign 3.99.9 "--package=$WORK/kanal/k3.zip" "--url=https://example.invalid/releases/download/v3.99.9/kaleta-3.99.9.zip"
expect "4.0 REL-4 release.php: a 3.x release signed from main becomes the committed copy" \
  "$(cmp "$REL_TREE/dist/aktualizace.json" "$REL_TREE/tools/channel/aktualizace.json" && echo same)|$(contains -F '"verze": "3.99.9"' "$REL_TREE/tools/channel/aktualizace.json" && echo new)|$(rel_check --copy)" "same|new|ok"
# … but never an older one: 3.x sites without 3.99.9 would stop being offered it
cp "$REL_TREE/tools/channel/aktualizace.json" "$WORK/release-copy.json"
rel_sign 3.99.8 "--package=$WORK/kanal/k3-older.zip" "--url=https://example.invalid/releases/download/v3.99.8/kaleta-3.99.8.zip"
REL_OLDER="$(contains -F 'already offers 3.99.9' "$WORK/release-sign.txt" && echo refused)|$(cmp "$WORK/release-copy.json" "$REL_TREE/tools/channel/aktualizace.json" && echo copy)|$(cmp -s "$WORK/release-copy.json" "$REL_TREE/dist/aktualizace.json" && echo dist || echo changed)"
rel_sign 3.99.9 "--package=$WORK/kanal/k3.zip" "--url=https://example.invalid/resigned/kaleta-3.99.9.zip"
expect "4.0 REL-4 release.php: an older 3.x release than the copy is refused and nothing is written; the same version is signed again" \
  "$REL_OLDER|$(contains -F 'example.invalid/resigned' "$REL_TREE/tools/channel/aktualizace.json" && echo again)" "refused|copy|dist|again"
sq "UPDATE ka_nastaveni SET hodnota = 'latest' WHERE promenna = 'update_channel'" > /dev/null
# 3.10 (N39-7): manifest freshness – the source first gives N.99.10, then replays an older, validly signed N.99.9 (and a
# v1-only one – 4.0: refused as unsigned): refused, said so, nothing offered or installed; the newer one is accepted again
replay_serve() { cp "$WORK/kanal/replay-$1.json" "$WORK/kanal/replay.json"; sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'" > /dev/null; }
replay_serve novy; channel_source replay.json; backups_page
! contains -F 'Obnovit historii aktualizací' "$WORK/response" && echo "  ok     3.11 UX310-10: a healthy update state offers no reset of the update history" || { echo "  CHYBA  3.11: the reset button shows in the normal state"; ERRORS=$((ERRORS+1)); }
expect "3.10 freshness: a new signed manifest is offered and remembered for its source" "$(contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo offered)|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.\"http://127.0.0.1:$CHANNEL_PORT/replay.json#latest\".verze')) FROM ka_nastaveni WHERE promenna = 'update_seen'")" "offered|${UPD_V10}"
replay_serve starsi; backups_page
contains -F "starší informací o aktualizaci (verze ${UPD_V9}" "$WORK/response" && ! contains -F "value=\"${UPD_V9}\"" "$WORK/response" && echo "  ok     3.10 freshness: an older signed manifest of the same source is refused as stale and nothing is offered" || { echo "  CHYBA  3.10 freshness: a replayed older manifest was not refused"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
contains -F 'starší informací o aktualizaci' "$WORK/response" && ! contains -F 'zdroj aktualizací neodpovídá' "$WORK/response" && echo "  ok     3.10 freshness: System status names the stale manifest (not an unreachable source)" || { echo "  CHYBA  3.10 freshness: System status"; ERRORS=$((ERRORS+1)); }
replay_serve starsi; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" -d verze=${UPD_V9}
replay_serve v1; backups_page
expect "3.10 freshness: the stale one does not install; 4.0: a v1-only manifest is refused as unsigned; the remembered one stays ${UPD_V10}" \
  "$([ -f "$WORK/web/image/test-aktualizace.txt" ] && echo installed || echo kept)|$(contains -F 'Informace o aktualizaci není podepsaná vydavatelem Kalety' "$WORK/response" && echo refused)|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.\"http://127.0.0.1:$CHANNEL_PORT/replay.json#latest\".verze')) FROM ka_nastaveni WHERE promenna = 'update_seen'")" "kept|refused|${UPD_V10}"
replay_serve novy; backups_page
contains -F "value=\"${UPD_V10}\"" "$WORK/response" && ! contains -F 'starší informací' "$WORK/response" && echo "  ok     3.10 freshness: once the source is current again, the update is offered" || { echo "  CHYBA  3.10 freshness: current source after a stale answer"; ERRORS=$((ERRORS+1)); }
# the newest update information is 70 days old: System status warns (only a warning – it is still offered); 3.11 (UX310-3):
# the Updates row itself says so – never a green "up to date" next to it – and Backups and updates shows the same words,
# with Reset update history under Troubleshooting (UX310-10)
replay_serve stary-datum; channel_source replay-stary-datum.json; backups_page; cp "$WORK/response" "$WORK/backups-stale.html"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
contains -F 'Kaleta nemůže potvrdit, že jde o nejnovější verzi – informace o aktualizaci je 70 dní stará' "$WORK/response" && ! contains -F 'systém je aktuální' "$WORK/response" \
  && contains -F 'Kaleta nemůže potvrdit, že jde o nejnovější verzi – informace o aktualizaci je 70 dní stará' "$WORK/backups-stale.html" && contains -F 'Obnovit historii aktualizací' "$WORK/backups-stale.html" \
  && ! contains -F "$UPD_LINE_STABLE" "$WORK/backups-stale.html" && echo "  ok     3.10 freshness, 3.11 UX310-3: System status and Backups and updates both say the update information is 70 days old, with the reset under Troubleshooting" || { echo "  CHYBA  3.10/3.11 freshness: the warning about old update information"; ERRORS=$((ERRORS+1)); }
# checks failing for days: System status says how long
sq "UPDATE ka_nastaveni SET hodnota = JSON_OBJECT('url', 'http://127.0.0.1:$CHANNEL_PORT/replay-stary-datum.json', 'overeno', UNIX_TIMESTAMP(), 'manifest', NULL, 'chyba', 'test', 'stale', false, 'failing_since', UNIX_TIMESTAMP() - 3 * 86400 - 60) WHERE promenna = 'update_cache'" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
contains -F 'Kontroly selhávají už 3 dní' "$WORK/response" && echo "  ok     3.10: System status says how long the update checks have been failing" || { echo "  CHYBA  3.10: failing checks without their duration"; ERRORS=$((ERRORS+1)); }
# 3.10 (N310-1): the other channel's genuine manifest at the wrong address is refused before it is remembered – it neither
# blocks the right one later nor passes as "up to date"
kriz() { cp "$WORK/kanal/krizem-$1.json" "$WORK/kanal/krizem/$2"; sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'" > /dev/null; }
seen_kriz() { sq "SELECT CONCAT_WS('|', JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.\"http://127.0.0.1:$CHANNEL_PORT/krizem/$1#$2\".verze')), JSON_LENGTH(hodnota)) FROM ka_nastaveni WHERE promenna = 'update_seen'"; }
sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_seen'; UPDATE ka_nastaveni SET hodnota = 'stable' WHERE promenna = 'update_channel'" > /dev/null
kriz stable-20 "$UPD_LINE_STABLE"; channel_source krizem/aktualizace.json; backups_page
B1="$(contains -F "value=\"${UPD_V9}\"" "$WORK/response" && echo offered)"
kriz latest-0 "$UPD_LINE_STABLE"; backups_page
B2="$(contains -F 'nenabízí vydání stabilního kanálu' "$WORK/response" && echo refused)|$(seen_kriz "$UPD_LINE_STABLE" stable)"
kriz stable-5 "$UPD_LINE_STABLE"; backups_page
expect "3.10 channels (N310-1): Stable – the latest manifest served at the stable address is refused and not remembered; a new stable release after it is offered" \
  "$B1|$B2|$(contains -F "value=\"${UPD_V11}\"" "$WORK/response" && ! contains -F 'starší informací' "$WORK/response" && echo offered)" "offered|refused|${UPD_V9}|1|offered"
sq "UPDATE ka_nastaveni SET hodnota = 'latest' WHERE promenna = 'update_channel'" > /dev/null
kriz latest-10 "$UPD_LINE_FILE"; backups_page
A1="$(contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo offered)"
kriz stable-5 "$UPD_LINE_FILE"; backups_page
A2="$(contains -F "odpověděl vydáním stabilního kanálu (verze ${UPD_V11}" "$WORK/response" && ! contains -F 'Máte aktuální verzi' "$WORK/response" && echo refused)|$(seen_kriz "$UPD_LINE_FILE" latest)"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
A2="$A2|$(contains -F 'odpověděl vydáním stabilního kanálu' "$WORK/response" && contains -F 'obnovte historii aktualizací' "$WORK/response" && echo status)"
kriz latest-10 "$UPD_LINE_FILE"; backups_page
expect "3.10 channels (N310-1): Latest – the stable manifest (newer date) at the latest address is an error, not \"up to date\", and not remembered; the latest one is offered again" \
  "$A1|$A2|$(contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo offered)" "offered|refused|${UPD_V10}|2|status|offered"
# 3.10 (N310-3): a manifest dated far in the future is offered but not remembered, and System status says so
channel_source krizem-budouci.json; backups_page
B3="$(contains -F "value=\"${UPD_V10}\"" "$WORK/response" && echo offered)|$(sq "SELECT JSON_CONTAINS_PATH(hodnota, 'one', '\$.\"http://127.0.0.1:$CHANNEL_PORT/krizem-budouci.json#latest\"') FROM ka_nastaveni WHERE promenna = 'update_seen'")"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=status"
expect "3.10 freshness (N310-3): a date in the future is offered, not remembered, and System status names it" "$B3|$(contains -F 'datem v budoucnosti (2099-12-31)' "$WORK/response" && echo warned)" "offered|0|warned"
# the way out: Forget remembered update information (admin, CSRF, change log) – then a source that is right again is accepted
replay_serve novy; channel_source replay.json; backups_page; replay_serve starsi; backups_page
contains -F 'Obnovit historii aktualizací' "$WORK/response" && contains -F 'Kaleta odmítla informaci o aktualizaci' "$WORK/response" && echo "  ok     3.10 (N310-3), 3.11: the stale message, in plain words, comes with the reset button" || { echo "  CHYBA  3.10: no reset button next to the stale message"; ERRORS=$((ERRORS+1)); }
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=forget_updates" -d "_csrf=bad"
FORGOT_BAD="$(sq "SELECT hodnota <> '' FROM ka_nastaveni WHERE promenna = 'update_seen'")"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=forget_updates" -d "_csrf=$TOKEN"; backups_page
expect "3.10 (N310-3): Forget needs the CSRF token, clears what was remembered, is in the change log, and the source is accepted again" \
  "$FORGOT_BAD|$(sq "SELECT JSON_LENGTH(hodnota) FROM ka_nastaveni WHERE promenna = 'update_seen'")|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'settings' AND akce = 'forget update information'")|$(contains -F "value=\"${UPD_V9}\"" "$WORK/response" && echo offered)" "1|1|1|offered"
sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_seen')" > /dev/null
# 3.31.2 (N102): the site is in maintenance mode while it updates – visitors get 503, the check after the update still passes
# (/ulohy answers, the 503 of the home page is not an error) and nothing is rolled back
S3312_BEFORE=$(sq "SELECT COUNT(*) FROM ka_events WHERE type IN ('update.rolled_back', 'update.failed')")
setting maintenance 1
S3312_VISITOR=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PROBE_PORT/")
update_from ok.json
setting maintenance 0
expect "3.31.2 N102: an update of a site in maintenance mode is installed, not rolled back (visitors saw 503 meanwhile)" \
  "$S3312_VISITOR|$([ -f "$WORK/web/image/test-aktualizace.txt" ] && echo installed)|$(( $(sq "SELECT COUNT(*) FROM ka_events WHERE type IN ('update.rolled_back', 'update.failed')") - S3312_BEFORE ))|$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_probe'")" "503|installed|0|"
[ -f "$WORK/web/image/test-aktualizace.txt" ] && echo "  ok     podepsaná aktualizace se nainstaluje" || { echo "  CHYBA  aktualizace se nenainstalovala"; sq "SELECT message, data FROM ka_events WHERE type LIKE 'update.%'"; ERRORS=$((ERRORS+1)); }
grep -q "vlastni uprava spravce" "$WORK/web/.htaccess" && [ -f "$WORK/web/.htaccess.kaleta-nova" ] && echo "  ok     vlastní .htaccess zůstal, nová verze leží vedle" || { echo "  CHYBA  aktualizace přepsala vlastní .htaccess"; ERRORS=$((ERRORS+1)); }
expect "2.10.2: after an update the site knows it runs the newest version (no new check, no error)" "$(sq "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.manifest.verze')), '|', JSON_TYPE(JSON_EXTRACT(hodnota, '\$.chyba'))) FROM ka_nastaveni WHERE promenna = 'update_cache'")" "${UPD_V9}|NULL"
expect "2.8: a working update is checked and recorded (update.applied)" "$(sq "SELECT COUNT(*) FROM ka_events WHERE type = 'update.applied'")" "1"

