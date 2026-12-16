echo "== 4.0.13: the ready-made Store map section and the Branches preset's list page (the locator with a side panel, then the stores by region)"
# the build itself and the preset: unit 6720; the builder, phone, dark and keyboard: browser 0590
N6670_PAGE=$(sq "SELECT IFNULL(MAX(ids), 0) FROM ka_stranky"); N6670_COLL=$(sq "SELECT IFNULL(MAX(idk), 0) FROM ka_kolekce")
N6670_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
N6670_CARD=$(sq "SELECT COUNT(*) FROM ka_tridy WHERE nazev = 'karta'"); N6670_HEADING=$(sq "SELECT COUNT(*) FROM ka_tridy WHERE nazev = 'nadpis-sekce'")
# the section binds to the oldest Branches collection: the ones earlier sections made step aside for the run (put back at the end)
# (a section must not set its own EXIT trap – that is bootstrap.sh's clean-up; a command that fails ends the whole suite under
# set -e, so no later section ever sees them moved; n6670_restore is the one way back and runs on the section's only exit)
N6670_EARLIER=$(sq "SELECT IFNULL(GROUP_CONCAT(idk), '') FROM ka_kolekce WHERE preset = 'branches'")
[ -n "$N6670_EARLIER" ] && sq "UPDATE ka_kolekce SET preset = '' WHERE idk IN ($N6670_EARLIER)" > /dev/null
n6670_restore() {
  sq "UPDATE ka_kolekce SET pole = REPLACE(pole, '\"poloha6670\"', '\"poloha\"') WHERE pole LIKE '%poloha6670%'" > /dev/null
  if [ -n "$N6670_EARLIER" ]; then sq "UPDATE ka_kolekce SET preset = 'branches' WHERE idk IN ($N6670_EARLIER)" > /dev/null; fi
}
# n6670_build <ids> <column>: the store map elements of a page's build – one line per locator or list, then each text inside the list
n6670_build() { sq "SELECT $2 FROM ka_stranky WHERE ids = ${1:-0}" > "$WORK/n6670.json"; php -r '
  $walk = function (array $p, bool $in) use (&$walk): void { $o = $p["obsah"] ?? []; $t = $p["typ"] ?? "";
    if ($t === "pobocky") { echo "locator:", $o["kolekce"], ":", $o["rozlozeni"], "\n"; }
    if ($t === "kolekce") { echo "list:", $o["kolekce"], ":", $o["razeni"], ":", $o["razeni_pole"], ":", $o["skupina_pole"] ?? "-", "\n"; $in = true; }
    if ($in && $t === "text") { echo "text:", $o["html"], "\n"; }
    foreach ($p["deti"] ?? [] as $d) { $walk($d, $in); } };
  $walk(["deti" => json_decode((string) file_get_contents($argv[1]), true)["deti"] ?? []], false);' -- "$WORK/n6670.json" | tr '\n' '|'; }

mcp create_collection '{"name":"Pobočky 6670","preset":"branches"}' > "$WORK/response"
N6670_LIST_PAGE=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'pobocky-6670'")
expect "4.0.13: a new Branches collection ends with the text field region; its hidden list page is the store map bound to it" \
  "$(sq "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(pole, CONCAT('\$[', JSON_LENGTH(pole) - 1, '].klic'))), '|', JSON_UNQUOTE(JSON_EXTRACT(pole, CONCAT('\$[', JSON_LENGTH(pole) - 1, '].typ'))), '|', JSON_UNQUOTE(JSON_EXTRACT(pole, '\$[1].klic'))) FROM ka_kolekce WHERE seo_link = 'pobocky-6670'")#$(sq "SELECT zobrazit FROM ka_stranky WHERE ids = ${N6670_LIST_PAGE:-0}")#$(n6670_build "$N6670_LIST_PAGE" stavba)" \
  "region|text|location#0#locator:pobocky-6670:panel|list:pobocky-6670:pole:region:region|text:<p><strong>{{nazev}}</strong></p>|text:<p>{{address}}</p>|"
contains -q 'mapa-pobocek' "$WORK/response" && echo "  ok     4.0.13: create_collection's how_to_use names the section that adds the map" || { echo "  CHYBA  how_to_use without mapa-pobocek"; head -c 400 "$WORK/response"; ERRORS=$((ERRORS+1)); }
# three stores in two regions: by name Brno, Praha, Zlín; by region (Hlavní město Praha, Jihomoravský kraj, Zlínský kraj) Praha, Brno, Zlín – Zlín has no location
mcp save_collection_item '{"collection":"pobocky-6670","name":"Brno 6670","slug":"brno-6670","values":{"address":"Náměstí Svobody 1, Brno","location":"49.1951, 16.6068","region":"Jihomoravský kraj"},"visible":true}' > /dev/null
mcp save_collection_item '{"collection":"pobocky-6670","name":"Praha 6670","slug":"praha-6670","values":{"address":"Václavské náměstí 1, Praha","location":"50.0813, 14.4275","region":"Hlavní město Praha"},"visible":true}' > /dev/null
mcp save_collection_item '{"collection":"pobocky-6670","name":"Zlín 6670","slug":"zlin-6670","values":{"address":"Náměstí Míru 1, Zlín","region":"Zlínský kraj"},"visible":true}' > /dev/null
# a fourth store whose region is still empty (a collection that just gained the field): it belongs after every region, without a heading
mcp save_collection_item '{"collection":"pobocky-6670","name":"Kolín 6670","slug":"kolin-6670","values":{"address":"Karlovo náměstí 1, Kolín"},"visible":true}' > /dev/null
mcp create_page '{"title":"Mapa 6670","slug":"mapa-6670","visible":true}' > /dev/null
N6670_MAP=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'mapa-6670'")
mcp insert_section "{\"id\":${N6670_MAP:-0},\"section\":\"mapa-pobocek\"}" > "$WORK/response"
expect "4.0.13: insert_section mapa-pobocek binds the locator and the list to the oldest Branches collection, grouped by its region; the class nadpis-sekce is created" \
  "$(n6670_build "$N6670_MAP" stavba_koncept)#$(sq "SELECT COUNT(*) FROM ka_tridy WHERE nazev = 'nadpis-sekce'")" \
  "locator:pobocky-6670:panel|list:pobocky-6670:pole:region:region|text:<p><strong>{{nazev}}</strong></p>|text:<p>{{address}}</p>|#1"
mcp publish_build "{\"id\":${N6670_MAP:-0}}" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/response" "$B/mapa-6670"
# the list below the locator: what follows the locator's last paragraph
php -r '$h = (string) file_get_contents($argv[1]); $at = strpos($h, "ka-pobocky--panel"); $end = $at === false ? false : strpos($h, "data-prazdne hidden", $at); file_put_contents($argv[2], $end === false ? "" : substr($h, $end));' -- "$WORK/response" "$WORK/n6670-list.html"
N6670_ORDER=$(php -r '$h = (string) file_get_contents($argv[1]); $p = array_map(fn ($n) => strpos($h, $n . " 6670"), ["Praha", "Brno", "Zlín"]); echo in_array(false, $p, true) ? "missing" : ($p[0] < $p[1] && $p[1] < $p[2] ? "by region" : "other");' -- "$WORK/n6670-list.html")
expect "4.0.13: the published page: the map beside the side panel, its h2, the stores below sorted by region (Praha, Brno, Zlín), Náměstí Míru in muted text" \
  "$(grep -o 'class="[^"]*ka-pobocky--panel' "$WORK/response" | wc -l | tr -d ' ')|$(grep -c '>Kde nás najdete</h2>' "$WORK/response")|$N6670_ORDER|$(grep -c '<p>Náměstí Míru 1, Zlín</p>' "$WORK/n6670-list.html")" "1|1|by region|1"
expect "4.0.13: Zlín without a location is in the locator's list without data-lat; the two located stores carry theirs" \
  "$(grep -o '<li data-text="zlín 6670[^"]*"' "$WORK/response" | wc -l | tr -d ' ')|$(grep -c 'data-lat="49.1951" data-lng="16.6068"' "$WORK/response")|$(grep -c 'data-lat="50.0813" data-lng="14.4275"' "$WORK/response")" "1|1|1"
grep -q 'data-mapa aria-controls=' "$WORK/response" && grep -q 'data-nejblizsi' "$WORK/response" && echo "  ok     4.0.13: with located stores the map button and Nearest to me are there" || { echo "  CHYBA  store map controls"; ERRORS=$((ERRORS+1)); }
N6670_HEADINGS=$({ grep -o '<h3[^>]*>[^<]*</h3>' "$WORK/n6670-list.html" || true; } | sed 's/<[^>]*>//g' | tr '\n' '|')
expect "4.0.13 (grouped list): the region headings are h3 under the section's h2, A–Z" "$N6670_HEADINGS" "Hlavní město Praha|Jihomoravský kraj|Zlínský kraj|"
N6670_LAST=$(php -r '$h = (string) file_get_contents($argv[1]); $z = strpos($h, "Zlín 6670"); $k = strpos($h, "Kolín 6670"); echo $z === false || $k === false ? "missing" : ($z < $k ? "last" : "first");' -- "$WORK/n6670-list.html")
expect "4.0.13 (grouped list): the store without a region comes after every region, under no heading of its own" "$N6670_LAST" "last"
# the Branches collection's own list page, once published and shown: the same store map under its h1, regions as h2
mcp update_page "{\"id\":${N6670_LIST_PAGE:-0},\"visible\":true}" > /dev/null
mcp publish_build "{\"id\":${N6670_LIST_PAGE:-0}}" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/response" "$B/pobocky-6670"
php -r '$h = (string) file_get_contents($argv[1]); $at = strpos($h, "ka-pobocky--panel"); $end = $at === false ? false : strpos($h, "data-prazdne hidden", $at); file_put_contents($argv[2], $end === false ? "" : substr($h, $end));' -- "$WORK/response" "$WORK/n6670-list.html"
expect "4.0.13 (grouped list): the list page of the Branches collection shows the map and the regions as h2 under its h1, the store without a region last" \
  "$(grep -o 'class="[^"]*ka-pobocky--panel' "$WORK/response" | wc -l | tr -d ' ')|$({ grep -o '<h2[^>]*>[^<]*</h2>' "$WORK/n6670-list.html" || true; } | sed 's/<[^>]*>//g' | tr '\n' '|')$(php -r '$h = (string) file_get_contents($argv[1]); $z = strpos($h, "Zlín 6670"); $k = strpos($h, "Kolín 6670"); echo $z === false || $k === false ? "missing" : ($z < $k ? "last" : "first");' -- "$WORK/n6670-list.html")" \
  "1|Hlavní město Praha|Jihomoravský kraj|Zlínský kraj|last"
check "4.0.13: the builder's hover preview of the section shows the site's own stores" 200 /_sekce/mapa-pobocek "Brno 6670"
expect "4.0.13: the browser never keeps that preview (the stores change); a section without the site's data keeps its 5 minutes" \
  "$(curl -s -D - -o /dev/null -b "$JAR" "$B/_sekce/mapa-pobocek" | grep -i '^cache-control:' | tr -d '\r' | cut -d' ' -f2-)|$(curl -s -D - -o /dev/null -b "$JAR" "$B/_sekce/pobocky" | grep -i '^cache-control:' | tr -d '\r' | cut -d' ' -f2-)" \
  "no-store|private, max-age=300"
# a language version: the heading in the page's language (the section is the page's last), the same binding
mcp create_page '{"title":"Map 6670","slug":"map-6670","language":"en"}' > /dev/null
N6670_EN=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'map-6670' AND jazyk = 'en'")
mcp insert_section "{\"id\":${N6670_EN:-0},\"section\":\"mapa-pobocek\"}" > /dev/null
expect "4.0.13: inserted into an English page the section has the English heading and the same binding" \
  "$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba_koncept, CONCAT('\$.deti[', JSON_LENGTH(stavba_koncept, '\$.deti') - 1, '].deti[0].obsah.text'))) FROM ka_stranky WHERE ids = ${N6670_EN:-0}")|$(n6670_build "$N6670_EN" stavba_koncept | cut -d'|' -f1)" \
  "Where to find us|locator:pobocky-6670:panel"

# no store has a location yet: no markerless map, no "Nearest to me" sorting nothing – the plain list with the search stays
sq "UPDATE ka_kolekce_polozky SET data = JSON_REMOVE(data, '\$.location') WHERE idk = (SELECT idk FROM ka_kolekce WHERE seo_link = 'pobocky-6670') AND JSON_CONTAINS_PATH(data, 'one', '\$.location')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/response" "$B/mapa-6670"
expect "4.0.13: no store with a location – no map, no Nearest to me, no side panel; the list and the search stay" \
  "$(grep -c 'data-mapa\b' "$WORK/response")|$(grep -c 'data-nejblizsi' "$WORK/response")|$(grep -o 'class="[^"]*ka-pobocky--panel' "$WORK/response" | wc -l | tr -d ' ')|$(grep -c 'data-hledat' "$WORK/response")|$(grep -c 'data-text="brno 6670' "$WORK/response")" "0|0|0|1|1"

# a collection made by hand (Farma after the WordPress move: adresa, poloha, okres – no preset, no region): with no Branches
# collection the section takes the only collection that has a location field – never a guess between two
sq "UPDATE ka_kolekce SET preset = '' WHERE seo_link = 'pobocky-6670'" > /dev/null
mcp create_collection '{"name":"Odberatelia 6670","fields":[{"label":"Adresa","type":"text"},{"label":"Poloha","type":"location"},{"label":"Okres","type":"text"}]}' > /dev/null
mcp save_collection_item '{"collection":"odberatelia-6670","name":"Zvolen 6670","slug":"zvolen-6670","values":{"adresa":"Námestie SNP 1, Zvolen","poloha":"48.5762, 19.1371","okres":"Zvolen"},"visible":true}' > /dev/null
mcp save_collection_item '{"collection":"odberatelia-6670","name":"Bratislava 6670","slug":"bratislava-6670","values":{"adresa":"Hlavné námestie 1, Bratislava","okres":"Bratislava I"},"visible":true}' > /dev/null
mcp create_page '{"title":"Odberatelia 6670","slug":"odberatelia-mapa-6670","visible":true}' > /dev/null
N6670_HAND=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'odberatelia-mapa-6670'")
mcp insert_section "{\"id\":${N6670_HAND:-0},\"section\":\"mapa-pobocek\"}" > /dev/null
expect "4.0.13: two collections with a location field (the moved Branches one and the hand-made one) and no Branches preset: the section stays unbound" \
  "$(sq "SELECT preset FROM ka_kolekce WHERE seo_link = 'odberatelia-6670'")|$(n6670_build "$N6670_HAND" stavba_koncept | cut -d'|' -f1)" "|locator::panel"
# the other collections' location fields out of sight for a moment (n6670_restore puts them back): odberatelia is then the only one
sq "UPDATE ka_kolekce SET pole = REPLACE(pole, '\"poloha\"', '\"poloha6670\"') WHERE seo_link <> 'odberatelia-6670'" > /dev/null
sq "UPDATE ka_stranky SET stavba_koncept = NULL WHERE ids = ${N6670_HAND:-0}" > /dev/null
mcp insert_section "{\"id\":${N6670_HAND:-0},\"section\":\"mapa-pobocek\"}" > /dev/null
sq "UPDATE ka_kolekce SET pole = REPLACE(pole, '\"poloha6670\"', '\"poloha\"') WHERE pole LIKE '%poloha6670%'" > /dev/null
expect "4.0.13: bound to the only hand-made collection with a location: {{adresa}}, no grouping, sorted by name" \
  "$(n6670_build "$N6670_HAND" stavba_koncept)" \
  "locator:odberatelia-6670:panel|list:odberatelia-6670:nazev::|text:<p><strong>{{nazev}}</strong></p>|text:<p>{{adresa}}</p>|"
mcp publish_build "{\"id\":${N6670_HAND:-0}}" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/response" "$B/odberatelia-mapa-6670"
php -r '$h = (string) file_get_contents($argv[1]); $at = strpos($h, "data-pobocky"); $end = $at === false ? false : strpos($h, "data-prazdne hidden", $at); file_put_contents($argv[2], $end === false ? "" : substr($h, $end));' -- "$WORK/response" "$WORK/n6670-list.html"
N6670_ORDER=$(php -r '$h = (string) file_get_contents($argv[1]); $a = strpos($h, "Bratislava 6670"); $b = strpos($h, "Zvolen 6670"); echo $a === false || $b === false ? "missing" : ($a < $b ? "by name" : "other");' -- "$WORK/n6670-list.html")
expect "4.0.13: the hand-made collection's page lists its stores by name with their adresa, without region headings; Zvolen on the map" \
  "$N6670_ORDER|$(grep -c '<p>Námestie SNP 1, Zvolen</p>' "$WORK/n6670-list.html")|$(grep -c '<h3' "$WORK/n6670-list.html")|$(grep -c 'data-lat="48.5762" data-lng="19.1371"' "$WORK/response")" "by name|1|0|1"

# no Branches collection and no single located one: the section stays unbound (the editor asks to choose one) and the web shows only its heading
mcp create_page '{"title":"Prazdna 6670","slug":"prazdna-mapa-6670","visible":true}' > /dev/null
N6670_EMPTY=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'prazdna-mapa-6670'")
mcp insert_section "{\"id\":${N6670_EMPTY:-0},\"section\":\"mapa-pobocek\"}" > "$WORK/response"
expect "4.0.13: without a Branches collection the section is inserted unbound" "$(n6670_build "$N6670_EMPTY" stavba_koncept | cut -d'|' -f1-2)" \
  "locator::panel|list::pole:region:region"
expect "4.0.13: insert_section says so – the locator has no collection and the Collection list has none chosen" \
  "$(grep -c 'store locator has no collection to show' "$WORK/response" || true)|$(grep -c 'Collection list has no collection chosen' "$WORK/response" || true)" "1|1"
mcp publish_build "{\"id\":${N6670_EMPTY:-0}}" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/response" "$B/prazdna-mapa-6670"
expect "4.0.13: published unbound, the page shows the heading and no store, no map, no list" \
  "$(grep -c '>Kde nás najdete</h2>' "$WORK/response")|$(grep -c 'data-pobocky' "$WORK/response")|$(grep -c '6670</strong>' "$WORK/response")" "1|0|0"

sq "DELETE FROM ka_stavba_revize WHERE ids > $N6670_PAGE; DELETE FROM ka_stranky WHERE ids > $N6670_PAGE; DELETE FROM ka_kolekce_polozky WHERE idk > $N6670_COLL; DELETE FROM ka_kolekce WHERE idk > $N6670_COLL; DELETE FROM ka_protokol WHERE idp > $N6670_LOG" > /dev/null
n6670_restore
if [ "$N6670_CARD" = 0 ]; then sq "DELETE FROM ka_tridy WHERE nazev = 'karta'" > /dev/null; fi
if [ "$N6670_HEADING" = 0 ]; then sq "DELETE FROM ka_tridy WHERE nazev = 'nadpis-sekce'" > /dev/null; fi
rm -f "$WORK"/web/storage/cache/stranky/*.html
