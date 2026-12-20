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
# only the title changed: the old heading does not come back
s6982_page d; mcp update_page "{\"id\":$S6982_ID,\"title\":\"Ceny S6982 nove\"}" > /dev/null
expect "4.1.6: a new title alone refreshes the untouched draft too" "$(mcp publish_build "{\"id\":$S6982_ID}" > /dev/null; curl -s "$B/ceny-s6982-d" | grep -oE '<h1[^>]*>[^<]*' | sed 's/<h1[^>]*>//')" "Ceny S6982 nove"
# built, published, returned to its text: the history of that build says nothing about a draft made later by opening the builder
s6982_back() { # a page whose history has a saved draft from before the return to text, opened in the builder again
  s6982_page "$1"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=build_save&id=$S6982_ID" -d "_csrf=$S6982_CSRF" --data-urlencode "stavba=$(sq "SELECT stavba_koncept FROM ka_stranky WHERE ids = $S6982_ID")"
  mcp publish_build "{\"id\":$S6982_ID}" > /dev/null
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=build_text" -d "_csrf=$S6982_CSRF" -d "ids=$S6982_ID"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null "$B/admin.php?module=pages&action=builder&id=$S6982_ID"
}
s6982_back e; S6982_HIST=$(sq "SELECT COUNT(*) > 0 FROM ka_stavba_revize WHERE ids = $S6982_ID AND cast LIKE 'draft%'"); s6982_new
expect "4.1.6: after a return to text the untouched draft follows the text" "$S6982_HIST $(mcp publish_build "{\"id\":$S6982_ID}" > /dev/null; s6982_site e)" "1 NEW S6982 "
# the same page, but somebody saved the new draft – within the burst that rewrites the older history entry
s6982_back f
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=build_save&id=$S6982_ID" -d "_csrf=$S6982_CSRF" --data-urlencode "stavba=$(sq "SELECT stavba_koncept FROM ka_stranky WHERE ids = $S6982_ID")"
s6982_new
expect "4.1.6: a draft saved after the return to text stays" "$(mcp publish_build "{\"id\":$S6982_ID}" > /dev/null; s6982_site f)" "OLD S6982 "
sq "DELETE FROM ka_stranky WHERE titulek LIKE 'Ceny S6982 %'" > /dev/null
