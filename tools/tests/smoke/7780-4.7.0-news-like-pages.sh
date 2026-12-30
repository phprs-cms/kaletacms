echo "== 4.7.0: a news item is saved, shown and moved to the trash like a page – Save stays, the message leads to the site, one item goes to the trash and back"
S7780_CAT=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7780', 's7780', ''); SELECT LAST_INSERT_ID();")
S7780_AUTHOR=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'autor'"); S7780_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
s7780_t() { boot_php_args 'Kaleta\Core\Language::set("cs", "admin-"); echo t($argv[1], ...array_slice($argv, 2));' "$@"; }
s7780_add() { sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, autor, datum, visible) VALUES ('s7780-$1', 'S7780 $1', '', '<p>x</p>', $S7780_CAT, $S7780_AUTHOR, '$(site_time '-1 day')', $2); SELECT LAST_INSERT_ID();"; }
s7780_row() { sq "SELECT CONCAT(visible, '|', smazano IS NOT NULL) FROM ka_novinky WHERE idc = $1"; }
# s7780_post <jar> <action> <fields…>: posts it and follows to the page it leads to; S7780_TO = where
s7780_post() { local jar="$1" action="$2"; shift 2
  curl -s -b "$jar" -c "$jar" -o "$WORK/response" "$B/admin.php?module=news"
  S7780_TO=$(curl -s -b "$jar" -c "$jar" -o "$WORK/response" -w '%{redirect_url}' -X POST "$B/admin.php?module=news&action=$action" -d "_csrf=$(csrf)" "$@"); S7780_TO=${S7780_TO#"$B"/admin.php?}
  [ -z "$S7780_TO" ] || curl -s -b "$jar" -c "$jar" -o "$WORK/response" "$B/admin.php?$S7780_TO"; }
# the message: type, text, where its link leads, what its Undo sends
s7780_says() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d);
  foreach ($x->query("//p[contains(@class, \"hlaska-\") and @role=\"status\"]") as $p) { $link = $x->query("a[@target]", $p)->item(0); $undo = $x->query("button", $p)->item(0);
    foreach ([$link, $undo] as $n) { if ($n) { $p->removeChild($n); } }
    echo substr($p->getAttribute("class"), 14), ": ", trim($p->textContent), $link ? " [" . parse_url($link->getAttribute("href"), PHP_URL_PATH) . "]" : "";
    if ($undo) { $f = $x->query("//form[@id=\"" . $undo->getAttribute("form") . "\"]")->item(0); echo " {", preg_replace("~^.*\?~", "", $f->getAttribute("action")), " ", $undo->getAttribute("name"), "=", $undo->getAttribute("value"), "}"; } }' -- "$WORK/response"; }
# the question before the trash in the form of an item, else in its row of the list
s7780_asks() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); echo (new DOMXPath($d))->evaluate("string(//form[contains(@action, \"action=delete\") and input[@value=\"" . $argv[2] . "\"]]/@data-potvrdit)");' -- "$WORK/response" "$1"; }
s7780_buttons() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
  foreach ($x->query("//form[contains(@class, \"formular-clanek\")]//button[@type=\"submit\" and not(@form)]") as $b) { $out[] = trim($b->textContent) . ($b->getAttribute("value") !== "" ? "=" . $b->getAttribute("value") : "") . ($b->hasAttribute("disabled") ? " off" : ""); } echo implode(", ", $out);' -- "$WORK/response"; }
S7780_LIVE=$(s7780_add live 1); S7780_DRAFT=$(s7780_add draft 0); S7780_OTHER=$(s7780_add other 0); sq "UPDATE ka_novinky SET autor = 1 WHERE idc = $S7780_OTHER" > /dev/null

# ---------- the form ----------
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news&action=edit&id=$S7780_LIVE"
expect "4.7.0: the form sends only Save and Save and close, Save is the first (Enter in a field)" "$(s7780_buttons)" "$(s7780_t Save)=zustat, $(s7780_t 'Save and close')"
expect "4.7.0: above it the live item on the site, under it the trash" "$(grep -c "/novinky/s7780-live\" target=\"_blank\" rel=\"noopener\">$(s7780_t 'View on site')<" "$WORK/response")|$(grep -c "action=delete\" data-potvrdit=.*name=\"smaz\[\]\" value=\"$S7780_LIVE\"" "$WORK/response")" "1|1"
curl -s -b "$JAR2" -c "$JAR2" -o "$WORK/response" "$B/admin.php?module=news&action=edit&id=$S7780_LIVE"
expect "4.7.0: an author cannot save their published item nor move it to the trash" "$(s7780_buttons)|$(grep -c 'action=delete"' "$WORK/response" || true)" "$(s7780_t Save)=zustat off, $(s7780_t 'Save and close') off|0"

S7780_GOES=$(s7780_t 'Move the news item to the trash? It disappears from the site; you can restore it for 30 days, as a draft.'); S7780_MOVES=$(s7780_t 'Move the news item to the trash? You can restore it for 30 days, as a draft.')
S7780_PLAN=$(s7780_add plan 1); sq "UPDATE ka_novinky SET datum = '$(site_time '+3 days')' WHERE idc = $S7780_PLAN" > /dev/null
s7780_question() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news&$1"; [ "$(s7780_asks "$2")" = "$S7780_GOES" ] && echo goes || { [ "$(s7780_asks "$2")" = "$S7780_MOVES" ] && echo moves || echo "?"; }; }
expect "4.7.0: only an item visitors see is said to disappear from the site – not a draft or a scheduled one, in the form and in the list" \
  "$(for S7780_I in "$S7780_LIVE" "$S7780_DRAFT" "$S7780_PLAN"; do s7780_question "action=edit&id=$S7780_I" "$S7780_I"; s7780_question "category=$S7780_CAT" "$S7780_I"; done | tr '\n' ' ')" "goes goes moves moves moves moves "
sq "DELETE FROM ka_novinky WHERE idc = $S7780_PLAN" > /dev/null
S7780_PG=$(page_new 'S7780 page' s7780-page); s7780_page() { sq "UPDATE ka_stranky SET zobrazit = $1 WHERE ids = $S7780_PG" > /dev/null; curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"
  php -r 'preg_match("#action=delete\" data-potvrdit=\"([^\"]*)\">(?:(?!</form>).)*name=\"ids\" value=\"" . $argv[2] . "\"#s", (string) file_get_contents($argv[1]), $m); echo html_entity_decode($m[1] ?? "none", ENT_QUOTES);' -- "$WORK/response" "$S7780_PG"; }
expect "4.7.0: a page – the same: only a visible one disappears from the site; both come back hidden" "$(s7780_page 1)|$(s7780_page 0)" \
  "$(s7780_t 'Move the page to the trash? It disappears from the site; you can restore it for 30 days, it comes back hidden.')|$(s7780_t 'Move the page to the trash? You can restore it for 30 days, it comes back hidden.')"
sq "DELETE FROM ka_stranky WHERE ids = $S7780_PG" > /dev/null

# ---------- saving ----------
s7780_save() { local jar="$1" id="$2"; shift 2; s7780_post "$jar" save -d "idc=$id" -d "autor=$S7780_AUTHOR" -d "tema=$S7780_CAT" --data-urlencode "text=<p>S7780</p>" "$@"; }
s7780_save "$JAR" "$S7780_LIVE" -d "titulek=S7780 live" -d seo_link=s7780-live -d stav=vydany -d "datum=$(site_time '-1 day' 'Y-m-d\TH:i')" -d po_ulozeni=zustat
expect "4.7.0: Save of a live item stays in the form and leads to the site" "$S7780_TO|$(s7780_says)" "module=news&action=edit&id=$S7780_LIVE|ok: $(s7780_t 'Saved. The news item is on the site.') [/novinky/s7780-live]"
expect "4.7.0: … the message is there once" "$(curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news"; s7780_says)" ""
s7780_save "$JAR" "$S7780_LIVE" -d "titulek=S7780 live" -d seo_link=s7780-live -d stav=vydany -d "datum=$(site_time '-1 day' 'Y-m-d\TH:i')" -d po_ulozeni=vypis
expect "4.7.0: po_ulozeni=vypis and no po_ulozeni lead to the list as before" "$S7780_TO|$(s7780_says)" "module=news|ok: $(s7780_t 'Saved. The news item is on the site.') [/novinky/s7780-live]"
s7780_save "$JAR" 0 -d "titulek=東京" -d stav=vydany; S7780_NEW=$(sq "SELECT MAX(idc) FROM ka_novinky WHERE tema = $S7780_CAT")
expect "4.7.0: a new item without a Latin title – the link has the address it really got" "$(s7780_says | grep -o '\[.*\]')" "[/novinky/$(sq "SELECT seo_link FROM ka_novinky WHERE idc = $S7780_NEW")]"
s7780_save "$JAR" "$S7780_NEW" -d "titulek=S7780 later" -d stav=vydany -d "datum=$(site_time '+3 days' 'Y-m-d\TH:i')"; S7780_SAYS=$(s7780_says)
S7780_ON=$(s7780_t 'Saved. It will appear on the site on %s.' '|'); [ "${S7780_SAYS#"ok: ${S7780_ON%%|*}"}" = "$S7780_SAYS" ] || S7780_SAYS="on: $(echo "$S7780_SAYS" | grep -o '\[.*' || true)"
expect "4.7.0: a scheduled item says when, without a link" "$S7780_SAYS" "on: "
s7780_save "$JAR" "$S7780_NEW" -d "titulek=S7780 later" -d stav=vydany -d "datum=$(site_time '-3 days' 'Y-m-d\TH:i')" -d "valid_until=$(site_time '-1 day' Y-m-d)"
expect "4.7.0: an item past its Visible until does not say it is on the site" "$(s7780_says)" "ok: $(s7780_t 'News item saved.')"
# a refused save changed nothing – the link above the form leads to what is stored, not to what was typed
s7780_link() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $a = (new DOMXPath($d))->query("//p[contains(@class, \"navigace-radek\")]/a[@target]")->item(0); $u = parse_url($a->getAttribute("href")); echo trim($a->textContent), " ", $u["path"], isset($u["query"]) ? "?" . $u["query"] : "";' -- "$WORK/response"; }
s7780_save "$JAR" "$S7780_DRAFT" -d "titulek=S7780 draft" -d seo_link=s7780-typed -d stav=vydany -d canonical_url=nonsense
expect "4.7.0: a refused publishing of a draft – the link is still its preview at its own address" "$S7780_TO|$(s7780_row "$S7780_DRAFT")|$(s7780_link)" "|0|0|$(s7780_t Preview) /novinky/s7780-draft?preview=1"
s7780_save "$JAR" "$S7780_LIVE" -d "titulek=S7780 live" -d seo_link=s7780-typed -d stav=koncept -d canonical_url=nonsense
expect "4.7.0: … and of a live item turned to a draft – it is still on the site" "$S7780_TO|$(s7780_row "$S7780_LIVE")|$(s7780_link)" "|1|0|$(s7780_t 'View on site') /novinky/s7780-live"
# the refused form has everything as it was typed: the address (an empty one stays empty and follows the corrected headline), the original of a translation, "Mark as updated"
s7780_typed() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $v = fn($n) => $x->query("//input[@name=\"$n\"]")->item(0);
  echo $v("seo_link")?->getAttribute("value"), "|", $v("preklad_z") ? $v("preklad_z")->getAttribute("value") : "-", "|", (int) $v("oznacit_aktualizaci")?->hasAttribute("checked");' -- "$WORK/response"; }
S7780_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7780_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'en')" > /dev/null
s7780_save "$JAR" "$S7780_LIVE" -d "titulek=S7780 live" -d "seo_link=S7780 Typed" -d stav=vydany -d canonical_url=nonsense -d preklad_z=s7780-original -d oznacit_aktualizaci=1
expect "4.7.0: a refused form keeps the address, the original and Mark as updated as typed" "$S7780_TO|$(s7780_typed)" "|S7780 Typed|s7780-original|1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news&action=edit&id=$S7780_LIVE"
expect "4.7.0: … the stored item is as it was" "$(s7780_typed)" "s7780-live||0"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7780_LANGS')" > /dev/null; features --exact "$S7780_FEATURES"
s7780_save "$JAR" 0 -d "titulek=S7780 Wrokshop" -d stav=koncept -d "datum=$(site_time '+1 day' Y-m-d)" -d datum_time=8h
expect "4.7.0: an empty address of a refused item stays empty" "$(s7780_typed | cut -d'|' -f1)" ""
s7780_save "$JAR" 0 -d "titulek= " -d stav=koncept
expect "4.7.0: … also without a headline" "$(s7780_typed | cut -d'|' -f1)" ""
s7780_save "$JAR2" "$S7780_DRAFT" -d "titulek=S7780 draft" -d seo_link=s7780-draft -d stav=vydany
expect "4.7.0: an author's item waits for an editor as before" "$(s7780_says)|$(s7780_row "$S7780_DRAFT")" "ok: $(s7780_t 'News item saved. It will appear on the site once an editor publishes it.')|0|0"

# ---------- the list and the trash ----------
s7780_menu() { php -r 'preg_match("~id=\"vice-novinka-" . $argv[2] . "\".*?</div>~s", file_get_contents($argv[1]), $m); echo substr_count($m[0] ?? "", "action=duplicate"), "|", preg_match("~action=delete\" data-potvrdit=\"[^\"]+\">~", $m[0] ?? "");' -- "$WORK/response" "$1"; }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news&category=$S7780_CAT"
expect "4.7.0: the menu of a row has Duplicate and Move to trash with a question; the selected rows have one way there, with its own" \
  "$(s7780_menu "$S7780_LIVE")|$(grep -c '<option value="kos" data-potvrdit="' "$WORK/response")|$(grep -c 'action=bulk" data-potvrdit="[^"]*" data-needs-selection' "$WORK/response")|$(grep -c 'nebezpecne' "$WORK/response")" "1|1|1|1|$(sq "SELECT COUNT(*) FROM ka_novinky WHERE tema = $S7780_CAT AND smazano IS NULL")"
curl -s -b "$JAR2" -c "$JAR2" -o "$WORK/response" "$B/admin.php?module=news&category=$S7780_CAT"
expect "4.7.0: an author has it at their draft, not at what is published" "$(s7780_menu "$S7780_DRAFT") $(s7780_menu "$S7780_LIVE")" "1|1 1|0"
S7780_NO="chyba: $(s7780_t 'The news item stays where it is: it is already in the trash, or only an editor or administrator can move it there.')"
s7780_post "$JAR2" delete -d "smaz[]=$S7780_LIVE"
expect "4.7.0: … and the server refuses their published item" "$(s7780_says)|$(s7780_row "$S7780_LIVE")" "$S7780_NO|1|0"
s7780_post "$JAR2" delete -d "smaz[]=$S7780_OTHER"
expect "4.7.0: … and an item of somebody else" "$(s7780_says)|$(s7780_row "$S7780_OTHER")" "$S7780_NO|0|0"
s7780_post "$JAR" delete -d "smaz[]=$S7780_DRAFT"; S7780_DONE="ok: $(s7780_t 'The news item is in the trash. You can restore it for %d days; it comes back as a draft.' 30)"
s7780_post "$JAR" delete -d "smaz[]=$S7780_LIVE"
expect "4.7.0: one item in the trash – the message offers to take back exactly this one" "$S7780_TO|$(s7780_says)|$(s7780_row "$S7780_LIVE")" "module=news|$S7780_DONE {module=news&action=restore smaz[]=$S7780_LIVE}|0|1"
expect "4.7.0: … and it is not on the site" "$(curl -s -o /dev/null -w '%{http_code}' "$B/novinky/s7780-live")" "404"
curl -s -b "$JAR" -o /dev/null -X POST "$B/admin.php?module=news&action=restore" -d "smaz[]=$S7780_LIVE" -d undo=1
expect "4.7.0: Undo without the form token does nothing" "$(s7780_row "$S7780_LIVE")" "0|1"
s7780_post "$JAR2" restore -d "smaz[]=$S7780_OTHER" -d undo=1
expect "4.7.0: Undo of an item an author may not open restores nothing" "$S7780_TO|$(s7780_says | cut -d: -f1)" "module=news&status=kos|chyba"
s7780_post "$JAR" restore -d "smaz[]=$S7780_LIVE" -d undo=1
expect "4.7.0: Undo brings back this item only, as a draft, and returns to the list" "$S7780_TO|$(s7780_says)|$(s7780_row "$S7780_LIVE") $(s7780_row "$S7780_DRAFT")" "module=news|ok: $(s7780_t 'The news item is back as a draft. Visitors see it once it is published.')|0|0 0|1"
s7780_post "$JAR" delete -d "smaz[]=$S7780_LIVE" -d "smaz[]=$S7780_OTHER"
expect "4.7.0: more items at once keep their message" "$(s7780_says)" "ok: $(s7780_t 'News items moved to the trash: %d. They can be restored for 30 days (News → Trash).' 2)"
s7780_post "$JAR" restore -d "smaz[]=$S7780_LIVE"; s7780_post "$JAR" bulk -d provest=kos -d "oznacene[]=$S7780_LIVE"
expect "4.7.0: the bulk action moves the ticked rows (oznacene[], as in the other lists)" "$(s7780_says)|$(s7780_row "$S7780_LIVE")" "ok: $(s7780_t 'News items moved to the trash: %d. They can be restored for 30 days (News → Trash).' 1)|0|1"
expect "4.7.0: the change log has every move and the way back" "$(sq "SELECT GROUP_CONCAT(akce ORDER BY idp SEPARATOR ', ') FROM ka_protokol WHERE idp > $S7780_LOG AND popis = 'S7780 live' AND akce <> 'save'")" \
  "moved to trash, restored from trash, moved to trash, restored from trash, bulk moved to trash"

# ---------- a page has the same way back ----------
S7780_PAGE=$(page_new 'S7780 page' s7780-page); sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7780_PAGE" > /dev/null
s7780_page() { sq "SELECT CONCAT(zobrazit, '|', smazano IS NOT NULL) FROM ka_stranky WHERE ids = $S7780_PAGE"; }
s7780_pages() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=$1" -d "_csrf=$(csrf)" -d "ids=$S7780_PAGE" -d undo=1; curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; }
S7780_BIN="ok: $(s7780_t 'The page is in the trash. You can restore it for %d days; it comes back hidden.' 30)"
s7780_pages delete; expect "4.7.0: a page in the trash – the message says it comes back hidden and offers Undo" "$(s7780_says)|$(s7780_page)" "$S7780_BIN {module=pages&action=restore ids=$S7780_PAGE}|0|1"
s7780_pages delete; expect "4.7.0: … nothing to take back when it was there already" "$(s7780_says)" "$S7780_BIN"
s7780_pages restore; expect "4.7.0: … Undo brings it back, hidden" "$(s7780_says)|$(s7780_page)" "ok: $(s7780_t 'The page has been restored as hidden – publish it in its settings.')|0|0"
sq "DELETE FROM ka_stranky WHERE ids = $S7780_PAGE" > /dev/null
sq "DELETE FROM ka_novinky WHERE tema = $S7780_CAT; DELETE FROM ka_kategorie WHERE idt = $S7780_CAT" > /dev/null
