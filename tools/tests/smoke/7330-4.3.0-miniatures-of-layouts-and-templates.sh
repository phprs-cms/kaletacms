echo "== 4.3.0 miniatures: every page layout and site part template renders in the preview route, for signed-in people only"
S7330_LIST=$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot();
  foreach (Kaleta\Builder\Library::PAGE_TEMPLATES as $k => [, $s]) { if ($s !== []) { echo "$k?template=page\n"; } }
  foreach (array_keys(Kaleta\Builder\SiteParts::TYPES) as $t) { echo "current?template=$t\n"; foreach (Kaleta\Builder\PartTemplates::LIST[$t] as $k => $_) { echo "$k?template=$t\n"; } }')
S7330_BEFORE="$(sq "SELECT COUNT(*) FROM ka_tridy")|$(traffic)"; S7330_BAD=""; S7330_COUNT=0
for S7330_PATH in $S7330_LIST; do
  S7330_COUNT=$((S7330_COUNT + 1))
  S7330_CODE=$(curl -s -b "$JAR" -D "$WORK/headers7330" -o "$WORK/response" -w '%{http_code}' "$B/_sekce/$S7330_PATH")
  if [ "$S7330_CODE" != 200 ] || grep -qE 'Fatal error|Warning:|Deprecated:|Notice:|\{\{' "$WORK/response" || ! grep -q '<main class="stavba"><' "$WORK/response" || ! grep -q 'name="robots" content="noindex"' "$WORK/response" \
    || ! grep -qi '^cache-control: no-store' "$WORK/headers7330" || ! grep -qi '^x-robots-tag: noindex' "$WORK/headers7330" || ! grep -qi "^content-security-policy:.*script-src 'none'.*frame-src 'none'.*form-action 'none'" "$WORK/headers7330"; then S7330_BAD="$S7330_BAD $S7330_PATH=$S7330_CODE"; fi
  S7330_CODE=$(curl -s -o /dev/null -w '%{http_code}' "$B/_sekce/$S7330_PATH"); [ "$S7330_CODE" = 404 ] || S7330_BAD="$S7330_BAD anonymous:$S7330_PATH=$S7330_CODE"
done
expect "4.3.0 miniatures: each one renders, is never kept nor indexed, runs nothing, and a visitor gets 404" "$([ "$S7330_COUNT" -gt 20 ] && echo many)$S7330_BAD" "many"
expect "4.3.0 miniatures: a preview writes no class and counts no visit" "$(sq "SELECT COUNT(*) FROM ka_tridy")|$(traffic)" "$S7330_BEFORE"
S7330_OTHER=""; for S7330_PATH in "zasady?template=page" "nic?template=page" "sloupce?template=hlavicka" "o-nas?template=nic"; do S7330_OTHER="$S7330_OTHER$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} ' "$B/_sekce/$S7330_PATH")"; done
expect "4.3.0 miniatures: a layout without sections, an unknown one and a wrong type are 404" "$S7330_OTHER" "404 404 404 404 "
check "4.3.0 New page: the layouts are radio cards with a miniature, the first one chosen" 200 "/admin.php?module=pages&action=new" 'name="sablona" value="o-nas"[^>]* checked>'
expect "4.3.0 New page: one card per layout, a miniature for each layout with sections, all lazy, inert and without scripts" \
  "$(grep -c 'type="radio" name="sablona"' "$WORK/response")|$(grep -c '<iframe src="[^"]*template=page" loading="lazy" tabindex="-1" inert sandbox="allow-same-origin">' "$WORK/response")|$(grep -c '<iframe' "$WORK/response")" "8|7|7"
S7330_TOKEN=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=save" -d "_csrf=$S7330_TOKEN" -d ids=0 --data-urlencode "titulek=S7330 page" -d seo_link=s7330-page -d start=layout -d sablona=kontakt
expect "4.3.0 New page: the same field creates the page from the layout" "$(sq "SELECT JSON_LENGTH(stavba_koncept, '\$.deti') FROM ka_stranky WHERE seo_link = 's7330-page'")" "2"
sq "DELETE FROM ka_stranky WHERE seo_link = 's7330-page'" > /dev/null
check "4.3.0 site part templates: the cards with miniatures" 200 "/admin.php?module=parts&action=templates&type=paticka&language=" 'current?template=paticka'
expect "4.3.0 site part templates: Current first, without a button; every template has its own form" \
  "$(grep -c '<iframe' "$WORK/response")|$(grep -o '<iframe src="[^"]*"' "$WORK/response" | head -1 | grep -c '/current?')|$(grep -c 'name="sablona"' "$WORK/response")" "5|1|4"
# English is on for the rest of this section, whatever the sections before left (the language list is restored at its end)
S7330_FEATURES=$(setting_plain extensions); S7330_KEPT=$(sq "SELECT CONCAT(promenna, '=', hodnota) FROM ka_nastaveni WHERE promenna IN ('home_page', 'additional_languages')")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('home_page', '0'), ('additional_languages', 'en')" > /dev/null
# a language version: the miniature in its language, whatever ending the addresses of the site have
S7330_SLASH=$(setting_plain url_slash); sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('url_slash', 'html')" > /dev/null
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=parts&action=templates&type=paticka&language=en"
S7330_SRC=$(grep -o '<iframe src="[^"]*vyzva?template=paticka"' "$WORK/response" | sed 's/.*src="//;s/"$//')
expect "4.3.0 miniatures: a part of the English version shows English templates" "$(curl -s -b "$JAR" -o "$WORK/response" -w '%{http_code}' "$B$S7330_SRC")|$(grep -c '<html lang="en"' "$WORK/response")$(grep -c 'Have a project' "$WORK/response")|${S7330_SRC%%/_*}" "200|11|/en"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('url_slash', '$S7330_SLASH')" > /dev/null
# whoever has the Appearance area sees the parts, whoever has Pages the layouts, neither one the other's
s7330_as() { # s7330_as <section>: the codes of a layout and of a part template for a user with this one section
  sq "INSERT INTO ka_uzivatele (user, password, jmeno, admin, posledni_login, potvrzeno) VALUES ('s7330', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")', 'S7330', 1, '$(site_time)', '$(site_time)');
    INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, '$1' FROM ka_uzivatele WHERE user = 's7330'" > /dev/null
  local jar="$WORK/cookies-s7330-$1.txt"; curl -s -c "$jar" -o "$WORK/response" "$B/admin.php"
  curl -s -b "$jar" -c "$jar" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s7330 --data-urlencode "password=$PASSWORD"
  curl -s -b "$jar" -o /dev/null -w '%{http_code} ' "$B/_sekce/o-nas?template=page"; curl -s -b "$jar" -o /dev/null -w '%{http_code}' "$B/_sekce/current?template=paticka"
  sq "DELETE FROM ka_uzivatele WHERE user = 's7330'" > /dev/null
}
expect "4.3.0 miniatures: the layouts for Pages, the parts for the Appearance area" "$(s7330_as pages)|$(s7330_as appearance_area)" "200 404|404 200"
# the languages of the site belong to the picture of its header
expect "4.3.0 miniatures: a header shows the language switcher of the site" "$(curl -s -b "$JAR" "$B/_sekce/klasicka?template=hlavicka" | grep -c 'hreflang="en"')" "1"
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('home_page', 'additional_languages')" > /dev/null; features --exact "$S7330_FEATURES"
printf '%s\n' "$S7330_KEPT" | while IFS='=' read -r S7330_K S7330_V; do [ -z "$S7330_K" ] || sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('$S7330_K', '$S7330_V')" > /dev/null; done
