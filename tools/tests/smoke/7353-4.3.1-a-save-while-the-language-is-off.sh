echo "== 4.3.1: a page, a news category and a collection item of a language version that is switched off keep their language when saved"
S7353_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7353_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
s7353_on() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$1')" > /dev/null; rm -f "$WORK"/web/storage/cache/stranky/*.html; }
features +jazyky +novinky; s7353_on de
S7353_P0=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('s7353-cs', 'S7353 cs', '<p>x</p>', 1, 0); SELECT LAST_INSERT_ID()")
S7353_P=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, jazyk, preklad_z) VALUES ('s7353-de', 'S7353 de', '<p>x</p>', 1, 0, 'de', $S7353_P0); SELECT LAST_INSERT_ID()")
S7353_C0=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7353 cs', 's7353-c', ''); SELECT LAST_INSERT_ID()")
S7353_C=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis, jazyk, preklad_z) VALUES ('S7353 de', 's7353-c', '', 'de', $S7353_C0); SELECT LAST_INSERT_ID()")
S7353_N=$(sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, autor, datum, visible, jazyk) VALUES ('s7353-n', 'S7353 news', '', '', $S7353_C, 1, NOW(), 1, 'de'); SELECT LAST_INSERT_ID()")
S7353_K=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7353', 's7353-k', '[]', 1); SELECT LAST_INSERT_ID()")
S7353_I=$(sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, jazyk) VALUES ($S7353_K, 'S7353 item', 's7353-i', '{}', NOW(), 1, 'de'); SELECT LAST_INSERT_ID()")
# s7353_save <title> [more fields]: the three forms saved – without the language fields, as a form without them sends it
s7353_save() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=edit&id=$S7353_P"; local token; token=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=save" -d "_csrf=$token" -d "ids=$S7353_P" -d "titulek=$1" -d seo_link=s7353-de --data-urlencode 'text=<p>x</p>' -d zobrazit=1 -d poradi=100 "${@:2}"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=categories&action=save" -d "_csrf=$token" -d "idt=$S7353_C" -d "nazev=$1" -d seo_link=s7353-c -d popis= -d hodnost=100 "${@:2}"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=collections&action=save_item" -d "_csrf=$token" -d "idk=$S7353_K" -d "idp=$S7353_I" -d "nazev=$1" -d seo_link=s7353-i -d zobrazit=1 -d poradi=100 "${@:2}"; }
s7353_state() { sq "SELECT CONCAT_WS('|', (SELECT CONCAT_WS(',', titulek, jazyk, seo_link, IF(preklad_z = $S7353_P0, 'linked', 'none')) FROM ka_stranky WHERE ids = $S7353_P),
  (SELECT CONCAT_WS(',', nazev, jazyk, seo_link, IF(preklad_z = $S7353_C0, 'linked', 'none')) FROM ka_kategorie WHERE idt = $S7353_C), (SELECT jazyk FROM ka_novinky WHERE idc = $S7353_N),
  (SELECT CONCAT_WS(',', nazev, jazyk, seo_link) FROM ka_kolekce_polozky WHERE idp = $S7353_I))"; }
s7353_code() { curl -s -o /dev/null -w '%{http_code}' "$B$1"; }
s7353_on ""; s7353_save "Off"
expect "4.3.1: the only additional language off – the language, the link to the original and the news of the category stay" "$(s7353_state)" "Off,de,s7353-de,linked|Off,de,s7353-c,linked|de|Off,de,s7353-i"
features -jazyky; s7353_on de; s7353_save "Feature off"; features +jazyky
expect "4.3.1: … and with the feature Language versions off" "$(s7353_state)" "Feature off,de,s7353-de,linked|Feature off,de,s7353-c,linked|de|Feature off,de,s7353-i"
s7353_on en; s7353_save "Other on" -d jazyk=
expect "4.3.1: another language on – the select cannot show German and sends the default one, German stays (the link as the form sends it)" \
  "$(s7353_state)" "Other on,de,s7353-de,linked|Other on,de,s7353-c,linked|de|Other on,de,s7353-i"
s7353_on de
expect "4.3.1: German on again – the addresses answer" "$(s7353_code /de/s7353-de) $(s7353_code /de/news/s7353-n) $(s7353_code /de/s7353-k/s7353-i)" "200 200 200"
s7353_save "Moved" -d jazyk= -d preklad_z=0
expect "4.3.1: a language chosen in the form still moves all of them, the category with its news" "$(s7353_state)" "Moved,,s7353-de,none|Moved,,s7353-c-2,none||Moved,,s7353-i"
s7353_save "Back" -d jazyk=de -d preklad_z=0
expect "4.3.1: … and back; not a translation means no link" "$(s7353_state)" "Back,de,s7353-de,none|Back,de,s7353-c,none|de|Back,de,s7353-i"
s7353_on "de,en"; s7353_on en; s7353_save "English" -d jazyk=en -d preklad_z=0
expect "4.3.1: a language chosen for a record of a switched-off one counts" "$(s7353_state)" "English,en,s7353-de,none|English,en,s7353-c,none|en|English,en,s7353-i"
sq "DELETE FROM ka_stranky WHERE ids IN ($S7353_P0, $S7353_P); DELETE FROM ka_novinky WHERE idc = $S7353_N; DELETE FROM ka_kategorie WHERE idt IN ($S7353_C0, $S7353_C); DELETE FROM ka_kolekce_polozky WHERE idk = $S7353_K; DELETE FROM ka_kolekce WHERE idk = $S7353_K;
  DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s7353%' OR na_adresu LIKE '%s7353%'" > /dev/null
s7353_on "$S7353_LANGS"; features --exact "$S7353_FEATURES"
