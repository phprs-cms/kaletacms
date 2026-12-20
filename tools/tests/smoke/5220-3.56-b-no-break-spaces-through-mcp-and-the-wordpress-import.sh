echo "== 3.56 B: a no-break space between two words survives save_build, get_build, the page and a second save; the WordPress import keeps it too"
# v&nbsp;Praze and 10&nbsp;kg stay; the one after "kg." next to a space and the one at the end of the paragraph are typing debris
s5220_build='{"v":1,"children":[{"type":"section","children":[{"type":"heading","content":{"text":"Sklad v&nbsp;<mark>Praze</mark>"}},{"type":"text","content":{"html":"<p>Balíky do 10&nbsp;kg.&nbsp; Další&nbsp;</p>"}}]}]}'
mcp create_page '{"title":"Sklad S5220","slug":"sklad-s5220","content":"<p>Úvod</p>","visible":true}' > "$WORK/response"; S5220_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S5220_PAGE:-0},\"build\":$s5220_build}" > /dev/null
mcp get_build "{\"id\":${S5220_PAGE:-0}}" > "$WORK/response"; mcp_text
contains -q 'Sklad v&nbsp;<mark>Praze</mark>' "$WORK/text" && contains -q '<p>Balíky do 10&nbsp;kg.  Další </p>' "$WORK/text" \
  && echo "  ok     3.56 B: get_build returns v&nbsp;Praze and 10&nbsp;kg, the debris became spaces" || { echo "  CHYBA  3.56 B: get_build after save_build"; grep -o 'Sklad v[^"]*\|Balíky[^"]*' "$WORK/text" | head -3 || true; ERRORS=$((ERRORS+1)); }
mcp publish_build "{\"id\":${S5220_PAGE:-0}}" > /dev/null
curl -s -o "$WORK/page.html" "$B/sklad-s5220"
contains -q 'Sklad v&nbsp;<mark>Praze</mark>' "$WORK/page.html" && contains -q 'Balíky do 10&nbsp;kg.' "$WORK/page.html" \
  && echo "  ok     3.56 B: the published page carries v&nbsp;Praze and 10&nbsp;kg" || { echo "  CHYBA  3.56 B: the page lost a no-break space"; grep -o 'Sklad v[^<]*<mark>\|Balíky[^<]*' "$WORK/page.html" | head -3 || true; ERRORS=$((ERRORS+1)); }
# a second save of what get_build returned (the published build) gives the same draft
S5220_FIRST=$(sq "SELECT stavba FROM ka_stranky WHERE ids = ${S5220_PAGE:-0}")
mcp get_build "{\"id\":${S5220_PAGE:-0}}" > "$WORK/response"
mcp save_build "{\"id\":${S5220_PAGE:-0},\"build\":$(mcp_value build)}" > /dev/null
expect "3.56 B: a second save keeps the build byte for byte (the stored text holds the entity, a second pass changes nothing)" \
  "$(sq "SELECT stavba_koncept FROM ka_stranky WHERE ids = ${S5220_PAGE:-0}" | sed -E 's/"id":"[0-9a-f]+"//g')" "$(printf '%s' "$S5220_FIRST" | sed -E 's/"id":"[0-9a-f]+"//g')"
expect "3.56 B: search_site finds the page with \"v Praze\" (the index reads the no-break space as a space)" \
  "$(mcp search_site '{"query":"sklad v praze"}' | grep -c 'sklad-s5220')" "1"
sq "DELETE FROM ka_stranky WHERE ids = ${S5220_PAGE:-0}" > /dev/null

# the WordPress import: the post's no-break space before <strong>Praze</strong> and in 10&nbsp;kg stays, the debris goes
mcp upload_file "{\"filename\":\"sklady-356.xml\",\"data\":\"$(base64 < "$ROOT/tools/fixtures/wordpress-nbsp-356.xml" | tr -d '\n')\"}" > "$WORK/response"
S5220_FILE=$(mcp_value import_file)
mcp import_wordpress "{\"file\":\"$S5220_FILE\",\"confirm\":true,\"images\":false}" > "$WORK/response"
S5220_IMPORT=$(mcp_value import)
for _ in 1 2 3 4 5; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress "{\"import\":\"$S5220_IMPORT\"}" > "$WORK/response"; done
expect "3.56 B: the imported WordPress post keeps v&nbsp;<strong>Praze</strong> and 10&nbsp;kg, the debris became spaces" \
  "$(sq "SELECT CONCAT(uvod, text) FROM ka_novinky WHERE seo_link = 'novy-sklad-n356'")" "<p>Otevřeli jsme sklad v&nbsp;<strong>Praze</strong> pro balíky do 10&nbsp;kg.  Další </p>"
sq "DELETE FROM ka_novinky WHERE seo_link = 'novy-sklad-n356'; DELETE FROM ka_kategorie WHERE seo_link = 'sklady-356'; DELETE FROM ka_presmerovani WHERE na_adresu LIKE '%novy-sklad-n356%' OR na_adresu LIKE '%sklady-356%'" > /dev/null
