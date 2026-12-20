echo "== 4.1.7: undo again with \"Also overwrite later changes\" puts back the rows the first undo left – and only those"
claude_session_new
mcp create_page '{"title":"A7005","slug":"a7005","content":"<p>x</p>"}' > "$WORK/response"; S7005_A=$(mcp_value id)
mcp create_page '{"title":"B7005","slug":"b7005","content":"<p>x</p>"}' > "$WORK/response"; S7005_B=$(mcp_value id)
claude_session_new
mcp update_page "{\"id\":${S7005_A:-0},\"title\":\"A by Claude\"}" > /dev/null; mcp update_page "{\"id\":${S7005_B:-0},\"title\":\"B by Claude\"}" > /dev/null
S7005=$(sq "SELECT MAX(id) FROM ka_agent_sessions")
s7005_titles() { sq "SELECT GROUP_CONCAT(titulek ORDER BY ids) FROM ka_stranky WHERE ids IN (${S7005_A:-0}, ${S7005_B:-0})"; }
s7005_undo() { # [force]: the form on the screen, as a person sends it
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=changelog&action=sessions"; grep -q "name=\"id\" value=\"$S7005\"" "$WORK/response" || { echo "no form"; return 0; }
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" --data-urlencode "_csrf=$(csrf)" -d "id=$S7005" ${1:+-d force=1} "$B/admin.php?module=changelog&action=undo"; }
sq "UPDATE ka_stranky SET titulek = 'A by a person' WHERE ids = ${S7005_A:-0}" > /dev/null
s7005_undo
expect "4.1.7: the first undo leaves the page a person changed and says how to take it too" "$(s7005_titles)|$(grep -c 'data-undo="changed"' "$WORK/response")" "A by a person,B7005|1"
sq "UPDATE ka_stranky SET titulek = 'B by a person later' WHERE ids = ${S7005_B:-0}" > /dev/null
expect "4.1.7: the undo without the tick is refused as before" "$(mcp undo_agent_session "{\"id\":$S7005,\"confirm\":true}" | grep -c 'already undone')" "1"
s7005_undo force
expect "4.1.7: the second undo with the tick takes it back, and never what was put back before and changed since" "$(s7005_titles)" "A7005,B by a person later"
expect "4.1.7: then nothing is left – no form on the screen and the undo is refused" "$(s7005_undo force)|$(mcp undo_agent_session "{\"id\":$S7005,\"confirm\":true,\"force\":true}" | grep -c 'already undone')" "no form|1"
# everything the session changed was changed since: nothing is put back, so the session is not undone
mcp save_redirect '{"from":"/s7005-old","to":"/s7005-claude"}' > /dev/null; S7005=$(sq "SELECT MAX(id) FROM ka_agent_sessions")
sq "UPDATE ka_presmerovani SET na_adresu = 's7005-person' WHERE z_adresy = 's7005-old'" > /dev/null
claude_undo; expect "4.1.7: an undo that could put nothing back leaves the session as it was" "$(text_json undone)|$(text_json left)|$(sq "SELECT undone_at IS NULL FROM ka_agent_sessions WHERE id = $S7005")" "false|1|1"
claude_undo ',"force":true'; expect "4.1.7: … and forced it goes" "$(text_json undone)|$(text_json left)|$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy = 's7005-old'")" "true|0|0"
# a session undone by an older Kaleta has no record of what it left: it stays closed
sq "UPDATE ka_agent_journal SET call_no = 1 WHERE session_id = $S7005" > /dev/null
expect "4.1.7: a session undone by an older version offers no second undo" "$(s7005_undo force)|$(mcp undo_agent_session "{\"id\":$S7005,\"confirm\":true,\"force\":true}" | grep -c 'already undone')" "no form|1"
sq "DELETE FROM ka_stranky WHERE ids IN (${S7005_A:-0}, ${S7005_B:-0})" > /dev/null; claude_session_new
