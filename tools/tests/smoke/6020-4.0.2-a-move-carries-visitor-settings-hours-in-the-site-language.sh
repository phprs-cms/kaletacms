echo "== 4.0.2: a site move carries the cookie bar and the accessibility toolbar, not the measuring; opening hours in the site's language"
# A second site of its own (web333 and the s3_ helpers of lib.sh): a Slovak site with its settings is exported, installed again
# empty and the export imported through the administration.
S3_PORT=$((PORT + 5)); S3="http://127.0.0.1:$S3_PORT"; S3_DB="${DB_NAME}_s333"; S3_JAR="$WORK/cookies-s333.txt"; S3_TOKEN="kaleta_$(printf 'c%.0s' $(seq 1 48))"
[ -d "$WORK/web333" ] || { mkdir "$WORK/web333"; (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web333"); }
mkdir -p "$WORK/web333/media" "$WORK/web333/storage/log" "$WORK/web333/storage/cache" "$WORK/web333/storage/import"; rm -f "$WORK/web333/storage/log/chyby.log"
M402_HOURS='Po–Pi 8:00–17:00\nŠt 18–20\nNe zatvorené'
m402_setting() { s3q "SELECT COALESCE((SELECT hodnota FROM ka_nastaveni WHERE promenna = '$1'), '-')"; }
m402_days() { curl -s "$S3/" | php -r 'preg_match_all("/<script type=\"application\/ld\+json\"[^>]*>(.*?)<\/script>/s", stream_get_contents(STDIN), $m); $days = [];
  array_walk_recursive($m[1], function ($json) use (&$days) { foreach (json_decode($json, true)["@graph"] ?? [] as $n) { foreach ($n["openingHoursSpecification"] ?? [] as $h) { $days[] = implode("+", array_map(fn ($d) => substr($d, 0, 2), (array) $h["dayOfWeek"])) . " " . $h["opens"]; } } }); echo implode(",", $days);'; }

s3_install firemni
s3mcp update_settings "{\"settings\":{\"company_hours\":\"$M402_HOURS\"}}" > "$WORK/response"
expect "4.0.2 hours: a Czech site still refuses the Slovak day names" "$(m402_setting company_hours)" "-"
s3q "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('site_language', 'sk'), ('company_type', 'Store'), ('cookies_mode', 'zadna'), ('cookies_log', '0'), ('cookies_log_months', '24'), ('lead_attribution', '1'), ('accessibility_toolbar', '1'),
  ('ga4_id', 'G-LIVE6020'), ('gtm_id', 'GTM-LIVE620'), ('plausible_domain', 'live6020.example'), ('head_code', '<script>live6020()</script>'), ('marketing_code', '<script>live6020()</script>'), ('site_email', 'live6020@example.com');
  UPDATE ka_stranky SET kod_hlavicky = '<script>live6020()</script>'"
s3mcp update_settings "{\"settings\":{\"company_hours\":\"$M402_HOURS\"}}" > "$WORK/response"
expect "4.0.2 hours: update_settings takes them on a Slovak site, the structured data has the right days (Št = Thursday)" "$(m402_days)" "Mo+Tu+We+Th+Fr 08:00,Th 18:00"
curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=business"
M402_FORM=$(curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -w '%{http_code}' -X POST "$S3/admin.php?module=business&action=save" -d "_csrf=$(csrf)" -d tab=company -d zalozka=company -d company_type=Store --data-urlencode "company_hours=Po–Štvrtok 9–16")
expect "4.0.2 hours: the form of Business details takes them too" "$M402_FORM|$(m402_days)" "302|Mo+Tu+We+Th 09:00"
s3mcp update_settings "{\"settings\":{\"company_hours\":\"$M402_HOURS\"}}" > /dev/null

M402_EXPORT=$(cd "$WORK/web333" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); echo Kaleta\Core\SiteExport::create($app->db(), $app->settings())["soubor"];')
unzip -p "$WORK/web333/storage/zalohy/$M402_EXPORT" obsah.json > "$WORK/obsah6020.json"
expect "4.0.2 move: the settings of the export hold the cookie bar and the toolbar, no analytics ID, no code and no site e-mail" \
  "$(php -r '$s = json_decode(file_get_contents($argv[1]), true)["settings"]; echo implode(",", array_map(fn ($k) => $s[$k] ?? "-", ["cookies_mode", "cookies_log", "cookies_log_months", "lead_attribution", "accessibility_toolbar"])), "|", preg_match_all("/live6020|LIVE6/", json_encode($s));' "$WORK/obsah6020.json")" "zadna,0,24,1,1|0"
mv "$WORK/web333/storage/zalohy/$M402_EXPORT" "$WORK/presun6020.zip"

s3_install export
curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=transfer"
M402_LOCATION=$(curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -w '%{redirect_url}' -X POST "$S3/admin.php?module=transfer&action=upload" -F "_csrf=$(csrf)" -F "soubor=@$WORK/presun6020.zip;type=application/zip")
M402_FILE=$(printf '%s' "$M402_LOCATION" | sed 's/.*file=//')
curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$M402_LOCATION"
curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -X POST "$S3/admin.php?module=transfer&action=kaleta_run" -d "_csrf=$(csrf)" -d "soubor=$M402_FILE" -d potvrzeni=1
for i in $(seq 1 40); do
  curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" -X POST "$S3/admin.php?module=transfer&action=kaleta" -d "_csrf=$(csrf)" -d "soubor=$M402_FILE"
  grep -q 'data-auto-odeslat' "$WORK/response" || break
done
expect "4.0.2 move: the result names what an export never carries, with links to the screens" \
  "$(grep -c 'id="import-not-carried"' "$WORK/response" || true)|$(grep -c 'aby kopie webu nikdy neměřila' "$WORK/response" || true)|$(sed -n '/id="import-not-carried"/,/<\/div>/p' "$WORK/response" | grep -o 'tab=[a-z]*"' | sort -u | tr -d '\n')" '1|1|tab=analytics"tab=cookies"tab=general"tab=mail"tab=seo"'
expect "4.0.2 move: the new site has the cookie bar, the consent log, lead attribution and the toolbar of the old one" \
  "$(for k in cookies_mode cookies_log cookies_log_months lead_attribution accessibility_toolbar site_language; do printf '%s,' "$(m402_setting $k)"; done)" "zadna,0,24,1,1,sk,"
expect "4.0.2 move: and nothing that measures into the account of the live site" "$(s3q "SELECT COUNT(*) FROM ka_nastaveni WHERE hodnota LIKE '%live6%'")|$(s3q "SELECT COUNT(*) FROM ka_stranky WHERE kod_hlavicky LIKE '%live6%'")|$(curl -s "$S3/" | grep -ci 'live6' || true)" "0|0|0"
expect "4.0.2 move: the opening hours in Slovak came along (checked with the language of the export) and the toolbar is on the page" "$(m402_days)|$(curl -s "$S3/" | grep -c 'id="ka-pristupnost\|ka-pristupnost' | sed 's/^[1-9][0-9]*$/yes/')" "Mo+Tu+We+Th+Fr 08:00,Th 18:00|yes"
# last: the site changes its language, the Slovak day names stay
curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=business"
expect "4.0.2 hours: Business details have no warning while the site understands them" "$(grep -c 'id="hours-not-understood"' "$WORK/response" || true)" 0
curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=settings&tab=languages"
M402_TEXT='Web nerozumí názvům dnů v otevírací době'
curl -s -L -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=settings&action=save" --data-urlencode "_csrf=$(csrf)" -d tab=languages -d site_language=en
expect "4.0.2 hours: after a change of the site language the administrator reads that the day names are not understood" "$(m402_setting site_language)|$(grep -c "$M402_TEXT" "$WORK/response" || true)|$(m402_days)" "en|1|"
curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=business"
expect "4.0.2 hours: and Business details say it until they are written again" "$(grep -c 'id="hours-not-understood"' "$WORK/response" || true)" 1
[ -s "$WORK/web333/storage/log/chyby.log" ] && { echo "  CHYBA  errors on the second site:"; cat "$WORK/web333/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); }
kill "$S3_PID" 2>/dev/null || true; wait "$S3_PID" 2>/dev/null || true; S3_PID=; "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S3_DB\`"
