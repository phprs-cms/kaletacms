echo "== 4.0.11: the Store locator's map loads in a language version (image/ keeps no language prefix)"
# a page in /en/ wrote data-leaflet="/en/image/vendor/leaflet/" and the map never loaded (0840 only matches [^"]*); App::url: unit 6660, the click: browser 0570
N6640_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); N6640_LANG=$(setting_or_empty additional_languages)
features +jazyky; setting additional_languages en,de
N6640_PAGE=$(sq "SELECT IFNULL(MAX(ids), 0) FROM ka_stranky"); N6640_COLL=$(sq "SELECT IFNULL(MAX(idk), 0) FROM ka_kolekce")
# the preset may log a change and add the class "karta" (Presets::build) – remembered so the cleanup leaves the site as it was
N6640_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol"); N6640_CARD=$(sq "SELECT COUNT(*) FROM ka_tridy WHERE nazev = 'karta'")
mcp create_collection '{"name":"Pobočky 6640","preset":"branches"}' > /dev/null
mcp save_collection_item '{"collection":"pobocky-6640","name":"Brno 6640","slug":"brno-6640","values":{"address":"Náměstí Svobody 1, 602 00 Brno","location":"49.1951, 16.6068"},"visible":true}' > /dev/null
mcp save_collection_item '{"collection":"pobocky-6640","name":"Brno 6640","slug":"brno-6640","language":"en","values":{"address":"Náměstí Svobody 1, 602 00 Brno","location":"49.1951, 16.6068"},"visible":true}' > /dev/null
N6640_LOCATOR='{"v":1,"children":[{"type":"section","children":[{"type":"store_locator","content":{"collection":"pobocky-6640"}}]}]}'
mcp create_page '{"title":"Pobočky 6640","slug":"pobocky-mapa-6640","visible":true}' > /dev/null
N6640_CS=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'pobocky-mapa-6640' AND jazyk = ''")
mcp create_page "{\"title\":\"Branches 6640\",\"slug\":\"branches-map-6640\",\"visible\":true,\"language\":\"en\",\"translation_of\":${N6640_CS:-0}}" > /dev/null
N6640_EN=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'branches-map-6640' AND jazyk = 'en'")
mcp save_build "{\"id\":${N6640_CS:-0},\"publish\":true,\"build\":$N6640_LOCATOR}" > /dev/null
mcp save_build "{\"id\":${N6640_EN:-0},\"publish\":true,\"build\":$N6640_LOCATOR}" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
# n6640_leaflet <path>: the page as a visitor gets it (no cookies, so the page cache answers the second time), then its data-leaflet
n6640_leaflet() { curl -s -o "$WORK/response" "$B$1"; { grep -o 'data-leaflet="[^"]*"' "$WORK/response" || true; } | head -1 | sed 's/^data-leaflet="//;s/"$//'; }
N6640_EN_FIRST=$(n6640_leaflet /en/branches-map-6640); N6640_EN_PREFIXED=$(grep -c '"/en/\(image\|media\)/' "$WORK/response" || true)
expect "4.0.11: the first visit to the /en/ page stored it in the page cache (so the next fetch is the cached copy)" \
  "$(ls "$WORK"/web/storage/cache/stranky/*.html 2>/dev/null | wc -l | tr -d ' ')" 1
N6640_EN_CACHED=$(n6640_leaflet /en/branches-map-6640); N6640_CS_FIRST=$(n6640_leaflet /pobocky-mapa-6640)
expect "4.0.11: the /en/ page, its cached copy and the default-language page point at the shared Leaflet folder; nothing under /en/image/ or /en/media/" \
  "$N6640_EN_FIRST|$N6640_EN_CACHED|$N6640_CS_FIRST|$N6640_EN_PREFIXED" "/image/vendor/leaflet/|/image/vendor/leaflet/|/image/vendor/leaflet/|0"
check "4.0.11: leaflet.js answers from the folder the /en/ page names" 200 "${N6640_EN_FIRST:-/missing/}leaflet.js" "Leaflet 1.9.4"
check "4.0.11: leaflet.css answers from the folder the /en/ page names" 200 "${N6640_EN_FIRST:-/missing/}leaflet.css" "leaflet-marker-icon"
expect "4.0.11: the address the pages wrote before still answers 404 (Front\\Kernel serves no files under /en/)" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$B/en/image/vendor/leaflet/leaflet.js")" "404"

sq "DELETE FROM ka_stavba_revize WHERE ids > $N6640_PAGE; DELETE FROM ka_stranky WHERE ids > $N6640_PAGE; DELETE FROM ka_kolekce WHERE idk > $N6640_COLL; DELETE FROM ka_protokol WHERE idp > $N6640_LOG" > /dev/null
if [ "$N6640_CARD" = 0 ]; then sq "DELETE FROM ka_tridy WHERE nazev = 'karta'" > /dev/null; fi
rm -f "$WORK"/web/storage/cache/stranky/*.html
setting additional_languages "$N6640_LANG"; features --exact "$N6640_EXT"
