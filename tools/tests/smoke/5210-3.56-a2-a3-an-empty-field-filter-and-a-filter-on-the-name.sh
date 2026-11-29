echo "== 3.56 A2/A3: a related list on an item page with an empty {{field}} lists nothing; elsewhere and with visitor buttons as before; a filter on the name"
# the contacts of 5200: Anna and Bob in group a, Cyril in none
mcp save_build '{"collection":"kontakty-s5200","publish":true,"build":{"v":1,"children":[{"type":"section","children":[
  {"type":"heading","tag":"h1","content":{"text":"{{nazev}}"}},
  {"type":"collection_list","content":{"collection":"kontakty-s5200","filter_field":"skupina","filter_value":"{{skupina}}","empty_text":"Nikdo S5210","count":10},"children":[{"type":"heading","tag":"h3","content":{"text":"[rel:{{nazev}}]"}}]},
  {"type":"collection_list","content":{"collection":"kontakty-s5200","filter_field":"skupina","filter_value":"{{skupina}}","filters":true,"count":10},"children":[{"type":"heading","tag":"h3","content":{"text":"[btn:{{nazev}}]"}}]}
]}]}}' > /dev/null
curl -s -o "$WORK/s5210-anna.html" "$B/kontakty-s5200/anna"; curl -s -o "$WORK/s5210-cyril.html" "$B/kontakty-s5200/cyril"
curl -s -D "$WORK/s5210-cyril-again.head" -o /dev/null "$B/kontakty-s5200/cyril"
s5210_rows() { grep -o "\[$1:[A-Za-z]* S5200\]" "$2" | tr '\n' ';'; }
expect "3.56 A2: Anna (group a) – the related list shows her group; Cyril (no group) – the empty text, no card, and the page comes from the cache on the second visit" \
  "$(s5210_rows rel "$WORK/s5210-anna.html")|$(s5210_rows rel "$WORK/s5210-cyril.html")|$(grep -c 'Nikdo S5210' "$WORK/s5210-cyril.html")|$(grep -ci '^x-cache: kaleta' "$WORK/s5210-cyril-again.head")" \
  "[rel:Anna S5200];[rel:Bob S5200];||1|1"
expect "3.56 A2: the list with visitor filter buttons is unchanged – on Cyril's page it lists everyone" \
  "$(s5210_rows btn "$WORK/s5210-cyril.html")" "[btn:Anna S5200];[btn:Bob S5200];[btn:Cyril S5200];"
# the same list on an ordinary page (no item): everyone, as on 3.55 (System status reports it later, part D); a filter on the name (A3)
mcp create_page '{"title":"Stranka S5210","slug":"stranka-s5210","content":"<p>x</p>","visible":true}' > "$WORK/response"; S5210_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S5210_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"children\":[
  {\"type\":\"collection_list\",\"content\":{\"collection\":\"kontakty-s5200\",\"filter_field\":\"skupina\",\"filter_value\":\"{{skupina}}\",\"empty_text\":\"Nikdo S5210\",\"count\":10},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"[rel:{{nazev}}]\"}}]},
  {\"type\":\"collection_list\",\"content\":{\"collection\":\"kontakty-s5200\",\"filter_field\":\"nazev\",\"filter_value\":\"Bob S5200\",\"count\":10},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"[name:{{nazev}}]\"}}]},
  {\"type\":\"collection_list\",\"content\":{\"collection\":\"kontakty-s5200\",\"filter_field\":\"seo\",\"filter_value\":\"cyril\",\"count\":10},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"[seo:{{nazev}}]\"}}]}
]}]}}" > /dev/null
curl -s -o "$WORK/s5210-page.html" "$B/stranka-s5210"
expect "3.56 A2/A3: on an ordinary page the {{skupina}} list lists everyone as before; a filter on Name and on the address lists that one item" \
  "$(s5210_rows rel "$WORK/s5210-page.html")|$(s5210_rows name "$WORK/s5210-page.html")|$(s5210_rows seo "$WORK/s5210-page.html")" \
  "[rel:Anna S5200];[rel:Bob S5200];[rel:Cyril S5200];|[name:Bob S5200];|[seo:Cyril S5200];"
sq "DELETE FROM ka_stavba_revize WHERE ids = ${S5210_PAGE:-0}; DELETE FROM ka_stranky WHERE ids = ${S5210_PAGE:-0}" > /dev/null
mcp delete_collection '{"collection":"kontakty-s5200"}' > /dev/null
