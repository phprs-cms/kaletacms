#!/usr/bin/env bash
# Kaleta – update test: installs an older release (FROM, default the newest release tag below the working tree's version)
# and updates it through the admin to a package built from the working tree, signed with a throwaway key. Checks that the
# update applies, migrates the database, removes files the new version no longer has (renamed classes must not linger) and
# that the site and the admin still work. Same env as tools/test.sh: DB_HOST DB_PORT DB_NAME DB_USER DB_PASS PORT.
# 4.0 (TESTS-7, TESTS-17): when the package is a new major version (FROM v3.61.0, the working tree 4.x), the update is the
# real major path – the old site reads the package on the next major's own manifest (aktualizace-4.json), its background
# job never installs it, the administrator starts it by hand (Settings → Backups and updates → Back up and update), a
# database backup comes first, the database after the first request of the new version equals a fresh install, and what
# MCP clients, connections, e-mails already sent and other Kaleta sites rely on still works (NEW-5, NEW-6): an OAuth
# connection and a personal token made before, the Czech tool aliases byte for byte, tools/mcp-record.php (it may only
# grow), an unsubscribe link frozen in a sent newsletter, the Czech query aliases and system paths, the sitemap, the fleet
# heartbeat's keys, page packages, blueprints and site exports both ways. A major update starts only from the floor of
# the new major (Migration::BASELINE: v3.61.0 for 4.x).
# PACKAGE=dist/kaleta-X.Y.Z.zip tests a real release package instead (tools/release.php; the manifest next to it –
# aktualizace-4.json for a 4.x package over 3.x), signed with the publisher's key the old release already trusts – run it
# before uploading a release.
# MAINTENANCE=1 updates a site that is in maintenance mode (3.31.2, N102).
# FAIL_MIGRATION=1 (3.59, NEW-3): the package carries one more migration that fails on purpose. The update must roll back: the
# site stays on FROM with its files as they were, and the admin says "Nothing has changed on the site." (the test site's
# admin is Czech: "Na webu se nic nezměnilo."). The database is compared whole when FROM has the working tree's database
# version; from an older FROM the real migrations run first, so only the content is compared. Not with PACKAGE.
# REFUSAL=1 (4.0, NEW-2): FROM is an older release of the previous major (v3.15.0, v3.31.1, v3.60.0 – below the floor) while a
# newer one exists (its line's manifest offers the newest 3.x tag). Its updater must refuse the new major (Updater::
# majorBlocker: install the newest 3.x first) and change nothing; then the new files are copied over it by hand (an FTP
# upload) and the new code must stop cleanly – the maintenance page for visitors, one page for the administration, a JSON-RPC
# error for MCP, the database untouched (CORE-13).
# MANIFEST=dist/aktualizace-stable.json takes the stable manifest instead (a patch of the stable line, docs/RELEASING.md).
# 3.9: the manifest's signatures v1 and v2 are checked first. v2 also covers the package address the test points to its
# own channel, so for an old release that checks v2 (3.9+) v2 is signed again with a throwaway key it trusts; v1 stays
# the publisher's. TRUST_KEY=<public key, base64> makes the old site trust the key of a dry run of tools/release.php.
# The database DB_NAME is DROPPED and created again (and DB_NAME_fresh for the comparison with a fresh install).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DB_HOST="${DB_HOST:-127.0.0.1}"; DB_PORT="${DB_PORT:-3306}"; DB_NAME="${DB_NAME:-kaleta_test_upd}"; DB_USER="${DB_USER:-root}"; DB_PASS="${DB_PASS:-}"; PORT="${PORT:-8097}"
TREE_VERSION=$(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$ROOT/system/bootstrap.php")
# the release before the working tree: the newest tag whose version is lower (also when HEAD is a release tag, and in a
# worktree whose release commit does not exist yet)
FROM="${FROM:-$(git -C "$ROOT" tag --list 'v[0-9]*' | php -r '$best = null; foreach (file("php://stdin", FILE_IGNORE_NEW_LINES) as $t) { $v = substr($t, 1);
  if (version_compare($v, $argv[1], "<") && ($best === null || version_compare($v, substr($best, 1), ">"))) { $best = $t; } } echo $best;' -- "$TREE_VERSION")}"
WORK="$(mktemp -d)"; JAR="$WORK/cookies.txt"; B="http://127.0.0.1:$PORT"; CHANNEL_PORT=$((PORT + 1)); ERRORS=0
FRESH="${DB_NAME}_fresh"
cleanup() { [ -z "${SERVER_PID:-}" ] || pkill -P "$SERVER_PID" 2>/dev/null || true; for pid in "${SERVER_PID:-}" "${CHANNEL_PID:-}"; do [ -z "$pid" ] || kill "$pid" 2>/dev/null || true; done
  # the server runs with several workers (the update checks itself over HTTP): its worker processes go too – by their
  # command line (3.14.1: lsof is in /usr/sbin, which a minimal PATH leaves out, so the workers outlived every run)
  pkill -f "php -S 127.0.0.1:$PORT " 2>/dev/null || true
  { /usr/sbin/lsof -nP -iTCP:"$PORT" -sTCP:LISTEN -t 2>/dev/null || true; } | xargs kill 2>/dev/null || true
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$FRESH\`" 2>/dev/null || true; rm -rf "$WORK"; }
MYSQL=(mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" --init-command="SET time_zone = '+00:00'"); [ -n "$DB_PASS" ] && MYSQL+=(-p"$DB_PASS")
trap cleanup EXIT

expect() { [ "$2" = "$3" ] && echo "  ok     $1" || { echo "  CHYBA  $1: got „$2“, expected „$3“"; ERRORS=$((ERRORS+1)); }; }
csrf() { grep -o 'name="_csrf" value="[a-f0-9]*"' "$WORK/response" | head -1 | sed 's/.*value="//;s/"//'; }
check() { # over <label> <expected code> <path>
  local code; code=$(curl -s -b "$JAR" -c "$JAR" -A "Mozilla/5.0 test" -o "$WORK/response" -w '%{http_code}' "$B$2")
  if [ "$code" != 200 ] || grep -qE 'Fatal error|Warning:|Deprecated:|Notice:' "$WORK/response"; then echo "  CHYBA  $1 ($2): code $code"; ERRORS=$((ERRORS+1)); else echo "  ok     $1"; fi
}
sql() { "${MYSQL[@]}" "$DB_NAME" -N -e "$1"; }
site_version() { sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$WORK/web/system/bootstrap.php"; }
manifest_file() { [ "$1" -gt 3 ] && echo "aktualizace-$1.json" || echo aktualizace.json; } # Updater::manifestFile (3.15)
# the shape and the migration state of the database (a rolled-back update, a refused one and a manual upload leave both)
db_shape() { sql "SET SESSION group_concat_max_len = 16777216; SELECT CONCAT(
  SHA2((SELECT GROUP_CONCAT(CONCAT_WS(':', TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, IFNULL(COLUMN_DEFAULT, '~')) ORDER BY TABLE_NAME, ORDINAL_POSITION SEPARATOR '|') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()), 256), ' ',
  SHA2((SELECT GROUP_CONCAT(CONCAT_WS(':', TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME) ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX SEPARATOR '|') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()), 256))"; }
db_state() { sql "SELECT CONCAT_WS(' | ', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'data_migrations'))"; }
mcp_post() { curl -s -X POST "$B/mcp" -H "Authorization: Bearer $1" -H 'Content-Type: application/json' --data-binary "$2"; }
mcp_error() { curl -s -X POST "$B/mcp" -H 'Content-Type: application/json' --data-binary '{"jsonrpc":"2.0","id":7,"method":"tools/list"}' | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r["error"]["code"] ?? "-";'; }
one() { grep -q "$@" && echo 1 || echo 0; } # one <grep arguments…>: 1 when found, else 0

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
FROM_VERSION=$(site_version); FROM_MAJOR="${FROM_VERSION%%.*}"
FROM_DB=$(git -C "$ROOT" show "$FROM:system/bootstrap.php" | sed -n "s/.*KALETA_DB_VERSION = \([0-9]*\).*/\1/p")
echo "  ok     $FROM installed ($FROM_VERSION)"
# a test copy (Core\TestSeams): since 3.41 (N119) only a test copy fetches its updates over plain http from 127.0.0.1 –
# the old release ignores the constant, the updated one needs it for the local channel
php -r '$f = $argv[1]; $c = (string) file_get_contents($f); if (!str_contains($c, "KALETA_TEST_SEAMS")) { file_put_contents($f, preg_replace("/^<\?php/", "<?php define(\x27KALETA_TEST_SEAMS\x27, true);", $c, 1)); }' -- "$WORK/web/config.php"
# the old site must never reach the real update channel (kaletacms.com): a security release there would be installed by its
# background maintenance before the test points it at its own channel – an unreachable local address until then; and it
# never installs anything by itself before the test asks it to (the automatic updates are switched on only to prove that)
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('update_url', 'http://127.0.0.1:9/none.json'), ('auto_updates', '0') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)"

# the version the package carries, and whether it is a new major version for the old site (3.15: its own manifest)
if [ -n "${PACKAGE:-}" ]; then
  NEW_VERSION=$(php -r '$z = new ZipArchive(); if ($z->open($argv[1]) === true && preg_match("/const KALETA_VERSION = \x27([^\x27]+)\x27;/", (string) $z->getFromName("system/bootstrap.php"), $m)) { echo $m[1]; }' -- "$PACKAGE")
  [ -n "$NEW_VERSION" ] || { echo "  CHYBA  cannot read the version of $PACKAGE"; exit 1; }
elif [ "${TREE_VERSION%%.*}" -gt "$FROM_MAJOR" ]; then
  NEW_VERSION="$TREE_VERSION" # a new major version: the package is the working tree's release itself
else
  NEW_VERSION="${TREE_VERSION%.*}.99" # a newer release of the working tree's line (3.15: a regular update never moves to another major)
fi
NEW_MAJOR="${NEW_VERSION%%.*}"; MAJOR=0; [ "$NEW_MAJOR" -gt "$FROM_MAJOR" ] && MAJOR=1
NEW_MANIFEST=$(manifest_file "$NEW_MAJOR")
BASELINE=$(php -r 'require $argv[1] . "/system/bootstrap.php"; echo defined("Kaleta\\Core\\Migration::BASELINE") ? Kaleta\Core\Migration::BASELINE : 0;' -- "$ROOT")
if [ "${REFUSAL:-0}" = 1 ]; then
  # the newest release of FROM's line: what its updater must install first
  LINE_VERSION=$(git -C "$ROOT" tag --list "v$FROM_MAJOR.*" | php -r '$best = "0"; foreach (file("php://stdin", FILE_IGNORE_NEW_LINES) as $t) { if (preg_match("/^v\d+\.\d+\.\d+$/", $t) && version_compare(substr($t, 1), $best, ">")) { $best = substr($t, 1); } } echo $best;')
  if [ "$MAJOR" != 1 ] || [ -n "${PACKAGE:-}" ] || [ "${FAIL_MIGRATION:-0}" = 1 ] || [ "${MAINTENANCE:-0}" = 1 ] || ! php -r 'exit(version_compare($argv[1], $argv[2], "<") ? 0 : 1);' -- "$FROM_VERSION" "$LINE_VERSION"; then
    echo "  CHYBA  REFUSAL=1 needs a FROM older than the newest $FROM_MAJOR.x release ($LINE_VERSION) and a new major in the working tree, without PACKAGE, FAIL_MIGRATION or MAINTENANCE"; exit 1
  fi
  echo "  ok     REFUSAL: the updater of $FROM_VERSION, the newest $FROM_MAJOR.x release is $LINE_VERSION, the package $NEW_VERSION"
elif [ "$MAJOR" = 1 ]; then
  # a major update starts only from the floor of the new major – anything older is the REFUSAL test
  [ "${FROM_DB:-0}" -ge "$BASELINE" ] || { echo "  CHYBA  $FROM (database version ${FROM_DB:-?}) is below the floor of $NEW_VERSION ($BASELINE): a major update starts from the final release of the previous major – or run REFUSAL=1"; exit 1; }
  LINE_VERSION="$FROM_VERSION" # the old site runs the newest release of its line
  echo "  ok     a major update: $FROM_VERSION → $NEW_VERSION ($NEW_MANIFEST)"
fi
if [ "${FAIL_MIGRATION:-0}" = 1 ] && [ -n "${PACKAGE:-}" ]; then echo "  CHYBA  FAIL_MIGRATION=1 builds its own package (no PACKAGE)"; exit 1; fi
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
[, $root, $site, $channel, $port, $newVersion, $isMajor] = $argv;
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
        if (getenv('FAIL_MIGRATION') === '1') {
            // 4.0.12: a migration runs only up to the KALETA_DB_VERSION the release on disk says (Migration::ceiling), so the
            // release that brings the failing 9999 below says 9999 too – as a real release raises it with its migrations
            $content = (string) preg_replace('/^const KALETA_DB_VERSION = \d+;/m', 'const KALETA_DB_VERSION = 9999;', $content, 1);
        }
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
    if (str_starts_with($s, 'system/src/') && !isset($newFiles[$s]) && is_file($site . '/' . $s)) {
        $content = (string) file_get_contents($site . '/' . $s);
        $zip->addFromString($s, $content);
        $legacy[$s] = hash('sha256', $content);
    }
}
ksort($hashes);
$zip->addFromString('system/soubory.json', substr($fileList($newVersion, $hashes), 0, -2) . ",\n    \"legacy\": " . json_encode((object) $legacy, JSON_UNESCAPED_SLASHES) . "\n}\n");
$zip->close();
$sha = hash_file('sha256', $channel . '/kaleta.zip');
// signed as tools/release.php signs (3.9): v1 for the old release up to 3.8, v2 over every field for 3.9 and later; on the
// manifest of the package's own major line (3.15, Updater::manifestFile: aktualizace.json for 3.x, aktualizace-N.json after)
$major = (int) $newVersion;
$file = static fn (int $m): string => 'aktualizace' . ($m > 3 ? '-' . $m : '') . '.json';
$manifest = static fn (string $version, bool $security, string $change): string => (string) json_encode(Kaleta\Core\Signature::signManifest(['verze' => $version,
    'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/kaleta.zip", 'sha256' => $sha, 'min_php' => '8.4', 'bezpecnostni' => $security, 'zmeny' => [$change], 'kanal' => 'latest'], $sk));
// 4.0 (TESTS-17): a new major version is marked security – a site that took it for a regular release would install it by
// itself, so the background job of the old site proves it never does
file_put_contents($channel . '/' . $file($major), $manifest($newVersion, $isMajor === '1', 'test'));
if ($isMajor !== '1') {
    // 3.15: the next major version on its own manifest next to it, marked security – the updated site shows it and never
    // installs it by itself
    file_put_contents($channel . '/' . $file($major + 1), $manifest(($major + 1) . '.0.0', true, 'Kaleta ' . ($major + 1) . ' test'));
}
echo '  ok     ' . count($hashes) . " files in the package\n";
PHP
# a major update (4.0): the manifest of the old site's own line says which release of that line is the newest – in a major
# update the old site itself (so nothing holds the new major back), in the REFUSAL test a newer one. Signed by a throwaway key
# the old site trusts; never installed (its address answers 404, its digest matches nothing).
cat > "$WORK/linie.php" <<'PHP'
<?php
[, $root, $sitePub, $channel, $port, $version, $name] = $argv;
require $root . '/system/src/Core/Signature.php';
require $root . '/system/src/Core/PhpExtensions.php';
$pair = sodium_crypto_sign_keypair();
file_put_contents($sitePub, "\n" . base64_encode(sodium_crypto_sign_publickey($pair)) . " test-line\n", FILE_APPEND);
file_put_contents($channel . '/' . $name, json_encode(Kaleta\Core\Signature::signManifest(['verze' => $version, 'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/none-$version.zip",
    'sha256' => str_repeat('0', 64), 'min_php' => '8.4', 'bezpecnostni' => false, 'zmeny' => ['the line of the old site'], 'kanal' => 'latest'], sodium_crypto_sign_secretkey($pair))));
echo "  ok     $name offers $version as the newest release of the old site's line\n";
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
// 4.0.14: signature v4 (podpis4, the geocoding state) must hold too; an old checkout without v4 skips it
$v4 = isset($m['podpis4']) && method_exists(Kaleta\Core\Signature::class, 'manifestValidV4') ? Kaleta\Core\Signature::manifestValidV4($m, $keys) : null;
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
if ($v4 === false) {
    fwrite(STDOUT, '  CHYBA  the manifest ' . $source . ": signature v4 does not hold for system/aktualizace.pub\n");
    exit(1);
}
if ($v4) {
    echo "  ok     the manifest holds signature v4\n";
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
    if ($v4) {
        // v4 covers the address too: a 4.0.14+ site refuses a manifest whose podpis4 does not hold
        $m['podpis4'] = base64_encode(sodium_crypto_sign_detached((string) Kaleta\Core\Signature::manifestMessageV4($m), sodium_crypto_sign_secretkey($pair)));
        echo "  ok     v4 signed again for the local package address\n";
    }
}
file_put_contents($target, json_encode($m));
PHP
  php "$WORK/manifest.php" "$ROOT" "${MANIFEST:-$(dirname "$PACKAGE")/$NEW_MANIFEST}" "$CHANNEL_PORT" "$WORK/kanal/$NEW_MANIFEST" "$WORK/web/system/aktualizace.pub" "$FROM_V2" "${TRUST_KEY:-}"
  expect "release package $PACKAGE: the manifest names the version the package carries" "$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["verze"];' -- "$WORK/kanal/$NEW_MANIFEST")" "$NEW_VERSION"
else
  php "$WORK/balicek.php" "$ROOT" "$WORK/web" "$WORK/kanal" "$CHANNEL_PORT" "$NEW_VERSION" "$MAJOR"
fi
[ "$MAJOR" = 1 ] && php "$WORK/linie.php" "$ROOT" "$WORK/web/system/aktualizace.pub" "$WORK/kanal" "$CHANNEL_PORT" "$LINE_VERSION" "$(manifest_file "$FROM_MAJOR")"
(cd "$WORK/kanal" && exec php -S "127.0.0.1:$CHANNEL_PORT" > /dev/null 2>&1) & CHANNEL_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$CHANNEL_PORT/$NEW_MANIFEST" && break; sleep 0.2; done
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/aktualizace.json') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache')"

if [ "${REFUSAL:-0}" = 1 ]; then
  echo "== 4.0 (NEW-2): the updater of $FROM_VERSION refuses $NEW_VERSION while $LINE_VERSION exists"
  SHAPE_BEFORE=$(db_shape); STATE_BEFORE=$(db_state)
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"; TOKEN=$(csrf)
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&action=update_major" -d "_csrf=$TOKEN" --data-urlencode "verze=$NEW_VERSION" -d precteno=1
  expect "the updater of $FROM_VERSION says to install $LINE_VERSION first (Updater::majorBlocker); the site stays on $FROM_VERSION; no backup; the database untouched" \
    "$(one -e "Nejdřív nainstalujte verzi $LINE_VERSION" -e "Install version $LINE_VERSION first" "$WORK/response")|$(site_version)|$(find "$WORK/web/storage" -name '*predaktualizaci*' | wc -l | tr -d ' ')|$(db_shape)|$(db_state)" \
    "1|$FROM_VERSION|0|$SHAPE_BEFORE|$STATE_BEFORE"
  echo "== 4.0 (NEW-2, CORE-13): the files of $NEW_VERSION copied over $FROM_VERSION by hand"
  php -r '$z = new ZipArchive(); exit($z->open($argv[1]) === true && $z->extractTo($argv[2]) && $z->close() ? 0 : 1);' -- "$WORK/kanal/kaleta.zip" "$WORK/web"
  # the finished upload is tested, not the moment of copying: opcache in the running server still holds the old classes and
  # revalidates a file only every opcache.revalidate_freq seconds (2 by default), so right after the copy old and new code
  # mixed (Migration::belowBaseline undefined, the old KALETA_VERSION). The server starts again on the uploaded files.
  pkill -P "$SERVER_PID" 2>/dev/null || true; kill "$SERVER_PID" 2>/dev/null || true; pkill -f "php -S 127.0.0.1:$PORT " 2>/dev/null || true
  for i in $(seq 1 30); do curl -s -o /dev/null "$B/image/admin.css" || break; sleep 0.2; done
  (cd "$WORK/web" && PHP_CLI_SERVER_WORKERS=4 exec php -S "127.0.0.1:$PORT" -t "$WORK/web" "$WORK/web/system/dev-router.php" >> "$WORK/server.log" 2>&1) & SERVER_PID=$!
  for i in $(seq 1 30); do curl -s -o /dev/null "$B/image/admin.css" && break; sleep 0.3; done
  c13_code() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' "$B$1"; }
  expect "a visitor gets the maintenance page (503), the administration one page saying what to do (503), MCP a JSON-RPC error; nothing migrated, the database untouched" \
    "$(c13_code /)|$(c13_code /kontakt)|$(c13_code /admin.php)|$(one -e 'Install the newest Kaleta 3.x first' -e 'Nejdřív nainstalujte nejnovější Kaletu 3.x' "$WORK/response")|$(mcp_error)|$(db_shape)|$(db_state)" \
    "503|503|503|1|-32000|$SHAPE_BEFORE|$STATE_BEFORE"
  if [ -s "$WORK/web/storage/log/chyby.log" ]; then echo "== application error log:"; cat "$WORK/web/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); fi
  if grep -qE 'Fatal|Warning|Deprecated' "$WORK/server.log"; then echo "== server log:"; grep -E 'Fatal|Warning|Deprecated' "$WORK/server.log" | head; ERRORS=$((ERRORS+1)); fi
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`"
  echo; [ "$ERRORS" -eq 0 ] && echo "$NEW_VERSION REFUSED FROM $FROM OK" || { echo "ERRORS: $ERRORS"; exit 1; }
  exit 0
fi

# every admin section that answers with data before the update must answer after it (3.48, 0135: a section with data never
# disappears by an update), and the roles and the rights stay byte-equal
# planted on the old site through its own admin (a release with the CRM): a contact, a deal, a custom role and a member's own
# right – so the gates below compare a site with data in those sections and rows in ka_role / ka_uzivatele_prava, never a bare install
CRM_PLANTED="-"
if [ -n "$(sql "SHOW TABLES LIKE 'ka_contacts'")" ] && [ -n "$(sql "SHOW TABLES LIKE 'ka_deals'")" ]; then
  sql "UPDATE ka_nastaveni SET hodnota = CONCAT_WS(',', NULLIF(hodnota, ''), IF(FIND_IN_SET('customers', hodnota), NULL, 'customers'), IF(FIND_IN_SET('pipeline', hodnota), NULL, 'pipeline')) WHERE promenna = 'extensions'"
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=contacts&action=new"; TOKEN=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=contacts&action=save" -d "_csrf=$TOKEN" -d id=0 -d email=crm-upd@example.com -d "name=Update Customer"
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pipeline&action=new"; TOKEN=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pipeline&action=save" -d "_csrf=$TOKEN" -d id=0 -d "title=Update deal"
  sql "INSERT INTO ka_role (nazev, popis, uroven, moduly) VALUES ('Sales desk', '', 1, 'enquiries,contacts,pipeline');
    INSERT INTO ka_uzivatele (user, password, jmeno, admin) VALUES ('crm-upd', 'x', 'Update Person', 0);
    INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'contacts' FROM ka_uzivatele WHERE user = 'crm-upd'"
  CRM_PLANTED=$(sql "SELECT CONCAT((SELECT COUNT(*) FROM ka_contacts WHERE email = 'crm-upd@example.com'), '|', (SELECT COUNT(*) FROM ka_deals WHERE title = 'Update deal'), '|', (SELECT COUNT(*) FROM ka_role WHERE nazev = 'Sales desk'))")
  expect "planted on $FROM_VERSION before the update: a contact, a deal and a custom role" "$CRM_PLANTED" "1|1|1"
fi
crm_rights() { sql "SELECT CONCAT(IFNULL((SELECT GROUP_CONCAT(CONCAT(idr, ':', nazev, ':', moduly) ORDER BY idr SEPARATOR ';') FROM ka_role), ''), '#', IFNULL((SELECT GROUP_CONCAT(CONCAT(fk_id_user, ':', ident_modulu) ORDER BY fk_id_user, ident_modulu SEPARATOR ';') FROM ka_uzivatele_prava), ''))"; }
CRM_RIGHTS=$(crm_rights)
crm_holds() { case "$1" in contacts) sql "SELECT (SELECT COUNT(*) FROM ka_contacts) + (SELECT COUNT(*) FROM ka_companies)" 2>/dev/null || echo 0 ;; pipeline) sql "SELECT COUNT(*) FROM ka_deals" 2>/dev/null || echo 0 ;; *) echo 1 ;; esac; }
SHOWN_BEFORE=""
for m in $(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; if (defined("Kaleta\\Admin\\Kernel::MODULES")) { foreach (Kaleta\Admin\Kernel::MODULES as $m) { echo $m::IDENT, "\n"; } }' 2>/dev/null); do
  [ "$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=$m")" = 200 ] && [ "$(crm_holds "$m")" -gt 0 ] && SHOWN_BEFORE="$SHOWN_BEFORE $m"
done
echo "  ok     before the update: $(echo $SHOWN_BEFORE | wc -w | tr -d ' ') sections answer with data"

# 4.0 (TESTS-17, NEW-5, NEW-6): what a major update must keep – recorded on the old site before it
if [ "$MAJOR" = 1 ] && [ "${FAIL_MIGRATION:-0}" != 1 ]; then
  echo "== before the major update: connections, links and formats of $FROM_VERSION"
  TASKS_TOKEN="update-test-$(date +%s)"
  sql "UPDATE ka_nastaveni SET hodnota = 'novinky,poptavky,customers,pipeline,statistika,presmerovani,newsletter,claude' WHERE promenna = 'extensions';
    INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('tasks_token', '$TASKS_TOKEN') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)"
  # a personal token from My account (Claude Code, scripts) and an OAuth connection (the Claude connector), made by the old release
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?action=account"; TOKEN=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?action=account" -d "_csrf=$TOKEN" -d co=token_novy -d "nazev=Update test" -d access=full -d tool_set=all --data-urlencode "soucasne=$PASSWORD"
  MY_TOKEN=$(grep -o 'kaleta_[a-f0-9]\{48\}' "$WORK/response" | head -1 || true)
  REDIRECT_URI="https://claude.ai/api/mcp/auth_callback"
  OAUTH_CLIENT=$(curl -s -X POST "$B/oauth/register" -H 'Content-Type: application/json' -d "{\"client_name\":\"Claude\",\"redirect_uris\":[\"$REDIRECT_URI\"],\"token_endpoint_auth_method\":\"none\"}" | grep -o '"client_id":"[a-f0-9]*"' | sed 's/.*:"//;s/"//' || true)
  VERIFIER="$(printf 'u%.0s' $(seq 1 50))"; CHALLENGE=$(printf %s "$VERIFIER" | openssl dgst -binary -sha256 | openssl base64 | tr '+/' '-_' | tr -d '=')
  OAUTH_TO=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' "$B/oauth/authorize?response_type=code&client_id=$OAUTH_CLIENT&redirect_uri=$REDIRECT_URI&code_challenge=$CHALLENGE&code_challenge_method=S256&state=upd")
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?action=oauth"; TOKEN=$(csrf)
  OAUTH_BACK=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?action=oauth" -d "_csrf=$TOKEN" -d "request=$(printf %s "$OAUTH_TO" | grep -o 'request=[a-f0-9]*' | sed 's/request=//' || true)" -d povolit=1)
  curl -s -o "$WORK/response" -X POST "$B/oauth/token" -d grant_type=authorization_code -d "code=$(printf %s "$OAUTH_BACK" | grep -o 'code=[a-f0-9]*' | sed 's/code=//' || true)" -d "redirect_uri=$REDIRECT_URI" -d "client_id=$OAUTH_CLIENT" -d "code_verifier=$VERIFIER"
  OAUTH_ACCESS=$(grep -o '"access_token":"[a-z0-9_]*"' "$WORK/response" | sed 's/.*:"//;s/"//' || true); OAUTH_REFRESH=$(grep -o '"refresh_token":"[a-z0-9_]*"' "$WORK/response" | sed 's/.*:"//;s/"//' || true)
  # the Czech names of the tools (Mcp\Translator: hidden aliases since 1.1) as an older connection still calls them
  CZ_CALLS=('{"jsonrpc":"2.0","id":11,"method":"tools/call","params":{"name":"seznam_stranek","arguments":{}}}'
    '{"jsonrpc":"2.0","id":12,"method":"tools/call","params":{"name":"seznam_trid","arguments":{}}}'
    '{"jsonrpc":"2.0","id":13,"method":"tools/call","params":{"name":"nacti_menu","arguments":{}}}')
  # (the answers end without a newline: count the files that hold a result, not the lines of all of them together)
  for i in "${!CZ_CALLS[@]}"; do mcp_post "${MY_TOKEN:-none}" "${CZ_CALLS[$i]}" > "$WORK/cz-before-$i.json"; done
  expect "the old release made a personal token and an OAuth connection; both answer MCP, the Czech aliases too" \
    "$([ -n "$MY_TOKEN" ] && echo token)|$([ -n "$OAUTH_ACCESS" ] && [ -n "$OAUTH_REFRESH" ] && echo oauth)|$(mcp_post "${OAUTH_ACCESS:-none}" '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' | one '"tools"')|$(grep -l '"result"' "$WORK"/cz-before-*.json | wc -l | tr -d ' ')" "token|oauth|1|3"
  # a newsletter sent by the old release: the unsubscribe link frozen in it, made by the old code (Front\Subscription), and
  # a subscriber still waiting for the confirmation link of the old release
  NL_TOKEN=$(php -r 'echo bin2hex(random_bytes(16));'); NL_WAITING=$(php -r 'echo bin2hex(random_bytes(16));')
  sql "INSERT INTO ka_odberatele (email, stav, token, datum, potvrzeno) VALUES ('nl-upd@example.com', 1, '$NL_TOKEN', NOW(), NOW()), ('nl-wait@example.com', 0, '$NL_WAITING', NOW(), NULL);
    INSERT INTO ka_newsletters (subject, intro, status, created, started_at, finished_at, recipients, sent_count) VALUES ('Update test', '', 'sent', NOW(), NOW(), NOW(), 1, 1)"
  NL_ID=$(sql "SELECT id FROM ka_newsletters WHERE subject = 'Update test'")
  NL_LINK=$(cd "$WORK/web" && php -d display_errors=stderr -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); echo Kaleta\Front\Subscription::unsubscribeLink($app, $argv[1], (int) $argv[2]);' -- "$NL_TOKEN" "$NL_ID")
  NL_PATH="/${NL_LINK#*://*/}"
  # the frozen link, the Czech system path with the Czech query name (Request::LEGACY_QUERY: odhlasit = unsubscribe), the
  # English path with a Czech name (potvrdit = confirm): each opens the page of its subscriber
  links() { local out="" path; for path in "$NL_PATH|nl-upd@example.com" "/odber?odhlasit=$NL_TOKEN|nl-upd@example.com" "/subscription?potvrdit=$NL_WAITING|nl-wait@example.com"; do
    out="$out$(curl -s -o "$WORK/link.html" -w '%{http_code}' "$B${path%%|*}"):$(one -F "${path##*|}" "$WORK/link.html") "; done; echo "$out"; }
  LINKS_BEFORE=$(links)
  # the system paths (Routes::SYSTEM_PATHS, Czech and English): cron without its code, form posts without a form, the
  # subscription page, the status file – the same answer before and after
  system_paths() { echo "$(curl -s -o /dev/null -w '%{http_code}' "$B/ulohy?token=x") $(curl -s -o /dev/null -w '%{http_code}' "$B/tasks?token=x") $(curl -s -o /dev/null -w '%{http_code}' -X POST "$B/formular")" \
    "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$B/form") $(curl -s -o /dev/null -w '%{http_code}' "$B/odber") $(curl -s -o /dev/null -w '%{http_code}' "$B/subscription") $(curl -s -o /dev/null -w '%{http_code}' "$B/stav.json") $(curl -s -o /dev/null -w '%{http_code}' "$B/status.json")"; }
  SYSTEM_BEFORE=$(system_paths)
  # every address of the sitemap (and of the sitemaps it lists)
  sitemap_urls() { local u; for u in $(curl -s "$B/sitemap.xml" | grep -o '<loc>[^<]*</loc>' | sed 's/<[^>]*>//g' || true); do
    echo "$u"; case "$u" in *.xml) curl -s "$u" | grep -o '<loc>[^<]*</loc>' | sed 's/<[^>]*>//g' || true ;; esac; done | sort; }
  sitemap_urls > "$WORK/sitemap-before.txt"
  # the keys of the fleet heartbeat (Fleet\Heartbeat::build) – a console of either version reads the other's sites
  heartbeat_keys() { (cd "$WORK/web" && php -d display_errors=stderr -r 'require "system/bootstrap.php"; $h = Kaleta\Fleet\Heartbeat::build(Kaleta\Core\App::boot()); $k = array_keys($h); sort($k);
    echo implode(",", $k), "|", implode(",", array_keys(is_array($h["updates"] ?? null) ? $h["updates"] : []));' 2>/dev/null || true); }
  HEARTBEAT_BEFORE=$(heartbeat_keys)
  # NEW-6: what the old release hands to another site – a page package (kaleta-stranka 2), a blueprint, a site export
  PACKAGE_PAGE=$(sql "SELECT ids FROM ka_stranky WHERE smazano IS NULL ORDER BY stavba IS NULL, ids LIMIT 1") # a page with a build
  curl -s -b "$JAR" -o "$WORK/stranka-from.json" "$B/admin.php?module=pages&action=export&id=$PACKAGE_PAGE"
  (cd "$WORK/web" && php -d display_errors=stderr -r 'require "system/bootstrap.php"; echo json_encode(Kaleta\Core\Blueprint::export(Kaleta\Core\App::boot(), "update_from", "Update from"), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);') > "$WORK/blueprint-from.json"
  EXPORT_FROM=$(cd "$WORK/web" && php -d display_errors=stderr -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); echo Kaleta\Core\SiteExport::create($app->db(), $app->settings())["soubor"];')
  cp "$WORK/web/storage/zalohy/$EXPORT_FROM" "$WORK/export-from.${EXPORT_FROM##*.}"
  expect "the old release exported a page package (kaleta-stranka 2 with a build), a blueprint and the site ($EXPORT_FROM)" \
    "$(php -r '$p = json_decode((string) file_get_contents($argv[1]), true); echo ($p["format"] ?? "") . ":" . ($p["verze"] ?? "") . ":" . (int) is_array($p["stavba"] ?? null);' -- "$WORK/stranka-from.json")|$(php -r 'echo (int) (json_decode((string) file_get_contents($argv[1]), true)["kaleta_blueprint"] ?? 0);' -- "$WORK/blueprint-from.json")|$([ -s "$WORK/export-from.${EXPORT_FROM##*.}" ] && echo export)" \
    "kaleta-stranka:2:1|1|export"
  # the reader of the old release after the update: a copy of its system/ (no database – the page import's checks, Build::sanitize,
  # Blueprint::sanitize and SiteImport::prepare need none)
  mkdir -p "$WORK/from-tree/storage/import" && git -C "$ROOT" archive "$FROM" system | tar -xf - -C "$WORK/from-tree"
  # tools/mcp-record.php of the old release records every tools/list and find_tools answer of the old site
  MCP_BEFORE=0
  if git -C "$ROOT" show "$FROM:tools/mcp-record.php" > "$WORK/mcp-record-from.php" 2>/dev/null && php "$WORK/mcp-record-from.php" --site="$WORK/web" --url="$B" --out="$WORK/mcp-before" > "$WORK/mcp-record.log" 2>&1; then MCP_BEFORE=1
  else echo "  CHYBA  tools/mcp-record.php of $FROM failed: $(head -c 300 "$WORK/mcp-record.log" 2>/dev/null)"; ERRORS=$((ERRORS+1)); fi
  # the new major is never installed in the background: automatic updates on, marked security, cron runs the job "updates"
  sql "UPDATE ka_nastaveni SET hodnota = '1' WHERE promenna = 'auto_updates'; INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('auto_updates', '1') ON DUPLICATE KEY UPDATE hodnota = '1';
    UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache', 'update_attempt'); UPDATE ka_jobs SET last_run = NULL WHERE name = 'updates'"
  expect "4.0 (TESTS-17): cron with automatic updates on never installs $NEW_VERSION (marked security), it only shows it" \
    "$(curl -s -o "$WORK/tasks.txt" -w '%{http_code}' "$B/ulohy?token=$TASKS_TOKEN")|$(site_version)|$(sql "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'update_attempt'")" "200|$FROM_VERSION|"
  sql "UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'auto_updates'"
fi

# 3.59 (NEW-3): what a rolled-back update must leave as it was – every file outside storage/ and media/, the structure and the
# migration state of the database, the content
if [ "${FAIL_MIGRATION:-0}" = 1 ]; then
  site_files() { php -r '$root = $argv[1]; $h = []; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    $p = substr($f->getPathname(), strlen($root) + 1); if (!preg_match("#^(storage|media)/|^config\.php$#", $p)) { $h[$p] = hash_file("sha256", $f->getPathname()); } } ksort($h);
    foreach ($h as $p => $x) { echo $x, "  ", $p, "\n"; }' -- "$WORK/web"; }
  db_content() { sql "CHECKSUM TABLE ka_stranky, ka_novinky, ka_kategorie, ka_presmerovani, ka_uzivatele" | awk '{ printf "%s ", $2 }'; }
  site_files > "$WORK/files-before.txt"; SHAPE_BEFORE=$(db_shape); STATE_BEFORE=$(db_state); CONTENT_BEFORE=$(db_content)
  EVENTS_BEFORE=$(sql "SELECT COUNT(*) FROM ka_events WHERE type = 'update.failed'")
fi

echo "== update through the admin"
UPDATE_URL_BEFORE="http://127.0.0.1:$CHANNEL_PORT/aktualizace.json"
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('update_url','$UPDATE_URL_BEFORE') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache')"
# 3.31.2 (N102): MAINTENANCE=1 puts the old site into maintenance mode first. The updater of 3.31.1 and older reads the 503 of
# the home page as a broken release and rolled the update back; the new version answers that updater's own check with the
# maintenance page and 200, so this release still installs (visitors keep getting 503)
if [ "${MAINTENANCE:-0}" = 1 ]; then
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('maintenance', '1') ON DUPLICATE KEY UPDATE hodnota = '1'"
  expect "maintenance mode: a visitor gets 503 before the update" "$(curl -s -o /dev/null -w '%{http_code}' "$B/")" "503"
fi
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"; TOKEN=$(csrf)
BACKUPS_BEFORE=$(find "$WORK/web/storage" -name '*predaktualizaci*' | wc -l | tr -d ' ')
if [ "$MAJOR" = 1 ]; then
  # 3.15: the new major is offered on its own (fieldset major-update) with its button – nothing holds it back on the newest 3.x
  expect "the old release offers $NEW_VERSION as a new major version, with the button to back up and update" \
    "$(one 'id="major-update"' "$WORK/response")|$(one -F "$NEW_VERSION" "$WORK/response")|$(one 'action=update_major' "$WORK/response")" "1|1|1"
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&action=update_major" -d "_csrf=$TOKEN" --data-urlencode "verze=$NEW_VERSION" -d precteno=1 \
    || { echo "  CHYBA  the update request got no answer; server log:"; tail -20 "$WORK/server.log"; exit 1; }
else
  grep -qF "$NEW_VERSION" "$WORK/response" && echo "  ok     the old release is offered $NEW_VERSION" || { echo "  CHYBA  the old release's update offer"; ERRORS=$((ERRORS+1)); }
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" || { echo "  CHYBA  the update request got no answer; server log:"; tail -20 "$WORK/server.log"; exit 1; }
fi
if [ "${FAIL_MIGRATION:-0}" = 1 ]; then
  echo "== 3.59 (NEW-3): a migration that fails rolls the update back"
  grep -qF 'Na webu se nic nezměnilo.' "$WORK/response" && grep -qF 'kaleta_deliberate_failure' "$WORK/response" \
    && echo "  ok     the admin names the failure and says nothing has changed on the site" \
    || { echo "  CHYBA  the message after the failed update:"; sed 's/<[^>]*>//g' "$WORK/response" | grep -i -m3 'aktualiz' || true; ERRORS=$((ERRORS+1)); }
  expect "the site stays on $FROM_VERSION" "$(site_version)" "$FROM_VERSION"
  site_files > "$WORK/files-after.txt"
  if cmp -s "$WORK/files-before.txt" "$WORK/files-after.txt"; then echo "  ok     every file outside storage/ and media/ is byte-equal to before the update ($(wc -l < "$WORK/files-after.txt" | tr -d ' ') files)"
  else echo "  CHYBA  files changed by the rolled-back update:"; diff "$WORK/files-before.txt" "$WORK/files-after.txt" | head -10 || true; ERRORS=$((ERRORS+1)); fi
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
if [ -z "${PACKAGE:-}" ]; then
  cmp -s "$ROOT/system/src/helpers.php" "$WORK/web/system/src/helpers.php" && grep -qF "KALETA_VERSION = '$NEW_VERSION'" "$WORK/web/system/bootstrap.php" && echo "  ok     new core in place" || { echo "  CHYBA  the core is not the new one"; ERRORS=$((ERRORS+1)); }
else
  expect "the new core in place" "$(site_version)" "$NEW_VERSION"
fi
# the database version of the new release (a 4.0 folder may hold no migration past the floor: KALETA_DB_VERSION is the floor then)
LAST_MIGRATION=$(sed -n "s/.*KALETA_DB_VERSION = \([0-9]*\).*/\1/p" "$WORK/web/system/bootstrap.php")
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
check "admin after the update (its first request runs any migration still pending)" /admin.php
expect "database migrated to $LAST_MIGRATION" "$(sql "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")" "$LAST_MIGRATION"

if [ "$MAJOR" = 1 ]; then
  echo "== 4.0 (TESTS-17, NEW-5, NEW-6): after the major update to $NEW_VERSION"
  # a backup of the database comes first: made by the old release before it copied a file, it holds the old database version
  BACKUP_FILE=$(find "$WORK/web/storage" -name '*predaktualizaci*' | head -1)
  backup_db_version() { [ -n "$BACKUP_FILE" ] || return 0; if [ "${BACKUP_FILE%.gz}" != "$BACKUP_FILE" ]; then gzip -dc "$BACKUP_FILE"; else cat "$BACKUP_FILE"; fi | sed -n "s/.*('db_version', *'\([0-9]*\)').*/\1/p" | head -1; }
  expect "a database backup came first – one more before the update, holding the database of $FROM_VERSION (version $FROM_DB)" \
    "$(( $(find "$WORK/web/storage" -name '*predaktualizaci*' | wc -l | tr -d ' ') - BACKUPS_BEFORE ))|$(backup_db_version)" "1|$FROM_DB"
  # the structure after the first requests of the new version (the update request ran the migrations, the admin above the rest)
  # equals a fresh install of the new version's schema – columns, indexes, character sets and collations
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$FRESH\`; CREATE DATABASE \`$FRESH\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
  # loaded the way the installer loads it (Core\Migration::statements): constraint names get the table prefix too (fk_ -> ka_fk_)
  sed -E 's/(CONSTRAINT|DROP FOREIGN KEY)([[:space:]]+)fk_/\1\2ka_fk_/g' "$WORK/web/system/sql/schema.sql" | "${MYSQL[@]}" "$FRESH"
  shape_of() { "${MYSQL[@]}" -N -e "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COALESCE(COLUMN_DEFAULT, 'NULL'), COALESCE(CHARACTER_SET_NAME, '-'), COALESCE(COLLATION_NAME, '-') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$1' ORDER BY TABLE_NAME, COLUMN_NAME;
    SELECT TABLE_NAME, INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX), NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '$1' GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE ORDER BY TABLE_NAME, INDEX_NAME;
    SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$1' ORDER BY TABLE_NAME"; }
  SHAPE_DIFF=$(diff <(shape_of "$DB_NAME") <(shape_of "$FRESH") || true)
  [ -z "$SHAPE_DIFF" ] && echo "  ok     the updated database = a fresh install of $NEW_VERSION (columns, indexes, character sets, collations)" || { echo "  CHYBA  the updated database differs from a fresh install:"; echo "$SHAPE_DIFF" | head -30; ERRORS=$((ERRORS+1)); }
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$FRESH\`"
  # NEW-5: the connections made before – the OAuth access token and its refresh, the personal token with the Czech aliases byte for byte
  curl -s -o "$WORK/response" -X POST "$B/oauth/token" -d grant_type=refresh_token -d "refresh_token=${OAUTH_REFRESH:-none}" -d "client_id=${OAUTH_CLIENT:-none}"
  OAUTH_NEW=$(grep -o '"access_token":"[a-z0-9_]*"' "$WORK/response" | sed 's/.*:"//;s/"//' || true)
  CZ_SAME=0; for i in "${!CZ_CALLS[@]}"; do mcp_post "${MY_TOKEN:-none}" "${CZ_CALLS[$i]}" > "$WORK/cz-after-$i.json"; cmp -s "$WORK/cz-before-$i.json" "$WORK/cz-after-$i.json" && CZ_SAME=$((CZ_SAME+1)); done
  expect "NEW-5: the OAuth connection of $FROM_VERSION answers MCP and refreshes, the new token answers; the Czech aliases answer the personal token byte for byte" \
    "$(mcp_post "${OAUTH_ACCESS:-none}" '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' | one '"tools"')|$(mcp_post "${OAUTH_NEW:-none}" '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' | one '"tools"')|$CZ_SAME" "1|1|${#CZ_CALLS[@]}"
  [ "$CZ_SAME" = "${#CZ_CALLS[@]}" ] || for i in "${!CZ_CALLS[@]}"; do cmp -s "$WORK/cz-before-$i.json" "$WORK/cz-after-$i.json" || { echo "         ${CZ_CALLS[$i]}"; echo "         before: $(head -c 300 "$WORK/cz-before-$i.json")"; echo "         after:  $(head -c 300 "$WORK/cz-after-$i.json")"; }; done
  # NEW-5: the links e-mails already carry, the system paths, the sitemap; then the one-click unsubscribe of the frozen link (RFC 8058)
  expect "NEW-5: the unsubscribe link frozen in the newsletter of $FROM_VERSION, the Czech path and query aliases open their subscribers as before" "$(links)" "$LINKS_BEFORE"
  expect "NEW-5: … and before the update they did (200, the subscriber named)" "$LINKS_BEFORE" "200:1 200:1 200:1 "
  expect "NEW-5: the system paths answer as before (Czech and English: cron, form posts, subscription, status)" "$(system_paths)" "$SYSTEM_BEFORE"
  expect "NEW-5: cron with its code runs" "$(curl -s -o /dev/null -w '%{http_code}' "$B/ulohy?token=$TASKS_TOKEN")|$(curl -s -o /dev/null -w '%{http_code}' "$B/tasks?token=$TASKS_TOKEN")" "200|200"
  sitemap_urls > "$WORK/sitemap-after.txt"
  if [ -s "$WORK/sitemap-before.txt" ] && cmp -s "$WORK/sitemap-before.txt" "$WORK/sitemap-after.txt"; then echo "  ok     NEW-5: the sitemap lists the same $(wc -l < "$WORK/sitemap-after.txt" | tr -d ' ') addresses"
  else echo "  CHYBA  NEW-5: the sitemap changed:"; diff "$WORK/sitemap-before.txt" "$WORK/sitemap-after.txt" | head -10 || true; ERRORS=$((ERRORS+1)); fi
  curl -s -o /dev/null -X POST "$B$NL_PATH" -d 'List-Unsubscribe=One-Click'
  expect "NEW-5: the one-click unsubscribe of the frozen link removes the subscriber and counts it for its newsletter" \
    "$(sql "SELECT CONCAT((SELECT COUNT(*) FROM ka_odberatele WHERE email = 'nl-upd@example.com'), '|', (SELECT unsubscribed_count FROM ka_newsletters WHERE id = $NL_ID))")" "0|1"
  # NEW-6: the fleet heartbeat keeps its keys both ways
  HEARTBEAT_AFTER=$(heartbeat_keys)
  expect "NEW-6: the fleet heartbeat has the keys of $FROM_VERSION – a console of either version reads the other's sites" "$([ -n "$HEARTBEAT_BEFORE" ] && echo recorded)|$HEARTBEAT_AFTER" "recorded|$HEARTBEAT_BEFORE"
  # the MCP answers as a client sees them may only grow (tools/mcp-record.php of each version, compared by tools, parameters and keys)
  if [ "$MCP_BEFORE" = 1 ]; then
    cat > "$WORK/mcp-grows.php" <<'PHP'
<?php
// 4.0 (TESTS-17): every tool, parameter, key and value an MCP answer of before had is still there and the same – new tools,
// new optional parameters, new keys and more words in a description may come. Lists of named items compare by name, "required" stays exactly the same,
// other lists of values keep every value of before; a JSON text inside an answer (a tool result) is compared the same way.
[, $before, $after] = $argv;
$decode = static function (mixed $v) use (&$decode): mixed {
    if (is_string($v) && preg_match('/^\s*[\[{]/', $v) === 1 && is_array($d = json_decode($v, true))) {
        return $decode($d);
    }

    return is_array($v) ? array_map($decode, $v) : $v;
};
$named = static fn (array $l): bool => $l !== [] && array_is_list($l) && count(array_filter($l, static fn (mixed $i): bool => is_array($i) && is_string($i['name'] ?? null))) === count($l);
$show = static fn (mixed $v): string => mb_substr((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 120);
// 4.0.5: a description may explain more (a new value of a setting), but every word of before stays, in the same order
$onlyMoreWords = static function (string $b, string $a): bool {
    $words = preg_split('/\s+/', $b, -1, PREG_SPLIT_NO_EMPTY);
    $next = 0;
    foreach (preg_split('/\s+/', $a, -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $next += (int) ($word === ($words[$next] ?? null));
    }

    return $next === count($words);
};
$grows = static function (mixed $b, mixed $a, string $path) use (&$grows, $named, $show, $onlyMoreWords): array {
    if (is_string($b) && is_string($a) && str_ends_with($path, '/description') && $onlyMoreWords($b, $a)) {
        return [];
    }
    if (!is_array($b) || !is_array($a) || str_ends_with($path, '/required')) {
        return $b === $a ? [] : [$path . ': ' . $show($b) . ' -> ' . $show($a)];
    }
    $out = [];
    if ($named($b)) {
        $byName = [];
        foreach ($a as $item) {
            if (is_array($item) && is_string($item['name'] ?? null)) {
                $byName[$item['name']] = $item;
            }
        }
        foreach ($b as $item) {
            array_push($out, ...(isset($byName[$item['name']]) ? $grows($item, $byName[$item['name']], $path . '/' . $item['name']) : [$path . '/' . $item['name'] . ': gone']));
        }
    } elseif (array_is_list($b) && array_filter($b, 'is_array') === []) {
        foreach ($b as $v) {
            in_array($v, $a, true) || $out[] = $path . ': ' . $show($v) . ' gone';
        }
    } else {
        foreach ($b as $k => $v) {
            array_push($out, ...(array_key_exists($k, $a) ? $grows($v, $a[$k], $path . '/' . $k) : [$path . '/' . $k . ': gone']));
        }
    }

    return $out;
};
$files = glob($before . '/*.json') ?: [];
$same = 0;
$problems = [];
foreach ($files as $file) {
    $name = basename($file);
    if (!is_file($after . '/' . $name)) {
        $problems[] = $name . ': not recorded after the update';
    } elseif (file_get_contents($file) === file_get_contents($after . '/' . $name)) {
        $same++;
    } else {
        array_push($problems, ...$grows($decode(json_decode((string) file_get_contents($file), true)), $decode(json_decode((string) file_get_contents($after . '/' . $name), true)), $name));
    }
}
echo count($files), ' answers, ', $same, ' byte for byte', $problems === [] ? '' : ', ' . count($problems) . ' differences', "\n";
foreach (array_slice($problems, 0, 15) as $problem) {
    echo '         ', $problem, "\n";
}
exit($files === [] || $problems !== [] ? 1 : 0);
PHP
    if php "$ROOT/tools/mcp-record.php" --site="$WORK/web" --url="$B" --out="$WORK/mcp-after" > "$WORK/mcp-record.log" 2>&1; then
      if GROWS=$(php "$WORK/mcp-grows.php" "$WORK/mcp-before" "$WORK/mcp-after"); then echo "  ok     tools/mcp-record.php: $GROWS (MCP answers only grow)"
      else echo "  CHYBA  tools/mcp-record.php: an MCP answer lost or changed something: $GROWS"; ERRORS=$((ERRORS+1)); fi
    else echo "  CHYBA  tools/mcp-record.php failed after the update: $(head -c 300 "$WORK/mcp-record.log")"; ERRORS=$((ERRORS+1)); fi
  fi
  # NEW-6: page packages, blueprints and site exports between the versions. reader.php does what a site's import does with
  # them – the checks of the page import (Admin\Modules\Pages::actionImport: the format, a title; then Build::sanitize),
  # Blueprint::sanitize, SiteImport::prepare – with the system/ of either version (the old one from its copy), no database
  cat > "$WORK/reader.php" <<'PHP'
<?php
[, $tree, $page, $blueprint, $export, $out] = $argv;
require $tree . '/system/bootstrap.php';
$p = json_decode((string) file_get_contents($page), true);
$accepted = is_array($p) && ($p['format'] ?? '') === 'kaleta-stranka' && (int) ($p['verze'] ?? 0) === 2 && trim((string) ($p['titulek'] ?? '')) !== '' && is_array($p['stavba'] ?? null);
$build = Kaleta\Builder\Build::sanitize(is_array($p['stavba'] ?? null) ? $p['stavba'] : [], true);
$manifest = Kaleta\Core\Blueprint::sanitize(json_decode((string) file_get_contents($blueprint), true));
$prepared = '-';
if ($export !== '-') {
    $state = ['soubor' => $export];
    try {
        Kaleta\Core\SiteImport::prepare($state);
        $prepared = 'prepared:' . ($state['hlavicka']['kaleta'] ?? '');
    } catch (Throwable $e) {
        $prepared = $e->getMessage();
    }
}
// what the site keeps of them: the same in both versions, or the exchange loses something
file_put_contents($out, json_encode([$build[0], $manifest[0]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo (int) $accepted, '|', count($build[1]), '|', count($manifest[1]), '|', $prepared;
PHP
  read_with() { php "$WORK/reader.php" "$@" 2>&1 || true; } # read_with <tree> <page> <blueprint> <export name in its storage/import, or -> <out>
  # from the old release: its page package imported through the admin as a hidden page with its build; both versions read the
  # package and the blueprint alike, and the new one prepares the old site's export
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; TOKEN=$(csrf)
  # the title as hex: the mysql client's own character set would garble "Úvod" in a literal and match nothing
  PACKAGE_TITLE_HEX=$(php -r 'echo bin2hex((string) (json_decode((string) file_get_contents($argv[1]), true)["titulek"] ?? ""));' -- "$WORK/stranka-from.json")
  imported_pages() { sql "SELECT COUNT(*) FROM ka_stranky WHERE HEX(titulek) = UPPER('$PACKAGE_TITLE_HEX') AND zobrazit = 0 AND stavba_koncept IS NOT NULL"; }
  PAGES_BEFORE=$(imported_pages)
  IMPORTED=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -F "_csrf=$TOKEN" -F "soubor=@$WORK/stranka-from.json;type=application/json" "$B/admin.php?module=pages&action=import")
  mkdir -p "$WORK/web/storage/import" && cp "$WORK/export-from.${EXPORT_FROM##*.}" "$WORK/web/storage/import/upd-from.${EXPORT_FROM##*.}"
  # "edit" when the import redirected to the page's editor, else the address it went to (a function: bash 3.2 cannot parse
  # a case pattern's ")" inside $( ))
  edit_or_url() { if [ "${1#*action=edit}" != "$1" ]; then echo edit; else echo "$1"; fi; }
  expect "NEW-6: $NEW_VERSION imports the page package of $FROM_VERSION through the admin, reads it and the blueprint of $FROM_VERSION as $FROM_VERSION does and prepares its site export" \
    "$(edit_or_url "$IMPORTED")|$(( $(imported_pages) - PAGES_BEFORE ))|$(read_with "$WORK/web" "$WORK/stranka-from.json" "$WORK/blueprint-from.json" "upd-from.${EXPORT_FROM##*.}" "$WORK/read-from-new.json")|$(read_with "$WORK/from-tree" "$WORK/stranka-from.json" "$WORK/blueprint-from.json" - "$WORK/read-from-old.json")|$(cmp -s "$WORK/read-from-new.json" "$WORK/read-from-old.json" && echo same)" \
    "edit|1|1|0|0|prepared:$FROM_VERSION|1|0|0|-|same"
  rm -rf "$WORK"/web/storage/import/upd-from.* "$WORK"/web/storage/import/kaleta-*
  # to the old release: the page package and the blueprint of the new version read alike by both, the new site export refused by
  # the old one as an export of a newer Kaleta – its own clear message
  curl -s -b "$JAR" -o "$WORK/stranka-new.json" "$B/admin.php?module=pages&action=export&id=$PACKAGE_PAGE"
  (cd "$WORK/web" && php -d display_errors=stderr -r 'require "system/bootstrap.php"; echo json_encode(Kaleta\Core\Blueprint::export(Kaleta\Core\App::boot(), "update_new", "Update new"), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);') > "$WORK/blueprint-new.json"
  EXPORT_NEW=$(cd "$WORK/web" && php -d display_errors=stderr -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); echo Kaleta\Core\SiteExport::create($app->db(), $app->settings())["soubor"];')
  cp "$WORK/web/storage/zalohy/$EXPORT_NEW" "$WORK/from-tree/storage/import/upd-new.${EXPORT_NEW##*.}"
  expect "NEW-6: $FROM_VERSION reads the page package and the blueprint of $NEW_VERSION as $NEW_VERSION does and refuses its site export as one from a newer Kaleta" \
    "$(read_with "$WORK/web" "$WORK/stranka-new.json" "$WORK/blueprint-new.json" - "$WORK/read-new-new.json")|$(read_with "$WORK/from-tree" "$WORK/stranka-new.json" "$WORK/blueprint-new.json" "upd-new.${EXPORT_NEW##*.}" "$WORK/read-new-old.json")|$(cmp -s "$WORK/read-new-new.json" "$WORK/read-new-old.json" && echo same)" \
    "1|0|0|-|1|0|0|The export comes from a newer version of Kaleta – update this site first (Settings → Backups and updates).|same"
fi

# no section with data disappeared; rights and roles untouched
# 3.61 SCOPE-5: Requests, Schedules and Notebook belong to the Claude extension – with Claude off they are hidden on purpose
CLAUDE_ON=$(sql "SELECT FIND_IN_SET('claude', hodnota) > 0 FROM ka_nastaveni WHERE promenna = 'extensions'")
SHOWN_LOST=""; for m in $SHOWN_BEFORE; do case "$m" in requests|schedules|notebook) [ "$CLAUDE_ON" = 1 ] || continue ;; esac; [ "$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=$m")" = 200 ] || SHOWN_LOST="$SHOWN_LOST $m"; done
expect "every section that answered with data before the update answers after it" "${SHOWN_LOST:- none}" " none"
expect "the roles and the rights are byte-equal, the planted rows stay" \
  "$(crm_rights)|$([ "$CRM_PLANTED" = - ] && echo - || sql "SELECT CONCAT((SELECT COUNT(*) FROM ka_contacts WHERE email = 'crm-upd@example.com'), '|', (SELECT COUNT(*) FROM ka_deals WHERE title = 'Update deal'), '|', (SELECT COUNT(*) FROM ka_role WHERE nazev = 'Sales desk'))")" "$CRM_RIGHTS|$CRM_PLANTED"
# every admin module of the new version, with all extensions on
"${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni VALUES ('extensions','novinky,poptavky,customers,pipeline,newsletter,bookings,preorders,statistika,presmerovani,asistent,jazyky,whistleblowing,claude,fleet,applications,quotes') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota)"
check "admin dashboard" /admin.php
for m in $(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; foreach (Kaleta\Admin\Kernel::MODULES as $m) { echo $m::IDENT, "\n"; }'); do check "admin $m" "/admin.php?module=$m"; done
for z in general seo analytics backups; do check "admin settings/$z" "/admin.php?module=settings&tab=$z"; done
grep -q 'name="password"' "$WORK/response" && { echo "  CHYBA  the update logged the admin out"; ERRORS=$((ERRORS+1)); } || echo "  ok     admin session survived"

if [ -z "${PACKAGE:-}" ] && [ "$MAJOR" != 1 ]; then
  NEXT_MAJOR="$((NEW_MAJOR + 1)).0.0"
  echo "== 3.15: Kaleta $NEXT_MAJOR on its own update source"
  # the updated site reads the next major's manifest next to its source: shown, but never installed by the background job –
  # not even marked security with automatic updates on
  "${MYSQL[@]}" "$DB_NAME" -e "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('tasks_token', 'update-test-token'), ('auto_updates', '1'), ('update_url', 'http://127.0.0.1:$CHANNEL_PORT/aktualizace.json') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota);
    UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache', 'update_attempt'); UPDATE ka_jobs SET last_run = NULL WHERE name = 'updates'"
  curl -s -o "$WORK/tasks.txt" "$B/ulohy?token=update-test-token"
  grep -qF "KALETA_VERSION = '$NEW_VERSION'" "$WORK/web/system/bootstrap.php" && [ "$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_attempt'")" = "" ] \
    && echo "  ok     the background job does not install Kaleta $NEXT_MAJOR (marked security, automatic updates on)" || { echo "  CHYBA  the background job touched Kaleta $NEXT_MAJOR"; grep updates "$WORK/tasks.txt" || true; ERRORS=$((ERRORS+1)); }
  check "Backups and updates after the update" "/admin.php?module=settings&tab=backups"
  grep -q 'id="major-update"' "$WORK/response" && grep -qF "Kaleta $NEXT_MAJOR" "$WORK/response" && echo "  ok     the updated site shows Kaleta $NEXT_MAJOR on its own, to install by hand" || { echo "  CHYBA  the updated site does not show Kaleta $NEXT_MAJOR"; "${MYSQL[@]}" "$DB_NAME" -N -e "SELECT promenna, LEFT(hodnota, 300) FROM ka_nastaveni WHERE promenna IN ('update_major_cache', 'update_url', 'update_channel')"; ERRORS=$((ERRORS+1)); }
fi

if [ -s "$WORK/web/storage/log/chyby.log" ]; then echo "== application error log:"; cat "$WORK/web/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); fi
if grep -qE 'Fatal|Warning|Deprecated' "$WORK/server.log"; then echo "== server log:"; grep -E 'Fatal|Warning|Deprecated' "$WORK/server.log" | head; ERRORS=$((ERRORS+1)); fi
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`"
echo; [ "$ERRORS" -eq 0 ] && echo "UPDATE FROM $FROM OK" || { echo "ERRORS: $ERRORS"; exit 1; }
