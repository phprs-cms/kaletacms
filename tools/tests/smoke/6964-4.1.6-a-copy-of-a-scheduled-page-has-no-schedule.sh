echo "== 4.1.6: a copy of a scheduled page stays hidden when the original goes on the site"
mcp create_page '{"title":"Plan S6964","slug":"plan-s6964","content":"<p>x</p>"}' > "$WORK/response"; S6964_ID=$(mcp_value id)
sq "UPDATE ka_stranky SET zobrazit = 0, zverejnit_od = '2099-01-10 08:00:00' WHERE ids = ${S6964_ID:-0}" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; S6964_CSRF=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=duplicate" -d "_csrf=$S6964_CSRF" -d "ids=$S6964_ID"
expect "4.1.6: the copy is hidden and has no date; the original keeps its own" \
  "$(sq "SELECT GROUP_CONCAT(CONCAT(seo_link, ' ', zobrazit, ' ', IFNULL(zverejnit_od, '-')) ORDER BY ids SEPARATOR '|') FROM ka_stranky WHERE seo_link LIKE 'plan-s6964%'")" \
  "plan-s6964 0 2099-01-10 08:00:00|plan-s6964-kopie 0 -"
sq "DELETE FROM ka_stranky WHERE seo_link LIKE 'plan-s6964%'" > /dev/null
