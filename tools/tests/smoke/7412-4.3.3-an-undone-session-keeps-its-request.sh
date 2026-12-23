echo "== 4.3.3: undoing a Claude session keeps the request and its conversation, and the result speaks in names"
S7412_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
s7412_request() { sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status) VALUES ('$(site_time '-1 day')', '$(site_time '-1 day')', $S7412_ADMIN, 'S7412 $1', 'x', 'new'); SELECT LAST_INSERT_ID();"; }
s7412_page() { sq "SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, zobrazit) VALUES ('$1', '$2', 0); SELECT LAST_INSERT_ID();"; }
s7412_undo() { admin_page "module=changelog&action=sessions" > /dev/null; curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=changelog&action=undo" -d "_csrf=$(csrf)" -d "id=$1" ${2:+-d force=1}; }
s7412_row() { sq "SELECT CONCAT(status, '|', (SELECT COUNT(*) FROM ka_request_messages m WHERE m.request_id = r.id AND m.sender = 'claude' AND text <> ''), '|', (SELECT COUNT(*) FROM ka_request_messages m WHERE m.request_id = r.id AND m.sender IN ('undo', 'person'))) FROM ka_requests r WHERE id = $1"; }
s7412_state() { admin_page "module=requests&action=detail&id=$1" > /dev/null; { grep -o 'data-request-state="[a-z_]*"' "$WORK/response" || true; } | head -1 | cut -d'"' -f2; }
S7412_R=$(s7412_request "ceník"); S7412_P=$(s7412_page "S7412 Ceník" s7412-cenik); S7412_Q=$(s7412_page "S7412 Kontakt" s7412-kontakt)
claude_session_new
mcp update_request "{\"id\":$S7412_R,\"status\":\"in_progress\",\"note\":\"Beru si to.\"}" > /dev/null
mcp update_page "{\"id\":$S7412_P,\"title\":\"Price by Claude\"}" > /dev/null; mcp update_page "{\"id\":$S7412_Q,\"title\":\"Contact by Claude\"}" > /dev/null
mcp update_request "{\"id\":$S7412_R,\"status\":\"done\",\"note\":\"Ceník je hotový.\"}" > /dev/null
S7412_S=$(sq "SELECT MAX(id) FROM ka_agent_sessions"); claude_session_new
sq "UPDATE ka_stranky SET titulek = 'S7412 Kontakt od člověka' WHERE ids = $S7412_Q" > /dev/null
s7412_undo "$S7412_S"; cp "$WORK/response" "$WORK/s7412-result"
expect "4.3.3 undo: the page is back, the page a person changed stays" "$(sq "SELECT GROUP_CONCAT(titulek ORDER BY ids) FROM ka_stranky WHERE ids IN ($S7412_P, $S7412_Q)")" "S7412 Ceník,S7412 Kontakt od člověka"
expect "4.3.3 undo: Claude's notes stay, a message says the changes were taken back, the request is not open again" "$(s7412_row "$S7412_R")|$(s7412_state "$S7412_R")" "declined|2|1|undone"
expect "4.3.3 undo: the message names the person" "$(sq "SELECT m.sender_name = COALESCE(NULLIF(u.jmeno, ''), u.user) AND m.text <> '' FROM ka_request_messages m, ka_uzivatele u WHERE m.request_id = $S7412_R AND m.sender = 'undo' AND u.idu = $S7412_ADMIN")" "1"
expect "4.3.3 undo: the result names the page taken back and the page left alone, no table and no key" \
  "$(grep 'class="hlaska hlaska-ok"' "$WORK/s7412-result" | grep -c 'S7412 Ceník')|$(tr -d '\n' < "$WORK/s7412-result" | grep -o 'data-undo="changed".*</ul>' | grep -c 'S7412 Kontakt od člověka')|$(grep -c 'stranky {\|&quot;ids&quot;' "$WORK/s7412-result" || true)" "1|1|0"
mcp list_requests '{}' > "$WORK/response"; mcp_text; expect "4.3.3 undo: Claude's list of open requests leaves it out" "$(grep -c "\"id\":$S7412_R," "$WORK/text" || true)" "0"
S7412_TEXT=$(sq "SELECT CHAR_LENGTH(text) FROM ka_request_messages WHERE request_id = $S7412_R AND sender = 'undo'")
# its requester finds it: in My work, on its own tab, and the monthly report counts it as open
s7412_mine() { admin_page "module=my_work" > /dev/null; sed -n '/<main /,$p' "$WORK/response" | grep -c "action=detail&amp;id=$1\"" || true; }
s7412_open() { boot_php '$m = new ReflectionMethod(Kaleta\Core\MonthlyReport::class, "requests"); $r = $m->invoke(null, $app->db(), date("Y-m-01 00:00:00", time() - 40 * 86400), date("Y-m-01 00:00:00", time() + 40 * 86400)); echo $r["open_count"] - count(array_filter($app->db()->all("SELECT status FROM {requests}"), fn ($q) => in_array($q["status"], ["new", "in_progress"], true))), "|", $r["created"] - $r["open_count"] - $r["done_count"];'; }
expect "4.3.3 undo: the request waits in My work of its author and is open in the monthly report" "$(s7412_mine "$S7412_R")|$(s7412_open | cut -d'|' -f1)" "1|1"
# with the tick the rest comes back too – the request is not touched again, only its message no longer says that something stayed
s7412_undo "$S7412_S" force; expect "4.3.3 undo: the second undo takes the rest and adds no second message" "$(sq "SELECT titulek FROM ka_stranky WHERE ids = $S7412_Q")|$(s7412_row "$S7412_R")" "S7412 Kontakt|declined|2|1"
expect "4.3.3 undo: the message is brought up to date" "$([ "$(sq "SELECT CHAR_LENGTH(text) FROM ka_request_messages WHERE request_id = $S7412_R AND sender = 'undo'")" -lt "$S7412_TEXT" ] && echo shorter)" "shorter"
# a person sends it again
admin_page "module=requests&action=detail&id=$S7412_R" > /dev/null; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=requests&action=again" -d "_csrf=$(csrf)" -d "id=$S7412_R"
mcp list_requests '{}' > "$WORK/response"; mcp_text; expect "4.3.3 undo: a person sends it to Claude again – new, open, with the whole conversation" "$(s7412_state "$S7412_R")|$(grep -c "\"id\":$S7412_R," "$WORK/text" || true)|$(s7412_row "$S7412_R")" "new|1|new|2|1"
# undone over MCP: the same shape, no row of the request in it; a request sent again meanwhile is left as it is
S7412_T=$(s7412_request "druhý"); claude_session_new; mcp update_page "{\"id\":$S7412_P,\"title\":\"Price by Claude\"}" > /dev/null; mcp update_request "{\"id\":$S7412_T,\"status\":\"done\",\"note\":\"Hotovo.\"}" > /dev/null
sq "UPDATE ka_requests SET status = 'in_progress', done_at = NULL WHERE id = $S7412_T" > /dev/null; claude_undo
expect "4.3.3 undo over MCP: the output as before, the page restored (its version removed); a request a person reopened since stays open, with the message" \
  "$(php -r 'echo implode(",", array_keys(json_decode(file_get_contents($argv[1]), true)));' -- "$WORK/text")|$(text_json restored)|$(text_json removed)|$(text_json conflicts)|$(s7412_row "$S7412_T")" "restored,removed,conflicts,untracked,undone,left,note|1|1|[]|in_progress|1|1"
# a session recorded and half undone by an older release: the rows of the request it left offer no second undo
S7412_O=$(s7412_request "starší"); claude_session_new; mcp update_page "{\"id\":$S7412_P,\"title\":\"Price by Claude\"}" > /dev/null; mcp update_request "{\"id\":$S7412_O,\"note\":\"Poznámka.\"}" > /dev/null; claude_session_new
S7412_S=$(sq "SELECT MAX(id) FROM ka_agent_sessions"); sq "UPDATE ka_agent_sessions SET undone_at = '$(site_time)', undone_by = 'x' WHERE id = $S7412_S; UPDATE ka_agent_journal SET call_no = 0 WHERE session_id = $S7412_S AND tbl NOT IN ('requests', 'request_messages')" > /dev/null
admin_page "module=changelog&action=sessions" > /dev/null; expect "4.3.3 undo: an older half-undone session with only the request left is closed" "$(grep -c "name=\"id\" value=\"$S7412_S\"" "$WORK/response" || true)" "0"
# a session that only answered a request changed nothing on the site
claude_session_new; mcp update_request "{\"id\":$S7412_O,\"note\":\"Jen dotaz.\"}" > /dev/null; claude_session_new; S7412_S=$(sq "SELECT MAX(id) FROM ka_agent_sessions")
admin_page "module=changelog&action=sessions" > /dev/null; expect "4.3.3 undo: a session that only wrote into a request offers no undo" "$(grep -c "name=\"id\" value=\"$S7412_S\"" "$WORK/response" || true)" "0"
# only what the session finished was taken back: a question stays a question, a refusal a refusal (a title of its own – the
# page still has the one of the older session above, and the same title within one second is no change to take back)
S7412_ASK=$(s7412_request "dotaz"); S7412_NO=$(s7412_request "nejde"); S7412_YES=$(s7412_request "hotový"); claude_session_new; mcp update_page "{\"id\":$S7412_P,\"title\":\"Another price by Claude\"}" > /dev/null
mcp update_request "{\"id\":$S7412_ASK,\"status\":\"in_progress\",\"note\":\"Který den?\"}" > /dev/null; mcp update_request "{\"id\":$S7412_NO,\"status\":\"declined\",\"note\":\"To nejde.\"}" > /dev/null
mcp update_request "{\"id\":$S7412_YES,\"status\":\"done\",\"note\":\"Hotovo.\"}" > /dev/null; claude_undo
expect "4.3.3 undo: a request Claude asked about stays in progress, a declined one declined, the finished one waits" "$(s7412_state "$S7412_ASK") $(s7412_state "$S7412_NO") $(s7412_state "$S7412_YES")" "in_progress declined undone"
expect "4.3.3 undo: both have a message that does not speak of changes to them, and the question still waits for its author" \
  "$(sq "SELECT COUNT(DISTINCT text) FROM ka_request_messages WHERE request_id IN ($S7412_ASK, $S7412_NO, $S7412_YES) AND sender IN ('session', 'undo')")|$(sq "SELECT COUNT(*) FROM ka_request_messages WHERE request_id IN ($S7412_ASK, $S7412_NO) AND sender = 'session'")|$(s7412_mine "$S7412_ASK")" "2|2|1"
# the person closes it instead of sending it again
admin_page "module=requests&action=detail&id=$S7412_YES" > /dev/null; S7412_CLOSE=$(grep -c 'formaction="[^"]*action=reviewed"' "$WORK/response" || true); curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=requests&action=reviewed" -d "_csrf=$(csrf)" -d "id=$S7412_YES"
expect "4.3.3 undo: closed by a person it is declined and waits nowhere" "$S7412_CLOSE|$(s7412_state "$S7412_YES")|$(s7412_mine "$S7412_YES")" "1|declined|0"
# a session that wrote only into requests: nothing went back, so they stay as they are
S7412_N=$(s7412_request "jen odpověď"); claude_session_new; mcp update_request "{\"id\":$S7412_N,\"status\":\"done\",\"note\":\"Už to tam je.\"}" > /dev/null; claude_undo
expect "4.3.3 undo: an undo that put nothing back leaves the request alone" "$(text_json restored)|$(text_json removed)|$(s7412_row "$S7412_N")|$(s7412_state "$S7412_N")" "0|0|done|1|0|review"
sq "UPDATE ka_stranky SET titulek = 'S7412 Ceník' WHERE ids = $S7412_P" > /dev/null
# a file deleted for good is named among what did not come back, never as taken back
claude_session_new; mcp upload_file "{\"filename\":\"s7412-team.png\",\"data\":\"$PNG\"}" > /dev/null; S7412_M=$(sq "SELECT MAX(ido) FROM ka_media WHERE obr_poloha LIKE '%s7412-team%'"); sq "UPDATE ka_media SET nazev = 'S7412 tým' WHERE ido = $S7412_M" > /dev/null
claude_session_new; mcp update_page "{\"id\":$S7412_P,\"title\":\"New by Claude\"}" > /dev/null; mcp delete_media "{\"id\":$S7412_M}" > /dev/null; S7412_S=$(sq "SELECT MAX(id) FROM ka_agent_sessions"); claude_session_new; s7412_undo "$S7412_S"
expect "4.3.3 undo: a file deleted for good is not taken back, and the box says its name" \
  "$(sq "SELECT COUNT(*) FROM ka_media WHERE ido = $S7412_M")|$(grep 'class="hlaska hlaska-ok"' "$WORK/response" | grep -c 'S7412 Ceník')|$(grep 'class="hlaska hlaska-ok"' "$WORK/response" | grep -c 'S7412 tým' || true)|$(tr -d '\n' < "$WORK/response" | grep -o 'data-undo="untracked".*</ul>' | grep -c 'S7412 tým')" "0|1|0|1"
sq "DELETE FROM ka_requests WHERE title LIKE 'S7412%'; DELETE FROM ka_stranky WHERE ids IN ($S7412_P, $S7412_Q); DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7412-%'" > /dev/null; claude_session_new
