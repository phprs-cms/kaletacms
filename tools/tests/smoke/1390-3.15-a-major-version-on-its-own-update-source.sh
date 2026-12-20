echo "== 3.15: a major version on its own update source ($UPD_NEXT_FILE), never with the regular updates"
major_source() { sq "INSERT INTO ka_nastaveni VALUES ('update_url','http://127.0.0.1:$CHANNEL_PORT/$1/aktualizace.json'), ('update_channel', 'latest') ON DUPLICATE KEY UPDATE hodnota=VALUES(hodnota);
  UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache', 'update_attempt')" > /dev/null; }
# A: the line has N.99.10, the next major (N+1).0.0 (marked security): both are shown, the major cannot be started before N.99.10
major_source velka; backups_page
contains -F "value=\"${UPD_V10}\"" "$WORK/response" && contains -F 'id="major-update"' "$WORK/response" && contains -F "Je k dispozici Kaleta ${UPD_NEXT_V}" "$WORK/response" && contains -F 'Tables renamed to their English names' "$WORK/response" \
  && ! contains -F "module=status#ready-$UPD_NEXT" "$WORK/response" && contains -F "Nejdřív nainstalujte verzi ${UPD_V10}" "$WORK/response" && ! contains -F 'action=update_major' "$WORK/response" \
  && echo "  ok     3.15: Backups and updates offers ${UPD_V10} and shows Kaleta ${UPD_NEXT_V} on its own (no Ready for 4.0 since 3.39), not installable before ${UPD_V10}" || { echo "  CHYBA  3.15: the major version on Backups and updates"; ERRORS=$((ERRORS+1)); }
check "3.15: System status shows Kaleta ${UPD_NEXT_V} is available" 200 "/admin.php?module=status" "Je k dispozici Kaleta ${UPD_NEXT_V}"
mcp get_health '{}' > "$WORK/response"
expect "3.15: get_health says the line offers ${UPD_V10} and the next major ${UPD_NEXT_V}" "$(mcp_value update available)|$(mcp_value update major_available)" "${UPD_V10}|${UPD_NEXT_V}"
# B: the background job with automatic security updates on: (N+1).0.0 is marked security, but a major version never installs by itself
sq "INSERT INTO ka_nastaveni VALUES ('auto_updates', '1') ON DUPLICATE KEY UPDATE hodnota = '1'; UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache', 'update_attempt'); UPDATE ka_jobs SET last_run = NULL WHERE name = 'updates'" > /dev/null
curl -s -o "$WORK/tasks.txt" "$B/ulohy?token=testtoken123"
expect "3.15: the background job looks up ${UPD_NEXT_V} but never installs it, even marked security with automatic updates on" \
  "$([ -f "$WORK/web/image/test-aktualizace4.txt" ] && echo installed || echo kept)|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.manifest.verze')) FROM ka_nastaveni WHERE promenna = 'update_major_cache'")|$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_attempt'")|$(grep -o 'updates: [^,]*' "$WORK/tasks.txt" | head -1)" \
  "kept|${UPD_NEXT_V}||updates: version ${UPD_V10} available"
sq "UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'auto_updates'" > /dev/null
# C: (N+1).0.0 at the regular address (a wrong upload): nothing is offered, and the regular update refuses it (defence in depth)
major_source velka3; backups_page
! contains -F "value=\"${UPD_NEXT_V}\"" "$WORK/response" && ! contains -F 'id="major-update"' "$WORK/response" && echo "  ok     3.15: a major version at aktualizace.json is not offered" || { echo "  CHYBA  3.15: a major version offered as a regular update"; ERRORS=$((ERRORS+1)); }
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update" -d "_csrf=$TOKEN" -d verze=${UPD_NEXT_V}
[ ! -f "$WORK/web/image/test-aktualizace4.txt" ] && contains -F "Verze ${UPD_NEXT_V} je nová hlavní verze Kalety" "$WORK/response" && echo "  ok     3.15: the regular update refuses a manifest of another major version" || { echo "  CHYBA  3.15: the regular update installed or did not explain a major version"; ERRORS=$((ERRORS+1)); }
# E (N315-3): the check of the site's own line fails – it cannot say this is the newest 3.x, so (N+1).0.0 cannot be started (fails closed)
major_source velka4; backups_page
contains -F 'id="major-update"' "$WORK/response" && ! contains -F 'action=update_major' "$WORK/response" && contains -F "Kaleta nemohla ověřit, že na webu běží nejnovější vydání $UPD_MAJOR.x" "$WORK/response" \
  && echo "  ok     3.15 (N315-3): with the line's source failing, Kaleta ${UPD_NEXT_V} is shown but cannot be started" || { echo "  CHYBA  3.15 (N315-3): the major update offered without a confirmed newest 3.x"; ERRORS=$((ERRORS+1)); }
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update_major" -d "_csrf=$TOKEN" -d verze=${UPD_NEXT_V} -d precteno=1
[ ! -f "$WORK/web/image/test-aktualizace4.txt" ] && contains -F "Kaleta nemohla ověřit, že na webu běží nejnovější vydání $UPD_MAJOR.x" "$WORK/response" \
  && echo "  ok     3.15 (N315-3): a POST refuses the major update while the line's source fails" || { echo "  CHYBA  3.15 (N315-3): the major update ran without a confirmed newest 3.x"; ERRORS=$((ERRORS+1)); }
# F (3.60, CORE-2/NEW-4): the newest 3.x, but an import in progress (a WordPress import in its phase "import") – Kaleta (N+1).0.0 is
# shown with the reason and cannot be started, also by a POST; the administrator finishes or cancels it, and the button is back
major_source velka2
mkdir -p "$WORK/web/storage/import"; printf '{"soubor":"g360.xml","faze":"import","pozice":0,"celkem":3}' > "$WORK/web/storage/import/stav-0000000000001390.json"
backups_page
contains -F 'id="major-update"' "$WORK/response" && ! contains -F 'action=update_major' "$WORK/response" && contains -F 'Import do tohoto webu neskončil' "$WORK/response" \
  && echo "  ok     3.60: with an import in progress, Kaleta ${UPD_NEXT_V} is shown with the reason and cannot be started" || { echo "  CHYBA  3.60: the major update offered while an import is in progress"; ERRORS=$((ERRORS+1)); }
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update_major" -d "_csrf=$TOKEN" -d verze=${UPD_NEXT_V} -d precteno=1
[ ! -f "$WORK/web/image/test-aktualizace4.txt" ] && contains -F 'Import do tohoto webu neskončil' "$WORK/response" \
  && echo "  ok     3.60: a POST refuses the major update while an import is in progress" || { echo "  CHYBA  3.60: the major update ran during an import"; ERRORS=$((ERRORS+1)); }
rm -f "$WORK/web/storage/import/stav-0000000000001390.json"
# D: the site runs the newest 3.x – the administrator installs (N+1).0.0: only with the confirmation, and only after a fresh backup
backups_page
contains -F 'action=update_major' "$WORK/response" && contains -F 'name="precteno"' "$WORK/response" && echo "  ok     3.15: on the newest 3.x the major update can be started (with a confirmation)" || { echo "  CHYBA  3.15: no major update button"; { grep -o '<p class="napoveda">[^<]*' "$WORK/response" || true; } | head -3; ERRORS=$((ERRORS+1)); }
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update_major" -d "_csrf=$TOKEN" -d verze=${UPD_NEXT_V}
[ ! -f "$WORK/web/image/test-aktualizace4.txt" ] && contains -F 'Potvrďte, že jste si přečetli' "$WORK/response" && echo "  ok     3.15: without the confirmation nothing installs" || { echo "  CHYBA  3.15: the major update ran without the confirmation"; ERRORS=$((ERRORS+1)); }
sleep 1; touch "$WORK/before-major"
# N3261-1: the light background jobs are due after this answer (Notifications::afterAdminResponse, once a minute) – they used
# to run in the process that installed (N+1).0.0, with the old version's code, and overwrite the new line's update information
# with the 3.x manifest (flaky in CI: only when no other request had run them in the minute before)
background_jobs due
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=update_major" -d "_csrf=$TOKEN" -d verze=${UPD_NEXT_V} -d precteno=1
MAJOR_BACKUP=$(find "$WORK/web/storage/zalohy" -name '*predaktualizaci*' -newer "$WORK/before-major" | head -1)
expect "3.15: the administrator installs ${UPD_NEXT_V} – after a new backup, recorded, and the site knows its new line" \
  "$([ -f "$WORK/web/image/test-aktualizace4.txt" ] && echo installed)|$(grep -o "KALETA_VERSION = '[^']*'" "$WORK/web/system/bootstrap.php")|$([ -n "$MAJOR_BACKUP" ] && echo backup)|$(sq "SELECT COUNT(*) FROM ka_events WHERE type = 'update.applied' AND data LIKE '%${UPD_NEXT_V}%'")|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(hodnota, '\$.manifest.verze')) FROM ka_nastaveni WHERE promenna = 'update_cache'")" \
  "installed|KALETA_VERSION = '${UPD_NEXT_V}'|backup|1|${UPD_NEXT_V}"
contains -F "$(basename "${MAJOR_BACKUP:-none}")" "$WORK/response" && echo "  ok     3.15: the message names the backup made before the major update" || { echo "  CHYBA  3.15: the message after the major update"; grep -o 'class="hlaska[^"]*"[^<]*<[^<]*' "$WORK/response" | head -3 || true; ERRORS=$((ERRORS+1)); }
# the rest of the test runs on the 3.x line again
sed -i.bak "s/const KALETA_VERSION = '${UPD_NEXT_V}';/const KALETA_VERSION = '${UPD_V9}';/" "$WORK/web/system/bootstrap.php" && rm -f "$WORK/web/system/bootstrap.php.bak"
sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_major_cache', 'update_attempt')" > /dev/null
sq "UPDATE ka_nastaveni SET hodnota = '$SITE_URL_BEFORE' WHERE promenna = 'site_url'" > /dev/null; kill "$PROBE_PID" 2>/dev/null || true
# the source goes back to the pin of the install (0040: a port nothing listens on) – an empty update_url is the real
# kaletacms.com, which every later page view would ask after the 12 hours (1 hour after a failure) of its cache
"${MYSQL[@]}" "$DB_NAME" -e "UPDATE ka_nastaveni SET hodnota = 'http://127.0.0.1:1/aktualizace.json' WHERE promenna = 'update_url'; UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'update_cache'"
kill "$CHANNEL_PID" 2>/dev/null || true

