echo "== 4.3.2: Number the items in this order – more than a page of items with repeated numbers gets 10, 20, 30… and the order on the site stays"
S7371_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7371_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'de')" > /dev/null
S7371_K=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7371', 's7371', '[]', 1); SELECT LAST_INSERT_ID()")
# 130 Czech items with the number 100 (every tenth hidden, names that Czech and German sort differently), one arranged before them; 3 arranged German ones; one in the trash
S7371_ROWS=$(php -r '$names = ["Chata", "Hrad", "Cedule", "Ježek", "Čáp", "Zámek", "Äpfel", "Ahoj", "Šnek", "Igel"]; $r = ["(K, \"Zzz first\", \"first\", \"{}\", \"2026-01-01\", 5, 1, \"\", \"2026-01-02 03:04:05\", NULL)"];
  for ($i = 0; $i < 130; $i++) { $r[] = sprintf("(K, \"%s %d\", \"i-%d\", \"{}\", \"2026-01-01\", 100, %d, \"\", \"2026-01-02 03:04:05\", NULL)", $names[$i * 7 % 10], $i * 37 % 4, $i, $i % 10 ? 1 : 0); }
  foreach ([1, 2, 3] as $i) { $r[] = "(K, \"Deutsch $i\", \"de-$i\", \"{}\", \"2026-01-01\", $i, 1, \"de\", \"2026-01-02 03:04:05\", NULL)"; }
  $r[] = "(K, \"Trash\", \"trash\", \"{}\", \"2026-01-01\", 100, 0, \"\", \"2026-01-02 03:04:05\", \"2026-01-02 03:04:05\")"; echo str_replace(["(K", "\""], ["(" . $argv[1], "\x27"], implode(",", $r));' -- "$S7371_K")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, poradi, zobrazit, jazyk, zmeneno, smazano) VALUES $S7371_ROWS" > /dev/null
s7371_page() { curl -s -b "${S7371_JAR:-$JAR}" -c "${S7371_JAR:-$JAR}" -o "$WORK/response" "$B/admin.php?module=collections&action=items&id=$S7371_K$1"; grep -c 'form="ocislovat"' "$WORK/response" || true; }
s7371_post() { curl -s -b "${S7371_JAR:-$JAR}" -c "${S7371_JAR:-$JAR}" -o /dev/null -w '%{redirect_url}' "${@:2}" "$B/admin.php?module=collections&action=number_items&id=$S7371_K$1"; }
# the order visitors see – the class the Collection list and the item pages read with, in each language of the site – and the order of the administration with the hidden items
s7371_site() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot();     foreach (["cs", "de"] as $l) { Kaleta\Core\Collation::setLanguage($l); echo implode(",", array_column(Kaleta\Builder\Collections::items($app->db(), (int) $argv[1], $l === "de" ? "de" : "", 500)[0], "idp")), "|"; }' -- "$S7371_K"); }
s7371_admin() { local p; for p in 1 2; do curl -s -b "$JAR" "$B/admin.php?module=collections&action=items&id=$S7371_K&page=$p" | grep -o 'name="poradi\[[0-9]*\]"' | tr '\n' ' '; done; }
s7371_numbers() { sq "SET SESSION group_concat_max_len = 1000000; SELECT GROUP_CONCAT(CONCAT(idp, '=', poradi) ORDER BY idp) FROM ka_kolekce_polozky WHERE idk = $S7371_K"; }
S7371_SITE=$(s7371_site); S7371_ADMIN=$(s7371_admin); S7371_BEFORE=$(s7371_numbers)
expect "4.3.2: the list of visitors was read (118 visible Czech items, 3 German)" "$(printf '%s' "$S7371_SITE" | tr -cd ',|' | tr -d '\n' | sed 's/,//g')$(printf '%s' "$S7371_SITE" | cut -d'|' -f1 | tr ',' '\n' | wc -l | tr -d ' ')$(printf '%s' "$S7371_SITE" | cut -d'|' -f2)" "||118$(sq "SELECT GROUP_CONCAT(idp ORDER BY poradi) FROM ka_kolekce_polozky WHERE idk = $S7371_K AND jazyk = 'de'")"
expect "4.3.2: the button – on both pages and in the language with repeated numbers; not in an arranged language, under another filter or in the trash" \
  "$(s7371_page '') $(s7371_page '&page=2') $(s7371_page '&language=cs') $(s7371_page '&language=de') $(s7371_page '&search=a') $(s7371_page '&status=kos')" "1 1 1 0 0 0"
# never by a GET, without the form token, or by a role that does not publish
S7371_CSRF=$(csrf); s7371_post '' > /dev/null; s7371_post '' -X POST -d "idk=$S7371_K" > /dev/null
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat) VALUES ('s7371', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")', 'Writer S7371', 's7371@example.com', 'en', 0, '$(site_time)', '$(site_time)', 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'collections' FROM ka_uzivatele WHERE user = 's7371'; DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
S7371_JAR="$WORK/jar-s7371"; rm -f "$S7371_JAR"; curl -s -c "$S7371_JAR" -o "$WORK/response" "$B/admin.php"; curl -s -b "$S7371_JAR" -c "$S7371_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s7371 --data-urlencode "password=$PASSWORD"
S7371_WRITER=$(s7371_page ''); s7371_post '' -X POST -d "_csrf=$(csrf)" -d "idk=$S7371_K" > /dev/null
S7371_WRITER="$S7371_WRITER|$(s7371_page '' > /dev/null; grep -c 'hlaska-chyba.*Only an editor' "$WORK/response")"; S7371_JAR=
expect "4.3.2: a role that does not publish has no button and is refused; a GET and a POST without the token do nothing" "$S7371_WRITER|$([ "$(s7371_numbers)" = "$S7371_BEFORE" ] && echo same)" "0|1|same"

mkdir -p "$WORK/web/storage/cache/stranky"; echo stale > "$WORK/web/storage/cache/stranky/s7371.html"
S7371_BACK=$(s7371_post '&language=cs&page=2' -X POST -d "_csrf=$S7371_CSRF" -d "idk=$S7371_K")
expect "4.3.2: numbered 10, 20, 30… back on the same page of the list" "${S7371_BACK#*admin.php?}|$(sq "SELECT CONCAT_WS('|', COUNT(*), COUNT(DISTINCT poradi), MIN(poradi), MAX(poradi), SUM(poradi MOD 10)) FROM ka_kolekce_polozky WHERE idk = $S7371_K AND jazyk = '' AND smazano IS NULL")" \
  "module=collections&action=items&id=$S7371_K&language=cs&page=2|131|131|10|1310|0"
expect "4.3.2: visitors see the very same order in both languages, the administration too with the hidden items" "$([ "$(s7371_site)" = "$S7371_SITE" ] && echo same)|$([ "$(s7371_admin)" = "$S7371_ADMIN" ] && echo same)" "same|same"
expect "4.3.2: the other language, the trash, the time of the last edit and the versions stay; one row in the change log; the page cache is cleared" \
  "$(sq "SELECT GROUP_CONCAT(poradi ORDER BY idp) FROM ka_kolekce_polozky WHERE idk = $S7371_K AND (jazyk = 'de' OR smazano IS NOT NULL)")|$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = $S7371_K AND zmeneno <> '2026-01-02 03:04:05'")|$(sq "SELECT COUNT(*) FROM ka_stavba_revize WHERE cast IN (SELECT CONCAT('polozka:', idp) FROM ka_kolekce_polozky WHERE idk = $S7371_K)")|$(sq "SELECT GROUP_CONCAT(CONCAT(akce, ':', popis)) FROM ka_protokol WHERE modul = 'collections' AND popis LIKE 's7371%'")|$([ -f "$WORK/web/storage/cache/stranky/s7371.html" ] && echo cached || echo cleared)" \
  "1,2,3,100|0|0|number_items:s7371: 130|cleared"
s7371_post '' -X POST -d "_csrf=$S7371_CSRF" -d "idk=$S7371_K" > /dev/null
expect "4.3.2: nothing left to number – no button, no second row in the log" "$(s7371_page '')|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE akce = 'number_items'")" "0|1"

# a new item without an order number goes to the end – by Claude one at a time, in a batch (the import writes the same way) and one with its own number as told
mcp save_collection_item '{"collection":"s7371","name":"Aaa one"}' > /dev/null
mcp save_collection_items '{"collection":"s7371","items":[{"name":"Aaa two"},{"name":"Aaa three"},{"name":"Aaa own","order":7},{"name":"Aaa vier","language":"de"},{"name":"Aaa funf","language":"de"}]}' > /dev/null
expect "4.3.2: new items without a number follow the last one of their language" "$(sq "SELECT GROUP_CONCAT(CONCAT(nazev, '=', poradi) ORDER BY idp) FROM ka_kolekce_polozky WHERE idk = $S7371_K AND nazev LIKE 'Aaa %'")" "Aaa one=1320,Aaa two=1330,Aaa three=1340,Aaa own=7,Aaa vier=13,Aaa funf=23"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7371_K AND nazev LIKE 'Aaa %'; UPDATE ka_kolekce_polozky SET poradi = 100 WHERE idk = $S7371_K AND jazyk = '' AND smazano IS NULL" > /dev/null
mcp save_collection_item '{"collection":"s7371","name":"Aaa by name"}' > /dev/null
expect "4.3.2: a list sorted by name takes the new item in by its name" "$(sq "SELECT poradi FROM ka_kolekce_polozky WHERE idk = $S7371_K AND nazev = 'Aaa by name'")" 100
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7371_K AND nazev = 'Aaa by name'" > /dev/null

# each language by its own alphabet: German sorts Chata before Hrad, Czech after it
sq "UPDATE ka_kolekce_polozky SET poradi = 100, jazyk = IF(idp DIV 10 MOD 2, 'de', '') WHERE idk = $S7371_K AND smazano IS NULL AND seo_link LIKE 'i-%'" > /dev/null
S7371_SITE=$(s7371_site); s7371_post '' -X POST -d "_csrf=$S7371_CSRF" -d "idk=$S7371_K" > /dev/null
expect "4.3.2: both languages at once, each in the order of its visitors" "$([ "$(s7371_site)" = "$S7371_SITE" ] && echo same)|$(sq "SELECT GROUP_CONCAT(x ORDER BY x) FROM (SELECT CONCAT(jazyk, COUNT(*) - COUNT(DISTINCT poradi)) x FROM ka_kolekce_polozky WHERE idk = $S7371_K AND smazano IS NULL GROUP BY jazyk) t")" "same|0,de0"

# over the limit of the field nothing changes
sq "UPDATE ka_kolekce_polozky SET poradi = 100 WHERE idk = $S7371_K AND smazano IS NULL; INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, poradi, jazyk) SELECT $S7371_K, 'Many', CONCAT('m-', a.idp, '-', b.idp), '{}', '2026-01-01', 100, 'de' FROM ka_kolekce_polozky a JOIN ka_kolekce_polozky b ON b.idk = a.idk WHERE a.idk = $S7371_K LIMIT 1000" > /dev/null
S7371_BEFORE=$(s7371_numbers); s7371_post '' -X POST -d "_csrf=$S7371_CSRF" -d "idk=$S7371_K" > /dev/null; s7371_page '' > /dev/null
expect "4.3.2: more than 999 items of a language are refused with the reason and nothing is numbered, not even the other language" "$([ "$(s7371_numbers)" = "$S7371_BEFORE" ] && echo same)|$(grep -c 'hlaska-chyba.*999' "$WORK/response")" "same|1"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7371_K; DELETE FROM ka_kolekce WHERE idk = $S7371_K; DELETE FROM ka_uzivatele_prava WHERE fk_id_user = (SELECT idu FROM ka_uzivatele WHERE user = 's7371'); DELETE FROM ka_uzivatele WHERE user = 's7371'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7371_LANGS')" > /dev/null
features --exact "$S7371_FEATURES"
