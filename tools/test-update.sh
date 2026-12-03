#!/usr/bin/env bash
# Kaleta – update test: installs an older release (FROM, default the latest tag) and updates it through the admin
# to a package built from the working tree, signed with a throwaway key. Checks that the update applies, migrates the
# database, removes files the new version no longer has (renamed classes must not linger) and that the site and the
# admin still work. Same env as tools/test.sh: DB_HOST DB_PORT DB_NAME DB_USER DB_PASS PORT.
# PACKAGE=dist/kaleta-X.Y.Z.zip tests a real release package instead (tools/release.php; the manifest next to it), signed
# with the publisher's key the old release already trusts – run it before uploading a release.
# MAINTENANCE=1 updates a site that is in maintenance mode (3.31.2, N102).
# FAIL_MIGRATION=1 (3.59, NEW-3): the package carries one more migration that fails on purpose. The update must roll back: the
# site stays on FROM with its files and its database as they were, and the admin says "Nothing has changed on the site." (the
# test site's admin is Czech: "Na webu se nic nezměnilo."). The database is compared whole when FROM has the working tree's
# database version (the default FROM, the release before HEAD); from an older FROM the real migrations run first – additive,
# as always. Not with PACKAGE, not from a FROM before 2.8 (its Updater records no update.failed).
# MANIFEST=dist/aktualizace-stable.json takes the stable manifest instead (a patch of the stable line, docs/RELEASING.md).
# 3.9: the manifest's signatures v1 and v2 are checked first. v2 also covers the package address the test points to its
# own channel, so for an old release that checks v2 (3.9+) v2 is signed again with a throwaway key it trusts; v1 stays
# the publisher's. TRUST_KEY=<public key, base64> makes the old site trust the key of a dry run of tools/release.php.
# The database DB_NAME is DROPPED and created again.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DB_HOST="${DB_HOST:-127.0.0.1}"; DB_PORT="${DB_PORT:-3306}"; DB_NAME="${DB_NAME:-kaleta_test_upd}"; DB_USER="${DB_USER:-root}"; DB_PASS="${DB_PASS:-}"; PORT="${PORT:-8097}"
FROM="${FROM:-$(git -C "$ROOT" describe --tags --abbrev=0 HEAD^)}" # the release before HEAD (also when HEAD is a release tag)
WORK="$(mktemp -d)"; JAR="$WORK/cookies.txt"; B="http://127.0.0.1:$PORT"; CHANNEL_PORT=$((PORT + 1)); ERRORS=0
cleanup() { [ -z "${SERVER_PID:-}" ] || pkill -P "$SERVER_PID" 2>/dev/null || true; for pid in "${SERVER_PID:-}" "${CHANNEL_PID:-}"; do [ -z "$pid" ] || kill "$pid" 2>/dev/null || true; done
  # the server runs with several workers (the update checks itself over HTTP): its worker processes go too – by their
  # command line (3.14.1: lsof is in /usr/sbin, which a minimal PATH leaves out, so the workers outlived every run)
  pkill -f "php -S 127.0.0.1:$PORT " 2>/dev/null || true
  { /usr/sbin/lsof -nP -iTCP:"$PORT" -sTCP:LISTEN -t 2>/dev/null || true; } | xargs kill 2>/dev/null || true; rm -rf "$WORK"; }
trap cleanup EXIT

MYSQL=(mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" --init-command="SET time_zone = '+00:00'"); [ -n "$DB_PASS" ] && MYSQL+=(-p"$DB_PASS")
expect() { [ "$2" = "$3" ] && echo "  ok     $1" || { echo "  CHYBA  $1: got „$2“, expected „$3“"; ERRORS=$((ERRORS+1)); }; }
csrf() { grep -o 'name="_csrf" value="[a-f0-9]*"' "$WORK/response" | head -1 | sed 's/.*value="//;s/"//'; }
check() { # over <label> <expected code> <path>
  local code; code=$(curl -s -b "$JAR" -c "$JAR" -A "Mozilla/5.0 test" -o "$WORK/response" -w '%{http_code}' "$B$2")
  if [ "$code" != 200 ] || grep -qE 'Fatal error|Warning:|Deprecated:|Notice:' "$WORK/response"; then echo "  CHYBA  $1 ($2): code $code"; ERRORS=$((ERRORS+1)); else echo "  ok     $1"; fi
}

echo "== install $FROM"
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
mkdir "$WORK/web" "$WORK/kanal" && git -C "$ROOT" archive "$FROM" | tar -xf - -C "$WORK/web"
mkdir -p "$WORK/web/media" "$WORK/web/storage/log" "$WORK/web/storage/cache"
git -C "$ROOT" ls-tree -r --name-only "$FROM" > "$WORK/stare-soubory.txt"
(cd "$WORK/web" && PHP_CLI_SERVER_WORKERS=4 exec php -S "127.0.0.1:$PORT" -t "$WORK/web" "$WORK/web/system/dev-router.php" > "$WORK/server.log" 2>&1) & SERVER_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$B/install.php" && break; sleep 0.3; done
PASSWORD="Test-$(date +%s)-heslo"
curl -s -o "$WORK/response" -X POST "$B/install.php" --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$DB_NAME" -d "db_user=$DB_USER" --data-urlencode "db_password=$DB_PASS" -d db_prefix=ka_ \
  --data-urlencode "nazev_webu=Testovací firma" -d web=firemni -d user=admin -d jmeno=Tester -d email= --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD" \
  -d 'rozsireni[]=novinky' -d 'rozsireni[]=poptavky' -d 'rozsireni[]=customers' -d 'rozsireni[]=pipeline' -d 'rozsireni[]=statistika' -d 'rozsireni[]=presmerovani'
grep -q "Hotovo, web běží" "$WORK/response" || { echo "  CHYBA  install of $FROM failed"; sed 's/<[^>]*>//g' "$WORK/response" | grep -v '^\s*$' | head -20; exit 1; }
FROM_VERSION=$(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$WORK/web/system/bootstrap.php")
echo "  ok     $FROM installed ($FROM_VERSION)"
# a test copy (Core\TestSeams): since 3.41 (N119) only a test copy fetches its updates over plain http from 127.0.0.1 –
# the old release ignores the constant, the updated one needs it for the local channel
php -r '$f = $argv[1]; $c = (string) file_get_contents($f); if (!str_contains($c, "KALETA_TEST_SEAMS")) { file_put_contents($f, preg_replace("/^<\?php/", "<?php define(\x27KALETA_TEST_SEAMS\x27, true);", $c, 1)); }' -- "$WORK/web/config.php"
# the old site must never reach the real update channel (kaletacms.com): a security release there would be installed by its
# background maintenance before the test points it at its own channel – an unreachable local address until then
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('aktualizace_url', 'http://127.0.0.1:9/none.json'), ('update_url', 'http://127.0.0.1:9/none.json') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)"
# 1.x: the old admin URLs, old settings keys and the Modal element exist; from 2.0 on the update runs through the current admin
FROM_1X=0; [ "${FROM_VERSION%%.*}" = 1 ] && FROM_1X=1
if [ "${FAIL_MIGRATION:-0}" = 1 ] && { [ -n "${PACKAGE:-}" ] || [ "$FROM_1X" = 1 ]; }; then echo "  CHYBA  FAIL_MIGRATION=1 builds its own package and updates through the current admin (no PACKAGE, no 1.x FROM)"; exit 1; fi
# the check reads the event update.failed (and ka_events), which an Updater before 2.8 does not record
if [ "${FAIL_MIGRATION:-0}" = 1 ] && [[ "$(git -C "$ROOT" show "$FROM:system/src/Core/Updater.php" 2>/dev/null || true)" != *update.failed* ]]; then echo "  CHYBA  FAIL_MIGRATION=1 needs a FROM whose Updater records update.failed (2.8 or later; $FROM does not)"; exit 1; fi
curl -s -c "$JAR" -o "$WORK/response" "$B/admin.php"; TOKEN=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$TOKEN" -d user=admin --data-urlencode "password=$PASSWORD"
check "old version: home page" /
check "old version: admin" /admin.php

echo "== package of the working tree, signed with a throwaway key"
# same file selection as tools/release.php; the old site gets the file list of its release (system/soubory.json) as a real
# install from a release package would have, so the update knows which old files to remove
(cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do [ -e "$s" ] && printf '%s\n' "$s"; done) > "$WORK/nove-soubory.txt"
cat > "$WORK/balicek.php" <<'PHP'
<?php
[, $root, $site, $channel, $port, $newVersion] = $argv;
require $root . '/system/src/Core/Signature.php';
require $root . '/system/src/Core/PhpExtensions.php'; // 3.57: the v3 message reads the extension names through it
require $root . '/system/src/Core/Integrity.php';
$exclude = '#^(tools/|docs/|integrations/|\.github/|\.claude/|CLAUDE\.md$|\.gitignore$|\.gitattributes$|\.gitleaks\.toml$|\.git-blame-ignore-revs$|phpstan\.neon\.dist$|phpstan-views\.neon\.dist$|phpstan-baseline\.neon$|docker/|Dockerfile$|compose\.yaml$|\.dockerignore$)#';
$unhashed = '#^(media|storage)/|^install\.php$#';
$pair = sodium_crypto_sign_keypair();
$sk = sodium_crypto_sign_secretkey($pair);
$pub = base64_encode(sodium_crypto_sign_publickey($pair)) . " test\n";
$fileList = fn (string $version, array $hashes): string => json_encode(['verze' => $version, 'soubory' => $hashes,
    'podpis' => base64_encode(sodium_crypto_sign_detached(Kaleta\Core\Integrity::stringToSign($version, $hashes), $sk))], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

// old site: trusts the throwaway key and knows the files of its release
file_put_contents($site . '/system/aktualizace.pub', $pub);
$hashes = [];
foreach (file($channel . '/../stare-soubory.txt', FILE_IGNORE_NEW_LINES) as $s) {
    if (!preg_match($exclude, $s) && !preg_match($unhashed, $s) && is_file($site . '/' . $s)) {
        $hashes[$s] = hash_file('sha256', $site . '/' . $s);
    }
}
ksort($hashes);
file_put_contents($site . '/system/soubory.json', $fileList('stara', $hashes));

// new package: the throwaway key stays trusted after the update, so the integrity check of the updated site can pass
$zip = new ZipArchive();
$zip->open($channel . '/kaleta.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$hashes = [];
foreach (file($channel . '/../nove-soubory.txt', FILE_IGNORE_NEW_LINES) as $s) {
    if (preg_match($exclude, $s)) {
        continue;
    }
    $content = (string) file_get_contents($root . '/' . $s);
    if ($s === 'system/aktualizace.pub') {
        $content = $pub . $content;
    }
    if ($s === 'system/bootstrap.php') {
        // the package is a new release: its version is what the site shows after the update and what triggers the one-time cleanup
        $content = (string) preg_replace("/const KALETA_VERSION = '[^']*';/", "const KALETA_VERSION = '" . $newVersion . "';", $content);
    }
    $zip->addFromString($s, $content);
    if (!preg_match($unhashed, $s)) {
        $hashes[$s] = hash('sha256', $content);
    }
}
// 3.59 (NEW-3): FAIL_MIGRATION=1 – one more migration, numbered after every real one, fails on purpose: an unknown column (1054
// is not an error the migration runner takes for "already applied"), so the update request rolls the files back
if (getenv('FAIL_MIGRATION') === '1') {
    $zip->addFromString('system/sql/migrace/9999-deliberate-failure.sql', "-- tools/test-update.sh FAIL_MIGRATION=1: this migration fails on purpose\nSELECT kaleta_deliberate_failure FROM ka_nastaveni;\n");
}
// like tools/release.php: classes of the old release that the new one no longer has ride along for the update request
$newFiles = array_flip(file($channel . '/../nove-soubory.txt', FILE_IGNORE_NEW_LINES));
$legacy = [];
foreach (file($channel . '/../stare-soubory.txt', FILE_IGNORE_NEW_LINES) as $s) {
    if ((str_starts_with($s, 'system/src/') || $s === 'system/class-aliases.php') && !isset($newFiles[$s]) && is_file($site . '/' . $s)) {
        $content = (string) file_get_contents($site . '/' . $s);
        $zip->addFromString($s, $content);
        $legacy[$s] = hash('sha256', $content);
    }
}
ksort($hashes);
$zip->addFromString('system/soubory.json', substr($fileList($newVersion, $hashes), 0, -2) . ",\n    \"legacy\": " . json_encode((object) $legacy, JSON_UNESCAPED_SLASHES) . "\n}\n");
$zip->close();
$sha = hash_file('sha256', $channel . '/kaleta.zip');
// signed as tools/release.php signs (3.9): v1 for the old release up to 3.8, v2 over every field for 3.9 and later
file_put_contents($channel . '/aktualizace.json', json_encode(Kaleta\Core\Signature::signManifest(['verze' => $newVersion, 'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/kaleta.zip", 'sha256' => $sha,
    'min_php' => '8.4', 'bezpecnostni' => false, 'zmeny' => ['test'], 'kanal' => 'latest'], $sk)));
// 3.15: Kaleta 4.0.0 on its own manifest next to it – marked security, so a site that took it for a regular release would
// install it by itself. Only 3.15 and later read this file; the old release must get the 3.x package above first.
file_put_contents($channel . '/aktualizace-4.json', json_encode(Kaleta\Core\Signature::signManifest(['verze' => '4.0.0', 'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/kaleta.zip", 'sha256' => $sha,
    'min_php' => '8.4', 'bezpecnostni' => true, 'zmeny' => ['Kaleta 4 test'], 'kanal' => 'latest'], $sk)));
echo '  ok     ' . count($hashes) . " files in the package\n";
PHP
# a class file of the old release that the new one no longer has: the update must delete it
echo '<?php // removed in the new version' > "$WORK/web/system/zrusene.php"; echo system/zrusene.php >> "$WORK/stare-soubory.txt"
if [ -n "${PACKAGE:-}" ]; then
  # the old site knows the files of its release (a real install from its package has this list); keys stay the real ones
  php -r '$h = []; foreach (file($argv[2], FILE_IGNORE_NEW_LINES) as $s) { if (!preg_match("#^(tools/|docs/|\.github/|\.claude/|CLAUDE\.md$|\.git|media/|storage/|install\.php$)#", $s) && is_file($argv[1] . "/" . $s)) { $h[$s] = hash_file("sha256", $argv[1] . "/" . $s); } }
    file_put_contents($argv[1] . "/system/soubory.json", json_encode(["verze" => "stara", "soubory" => $h]));' -- "$WORK/web" "$WORK/stare-soubory.txt"
  cp "$PACKAGE" "$WORK/kanal/kaleta.zip"
  # TRUST_KEY=<public key, base64>: a package signed with a throwaway key (a dry run of tools/release.php) – the old site trusts it too
  [ -z "${TRUST_KEY:-}" ] || printf '\n%s test-release\n' "$TRUST_KEY" >> "$WORK/web/system/aktualizace.pub"
  # does the old release check manifest signature v2 (3.9 and later)?
  FROM_V2=0; git -C "$ROOT" show "$FROM:system/src/Core/Signature.php" 2>/dev/null | grep -q 'function manifestMessage' && FROM_V2=1
  cat > "$WORK/manifest.php" <<'PHP'
<?php
// the real manifest: both signatures must hold for the keys the sites know; then its package address points to the local channel
[, $root, $source, $port, $target, $sitePub, $fromV2, $trustKey] = $argv;
require $root . '/system/src/Core/Signature.php';
require $root . '/system/src/Core/PhpExtensions.php'; // 3.57: the v3 message reads the extension names through it
$keys = tempnam(sys_get_temp_dir(), 'kaleta-pub');
file_put_contents($keys, file_get_contents($root . '/system/aktualizace.pub') . ($trustKey !== '' ? "\n" . $trustKey . " test-release\n" : ''));
$m = json_decode((string) file_get_contents($source), true);
$v1 = Kaleta\Core\Signature::isValid(Kaleta\Core\Signature::packageMessage((string) $m['verze'], (string) $m['sha256'], !empty($m['bezpecnostni'])), (string) $m['podpis'], $keys);
$v2 = isset($m['podpis2']) ? Kaleta\Core\Signature::manifestValid($m, $keys) : null;
// 3.57: signature v3 (podpis3, the PHP extensions) must hold for the publisher's key too, before the address changes
$v3 = isset($m['podpis3']) ? Kaleta\Core\Signature::manifestValidV3($m, $keys) : null;
unlink($keys);
if (!$v1 || $v2 === false) {
    fwrite(STDOUT, '  CHYBA  the manifest ' . $source . ': signature ' . (!$v1 ? 'v1' : 'v2') . " does not hold for system/aktualizace.pub\n");
    exit(1);
}
echo "  ok     the manifest holds signature v1" . ($v2 ? ' and v2' : ' (no v2: a release before 3.9)') . "\n";
if ($v3 === false) {
    fwrite(STDOUT, '  CHYBA  the manifest ' . $source . ": signature v3 does not hold for system/aktualizace.pub\n");
    exit(1);
}
if ($v3) {
    echo "  ok     the manifest holds signature v3\n";
}
$m['url'] = "http://127.0.0.1:$port/kaleta.zip";
if ($fromV2 === '1') {
    // v2 covers the package address, which the test has just changed: an old release that checks v2 gets it signed again
    // with a throwaway key it trusts (the publisher's v2 was checked above; v1 stays the publisher's and is checked by the site)
    $pair = sodium_crypto_sign_keypair();
    file_put_contents($sitePub, "\n" . base64_encode(sodium_crypto_sign_publickey($pair)) . " test-url\n", FILE_APPEND);
    $m['klic'] = Kaleta\Core\Signature::id(sodium_crypto_sign_publickey($pair));
    $m['podpis2'] = base64_encode(sodium_crypto_sign_detached((string) Kaleta\Core\Signature::manifestMessage($m), sodium_crypto_sign_secretkey($pair)));
    echo "  ok     v2 signed again for the local package address (the old release checks v2)\n";
    if ($v3) {
        // v3 covers the address too and uses the same key (klic): a 3.57+ site would refuse the manifest otherwise
        $m['podpis3'] = base64_encode(sodium_crypto_sign_detached((string) Kaleta\Core\Signature::manifestMessageV3($m), sodium_crypto_sign_secretkey($pair)));
        echo "  ok     v3 signed again for the local package address\n";
    }
}
file_put_contents($target, json_encode($m));
PHP
  php "$WORK/manifest.php" "$ROOT" "${MANIFEST:-$(dirname "$PACKAGE")/aktualizace.json}" "$CHANNEL_PORT" "$WORK/kanal/aktualizace.json" "$WORK/web/system/aktualizace.pub" "$FROM_V2" "${TRUST_KEY:-}"
  NEW_VERSION=$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["verze"];' -- "$WORK/kanal/aktualizace.json")
  echo "  ok     release package $PACKAGE ($NEW_VERSION)"
else
  # the package is a newer release of the working tree's line (3.15: a regular update never moves to another major)
  TREE_VERSION=$(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$ROOT/system/bootstrap.php")
  NEW_VERSION="${TREE_VERSION%.*}.99"
  php "$WORK/balicek.php" "$ROOT" "$WORK/web" "$WORK/kanal" "$CHANNEL_PORT" "$NEW_VERSION"
fi
(cd "$WORK/kanal" && exec php -S "127.0.0.1:$CHANNEL_PORT" > /dev/null 2>&1) & CHANNEL_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$CHANNEL_PORT/aktualizace.json" && break; sleep 0.2; done

# a page with the per-page Modal element of 1.x: 2.0 turns it into a site pop-up (migration 0034)
[ "$FROM_1X" = 1 ] && "${MYSQL[@]}" --default-character-set=utf8mb4 "$DB_NAME" -e "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('okno-test', 'Okno test', '', 1, 0, '{\"v\":1,\"deti\":[{\"id\":\"s1\",\"typ\":\"sekce\",\"deti\":[{\"id\":\"b1\",\"typ\":\"tlacitko\",\"obsah\":{\"text\":\"Open\",\"odkaz\":\"#akce\"}},{\"id\":\"o1\",\"typ\":\"okno\",\"kotva\":\"akce\",\"obsah\":{\"samo\":\"0\",\"znovu\":\"relace\"},\"deti\":[{\"id\":\"n1\",\"typ\":\"nadpis\",\"obsah\":{\"text\":\"Modal content\"}}]}]}]}')" 2>/dev/null && MODAL_PLANTED=1 || MODAL_PLANTED=0

# 3.2: a site that takes bookings (a booking service, 3.0 and later) – after the update Bookings must still be there (0073)
# only an update from before 3.2 runs 0073, which switches Bookings on for a site that has a booking service
FROM_DB=$(git -C "$ROOT" show "$FROM:system/bootstrap.php" | sed -n "s/.*KALETA_DB_VERSION = \([0-9]*\).*/\1/p")
BOOKINGS_PLANTED=0
[ "${FROM_DB:-0}" -lt 73 ] && "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_booking_services (name) VALUES ('Update test')" 2>/dev/null && BOOKINGS_PLANTED=1

# 3.34 second review N5: a site with a jobs collection and a job enquiry – the update request of the old release only writes
# the state of migration 0120 (event applications.move_deferred); the first request of the new version moves the enquiry
# – only from a release without migration 0120 (before 3.34); from 3.34 on the old release moves applications itself
JOBS_PLANTED=0
if [ "${FROM_DB:-0}" -lt 120 ] && [ -n "$("${MYSQL[@]}" "$DB_NAME" -N -e "SHOW COLUMNS FROM ka_kolekce LIKE 'preset'" 2>/dev/null)" ]; then
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_kolekce (idk, nazev, seo_link, pole, preset) VALUES (9399, 'Jobs', 'jobs-upd', '[]', 'jobs');
    INSERT INTO ka_poptavky (idp, datum, formular, zdroj, stranka, tema, email, data, stav) VALUES (93990, '$(php -r 'echo date("Y-m-d H:i:s", strtotime("-1 day"));')', 'Job application', 'kolekce:9399', '/jobs-upd/x', '', 'upd-job@example.com', '[]', 0)" && JOBS_PLANTED=1
fi

# 3.49 B (one absence): a booking person linked to an account with an absence – the old release still offers the absence day,
# after the update it closes (nothing is migrated: the new code reads the absence). Only from a release with absences (3.42+).
ABSENCE_PLANTED=0
if [ "${FROM_DB:-0}" -ge 132 ]; then
  ABS_DAY=$(php -r 'echo date("Y-m-d", strtotime("+4 days"));'); ABS_BEFORE=$(php -r 'echo date("Y-m-d", strtotime("+3 days"));')
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active) VALUES ('Absence upd', 60, 0, 1);
    INSERT INTO ka_booking_staff (name, email, active, user_id) SELECT 'Absence person', 'absence-upd@example.com', 1, idu FROM ka_uzivatele WHERE user = 'admin';
    INSERT INTO ka_booking_staff_services (staff_id, service_id) SELECT s.id, v.id FROM ka_booking_staff s, ka_booking_services v WHERE s.name = 'Absence person' AND v.name = 'Absence upd';
    INSERT INTO ka_booking_hours (staff_id, weekday, time_from, time_to) SELECT s.id, d.n, '09:00', '12:00' FROM ka_booking_staff s JOIN (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7) d WHERE s.name = 'Absence person';
    INSERT INTO ka_absences (user_id, starts_on, ends_on, reason, created_at) SELECT idu, '$ABS_DAY', '$ABS_DAY', 'trip', NOW() FROM ka_uzivatele WHERE user = 'admin';
    UPDATE ka_nastaveni SET hodnota = CONCAT(hodnota, ',bookings') WHERE promenna = 'extensions' AND FIND_IN_SET('bookings', hodnota) = 0" && ABSENCE_PLANTED=1
  ABS_SERVICE=$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT id FROM ka_booking_services WHERE name = 'Absence upd'"); ABS_STAFF=$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT id FROM ka_booking_staff WHERE name = 'Absence person'")
  abs_slots() { curl -s "$B/_booking/slots?service=$ABS_SERVICE&staff=$ABS_STAFF&day=$1" | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo implode(",", $d["slots"] ?? []);'; }
  # a FROM that already has 3.49 B (the previous release once 3.49 is tagged) closes the day itself
  if git -C "$ROOT" show "$FROM:system/src/Core/Booking.php" 2>/dev/null | grep -q 'Absences::between'; then ABS_OLD_SLOTS=""; else ABS_OLD_SLOTS="09:00,10:00,11:00"; fi
  expect "3.49 B: before the update the old release offers the absence day of the linked person (3.49+: already closed)" "$(abs_slots "$ABS_DAY")" "$ABS_OLD_SLOTS"
fi

# 3.48 (0135): Customers and the Pipeline became features – a section with data must never disappear by an update. CRM_RUN
# picks what the old site holds, planted through its own forms (Customers → New, Pipeline → New deal) and its roles:
#   1 (default) a contact, a deal, a custom role with both sections, a person with Quotes – both on, Quotes stay, "Sales"
#   2 a contact only and a role made from a shipped preset – Customers on, the Pipeline off
#   3 nothing – both off
# In every run the roles and the rights are byte-equal before and after, the planted rows stay, and every admin section that
# answered and held data before answers after (the general gate).
CRM_RUN="${CRM_RUN:-1}"
sql() { "${MYSQL[@]}" "$DB_NAME" -N -e "$1"; }
# a release without Customers (e.g. FROM=v1.0.0) holds nothing of the CRM: that is run 3, whatever was asked
[ -z "$(sql "SHOW TABLES LIKE 'ka_contacts'")" ] && CRM_RUN=3
if [ "$CRM_RUN" != 3 ] && [ -n "$(sql "SHOW TABLES LIKE 'ka_contacts'")" ]; then
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=contacts&action=new"; TOKEN=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=contacts&action=save" -d "_csrf=$TOKEN" -d id=0 -d email=crm-upd@example.com -d "name=Update Customer"
  if [ "$CRM_RUN" = 1 ]; then
    curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pipeline&action=new"; TOKEN=$(csrf)
    curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pipeline&action=save" -d "_csrf=$TOKEN" -d id=0 -d "title=Update deal"
    sql "INSERT INTO ka_role (nazev, popis, uroven, moduly) VALUES ('Sales desk', '', 1, 'enquiries,contacts,pipeline');
      INSERT INTO ka_uzivatele (user, password, jmeno, admin) VALUES ('crm-upd', 'x', 'Quote Person', 0); INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'quotes' FROM ka_uzivatele WHERE user = 'crm-upd';
      UPDATE ka_nastaveni SET hodnota = CONCAT(hodnota, ',quotes') WHERE promenna = 'extensions'"
  else
    sql "INSERT INTO ka_role (nazev, popis, uroven, moduly) VALUES ('Klient', '', 1, 'pages,news,enquiries,contacts,pipeline,stats'); UPDATE ka_nastaveni SET hodnota = CONCAT(hodnota, ',quotes') WHERE promenna = 'extensions'"
  fi
fi
CRM_PLANTED=$([ -n "$(sql "SHOW TABLES LIKE 'ka_contacts'")" ] && sql "SELECT CONCAT((SELECT COUNT(*) FROM ka_contacts), '|', (SELECT COUNT(*) FROM ka_deals))" || echo "-")
crm_rights() { sql "SELECT CONCAT(IFNULL((SELECT GROUP_CONCAT(CONCAT(idr, ':', nazev, ':', moduly) ORDER BY idr SEPARATOR ';') FROM ka_role), ''), '#', IFNULL((SELECT GROUP_CONCAT(CONCAT(fk_id_user, ':', ident_modulu) ORDER BY fk_id_user, ident_modulu SEPARATOR ';') FROM ka_uzivatele_prava), ''))"; }
CRM_RIGHTS=$(crm_rights)
# the general gate: every section of the old release that answers and holds data (CRM sections by their rows, the rest always)
crm_holds() { case "$1" in contacts) sql "SELECT (SELECT COUNT(*) FROM ka_contacts) + (SELECT COUNT(*) FROM ka_companies)" 2>/dev/null || echo 0 ;; pipeline) sql "SELECT COUNT(*) FROM ka_deals" 2>/dev/null || echo 0 ;; *) echo 1 ;; esac; }
SHOWN_BEFORE=""
for m in $(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; if (defined("Kaleta\\Admin\\Kernel::MODULES")) { foreach (Kaleta\Admin\Kernel::MODULES as $m) { echo $m::IDENT, "\n"; } }' 2>/dev/null); do
  [ "$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=$m")" = 200 ] && [ "$(crm_holds "$m")" -gt 0 ] && SHOWN_BEFORE="$SHOWN_BEFORE $m"
done
echo "  ok     before the update: CRM run $CRM_RUN planted (contacts|deals: $CRM_PLANTED), $(echo $SHOWN_BEFORE | wc -w | tr -d ' ') sections answer with data"

# 3.59 (NEW-3): what a rolled-back update must leave as it was – every file outside storage/ and media/, the structure and the
# migration state of the database, the content
if [ "${FAIL_MIGRATION:-0}" = 1 ]; then
  site_files() { php -r '$root = $argv[1]; $h = []; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    $p = substr($f->getPathname(), strlen($root) + 1); if (!preg_match("#^(storage|media)/|^config\.php$#", $p)) { $h[$p] = hash_file("sha256", $f->getPathname()); } } ksort($h);
    foreach ($h as $p => $x) { echo $x, "  ", $p, "\n"; }' -- "$WORK/web"; }
  db_shape() { sql "SET SESSION group_concat_max_len = 16777216; SELECT CONCAT(
    SHA2((SELECT GROUP_CONCAT(CONCAT_WS(':', TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, IFNULL(COLUMN_DEFAULT, '~')) ORDER BY TABLE_NAME, ORDINAL_POSITION SEPARATOR '|') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()), 256), ' ',
    SHA2((SELECT GROUP_CONCAT(CONCAT_WS(':', TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME) ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX SEPARATOR '|') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()), 256))"; }
  db_state() { sql "SELECT CONCAT_WS(' | ', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'data_migrations'))"; }
  db_content() { sql "CHECKSUM TABLE ka_stranky, ka_novinky, ka_kategorie, ka_presmerovani, ka_uzivatele" | awk '{ printf "%s ", $2 }'; }
  site_files > "$WORK/files-before.txt"; SHAPE_BEFORE=$(db_shape); STATE_BEFORE=$(db_state); CONTENT_BEFORE=$(db_content)
  EVENTS_BEFORE=$(sql "SELECT COUNT(*) FROM ka_events WHERE type = 'update.failed'")
fi

echo "== update through the admin"
# the channel under the key of the old release (1.4.0 and older: aktualizace_url) and of the current one
[ "$FROM_1X" = 1 ] && OLD_KEY="('aktualizace_url','http://127.0.0.1:$CHANNEL_PORT/aktualizace.json'), " || OLD_KEY=""
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES $OLD_KEY('update_url','http://127.0.0.1:$CHANNEL_PORT/aktualizace.json') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('aktualizace_cache', 'update_cache')"
# 3.31.2 (N102): MAINTENANCE=1 puts the old site into maintenance mode first. The updater of 3.31.1 and older reads the 503 of
# the home page as a broken release and rolled the update back; the new version answers that updater's own check with the
# maintenance page and 200, so this release still installs (visitors keep getting 503)
if [ "${MAINTENANCE:-0}" = 1 ]; then
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('maintenance', '1') ON DUPLICATE KEY UPDATE hodnota = '1'"
  expect "maintenance mode: a visitor gets 503 before the update" "$(curl -s -o /dev/null -w '%{http_code}' "$B/")" "503"
fi
# the old release answers to its own URLs (the admin of a 1.3 site clicks Update there)
if [ "$FROM_1X" = 1 ]; then
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?modul=config&zalozka=zalohy"; TOKEN=$(csrf) # 1.4+ redirects this to its own URL
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?modul=config&akce=aktualizuj" -d "_csrf=$TOKEN"
else
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"; TOKEN=$(csrf)
  # 3.15: a release before 3.15 reads only aktualizace.json – it is offered the release of its line, never Kaleta 4 next to it;
  # 3.15 and later also read aktualizace-4.json and show 4.0.0 on its own (checked after the update below)
  if php -r 'exit(version_compare(ltrim($argv[1], "v"), "3.15.0", "<") ? 0 : 1);' -- "$FROM"; then
    grep -qF "$NEW_VERSION" "$WORK/response" && ! grep -qF '4.0.0' "$WORK/response" && echo "  ok     the old release is offered $NEW_VERSION, not Kaleta 4.0.0" || { echo "  CHYBA  the old release's update offer"; ERRORS=$((ERRORS+1)); }
  else
    grep -qF "$NEW_VERSION" "$WORK/response" && echo "  ok     the old release is offered $NEW_VERSION" || { echo "  CHYBA  the old release's update offer"; ERRORS=$((ERRORS+1)); }
  fi
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" || { echo "  CHYBA  the update request got no answer; server log:"; tail -20 "$WORK/server.log"; exit 1; }
fi
if [ "${FAIL_MIGRATION:-0}" = 1 ]; then
  echo "== 3.59 (NEW-3): a migration that fails rolls the update back"
  grep -qF 'Na webu se nic nezměnilo.' "$WORK/response" && grep -qF 'kaleta_deliberate_failure' "$WORK/response" \
    && echo "  ok     the admin names the failure and says nothing has changed on the site" \
    || { echo "  CHYBA  the message after the failed update:"; sed 's/<[^>]*>//g' "$WORK/response" | grep -i -m3 'aktualiz'; ERRORS=$((ERRORS+1)); }
  expect "the site stays on $FROM_VERSION" "$(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$WORK/web/system/bootstrap.php")" "$FROM_VERSION"
  site_files > "$WORK/files-after.txt"
  if cmp -s "$WORK/files-before.txt" "$WORK/files-after.txt"; then echo "  ok     every file outside storage/ and media/ is byte-equal to before the update ($(wc -l < "$WORK/files-after.txt" | tr -d ' ') files)"
  else echo "  CHYBA  files changed by the rolled-back update:"; diff "$WORK/files-before.txt" "$WORK/files-after.txt" | head -10; ERRORS=$((ERRORS+1)); fi
  TREE_DB=$(sed -n "s/.*KALETA_DB_VERSION = \([0-9]*\).*/\1/p" "$ROOT/system/bootstrap.php")
  if [ "${FROM_DB:-0}" = "$TREE_DB" ]; then
    expect "the database: the same structure, migration state and content as before the update" "$(db_shape)|$(db_state)|$(db_content)" "$SHAPE_BEFORE|$STATE_BEFORE|$CONTENT_BEFORE"
  else
    expect "the database: the content as before the update (the structure is not compared – $FROM has database $FROM_DB, the real migrations up to $TREE_DB ran first)" "$(db_content)" "$CONTENT_BEFORE"
  fi
  expect "one update.failed event, no maintenance lock left" "$(( $(sql "SELECT COUNT(*) FROM ka_events WHERE type = 'update.failed'") - EVENTS_BEFORE ))|$([ -e "$WORK/web/storage/udrzba.lock" ] && echo locked || echo open)" "1|open"
  rm -f "$WORK"/web/storage/cache/stranky/*.html
  check "home page after the rollback" /
  check "admin after the rollback" /admin.php
  if [ -s "$WORK/web/storage/log/chyby.log" ]; then echo "== application error log:"; cat "$WORK/web/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); fi
  if grep -qE 'Fatal|Warning|Deprecated' "$WORK/server.log"; then echo "== server log:"; grep -E 'Fatal|Warning|Deprecated' "$WORK/server.log" | head; ERRORS=$((ERRORS+1)); fi
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`"
  echo; [ "$ERRORS" -eq 0 ] && echo "ROLLBACK OF A FAILED UPDATE FROM $FROM OK" || { echo "ERRORS: $ERRORS"; exit 1; }
  exit 0
fi
if grep -qF "$NEW_VERSION" "$WORK/response"; then echo "  ok     update installed"; else
  echo "  CHYBA  update failed:"; sed 's/<[^>]*>//g' "$WORK/response" | grep -i -m3 'aktualiz'; exit 1; fi
if [ "${MAINTENANCE:-0}" = 1 ]; then
  expect "maintenance mode: the update was not rolled back, a visitor still gets 503, cron and the check answer (403 without their code)" \
    "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT COUNT(*) FROM ka_events WHERE type IN ('update.rolled_back', 'update.failed')")|$(curl -s -o /dev/null -w '%{http_code}' "$B/")|$(curl -s -o /dev/null -w '%{http_code}' "$B/ulohy?token=x")|$(curl -s -o /dev/null -w '%{http_code}' "$B/ulohy?probe=x")" "0|503|403|403"
  "${MYSQL[@]}" "$DB_NAME" -e "UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'maintenance'"
fi
cmp -s "$ROOT/system/src/helpers.php" "$WORK/web/system/src/helpers.php" && grep -qF "KALETA_VERSION = '$NEW_VERSION'" "$WORK/web/system/bootstrap.php" && echo "  ok     new core in place" || { echo "  CHYBA  the core is not the new one"; ERRORS=$((ERRORS+1)); }
LAST_MIGRATION=$(ls "$ROOT"/system/sql/migrace/[0-9]*-*.sql "$ROOT"/system/sql/migrace/[0-9]*-*.php 2>/dev/null | sed 's/.*\/\([0-9]*\)-.*/\1/' | sort -n | tail -1 | sed 's/^0*//')
LEFTOVERS=$(comm -23 <(sort "$WORK/stare-soubory.txt") <(sort "$WORK/nove-soubory.txt") | grep -vE '^(tools/|docs/|\.github/|\.claude/|CLAUDE\.md$|\.gitignore$|\.gitleaks\.toml$|phpstan\.neon\.dist$|phpstan-views\.neon\.dist$|phpstan-baseline\.neon$|docker/|Dockerfile$|compose\.yaml$|\.dockerignore$|install\.php$|media/|storage/|image/ukazka/)' \
  | while read -r s; do [ -e "$WORK/web/$s" ] && echo "$s"; done || true)
[ -z "$LEFTOVERS" ] && echo "  ok     files dropped since $FROM are gone" || { echo "  CHYBA  files of $FROM left behind:"; echo "$LEFTOVERS" | head -10; ERRORS=$((ERRORS+1)); }
INTEGRITY=$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $k = Kaleta\Core\Integrity::check(); echo $k["stav"], " ", $k["info"];')
expect "core files match the package (integrity check)" "${INTEGRITY%% *}" ok
[ "${INTEGRITY%% *}" = ok ] || echo "         $INTEGRITY"

echo "== updated site"
rm -f "$WORK"/web/storage/cache/stranky/*.html
for s in / /o-nas /sluzby /kontakt /novinky /sitemap.xml; do check "page $s" "$s"; done
grep -q "Testovací firma" <(curl -s "$B/") && echo "  ok     content kept" || { echo "  CHYBA  home page lost its content"; ERRORS=$((ERRORS+1)); }
# 3.2 (0073): features follow what the site uses – Bookings stay (it has a booking service), Whistleblowing is not switched on
if [ "$BOOKINGS_PLANTED" = 1 ]; then
  check "admin after the update (runs any migration still pending)" /admin.php
  grep -q 'module=bookings' "$WORK/response" && ! grep -q 'module=whistleblowing' "$WORK/response" && echo "  ok     a site that takes bookings still shows Bookings; Whistleblowing, never used, is hidden" || { echo "  CHYBA  the menu after the update: Bookings or Whistleblowing"; ERRORS=$((ERRORS+1)); }
  expect "the features after the update: Bookings on, Whistleblowing off" "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT CONCAT(FIND_IN_SET('bookings', hodnota) > 0, '|', FIND_IN_SET('whistleblowing', hodnota) > 0) FROM ka_nastaveni WHERE promenna = 'extensions'")" "1|0"
  expect "the hidden module answers 403, the shown one 200" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=whistleblowing")|$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=bookings")" "403|200"
fi
# 3.49 B (one absence): after the update the absence closes the linked person's times; the day before stays (the changelog says so)
if [ "$ABSENCE_PLANTED" = 1 ]; then
  expect "3.49 B: after the update the absence closes the linked person's times; the day before is unchanged" "$(abs_slots "$ABS_DAY")|$(abs_slots "$ABS_BEFORE")" "|09:00,10:00,11:00"
fi
# 3.48 (0135): no section with data disappeared; the CRM features follow what the site held; rights and roles untouched
# 3.61 SCOPE-5: Requests, Schedules and Notebook belong to the Claude extension – with Claude off they are hidden on purpose
CLAUDE_ON=$(sql "SELECT FIND_IN_SET('claude', hodnota) > 0 FROM ka_nastaveni WHERE promenna = 'extensions'")
SHOWN_LOST=""; for m in $SHOWN_BEFORE; do case "$m" in requests|schedules|notebook) [ "$CLAUDE_ON" = 1 ] || continue ;; esac; [ "$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=$m")" = 200 ] || SHOWN_LOST="$SHOWN_LOST $m"; done
expect "3.48 (0135): every section that answered with data before the update answers after it" "${SHOWN_LOST:- none}" " none"
expect "3.48 (0135): the roles and the rights are byte-equal, the planted rows stay" "$(crm_rights)|$([ "$CRM_PLANTED" = - ] && echo - || sql "SELECT CONCAT((SELECT COUNT(*) FROM ka_contacts), '|', (SELECT COUNT(*) FROM ka_deals))")" "$CRM_RIGHTS|$CRM_PLANTED"
crm_on() { sql "SELECT CONCAT(FIND_IN_SET('customers', hodnota) > 0, '|', FIND_IN_SET('pipeline', hodnota) > 0) FROM ka_nastaveni WHERE promenna = 'extensions'"; }
crm_code() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?module=$1"; }
case "$CRM_RUN" in
  1) expect "3.48 (0135) run 1: a contact, a deal and a custom role – both on; Customers, the Pipeline and Quotes answer; the menu shows Sales (Prodej)" \
       "$(crm_on)|$(crm_code contacts)|$(crm_code quotes)|$(crm_code pipeline)|$(grep -c '</svg>Prodej' "$WORK/response" | sed 's/^[1-9][0-9]*$/1/' || true)" "1|1|200|200|200|1" ;;
  2) expect "3.48 (0135) run 2: a contact and a preset role – Customers on, the Pipeline off and switched off; Quotes are their own item" \
       "$(crm_on)|$(crm_code contacts)|$(crm_code pipeline)|$(grep -c 'je vypnutá' "$WORK/response" | sed 's/^[1-9][0-9]*$/1/' || true)|$(crm_code quotes)|$(grep -c '</svg>Nabídky' "$WORK/response" | sed 's/^[1-9][0-9]*$/1/' || true)" "1|0|200|403|1|200|1" ;;
  3) expect "3.48 (0135) run 3: nothing of the CRM – both off, Customers switched off" \
       "$(crm_on)|$(crm_code contacts)|$(grep -c 'je vypnutá' "$WORK/response" | sed 's/^[1-9][0-9]*$/1/' || true)" "0|0|403|1" ;;
esac
# every admin module of the new version, with all extensions on
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('extensions','novinky,poptavky,customers,pipeline,newsletter,bookings,statistika,presmerovani,asistent,jazyky,whistleblowing,claude,fleet,applications,quotes') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota)"
check "admin dashboard" /admin.php
if [ "$JOBS_PLANTED" = 1 ]; then
  expect "3.34 second review N5: the update request of $FROM only wrote the state of the move, the new version moved the job enquiry" \
    "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT CONCAT((SELECT COUNT(*) FROM ka_events WHERE type = 'applications.move_deferred'), '|', (SELECT COUNT(*) FROM ka_applications WHERE source_enquiry_id = 93990), '|', (SELECT COUNT(*) FROM ka_poptavky WHERE idp = 93990), '|', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'data_migrations_unfinished'))")" "1|1|0|"
fi
# releases before 1.1 migrate on the first admin load after the update, later ones during the update itself
expect "database migrated to $LAST_MIGRATION" "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")" "$LAST_MIGRATION"
# 3.9.2 (N67): an update never overwrites media/, migration 0084 brings the newer media/.htaccess to the site
if [ "$LAST_MIGRATION" -ge 84 ]; then grep -q 'shtml|html?|js)(\\.|\$)' "$WORK/web/media/.htaccess" && echo "  ok     media/.htaccess refuses a script extension inside the name (migration 0084)" || { echo "  CHYBA  media/.htaccess not updated by migration 0084"; ERRORS=$((ERRORS+1)); }; fi
# 3.19: the data migration 0106 ran in the update request of the old release – the same address once in each language on,
# the global slug keys gone, the plain lookup keys of 0105 there, every redirect with its normal form
if [ "$LAST_MIGRATION" -ge 106 ]; then expect "3.19 (0105, 0106): addresses per language on, the global keys gone, the lookup keys there, redirects normalised" \
  "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT CONCAT((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'slugs_per_language'), '|', FIND_IN_SET('0106-addresses-per-language', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'data_migrations')) > 0, '|',
    (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME IN ('uq_stranky_seo', 'uq_clanky_seo', 'uq_topic_seo', 'uq_stitky_seo')), '|',
    (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME IN ('ix_stranky_seo', 'ix_clanky_seo', 'ix_topic_seo', 'ix_stitky_seo')), '|',
    (SELECT COUNT(*) FROM ka_presmerovani WHERE source_norm IS NULL))")" "1|1|0|4|0"; fi
# 3.15 (N72): migration 0098 makes the header rules of media/.htaccess match an upper-case extension too
if [ "$LAST_MIGRATION" -ge 98 ]; then grep -q '<FilesMatch "(?i)\\.svg\$">' "$WORK/web/media/.htaccess" && echo "  ok     media/.htaccess header rules match any case of the extension (migration 0098)" || { echo "  CHYBA  media/.htaccess not updated by migration 0098"; ERRORS=$((ERRORS+1)); }; fi
expect "no settings row left under a key of 1.4.0" "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT COUNT(*) FROM ka_nastaveni WHERE promenna IN ('verze_db', 'nazev_webu', 'aktualizace_url', 'aktualizace_cache', 'uklizeno_verze')")" "0"
if [ "$LAST_MIGRATION" -ge 34 ] && [ "$MODAL_PLANTED" = 1 ]; then
  rm -f "$WORK"/web/storage/cache/stranky/*.html; curl -s -o "$WORK/response" "$B/okno-test"
  # the stored build (the planted one is not a validated 1.x build, so the page itself is checked in test.sh)
  expect "the Modal of the old release became a site pop-up opened by its button" "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT CONCAT(spoustec, '|', aktivni) FROM ka_popupy WHERE adresa = 'akce'")|$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT CONCAT(stavba LIKE '%#popup-akce%', stavba LIKE '%\"typ\":\"okno\"%') FROM ka_stranky WHERE seo_link = 'okno-test'")" "klik|1|10"
fi
for m in $(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; foreach (Kaleta\Admin\Kernel::MODULES as $m) { echo $m::IDENT, "\n"; }'); do check "admin $m" "/admin.php?module=$m"; done
for z in general seo analytics backups; do check "admin settings/$z" "/admin.php?module=settings&tab=$z"; done
grep -q 'name="password"' "$WORK/response" && { echo "  CHYBA  the update logged the admin out"; ERRORS=$((ERRORS+1)); } || echo "  ok     admin session survived"

if [ -z "${PACKAGE:-}" ]; then
  echo "== 3.15: Kaleta 4.0.0 on its own update source"
  # the updated site reads aktualizace-4.json next to its source: shown, but never installed by the background job – not
  # even marked security with automatic updates on (the source again: the update adopted the unreachable one the test
  # wrote under the key of 1.4.0 at the start)
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('tasks_token', 'update-test-token'), ('auto_updates', '1'), ('update_url', 'http://127.0.0.1:$CHANNEL_PORT/aktualizace.json') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota);
    UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache', 'update_attempt'); UPDATE ka_jobs SET last_run = NULL WHERE name = 'updates'"
  curl -s -o "$WORK/tasks.txt" "$B/ulohy?token=update-test-token"
  grep -qF "KALETA_VERSION = '$NEW_VERSION'" "$WORK/web/system/bootstrap.php" && [ "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_attempt'")" = "" ] \
    && echo "  ok     the background job does not install Kaleta 4.0.0 (marked security, automatic updates on)" || { echo "  CHYBA  the background job touched Kaleta 4.0.0"; grep updates "$WORK/tasks.txt"; ERRORS=$((ERRORS+1)); }
  check "Backups and updates after the update" "/admin.php?module=settings&tab=backups"
  grep -q 'id="major-update"' "$WORK/response" && grep -qF 'Kaleta 4.0.0' "$WORK/response" && echo "  ok     the updated site shows Kaleta 4.0.0 on its own, to install by hand" || { echo "  CHYBA  the updated site does not show Kaleta 4.0.0"; "${MYSQL[@]}" "$DB_NAME" -N -e "SELECT promenna, LEFT(hodnota, 300) FROM ka_nastaveni WHERE promenna IN ('update_major_cache', 'update_url', 'update_channel')"; ERRORS=$((ERRORS+1)); }
fi

if [ -s "$WORK/web/storage/log/chyby.log" ]; then echo "== application error log:"; cat "$WORK/web/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); fi
if grep -qE 'Fatal|Warning|Deprecated' "$WORK/server.log"; then echo "== server log:"; grep -E 'Fatal|Warning|Deprecated' "$WORK/server.log" | head; ERRORS=$((ERRORS+1)); fi
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`"
echo; [ "$ERRORS" -eq 0 ] && echo "UPDATE FROM $FROM OK" || { echo "ERRORS: $ERRORS"; exit 1; }
