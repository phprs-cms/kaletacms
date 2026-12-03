echo "== 3.61 ADMIN-8: one page trash (Core\\PageTrash) for the admin delete, the bulk action, MCP trash_page and restore_from_trash"
u5617_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; local token; token=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=$1" -d "_csrf=$token" "${@:2}"; }
u5617_state() { sq "SELECT COALESCE(CONCAT(zobrazit, '/', COALESCE(smazano, 'live')), 'gone') FROM (SELECT 1) x LEFT JOIN ka_stranky ON ids = ${1:-0}"; }

mcp create_page '{"title":"Koš U5617","slug":"kos-u5617","content":"<p>Text</p>","visible":true}' > "$WORK/response"; U5617_PAGE=$(mcp_value id)
u5617_post bulk -d provest=kos -d "oznacene[]=${U5617_PAGE:-0}"
expect "3.61 ADMIN-8: the bulk action moves a page to the trash, hidden" "$(sq "SELECT CONCAT(zobrazit, '/', smazano IS NOT NULL) FROM ka_stranky WHERE ids = ${U5617_PAGE:-0}")" "0/1"

# a page already in the trash keeps the date it went there – the bulk action, a single delete and MCP never stamp it again
sq "UPDATE ka_stranky SET smazano = '2001-02-03 04:05:06' WHERE ids = ${U5617_PAGE:-0}" > /dev/null
u5617_post bulk -d provest=kos -d "oznacene[]=${U5617_PAGE:-0}"
u5617_post delete -d "ids=${U5617_PAGE:-0}"
mcp trash_page "{\"id\":${U5617_PAGE:-0}}" > /dev/null
expect "3.61 ADMIN-8: a page in the trash keeps its date after the bulk action, the admin delete and trash_page" "$(u5617_state "$U5617_PAGE")" "0/2001-02-03 04:05:06"

# restore only brings back a page from the trash; a live page stays as it is and the second MCP restore says so
u5617_post restore -d "ids=${U5617_PAGE:-0}"
mcp restore_from_trash "{\"type\":\"page\",\"id\":${U5617_PAGE:-0}}" > "$WORK/response"
expect "3.61 ADMIN-8: the admin restore brings the page back hidden; restore_from_trash then finds nothing in the trash" \
  "$(u5617_state "$U5617_PAGE")|$(grep -c 'It is not in the trash' "$WORK/response")" "0/live|1"

# permanent deletion only of a page in the trash
u5617_post delete_permanently -d "ids=${U5617_PAGE:-0}"
S5617_LIVE=$(u5617_state "$U5617_PAGE")
mcp trash_page "{\"id\":${U5617_PAGE:-0}}" > /dev/null
u5617_post delete_permanently -d "ids=${U5617_PAGE:-0}"
expect "3.61 ADMIN-8: delete permanently leaves a live page alone and deletes one in the trash" "$S5617_LIVE|$(u5617_state "$U5617_PAGE")" "0/live|gone"
