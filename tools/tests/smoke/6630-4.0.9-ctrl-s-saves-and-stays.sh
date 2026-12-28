echo "== 4.0.9 Ctrl+S (⌘S) in News and collection items: the button that saves and stays (Save, Save and continue) carries the shortcut, a read-only item does not"
# image/admin.js presses the one button[data-save-shortcut] of the form the focus is in (tools/tests/browser/0560-… walks it in
# Chrome); here: which buttons carry it. Only the Save and continue button of the main form, never a delete form, and a
# disabled one where an author sees a published item they cannot save.
s6630_buttons() { php -r '
  $d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
  foreach ($x->query("//*[@data-save-shortcut]") as $b) {
    $form = $b; while ($form && $form->nodeName !== "form") { $form = $form->parentNode; }
    $out[] = $b->nodeName . ":" . $b->getAttribute("name") . "=" . $b->getAttribute("value") . ":" . ($b->hasAttribute("disabled") ? "disabled" : "enabled")
      . ":" . $b->getAttribute("aria-keyshortcuts") . ":" . ($form ? explode(" ", $form->getAttribute("class"))[0] . "/" . preg_replace("/^.*action=/", "", $form->getAttribute("action")) : "none");
  }
  echo implode(" ", $out);' -- "$WORK/response"; }

curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=news&action=new"
expect "4.0.9 Ctrl+S: a new news item – Save (4.7.0: it stays in the form) of the main form carries the shortcut" "$(s6630_buttons)" "button:po_ulozeni=zustat:enabled:Control+S Meta+S:formular/save"

S6630_IDU=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'autor'")
sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible, autor) SELECT 's6630-own', 'S6630 own', '', '<p>x</p>', tema, '$(site_time '-1 day')', 1, $S6630_IDU FROM ka_novinky ORDER BY idc LIMIT 1"
S6630_NEWS=$(sq "SELECT idc FROM ka_novinky WHERE seo_link = 's6630-own'")
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=news&action=edit&id=$S6630_NEWS"
expect "4.0.9 Ctrl+S: a published news item for an editor – the shortcut works" "$(s6630_buttons)" "button:po_ulozeni=zustat:enabled:Control+S Meta+S:formular/save"
curl -s -b "$JAR2" -o "$WORK/response" "$B/admin.php?module=news&action=edit&id=$S6630_NEWS"
expect "4.0.9 Ctrl+S: the author's own published news item is read-only – the button stays disabled, so the key stays the browser's" "$(s6630_buttons)" "button:po_ulozeni=zustat:disabled:Control+S Meta+S:formular/save"
sq "DELETE FROM ka_novinky WHERE idc = $S6630_NEWS"

sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S6630', 's6630', '[{\"klic\":\"code\",\"popisek\":\"Code\",\"typ\":\"text\"}]', 1)"
S6630_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's6630'")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi) VALUES ($S6630_K, 'Item S6630', 'item-s6630', '{}', '$(site_time)', 1, 10)"
S6630_P=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $S6630_K")
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=item&id=$S6630_K&item=$S6630_P"
expect "4.0.9 Ctrl+S: a collection item – only Save and continue of the item form, not a version's Restore form" "$(s6630_buttons)" "button:po_ulozeni=zustat:enabled:Control+S Meta+S:formular/save_item&id=$S6630_K" # 4.3.2: the address names the collection
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S6630_K; DELETE FROM ka_kolekce WHERE idk = $S6630_K"
