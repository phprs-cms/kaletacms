echo "== 4.2.0: a list where an MCP tool expects a text is an answer, never an error page"
S7270_CAT=$(sq "SELECT seo_link FROM ka_kategorie WHERE jazyk = '' ORDER BY idt LIMIT 1")
S7270_NEW=0
if [ -z "$S7270_CAT" ]; then sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7270', 's7270', '')"; S7270_CAT=s7270; S7270_NEW=1; fi
mcp create_page '{"title":["S7270 a","S7270 b"]}' > "$WORK/response"
expect "4.2.0: create_page with a list as the title is a readable error" "$(grep -c '"isError":true' "$WORK/response") $(grep -c 'The title parameter must be a string, not a list' "$WORK/response")" "1 1"
mcp update_page '{"id":1,"title":{"a":1}}' > "$WORK/response"
expect "4.2.0: update_page with an object as the title too" "$(grep -c 'The title parameter must be a string, not an object' "$WORK/response")" "1"
mcp create_news "{\"title\":\"S7270 news\",\"category\":\"$S7270_CAT\",\"intro\":\"<p>x</p>\",\"tags\":[\"s7270-cnc\",\"s7270-machines\"],\"publish\":true}" > "$WORK/response"
S7270_ID=$(mcp_value id)
expect "4.2.0: create_news takes the tags as a list, once" "$(sq "SELECT COUNT(*) FROM ka_novinky WHERE titulek = 'S7270 news'") $(sq "SELECT GROUP_CONCAT(s.nazev ORDER BY s.nazev) FROM ka_stitky s JOIN ka_novinky_stitky cs ON cs.ids = s.ids WHERE cs.idc = ${S7270_ID:-0}")" "1 s7270-cnc,s7270-machines"
sq "DELETE FROM ka_novinky_stitky WHERE idc = ${S7270_ID:-0}; DELETE FROM ka_stitky WHERE nazev LIKE 's7270-%'; DELETE FROM ka_novinky WHERE titulek = 'S7270 news'" > /dev/null
# the safety net: a tool that stops on an unexpected error answers as a tool error and the error log has it
S7270_LOG="$WORK/web/storage/log/chyby.log"; touch "$S7270_LOG"; cp "$S7270_LOG" "$WORK/s7270.log"
sq "RENAME TABLE ka_casti TO ka_casti_s7270" > /dev/null
mcp list_site_parts '{}' > "$WORK/response"
sq "RENAME TABLE ka_casti_s7270 TO ka_casti" > /dev/null
expect "4.2.0: an unexpected error inside a tool is a JSON-RPC tool error that says what to check" "$(grep -c '^{"jsonrpc"' "$WORK/response") $(grep -c '"isError":true' "$WORK/response") $(grep -c 'could not finish this call' "$WORK/response")" "1 1 1"
expect "4.2.0: and the administrator finds it in the error log" "$(diff "$WORK/s7270.log" "$S7270_LOG" | grep -c 'ka_casti.*POST /mcp' || true)" "1"
cp "$WORK/s7270.log" "$S7270_LOG"
if [ "$S7270_NEW" = 1 ]; then sq "DELETE FROM ka_kategorie WHERE seo_link = 's7270'" > /dev/null; fi
