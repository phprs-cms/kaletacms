echo "== 4.1.3: an empty field leaves no empty element, a related list in a row and the check before publishing"
# Anna has everything, Bob nothing but his name
mcp create_collection '{"name":"Lide S6844","slug":"lide-s6844","item_pages":true,"fields":[{"label":"Motto","type":"text"},{"label":"Stars","type":"text"},{"label":"Team","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"lide-s6844","items":[{"name":"Anna S6844","slug":"anna","visible":true,"order":1,"values":{"motto":"Motto S6844","stars":"4.5","team":"red"}},{"name":"Bob S6844","slug":"bob","visible":true,"order":2}]}' > /dev/null
mcp save_build '{"collection":"lide-s6844","publish":true,"build":{"v":1,"children":[{"type":"section","children":[
  {"type":"heading","tag":"h1","content":{"text":"{{nazev}}"}},{"type":"heading","tag":"h2","content":{"text":"{{motto}}"}},{"type":"rating","content":{"value":"{{stars}}"}},
  {"id":"lb6844","type":"text","content":{"html":"<p>Motto: {{motto}}</p>"}}]}]}}' > "$WORK/response"
expect "4.1.3: save_build names the label, the number of items and the condition" "$(grep -c 'Motto:' "$WORK/response")|$(grep -o 'visible items: [0-9]*' "$WORK/response" | head -1)|$(grep -c 'conditions.filled' "$WORK/response")" "1|visible items: 1|1"
curl -s -o "$WORK/s6844-anna.html" "$B/lide-s6844/anna"; curl -s -o "$WORK/s6844-bob.html" "$B/lide-s6844/bob"
expect "4.1.3: Anna's page has her motto as a heading and a rating of 4.5, Bob's neither of them (and no rating of 0), his name stays" \
  "$(grep -c '<h2>Motto S6844</h2>' "$WORK/s6844-anna.html")|$(grep -o 'ka-hodnoceni-plne' "$WORK/s6844-anna.html" | head -1)|$(grep -oE '<strong aria-hidden="true">4[.,]5' "$WORK/s6844-anna.html" | wc -l | tr -d ' ')|$(grep -c '<h2></h2>' "$WORK/s6844-bob.html")|$(grep -c 'hodnoceni' "$WORK/s6844-bob.html")|$(grep -c '<h1>Bob S6844</h1>' "$WORK/s6844-bob.html")" \
  "1|ka-hodnoceni-plne|1|0|0|1"
# on an ordinary page: each row lists its team; Bob has none
mcp create_page '{"title":"Tymy S6844","slug":"tymy-s6844","content":"<p>x</p>","visible":true}' > "$WORK/response"; S6844_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S6844_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s6844\",\"count\":10},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"[{{nazev}}]\"}},{\"type\":\"container\",\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s6844\",\"count\":10,\"filter_field\":\"team\",\"filter_value\":\"{{team}}\",\"empty\":\"\"},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"[in {{nazev}}]\"}}]}]}]}]}}" > /dev/null
curl -s -o "$WORK/s6844-page.html" "$B/tymy-s6844"
expect "4.1.3: the list in Anna's row shows her team, the one in Bob's row nobody" "$(grep -oE '\[(in )?[A-Za-z]+ S6844\]' "$WORK/s6844-page.html" | tr '\n' ';')" "[Anna S6844];[in Anna S6844];[Bob S6844];"
# a component: the anchor inside it is named by save_build and by the builder's save
mcp save_component '{"name":"Karta S6844"}' > "$WORK/response"; S6844_COMP=$(mcp_value id)
mcp save_build "{\"component\":${S6844_COMP:-0},\"build\":{\"v\":1,\"children\":[{\"id\":\"an6844\",\"type\":\"heading\",\"anchor\":\"kotva-s6844\",\"content\":{\"text\":\"Karta\"}}]}}" > "$WORK/response"
expect "4.1.3: save_build names an anchor inside a component" "$(grep -c 'kotva-s6844.\{1,60\}not written' "$WORK/response")" "1"
curl -s -b "$JAR" "$B/admin.php?module=components&action=builder&id=${S6844_COMP:-0}" > "$WORK/s6844-builder.html"
expect "4.1.3: … and the builder has it for the check before publishing" "$(grep -o '"prijemci":\[{"id":"an6844"' "$WORK/s6844-builder.html" | wc -l | tr -d ' ')" "1"
S6844_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'lide-s6844'")
curl -s -b "$JAR" "$B/admin.php?module=collections&action=builder&id=${S6844_IDK:-0}" > "$WORK/s6844-builder.html"
expect "4.1.3: … and the label in the builder of an item template" "$(grep -o '"prijemci":\[{"id":"lb6844"' "$WORK/s6844-builder.html" | wc -l | tr -d ' ')" "1"
