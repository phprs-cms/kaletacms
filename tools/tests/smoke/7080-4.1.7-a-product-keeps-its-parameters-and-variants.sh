echo "== 4.1.7: saving a product in the admin keeps its parameters and variants"
S7080_PARAMETERS=$'Height: 75 cm\nWidth: 160 cm\nMaterial: oak'; S7080_VARIANTS=$'Oak | D1 | 3000\nWalnut | O1 | 3400'
sq "INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('S7080 tables', 's7080-tables', '[{\"klic\":\"price\",\"popisek\":\"Price\",\"typ\":\"cislo\"},{\"klic\":\"parameters\",\"popisek\":\"Parameters\",\"typ\":\"parametry\"},{\"klic\":\"variants\",\"popisek\":\"Variants\",\"typ\":\"varianty\"}]')" > /dev/null
S7080_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7080-tables'")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, zobrazit, datum, data) VALUES ($S7080_IDK, 'S7080 table', 's7080-table', 1, '$(site_time)', JSON_OBJECT('price', '3000', 'parameters', '${S7080_PARAMETERS//$'\n'/\\n}', 'variants', '${S7080_VARIANTS//$'\n'/\\n}'))" > /dev/null
S7080_IDP=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE seo_link = 's7080-table'")
admin_page "module=collections&action=item&id=$S7080_IDK&item=$S7080_IDP" > /dev/null
# the body a browser posts: an <input> has no line breaks, a <textarea> keeps them; only the price is changed
php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $f = $x->query("//form[.//input[@name=\"idp\"] and .//input[@name=\"nazev\"]]")->item(0); $q = [];
  foreach ($x->query(".//input|.//select|.//textarea", $f) as $e) { $n = $e->getAttribute("name"); $t = $e->getAttribute("type"); if ($n === "" || $t === "submit" || (in_array($t, ["checkbox", "radio"], true) && !$e->hasAttribute("checked"))) continue;
    $v = $e->nodeName === "select" ? (($o = $x->query(".//option[@selected]", $e)->item(0) ?? $x->query(".//option", $e)->item(0)) ? $o->getAttribute("value") : "")
      : ($e->nodeName === "textarea" ? str_replace("\n", "\r\n", $e->textContent) : str_replace(["\r", "\n"], "", $e->getAttribute("value")));
    $q[] = rawurlencode($n) . "=" . rawurlencode($n === "data[price]" ? "3200" : $v); }
  echo implode("&", $q);' -- "$WORK/response" > "$WORK/s7080.body"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=collections&action=save_item" --data-binary "@$WORK/s7080.body"
s7080_value() { sq "SELECT REPLACE(JSON_UNQUOTE(JSON_EXTRACT(data, '\$.$1')), CHAR(10), '/') FROM ka_kolekce_polozky WHERE idp = $S7080_IDP"; }
expect "4.1.7: the new price is saved" "$(s7080_value price)" "3200"
expect "4.1.7: the parameters keep their lines" "$(s7080_value parameters)" "${S7080_PARAMETERS//$'\n'//}"
expect "4.1.7: the variants keep their lines" "$(s7080_value variants)" "${S7080_VARIANTS//$'\n'//}"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7080_IDK; DELETE FROM ka_kolekce WHERE idk = $S7080_IDK" > /dev/null
