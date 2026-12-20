echo "== 4.1.6: Claude works on a text page somebody once opened in the builder – the untouched draft follows the newer text"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; S6982_CSRF=$(csrf)
s6982_page() { # a page with OLD in a draft made by opening the builder and NEW as its text → S6982_ID
  mcp create_page "{\"title\":\"Ceny S6982 $1\",\"slug\":\"ceny-s6982-$1\",\"content\":\"<p>OLD S6982</p>\",\"visible\":true}" > "$WORK/response"; S6982_ID=$(mcp_value id)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null "$B/admin.php?module=pages&action=builder&id=$S6982_ID"
}
s6982_new() { mcp update_page "{\"id\":$S6982_ID,\"content\":\"<p>NEW S6982</p>\"}" > /dev/null; }
s6982_site() { curl -s "$B/ceny-s6982-$1" | grep -oE '(OLD|NEW) S6982' | sort -u | tr '\n' ' '; }
s6982_page a; s6982_new
expect "4.1.6: publish_build puts the newer text on the site" "$(mcp publish_build "{\"id\":$S6982_ID}" > /dev/null; s6982_site a)" "NEW S6982 "
s6982_page b; s6982_new
expect "4.1.6: get_build gives the newer text, its preview too" "$(mcp get_build "{\"id\":$S6982_ID}" | grep -oE '(OLD|NEW) S6982' | sort -u) $(sq "SELECT stavba_koncept LIKE '%NEW S6982%' FROM ka_stranky WHERE ids = $S6982_ID")" "NEW S6982 1"
# a draft somebody saved is theirs: it stays and is what publish_build publishes
s6982_page c
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=build_save&id=$S6982_ID" -d "_csrf=$S6982_CSRF" --data-urlencode "stavba=$(sq "SELECT stavba_koncept FROM ka_stranky WHERE ids = $S6982_ID")"
s6982_new
expect "4.1.6: a draft somebody saved stays" "$(mcp publish_build "{\"id\":$S6982_ID}" > /dev/null; s6982_site c)" "OLD S6982 "
sq "DELETE FROM ka_stranky WHERE titulek LIKE 'Ceny S6982 %'" > /dev/null
