echo "== 4.0.13: a Collection list in groups by a field's value (stores by district), over MCP and on the published page"
# the rendering itself: unit 6710; the editor: browser 0580
N6660_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); N6660_LANG=$(setting_or_empty additional_languages)
features +jazyky; setting additional_languages en
N6660_PAGE=$(sq "SELECT IFNULL(MAX(ids), 0) FROM ka_stranky"); N6660_COLL=$(sq "SELECT IFNULL(MAX(idk), 0) FROM ka_kolekce")
N6660_ITEM=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_kolekce_polozky"); N6660_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
mcp create_collection '{"name":"Predajne 6660","slug":"predajne-6660","fields":[{"label":"Okres","type":"text"}]}' > /dev/null
n6660_item() { mcp save_collection_item "{\"collection\":\"predajne-6660\",\"name\":\"$1\",\"slug\":\"$2\",\"values\":{\"okres\":\"$3\"},\"visible\":true${4:-}}" > /dev/null; }
n6660_item "Alfa 6660" alfa-6660 "Trenčín"; n6660_item "Beta 6660" beta-6660 "Žilina"; n6660_item "Gama 6660" gama-6660 "Trenčín"; n6660_item "Delta 6660" delta-6660 ""
n6660_item "Echo 6660" echo-6660 "Trencin EN" ',"language":"en"'
mcp create_page '{"title":"Predajne 6660","slug":"predajne-6660-stranka","visible":true}' > /dev/null
N6660_CS=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'predajne-6660-stranka' AND jazyk = ''")
mcp create_page "{\"title\":\"Stores 6660\",\"slug\":\"stores-6660\",\"visible\":true,\"language\":\"en\",\"translation_of\":${N6660_CS:-0}}" > /dev/null
N6660_EN=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'stores-6660' AND jazyk = 'en'")
# n6660_build <id> <content of the list, English keys>: a page with an h1 and the list (a card is the name in a paragraph), published
n6660_build() {
  mcp save_build "{\"id\":${1:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"children\":[{\"type\":\"heading\",\"tag\":\"h1\",\"content\":{\"text\":\"Predajne\"}},
    {\"id\":\"g6660list\",\"type\":\"collection_list\",\"content\":{\"collection\":\"predajne-6660\",$2},\"style\":{\"base\":{\"display\":\"grid\",\"columns\":\"auto:16rem\"}},
    \"children\":[{\"type\":\"text\",\"content\":{\"html\":\"<p>[{{nazev}}]</p>\"}}]}]}]}}"
  rm -f "$WORK"/web/storage/cache/stranky/*.html
}
# n6660_get <path> [curl args]: the headings of the groups and the cards, as a visitor gets the page
n6660_get() { curl -s -o "$WORK/response" "$B$1" "${@:2}"; printf '%s / %s' "$({ grep -o 'class="ka-skupina-nadpis">[^<]*' "$WORK/response" || true; } | sed 's/.*">//' | paste -sd'|' -)" \
  "$({ grep -o '\[[A-Za-z]* 6660\]' "$WORK/response" || true; } | tr -d '[]' | sed 's/ 6660//' | paste -sd'|' -)"; }

n6660_build "$N6660_CS" '"count":150,"group_field":"okres","group_kicker":"Okres","group_other":"Iné","group_tag":"h2","group_class":"karta"' > "$WORK/response"
expect "4.0.13: a grouped list saves with the English keys over MCP; Maximum items 150 stays (the limit is 500)" \
  "$(sq "SELECT CONCAT(JSON_EXTRACT(stavba, '$.deti[0].deti[1].obsah.pocet'), '|', JSON_UNQUOTE(JSON_EXTRACT(stavba, '$.deti[0].deti[1].obsah.skupina_pole')), '|', JSON_UNQUOTE(JSON_EXTRACT(stavba, '$.deti[0].deti[1].obsah.skupina_stitek'))) FROM ka_stranky WHERE ids = ${N6660_CS:-0}")" \
  "150|okres|Okres"
expect "4.0.13: the published page – a heading per district in the order of the list, the cards under them, the items without a district last under „Iné“" \
  "$(n6660_get /predajne-6660-stranka)" "Trenčín|Žilina|Iné / Alfa|Gama|Beta|Delta"
expect "4.0.13: one wrapper, a section and a small text per group, the list's grid on every group (.s-<id>), no id of the style" \
  "$(grep -o 'class="ka-skupiny"' "$WORK/response" | wc -l | tr -d ' ')|$(grep -o '<section class="ka-skupina karta">' "$WORK/response" | wc -l | tr -d ' ')|$(grep -o '<p class="ka-skupina-stitek">Okres</p>' "$WORK/response" | wc -l | tr -d ' ')|$(grep -o '<div class="s-g6660list">' "$WORK/response" | wc -l | tr -d ' ')|$(grep -c 'id="s-g6660list"' "$WORK/response" || true)" \
  "1|3|3|3|0"
expect "4.0.13: a page without a grouped list has none of its markup or rules" "$(curl -s "$B/" | grep -c 'ka-skupin' || true)" "0"
rm -f "$WORK"/web/storage/cache/stranky/*.html; n6660_get /predajne-6660-stranka > /dev/null
expect "4.0.13: the second anonymous visit comes from the page cache, the same groups" "$(n6660_get /predajne-6660-stranka)|$(ls "$WORK"/web/storage/cache/stranky/*.html 2>/dev/null | wc -l | tr -d ' ')" \
  "Trenčín|Žilina|Iné / Alfa|Gama|Beta|Delta|1"
n6660_item "Fox 6660" fox-6660 "Nitra"
expect "4.0.13: a store in a new district appears as a new group by itself (a saved item clears the page cache)" "$(n6660_get /predajne-6660-stranka)" "Trenčín|Žilina|Nitra|Iné / Alfa|Gama|Beta|Fox|Delta"

n6660_build "$N6660_CS" '"count":2,"pagination":true,"group_field":"okres","group_other":"Iné","sort":"field","sort_field":"okres"' > /dev/null
expect "4.0.13: sorted by the district the groups come A–Z (the items without one last); Maximum items 2 per page counts the cards after grouping" \
  "$(n6660_get /predajne-6660-stranka)|$(grep -o 'href="[^"]*s-g6660list=[0-9]"' "$WORK/response" | wc -l | tr -d ' ')" "Nitra|Trenčín / Fox|Alfa|2"
expect "4.0.13: page 2 continues the cut group under its heading again; page 3 the rest" \
  "$(n6660_get '/predajne-6660-stranka?s-g6660list=2')|$(n6660_get '/predajne-6660-stranka?s-g6660list=3')" "Trenčín|Žilina / Gama|Beta|Iné / Delta"

n6660_build "$N6660_CS" '"group_field":"okres","filter_field":"okres","filters":true' > /dev/null
expect "4.0.13: visitor filter buttons narrow the groups to the district chosen" \
  "$(n6660_get /predajne-6660-stranka -G --data-urlencode 'f-g6660list=Žilina')|$(grep -o 'class="ka-kolekce-filtry"' "$WORK/response" | wc -l | tr -d ' ')" "Žilina / Beta|1"
n6660_build "$N6660_EN" '"group_field":"okres"' > /dev/null
expect "4.0.13: the /en/ page groups only the English items, under their own values" "$(n6660_get /en/stores-6660)" "Trencin EN / Echo"

n6660_build "$N6660_CS" '"group_field":"neni"' > "$WORK/response"
expect "4.0.13: save_build reports a group field the collection does not have; the page shows the cards without groups" \
  "$(grep -c 'groups by \\u201cneni\\u201d\|groups by “neni”' "$WORK/response" || true)|$(n6660_get /predajne-6660-stranka)" "1| / Alfa|Beta|Delta|Fox|Gama"
mcp save_build "{\"id\":${N6660_CS:-0},\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"children\":[{\"type\":\"heading\",\"tag\":\"h1\",\"content\":{\"text\":\"Predajne\"}},{\"type\":\"store_locator\",\"content\":{\"collection\":\"neni-6660\"}}]}]}}" > "$WORK/response"
expect "4.0.13: save_build reports a Store locator with no collection to show" "$(grep -c 'store locator has no collection to show' "$WORK/response" || true)" "1"

# the editor's canvas (the draft with the editor's marks) with a shared class of the site on every group
sq "INSERT INTO ka_tridy (nazev, styl, css) VALUES ('b6660-box', '{\"zaklad\":{\"pozadi\":\"plocha\"}}', '')"
mcp save_build "{\"id\":${N6660_CS:-0},\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"children\":[{\"id\":\"g6660list\",\"type\":\"collection_list\",\"content\":{\"collection\":\"predajne-6660\",\"group_field\":\"okres\",\"group_tag\":\"h3\",\"group_class\":\"b6660-box\"},\"style\":{\"base\":{\"display\":\"grid\",\"columns\":\"3\"}},\"children\":[{\"type\":\"text\",\"content\":{\"html\":\"<p>[{{nazev}}]</p>\"}}]}]}]}}" > /dev/null
check "4.0.13: the editor's canvas draws a grouped list with a site class on its groups" 200 "/predajne-6660-stranka?build=koncept&editor=1" '<section class="ka-skupina b6660-box"><h3 class="ka-skupina-nadpis">Trenčín</h3>'
sq "DELETE FROM ka_stavba_revize WHERE ids > $N6660_PAGE; DELETE FROM ka_stranky WHERE ids > $N6660_PAGE; DELETE FROM ka_kolekce_polozky WHERE idp > $N6660_ITEM; DELETE FROM ka_kolekce WHERE idk > $N6660_COLL; DELETE FROM ka_protokol WHERE idp > $N6660_LOG; DELETE FROM ka_tridy WHERE nazev = 'b6660-box'" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
setting additional_languages "$N6660_LANG"; features --exact "$N6660_EXT"
