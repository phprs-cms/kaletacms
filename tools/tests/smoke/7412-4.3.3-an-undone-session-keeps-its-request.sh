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
# with the tick the rest comes back too – the request is not touched again
s7412_undo "$S7412_S" force; expect "4.3.3 undo: the second undo takes the rest and adds no second message" "$(sq "SELECT titulek FROM ka_stranky WHERE ids = $S7412_Q")|$(s7412_row "$S7412_R")" "S7412 Kontakt|declined|2|1"
# a person sends it again
admin_page "module=requests&action=detail&id=$S7412_R" > /dev/null; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=requests&action=again" -d "_csrf=$(csrf)" -d "id=$S7412_R"
mcp list_requests '{}' > "$WORK/response"; mcp_text; expect "4.3.3 undo: a person sends it to Claude again – new, open, with the whole conversation" "$(s7412_state "$S7412_R")|$(grep -c "\"id\":$S7412_R," "$WORK/text" || true)|$(s7412_row "$S7412_R")" "new|1|new|2|1"
# undone over MCP: the same shape, no row of the request in it; a request sent again meanwhile is left as it is
S7412_T=$(s7412_request "druhý"); claude_session_new; mcp update_page "{\"id\":$S7412_P,\"title\":\"Price by Claude\"}" > /dev/null; mcp update_request "{\"id\":$S7412_T,\"status\":\"done\",\"note\":\"Hotovo.\"}" > /dev/null
sq "UPDATE ka_requests SET status = 'in_progress', done_at = NULL WHERE id = $S7412_T" > /dev/null; claude_undo
expect "4.3.3 undo over MCP: the output as before, the page restored (its version removed); a request a person reopened since stays open, with the message" \
  "$(php -r 'echo implode(",", array_keys(json_decode(file_get_contents($argv[1]), true)));' -- "$WORK/text" | cut -d, -f1-6)|$(text_json restored)|$(text_json removed)|$(text_json conflicts)|$(s7412_row "$S7412_T")" "restored,removed,conflicts,untracked,undone,left|1|1|[]|in_progress|1|1"
# a session recorded and half undone by an older release: the rows of the request it left offer no second undo
S7412_O=$(s7412_request "starší"); claude_session_new; mcp update_page "{\"id\":$S7412_P,\"title\":\"Price by Claude\"}" > /dev/null; mcp update_request "{\"id\":$S7412_O,\"note\":\"Poznámka.\"}" > /dev/null; claude_session_new
S7412_S=$(sq "SELECT MAX(id) FROM ka_agent_sessions"); sq "UPDATE ka_agent_sessions SET undone_at = '$(site_time)', undone_by = 'x' WHERE id = $S7412_S; UPDATE ka_agent_journal SET call_no = 0 WHERE session_id = $S7412_S AND tbl NOT IN ('requests', 'request_messages')" > /dev/null
admin_page "module=changelog&action=sessions" > /dev/null; expect "4.3.3 undo: an older half-undone session with only the request left is closed" "$(grep -c "name=\"id\" value=\"$S7412_S\"" "$WORK/response" || true)" "0"
# a session that only answered a request changed nothing on the site
claude_session_new; mcp update_request "{\"id\":$S7412_O,\"note\":\"Jen dotaz.\"}" > /dev/null; claude_session_new; S7412_S=$(sq "SELECT MAX(id) FROM ka_agent_sessions")
admin_page "module=changelog&action=sessions" > /dev/null; expect "4.3.3 undo: a session that only wrote into a request offers no undo" "$(grep -c "name=\"id\" value=\"$S7412_S\"" "$WORK/response" || true)" "0"
sq "DELETE FROM ka_requests WHERE title LIKE 'S7412%'; DELETE FROM ka_stranky WHERE ids IN ($S7412_P, $S7412_Q); DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7412-%'" > /dev/null; claude_session_new
