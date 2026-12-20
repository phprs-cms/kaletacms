echo "== 4.1.7: a visitor who comes while a change is being saved never leaves the old page in the cache"
S7043_CACHE=$(setting_stored page_cache); setting page_cache 1
mcp create_page '{"title":"Strana S7043","slug":"strana-s7043","content":"<p>Stary text</p>","visible":true}' > "$WORK/response"; S7043_ID=$(mcp_value id)
# a second server on the same folder: the test server answers one request at a time
S7043_PORT=$((PORT + 57)); (cd "$WORK/web" && exec php -S "127.0.0.1:$S7043_PORT" system/dev-router.php > /dev/null 2>&1) & S7043_SERVER=$!
s7043_text() { curl -s --retry 5 --retry-connrefused "http://127.0.0.1:$S7043_PORT/strana-s7043" | grep -o '[A-Z][a-z]* text' | head -1 || true; }
# the save takes three seconds in the database; the visitor comes in the second one and gets the old page
sq "CREATE TRIGGER ka_s7043 BEFORE UPDATE ON ka_stranky FOR EACH ROW SET @s7043 = SLEEP(IF(NEW.ids = $S7043_ID, 3, 0))" > /dev/null
S7043_TOKEN=$(curl -s -b "$JAR" -c "$JAR" "$B/admin.php?module=pages&action=edit&ids=$S7043_ID" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
cp "$JAR" "$WORK/s7043.jar"
curl -s -b "$WORK/s7043.jar" -o /dev/null -X POST "$B/admin.php?module=pages&action=save" -d "_csrf=$S7043_TOKEN" -d "ids=$S7043_ID" -d 'titulek=Strana S7043' -d seo_link=strana-s7043 -d zobrazit=1 -d 'text=<p>Novy text</p>' & S7043_PID=$!
sleep 1.5; S7043_MEANWHILE=$(s7043_text); wait "$S7043_PID" || true
sq "DROP TRIGGER IF EXISTS ka_s7043" > /dev/null
expect "4.1.7: (the visitor came during the save)" "$S7043_MEANWHILE" "Stary text"
expect "4.1.7: after the save everyone gets the new text" "$(s7043_text)" "Novy text"
# the other order: the page was read before the change and written after it – the cache was cleared after the visit started
s7043_kept() { curl -s -D - -o /dev/null "$B/strana-s7043" > /dev/null; curl -s -D - -o /dev/null "$B/strana-s7043" | grep -ci '^x-cache: kaleta' || true; }
rm -f "$WORK"/web/storage/cache/stranky/*.html; php -r 'file_put_contents($argv[1], time() + 30);' "$WORK/web/storage/cache/stranky/vycisteno"
expect "4.1.7: a page whose visit started before the last clearing is shown but not kept" "$(s7043_kept)" "0"
php -r 'file_put_contents($argv[1], time() - 5);' "$WORK/web/storage/cache/stranky/vycisteno"
expect "4.1.7: a later visit is kept again" "$(s7043_kept)" "1"
mcp trash_page "{\"id\":$S7043_ID}" > /dev/null; setting page_cache "$S7043_CACHE"; rm -f "$WORK/s7043.jar"; kill "$S7043_SERVER" 2>/dev/null || true
