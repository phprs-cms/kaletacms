echo "== 4.2.0 long forms: Save in a bar at hand – a page and a collection stay in the form with Save (and Ctrl+S), Save and close goes back"
# The bar itself (sticky, never over the focused field) is walked in Chrome by tools/tests/browser/7240-…; here: what each button sends.
s7240_buttons() { php -r '
  $d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
  foreach ($x->query("//*[contains(concat(\" \", @class, \" \"), \" ulozit-pruh \")]/*[self::button or self::input]") as $b) {
    $out[] = $b->getAttribute("name") . "=" . $b->getAttribute("value") . ($b->hasAttribute("data-save-shortcut") ? "+shortcut" : "");
  }
  echo implode(" ", $out);' -- "$WORK/response"; }

sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('s7240', 'S7240', '<p>One</p>', 0, 1)" > /dev/null
S7240_PAGE=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's7240'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=edit&id=$S7240_PAGE"
expect "4.2.0 page form: Save (with the shortcut, stays), Save and close, Save and open in the builder – in the bar" "$(s7240_buttons)" "po_ulozeni=zustat+shortcut = po_ulozeni=stavitel"
S7240_TO=$(save_page -d "ids=$S7240_PAGE" -d titulek=S7240 -d seo_link=s7240 -d zobrazit=1 -d "text=<p>Two</p>" -d po_ulozeni=zustat)
expect "4.2.0 page: Save stores the text and returns to the same form with the message" \
  "$(echo "$S7240_TO" | grep -o 'module=pages&action=edit&id=[0-9]*')|$(sq "SELECT text FROM ka_stranky WHERE ids = $S7240_PAGE")" "module=pages&action=edit&id=$S7240_PAGE|<p>Two</p>"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=edit&id=$S7240_PAGE"
contains -q 'Page saved.\|Stránka byla uložena.' "$WORK/response" && echo "  ok     4.2.0 page: the saved message shows in the form" || { echo "  CHYBA  4.2.0 the saved message after Save"; ERRORS=$((ERRORS+1)); }
S7240_TO=$(save_page -d "ids=$S7240_PAGE" -d titulek=S7240 -d seo_link=s7240 -d zobrazit=1 -d "text=<p>Three</p>")
expect "4.2.0 page: Save and close (no po_ulozeni) goes to the list as before" "$(echo "$S7240_TO" | sed 's/.*admin.php/admin.php/')" "admin.php?module=pages"
S7240_TO=$(save_page -d "ids=$S7240_PAGE" -d titulek= -d seo_link=s7240 -d zobrazit=1 -d "text=<p>Four</p>" -d po_ulozeni=zustat)
expect "4.2.0 page: a refused Save shows the form with the error, nothing stored" "$S7240_TO|$(sq "SELECT text FROM ka_stranky WHERE ids = $S7240_PAGE")" "|<p>Three</p>"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=new"
expect "4.2.0 a new page keeps its own buttons, no bar" "$(s7240_buttons)" ""
sq "DELETE FROM ka_stranky WHERE ids = $S7240_PAGE" > /dev/null

sq "INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('S7240', 's7240c', '[]')" > /dev/null
S7240_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7240c'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=edit&id=$S7240_K"
expect "4.2.0 collection settings: Save (with the shortcut) and Save and close in the bar" "$(s7240_buttons)" "po_ulozeni=zustat+shortcut ="
s7240_collection() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=save" -d "_csrf=$(csrf)" -d "idk=$S7240_K" -d seo_link=s7240c "$@"; }
expect "4.2.0 collection: Save stays in the settings, Save and close goes to the items" \
  "$(s7240_collection -d nazev=S7240b -d po_ulozeni=zustat | grep -o 'action=[a-z]*')|$(sq "SELECT nazev FROM ka_kolekce WHERE idk = $S7240_K")|$(s7240_collection -d nazev=S7240c | grep -o 'action=[a-z]*')" \
  "action=edit|S7240b|action=items"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=new"
expect "4.2.0 a new collection keeps Save collection, no bar" "$(s7240_buttons)" ""
sq "DELETE FROM ka_kolekce WHERE idk = $S7240_K" > /dev/null
