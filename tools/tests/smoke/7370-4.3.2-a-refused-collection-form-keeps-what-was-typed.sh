echo "== 4.3.2: a refused save of a collection item or of a collection brings the form back with everything that was typed; nothing is stored"
S7370_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7370_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'en')" > /dev/null
S7370_FIELDS='[{"klic":"lead","popisek":"Lead","typ":"text"},{"klic":"lines","popisek":"Lines","typ":"radky"},{"klic":"body","popisek":"Body","typ":"html"},{"klic":"photo","popisek":"Photo","typ":"obrazek"},{"klic":"doc","popisek":"Doc","typ":"soubor"},{"klic":"link","popisek":"Link","typ":"odkaz"},{"klic":"price","popisek":"Price","typ":"cislo"},{"klic":"day","popisek":"Day","typ":"datum"},{"klic":"at","popisek":"At","typ":"termin"},{"klic":"place","popisek":"Place","typ":"poloha"},{"klic":"kind","popisek":"Kind","typ":"volba","moznosti":["one","two"]},{"klic":"params","popisek":"Params","typ":"parametry"},{"klic":"other","popisek":"Other","typ":"polozka","kolekce":"s7370b"}]'
S7370_K=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7370', 's7370', '$S7370_FIELDS', 1); SELECT LAST_INSERT_ID()")
S7370_K2=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7370b', 's7370b', '[]', 0); SELECT LAST_INSERT_ID()")
S7370_K3=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7370c', 's7370c', '[]', 0); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, poradi, zobrazit) VALUES ($S7370_K2, 'Linked', 'linked', '{}', NOW(), 10, 1), ($S7370_K, 'Stored', 'stored', '{\"lead\":\"stored lead\"}', NOW(), 10, 1), ($S7370_K, 'Draft', 'draft', '{\"lead\":\"stored draft\"}', NOW(), 20, 0), ($S7370_K3, 'Secret foreign', 'foreign', '{}', NOW(), 30, 0)" > /dev/null
S7370_ID=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $S7370_K AND seo_link = 'stored'"); S7370_DRAFT=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $S7370_K AND seo_link = 'draft'"); S7370_FOREIGN=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE seo_link = 'foreign' AND idk = $S7370_K3")
S7370_C=$(sq "INSERT INTO ka_collection_categories (idk, updated_at) VALUES ($S7370_K, NOW()); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_collection_category_texts (category_id, language, idk, name, slug, description) VALUES ($S7370_C, '', $S7370_K, 'Cat', 'cat', ''), ($S7370_C, 'en', $S7370_K, 'Cat', 'cat', '')" > /dev/null
S7370_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'"); S7370_DAY=$(site_time "+40 day" "Y-m-d"); S7370_REVIEW=$(site_time "+30 day" "Y-m-d")
S7370_LOG=$(sq "SELECT COUNT(*) FROM ka_protokol")
s7370_state() { sq "SET SESSION group_concat_max_len = 1000000; SELECT SHA2(CONCAT((SELECT GROUP_CONCAT(CONCAT_WS('|', idp, nazev, seo_link, data, poradi, jazyk, zobrazit, COALESCE(owner_id, ''), COALESCE(canonical_url, '')) ORDER BY idp) FROM ka_kolekce_polozky WHERE idk IN ($S7370_K, $S7370_K2, $S7370_K3)), (SELECT GROUP_CONCAT(CONCAT_WS('|', idk, nazev, seo_link, pole, detail, COALESCE(schema_org, ''), hidden_redirect) ORDER BY idk) FROM ka_kolekce), (SELECT COUNT(*) FROM ka_protokol), (SELECT COUNT(*) FROM ka_stavba_revize)), 256)"; }
s7370_token() { curl -s -b "${S7370_JAR:-$JAR}" -c "${S7370_JAR:-$JAR}" -o "$WORK/response" "$B/admin.php?module=collections&action=items&id=$S7370_K"; csrf; }
# s7370_save <idp> <name> [more curl options]: a full item form; the status and the address of a redirect
s7370_save() { curl -s -b "${S7370_JAR:-$JAR}" -c "${S7370_JAR:-$JAR}" -o "$WORK/response" -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?module=collections&action=save_item" -d "_csrf=$S7370_CSRF" -d "idk=$S7370_K" -d "idp=$1" --data-urlencode "nazev=$2" \
  --data-urlencode 'data[lead]=Typed "lead" <b>&' --data-urlencode $'data[lines]=First line\nSecond line' --data-urlencode 'data[body]=<p>Typed <strong>body</strong></p><script>alert(7370)</script><img src="/media/x.jpg" onerror="alert(1)" alt="">' --data-urlencode 'data[photo]=media/photo.jpg' --data-urlencode 'data[doc]=not a file' \
  --data-urlencode 'data[link]=/page' --data-urlencode 'data[price]=12,5' -d "data[day]=$S7370_DAY" -d "data[at]=${S7370_DAY}T10:30" --data-urlencode 'data[place]=nowhere' -d 'data[kind]=two' --data-urlencode $'data[params]=Height: 75 cm\nWidth: 20 cm' -d 'data[other]=linked' \
  -d kategorie_formular=1 -d "kategorie[]=$S7370_C" --data-urlencode 'seo_titulek=Typed "SEO"' -d 'popis=Typed description' -d 'obrazek=media/share.jpg' -d noindex=1 -d poradi=77 -d 'order_offered=30|' -d "zverejnit_od=${S7370_DAY}T08:15" -d "valid_until=$S7370_DAY" -d "review_by=$S7370_REVIEW" -d jazyk=en "${@:3}"; }
# s7370_value <name>…: the values of the form that came back, as a browser would send them (one per line, unchecked boxes left out)
s7370_value() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $f = $x->query("//form[contains(@class, \"formular\") and .//input[@name=\"nazev\"]]")->item(0); $out = [];
    foreach (array_slice($argv, 2) as $name) { $v = [];
      foreach ($f === null ? [] : $x->query(".//*[@name=\"" . $name . "\"]", $f) as $e) { $t = $e->getAttribute("type");
        if (in_array($t, ["checkbox", "radio"], true) && !$e->hasAttribute("checked")) { continue; }
        $v[] = $e->nodeName === "select" ? (string) $x->evaluate("string((.//option[@selected]/@value)[last()])", $e) : ($e->nodeName === "textarea" ? $e->textContent : $e->getAttribute("value")); }
      $out[] = $v === [] ? "-" : str_replace(["\r", "\n"], ["", "~"], implode(",", $v)); }
    echo implode(";", $out);' -- "$WORK/response" "$@"; }
S7370_CSRF=$(s7370_token); S7370_BEFORE=$(s7370_state)
S7370_ALL=(nazev 'data[lead]' 'data[lines]' 'data[photo]' 'data[doc]' 'data[link]' 'data[price]' 'data[day]' 'data[at]' 'data_time[at]' 'data[place]' 'data[kind]' 'data[params]' 'data[other]' 'kategorie[]' seo_titulek popis obrazek noindex poradi order_offered zverejnit_od zverejnit_od_time valid_until review_by jazyk owner_id zobrazit canonical_url seo_link idp)
S7370_TYPED="Typed \"lead\" <b>&;First line~Second line;media/photo.jpg;not a file;/page;12,5;$S7370_DAY;$S7370_DAY;10:30;nowhere;two;Height: 75 cm~Width: 20 cm;linked;$S7370_C;Typed \"SEO\";Typed description;media/share.jpg;1;77;30|;$S7370_DAY;08:15;$S7370_DAY;$S7370_REVIEW;en;$S7370_ADMIN"
S7370_OUT=$(s7370_save 0 '   ' -d "owner_id=$S7370_ADMIN" --data-urlencode 'canonical_url=/original')
expect "4.3.2: a new item without a name – the form itself (200), every value as typed, the box of the display unticked" "$S7370_OUT|$(s7370_value "${S7370_ALL[@]}")" "200||;$S7370_TYPED;-;/original;;0"
expect "4.3.2: … with the message in the field and above the form, marked as not saved" "$(grep -c 'class="chyba-pole" role="alert">Položka musí mít název' "$WORK/response")|$(grep -c 'class="hlaska hlaska-chyba"' "$WORK/response")|$(grep -c '<form class="formular"[^>]* data-unsaved-changed' "$WORK/response")" "1|1|1"
expect "4.3.2: … rich text goes through the same allow-list as a stored one; nothing typed is raw HTML" "$(s7370_value 'data[body]' | grep -c '<p>Typed <strong>body</strong></p>')|$(s7370_value 'data[body]' | grep -c 'script\|onerror' || true)|$(grep -c 'Typed "lead" <b>' "$WORK/response" || true)" "1|0|0"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=item&id=$S7370_K"
expect "4.3.2: nothing of it stays for the next form, no message either" "$(grep -c 'Typed\|class="hlaska hlaska-chyba"' "$WORK/response" || true)" "0"
s7370_save "$S7370_ID" 'Typed name' -d seo_link=cat -d "owner_id=$S7370_ADMIN" -d zobrazit=1 > "$WORK/status"
expect "4.3.2: an address of a category – the stored item with the typed values, its details open, the link to the site as stored" "$(cat "$WORK/status")|$(s7370_value "${S7370_ALL[@]}")|$(grep -c 'chyba-pole.*cat' "$WORK/response")|$(grep -c 'details class="pokrocile" open' "$WORK/response")|$(grep -c 'href="[^"]*/s7370/stored"[^>]*data-item-on-site' "$WORK/response")" \
  "200||Typed name;${S7370_TYPED/30|;/-;};1;;cat;$S7370_ID|1|2|1" # an item that exists offers no number
s7370_save 0 'Typed name' --data-urlencode 'canonical_url=javascript:alert(1)' -d "owner_id=$S7370_ADMIN" -d zobrazit=1 > "$WORK/status"
expect "4.3.2: a wrong canonical address stays in its field with the message" "$(cat "$WORK/status")|$(s7370_value "${S7370_ALL[@]}")|$(grep -c 'name="canonical_url".*chyba-pole' "$WORK/response")" "200||Typed name;$S7370_TYPED;1;javascript:alert(1);;0|1"
# an unknown or foreign item: never its texts, its name of a person or its history
s7370_save "$S7370_FOREIGN" '' -d owner_id=99999 > /dev/null
expect "4.3.2: the number of an item of another collection opens nothing of it; an unknown person is not offered" "$(grep -c 'Secret foreign' "$WORK/response" || true)|$(s7370_value idp owner_id)|$(grep -c 'value="99999"' "$WORK/response" || true)" "0|0;|0"
expect "4.3.2: nothing was stored, no version, no row in the change log" "$(s7370_state)" "$S7370_BEFORE"

# a notice that cannot be hidden
S7370_N=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail, preset) VALUES ('S7370 board', 's7370-board', '[{\"klic\":\"posted\",\"popisek\":\"Posted\",\"typ\":\"datum\"},{\"klic\":\"reference\",\"popisek\":\"Reference\",\"typ\":\"text\"}]', 1, 'notices'); SELECT LAST_INSERT_ID()")
S7370_OUT=$(curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=collections&action=save_item" -d "_csrf=$S7370_CSRF" -d "idk=$S7370_N" -d idp=0 -d 'nazev=Typed notice' -d "data[posted]=$(site_time "-2 day" "Y-m-d")" -d 'data[reference]=Typed reference')
expect "4.3.2: a notice that cannot be hidden comes back with its values" "$S7370_OUT|$(s7370_value nazev 'data[posted]' 'data[reference]')|$(grep -c 'chyba-pole' "$WORK/response")|$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = $S7370_N")" "200|Typed notice;$(site_time "-2 day" "Y-m-d");Typed reference|1|0"
sq "DELETE FROM ka_kolekce WHERE idk = $S7370_N" > /dev/null

# a role that does not publish
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat) VALUES ('s7370', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")', 'Writer S7370', 's7370@example.com', 'en', 0, '$(site_time)', '$(site_time)', 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'collections' FROM ka_uzivatele WHERE user = 's7370'; DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
S7370_JAR="$WORK/jar-s7370"; rm -f "$S7370_JAR"; curl -s -c "$S7370_JAR" -o "$WORK/response" "$B/admin.php"; curl -s -b "$S7370_JAR" -c "$S7370_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s7370 --data-urlencode "password=$PASSWORD"
S7370_CSRF_ADMIN=$S7370_CSRF; S7370_CSRF=$(s7370_token); S7370_BEFORE=$(s7370_state)
s7370_save "$S7370_ID" 'Writer typed' -d zobrazit=1 > "$WORK/status"
expect "4.3.2: without the permission to publish the item on the site is not changed; the texts come back only to be read – no Save" \
  "$(cat "$WORK/status")|$(s7370_value nazev 'data[lead]')|$(grep -c 'class="hlaska hlaska-chyba".*Only an editor' "$WORK/response")|$(grep -c 'name="po_ulozeni"\|value="Save item"' "$WORK/response" || true)" '200||Writer typed;Typed "lead" <b>&|1|0'
s7370_save "$S7370_DRAFT" '' -d zobrazit=1 > "$WORK/status"
expect "4.3.2: a hidden item of that role comes back with Save and without the display box" "$(cat "$WORK/status")|$(s7370_value nazev 'data[lead]' zobrazit zverejnit_od)|$(grep -c 'value="Save item"' "$WORK/response")" '200||;Typed "lead" <b>&;-;-|1'
expect "4.3.2: … nothing stored" "$(s7370_state)" "$S7370_BEFORE"
S7370_JAR=; S7370_CSRF=$S7370_CSRF_ADMIN

# saved, but a field had an invalid value: the message says what was dropped
S7370_OUT=$(s7370_save 0 'Saved with a wrong field' -d zobrazit=1); curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "${S7370_OUT#*|}"
expect "4.3.2: a saved item with invalid fields names them with the values that were dropped" "${S7370_OUT%%|*}|$(grep 'hlaska-chyba' "$WORK/response" | grep -o 'Doc ([^)]*), Place ([^)]*)')" "302|Doc (not a file), Place (nowhere)"

# the definition of a collection
s7370_define() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?module=collections&action=save" -d "_csrf=$S7370_CSRF" -d "idk=$1" --data-urlencode "nazev=$2" --data-urlencode "seo_link=$3" --data-urlencode "hidden_redirect=$4" -d detail=1 -d icon=telefon \
  -d 'pole[0][popisek]=Kind now' -d 'pole[0][klic]=kind' -d 'pole[0][typ]=volba' --data-urlencode $'pole[0][moznosti]=one\ntwo\n\nthree' -d 'pole[1][popisek]=' -d 'pole[1][klic]=lead' -d 'pole[1][typ]=text' -d 'pole[2][popisek]=New link' -d 'pole[2][klic]=' -d 'pole[2][typ]=polozka' -d 'pole[2][kolekce]=s7370b' \
  --data-urlencode 'pole[3][popisek]="><b>x' -d 'pole[3][klic]=BAD KEY' -d 'pole[3][typ]=nonsense' -d 'pole[4][popisek]=' -d 'pole[4][klic]=' -d 'pole[4][typ]=text' -d 'schema[typ]=Product' -d 'schema[pole][sku]=kind' -d 'schema[mena]=Kc' "${@:5}"; }
S7370_ALL=(idk nazev seo_link hidden_redirect detail admin_menu icon 'pole[0][popisek]' 'pole[0][klic]' 'pole[0][typ]' 'pole[0][moznosti]' 'pole[1][popisek]' 'pole[1][klic]' 'pole[2][popisek]' 'pole[2][klic]' 'pole[2][typ]' 'pole[2][kolekce]' 'pole[3][popisek]' 'pole[3][klic]' 'pole[3][typ]' 'pole[4][popisek]' 'pole[6][popisek]' 'pole[7][popisek]' 'schema[typ]' 'schema[pole][sku]' 'schema[pole][brand]' 'schema[mena]')
S7370_TYPED='1;-;telefon;Kind now;kind;volba;one~two~~three;;lead;New link;;polozka;s7370b;"><b>x;;text;;;-;Product;kind;;Kc'
S7370_BEFORE=$(s7370_state)
S7370_OUT=$(s7370_define "$S7370_K" ' ' typed-address /team)
expect "4.3.2: a collection without a name – its fields in their order, new ones, types, options and the structured data as typed" "$S7370_OUT|$(s7370_value "${S7370_ALL[@]}")" "200||$S7370_K;;typed-address;/team;$S7370_TYPED"
expect "4.3.2: … the message in the field and above, marked as not saved" "$(grep -c 'chyba-pole' "$WORK/response")|$(grep -c 'class="hlaska hlaska-chyba"' "$WORK/response")|$(grep -c '<form class="formular"[^>]* data-unsaved-changed' "$WORK/response")" "1|1|1"
S7370_OUT=$(s7370_define 0 'Typed collection' s7370b /team)
expect "4.3.2: a new collection with a taken address" "$S7370_OUT|$(s7370_value "${S7370_ALL[@]}")|$(grep -c 'chyba-pole.*s7370b' "$WORK/response")" "200||0;Typed collection;s7370b;/team;$S7370_TYPED|1"
S7370_OUT=$(s7370_define "$S7370_K" 'Typed collection' s7370 'javascript:alert(1)')
expect "4.3.2: a wrong redirect of hidden items" "$S7370_OUT|$(s7370_value "${S7370_ALL[@]}")|$(grep -c 'name="hidden_redirect".*chyba-pole' "$WORK/response")" "200||$S7370_K;Typed collection;s7370;javascript:alert(1);$S7370_TYPED|1"
expect "4.3.2: … nothing stored" "$(s7370_state)" "$S7370_BEFORE"
sq "DELETE FROM ka_collection_item_categories WHERE category_id = $S7370_C; DELETE FROM ka_collection_categories WHERE id = $S7370_C; DELETE FROM ka_kolekce_polozky WHERE idk IN ($S7370_K, $S7370_K2, $S7370_K3); DELETE FROM ka_kolekce WHERE idk IN ($S7370_K, $S7370_K2, $S7370_K3);
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user = (SELECT idu FROM ka_uzivatele WHERE user = 's7370'); DELETE FROM ka_uzivatele WHERE user = 's7370'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7370_LANGS')" > /dev/null
features --exact "$S7370_FEATURES"
