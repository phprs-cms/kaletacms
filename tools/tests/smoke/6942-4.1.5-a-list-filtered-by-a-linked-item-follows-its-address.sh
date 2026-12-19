echo "== 4.1.5: a list filtered by a linked item keeps its rows when that item gets a new address"
mcp create_collection '{"name":"Znacky S6942","slug":"znacky-s6942","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"znacky-s6942","items":[{"name":"Bosch S6942","slug":"bosch","visible":true},{"name":"Makita S6942","slug":"makita","visible":true}]}' > /dev/null
mcp create_collection '{"name":"Produkty S6942","slug":"produkty-s6942","item_pages":true,"fields":[{"label":"Znacka","type":"text"}]}' > /dev/null
sq "UPDATE ka_kolekce SET pole = '[{\"klic\":\"znacka\",\"popisek\":\"Znacka\",\"typ\":\"polozka\",\"kolekce\":\"znacky-s6942\"},{\"klic\":\"druh\",\"popisek\":\"Druh\",\"typ\":\"text\"}]' WHERE seo_link = 'produkty-s6942'" > /dev/null
mcp save_collection_items '{"collection":"produkty-s6942","items":[{"name":"Vrtacka","slug":"vrtacka","visible":true,"values":{"znacka":"bosch","druh":"bosch"}},{"name":"Pila","slug":"pila","visible":true,"values":{"znacka":"makita"}}]}' > /dev/null
s6942_list() { printf '{"type":"collection_list","content":{"collection":"produkty-s6942","count":9%s},"children":[{"type":"heading","content":{"text":"%s[{{nazev}}]"}}]}' "$2" "$1"; }
mcp create_page '{"title":"Bosch S6942","slug":"nase-s6942","content":"<p>x</p>","visible":true}' > "$WORK/response"; S6942_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S6942_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[$(s6942_list A ',"filter_field":"znacka","filter_value":"bosch"'),$(s6942_list B ',"filter_field":"druh","filter_value":"bosch"')]}}" > /dev/null
s6942_page() { curl -s "$B/nase-s6942" > "$WORK/s6942.html"; echo "$(grep -oE '[AB]\[[A-Za-z]+\]' "$WORK/s6942.html" | tr -d '\n')|$(sq "SELECT CONCAT(stavba LIKE '%\"filtr_hodnota\":\"$1\"%', stavba LIKE '%\"filtr_pole\":\"druh\",\"filtr_hodnota\":\"bosch\"%') FROM ka_stranky WHERE ids = ${S6942_PAGE:-0}")"; }
expect "4.1.5: before the change" "$(s6942_page bosch)" "A[Vrtacka]B[Vrtacka]|11"
S6942_ITEM=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = 'Bosch S6942'")
mcp save_collection_item "{\"collection\":\"znacky-s6942\",\"id\":$S6942_ITEM,\"slug\":\"bosch-professional\"}" > /dev/null
expect "4.1.5: the fixed filter follows; a filter by a text that reads the same stays" "$(s6942_page bosch-professional)" "A[Vrtacka]B[Vrtacka]|11"
mcp save_collection_items "{\"collection\":\"znacky-s6942\",\"items\":[{\"id\":$S6942_ITEM,\"slug\":\"bosch-blue\"}]}" > /dev/null
expect "4.1.5: … also when many items are saved at once" "$(s6942_page bosch-blue)" "A[Vrtacka]B[Vrtacka]|11"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s6942%'" > /dev/null
