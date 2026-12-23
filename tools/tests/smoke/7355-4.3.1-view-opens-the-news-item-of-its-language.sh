echo "== 4.3.1: View and Preview of a news item lead to its own language version when both share the address"
S7355_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7355_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky +novinky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'de')" > /dev/null; rm -f "$WORK"/web/storage/cache/stranky/*.html
S7355_IDS=""
for l in "" de; do
  c=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis, jazyk) VALUES ('S7355', 's7355', '', '$l'); SELECT LAST_INSERT_ID()")
  for v in 1 0; do S7355_IDS="$S7355_IDS $(sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, autor, datum, visible, jazyk) VALUES ('s7355-$v', 'S7355 $v ${l:-default}', '', '<p>x</p>', $c, 1, NOW() - INTERVAL 1 HOUR, $v, '$l'); SELECT LAST_INSERT_ID()")"; done
done
# s7355_open <page of the administration> <number of the link>: the title of the page its link to the site opens
s7355_open() { local href; curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?$1"
  href=$(grep -o 'href="[^"]*/s7355-[01]\(?preview=1\)\{0,1\}" target="_blank"' "$WORK/response" | sed -n "$2p" | sed 's/^href="//;s/".*//'); case "$href" in http*) ;; *) href="$B$href";; esac
  curl -s -L -b "$JAR" "$href" | grep -o '<h1[^>]*>.*</h1>' | sed 's/<[^>]*>//g'; }
S7355_OUT=""; for n in 1 2 3 4; do S7355_OUT="$S7355_OUT$(s7355_open "module=news&search=S7355" $n),"; done
expect "4.3.1: each row of the list opens its own news item, published and draft" "$(echo "$S7355_OUT" | tr ',' '\n' | sort | tr '\n' ',')" ",S7355 0 de,S7355 0 default,S7355 1 de,S7355 1 default,"
S7355_OUT=""; for id in $S7355_IDS; do S7355_OUT="$S7355_OUT$(s7355_open "module=news&action=edit&id=$id" 1),"; done
expect "4.3.1: Preview in the form too" "$S7355_OUT" "S7355 1 default,S7355 0 default,S7355 1 de,S7355 0 de,"
features -jazyky; curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news&search=S7355+default"
expect "4.3.1: a site in one language has the links as before" "$(grep -o 'href="[^"]*/s7355-[01]\(?preview=1\)\{0,1\}" target="_blank"' "$WORK/response" | sed 's/^href="//;s/".*//' | sort | tr '\n' ' ')" "/novinky/s7355-0?preview=1 /novinky/s7355-1 "
sq "DELETE FROM ka_novinky WHERE seo_link LIKE 's7355-%'; DELETE FROM ka_kategorie WHERE seo_link = 's7355'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7355_LANGS')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html; features --exact "$S7355_FEATURES"
