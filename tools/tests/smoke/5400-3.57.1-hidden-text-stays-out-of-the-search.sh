echo "== 3.57.1 L1: what display conditions hide from an anonymous visitor (signed-in only, a URL parameter, a date) is not in the page text nor found by the site search"
s400_found() { mcp search_site "{\"query\":\"$1\"}" > "$WORK/s400-mcp"; grep -c 'skryte-s400' "$WORK/s400-mcp" || true; }
s400_page() { curl -s -G -A "Mozilla/5.0 test" "$B/hledani" --data-urlencode "q=$1" -o "$WORK/s400-page"; grep -c 'skryte-s400' "$WORK/s400-page" || true; }

mcp create_page '{"title":"Skryté S400","slug":"skryte-s400","content":"<p>Úvod</p>","visible":true}' > "$WORK/response"; S400_PAGE=$(mcp_value id)
sq "UPDATE ka_stranky SET v_menu = 0 WHERE ids = ${S400_PAGE:-0}" > /dev/null # only a search result links to it
mcp save_build "{\"id\":${S400_PAGE:-0},\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"children\":[{\"type\":\"text\",\"content\":{\"html\":\"<p>Viditelné vodoveds400</p>\"}}]},
  {\"type\":\"section\",\"conditions\":{\"signed_in\":\"yes\"},\"children\":[{\"type\":\"text\",\"content\":{\"html\":\"<p>Pro kolegy interns400</p>\"}},{\"type\":\"custom_html\",\"content\":{\"code\":\"<b>Kodexs400</b>\"}}]},
  {\"type\":\"text\",\"conditions\":{\"url_parameter\":{\"name\":\"utm_campaign\",\"value\":\"jaro\"}},\"content\":{\"html\":\"<p>Kampans400</p>\"}},
  {\"type\":\"text\",\"conditions\":{\"from\":\"2099-01-01\"},\"content\":{\"html\":\"<p>Cenikbudoucis400</p>\"}}]}}" > /dev/null
mcp publish_build "{\"id\":${S400_PAGE:-0}}" > /dev/null
expect "3.57.1 L1: the published page text keeps the visible words and leaves out the hidden ones (the text column llms.txt and the API read)" \
  "$(sq "SELECT CONCAT(text LIKE '%vodoveds400%', text LIKE '%interns400%', text LIKE '%kampans400%', text LIKE '%cenikbudoucis400%', COALESCE(hledani, 'NULL') LIKE '%vodoveds400%', COALESCE(hledani, 'NULL') LIKE '%interns400%', COALESCE(hledani, 'NULL') LIKE '%kodexs400%') FROM ka_stranky WHERE ids = ${S400_PAGE:-0}")" "1000100"
expect "3.57.1 L1: search_site and the search page find the visible word – never a word only signed-in people, a campaign or a later date see" \
  "$(s400_found vodoveds400)$(s400_found interns400)$(s400_found kodexs400)$(s400_found kampans400)$(s400_found cenikbudoucis400)|$(s400_page vodoveds400)$(s400_page interns400)$(s400_page cenikbudoucis400)" "10000|100"

# (migration 0144, which made the text of pages published before 3.57.1 again, is part of the 4.0 baseline)

sq "DELETE FROM ka_stranky WHERE ids = ${S400_PAGE:-0}" > /dev/null
