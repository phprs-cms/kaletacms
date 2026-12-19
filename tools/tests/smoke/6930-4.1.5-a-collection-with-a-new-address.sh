echo "== 4.1.5: a collection with a new address keeps its lists, locators, linked fields, rules and settings"
mcp create_collection '{"name":"Ref S6930","slug":"ref-s6930","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"ref-s6930","items":[{"name":"Dum S6930","slug":"dum","visible":true},{"name":"Most S6930","slug":"most","visible":true}]}' > /dev/null
# another collection linking to it, a page and a draft listing it, a locator, a saved section, a pop-up, a header variant, the pre-order menu and the screen
mcp create_collection '{"name":"Lide S6930","slug":"lide-s6930","item_pages":true,"fields":[{"label":"Work","type":"text"}]}' > /dev/null
sq "UPDATE ka_kolekce SET pole = '[{\"klic\":\"work\",\"popisek\":\"Work\",\"typ\":\"polozka\",\"kolekce\":\"ref-s6930\"}]' WHERE seo_link = 'lide-s6930'" > /dev/null
mcp save_collection_items '{"collection":"lide-s6930","items":[{"name":"Eva S6930","slug":"eva","visible":true,"values":{"work":"dum"}}]}' > /dev/null
S6930_LIST='{"type":"collection_list","content":{"collection":"ref-s6930","count":10},"children":[{"type":"heading","content":{"text":"[{{nazev}}]"}}]}'
mcp create_page '{"title":"Vypis S6930","slug":"vypis-s6930","content":"<p>x</p>","visible":true}' > "$WORK/response"; S6930_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S6930_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[$S6930_LIST,{\"type\":\"store_locator\",\"content\":{\"collection\":\"ref-s6930\"}},{\"type\":\"heading\",\"content\":{\"text\":\"ref-s6930\"}}]}}" > /dev/null
mcp save_build "{\"id\":${S6930_PAGE:-0},\"build\":{\"v\":1,\"children\":[$S6930_LIST]}}" > /dev/null
sq "INSERT INTO ka_sekce (nazev, prvek) VALUES ('S6930', '{\"typ\":\"kolekce\",\"obsah\":{\"kolekce\":\"ref-s6930\"}}')" > /dev/null
mcp save_popup '{"name":"Okno S6930"}' > "$WORK/response"; S6930_POPUP=$(mcp_value id)
sq "UPDATE ka_popupy SET pravidla = '{\"kde\":\"vybrane\",\"kolekce\":[\"lide-s6930\",\"ref-s6930\"]}' WHERE idpp = ${S6930_POPUP:-0};
  INSERT INTO ka_casti (typ, jazyk, varianta, pravidla) VALUES ('hlavicka', '', 's6930', '{\"kolekce\":[\"ref-s6930\"]}')" > /dev/null
S6930_MENU=$(setting_stored preorder_collection); S6930_SCREEN=$(setting_stored screen_collections)
setting preorder_collection ref-s6930; setting screen_collections lide-s6930,ref-s6930
s6930_names() { curl -s "$B$1" | grep -oE '\[[A-Za-z]+ S6930\]' | tr '\n' ';' || true; }
expect "4.1.5: before the change the page lists both items" "$(s6930_names /vypis-s6930)" "[Dum S6930];[Most S6930];"
# the administrator changes the address in the form
S6930_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'ref-s6930'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=edit&id=${S6930_IDK:-0}"; TOKEN=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=collections&action=save" -d "_csrf=$TOKEN" -d "idk=${S6930_IDK:-0}" --data-urlencode "nazev=Ref S6930" -d seo_link=reference-s6930 -d detail=1 -d admin_menu=1 \
  -d 'pole[0][klic]=place' -d 'pole[0][popisek]=Place' -d 'pole[0][typ]=text'
expect "4.1.5: the list shows the items at the new address, and the text that only reads like the address stays" "$(s6930_names /vypis-s6930)|$(curl -s "$B/vypis-s6930" | grep -c '>ref-s6930<')" "[Dum S6930];[Most S6930];|1"
expect "4.1.5: the published build (list and locator), the draft, the saved section, the linked field and the rules follow" \
  "$(sq "SELECT CONCAT_WS('|', (LENGTH(stavba) - LENGTH(REPLACE(stavba, '\"kolekce\":\"reference-s6930\"', ''))) DIV LENGTH('\"kolekce\":\"reference-s6930\"'), stavba_koncept LIKE '%\"kolekce\":\"reference-s6930\"%',
    (SELECT COUNT(*) FROM ka_sekce WHERE nazev = 'S6930' AND prvek LIKE '%\"kolekce\":\"reference-s6930\"%'), (SELECT pole LIKE '%\"kolekce\":\"reference-s6930\"%' FROM ka_kolekce WHERE seo_link = 'lide-s6930'),
    (SELECT pravidla LIKE '%[\"lide-s6930\",\"reference-s6930\"]%' FROM ka_popupy WHERE idpp = ${S6930_POPUP:-0}), (SELECT pravidla LIKE '%[\"reference-s6930\"]%' FROM ka_casti WHERE varianta = 's6930')) FROM ka_stranky WHERE ids = ${S6930_PAGE:-0}")" "2|1|1|1|1|1"
expect "4.1.5: … and so do the pre-order menu and the screen" "$(setting_stored preorder_collection)|$(setting_stored screen_collections)" "reference-s6930|lide-s6930,reference-s6930"
expect "4.1.5: the old address of an item leads to the new one; the address of the list alone is nobody's redirect" "$(rcode /ref-s6930/dum)|$(rcode /ref-s6930)" "301 $B/reference-s6930/dum|404 "
# over MCP onwards and back to the first address: one step, no loop, also for an item that does not exist
mcp update_collection '{"collection":"reference-s6930","slug":"prace-s6930"}' > /dev/null
expect "4.1.5: a second change over MCP – both old addresses lead straight to the third" "$(rcode /ref-s6930/dum)|$(rcode /reference-s6930/dum)|$(s6930_names /vypis-s6930)" "301 $B/prace-s6930/dum|301 $B/prace-s6930/dum|[Dum S6930];[Most S6930];"
mcp update_collection '{"collection":"prace-s6930","slug":"ref-s6930"}' > /dev/null
expect "4.1.5: back at the first address nothing redirects from it and a missing item is a plain 404" "$(rcode /ref-s6930/dum)|$(rcode /prace-s6930/dum)|$(rcode /reference-s6930/neni)|$(rcode /ref-s6930/neni)" "200 |301 $B/ref-s6930/dum|301 $B/ref-s6930/neni|404 "
setting preorder_collection "$S6930_MENU"; setting screen_collections "$S6930_SCREEN"
sq "DELETE FROM ka_casti WHERE varianta = 's6930'; DELETE FROM ka_popupy WHERE idpp = ${S6930_POPUP:-0}; DELETE FROM ka_sekce WHERE nazev = 'S6930'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s6930%'" > /dev/null
