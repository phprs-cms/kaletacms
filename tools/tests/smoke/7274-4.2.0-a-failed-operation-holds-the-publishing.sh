echo "== 4.2.0: edit_build with publish never publishes a batch in which an operation failed"
S7274=$(mcp create_page '{"title":"S7274 page","slug":"s7274-page"}' > "$WORK/response"; mcp_value id)
mcp build_from_html "{\"id\":$S7274,\"html\":\"<section><h2>S7274 first</h2><p>S7274 text</p></section>\",\"publish\":true}" > /dev/null
S7274_EL=$(mcp get_build "{\"id\":$S7274,\"texts_only\":true}" > "$WORK/response"; mcp_value texts 0 id)
S7274_LIVE() { sq "SELECT CONCAT(stavba LIKE '%S7274 $1%', '/', COALESCE(stavba_koncept, '') LIKE '%S7274 $1%') FROM ka_stranky WHERE ids = $S7274"; }
mcp edit_build "{\"id\":$S7274,\"publish\":true,\"operations\":[{\"op\":\"update\",\"id\":\"$S7274_EL\",\"content\":{\"text\":\"S7274 second\"}},{\"op\":\"delete\",\"id\":\"nonexistent1\"}]}" > "$WORK/response"
expect "4.2.0: one failed operation: the good one waits in the draft, the site is unchanged and the answer says so" \
  "$(S7274_LIVE second)|$(response_value status | cut -c1-5)|$(response_value note)|$(response_value operation_errors 'op[1]' | grep -c 'nonexistent1')" \
  "0/1|draft|Not published: 1 operation failed (operation_errors). What was applied is in the draft – fix the rest and call publish_build.|1"
mcp edit_build "{\"id\":$S7274,\"publish\":true,\"operations\":[{\"op\":\"update\",\"id\":\"$S7274_EL\",\"content\":{\"text\":\"S7274 third\"}}]}" > "$WORK/response"
expect "4.2.0: a batch without a failure is published at once, as before" "$(S7274_LIVE third | cut -c1)|$(response_value status)|$(response_value note)" "1|published|null"
mcp edit_build "{\"id\":$S7274,\"operations\":[{\"op\":\"delete\",\"id\":\"nonexistent1\"}]}" > "$WORK/response"
expect "4.2.0: without publish the answer is as before" "$(response_value note)" "null"
sq "DELETE FROM ka_stranky WHERE ids = $S7274" > /dev/null
