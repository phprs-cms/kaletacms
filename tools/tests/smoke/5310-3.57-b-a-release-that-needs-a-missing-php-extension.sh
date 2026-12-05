echo "== 3.57 B: a release that needs a PHP extension this server lacks – not offered, never installed, named in System status"
# A signed channel of its own (a throwaway key in system/aktualizace.pub, put back at the end): a release whose signed manifest
# needs an extension no server has, the same release with a forged list, and a package whose own bootstrap needs it.
# 4.0: the release is N.99.90 of the running major N (RUN_MAJOR, bootstrap.sh) – newer than the running version
S7B_PORT=$((PORT + 49)); S7B_V="$RUN_MAJOR.99.90"; S7B_DIR="$WORK/kanal357"; mkdir -p "$S7B_DIR"
cp "$WORK/web/system/aktualizace.pub" "$WORK/aktualizace357.pub"
S7B_SAVED=$(sq "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) SEPARATOR '\n') FROM ka_nastaveni WHERE promenna IN ('update_url', 'update_channel')")
cat > "$WORK/vydani357.php" <<'PHP'
<?php
[$site, $dir, $port, $version] = [$argv[1], $argv[2], $argv[3], $argv[4]];
require $site . '/system/bootstrap.php';
$pair = sodium_crypto_sign_keypair();
$sk = sodium_crypto_sign_secretkey($pair);
file_put_contents($site . '/system/aktualizace.pub', base64_encode(sodium_crypto_sign_publickey($pair)) . " test357\n");
$bootstrap = (string) preg_replace("/const KALETA_VERSION = '[^']*';/", "const KALETA_VERSION = '$version';", (string) file_get_contents($site . '/system/bootstrap.php'));
$needs = (string) preg_replace("/const KALETA_REQUIRED_EXTENSIONS = \[/", "const KALETA_REQUIRED_EXTENSIONS = ['no_such_ext_357', ", $bootstrap);
$zip = new ZipArchive();
$zip->open($dir . '/e.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('image/test-ext357.txt', "needs an extension\n");
$zip->addFromString('system/bootstrap.php', $needs);
$zip->addFromString('index.php', (string) file_get_contents($site . '/index.php'));
$zip->close();
$base = ['verze' => $version, 'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/e.zip", 'sha256' => hash_file('sha256', $dir . '/e.zip'), 'min_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'zmeny' => ['test'], 'kanal' => 'latest'];
// the manifest says so (signed, v3): nothing is offered
$signed = Kaleta\Core\Signature::signManifest($base + ['rozsireni' => ['required' => ['pdo_mysql', 'no_such_ext_357'], 'recommended' => ['also_missing_357']]], $sk);
file_put_contents($dir . '/needs.json', json_encode($signed));
// the list changed after signing: v3 no longer holds – the manifest is refused
file_put_contents($dir . '/forged.json', json_encode(['rozsireni' => ['required' => [], 'recommended' => []]] + $signed));
// the manifest states no extensions, the package does: refused at installation before a file is written
file_put_contents($dir . '/package.json', json_encode(Kaleta\Core\Signature::signManifest($base, $sk)));
// only a recommended extension missing: offered, System status says what the new version will do without it
file_put_contents($dir . '/recommended.json', json_encode(Kaleta\Core\Signature::signManifest($base + ['rozsireni' => ['required' => ['pdo_mysql'], 'recommended' => ['also_missing_357']]], $sk)));
PHP
php "$WORK/vydani357.php" "$WORK/web" "$S7B_DIR" "$S7B_PORT" "$S7B_V"
(cd "$S7B_DIR" && exec php -S "127.0.0.1:$S7B_PORT" > /dev/null 2>&1) & S7B_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$S7B_PORT/needs.json" && break; sleep 0.2; done
s7b_source() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('update_url', 'http://127.0.0.1:$S7B_PORT/$1'), ('update_channel', 'latest'), ('update_cache', ''), ('update_seen', '')" > /dev/null; }

s7b_source needs.json
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
expect "3.57 B2: a release whose signed list needs a missing extension is not offered – Backups names the extension" \
  "$(grep -c "Verze $S7B_V potřebuje rozšíření PHP no_such_ext_357, které tento server nemá" "$WORK/response")/$(grep -c "value=\"$S7B_V\"" "$WORK/response")" "1/0"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/s357-status.html" "$B/admin.php?module=status"
expect "3.57 B3: System status – the Updates row and the row of the offered version's extensions say what is missing" \
  "$(grep -c "verze $S7B_V potřebuje rozšíření PHP no_such_ext_357" "$WORK/s357-status.html" | sed 's/^[1-9][0-9]*$/yes/')/$(grep -c "Rozšíření PHP verze $S7B_V" "$WORK/s357-status.html" | sed 's/^[1-9][0-9]*$/yes/')/$(grep -c 'Rozšíření zip' "$WORK/s357-status.html" | sed 's/^[1-9][0-9]*$/yes/')" "yes/yes/yes"
mcp get_health '{}' > "$WORK/response"
expect "3.57 B3: get_health names the version as available and the problem" "$(grep -c "$S7B_V" "$WORK/response" | sed 's/^[1-9][0-9]*$/yes/')/$(grep -c 'no_such_ext_357' "$WORK/response" | sed 's/^[1-9][0-9]*$/yes/')" "yes/yes"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$(csrf)" -d "verze=$S7B_V"
expect "3.57 B2: install() refuses it too (the signed list), nothing written" "$([ -f "$WORK/web/image/test-ext357.txt" ] && echo written || echo none)/$(grep -c 'Nic se nenainstalovalo' "$WORK/response")" "none/1"

s7b_source forged.json
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
expect "3.57 B2: a list changed after signing refuses the whole manifest – nothing offered" \
  "$(grep -c 'Informace o aktualizaci není podepsaná vydavatelem Kalety' "$WORK/response")/$(grep -c "value=\"$S7B_V\"" "$WORK/response")" "1/0"

s7b_source package.json
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
S7B_OFFERED=$(grep -c "value=\"$S7B_V\"" "$WORK/response")
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$(csrf)" -d "verze=$S7B_V"
expect "3.57 B2: a manifest without the list offers it, but the package's own list refuses the installation before a file is written" \
  "$S7B_OFFERED/$([ -f "$WORK/web/image/test-ext357.txt" ] && echo written || echo none)/$(grep -c 'potřebuje rozšíření PHP no_such_ext_357' "$WORK/response")/$([ -f "$WORK/web/storage/udrzba.lock" ] && echo maintenance || echo live)" "1/none/1/live"

s7b_source recommended.json
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
S7B_OFFERED=$(grep -c "value=\"$S7B_V\"" "$WORK/response")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/s357-status.html" "$B/admin.php?module=status"
expect "3.57 B3: only a recommended extension missing – offered, and System status says the new version runs without it" \
  "$S7B_OFFERED/$(grep -c 'používá také also_missing_357' "$WORK/s357-status.html")" "1/1"

kill "$S7B_PID" 2>/dev/null || true; await_pids "$S7B_PID" 2>/dev/null || true
cp "$WORK/aktualizace357.pub" "$WORK/web/system/aktualizace.pub"; rm -rf "$S7B_DIR" "$WORK/vydani357.php" "$WORK/aktualizace357.pub"
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('update_url', 'update_channel'); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_seen')" > /dev/null
printf '%s\n' "$S7B_SAVED" | while IFS='=' read -r k v; do [ -n "$k" ] && sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('$k', '$(printf '%s' "$v" | sed "s/'/''/g")')" > /dev/null; done
