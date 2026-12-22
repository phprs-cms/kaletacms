echo "== 4.2: the Connect Claude card can be put away; the header is red only after a connection was lost"
t7205_get() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php"; }
t7205_state() { t7205_get; printf '%s|%s|%s|%s' "$(grep -o 'claude-stav claude-stav-[a-z]*' "$WORK/response" | sed 's/.*-//')" "$(grep -c 'id="pripojit-claude"' "$WORK/response" || true)" \
  "$(grep -c 'id="ask-claude-nadpis"' "$WORK/response" || true)" "$(grep -c '<li class=""><a href="[^"]*module=claude_settings#how-to-connect"' "$WORK/response" || true)"; } # the header | the card | Ask Claude | the step still to do
features novinky,poptavky,presmerovani,claude
T7205_KEYS="'claude_connect_hidden', 'claude_first_used', 'first_steps_hidden'"
sq "DROP TABLE IF EXISTS ka_t7205_t, ka_t7205_s, ka_t7205_r; CREATE TABLE ka_t7205_t AS SELECT * FROM ka_api_tokeny; CREATE TABLE ka_t7205_r AS SELECT * FROM ka_oauth_rotated; CREATE TABLE ka_t7205_s AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T7205_KEYS);
  DELETE FROM ka_api_tokeny; DELETE FROM ka_oauth_rotated; DELETE FROM ka_nastaveni WHERE promenna IN ($T7205_KEYS)" > /dev/null
expect "4.2: a site Claude never called – a calm header, the card, no Ask Claude box, no second mention in First steps" "$(t7205_state)" "new|1|0|0"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?action=hide_first_steps" -d list=claude
expect "4.2: Not now without the CSRF token does nothing" "$(t7205_state)" "new|1|0|0"
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, potvrzeno) VALUES ('t7205', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")', 'T 7205', 't7205@example.cz', 1, '$(site_time)')" > /dev/null
T7205_JAR="$WORK/jar7205"; rm -f "$T7205_JAR"; curl -s -b "$T7205_JAR" -c "$T7205_JAR" -o "$WORK/response2" "$B/admin.php"
curl -s -b "$T7205_JAR" -c "$T7205_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf_of "$WORK/response2")" -d user=t7205 --data-urlencode "password=$PASSWORD"
curl -s -b "$T7205_JAR" -c "$T7205_JAR" -o "$WORK/response2" "$B/admin.php"
T7205_SEES="$(grep -c 'action=logout' "$WORK/response2" | sed 's/^[1-9].*/in/')|$(grep -c 'name="list" value="claude"' "$WORK/response2" || true)"
curl -s -b "$T7205_JAR" -c "$T7205_JAR" -o /dev/null -X POST "$B/admin.php?action=hide_first_steps" -d "_csrf=$(csrf_of "$WORK/response2")" -d list=claude
expect "4.2: an editor has no Not now and cannot hide the card for everyone" "$T7205_SEES|$(sq "SELECT COUNT(*) FROM ka_nastaveni WHERE promenna = 'claude_connect_hidden' AND hodnota = '1'")" "in|0|0"
sq "DELETE FROM ka_uzivatele WHERE user = 't7205'" > /dev/null
t7205_get
expect "4.2: the administrator has Not now" "$(grep -c 'name="list" value="claude"' "$WORK/response")" "1"
expect "4.2: Not now goes back to the dashboard" "$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?action=hide_first_steps" -d "_csrf=$(csrf_of "$WORK/response")" -d list=claude)" "302|$B/admin.php"
expect "4.2: … the card is gone and First steps keep the step to connect Claude" "$(t7205_state)" "new|0|0|1"
check "4.2: … Claude settings still explain how to connect" 200 "/admin.php?module=claude_settings" 'id="how-to-connect"'
sq "INSERT INTO ka_api_tokeny (idu, nazev, druh, otisk, vytvoren, pouzit) SELECT idu, 't7205', 'token', SHA2('t7205', 256), '$(site_time)', '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
expect "4.2: once Claude is connected, Ask Claude is there" "$(t7205_state | cut -d'|' -f1-3)" "active|0|1"
sq "DELETE FROM ka_api_tokeny; UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'claude_connect_hidden'" > /dev/null
expect "4.2: a connection that was used and then revoked is a loss – the red header and the card" "$(t7205_state | cut -d'|' -f1-3)" "none|1|0"
sq "DELETE FROM ka_api_tokeny; INSERT INTO ka_api_tokeny SELECT * FROM ka_t7205_t; INSERT INTO ka_oauth_rotated SELECT * FROM ka_t7205_r; DELETE FROM ka_nastaveni WHERE promenna IN ($T7205_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t7205_s; DROP TABLE ka_t7205_t, ka_t7205_r, ka_t7205_s" > /dev/null
