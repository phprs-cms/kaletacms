echo "== web"
check "úvodní stránka" 200 / "Testovací firma"
check "úvodní stránka má navigaci stránek a novinek" 200 / 'href="/o-nas"'
code=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/uvod"); expect "úvodní stránka má jen jednu adresu" "$code" "301 $B/"
check "stránka" 200 /sluzby "Služby"
check "úvodní stránka je ze sekcí builderu" 200 / 'class="stavba"'
check "služby mají otázky a odpovědi i pro vyhledávače" 200 /sluzby '"FAQPage"'
check "výpis novinek" 200 /novinky "Vítejte v Kaletě"
check "novinka" 200 /novinky/vitejte-v-kalete "Vítejte"
# 3.5 (UXP-06, UXP-16): no empty navigation landmark (4.2.0: a new site has links in the footer, one without them is in 7260); the skip link's target takes focus
curl -s -o "$WORK/response" "$B/"; tr -d '\n\t' < "$WORK/response" > "$WORK/flat"
! grep -q '<ul></ul></nav>' "$WORK/flat" && grep -q 'aria-label="Odkazy v patičce"' "$WORK/response" && grep -q '<main id="obsah" class="stavba" tabindex="-1">' "$WORK/response" \
  && echo "  ok     3.5: no empty footer navigation, the main content is the skip link's focus target" || { echo "  CHYBA  3.5: footer navigation or main"; ERRORS=$((ERRORS+1)); }
check "kategorie" 200 /novinky/kategorie/aktuality
check "hledání najde novinku i stránku" 200 "/hledani?q=Kontakt" 'href="/kontakt"'
# 3.52 (B1, B3): one ranked list with one count; the title names the search
check "hledání: jeden seznam s druhem výsledku a titulek Hledání: …" 200 "/hledani?q=Kontakt" '<title>Hledání: Kontakt'
grep -q 'class="vypis-stranky-typ">Stránka<' "$WORK/response" && grep -q '<mark>Kontakt</mark>\|Nalezeno: [1-9]' "$WORK/response" \
  && echo "  ok     3.52: the search result names its kind (Stránka)" || { echo "  CHYBA  3.52: the search result has no kind"; ERRORS=$((ERRORS+1)); }
for u in /rss.xml /feed.json /sitemap.xml /robots.txt /llms.txt /novinky/vitejte-v-kalete.md; do check "$u" 200 "$u"; done
# 4.0.8: a new site (the business starter) writes in the bundled Google Sans from its own server – one preload (the Latin file),
# nine @font-face (the subsets, Latin last) – and the files are served; nothing is loaded from Google
curl -s -o "$WORK/response" "$B/"
expect "4.0.8: the home page of a new site preloads Google Sans once and declares its nine faces" \
  "$(grep -c '<link rel="preload" href="/image/pisma/google-sans-latin.woff2" as="font" type="font/woff2" crossorigin>' "$WORK/response"),$(grep -o '@font-face { font-family: "Google Sans"' "$WORK/response" | wc -l | tr -d ' '),$(grep -c 'google-sans-latin-ext.woff2" as="font"' "$WORK/response"),$(grep -ci 'fonts.googleapis\|fonts.gstatic' "$WORK/response")" "1,9,0,0"
grep -q -- '--ka-pismo-text: "Google Sans"' "$WORK/response" && grep -q -- '--ka-pismo-titulky: "Google Sans"' "$WORK/response" \
  && echo "  ok     4.0.8: headings and text of the business starter are Google Sans" || { echo "  CHYBA  4.0.8: the business starter does not use Google Sans"; ERRORS=$((ERRORS+1)); }
expect "4.0.8: the Google Sans files are served as WOFF2" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B/image/pisma/google-sans-latin.woff2" | cut -c1-14),$(for f in $(grep -o 'image/pisma/google-sans-[a-z-]*\.woff2' "$WORK/response" | sort -u); do curl -s -o /dev/null -w '%{http_code} ' "$B/$f"; done)" "200 font/woff2,200 200 200 200 200 200 200 200 200 "
# review: the login page links the admin font with the version, so a browser that cached the 4.0.7 pismo.css gets the new one
curl -s -o "$WORK/response" "$B/admin.php"
expect "4.0.8: the login page links image/pismo.css with the version, before admin.css" "$(grep -A1 'image/pismo.css?v=' "$WORK/response" | grep -c 'image/admin.css?v=')" "1"
check "mapa webu obsahuje novinku" 200 /sitemap.xml "/novinky/vitejte-v-kalete"
check "llms.txt vyjmenuje stránky" 200 /llms.txt "## Stránky"
# a news intro with entities (&nbsp; from WordPress or a Kaleta site import, &amp;) is plain text wherever it is a summary:
# llms.txt, meta and og description, the BlogPosting description in JSON-LD – never the entity as text (&amp;nbsp;)
NBSP_BACKUP=$("${MYSQL[@]}" "$DB_NAME" -N -e "SELECT CONCAT(HEX(uvod), ':', HEX(seo_popis)) FROM ka_novinky WHERE seo_link = 'vitejte-v-kalete'")
"${MYSQL[@]}" --default-character-set=utf8mb4 "$DB_NAME" -e "UPDATE ka_novinky SET uvod = '<p>Jsme rádi, že jsme v&nbsp;prosinci 2022&nbsp;získali <b>územní</b> rozhodnutí.</p><p>R&amp;D</p>', seo_popis = '' WHERE seo_link = 'vitejte-v-kalete'"
rm -f "$WORK"/web/storage/cache/stranky/*.html
NBSP_TEXT='Jsme rádi, že jsme v prosinci 2022 získali územní rozhodnutí. R'
curl -s -o "$WORK/response" "$B/llms.txt"
grep -q "$NBSP_TEXT&D" "$WORK/response" && ! grep -q '&nbsp;\|&amp;' "$WORK/response" \
  && echo "  ok     llms.txt: news intro without HTML entities" || { echo "  CHYBA  llms.txt: entity v úvodu novinky"; grep -m1 'vitejte-v-kalete' "$WORK/response" || true; ERRORS=$((ERRORS+1)); }
curl -s -o "$WORK/response" "$B/novinky/vitejte-v-kalete"
grep -q "<meta name=\"description\" content=\"$NBSP_TEXT&amp;D\">" "$WORK/response" && grep -q "<meta property=\"og:description\" content=\"$NBSP_TEXT&amp;D\">" "$WORK/response" \
  && grep -q "\"description\":\"$NBSP_TEXT&D\"" "$WORK/response" && ! grep -q '&amp;nbsp;\|&amp;amp;' "$WORK/response" \
  && echo "  ok     news meta, og and JSON-LD description: plain text from the intro" || { echo "  CHYBA  popis novinky s entitami"; grep -o '<meta [^>]*description[^>]*>\|"description":"[^"]*"' "$WORK/response" | head -5 || true; ERRORS=$((ERRORS+1)); }
"${MYSQL[@]}" "$DB_NAME" -e "UPDATE ka_novinky SET uvod = UNHEX('${NBSP_BACKUP%%:*}'), seo_popis = UNHEX('${NBSP_BACKUP#*:}') WHERE seo_link = 'vitejte-v-kalete'"
rm -f "$WORK"/web/storage/cache/stranky/*.html
check "strukturovaná data novinky" 200 /novinky/vitejte-v-kalete '"BlogPosting"'
check "zásady z instalace jsou skryté, dokud je správce nedoplní" 404 /zasady-ochrany-osobnich-udaju
"${MYSQL[@]}" "$DB_NAME" -e "UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link = 'zasady-ochrany-osobnich-udaju'"
check "zásady ochrany osobních údajů po zveřejnění" 200 /zasady-ochrany-osobnich-udaju "Jaké údaje zpracováváme"
grep -qF 'spojí s OpenStreetMap (OpenStreetMap Foundation) a pošle mu vaši IP adresu' "$WORK/response" && echo "  ok     3.19 (N3182-7): the privacy template of the installation says when the store locator sends the IP address to OpenStreetMap" || { echo "  CHYBA  3.19 (N3182-7): no OpenStreetMap paragraph in the installation's privacy policy"; ERRORS=$((ERRORS+1)); }
check "patička odkazuje na zásady" 200 /o-nas 'zasady-ochrany-osobnich-udaju'
check "neexistující stránka" 404 /tohle-neexistuje
check "system/ není přístupný" 403 /system/sql/schema.sql
check "config.php není přístupný" 403 /config.php
mkdir -p "$WORK/web/layout/vlastni" && echo '<?php echo "VLASTNI SABLONA";' > "$WORK/web/layout/vlastni/base.php"
"${MYSQL[@]}" "$DB_NAME" -e "REPLACE INTO ka_nastaveni VALUES ('layout','vlastni')"
rm -f "$WORK"/web/storage/cache/stranky/*.html
check "themeless: the site uses the built-in frame, never a custom layout" 200 / "image/sablona.css"
grep -q "VLASTNI SABLONA" "$WORK/response" && { echo "  CHYBA  a custom layout was used"; ERRORS=$((ERRORS+1)); } || echo "  ok     a custom layout in layout/ is ignored"
# 4.0: the old 'layout' row goes again – migration 0029 deleted it on every real site, and 4.0 no longer re-runs it (3650 checks no unknown key is stored)
"${MYSQL[@]}" "$DB_NAME" -e "DELETE FROM ka_nastaveni WHERE promenna = 'layout'"
"${MYSQL[@]}" "$DB_NAME" -e "UPDATE ka_nastaveni SET hodnota='0' WHERE promenna='home_page'"
rm -f "$WORK"/web/storage/cache/stranky/*.html
check "bez úvodní stránky je úvodem výpis novinek" 200 / "Vítejte v Kaletě"

