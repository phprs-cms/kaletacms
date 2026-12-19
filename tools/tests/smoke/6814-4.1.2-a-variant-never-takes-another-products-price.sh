echo "== 4.1.2: a variant without a price never takes the price of another product's variant of the same code"
T6814_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +quotes +poptavky
T6814_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
mcp_call "$API_TOKEN" create_collection '{"name":"Trička 6814","slug":"tricka-6814","preset":"products"}' > /dev/null
T6814_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE nazev = 'Trička 6814'"); T6814_IDK="${T6814_IDK:-0}"; T6814_SLUG=$(sq "SELECT seo_link FROM ka_kolekce WHERE idk = $T6814_IDK")
mcp_call "$API_TOKEN" save_collection_item "{\"collection\":\"$T6814_SLUG\",\"name\":\"Laser 6814\",\"slug\":\"laser-6814\",\"values\":{\"code\":\"L6814\",\"variants\":\"Modrý | M6814\nJen laser | ONLY6814\"},\"visible\":true}" > /dev/null
mcp_call "$API_TOKEN" save_collection_item "{\"collection\":\"$T6814_SLUG\",\"name\":\"Nádrž 6814\",\"slug\":\"nadrz-6814\",\"values\":{\"code\":\"T6814\",\"variants\":\"Modrý | M6814\"},\"visible\":true}" > /dev/null
t6814_item() { local v; v=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $T6814_IDK AND seo_link = '$1'"); echo "${v:-0}"; }
T6814_LASER=$(t6814_item laser-6814); T6814_TANK=$(t6814_item nadrz-6814)
T6814_OUT=$(app_db_php 'use Kaleta\Core\Prices; use Kaleta\Core\Quotes; [$me, $laser, $tank, $idk] = array_map("intval", $a);
  $l = Prices::saveList($app, null, "Ceník 6814", "CZK");
  Prices::save($app, $l, ["item_id" => $laser, "variant_code" => "M6814", "unit_price" => "1200"], $me);
  $p = fn (int $i, string $v): string => ($r = Prices::forItem($db, $i, $v, $l)) === null ? "none" : $r["unit_price"] . ":" . $r["matched"];
  $line = function (array $in) use ($app, $db, $l, $me): string { try { $q = Quotes::get($db, Quotes::save($app, null, ["title" => "T6814", "price_list_id" => $l, "customer" => ["name" => "T6814"], "lines" => [$in + ["quantity" => "1"]]], $me)["id"]); }
    catch (DomainException $e) { return "refused"; } $x = $q["lines"][0]; return $x["name"] . ":" . ($x["unit_price"] ?? "none") . ":" . ($x["list_price"] ?? "none") . ":" . (Quotes::sendRefusal($q, false) === null ? "ok" : "no"); };
  echo $p($laser, "M6814"), "|", $p($tank, "M6814"), "|", $line(["item_id" => $tank, "variant_code" => "M6814"]), "\n";
  // the code alone names no product when two have it; a code of one product still does; a priced basket line stays as text
  $name = fn (?array $h): string => $h === null ? "nobody" : ($h["item_id"] === $laser ? "laser" : "tank") . ":" . $h["variant_code"];
  echo $name(Prices::findCode($db, "m6814")), "|", $name(Prices::findCode($db, "ONLY6814")), "|", Prices::byCode($db, $l, "M6814") === null ? "nobody" : "someone", "|", $line(["code" => "M6814", "name" => "Nádrž 6814 – Modrý", "unit_price" => null]), "\n";
  // the import goes by the pair code + variant
  $rows = fn (string $csv): array => Prices::importPreview($db, $l, Prices::parseCsv("code;variant;price\n" . $csv))["rows"];
  $said = fn (array $r): string => $r["status"] . ":" . (isset($r["target"]["item_id"]) ? ($r["target"]["item_id"] === $laser ? "laser" : "tank") : "-");
  echo implode("|", array_map($said, $rows("T6814;M6814;900\nL6814;M6814;1300\nM6814;M6814;5\n;ONLY6814;7\nT6814;ONLY6814;8\nNEW6814;ONLY6814;9"))), "\n";
  // a second item with the same product code (a copy under another address) still shares the price of the same variant, an own row of the code too
  $row = $db->one("SELECT * FROM {kolekce_polozky} WHERE idp = ?", [$laser]); unset($row["idp"]); $copy = $db->insert("kolekce_polozky", ["seo_link" => "laser-6814-kopie"] + $row);
  echo $p($copy, "M6814"), "|", $p($copy, "ONLY6814"), "|"; Prices::save($app, $l, ["code" => "M6814", "label" => "Vlastní 6814", "unit_price" => "50"], $me); echo $p($tank, "M6814"), "|", $p($laser, "M6814"), "\n";
  $db->run("DELETE FROM {prices} WHERE price_list_id = ? AND item_id IS NULL", [$l]); $db->delete("kolekce_polozky", ["idp" => $copy]); echo $l;' "$T6814_ADMIN" "$T6814_LASER" "$T6814_TANK" "$T6814_IDK" 2>&1) || true
expect "4.1.2: the tank's blue variant has no price though the laser's of the same code does – the quote line is unpriced and cannot be sent" "$(sed -n 1p <<< "$T6814_OUT")" "1200.00:item|none|Nádrž 6814 – Modrý:none:none:no"
expect "4.1.2: a variant code two products have names neither; a code of one product does; such an enquiry line stays as text without a price" "$(sed -n 2p <<< "$T6814_OUT")" "nobody|laser:ONLY6814|nobody|Nádrž 6814 – Modrý:none:none:no"
expect "4.1.2: a CSV row is matched by the product code and the variant together; the shared variant code alone, or with a product that lacks it, is unknown" \
  "$(sed -n 3p <<< "$T6814_OUT")" "new:tank|changed:laser|unknown:-|new:laser|unknown:-|new:laser"
expect "4.1.2: a second item with the same product code shares the price of the same variant only; an own row of the code still counts" "$(sed -n 4p <<< "$T6814_OUT")" "1200.00:code|none|50.00:code|1200.00:item"
# the editor: the list offers the two blue variants apart, and choosing the tank's adds the tank
T6814_L=$(sed -n 5p <<< "$T6814_OUT"); T6814_L="${T6814_L:-0}"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=product_search_json&list=$T6814_L&q=6814"
expect "4.1.2: the product search gives a shared variant code with its product" \
  "$(php -r '$v = array_column(json_decode(file_get_contents($argv[1]), true)["products"], "value"); sort($v); echo implode(" ", $v);' -- "$WORK/response")" \
  "$(printf '%s\n' "#$T6814_LASER:M6814" "#$T6814_TANK:M6814" L6814 ONLY6814 T6814 | php -r '$v = explode("\n", trim(stream_get_contents(STDIN))); sort($v); echo implode(" ", $v);')"
T6814_Q=$(app_db_php 'echo Kaleta\Core\Quotes::save($app, null, ["title" => "T6814", "price_list_id" => (int) $a[1], "customer" => ["name" => "T6814"], "lines" => []], (int) $a[0])["id"];' "$T6814_ADMIN" "$T6814_L"); T6814_Q="${T6814_Q:-0}"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=edit&id=$T6814_Q"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=save" -d "_csrf=$(csrf)" -d "id=$T6814_Q" --data-urlencode "add_product=#$T6814_TANK:M6814" -d add_quantity=2
expect "4.1.2: choosing the tank's variant in the editor adds the tank without a price" "$(sq "SELECT CONCAT_WS('|', item_id = $T6814_TANK, variant_code, ROUND(quantity), IFNULL(unit_price, 'none')) FROM ka_quote_lines WHERE quote_id = $T6814_Q")" "1|M6814|2|none"
# 4.1.2 review: the same over MCP – a code with a variant means that pair also where an own row has the code; a shared code alone is refused
mcp_call "$API_TOKEN" save_collection_item "{\"collection\":\"$T6814_SLUG\",\"name\":\"Lampa 6814\",\"slug\":\"lampa-6814\",\"values\":{\"code\":\"LA6814\",\"variants\":\"Základní | LA6814\nVelká | LB6814\"},\"visible\":true}" > /dev/null
T6814_LAMP=$(t6814_item lampa-6814)
mcp_call "$API_TOKEN" save_price "{\"price_list\":\"$T6814_L\",\"code\":\"T6814\",\"label\":\"Vlastní T6814\",\"unit_price\":\"5\"}" > /dev/null
mcp_call "$API_TOKEN" save_price "{\"price_list\":\"$T6814_L\",\"prices\":[{\"code\":\"LA6814\",\"variant\":\"LA6814\",\"unit_price\":\"100\"},{\"code\":\"T6814\",\"variant\":\"M6814\",\"unit_price\":\"700\"}]}" > /dev/null
T6814_SHARED=$(mcp_call "$API_TOKEN" save_price "{\"price_list\":\"$T6814_L\",\"code\":\"M6814\",\"unit_price\":\"1\"}")
expect "4.1.2: save_price by code and variant prices that variant, not the own row of the code; a shared variant code alone is refused" \
  "$(sq "SELECT CONCAT_WS('|', (SELECT unit_price FROM ka_prices WHERE price_list_id = $T6814_L AND item_id = $T6814_LAMP AND variant_code = 'LA6814'), (SELECT unit_price FROM ka_prices WHERE price_list_id = $T6814_L AND item_id = $T6814_TANK AND variant_code = 'M6814'), (SELECT unit_price FROM ka_prices WHERE price_list_id = $T6814_L AND item_id IS NULL AND code = 'T6814'))")|$(grep -c 'does not name one product' <<< "$T6814_SHARED")" "100.00|700.00|5.00|1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=edit&id=$T6814_Q"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=save" -d "_csrf=$(csrf)" -d "id=$T6814_Q" --data-urlencode "add_product=#$T6814_LAMP:LA6814"
expect "4.1.2: a variant with its own product's code is added as the variant with its price" "$(sq "SELECT CONCAT_WS('|', name, variant_code, unit_price) FROM ka_quote_lines WHERE quote_id = $T6814_Q AND item_id = $T6814_LAMP")" "Lampa 6814 – Základní|LA6814|100.00"
printf 'code;price;name\nM6814;999;Tričko M\n' > "$WORK/t6814.csv"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=prices_import" -F "_csrf=$(csrf)" -F "list=$T6814_L" -F "csv=@$WORK/t6814.csv;type=text/csv"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=prices&list=$T6814_L&import=1"
expect "4.1.2: the import preview says that several products have the variant code and imports nothing" "$(grep -c 'variantu s tímto kódem má více produktů\|several products have a variant with this code' "$WORK/response")|$(grep -c 'type="submit" disabled' "$WORK/response")" "1|1"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=prices_import" -d "_csrf=$(csrf)" -d "list=$T6814_L" -d discard=1
sq "DELETE FROM ka_quote_lines WHERE quote_id IN (SELECT id FROM ka_quotes WHERE title = 'T6814'); DELETE FROM ka_quotes WHERE title = 'T6814'; DELETE FROM ka_prices WHERE price_list_id = $T6814_L; DELETE FROM ka_price_lists WHERE id = $T6814_L;
  DELETE FROM ka_kolekce_polozky WHERE idk = $T6814_IDK; DELETE FROM ka_kolekce WHERE idk = $T6814_IDK" > /dev/null
features --exact "$T6814_EXT"
