echo "== 4.2.0 Business details: the opening hours and the closed days first, the same fields saved; a closed day filled in is never lost"
sq "INSERT IGNORE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_type', 'LocalBusiness')" > /dev/null # a partial run has no saved details yet
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"
expect "4.2.0 business: the sections in the order of how often they change, each one a target of the links at the top" \
  "$(grep -o '<fieldset id="[a-z-]*" tabindex="-1">' "$WORK/response" | grep -o 'id="[a-z-]*"' | tr '\n' ' ')|$(grep -o '<a class="navigace" href="#[a-z-]*"' "$WORK/response" | grep -o 'href="[^"]*"' | tr '\n' ' ')" \
  'id="opening-hours" id="closed-days" id="address" id="company" id="signature" |href="#opening-hours" href="#closed-days" href="#address" href="#company" '
grep -q 'class="tlacitka ulozit-pruh"><button class="tl" type="submit" data-save-shortcut' "$WORK/response" && echo "  ok     4.2.0 business: Save settings in the bar" || { echo "  CHYBA  4.2.0 Save settings bar"; ERRORS=$((ERRORS+1)); }
# a save of the form as it is shown changes no setting (an empty one may get its empty row; the field names are the same as before)
S7245_BEFORE=$(sq "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) ORDER BY promenna SEPARATOR '|') FROM ka_nastaveni WHERE (promenna LIKE 'company%' OR promenna = 'email_signature_template') AND hodnota <> ''")
S7245_POST=$(php -r '
  $d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
  foreach ($x->query("//form[contains(@action, \"action=save\")]//*[@name][not(@type=\"submit\")]") as $f) {
    $n = $f->getAttribute("name"); if ($n === "_csrf" || str_starts_with($n, "exception")) { continue; }
    if ($f->getAttribute("type") === "checkbox" && !$f->hasAttribute("checked")) { continue; }
    if ($f->nodeName === "select") { $v = ""; foreach ($x->query(".//option", $f) as $o) { if ($o->hasAttribute("selected") || $v === "") { $v = $o->getAttribute("value"); } } }
    else { $v = $f->nodeName === "textarea" ? $f->textContent : $f->getAttribute("value"); }
    $out[] = urlencode($n) . "=" . urlencode($v);
  }
  echo implode("&", $out);' -- "$WORK/response")
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=save" -d "_csrf=$(csrf)" -d "$S7245_POST"
expect "4.2.0 business: saving the form unchanged keeps every setting" "$(sq "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) ORDER BY promenna SEPARATOR '|') FROM ka_nastaveni WHERE (promenna LIKE 'company%' OR promenna = 'email_signature_template') AND hodnota <> ''")" "$S7245_BEFORE"
# Add closed day: the same field names, added at once
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=hours_add" -d "_csrf=$(csrf)" -d exception_from=2032-12-24 -d exception_closed=1 --data-urlencode "exception_note=S7245 add" -d exception_notice=5
expect "4.2.0 business: Add closed day stores it right away" "$(sq "SELECT CONCAT(date_from, ' ', date_to, ' ', closed, ' ', notice_days) FROM ka_hours_exceptions WHERE note = 'S7245 add'")" "2032-12-24 2032-12-24 1 5"
# Save settings with a closed day filled in but not added: it is added with the rest, never dropped; a wrong one says why
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=save" -d "_csrf=$(csrf)" -d "$S7245_POST" -d exception_from=2032-12-31 -d exception_hours=9:00-12:00 --data-urlencode "exception_note=S7245 save" -d exception_notice=3
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"
expect "4.2.0 business: Save settings adds a filled-in closed day too (changed hours, as typed), the settings unchanged" \
  "$(sq "SELECT CONCAT(date_from, ' ', closed, ' ', hours, ' ', notice_days) FROM ka_hours_exceptions WHERE note = 'S7245 save'")|$(sq "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) ORDER BY promenna SEPARATOR '|') FROM ka_nastaveni WHERE (promenna LIKE 'company%' OR promenna = 'email_signature_template') AND hodnota <> ''")" \
  "2032-12-31 0 9:00-12:00 3|$S7245_BEFORE"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=save" -d "_csrf=$(csrf)" -d "$S7245_POST" -d exception_from=2032-13-40
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"
contains -q 'the last day must not be before the first one\|poslední den nesmí být před prvním' "$WORK/response" && echo "  ok     4.2.0 business: a wrong closed day with Save settings says why" || { echo "  CHYBA  4.2.0 a wrong closed day with Save settings"; ERRORS=$((ERRORS+1)); }
# a closed day without its first day is not dropped in silence, and what was typed comes back once
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=save" -d "_csrf=$(csrf)" -d "$S7245_POST" --data-urlencode "exception_note=S7245 typed <b>" -d exception_hours=dopoledne -d exception_notice=4
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"; curl -s -b "$JAR" -c "$JAR" -o "$WORK/response7245" "$B/admin.php?module=business"
expect "4.2.0 business: a closed day without its first day says why and comes back as typed, once" \
  "$(grep -c 'the last day must not be before the first one\|poslední den nesmí být před prvním' "$WORK/response") $(grep -c 'value="S7245 typed &lt;b&gt;"' "$WORK/response") $(grep -c 'name="exception_hours" value="dopoledne"' "$WORK/response") $(grep -c 'S7245 typed' "$WORK/response7245")" "1 1 1 0"
sq "DELETE FROM ka_hours_exceptions WHERE note LIKE 'S7245%'" > /dev/null
