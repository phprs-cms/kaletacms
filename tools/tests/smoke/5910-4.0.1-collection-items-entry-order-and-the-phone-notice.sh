echo "== 4.0.1 daily-03, daily-05, daily-01: order in the list of collection items, what follows Save item, the menu editor's guard, the builder's notice on a phone"
s5910_sq_order() { sq "SELECT GROUP_CONCAT(CONCAT(seo_link, '=', poradi) ORDER BY idp SEPARATOR ' ') FROM ka_kolekce_polozky WHERE idk = ${1:-0}"; }
sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail, zmeneno) VALUES ('Order S5910', 's5910', '[{\"klic\":\"popis\",\"popisek\":\"Popis\",\"typ\":\"text\"}]', 1, '$(site_time)'), ('Other S5910', 's5910-other', '[]', 0, '$(site_time)')" > /dev/null
S5910_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's5910'"); S5910_K2=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's5910-other'")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, jazyk, datum, zmeneno, poradi, smazano) VALUES ($S5910_K, 'Alfa', 'alfa', '{}', 1, '', '2026-01-01', '2026-01-02 03:04:05', 10, NULL),
  ($S5910_K, 'Beta', 'beta', '{}', 0, '', '2026-01-01', '2026-01-02 03:04:05', 20, NULL), ($S5910_K, 'Gama', 'gama', '{}', 1, '', '2026-01-01', '2026-01-02 03:04:05', 30, NULL),
  ($S5910_K, 'Trash', 'trash', '{}', 0, '', '2026-01-01', '2026-01-02 03:04:05', 40, '$(site_time)'), ($S5910_K2, 'Foreign', 'foreign', '{}', 1, '', '2026-01-01', NULL, 50, NULL)" > /dev/null
s5910_id() { sq "SELECT idp FROM ka_kolekce_polozky WHERE seo_link = '$1' AND idk IN ($S5910_K, $S5910_K2)"; }
S5910_A=$(s5910_id alfa); S5910_B=$(s5910_id beta); S5910_G=$(s5910_id gama); S5910_T=$(s5910_id trash); S5910_F=$(s5910_id foreign)

# the list: a number per row and one button; the save keeps the filter of the list and changes only items of the collection
S5910_PAGE=$(curl -s -b "$JAR" -c "$JAR" "$B/admin.php?module=collections&action=items&id=$S5910_K&search=a"); printf '%s' "$S5910_PAGE" > "$WORK/response"; S5910_CSRF=$(csrf)
expect "4.0.1 daily-03: the list has an order field per item outside the trash and one Save order, whose address keeps the search" \
  "$(grep -o 'name="poradi\[[0-9]*\]"' "$WORK/response" | wc -l | tr -d ' ')|$(grep -c 'action=save_order&amp;id='"$S5910_K"'&amp;search=a"' "$WORK/response")" "3|1"
s5910_post() { curl -s -b "${S5910_JAR:-$JAR}" -c "${S5910_JAR:-$JAR}" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=$1" -d "_csrf=$S5910_CSRF" -d "idk=$S5910_K" "${@:2}"; }
echo stale > "$WORK/web/storage/cache/stranky/s5910.html" 2>/dev/null || { mkdir -p "$WORK/web/storage/cache/stranky"; echo stale > "$WORK/web/storage/cache/stranky/s5910.html"; }
S5910_BACK=$(s5910_post "save_order&id=$S5910_K&search=a&page=1" -d "poradi[$S5910_A]=35" -d "poradi[$S5910_B]=" -d "poradi[$S5910_G]=-3" -d "poradi[$S5910_T]=1" -d "poradi[$S5910_F]=1")
expect "4.0.1 daily-03: Save order writes the changed numbers only – an emptied field, an item in the trash and one of another collection stay; the page cache is cleared" \
  "$(s5910_sq_order "$S5910_K")|$(s5910_sq_order "$S5910_K2")|$([ -f "$WORK/web/storage/cache/stranky/s5910.html" ] && echo cached || echo cleared)" "alfa=35 beta=20 gama=-3 trash=40|foreign=50|cleared"
expect "4.0.1 daily-03: back in the same filtered list; the change log has one row with the collection and the count; the content is not marked as edited (the translations stay current)" \
  "$(printf '%s' "$S5910_BACK" | grep -c "action=items&id=$S5910_K&search=a")|$(sq "SELECT GROUP_CONCAT(CONCAT(akce, ':', popis)) FROM ka_protokol WHERE modul = 'collections' AND popis LIKE 's5910%'")|$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = $S5910_K AND zmeneno = '2026-01-02 03:04:05'")" \
  "1|save_order:s5910: 2|4"
s5910_post "save_order&id=$S5910_K" -d "poradi[$S5910_A]=35" > /dev/null
curl -g -s -o /dev/null -b "$JAR" "$B/admin.php?module=collections&action=save_order&id=$S5910_K&poradi[$S5910_A]=1"
S5910_STATUS=$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=collections&action=save_order&id=$S5910_K" -d "idk=$S5910_K" -d "poradi[$S5910_A]=1")
expect "4.0.1 daily-03: nothing changed = no second log row; a GET and a POST without the form token change nothing" \
  "$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'collections' AND akce = 'save_order'")|$(sq "SELECT poradi FROM ka_kolekce_polozky WHERE idp = $S5910_A")|$([ "$S5910_STATUS" = 200 ] && echo accepted || echo refused)" "1|35|refused"

# a role that does not publish (3.35, N107) orders hidden items only
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat) VALUES ('s5910', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")', 'Writer S5910', 's5910@example.com', 'en', 0, '$(site_time)', '$(site_time)', 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'collections' FROM ka_uzivatele WHERE user = 's5910'; DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
S5910_ADMIN_CSRF=$S5910_CSRF; S5910_JAR="$WORK/jar-s5910"; rm -f "$S5910_JAR"
curl -s -c "$S5910_JAR" -o "$WORK/response" "$B/admin.php"; curl -s -b "$S5910_JAR" -c "$S5910_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s5910 --data-urlencode "password=$PASSWORD"
curl -s -b "$S5910_JAR" -c "$S5910_JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=items&id=$S5910_K"; S5910_CSRF=$(csrf)
s5910_post "save_order&id=$S5910_K" -d "poradi[$S5910_A]=1" -d "poradi[$S5910_B]=2" > /dev/null
expect "4.0.1 daily-03: a role that does not publish gets a field only for hidden items and cannot move one on the site" \
  "$(grep -o 'name="poradi\[[0-9]*\]"' "$WORK/response" | tr '\n' ' ')|$(s5910_sq_order "$S5910_K")" "name=\"poradi[$S5910_B]\" |alfa=35 beta=2 gama=-3 trash=40"
S5910_JAR=; S5910_CSRF=$S5910_ADMIN_CSRF

# the item form: what follows the save, and the item on the site
s5910_item() { s5910_post save_item "$@" -d zobrazit=1 -d poradi=5; }
S5910_LIST=$(s5910_item -d idp=0 -d nazev=Delta); S5910_STAY=$(s5910_item -d idp=0 -d nazev=Epsilon -d po_ulozeni=zustat); S5910_NEXT=$(s5910_item -d idp=0 -d nazev=Zeta -d po_ulozeni=dalsi)
expect "4.0.1 daily-03: Save item goes to the list, Save and continue stays on the saved item, Save and add another opens an empty form" \
  "${S5910_LIST#*admin.php?}|${S5910_STAY#*admin.php?}|${S5910_NEXT#*admin.php?}|$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = $S5910_K AND nazev IN ('Delta', 'Epsilon', 'Zeta')")" \
  "module=collections&action=items&id=$S5910_K|module=collections&action=item&id=$S5910_K&item=$(s5910_id epsilon)|module=collections&action=item&id=$S5910_K|3"
s5910_form() { curl -s -b "$JAR" "$B/admin.php?module=collections&action=item&id=$1&item=$2" | grep -c "data-item-on-site"; }
expect "4.0.1 daily-03: the form links to the item on the site – not for a hidden item, a new one or a collection without item pages" \
  "$(curl -s -b "$JAR" "$B/admin.php?module=collections&action=item&id=$S5910_K&item=$S5910_A" | grep -o 'href="[^"]*" target="_blank" rel="noopener" data-item-on-site' | grep -c '/s5910/alfa"')|$(s5910_form "$S5910_K" "$S5910_B" || true)|$(s5910_form "$S5910_K" 0 || true)|$(s5910_form "$S5910_K2" "$S5910_F" || true)" "1|0|0|0"
sq "DELETE FROM ka_kolekce_polozky WHERE idk IN ($S5910_K, $S5910_K2); DELETE FROM ka_kolekce WHERE idk IN ($S5910_K, $S5910_K2);
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user = (SELECT idu FROM ka_uzivatele WHERE user = 's5910'); DELETE FROM ka_uzivatele WHERE user = 's5910'" > /dev/null

# daily-05: the menu form is guarded (the browser step 0470 follows the links)
check "4.0.1 daily-05: the menu editor warns before unsaved changes are lost" 200 "/admin.php?module=menu" 'data-menu data-unsaved'

# daily-01: the notice of the builder on a phone leads to the settings and the page, never to "Edit here" (which leads back to the builder)
sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('s5910-phone', 'Phone S5910', '', 0, 1, '{\"v\":1,\"deti\":[]}'), ('s5910-hidden', 'Hidden S5910', '', 0, 0, '{\"v\":1,\"deti\":[]}')" > /dev/null
S5910_P=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's5910-phone'"); S5910_H=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's5910-hidden'")
s5910_notice() { curl -s -b "$JAR" "$B/admin.php?module=$1" | sed -n '/class="st-uzky"/,/<\/div>/p'; }
S5910_N=$(s5910_notice "pages&action=builder&id=$S5910_P"); S5910_NH=$(s5910_notice "pages&action=builder&id=$S5910_H"); S5910_NP=$(s5910_notice "parts&action=builder&type=hlavicka")
expect "4.0.1 daily-01: the notice links to the page's settings and the page on the site (a hidden page: its draft); a site part has no settings link" \
  "$(printf '%s' "$S5910_N" | grep -c 'Upravit zde')|$(printf '%s' "$S5910_N" | grep -c "action=edit&amp;id=$S5910_P\"")|$(printf '%s' "$S5910_N" | grep -c '/s5910-phone"')|$(printf '%s' "$S5910_NH" | grep -c '/s5910-hidden?build=koncept"')|$(printf '%s' "$S5910_NP" | grep -c 'st-uzky')|$(printf '%s' "$S5910_NP" | grep -c 'action=edit')" "0|1|1|1|1|0"
sq "DELETE FROM ka_stranky WHERE ids IN ($S5910_P, $S5910_H)" > /dev/null
