echo "== 4.3.3: after Send to Claude a button copies a sentence about the request and opens Claude – unless a scheduled run picks requests up"
s7410_send() { admin_page "" > /dev/null; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=requests&action=save" -d "_csrf=$(csrf)" -d quick=1 -d from=dashboard --data-urlencode "text=$1"; sq "SELECT MAX(id) FROM ka_requests"; }
# the state of the connection is the section's own: one token of Claude (called a minute ago) and no scheduled run of requests
sq "DROP TABLE IF EXISTS ka_tokens_7410; CREATE TABLE ka_tokens_7410 AS SELECT * FROM ka_api_tokeny; DELETE FROM ka_api_tokeny" > /dev/null
S7410_OFF=$(sq "SELECT COALESCE(GROUP_CONCAT(id), 0) FROM ka_agent_schedules WHERE active = 1 AND task = 'requests'"); sq "UPDATE ka_agent_schedules SET active = 0 WHERE id IN ($S7410_OFF)" > /dev/null
S7410_TOKEN=$(api_token a "$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")" "Claude 7410" full); sq "UPDATE ka_api_tokeny SET pouzit = '$(site_time '-1 minute')' WHERE nazev = 'Claude 7410'" > /dev/null
S7410_A=$(s7410_send "S7410 zavřeno o svátcích."); admin_page "" > /dev/null
grep 'class="hlaska hlaska-ok"' "$WORK/response" > "$WORK/s7410" || true
expect "4.3.3 sent: the green message has the button to Claude and the sentence names the number, the title and the site" \
  "$(grep -c "data-open-claude=\"#claude-request-$S7410_A\"" "$WORK/s7410")|$(grep -c 'href="https://claude.ai/new"' "$WORK/s7410")|$(grep -o "id=\"claude-request-$S7410_A\">[^<]*" "$WORK/response" | grep "#$S7410_A\|č. $S7410_A" | grep 'S7410 zavřeno' | grep -c "$B")" "1|1|1"
admin_page "" > /dev/null; expect "4.3.3 sent: the button goes with the message; the box keeps its own copy for a text nobody saved" "$(grep -c 'data-open-claude' "$WORK/response" || true)|$(grep -c 'data-ask-claude-copy' "$WORK/response")" "0|1"
admin_page "module=requests&action=detail&id=$S7410_A" > /dev/null
expect "4.3.3 sent: a new request offers it too and says who picks it up" "$(grep -c "data-open-claude=\"#claude-request-$S7410_A\"" "$WORK/response")|$(grep -c 'claude-upozorneni' "$WORK/response")" "1|1"
# a title with markup stays text
S7410_X=$(s7410_send "S7410 <b>tučně</b> & \"uvozovky\""); admin_page "" > /dev/null; expect "4.3.3 sent: a title with markup is escaped in the message" "$(grep -c 'S7410 &lt;b&gt;tučně&lt;/b&gt; &amp; &quot;uvozovky&quot;' "$WORK/response" | sed 's/^[1-9][0-9]*$/yes/')|$(grep -c 'S7410 <b>' "$WORK/response" || true)" "yes|0"
mcp_as "$S7410_TOKEN" update_request "{\"id\":$S7410_A,\"status\":\"in_progress\"}" > /dev/null; admin_page "module=requests&action=detail&id=$S7410_A" > /dev/null
expect "4.3.3 sent: a request Claude works on has no such button" "$(sq "SELECT status FROM ka_requests WHERE id = $S7410_A")|$(grep -c 'data-open-claude' "$WORK/response" || true)" "in_progress|0"
# a scheduled run picks the requests up: no button, the message and the request say when
sq "INSERT INTO ka_agent_schedules (name, task, text, cadence, day, time, active, next_due, created_at) VALUES ('S7410', 'requests', '', 'daily', 1, '07:00', 1, '$(site_time '+1 day' 'Y-m-d 07:00:00')', '$(site_time)')" > /dev/null
S7410_B=$(s7410_send "S7410 druhý."); admin_page "" > /dev/null
expect "4.3.3 scheduled run: the message says when the run picks the request up and leads nowhere else" "$(grep -c 'data-open-claude' "$WORK/response" || true)|$(grep 'class="hlaska hlaska-ok"' "$WORK/response" | grep -c '7:00')" "0|1"
admin_page "module=requests&action=detail&id=$S7410_B" > /dev/null; expect "4.3.3 scheduled run: the new request says the same" "$(grep -c 'data-open-claude' "$WORK/response" || true)|$(grep -v '<time ' "$WORK/response" | grep 'class="smltxt' | grep -c "$(site_time '+1 day' 'Y').* 0*7:00")" "0|1"
# the run does not run: the request waits, so the way to Claude is back
sq "INSERT INTO ka_agent_runs (schedule_id, due_at, finished_at, status) SELECT id, '$(site_time '-2 hours')', '$(site_time '-1 hour')', 'missed' FROM ka_agent_schedules WHERE name = 'S7410'" > /dev/null
admin_page "module=requests&action=detail&id=$S7410_B" > /dev/null; expect "4.3.3 a stopped run: the button is offered" "$(grep -c 'data-open-claude' "$WORK/response" || true)" "1"
# no connection: Claude would not reach the site, so nothing leads there
sq "DELETE FROM ka_agent_runs WHERE schedule_id IN (SELECT id FROM ka_agent_schedules WHERE name = 'S7410'); DELETE FROM ka_agent_schedules WHERE name = 'S7410'; DELETE FROM ka_api_tokeny WHERE nazev = 'Claude 7410'" > /dev/null
admin_page "module=requests&action=detail&id=$S7410_B" > /dev/null; expect "4.3.3 no connection: no button" "$(grep -c 'data-open-claude' "$WORK/response" || true)|$(grep -c 'hlaska-varovani claude-upozorneni' "$WORK/response")" "0|1"
sq "DELETE FROM ka_requests WHERE title LIKE 'S7410%'; INSERT INTO ka_api_tokeny SELECT * FROM ka_tokens_7410; DROP TABLE ka_tokens_7410; UPDATE ka_agent_schedules SET active = 1 WHERE id IN ($S7410_OFF)" > /dev/null
