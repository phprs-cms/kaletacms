echo "== 4.2.0: a new site has a footer with links to its pages, and a contact page without holes"
# Its own site (the shared s333 helpers of lib.sh, 2000–2040 have stopped theirs): installed with a starter site, then empty for a move.
S3_PORT=$((PORT + 5)); S3="http://127.0.0.1:$S3_PORT"; S3_DB="${DB_NAME}_s7260"; S3_JAR="$WORK/cookies-s7260.txt"; S3_PID=""
S3_TOKEN="kaleta_$(printf 'd%.0s' $(seq 1 48))"
rm -rf "$WORK/web333"; mkdir "$WORK/web333" && (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web333")
mkdir -p "$WORK/web333/media" "$WORK/web333/storage/log" "$WORK/web333/storage/cache"
footer7260() { curl -s "$S3$1" | php -r 'require $argv[1] . "/system/bootstrap.php"; $d = Dom\HTMLDocument::createFromString(stream_get_contents(STDIN), LIBXML_NOERROR | Dom\HTML_NO_DEFAULT_NS); $o = []; foreach ((new Dom\XPath($d))->query("//footer//nav//a") as $a) { $o[] = $a->getAttribute("href"); } echo implode(",", $o);' "$ROOT"; } # with the bootstrap: on PHP 8.3 the class comes from system/compat
fresh7260() { rm -f "$WORK"/web333/storage/cache/stranky/*.html; }

s3_install firemni
expect "4.2.0: the footer of a new site lists the pages of its main menu and the news" "$(footer7260 /)" "/o-nas,/sluzby,/kontakt,/novinky"
curl -s -o "$WORK/response" "$S3/kontakt"
contains -q 'ka-mrizka-jedna' "$WORK/response" && contains -q '<form' "$WORK/response" && ! contains -q 'Kontaktní údaje' "$WORK/response" \
  && echo "  ok     4.2.0: the contact page without Business details shows the form across the row, no heading of missing details" || { echo "  CHYBA  4.2.0: the contact page of a new site"; ERRORS=$((ERRORS+1)); }
s3q "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('company_street', 'Dlouhá 1'), ('company_phone', '+420 000 000 000') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota); UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link = 'zasady-ochrany-osobnich-udaju'"; fresh7260
curl -s -o "$WORK/response" "$S3/kontakt"
! contains -q 'ka-mrizka-jedna' "$WORK/response" && contains -q 'Kontaktní údaje' "$WORK/response" && contains -q 'Dlouhá 1' "$WORK/response" \
  && echo "  ok     4.2.0: with an address and a phone both columns are there without an edit of the page" || { echo "  CHYBA  4.2.0: the contact page after filling in Business details"; ERRORS=$((ERRORS+1)); }
expect "4.2.0: the published privacy policy closes the footer" "$(footer7260 /)" "/o-nas,/sluzby,/kontakt,/novinky,/zasady-ochrany-osobnich-udaju"
TOKEN=$(curl -s -b "$S3_JAR" -c "$S3_JAR" "$S3/admin.php?module=transfer" | tee "$WORK/response" > /dev/null; csrf)
curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -X POST "$S3/admin.php?module=transfer&action=starter_remove" -d "_csrf=$TOKEN"
expect "4.2.0: sample pages moved to the trash leave the saved footer menu too (no link to a page in the trash for the audit)" \
  "$(s3q "SELECT COUNT(*) FROM ka_stranky WHERE smazano IS NOT NULL")|$(s3q "SELECT polozky FROM ka_menu WHERE umisteni = 'paticka'" | grep -o '"typ":"[a-z]*"' | tr -d '\n')" '3|"typ":"novinky""typ":"stranka"'

s3_install move
expect "4.2.0: an empty site for a move starts with the privacy policy only – its pages come with the import" "$(s3q "SELECT polozky FROM ka_menu WHERE umisteni = 'paticka'" | grep -o '"typ":"[a-z]*"' | tr -d '\n')" '"typ":"stranka"'
curl -s -o "$WORK/response" "$S3/"
! contains -q 'aria-label="Odkazy v patičce"' "$WORK/response" && contains -q '<footer' "$WORK/response" && echo "  ok     3.5: a footer without a visible link has no empty navigation" || { echo "  CHYBA  3.5: the footer of an empty site"; ERRORS=$((ERRORS+1)); }
kill "$S3_PID" 2>/dev/null || true; wait "$S3_PID" 2>/dev/null || true; S3_PID=""
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S3_DB\`"; rm -rf "$WORK/web333"
