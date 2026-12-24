echo "== 4.3.3: a request Claude finished is ready for review; done is what a person confirmed"
S7411_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'")
S7411_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'"); S7411_MAIL=$(sq "SELECT email FROM ka_uzivatele WHERE idu = $S7411_ADMIN"); sq "UPDATE ka_uzivatele SET email = 's7411@example.cz' WHERE idu = $S7411_ADMIN" > /dev/null
s7411_post() { admin_page "module=requests&action=detail&id=$2" > /dev/null; curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=requests&action=$1" -d "_csrf=$(csrf)" -d "id=$2" "${@:3}"; }
# s7411_new <title> <status> [done_at]: a request in the database, as an older release left it
s7411_new() { local finished=NULL; [ -z "${3:-}" ] || finished="'$3'"; sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) VALUES ('$(site_time '-40 days')', '$(site_time)', $S7411_ADMIN, 'S7411 $1', 'x', '$2', $finished); SELECT LAST_INSERT_ID();"; }
s7411_note() { sq "INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES ($1, '$2', 'x', 'S7411 note', '$3')" > /dev/null; }
# s7411_state <id>: what the detail and the row of the list say (one word when they agree)
s7411_state() { local a b; admin_page "module=requests&action=detail&id=$1" > /dev/null; a=$({ grep -o 'data-request-state="[a-z_]*"' "$WORK/response" || true; } | head -1 | cut -d'"' -f2)
  admin_page "module=requests" > /dev/null; b=$(php -r 'foreach (explode("<tr", file_get_contents($argv[1])) as $row) { if (str_contains($row, "action=detail&amp;id=$argv[2]\"") && preg_match("/data-request-state=\"([a-z_]*)\"/", $row, $m)) { echo $m[1]; break; } }' -- "$WORK/response" "$1"); [ "$a" = "$b" ] && echo "$a" || echo "detail $a, list $b"; }
s7411_waiting() { boot_php 'echo Kaleta\Core\PendingReview::counts($app)["requests_done"];'; }
S7411_BASE=$(s7411_waiting)
S7411_R=$(s7411_new "ceník" new)
mcp update_request "{\"id\":$S7411_R,\"status\":\"done\",\"note\":\"Hotový koncept.\"}" > /dev/null
expect "4.3.3 review: Claude marked it done – it is ready for review and the dashboard reminds of it" "$(sq "SELECT status FROM ka_requests WHERE id = $S7411_R")|$(s7411_state "$S7411_R")|$(($(s7411_waiting) - S7411_BASE))" "done|review|1"
mcp list_requests "{\"id\":$S7411_R}" > "$WORK/response"; expect "4.3.3 review: over MCP the status stays done, with Claude's note only" "$(mcp_value requests 0 status)|$(mcp_value requests 0 messages 0 from)|$(mcp_value requests 0 messages 1)" "done|claude|null"
mcp my_work '{}' > "$WORK/response"; expect "4.3.3 review: it is in My work of its author" "$(grep -c "action=detail&id=$S7411_R\b" "$WORK/response")" "1"
s7411_post reply "$S7411_R" --data-urlencode "text=Díky, podívám se."
expect "4.3.3 review: a reply is no confirmation – since 4.4.0 it returns the request to Claude" "$(s7411_state "$S7411_R")" "in_progress"
mcp update_request "{\"id\":$S7411_R,\"status\":\"done\"}" > /dev/null
# s7411_tab <state>: is the request on this tab of the list
s7411_tab() { admin_page "module=requests&status=$1" > /dev/null; sed -n '/<main /,$p' "$WORK/response" | grep -c "action=detail&amp;id=$S7411_R\"" || true; }
expect "4.3.3 review: the tab Ready for review has it, the tab Done has not" "$(s7411_tab review)|$(s7411_tab done)" "1|0"
admin_page "module=requests&action=detail&id=$S7411_R" > /dev/null; expect "4.3.3 review: the request has one button that ends it" "$(grep -c 'module=requests&amp;action=reviewed"' "$WORK/response")" "1"
s7411_post reviewed "$S7411_R"
expect "4.3.3 review: confirmed – done everywhere, the reminder ends at once, the row and the conversation stay" \
  "$(s7411_state "$S7411_R")|$(($(s7411_waiting) - S7411_BASE))|$(s7411_tab review)|$(s7411_tab done)|$(sq "SELECT status FROM ka_requests WHERE id = $S7411_R")" "done|0|0|1|done"
admin_page "module=requests&action=detail&id=$S7411_R" > /dev/null; expect "4.3.3 review: a confirmed request offers no second confirmation" "$(grep -c 'action=reviewed' "$WORK/response" || true)" "0"
mcp list_requests "{\"id\":$S7411_R}" > "$WORK/response"; expect "4.3.3 review: the confirmation adds nothing to the conversation Claude reads" "$(mcp_value requests 0 status)|$(mcp_value requests 0 messages 2)" "done|null"
# reopened and finished again: the old confirmation does not count – also when Claude leaves no note
s7411_post status "$S7411_R" -d status=in_progress; mcp update_request "{\"id\":$S7411_R,\"status\":\"done\"}" > /dev/null
expect "4.3.3 review: reopened and finished by Claude again it is ready for review again" "$(s7411_state "$S7411_R")" "review"
# a person who closes a request has seen it
S7411_P=$(s7411_new "sám" in_progress); s7411_note "$S7411_P" claude "$(site_time)"; s7411_post status "$S7411_P" -d status=done
expect "4.3.3 review: a request a person marks done is done" "$(s7411_state "$S7411_P")" "done"
expect "4.3.3 review: the e-mail about Claude's work says ready for review, never done" "$(sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 's7411@example.cz' AND predmet LIKE '%S7411 ceník%'")|$(sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 's7411@example.cz' AND (predmet LIKE '%hotov%' OR predmet LIKE '% done%')")" "3|0"
# requests finished before 4.3.3: the last two weeks as the dashboard reminded of them; older ones and those a person closed are done
S7411_AT=$(site_time '-3 days'); S7411_NEW=$(s7411_new "nedávný" "done" "$S7411_AT"); s7411_note "$S7411_NEW" claude "$S7411_AT"
S7411_AT=$(site_time '-20 days'); S7411_OLD=$(s7411_new "starý" "done" "$S7411_AT"); s7411_note "$S7411_OLD" claude "$S7411_AT"
S7411_AT=$(site_time '-3 days'); S7411_CLOSED=$(s7411_new "zavřel člověk" "done" "$S7411_AT"); s7411_note "$S7411_CLOSED" claude "$(site_time '-4 days')"
expect "4.3.3 review: finished before the update – recent by Claude, old, closed by a person" "$(s7411_state "$S7411_NEW") $(s7411_state "$S7411_OLD") $(s7411_state "$S7411_CLOSED")" "review done done"
admin_page "" > /dev/null; expect "4.3.3 review: the dashboard leads to the request that is ready for review (4.5.0: by its name), not to the others" "$(grep 'pozornost-text' "$WORK/response" | grep -o "module=requests&amp;action=detail&amp;id=\($S7411_NEW\|$S7411_OLD\|$S7411_CLOSED\)\"[^>]*>[^/]*" | sed 's/.*>//;s/<$//')" "S7411 nedávný"
sq "DELETE FROM ka_requests WHERE title LIKE 'S7411%'; DELETE FROM ka_posta WHERE komu = 's7411@example.cz'; UPDATE ka_uzivatele SET email = '$S7411_MAIL' WHERE idu = $S7411_ADMIN" > /dev/null; claude_session_new; features --exact "$S7411_FEATURES"
