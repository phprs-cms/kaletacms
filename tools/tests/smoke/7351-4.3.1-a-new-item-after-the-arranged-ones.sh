echo "== 4.3.1: a new collection item is offered the place after items put in order by hand; a list sorted by name stays as it was"
S7351_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7351_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'en')" > /dev/null
S7351_K=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('S7351', 's7351', '[]'); SELECT LAST_INSERT_ID()")
# s7351_items <language> <number>…: the items of that language are exactly these
s7351_items() { sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7351_K AND jazyk = '$1'" > /dev/null; local n=0 o; for o in "${@:2}"; do n=$((n + 1)); sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, poradi, jazyk) VALUES ($S7351_K, 'Item $n', 'item-$n', '{}', NOW(), $o, '$1')" > /dev/null; done; }
s7351_offer() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=item&id=$S7351_K$1"; grep -o 'name="poradi" value="[^"]*"' "$WORK/response" | grep -o '[-0-9]*"$' | tr -d '"'; }
S7351_OUT=$(s7351_offer "")
s7351_items "" 100 100 100; S7351_OUT="$S7351_OUT $(s7351_offer "")"
s7351_items "" 1 100 100 100; S7351_OUT="$S7351_OUT $(s7351_offer "")"
expect "4.3.1: no items, all with one number, or one item put first and the rest by name: 100 as before" "$S7351_OUT" "100 100 100"
s7351_items "" 10 20 30 40 50 60 70 80 90 100 110 120
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, poradi, smazano) VALUES ($S7351_K, 'In the trash', 'trash', '{}', NOW(), 500, NOW())" > /dev/null
expect "4.3.1: after arranged items the next ten; the trash and the other language do not count" "$(s7351_offer "") $(s7351_offer "&language=en")" "130 100"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=item&id=$S7351_K"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=collections&action=save_item" -d "_csrf=$(csrf)" -d "idk=$S7351_K" -d idp=0 -d "nazev=Newest" -d zobrazit=1 -d "poradi=$(s7351_offer "")"
expect "4.3.1: the saved new item is the last one" "$(sq "SELECT nazev FROM ka_kolekce_polozky WHERE idk = $S7351_K AND smazano IS NULL ORDER BY jazyk, poradi DESC, nazev DESC LIMIT 1")" "Newest"
s7351_items "" 10 20 30; s7351_items en 10 20 30 40 50
s7351_save() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=item&id=$S7351_K"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=collections&action=save_item" -d "_csrf=$(csrf)" -d "idk=$S7351_K" -d idp=0 -d "nazev=$1" -d jazyk=en -d "poradi=$2" --data-urlencode "order_offered=$(grep -o 'name="order_offered" value="[^"]*"' "$WORK/response" | cut -d'"' -f4)"; sq "SELECT poradi FROM ka_kolekce_polozky WHERE idk = $S7351_K AND nazev = '$1'"; }
expect "4.3.1: another language chosen in the form takes its own last place; a number typed by hand stays" "$(s7351_save Offered 40) $(s7351_save Typed 25)" "60 25"
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=items&id=$S7351_K&language=en"
expect "4.3.1: Add item under a language filter opens the form in that language" "$(grep -c "action=item&amp;id=$S7351_K&amp;language=en\"" "$WORK/response")" "1"
s7351_items en 10 9998; s7351_items "" 7 9
S7351_ID=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $S7351_K AND jazyk = '' AND poradi = 7 AND smazano IS NULL")
expect "4.3.1: never over the limit of the field; an existing item and a translation keep their own number" "$(s7351_offer "&language=en") $(s7351_offer "&item=$S7351_ID") $(s7351_offer "&language=en&original=$S7351_ID")" "9999 7 7"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7351_K; DELETE FROM ka_kolekce WHERE idk = $S7351_K; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7351_LANGS')" > /dev/null
features --exact "$S7351_FEATURES"
