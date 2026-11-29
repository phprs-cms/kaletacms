echo "== 3.56 D: a list filter nothing can fill – the build check, System status, get_health and /status.json; silent on a correct site"
# System status (refresh 0) shows the truth at once; get_health and /status.json read the stored result (refresh at most hourly)
d5250_status() { curl -s -b "$JAR" -c "$JAR" -A "Mozilla/5.0 test" -o "$WORK/d5250-status.html" "$B/admin.php?module=status"; }
d5250_rows() { grep -q 'Filtry výpisů kolekcí' "$WORK/d5250-status.html" && echo 1 || echo 0; }
d5250_health() { mcp get_health '{}' > "$WORK/response"; mcp_text; php -r '$d = json_decode(file_get_contents($argv[1]), true); foreach ($d["problems"] ?? [] as $p) { if ($p["check"] === "Collection list filters") { echo $p["status"], ":", $p["detail"]; } }' -- "$WORK/text"; }
# the stored token is sealed (a secret) – a known one for this section, the earlier one put back at the end (as 1290)
D5250_TOKEN_BEFORE=$(sq "SELECT COALESCE((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'health_token'), '')"); D5250_TOKEN=d5250healthtoken0123456789abcdef
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('health_token', '$D5250_TOKEN')" > /dev/null
mcp create_collection '{"name":"Lide S5250","slug":"lide-s5250","item_pages":true,"fields":[{"label":"Skupina","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"lide-s5250","items":[{"name":"Anna S5250","slug":"anna","visible":true,"values":{"skupina":"a"}}]}' > /dev/null
# a correct related list in the item template: no warning anywhere
mcp save_build '{"collection":"lide-s5250","publish":true,"build":{"v":1,"children":[{"type":"collection_list","content":{"collection":"lide-s5250","filter_field":"skupina","filter_value":"{{skupina}}"},"children":[{"type":"heading","content":{"text":"{{nazev}}"}}]}]}}' > "$WORK/response"
D5250_TEMPLATE_CHECK=$(grep -c 'nothing to read\|is not a field of' "$WORK/response" || true)
d5250_status
expect "3.56 D: a correct item-template filter – save_build has no finding, System status has no row" "$D5250_TEMPLATE_CHECK|$(d5250_rows)" "0|0"

# the same list on an ordinary page: the check says so on save, System status names the page, get_health warns
mcp create_page '{"title":"Stranka S5250","slug":"stranka-s5250","content":"<p>x</p>","visible":true}' > "$WORK/response"; D5250_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${D5250_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s5250\",\"filter_field\":\"skupina\",\"filter_value\":\"{{skupina}}\"},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"{{nazev}}\"}}]}]}}" > "$WORK/response"
expect "3.56 D2: save_build on a page returns the finding in check" "$(grep -c 'The filter {{skupina}} has nothing to read here' "$WORK/response" || true)" "1"
d5250_status
expect "3.56 D3: System status – a warning row naming the page with a link to its builder" \
  "$(d5250_rows)|$(grep -c "Výpisy, jejichž filtr {{…}} nic nevyplní: 1 .*Stranka S5250" "$WORK/d5250-status.html" || true)|$(grep -c "module=pages&amp;action=builder&amp;id=${D5250_PAGE:-0}\"" "$WORK/d5250-status.html" || true)" "1|1|1"
expect "3.56 D3: get_health warns in English, naming the page" "$(d5250_health | grep -c '^warning:Lists whose filter {{…}} nothing fills: 1 – on an item page.*Stranka S5250' || true)" "1"
curl -s "$B/status.json?token=$D5250_TOKEN" | php -r 'echo json_encode(json_decode(stream_get_contents(STDIN), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);' > "$WORK/d5250-status.json"
# the site dictionary of /status.json has no Health texts newer than 3.3 (Search index, Custom layout…): the row is read in English there
expect "3.56 D3: /status.json carries the warning with the count only – no page title, no builder link" \
  "$(grep -c '"nazev":"Collection list filters","stav":"varovani","info":"Lists whose filter {{…}} nothing fills: 1 – ' "$WORK/d5250-status.json" || true)|$(grep -c 'Stranka S5250\|action=builder' "$WORK/d5250-status.json" || true)" "1|0"

# 3.56 review: a site part is stored untranslated – a publish makes get_health (English) scan again at once, Czech System
# status scans next, and the English get_health that reads the Czech scan still names the part in English
mcp save_part_variant '{"part":"footer","name":"Var S5250"}' > "$WORK/response"; D5250_VARIANT=$(mcp_value variant)
mcp save_build "{\"part\":\"footer\",\"variant\":\"$D5250_VARIANT\",\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"tag\":\"footer\",\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s5250\",\"filter_field\":\"skupina\",\"filter_value\":\"{{skupina}}\"},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"{{nazev}}\"}}]}]}]}}" > /dev/null
D5250_HEALTH_PART=$(d5250_health)
d5250_status
expect "3.56 review: get_health right after the part's publish counts it (English part name); System status names it in Czech; get_health over that scan still in English" \
  "$(echo "$D5250_HEALTH_PART" | grep -c 'nothing fills: 2 .*Footer – Var S5250' || true)|$(grep -c 'Patička – Var S5250' "$WORK/d5250-status.html" || true)|$(d5250_health | grep -c 'Footer – Var S5250' || true)|$(d5250_health | grep -c 'Patička' || true)" "1|1|1|0"
mcp save_part_variant "{\"part\":\"footer\",\"variant\":\"$D5250_VARIANT\",\"delete\":true}" > /dev/null
d5250_status

# the fix: the filter gets a plain value – the publish marks the stored scan stale, so get_health is silent at once (before
# anyone opens System status), and so is System status
mcp save_build "{\"id\":${D5250_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s5250\",\"filter_field\":\"skupina\",\"filter_value\":\"a\"},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"{{nazev}}\"}}]}]}}" > /dev/null
D5250_STALE=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'list_filters_watch'" | grep -c '"at":0,' || true)
D5250_HEALTH_FIXED=$(d5250_health)
d5250_status
expect "3.56 D3: after the fix the stored scan is marked stale, get_health (before System status) has no warning, System status no row" "$D5250_STALE|$D5250_HEALTH_FIXED|$(d5250_rows)" "1||0"
# the scan's prefilter: a list with a plain filter value and a {{nazev}} card is listed by the LIKE but not decoded – the exact
# test is in PHP (a REGEXP in SQL timed out on a build of a few MB and ended the whole scan, 3.56 review 2)
sq "SELECT stavba FROM ka_stranky WHERE ids = ${D5250_PAGE:-0}" > "$WORK/d5250-build.json"
expect "3.56 review: the prefilter passes only a build whose filter value holds {{" \
  "$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; echo Kaleta\Builder\ListFilters::filterHoldsKey(file_get_contents($argv[1])) ? 1 : 0;' -- "$WORK/d5250-build.json")|$(sq "SELECT COUNT(*) FROM ka_stranky WHERE ids = ${D5250_PAGE:-0} AND stavba LIKE '%\"filtr_hodnota\":\"%{{%'")" "0|1"
# 3.56 review 2: a filter value holding a quote before the {{key}} (stored as \") is found by the scan too
mcp save_build "{\"id\":${D5250_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s5250\",\"filter_field\":\"skupina\",\"filter_value\":\"Typ \\\"A\\\" {{skupina}}\"},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"{{nazev}}\"}}]}]}}" > /dev/null
expect "3.56 review 2: get_health warns about a filter value with a quote before {{skupina}}" "$(d5250_health | grep -c '^warning:Lists whose filter {{…}} nothing fills: 1 .*Stranka S5250' || true)" "1"
# …and saving a collection item does not mark the stored scan stale (only a build publish does)
mcp save_collection_items '{"collection":"lide-s5250","items":[{"name":"Anna S5250","slug":"anna","visible":true,"values":{"skupina":"b"}}]}' > /dev/null
expect "3.56 review 2: an item save keeps the time of the stored scan" "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'list_filters_watch'" | grep -c '"at":0,' || true)" "0"
sq "DELETE FROM ka_stavba_revize WHERE ids = ${D5250_PAGE:-0}; DELETE FROM ka_stranky WHERE ids = ${D5250_PAGE:-0}" > /dev/null
mcp delete_collection '{"collection":"lide-s5250"}' > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('health_token', '$D5250_TOKEN_BEFORE')" > /dev/null
