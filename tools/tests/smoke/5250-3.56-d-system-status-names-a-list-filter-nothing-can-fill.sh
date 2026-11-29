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

# the fix: the filter gets a plain value – System status is silent at once
mcp save_build "{\"id\":${D5250_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"lide-s5250\",\"filter_field\":\"skupina\",\"filter_value\":\"a\"},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"{{nazev}}\"}}]}]}}" > /dev/null
d5250_status
expect "3.56 D3: after the fix System status has no row and get_health no warning" "$(d5250_rows)|$(d5250_health)" "0|"
sq "DELETE FROM ka_stavba_revize WHERE ids = ${D5250_PAGE:-0}; DELETE FROM ka_stranky WHERE ids = ${D5250_PAGE:-0}" > /dev/null
mcp delete_collection '{"collection":"lide-s5250"}' > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('health_token', '$D5250_TOKEN_BEFORE')" > /dev/null
