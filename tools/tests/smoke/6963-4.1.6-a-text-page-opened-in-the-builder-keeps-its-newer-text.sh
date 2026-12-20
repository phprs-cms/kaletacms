echo "== 4.1.6: a text page opened in the builder long ago – its newer text is neither hidden by the old draft nor lost by a publish"
mcp create_page '{"title":"Ceny S6963","slug":"ceny-s6963","content":"<p>PRVNI S6963</p>","visible":true}' > "$WORK/response"; S6963_ID=$(mcp_value id)
s6963_open() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=builder&id=$S6963_ID"; }
s6963_draft() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba_koncept, '\$.deti[0].deti[1].obsah.html')) FROM ka_stranky WHERE ids = ${S6963_ID:-0}"; }
s6963_text() { mcp update_page "{\"id\":${S6963_ID:-0},\"content\":\"<p>$1 S6963</p>\"}" > /dev/null; }
s6963_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=pages&action=$1&id=$S6963_ID" -d "_csrf=$S6963_CSRF" "${@:2}"; }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; S6963_CSRF=$(csrf)
s6963_open; s6963_text DRUHY; s6963_text TRETI
expect "4.1.6: the draft made by the first opening is the text of that day" "$(s6963_draft)" "<p>PRVNI S6963</p>"
s6963_open
expect "4.1.6: a draft nobody has touched follows the text when the builder opens again" "$(s6963_draft)" "<p>TRETI S6963</p>"
# somebody's own draft stays, even when its text is one the page had
sq "UPDATE ka_stranky SET stavba_koncept = REPLACE(stavba_koncept, 'TRETI', 'PRVNI') WHERE ids = ${S6963_ID:-0}" > /dev/null
s6963_post build_save --data-urlencode "stavba=$(sq "SELECT stavba_koncept FROM ka_stranky WHERE ids = ${S6963_ID:-0}")" > /dev/null
s6963_open
expect "4.1.6: a draft somebody saved stays as it is" "$(s6963_draft)" "<p>PRVNI S6963</p>"
expect "4.1.6: it can be published" "$(s6963_post build_publish)" 200
curl -s -o "$WORK/response" "$B/ceny-s6963"
expect "4.1.6: the text it replaced is in the versions of the page, once" \
  "$(grep -c 'PRVNI S6963' "$WORK/response")|$(sq "SELECT GROUP_CONCAT(text ORDER BY idr SEPARATOR ' ') FROM ka_stranky_revize WHERE ids = ${S6963_ID:-0}")" "1|<p>PRVNI S6963</p> <p>DRUHY S6963</p> <p>TRETI S6963</p>"
s6963_post build_publish > /dev/null
expect "4.1.6: the next publish adds no text version" "$(sq "SELECT COUNT(*) FROM ka_stranky_revize WHERE ids = ${S6963_ID:-0}")" 3
sq "DELETE FROM ka_stranky WHERE ids = ${S6963_ID:-0}" > /dev/null
