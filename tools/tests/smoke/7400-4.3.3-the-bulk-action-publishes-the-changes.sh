echo "== 4.3.3: the bulk action of the tab Unpublished changes really publishes the drafts; Show on the site makes only hidden pages visible and touches no other"
S7400_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'")
features +applications +poptavky
S7400_NOW=$(site_time '-3 days'); S7400_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD"); S7400_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
for u in admin:2 editor:1 author:0; do
  sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s7400-${u%:*}', '$S7400_HASH', 'S7400 ${u%:*}', 's7400-${u%:*}@example.com', 'en', ${u#*:}, '$S7400_NOW', '$S7400_NOW', 0, 'off');
    INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's7400-${u%:*}'" > /dev/null
  login_to "s7400-${u%:*}" "$WORK/s7400-${u%:*}.jar"
done
s7400_json() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; Kaleta\Core\App::boot(); Kaleta\Builder\Build::$purposeAllowed = true; echo Kaleta\Builder\Build::toJson(Kaleta\Builder\Build::sanitize(json_decode($argv[1], true))[0]);' -- "$1"); }
s7400_build() { s7400_json "{\"v\":1,\"deti\":[{\"id\":\"s7400s\",\"typ\":\"sekce\",\"deti\":[{\"id\":\"s7400t\",\"typ\":\"text\",\"obsah\":{\"html\":\"<p>$1</p>\"}}]}]}"; }
# s7400_new <slug> <visible> <published build or ''> <draft or ''>: a page last edited three days ago by nobody known
s7400_new() { sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, stavba, stavba_koncept) VALUES ('s7400-$1', 'S7400 $1', '<p>S7400 text</p>', $2, 0, '$S7400_NOW', NULLIF('$3', ''), NULLIF('$4', '')); SELECT LAST_INSERT_ID();"; }
s7400_open() { curl -s -b "$WORK/s7400-$1.jar" -c "$WORK/s7400-$1.jar" -o "$WORK/response" "$B/admin.php?module=pages${2:+&status=$2}"; }
s7400_box() { grep -oE "name=\"oznacene\[\]\" value=\"$1(:[^\"]*)?\"" "$WORK/response" | head -1 | sed 's/.*value="//;s/"$//'; } # the value the browser sends for the ticked row
# s7400_bulk <account> <tab> <action> <id>…: opens the tab, ticks the pages and sends the form; the page it lands on is in s7400.html
s7400_bulk() { local who="$1" tab="$2" action="$3" id boxes=(); shift 3; s7400_open "$who" "$tab"
  for id in "$@"; do boxes+=(-d "oznacene[]=$(s7400_box "$id")"); done; s7400_send "$who" "$action" "${boxes[@]}"; }
s7400_send() { local who="$1" action="$2"; shift 2
  curl -s -L -b "$WORK/s7400-$who.jar" -c "$WORK/s7400-$who.jar" -o "$WORK/s7400.html" -X POST "$B/admin.php?module=pages&action=bulk" -d "_csrf=$(csrf)" -d "provest=$action" "$@"; }
s7400_says() { php -r 'preg_match_all("~<p class=\"hlaska hlaska-(ok|chyba|info)\" role=\"status\">(.*?)</p>~s", file_get_contents($argv[1]), $m); echo html_entity_decode(strip_tags(implode(" / ", $m[2])), ENT_QUOTES);' -- "$WORK/s7400.html"; }
s7400_has() { local text; text=$(s7400_says); if [[ "$text" == *"$1"* ]]; then echo yes; else echo "$text"; fi; }
s7400_offers() { grep -o '<option value="[a-z_]*"' "$WORK/response" | sed 's/.*="//;s/"//' | grep -cx "$1" || true; }
s7400_row() { sq "SELECT CONCAT(zobrazit, '|', IFNULL(stavba LIKE '%New%', 0), '|', stavba_koncept IS NOT NULL, '|', zmeneno = '$S7400_NOW') FROM ka_stranky WHERE ids = $1"; } # visible | new build on the site | a draft waits | not touched

S7400_A=$(s7400_new a 1 "$(s7400_build Old)" "$(s7400_build 'New words')"); S7400_B=$(s7400_new b 1 "$(s7400_build Old)" "$(s7400_build 'New [your number]')")
S7400_H=$(s7400_new hidden 0 "$(s7400_build Old)" "$(s7400_build 'New hidden')"); S7400_W=$(s7400_new first 0 "" "$(s7400_build 'New first')"); sq "UPDATE ka_stranky SET show_on_publish = 1 WHERE ids = $S7400_W" > /dev/null
curl -s -o /dev/null "$B/s7400-a"; curl -s -o "$WORK/s7400-site.html" "$B/s7400-a" # in the page cache with the old words
s7400_open admin draft
expect "4.3.3: the tab Unpublished changes offers to publish the changes and no plain Publish" "$(s7400_offers publish_changes)$(s7400_offers zobrazit)" "10"
s7400_bulk admin draft publish_changes "$S7400_A" "$S7400_B" "$S7400_H" "$S7400_W"
expect "4.3.3: the drafts of the selected pages are published; a hidden page stays hidden, one that waited for its first build is shown" \
  "$(s7400_row "$S7400_A") $(s7400_row "$S7400_B") $(s7400_row "$S7400_H") $(s7400_row "$S7400_W")" "1|1|0|0 1|1|0|0 0|1|0|0 1|1|0|0"
expect "4.3.3: … a visitor sees the new words at once" "$(grep -c '>Old<' "$WORK/s7400-site.html")$(curl -s "$B/s7400-a" | grep -c 'New words')" "11"
expect "4.3.3: … the previous build is in the versions and the change log has the same row as the builder's Publish" \
  "$(sq "SELECT COUNT(*) FROM ka_stavba_revize WHERE ids = $S7400_A AND cast IS NULL AND stavba LIKE '%>Old<%'")|$(sq "SELECT GROUP_CONCAT(akce, ' ', popis ORDER BY popis) FROM ka_protokol WHERE idp > $S7400_LOG AND modul = 'pages' AND popis LIKE '%S7400%'")" \
  "1|build published S7400 a,build published S7400 b,build published S7400 first,build published S7400 hidden"
expect "4.3.3: … the message names the pages, the one still hidden and the one with sample texts" \
  "$(s7400_has 'The changes are on the site: S7400 a, S7400 b, S7400 first.')|$(s7400_has 'still hidden: S7400 hidden.')|$(s7400_has '[placeholders] are still in: S7400 b.')" "yes|yes|yes"

# left out: changed by somebody after the list was opened, without a draft any more, only opened in the builder, moved to the trash
sq "UPDATE ka_stranky SET stavba_koncept = '$(s7400_build 'New again')', zmeneno = '$S7400_NOW' WHERE ids IN ($S7400_A, $S7400_B, $S7400_H, $S7400_W)" > /dev/null
S7400_O=$(s7400_new opened 1 "" ""); curl -s -b "$WORK/s7400-admin.jar" -o /dev/null "$B/admin.php?module=pages&action=builder&id=$S7400_O"
s7400_open admin draft; S7400_BOXES=(); for i in "$S7400_A" "$S7400_B" "$S7400_H" "$S7400_W"; do S7400_BOXES+=(-d "oznacene[]=$(s7400_box "$i")"); done
sq "UPDATE ka_stranky SET stavba_koncept = '$(s7400_build 'New and other')' WHERE ids = $S7400_A; UPDATE ka_stranky SET stavba_koncept = NULL WHERE ids = $S7400_B; UPDATE ka_stranky SET smazano = '$S7400_NOW' WHERE ids = $S7400_H" > /dev/null
S7400_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
s7400_send admin publish_changes "${S7400_BOXES[@]}" -d "oznacene[]=$S7400_O"
expect "4.3.3: a page changed meanwhile, without a draft, in the trash or only opened in the builder is left out, the others are published" \
  "$(s7400_row "$S7400_A") $(s7400_row "$S7400_B") $(s7400_row "$S7400_H") $(sq "SELECT stavba IS NULL AND stavba_koncept IS NOT NULL FROM ka_stranky WHERE ids = $S7400_O") $(s7400_row "$S7400_W")" "1|1|1|1 1|1|0|1 0|1|1|1 1 1|1|0|0"
expect "4.3.3: … each is named with the reason and only the published one is in the change log" \
  "$(s7400_has 'on the site: S7400 first.')|$(s7400_has 'changed it since you opened the list: S7400 a.')|$(s7400_has 'nothing to publish: S7400 b, S7400 hidden, S7400 opened.')|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $S7400_LOG AND modul = 'pages'")" "yes|yes|yes|1"

# the guard of the application forms: an editor without Applications
S7400_FORM=$(s7400_json '{"v":1,"deti":[{"id":"s7400s","typ":"sekce","deti":[{"id":"s7400f","typ":"formular","obsah":{"nazev":"Apply","ucel":"uchazec","pole":[{"typ":"text","popisek":"Name"}]}}]}]}')
S7400_J=$(s7400_new job 1 "$S7400_FORM" "$(s7400_build 'New without the form')")
s7400_bulk editor draft publish_changes "$S7400_J" "$S7400_A"
expect "4.3.3: an editor without Applications does not take an application form off the site this way, the other page is published" \
  "$(s7400_row "$S7400_J") $(s7400_row "$S7400_A")|$(s7400_has 'on the site: S7400 a.')|$(s7400_has 'a job application form')|$(s7400_has 'S7400 job')" "1|0|1|1 1|1|0|0|yes|yes|yes"
s7400_open author draft; S7400_OFFER="$(s7400_offers publish_changes)$(s7400_offers zobrazit)"; s7400_open author hidden; S7400_OFFER="$S7400_OFFER$(s7400_offers publish_changes)$(s7400_offers zobrazit)"
s7400_open author draft; s7400_send author publish_changes -d "oznacene[]=$S7400_J"; S7400_REFUSED=$(s7400_has 'Only an editor or administrator can publish')
expect "4.3.3: a role without publishing is offered neither and the server refuses it" "$S7400_OFFER|$S7400_REFUSED|$(s7400_row "$S7400_J")" "0000|yes|1|0|1|1"

# the other tabs: hidden pages are made visible, a visible one is neither counted nor touched
S7400_H2=$(s7400_new shy 0 "$(s7400_build Old)" "$(s7400_build 'New shy')"); S7400_V=$(s7400_new open 1 "" "")
S7400_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
s7400_bulk admin "" zobrazit "$S7400_H2" "$S7400_V" "$S7400_J"
expect "4.3.3: Show on the site makes the hidden page visible; pages already visible keep their date and author, no draft is published" \
  "$(s7400_row "$S7400_H2") $(s7400_row "$S7400_V") $(s7400_row "$S7400_J")|$(sq "SELECT GROUP_CONCAT(akce, ' ', popis) FROM ka_protokol WHERE idp > $S7400_LOG AND modul = 'pages'")" "1|0|1|0 1|0|0|1 1|0|1|1|bulk shown S7400 shy"
expect "4.3.3: … the message names the page, counts only it and says whose changes still wait" \
  "$(s7400_has 'Now visible on the site: S7400 shy.')|$(s7400_has 'Already visible, left as they were: 2.')|$(s7400_has 'Unpublished changes still wait on: S7400 shy, S7400 job.')|$(grep -c 'href="[^"]*module=pages&amp;status=draft">Pages → Unpublished changes</a>' "$WORK/s7400.html")" "yes|yes|yes|1"
S7400_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
s7400_bulk admin published zobrazit "$S7400_V"
expect "4.3.3: only visible pages selected – nothing is claimed and nothing logged" "$(s7400_has 'Already visible, left as they were: 1.')|$(s7400_says | grep -c 'Now visible')|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $S7400_LOG AND modul = 'pages'")|$(s7400_row "$S7400_V")" "yes|0|0|1|0|0|1"

S7400_MANY=(); for i in 1 2 3 4 5 6 7; do S7400_MANY+=("$(s7400_new "many$i" 0 "" "")"); done
s7400_bulk admin hidden zobrazit "${S7400_MANY[@]}"
expect "4.3.3: a long list of names is cut" "$(s7400_has 'S7400 many4, S7400 many5 and 2 more.')" "yes"

# review: the draft look is not published with the page – the message says so, as the builder's Publish does
S7400_LOOK=$(sq "SELECT HEX(hodnota) FROM ka_nastaveni WHERE promenna = 'look_draft'")
S7400_L=$(s7400_new look 1 "$(s7400_build Old)" "$(s7400_build 'New look')"); sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('look_draft', '')" > /dev/null
s7400_bulk admin draft publish_changes "$S7400_L"; S7400_SAID=$(s7400_says | grep -c 'look is still a draft' || true)
sq "UPDATE ka_stranky SET stavba_koncept = '$(s7400_build 'New look 2')' WHERE ids = $S7400_L; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('look_draft', '{\"design_system\":{\"barvy\":{}}}')" > /dev/null
s7400_bulk admin draft publish_changes "$S7400_L"
expect "4.3.3: with a draft look the message says that the look is not on the site yet; without one it does not" "$S7400_SAID|$(s7400_has 'on the site: S7400 look. The changed look is still a draft – publish it in Site appearance.')" "0|yes"
if [ -n "$S7400_LOOK" ]; then sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('look_draft', UNHEX('$S7400_LOOK'))" > /dev/null; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'" > /dev/null; fi

sq "DELETE FROM ka_stavba_revize WHERE ids IN (SELECT ids FROM ka_stranky WHERE seo_link LIKE 's7400-%'); DELETE FROM ka_stranky WHERE seo_link LIKE 's7400-%';
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7400-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7400-%'" > /dev/null
features --exact "$S7400_FEATURES"; rm -f "$WORK"/s7400*.jar "$WORK"/s7400*.html "$WORK"/web/storage/cache/stranky/*.html
