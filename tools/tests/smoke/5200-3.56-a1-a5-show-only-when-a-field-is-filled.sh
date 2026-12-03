echo "== 3.56 A1/A5: \"show only when a field is filled\" on an item page and in list rows, the default item template, the page cache, an application form"
# Anna has a phone and group a, Bob group a only, Cyril nothing. The collection has no template of its own: the generated one (A5).
mcp create_collection '{"name":"Kontakty S5200","slug":"kontakty-s5200","item_pages":true,"fields":[{"label":"Telefon","type":"text"},{"label":"Skupina","type":"text"},{"label":"Bio","type":"html"}]}' > /dev/null
mcp save_collection_items '{"collection":"kontakty-s5200","items":[{"name":"Anna S5200","slug":"anna","visible":true,"order":1,"values":{"telefon":"123 456","skupina":"a","bio":"<p>Ahoj od Anny.</p>"}},{"name":"Bob S5200","slug":"bob","visible":true,"order":2,"values":{"skupina":"a"}},{"name":"Cyril S5200","slug":"cyril","visible":true,"order":3}]}' > /dev/null
s5200_head() { curl -s -D "$WORK/s5200-$2.head" -o "$WORK/s5200-$2.html" "$B/kontakty-s5200/$1"; }
s5200_head anna anna; s5200_head bob bob; s5200_head bob bob-again
expect "3.56 A5: the default template – Anna's page shows \"Telefon: 123 456\" and her bio, Bob's page no \"Telefon:\" label and no empty text block; Bob's second visit comes from the page cache" \
  "$(grep -c '<strong>Telefon:</strong> 123 456' "$WORK/s5200-anna.html")|$(grep -c '<p>Ahoj od Anny.</p>' "$WORK/s5200-anna.html")|$(grep -c 'Telefon:' "$WORK/s5200-bob.html")|$(grep -c '<strong>Skupina:</strong> a' "$WORK/s5200-bob.html")|$(grep -c '<div class="ka-text"></div>' "$WORK/s5200-bob.html")|$(grep -ci '^x-cache: kaleta' "$WORK/s5200-bob-again.head")" \
  "1|1|0|1|0|1"

# a template of its own: a heading only when the phone is filled, and a list of all contacts whose rows show "tel" only for a filled phone
mcp save_build '{"collection":"kontakty-s5200","publish":true,"build":{"v":1,"children":[{"type":"section","children":[
  {"type":"heading","tag":"h1","content":{"text":"{{nazev}}"}},
  {"type":"heading","tag":"h2","content":{"text":"Kontakt S5200"},"conditions":{"filled":["telefon"]}},
  {"type":"text","content":{"html":"<p>Tel {{telefon}}</p>"},"conditions":{"filled":["telefon","skupina"]}},
  {"type":"collection_list","content":{"collection":"kontakty-s5200","count":10},"children":[{"type":"heading","tag":"h3","content":{"text":"[{{nazev}}]"}},{"type":"text","content":{"html":"<p>row-tel:{{telefon}}</p>"},"conditions":{"filled":["telefon"]}}]}
]}]}}' > "$WORK/response"
mcp get_build '{"collection":"kontakty-s5200"}' > "$WORK/response"; mcp_text
expect "3.56 A1: save_build keeps the condition and get_build returns it in English (\"filled\")" "$(grep -c '"conditions":{"filled":\["telefon"\]}' "$WORK/text")" "1"
s5200_head anna anna; s5200_head bob bob; s5200_head bob bob-again; s5200_head cyril cyril
expect "3.56 A1: the heading shows on Anna's page and not on Bob's; \"any of\" shows the text for Bob (group only) and not for Cyril" \
  "$(grep -c 'Kontakt S5200' "$WORK/s5200-anna.html")|$(grep -c 'Kontakt S5200' "$WORK/s5200-bob.html")|$(grep -c '<p>Tel </p>' "$WORK/s5200-bob.html")|$(grep -c '<p>Tel ' "$WORK/s5200-cyril.html")|$(grep -c '{{' "$WORK/s5200-cyril.html")" \
  "1|0|1|0|0"
expect "3.56 A1: in the list rows the condition reads the row's item – one row-tel (Anna's), three rows; the page answers from the cache on the second visit" \
  "$(grep -o 'row-tel:[^<]*' "$WORK/s5200-bob.html" | tr '\n' ';')|$(grep -o '\[[A-Za-z]* S5200\]' "$WORK/s5200-bob.html" | wc -l | tr -d ' ')|$(grep -ci '^x-cache: kaleta' "$WORK/s5200-bob-again.head")" \
  "row-tel:123 456;|3|1"
# on an ordinary page there is no item: an element with the condition is left out (never a bare {{telefon}}), the list rows still read their items
mcp create_page '{"title":"Stranka S5200","slug":"stranka-s5200","content":"<p>x</p>","visible":true}' > "$WORK/response"; S5200_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S5200_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"Page tel {{telefon}}\"},\"conditions\":{\"filled\":[\"telefon\"]}},{\"type\":\"collection_list\",\"content\":{\"collection\":\"kontakty-s5200\",\"count\":10},\"children\":[{\"type\":\"text\",\"content\":{\"html\":\"<p>row-tel:{{telefon}}</p>\"},\"conditions\":{\"filled\":[\"telefon\"]}}]}]}]}}" > /dev/null
curl -s -o "$WORK/s5200-page.html" "$B/stranka-s5200"; curl -s -D "$WORK/s5200-page-again.head" -o /dev/null "$B/stranka-s5200"
expect "3.56 A1: an ordinary page – the element is hidden, the rows show Anna's phone only, the page is cached" \
  "$(grep -c 'Page tel' "$WORK/s5200-page.html")|$(grep -o 'row-tel:[^<]*' "$WORK/s5200-page.html" | tr '\n' ';')|$(grep -ci '^x-cache: kaleta' "$WORK/s5200-page-again.head")" \
  "0|row-tel:123 456;|1"
expect "3.56 A1: a bare string or a bad key is refused with the English message" \
  "$(mcp save_build "{\"id\":${S5200_PAGE:-0},\"build\":{\"v\":1,\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"x\"},\"conditions\":{\"filled\":\"telefon\"}}]}}" | grep -c 'filled.\{1,8\}condition is a list of 1')" "1"

# an application form: someone without Applications cannot publish it under the new condition (ApplicationForms::showsIn – any condition on its path)
S5200_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +applications +poptavky
S5200_NOW=$(site_time); S5200_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
S5200_ED_TOKEN="kaleta_$(openssl rand -hex 24)"
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s5200-editor', '', 'Editor S5200', 'editor-s5200@example.com', 'en', 1, '$S5200_NOW', '$S5200_NOW', 0, 'off')" > /dev/null
S5200_ED=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's5200-editor'")
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($S5200_ED, 'appearance_area'), ($S5200_ED, 'pages');
  INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) VALUES ($S5200_ED, 's5200 editor', 'full', 'all', SHA2('$S5200_ED_TOKEN', 256), '$S5200_NOW')" > /dev/null
s5200_form() { echo "{\"v\":1,\"deti\":[{\"id\":\"sek5200\",\"typ\":\"sekce\"$1,\"deti\":[{\"id\":\"frm5200\",\"typ\":\"formular\",\"obsah\":{\"nazev\":\"Apply\",\"ucel\":\"uchazec\",\"pole\":[{\"typ\":\"text\",\"popisek\":\"Name\"}]}}]}]}"; }
mcp save_build "{\"id\":${S5200_PAGE:-0},\"publish\":true,\"build\":$(s5200_form '')}" > /dev/null
expect "3.56 A1: the editor's connection cannot publish the application form under \"filled\" (in English) – the published build stays" \
  "$(mcp_call "$S5200_ED_TOKEN" save_build "{\"id\":${S5200_PAGE:-0},\"publish\":true,\"build\":$(s5200_form ',"podminky":{"vyplneno":["telefon"]}')}" | grep -c 'can hide a job application form or add another form with a file field')|$(sq "SELECT stavba LIKE '%vyplneno%' FROM ka_stranky WHERE ids = ${S5200_PAGE:-0}")" \
  "1|0"
features --exact "$S5200_EXT"
sq "DELETE FROM ka_api_tokeny WHERE idu = ${S5200_ED:-0}; DELETE FROM ka_uzivatele_prava WHERE fk_id_user = ${S5200_ED:-0}; DELETE FROM ka_uzivatele WHERE user = 's5200-editor';
  DELETE FROM ka_stavba_revize WHERE ids = ${S5200_PAGE:-0}; DELETE FROM ka_stranky WHERE ids = ${S5200_PAGE:-0}" > /dev/null
