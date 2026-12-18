echo "== 4.1.0: pre-orders – a slot fills up, a double submit is one order, an impossible day is no error"
# the unit file 6770 covers the pure parts (slots, deadline, prices, IBAN); here the order goes through POST /_preorder and the database
P6740_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +preorders
mcp create_collection '{"name":"Menu 6740","slug":"menu-6740","fields":[{"label":"Cena","type":"text"}]}' > /dev/null
mcp save_collection_item '{"collection":"menu-6740","name":"Polévka 6740","slug":"polevka-6740","values":{"cena":"89"},"visible":true}' > /dev/null
P6740_ITEM=$(sq "SELECT p.idp FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link = 'menu-6740' AND p.seo_link = 'polevka-6740'")
p6740_setting() { sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('$1', '$2') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)" > /dev/null; }
p6740_setting preorder_collection menu-6740; p6740_setting preorder_hours 'Po-Ne 11:00-12:00'; p6740_setting preorder_capacity 2
p6740_setting preorder_slot_minutes 30; p6740_setting preorder_cutoff_time 23:59; p6740_setting preorder_payments cash; p6740_setting preorder_paused 0
mcp vytvor_stranku '{"titulek":"Predobjednavka 6740","adresa":"predobjednavka-6740","zobrazit":true}' > "$WORK/response"; mcp_text
P6740_PAGE=$(grep -o '"id":[0-9]*' "$WORK/text" | head -1 | sed 's/"id"://')
mcp stavba_uloz "{\"id\":${P6740_PAGE:-0},\"publikovat\":true,\"stavba\":{\"v\":1,\"deti\":[{\"typ\":\"sekce\",\"deti\":[{\"id\":\"po6740\",\"typ\":\"predobjednavka\",\"obsah\":{}}]}]}}" > /dev/null
curl -s -o "$WORK/preorder.html" "$B/predobjednavka-6740"
P6740_DAY=$(site_time "+2 days" Y-m-d)
grep -q "name=\"items\[$P6740_ITEM\]\"" "$WORK/preorder.html" && grep -q "value=\"$P6740_DAY 11:30\"" "$WORK/preorder.html" && ! grep -q "value=\"$P6740_DAY 12:00\"" "$WORK/preorder.html" \
  && echo "  ok     4.1.0 pre-order: the element offers the dish and the slots that fit before the closing" || { echo "  CHYBA  4.1.0 pre-order element"; ERRORS=$((ERRORS+1)); }
P6740_SOURCE=$(grep -o 'name="zdroj" value="[^"]*"' "$WORK/preorder.html" | head -1 | sed 's/.*value="//;s/"$//')
P6740_TIME=$(grep -o 'name="as_cas" value="[^"]*"' "$WORK/preorder.html" | head -1 | sed 's/.*value="//;s/"$//')
P6740_SIGNATURE=$(grep -o 'name="as_podpis" value="[^"]*"' "$WORK/preorder.html" | head -1 | sed 's/.*value="//;s/"$//')
as_backdate "predobjednavka|$P6740_SOURCE|po6740" P6740_TIME P6740_SIGNATURE
sq "DELETE FROM ka_kontrola_ip WHERE typ = 'predobjednavka'" > /dev/null
p6740_order() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -X POST "$B/_preorder" -d "zdroj=$P6740_SOURCE" -d prvek=po6740 -d zpet=/predobjednavka-6740 \
  -d "as_cas=$P6740_TIME" -d "as_podpis=$P6740_SIGNATURE" -d "items[$P6740_ITEM]=2" -d platba=cash -d jmeno=Test -d telefon=+420777000740 -d souhlas=1 "$@"; }
p6740_count() { sq "SELECT COUNT(*) FROM ka_preorders WHERE email LIKE '%-6740@example.cz' AND status <> 'cancelled'"; }
P6740_R=$(p6740_order --data-urlencode "slot=$P6740_DAY 11:00" -d email=a-6740@example.cz)
case "$P6740_R" in *result=ok*) echo "  ok     4.1.0 pre-order: the first order of the slot is taken";; *) echo "  CHYBA  4.1.0 pre-order: first order: $P6740_R"; ERRORS=$((ERRORS+1));; esac
case "$(p6740_order --data-urlencode "slot=$P6740_DAY 11:00" -d email=a-6740@example.cz)" in *result=ok*) echo "  ok     4.1.0 pre-order: a double submit answers as the first one";; *) echo "  CHYBA  4.1.0 pre-order: double submit answer"; ERRORS=$((ERRORS+1));; esac
expect "4.1.0 pre-order: the double submit is one order, one e-mail and one place of the slot" \
  "$(p6740_count)|$(sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 'a-6740@example.cz'")|$(sq "SELECT COUNT(*) FROM ka_preorder_slots WHERE pickup_day = '$P6740_DAY'")" "1|1|1"
case "$(p6740_order --data-urlencode "slot=$P6740_DAY 11:00" -d email=b-6740@example.cz)" in *result=ok*) echo "  ok     4.1.0 pre-order: the second order takes the last place";; *) echo "  CHYBA  4.1.0 pre-order: second order"; ERRORS=$((ERRORS+1));; esac
case "$(p6740_order --data-urlencode "slot=$P6740_DAY 11:00" -d email=c-6740@example.cz)" in *result=full*) echo "  ok     4.1.0 pre-order: a full slot refuses the third order";; *) echo "  CHYBA  4.1.0 pre-order: the full slot took an order"; ERRORS=$((ERRORS+1));; esac
expect "4.1.0 pre-order: two orders in the slot of capacity 2" "$(p6740_count)" "2"
curl -s -o "$WORK/preorder.html" "$B/predobjednavka-6740"
grep -q "value=\"$P6740_DAY 11:00\" required disabled" "$WORK/preorder.html" && echo "  ok     4.1.0 pre-order: the form shows the full slot as unavailable" || { echo "  CHYBA  4.1.0 pre-order: full slot in the form"; ERRORS=$((ERRORS+1)); }
case "$(p6740_order --data-urlencode "slot=2026-12-32 11:00" -d email=d-6740@example.cz)" in 303*result=*) echo "  ok     4.1.0 pre-order: a day that does not exist is a calm answer, not an error";; *) echo "  CHYBA  4.1.0 pre-order: impossible day"; ERRORS=$((ERRORS+1));; esac
case "$(p6740_order --data-urlencode "slot=$P6740_DAY 11:30" -d email=e-6740@example.cz -d "items[$P6740_ITEM]=50" -d "items[0$P6740_ITEM]=50" -d "items[00$P6740_ITEM]=50" -d "items[000$P6740_ITEM]=50" -d "items[0000$P6740_ITEM]=50")" in
  *result=ok*) expect "4.1.0 pre-order: one dish written five ways is one line of at most 50 pieces" "$(sq "SELECT CONCAT(COUNT(*), '|', MAX(quantity)) FROM ka_preorder_items i JOIN ka_preorders o ON o.id = i.preorder_id WHERE o.email = 'e-6740@example.cz'")" "1|50";;
  *) echo "  CHYBA  4.1.0 pre-order: the order with one dish written five ways"; ERRORS=$((ERRORS+1));; esac
# the packaging saved before the hand-out (the owner's request): it goes into the QR code and the amount to pay, the order keeps
# its status; the hand-out starts from it and records food + packaging; once handed out it cannot be changed any more
P6740_ID=$(sq "SELECT id FROM ka_preorders WHERE email = 'a-6740@example.cz'")
p6740_admin() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=preorders&action=$1" -d "_csrf=$TOKEN" -d "id=${P6740_ID:-0}" "${@:2}"; }
p6740_admin packaging -d obaly=12,50
expect "4.1.0 pre-order: the packaging is saved ahead, the order keeps its status, the step is in its history" \
  "$(sq "SELECT CONCAT(packaging, '|', status, '|', (SELECT COUNT(*) FROM ka_preorder_log WHERE preorder_id = ${P6740_ID:-0} AND action = 'packaging')) FROM ka_preorders WHERE id = ${P6740_ID:-0}")" "12.50|new|1"
p6740_admin packaging -d obaly=abc
p6740_admin packaging -d obaly=12.5
expect "4.1.0 pre-order: a packaging that is not an amount changes nothing, the same amount again writes no second history row" \
  "$(sq "SELECT CONCAT(packaging, '|', (SELECT COUNT(*) FROM ka_preorder_log WHERE preorder_id = ${P6740_ID:-0} AND action = 'packaging')) FROM ka_preorders WHERE id = ${P6740_ID:-0}")" "12.50|1"
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=preorders&action=detail&id=${P6740_ID:-0}"
[ "$(grep -c 'name="obaly"' "$WORK/response")" = 1 ] && grep -q 'id="obaly" name="obaly" inputmode="decimal" maxlength="10" placeholder="0" value="12.5"' "$WORK/response" && grep -q 'name="obaly_puvodni" value="12.50"' "$WORK/response" \
  && echo "  ok     4.1.0 pre-order: the detail has one packaging field with the saved packaging, the hand-out starts from it" || { echo "  CHYBA  4.1.0 pre-order: the hand-out is not pre-filled with the saved packaging"; ERRORS=$((ERRORS+1)); }
# a stale page (shown before the packaging was saved: another tab, a colleague) must not hand out over the saved packaging
p6740_admin hand -d obaly=0 -d platba=cash -d obaly_puvodni=
expect "4.1.0 pre-order: a hand-out from a page shown before the packaging was saved is refused" "$(sq "SELECT CONCAT(status, '|', packaging) FROM ka_preorders WHERE id = ${P6740_ID:-0}")" "new|12.50"
p6740_admin hand -d obaly=12,50 -d platba=cash -d obaly_puvodni=12.50
p6740_admin packaging -d obaly=99
expect "4.1.0 pre-order: handed out = food + packaging under the method, the packaging no longer changes" \
  "$(sq "SELECT CONCAT(status, '|', packaging, '|', paid_total, '|', paid_by) FROM ka_preorders WHERE id = ${P6740_ID:-0}")" "handed|12.50|190.50|cash"
# 4.1.1: a menu whose categories have no public pages – the form keeps their headings and links nowhere
mcp save_collection_category '{"collection":"menu-6740","name":"Polévky 6740","slug":"polevky-6740","visible":false}' > /dev/null
P6740_CATEGORY=$(sq "SELECT c.id FROM ka_collection_categories c JOIN ka_kolekce k ON k.idk = c.idk WHERE k.seo_link = 'menu-6740' LIMIT 1")
sq "UPDATE ka_collection_categories SET visible = 0 WHERE id = ${P6740_CATEGORY:-0}; INSERT INTO ka_collection_item_categories (idp, category_id) VALUES (${P6740_ITEM:-0}, ${P6740_CATEGORY:-0})" > /dev/null
curl -s -o "$WORK/preorder.html" "$B/predobjednavka-6740"
grep -q '<h3>Polévky 6740</h3>' "$WORK/preorder.html" && ! grep -q 'polevky-6740' "$WORK/preorder.html" \
  && echo "  ok     4.1.1 pre-order: a hidden category is a heading of the form, without a link to its page" || { echo "  CHYBA  4.1.1 pre-order: heading of a hidden category"; ERRORS=$((ERRORS+1)); }
# 4.1.1: paused – visitors get the text only, whoever manages the site and a draft preview get the form with a notice, and no order passes
p6740_setting preorder_paused 1
p6740_form() { grep -q 'data-predobjednavka="po6740"' "$1" || { echo none; return 0; }
  echo "form$(! grep -q 'class="ka-predobjednavka-prazdne"' "$1" || echo +notice)$(! grep -q "value=\"$P6740_DAY 11:30\"" "$1" || echo +times)"; }
curl -s -o "$WORK/preorder.html" "$B/predobjednavka-6740"; P6740_R=$(p6740_form "$WORK/preorder.html")
curl -s -o "$WORK/preorder.html" "$B/predobjednavka-6740?build=koncept&preview_key=1.x"; P6740_R="$P6740_R|$(p6740_form "$WORK/preorder.html")"
curl -s -b "$JAR" -o "$WORK/preorder.html" "$B/predobjednavka-6740"; P6740_R="$P6740_R|$(p6740_form "$WORK/preorder.html")"
mcp preview_link "{\"id\":${P6740_PAGE:-0}}" > "$WORK/response"; mcp_text
P6740_KEY=$(grep -o 'preview_key=[0-9a-z.]*' "$WORK/text" | head -1 | sed 's/preview_key=//')
P6740_PREVIEW="$B/predobjednavka-6740?build=koncept&preview_key=$P6740_KEY"
curl -s -o "$WORK/preorder.html" "$P6740_PREVIEW"; P6740_R="$P6740_R|$(p6740_form "$WORK/preorder.html")"
expect "4.1.1 pre-order paused: a visitor and a false key see no form, the signed-in administrator and a draft preview see it with the notice" "$P6740_R" "none|none|form+notice+times|form+notice+times"
sq "DELETE FROM ka_kontrola_ip WHERE typ = 'predobjednavka'" > /dev/null
p6740_preview_order() { p6740_order --data-urlencode "slot=$P6740_DAY 11:30" -d email=f-6740@example.cz --data-urlencode "nahled=build=koncept&preview_key=$P6740_KEY" -d kotva=predobjednavka-po6740; }
P6740_R=$(p6740_preview_order)
expect "4.1.1 pre-order paused: an order from the preview is refused and returns to the preview" "$P6740_R|$(sq "SELECT COUNT(*) FROM ka_preorders WHERE email = 'f-6740@example.cz'")" \
  "303 $P6740_PREVIEW&preorder=po6740&result=paused#predobjednavka-po6740|0"
# 4.1.1: the preview of a hidden page – its form is not published, so the order is not taken; the answer says so instead of a 404
p6740_setting preorder_paused 0
sq "UPDATE ka_stranky SET zobrazit = 0 WHERE ids = ${P6740_PAGE:-0}" > /dev/null
curl -s -o "$WORK/preorder.html" "$P6740_PREVIEW"
grep -q 'name="nahled" value="build=koncept&amp;preview_key=' "$WORK/preorder.html" && grep -q 'name="kotva" value="predobjednavka-po6740"' "$WORK/preorder.html" \
  && echo "  ok     4.1.1 pre-order: the form of a preview knows where to return" || { echo "  CHYBA  4.1.1 pre-order: the form of a preview does not know where to return"; ERRORS=$((ERRORS+1)); }
P6740_R=$(p6740_preview_order)
expect "4.1.1 pre-order: an order from the preview of a hidden page returns to the preview, none is saved" "$P6740_R|$(sq "SELECT COUNT(*) FROM ka_preorders WHERE email = 'f-6740@example.cz'")" \
  "303 $P6740_PREVIEW&preorder=po6740&result=preview#predobjednavka-po6740|0"
P6740_R="${P6740_R#303 }"
expect "4.1.1 pre-order: the preview it returns to is there and shows the message at the form" \
  "$(curl -s -o "$WORK/preorder.html" -w '%{http_code}' "${P6740_R%#*}")|$(grep -c 'class="ka-predobjednavka-chyba"' "$WORK/preorder.html")|$(p6740_form "$WORK/preorder.html")" "200|1|form+times"
# clean up: the orders, the page, the menu and the settings of this section
sq "DELETE i FROM ka_preorder_items i JOIN ka_preorders o ON o.id = i.preorder_id WHERE o.email LIKE '%-6740@example.cz'; DELETE l FROM ka_preorder_log l JOIN ka_preorders o ON o.id = l.preorder_id WHERE o.email LIKE '%-6740@example.cz';
  DELETE FROM ka_preorders WHERE email LIKE '%-6740@example.cz'; DELETE FROM ka_preorder_slots WHERE pickup_day = '$P6740_DAY'; DELETE FROM ka_kontrola_ip WHERE typ = 'predobjednavka';
  DELETE FROM ka_posta WHERE komu LIKE '%-6740@example.cz'; DELETE FROM ka_stranky WHERE ids = ${P6740_PAGE:-0};
  DELETE FROM ka_collection_item_categories WHERE category_id = ${P6740_CATEGORY:-0}; DELETE FROM ka_collection_category_texts WHERE category_id = ${P6740_CATEGORY:-0}; DELETE FROM ka_collection_categories WHERE id = ${P6740_CATEGORY:-0};
  DELETE p FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link = 'menu-6740'; DELETE FROM ka_kolekce WHERE seo_link = 'menu-6740';
  DELETE FROM ka_nastaveni WHERE promenna IN ('preorder_collection', 'preorder_hours', 'preorder_capacity', 'preorder_slot_minutes', 'preorder_cutoff_time', 'preorder_payments', 'preorder_paused')" > /dev/null
features --exact "$P6740_EXT"
