echo "== 4.1.7: update_category cuts a long name like create_category"
S7106_LONG=$(printf 'S7106 %0124d' 7)
mcp create_category '{"name":"S7106"}' > "$WORK/response"; S7106_ID=$(mcp_value id)
mcp update_category "{\"id\":$S7106_ID,\"name\":\"$S7106_LONG\"}" > "$WORK/response"
expect "4.1.7: the answer is the tool's and the name is cut at 100" "$(grep -c '"result"' "$WORK/response") $(sq "SELECT CHAR_LENGTH(nazev) FROM ka_kategorie WHERE idt = $S7106_ID")" "1 100"
sq "DELETE FROM ka_kategorie WHERE idt = $S7106_ID" > /dev/null
