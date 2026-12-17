echo "== 4.0.14: positions of collection items from their addresses (OpenStreetMap Nominatim – the fake on PORT+15)"
# every request goes to tools/fake/nominatim.php through KALETA_CONNECTORS_FAKE: a house, a street, a village found only
# without its number, an unknown address, and "refuse me" (429); nothing ever reaches the real service
S6690_LOG="$WORK/fake/kaleta-fake-$FAKE_PORT-nominatim.log"
s6690_sent() { [ -f "$S6690_LOG" ] && wc -l < "$S6690_LOG" | tr -d ' ' || echo 0; }
s6690_pos() { sq "SELECT GROUP_CONCAT(CONCAT(seo_link, '=', IFNULL(JSON_UNQUOTE(JSON_EXTRACT(data, '$.location')), ''), '/', IFNULL(JSON_UNQUOTE(JSON_EXTRACT(data, '$.location_accuracy')), '')) ORDER BY seo_link SEPARATOR ' ') FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0}"; }
rm -f "$S6690_LOG"
setting company_country CZ
mcp create_collection '{"name":"Branches 6690","slug":"branches-6690","fields":[{"key":"address","label":"Address","type":"lines"},{"key":"location","label":"Location","type":"location"}]}' > /dev/null
mcp save_collection_items '{"collection":"branches-6690","items":[{"name":"Zlín 6690","slug":"a-zlin","values":{"address":"Hlavní 1\nZlín"}},{"name":"Brno 6690","slug":"b-brno","values":{"address":"Masarykova 5, Brno"}},{"name":"Bolešov 6690","slug":"c-bolesov","values":{"address":"Bolešov 448"}},{"name":"Nowhere 6690","slug":"d-nikde","values":{"address":"Nikde 9"}},{"name":"Filled 6690","slug":"e-filled","values":{"address":"Hlavní 1, Zlín","location":"50, 14"}},{"name":"No address 6690","slug":"f-none"}]}' > /dev/null
S6690_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'branches-6690'")

# a dry run sends nothing and says how many addresses a run would send (Hlavní 1, Zlín is asked once for both items)
mcp geocode_collection_items '{"collection":"branches-6690","dry_run":true}' > "$WORK/response"
expect "4.0.14 geocode_collection_items dry_run: four items without a position, four addresses to send, nothing sent" \
  "$(mcp_value missing)|$(mcp_value would_send)|$(s6690_sent)" "4|4|0"

# a drafts-only connection never runs it (a write tool)
S6690_DRAFTS="kaleta_$(printf 'd%.0s' $(seq 1 48))"
sq "INSERT INTO ka_api_tokeny (idu, nazev, druh, access, expirace, otisk, vytvoren) SELECT idu, 'Drafts 6690', 'token', 'drafts', NULL, SHA2('$S6690_DRAFTS', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
mcp_call "$S6690_DRAFTS" geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
expect "4.0.14 a drafts-only connection cannot geocode and nothing is sent" "$(contains -qE '"isError":true|"error":\{' "$WORK/response" && echo refused || head -c 300 "$WORK/response")|$(s6690_sent)" "refused|0"

# the Positions screen: the notice of what leaves the server, then the run; the page submits itself until nothing is left
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=items&id=${S6690_IDK:-0}"
expect "4.0.14 the items list links to the Positions screen" "$(grep -c "action=positions&amp;id=${S6690_IDK:-0}" "$WORK/response" || true)" "1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=positions&id=${S6690_IDK:-0}"
expect "4.0.14 Positions screen: the notice names OpenStreetMap Nominatim and the referrer, the run button is there, nothing sent yet" \
  "$(grep -c 'id="pozice-upozorneni"' "$WORK/response" || true)|$(grep -c 'OpenStreetMap Nominatim (OpenStreetMap Foundation)' "$WORK/response" || true)|$(grep -c 'action=positions_run' "$WORK/response" || true)|$(s6690_sent)" \
  "1|1|1|0"
for _ in 1 2 3 4; do
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=collections&action=positions_run" -d "_csrf=$(csrf)" -d "idk=${S6690_IDK:-0}"
  contains -q 'data-auto-odeslat' "$WORK/response" || break
done
expect "4.0.14 the run: the house exact, the street, the village found without its number (town only), the unknown one empty, a filled position untouched, no address skipped" \
  "$(s6690_pos)" \
  "a-zlin=49.226512, 17.670734/address b-brno=49.1951, 16.608/street c-bolesov=49.0094, 18.1786/town d-nikde=/ e-filled=50, 14/ f-none=/"
expect "4.0.14 the first run added the choice field location_accuracy with its four values" \
  "$(sq "SELECT pole FROM ka_kolekce WHERE idk = ${S6690_IDK:-0}" | php -r 'foreach (json_decode(stream_get_contents(STDIN), true) ?: [] as $f) { if ($f["klic"] === "location_accuracy") { echo $f["typ"], ":", implode(",", $f["moznosti"] ?? []); } }')" \
  "volba:address,street,town,checked"
expect "4.0.14 the finished run lists the review table with Check on map links and says it is done" \
  "$(grep -c 'id="pozice-hotovo"' "$WORK/response" || true)|$(grep -c 'https://www.openstreetmap.org/?mlat=49.226512&amp;mlon=17.670734' "$WORK/response" || true)|$(grep -o 'href="https://www.openstreetmap.org/?mlat=' "$WORK/response" | wc -l | tr -d ' ')" \
  "1|1|4"
# what reached the service: six requests (the village and the unknown one twice – with and without the number), the
# country, the site's address as the Referer, Kaleta's User-Agent, never two within a second
expect "4.0.14 Nominatim got six requests with the country, the site's Referer and Kaleta's User-Agent, at least a second apart" \
  "$(php -r '$rows = array_map(fn ($l) => json_decode($l, true), file($argv[1], FILE_IGNORE_NEW_LINES) ?: []); $gap = 9.0; for ($i = 1; $i < count($rows); $i++) { $gap = min($gap, $rows[$i]["t"] - $rows[$i - 1]["t"]); }
    echo count($rows), "|", implode(",", array_unique(array_column($rows, "countrycodes"))), "|", count(array_filter($rows, fn ($r) => $r["referer"] === $argv[2])), "|", count(array_filter($rows, fn ($r) => preg_match("#^Kaleta/[0-9.]+(-[a-z0-9.]+)? \(\+https://kaletacms.com\)$#", $r["ua"]) === 1)), "|", $gap >= 1.0 ? "spaced" : "too fast " . $gap, "|", implode(",", array_column($rows, "q"));' -- "$S6690_LOG" "$(setting_plain site_url)")" \
  "6|cz|6|6|spaced|Hlavní 1, Zlín,Masarykova 5, Brno,Bolešov 448,Bolešov,Nikde 9,Nikde"

# a second run over MCP asks for nothing again (cached answers), reports the unknown one, and changes nothing
mcp geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
mcp_text
expect "4.0.14 geocode_collection_items again: nothing sent, nothing left, the unknown address listed as not found (and marked untrusted)" \
  "$(text_json found)|$(text_json left)|$(text_json sent)|$(grep -o '"address":"Nikde 9"' "$WORK/text" | head -1)|$(grep -c '"untrusted"' "$WORK/text" || true)|$(s6690_sent)" \
  '0|0|0|"address":"Nikde 9"|1|6'

# the review table: a typed position is saved as checked by hand, a value that is not a position is left and counted
S6690_NIKDE=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link = 'd-nikde'")
S6690_BRNO=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link = 'b-brno'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=positions&id=${S6690_IDK:-0}"
S6690_BACK=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=positions_save" -d "_csrf=$(csrf)" -d "idk=${S6690_IDK:-0}" \
  --data-urlencode "poloha[${S6690_NIKDE:-0}]=49.1, 17.5" --data-urlencode "poloha[${S6690_BRNO:-0}]=north" \
  --data-urlencode "puvodni={\"${S6690_NIKDE:-0}\":\"\",\"${S6690_BRNO:-0}\":\"49.1951, 16.608\"}")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$S6690_BACK"
expect "4.0.14 Save positions: the typed one is checked by hand, the invalid one keeps its position and is counted" \
  "$(sq "SELECT GROUP_CONCAT(CONCAT(seo_link, '=', JSON_UNQUOTE(JSON_EXTRACT(data, '$.location')), '/', JSON_UNQUOTE(JSON_EXTRACT(data, '$.location_accuracy'))) ORDER BY seo_link SEPARATOR ' ') FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link IN ('b-brno', 'd-nikde')")|$(grep -c 'Uložené polohy: 1. Neplatná poloha (zůstala beze změny): 1' "$WORK/response" || true)" \
  "b-brno=49.1951, 16.608/street d-nikde=49.1, 17.5/checked|1"

# the processing record names the service once a run happened
mcp processing_record '{}' > "$WORK/response"
expect "4.0.14 the processing record lists positions sent to OpenStreetMap Nominatim" "$(grep -c 'OpenStreetMap Nominatim' "$WORK/response" || true)" "1"

# a refusal (429) stops the run and says so; the kill switch from the update manifest refuses before sending anything
mcp save_collection_items '{"collection":"branches-6690","items":[{"name":"Refused 6690","slug":"g-refused","values":{"address":"refuse me"}}]}' > /dev/null
mcp geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
mcp_text
expect "4.0.14 Nominatim answers 429: the batch stops, the item stays without a position, the caller is told to stop" \
  "$(text_json found)|$(text_json left)|$(grep -c 'refused the request' "$WORK/text" || true)|$(grep -c 'do not call again now' "$WORK/text" || true)|$(s6690_sent)" \
  "0|1|1|1|7"
setting geocoding_off 1
mcp save_collection_items '{"collection":"branches-6690","items":[{"name":"Late 6690","slug":"h-late","values":{"address":"Hlavní 2, Zlín"}}]}' > /dev/null
mcp geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
S6690_OFF_MCP="$(contains -q 'switched off for all Kaleta sites' "$WORK/response" && echo off)"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=positions&id=${S6690_IDK:-0}"
expect "4.0.14 kill switch (geocoding_off from the signed update source): MCP and the screen refuse, nothing is sent, no run button" \
  "$S6690_OFF_MCP|$(grep -c 'na žádost OpenStreetMap Foundation vypnuté' "$WORK/response" || true)|$(grep -c 'action=positions_run' "$WORK/response" || true)|$(s6690_sent)" \
  "off|1|0|7"
expect "4.0.14 Updater::geocodingOff reads only \"geocoding\": false from a verified manifest" \
  "$(app_php 'echo json_encode([Kaleta\Core\Updater::geocodingOff(["geocoding" => false]), Kaleta\Core\Updater::geocodingOff(["verze" => "4.0.14"])]);')" "[true,false]"
setting geocoding_off 0

# 4.0.14 review fixes on the same collection ("refuse me" goes first: it would stop every later run at its 429)
sq "DELETE FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link = 'g-refused'" > /dev/null
S6690_N0=$(s6690_sent)
s6690_some() { sq "SELECT GROUP_CONCAT(CONCAT(seo_link, '=', IFNULL(JSON_UNQUOTE(JSON_EXTRACT(data, '$.location')), ''), '/', IFNULL(JSON_UNQUOTE(JSON_EXTRACT(data, '$.location_accuracy')), '')) ORDER BY seo_link SEPARATOR ' ') FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND FIND_IN_SET(seo_link, '$1')"; }
mcp save_collection_items '{"collection":"branches-6690","items":[{"name":"Again 6690","slug":"i-again","values":{"address":"Hlavní 1, Zlín"}},{"name":"Bolešov 12 6690","slug":"j-bolesov","values":{"address":"Bolešov 12"}},{"name":"Country 6690","slug":"k-country","values":{"address":"Nádražní 7, Česká republika"}},{"name":"Bad 6690","slug":"l-bad","values":{"address":"bad request"}}]}' > /dev/null
mcp geocode_collection_items '{"collection":"branches-6690","dry_run":true}' > "$WORK/response"
expect "4.0.14 review: a dry run counts an address already found (cached) as left with nothing to send, not as not found" \
  "$(mcp_value missing)|$(mcp_value left)|$(mcp_value would_send)|$(contains -q 'Again 6690' "$WORK/response" && echo listed || echo unlisted)" "5|5|4|unlisted"
mcp geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
mcp_text
expect "4.0.14 review: the cached position is written without a request, the town of a second address in it comes from the cache, a country found by the last comma part is no position, a 400 is a miss and the run goes on" \
  "$(text_json found)|$(text_json left)|$(text_json sent)|$(s6690_some h-late,i-again,j-bolesov,k-country,l-bad)" \
  "2|0|6|h-late=/ i-again=49.226512, 17.670734/address j-bolesov=49.0094, 18.1786/town k-country=/ l-bad=/"
expect "4.0.14 review: what was sent – the town \"Bolešov\" not again, the country fallback once" \
  "$(tail -n +$((S6690_N0 + 1)) "$S6690_LOG" | php -r 'echo implode(",", array_map(fn ($l) => json_decode($l, true)["q"], file("php://stdin", FILE_IGNORE_NEW_LINES)));')" \
  "Hlavní 2, Zlín,Zlín,Bolešov 12,Nádražní 7, Česká republika,Česká republika,bad request"
mcp save_collection_items '{"collection":"branches-6690","items":[{"name":"Proxy 6690","slug":"m-proxy","values":{"address":"not json"}}]}' > /dev/null
mcp geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
mcp_text
S6690_PROXY="$(text_json left)|$(grep -c 'could not be reached' "$WORK/text" || true)"
mcp geocode_collection_items '{"collection":"branches-6690","dry_run":true}' > "$WORK/response"
expect "4.0.14 review: a 200 that is no result list stops the run and is not cached as not found (still to send)" "$S6690_PROXY|$(mcp_value would_send)" "1|1|1"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link = 'm-proxy'" > /dev/null

# the review table: a form shown before a position appeared never clears it, a position cleared on purpose stays empty
S6690_ZLIN=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link = 'a-zlin'")
S6690_AGAIN=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0} AND seo_link = 'i-again'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=positions&id=${S6690_IDK:-0}"
expect "4.0.14 review: the table remembers the values it showed (one hidden JSON field), the screen credits OpenStreetMap, a cleared position stays empty under the accuracy field" \
  "$(grep -c "name=\"puvodni\" value=\"{.*&quot;${S6690_ZLIN:-0}&quot;:&quot;49.226512, 17.670734&quot;" "$WORK/response" || true)|$(grep -c 'name="puvodni\[' "$WORK/response" || true)|$(grep -c 'https://www.openstreetmap.org/copyright' "$WORK/response" || true)|$(grep -c 'poloha, kterou vymažete, zůstane prázdná' "$WORK/response" || true)" "1|0|1|1"
S6690_BACK=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=positions_save" -d "_csrf=$(csrf)" -d "idk=${S6690_IDK:-0}" \
  --data-urlencode "poloha[${S6690_ZLIN:-0}]=" --data-urlencode "poloha[${S6690_AGAIN:-0}]=" --data-urlencode "poloha[${S6690_BRNO:-0}]=48.5, 17" \
  --data-urlencode "puvodni={\"${S6690_ZLIN:-0}\":\"49.226512, 17.670734\",\"${S6690_AGAIN:-0}\":\"\",\"${S6690_BRNO:-0}\":\"\",\"x\":\"junk\",\"9\":[1]}")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$S6690_BACK"
expect "4.0.14 review: a cleared position is checked and empty, an untouched empty row keeps the found one, a row changed meanwhile is left and counted" \
  "$(s6690_some a-zlin,b-brno,i-again)|$(grep -c 'Mezitím změněné a ponechané, jak jsou teď: 1' "$WORK/response" || true)" \
  "a-zlin=/checked b-brno=49.1951, 16.608/street i-again=49.226512, 17.670734/address|1"
S6690_N1=$(s6690_sent)
mcp geocode_collection_items '{"collection":"branches-6690"}' > "$WORK/response"
mcp_text
expect "4.0.14 review: no run fills a position a person cleared, and nothing is sent" \
  "$(text_json found)|$(s6690_some a-zlin)|$(( $(s6690_sent) - S6690_N1 ))" "0|a-zlin=/checked|0"

# a collection whose key location_accuracy is a text field: no second field is ever added, the accuracy is not stored
mcp create_collection '{"name":"Taken 6690","slug":"taken-6690","fields":[{"key":"address","label":"Address","type":"text"},{"key":"location","label":"Location","type":"location"},{"key":"location_accuracy","label":"Accuracy","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"taken-6690","items":[{"name":"Taken 6690","slug":"taken","values":{"address":"Hlavní 1, Zlín"}}]}' > /dev/null
mcp geocode_collection_items '{"collection":"taken-6690"}' > "$WORK/response"
S6690_TAKEN="$(contains -q 'is not a choice' "$WORK/response" && echo note)"
mcp geocode_collection_items '{"collection":"taken-6690"}' > /dev/null
expect "4.0.14 review: a location_accuracy field of another type is left alone – no second field after two runs, the position found, its accuracy not written" \
  "$S6690_TAKEN|$(sq "SELECT JSON_LENGTH(pole) FROM ka_kolekce WHERE seo_link = 'taken-6690'")|$(sq "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(p.data, '$.location')), '/', IFNULL(JSON_UNQUOTE(JSON_EXTRACT(p.data, '$.location_accuracy')), '')) FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link = 'taken-6690'")" \
  "note|3|49.226512, 17.670734/"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=positions&id=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'taken-6690'")"
expect "4.0.14 review round 3: with the key location_accuracy taken, the table says a cleared position is looked up again unless the address goes" \
  "$(grep -c 'vyhledá znovu – aby zůstala prázdná, odstraňte adresu položky' "$WORK/response" || true)|$(grep -c 'zůstane prázdná' "$WORK/response" || true)" "1|0"
sq "DELETE p FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link = 'taken-6690'; DELETE FROM ka_kolekce WHERE seo_link = 'taken-6690'" > /dev/null

# review round 3: a table at its cap of 500 rows posts 503 variables (_csrf, idk, 500 positions and one hidden JSON field for the shown values, not one
# per row) – under PHP's default max_input_vars of 1000 the last row is saved; the collection was never run, so the hint
# says a cleared position is looked up again
mcp create_collection '{"name":"Cap 6690","slug":"cap-6690","fields":[{"key":"address","label":"Address","type":"text"},{"key":"location","label":"Location","type":"location"}]}' > /dev/null
S6690C_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'cap-6690'")
sq "$(php -r '$v = []; for ($i = 1; $i <= 500; $i++) { $v[] = sprintf("(%d, \x27Cap %d\x27, \x27cap-%03d\x27, \x27%s\x27, NOW())", $argv[1], $i, $i, json_encode(["address" => "Street " . $i . ", Zlin", "location" => "49.1, 17.1"])); } echo "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum) VALUES ", implode(",", $v);' -- "${S6690C_IDK:-0}")" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=positions&id=${S6690C_IDK:-0}"
php -r '$d = new DOMDocument(); @$d->loadHTML(file_get_contents($argv[1])); $fields = [];
  foreach ($d->getElementsByTagName("form") as $f) { if (str_contains($f->getAttribute("action"), "positions_save")) { foreach ($f->getElementsByTagName("input") as $in) { $fields[] = [$in->getAttribute("name"), $in->getAttribute("value")]; } } }
  $last = null; foreach ($fields as $i => [$n]) { if (str_starts_with($n, "poloha[")) { $last = $i; } }
  if ($last !== null) { $fields[$last][1] = "48.2, 16.3"; }
  file_put_contents($argv[2], implode("&", array_map(fn ($p) => rawurlencode($p[0]) . "=" . rawurlencode($p[1]), $fields)));
  echo count($fields), "|", $last === null ? "none" : substr($fields[$last][0], 7, -1);' -- "$WORK/response" "$WORK/cap6690.txt" > "$WORK/cap6690.meta"
S6690C_LAST=$(cut -d'|' -f2 "$WORK/cap6690.meta")
S6690C_BACK=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=positions_save" -H 'Content-Type: application/x-www-form-urlencoded' --data-binary "@$WORK/cap6690.txt")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response.cap" "${S6690C_BACK:-$B/admin.php?module=collections&action=positions&id=${S6690C_IDK:-0}}"
expect "4.0.14 review round 3: a table of 500 rows posts 503 variables and saves the change in its last row; the hint says a cleared position is looked up again" \
  "$(cut -d'|' -f1 "$WORK/cap6690.meta")|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(data, '$.location')) FROM ka_kolekce_polozky WHERE idp = ${S6690C_LAST:-0}")|$(grep -c 'Uložené polohy: 1\.' "$WORK/response.cap" || true)|$(grep -c 'vymažete, se při dalším hledání vyhledá znovu\.' "$WORK/response" || true)" \
  "503|48.2, 16.3|1|1"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = ${S6690C_IDK:-0}; DELETE FROM ka_kolekce WHERE idk = ${S6690C_IDK:-0}" > /dev/null
rm -f "$WORK/cap6690.txt" "$WORK/cap6690.meta" "$WORK/response.cap"

# 4.0.14 review: the switch comes from a real update check, and only under signature v4 – a throwaway key in
# system/aktualizace.pub (put back at the end), manifests of the running version (nothing is offered, nothing downloaded)
S6690K_PORT=$((PORT + 30)); S6690K_DIR="$WORK/kanal6690"; mkdir -p "$S6690K_DIR"
cp "$WORK/web/system/aktualizace.pub" "$WORK/aktualizace6690.pub"
S6690K_SAVED=$(sq "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) SEPARATOR '\n') FROM ka_nastaveni WHERE promenna IN ('update_url', 'update_channel')")
cat > "$WORK/vydani6690.php" <<'PHP'
<?php
[$site, $dir] = [$argv[1], $argv[2]];
require $site . '/system/bootstrap.php';
$sk = sodium_crypto_sign_secretkey($pair = sodium_crypto_sign_keypair());
file_put_contents($site . '/system/aktualizace.pub', base64_encode(sodium_crypto_sign_publickey($pair)) . " test6690\n");
$base = ['verze' => KALETA_VERSION, 'vydano' => date('Y-m-d'), 'url' => 'https://example.invalid/k.zip', 'sha256' => str_repeat('0', 64), 'min_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'zmeny' => ['test'], 'kanal' => 'latest'];
$off = Kaleta\Core\Signature::signManifest($base + ['geocoding' => false], $sk);
file_put_contents($dir . '/off.json', json_encode($off));
file_put_contents($dir . '/on.json', json_encode(Kaleta\Core\Signature::signManifest($base + ['geocoding' => true], $sk)));
file_put_contents($dir . '/added.json', json_encode(Kaleta\Core\Signature::signManifest($base, $sk) + ['geocoding' => false])); // unsigned
$stripped = $off;
unset($stripped['geocoding'], $stripped['podpis4']);
file_put_contents($dir . '/stripped.json', json_encode($stripped)); // v2 still holds, says nothing about geocoding
file_put_contents($dir . '/flipped.json', json_encode(['geocoding' => true] + $off)); // podpis4 no longer holds
PHP
php "$WORK/vydani6690.php" "$WORK/web" "$S6690K_DIR"
(cd "$S6690K_DIR" && exec php -S "127.0.0.1:$S6690K_PORT" > /dev/null 2>&1) & S6690K_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$S6690K_PORT/off.json" && break; sleep 0.2; done
s6690_check() {
  sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('update_url', 'http://127.0.0.1:$S6690K_PORT/$1'), ('update_channel', 'latest'), ('update_cache', ''), ('update_seen', '')" > /dev/null
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
  printf '%s' "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'geocoding_off'")"
}
S6690K_A=$(s6690_check off.json); S6690K_B=$(s6690_check on.json); S6690K_C=$(s6690_check added.json)
S6690K_D=$(s6690_check off.json); S6690K_E=$(s6690_check stripped.json); S6690K_F=$(s6690_check flipped.json)
expect "4.0.14 review: the update check switches geocoding only by a signed \"geocoding\" (v4): off, on, an added unsigned field does nothing, off again, a copy with the field stripped does not switch it back on, an altered one is refused" \
  "$S6690K_A|$S6690K_B|$S6690K_C|$S6690K_D|$S6690K_E|$S6690K_F|$(grep -c 'Informace o aktualizaci není podepsaná vydavatelem Kalety' "$WORK/response" || true)" "1|0|0|1|1|1|1"
kill "$S6690K_PID" 2>/dev/null || true; await_pids "$S6690K_PID" 2>/dev/null || true
cp "$WORK/aktualizace6690.pub" "$WORK/web/system/aktualizace.pub"; rm -rf "$S6690K_DIR" "$WORK/vydani6690.php" "$WORK/aktualizace6690.pub"
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('update_url', 'update_channel'); UPDATE ka_nastaveni SET hodnota = '' WHERE promenna IN ('update_cache', 'update_seen')" > /dev/null
printf '%s\n' "$S6690K_SAVED" | while IFS='=' read -r k v; do [ -n "$k" ] && sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('$k', '$(printf '%s' "$v" | sed "s/'/''/g")')" > /dev/null; done
setting geocoding_off 0

sq "DELETE FROM ka_kolekce_polozky WHERE idk = ${S6690_IDK:-0}; DELETE FROM ka_kolekce WHERE idk = ${S6690_IDK:-0}; DELETE FROM ka_api_tokeny WHERE nazev = 'Drafts 6690'" > /dev/null
setting company_country ''
rm -rf "$WORK/web/storage/geocode"
