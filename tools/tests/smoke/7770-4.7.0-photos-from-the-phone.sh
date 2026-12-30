echo "== 4.7.0 Texts of this page: a photo is replaced from the form, a refused file leaves nothing behind; sample texts named after publishing; a new page from a phone"
sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('s7770', 'Photos S7770', '', 0, 1)" > /dev/null
S7770_P=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's7770'"); S7770_URL="$B/admin.php?module=pages&action=texts&id=$S7770_P"
S7770_ID="$S7770_P" app_db_php '
  [$build] = Kaleta\Builder\Build::sanitize(["deti" => [["id" => "sekce", "typ" => "sekce", "deti" => [["id" => "nadp", "typ" => "nadpis", "znacka" => "h1", "obsah" => ["text" => "Our yard"]],
    ["id" => "fotka", "typ" => "obrazek", "obsah" => ["src" => "/media/2020/01/old-s7770.jpg", "alt" => "Old yard", "odkaz" => "/kontakt"], "styl" => ["zaklad" => ["pomer_stran" => "4/3"]]],
    ["id" => "druha", "typ" => "obrazek", "obsah" => ["src" => "", "alt" => ""]],
    ["id" => "ukazka", "typ" => "text", "obsah" => ["html" => "<p>Call us at [your phone number].</p>"]], ["id" => "cislo", "typ" => "pocitadlo", "obsah" => ["cislo" => "[number]", "popisek" => "years"]]]]]]);
  $db->update("stranky", ["stavba" => Kaleta\Builder\Build::toJson($build)], ["ids" => (int) getenv("S7770_ID")]);' > /dev/null
php -r '$i = imagecreatetruecolor(1600, 1200); imagefill($i, 0, 0, imagecolorallocate($i, 80, 140, 90)); imagejpeg($i, $argv[1] . "/s7770 yard.jpg"); imagepng($i, $argv[1] . "/s7770-second.png");
  file_put_contents($argv[1] . "/s7770-text.jpg", "not a picture"); file_put_contents($argv[1] . "/s7770-price.pdf", "%PDF-1.4"); file_put_contents($argv[1] . "/IMG_7770.HEIC", "ftypheic");' -- "$WORK"
s7770_open() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$S7770_URL"; php -r '$d = new DOMDocument(); @$d->loadHTML((string) file_get_contents($argv[1])); $x = new DOMXPath($d);
  foreach (["_csrf", "verze", "puvodni"] as $n) { file_put_contents($argv[2] . "/s7770-" . $n, (string) $x->evaluate("string(//form[contains(@class, \"texty-stranky\")]//input[@name=\"$n\"]/@value)")); }' -- "$WORK/response" "$WORK"; }
s7770_send() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$S7770_URL" -F "_csrf=<$WORK/s7770-_csrf" -F "verze=<$WORK/s7770-verze" -F "puvodni=<$WORK/s7770-puvodni" "$@"; }
s7770_get() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT($1, '\$.deti[0].deti[$2].obsah.$3')) FROM ka_stranky WHERE ids = $S7770_P"; }
s7770_state() { sq "SELECT CONCAT(stavba_koncept IS NULL, '|', SHA2(COALESCE(stavba_koncept, stavba), 256), '|', (SELECT COUNT(*) FROM ka_media)) FROM ka_stranky WHERE ids = $S7770_P"; }
s7770_files() { find "$WORK/web/media" -type f | wc -l | tr -d ' '; }

s7770_open
expect "4.7.0 photos: the form takes files; each picture has a file field for photos, a description and no capture that would skip the gallery; an empty one says so" \
  "$(grep -c 'enctype="multipart/form-data"' "$WORK/response")|$(grep -c 'type="file"[^>]*accept="image/jpeg,image/png,image/webp,image/gif"' "$WORK/response")|$(grep -c 'capture' "$WORK/response" || true)|$(grep -c 'id="text-fotka-alt"[^>]*' "$WORK/response")|$(grep -c 'Zatím tu žádná fotka není' "$WORK/response")" "1|2|0|1|1"

S7770_BEFORE="$(s7770_state)|$(s7770_files)"
s7770_try() { s7770_open; s7770_send "$@" --form-string 'texty[nadp.text]=Typed heading' > /dev/null
  echo "$([ "$(s7770_state)|$(s7770_files)" = "$S7770_BEFORE" ] && echo nothing || echo changed)|$(grep -c 'value="Typed heading"\|>Typed heading</textarea>' "$WORK/response")|$(grep -c 'id="text-fotka-src-chyba"' "$WORK/response" || true)"; }
expect "4.7.0 photos: a file that is no picture is refused at its field, nothing is saved, the typed text stays" "$(s7770_try -F "foto[fotka]=@$WORK/s7770-text.jpg;type=image/jpeg")|$(grep -c 'href="#text-fotka-src-pole"' "$WORK/response")|$(grep -c 'id="text-fotka-src-pole"' "$WORK/response")" "nothing|1|1|1|1"
expect "4.7.0 photos: a document is not a photo" "$(s7770_try -F "foto[fotka]=@$WORK/s7770-price.pdf;type=image/jpeg")" "nothing|1|1"
expect "4.7.0 photos: a HEIC photo says what to do" "$(s7770_try -F "foto[fotka]=@$WORK/IMG_7770.HEIC")|$(grep -c 'HEIC' "$WORK/response")" "nothing|1|1|1"
expect "4.7.0 photos: one refused file – the good one of the other picture is not left in Media and is to be chosen again" "$(s7770_try -F "foto[fotka]=@$WORK/s7770-text.jpg" -F "foto[druha]=@$WORK/s7770-second.png")|$(grep -c 'id="text-druha-src-chyba"' "$WORK/response")" "nothing|1|1|1"
expect "4.7.0 photos: an address that is not in Media is refused, also one outside the site" "$(s7770_try --form-string 'z_medii[fotka]=/media/2020/01/never.jpg')|$(s7770_try --form-string 'z_medii[fotka]=https://example.com/a.jpg')" "nothing|1|1|nothing|1|1"
s7770_open; s7770_send -F "foto[fotka]=@$WORK/s7770 yard.jpg" --form-string 'texty[fotka.alt]=under <5 kg' > /dev/null
expect "4.7.0 photos: a refused text stores no photo and asks for it again" "$(s7770_state)|$(s7770_files)|$(grep -c 'id="text-fotka-alt-chyba"' "$WORK/response")|$(grep -c 'id="text-fotka-src-chyba"' "$WORK/response")" "$S7770_BEFORE|1|1"
s7770_open; echo stale > "$WORK/s7770-verze"; s7770_send -F "foto[fotka]=@$WORK/s7770 yard.jpg" -F publikovat=1 > /dev/null
expect "4.7.0 photos: when someone else changed the page, no photo is stored and nothing is published" "$(s7770_state)|$(s7770_files)|$(grep -c 'class="hlaska hlaska-chyba"' "$WORK/response")|$(grep -c 'Pro vybranou fotku už na stránce není místo' "$WORK/response" || true)" "$S7770_BEFORE|1|0"
s7770_gone() { s7770_open; echo stale > "$WORK/s7770-verze"; s7770_send "$@" > /dev/null; grep -c 'Pro vybranou fotku už na stránce není místo' "$WORK/response" || true; }
expect "4.7.0 photos: … and a photo chosen for a picture the other person removed is not lost without a word" \
  "$(s7770_gone -F "foto[pryc]=@$WORK/s7770 yard.jpg")|$(s7770_gone --form-string 'z_medii[pryc]=/media/2020/01/old-s7770.jpg')|$(s7770_gone -F 'foto[pryc]=;filename=' --form-string 'z_medii[pryc]=')|$(s7770_state)|$(s7770_files)" "1|1|0|$S7770_BEFORE"
s7770_open; s7770_send -F "foto[neznama]=@$WORK/s7770 yard.jpg" -F "foto[nadp]=@$WORK/s7770 yard.jpg" > /dev/null
expect "4.7.0 photos: a file for an element that is no picture of the form is ignored" "$(s7770_state)|$(s7770_files)" "$S7770_BEFORE"

s7770_open; S7770_CODE=$(s7770_send -F "foto[fotka]=@$WORK/s7770 yard.jpg;type=image/jpeg" --form-string 'texty[fotka.alt]=The yard in spring')
S7770_SRC=$(s7770_get stavba_koncept 1 src)
expect "4.7.0 photos: a new photo is in Media with its thumbnail, only the draft has it, its description, link and size stay as set" \
  "$S7770_CODE|$(sq "SELECT COUNT(*) FROM ka_media WHERE CONCAT('/', obr_poloha) = '$S7770_SRC' AND nahl_poloha <> ''")|$(curl -s -o /dev/null -w '%{http_code}' "$B$S7770_SRC")|$(s7770_get stavba_koncept 1 alt)|$(s7770_get stavba_koncept 1 odkaz)|$(sq "SELECT stavba_koncept LIKE '%\"pomer_stran\":\"4/3\"%' FROM ka_stranky WHERE ids = $S7770_P")|$(s7770_get stavba 1 src)" \
  "302|1|200|The yard in spring|/kontakt|1|/media/2020/01/old-s7770.jpg"
s7770_open
expect "4.7.0 photos: the form shows the thumbnail of the new photo" "$(grep -c "src=\"${S7770_SRC%.jpg}-nahled.jpg?v=" "$WORK/response")" 1
s7770_send --form-string "z_medii[druha]=$S7770_SRC" --form-string 'texty[druha.alt]=[Jméno]' --form-string "z_medii[fotka]=$S7770_SRC" -F publikovat=1 > /dev/null; s7770_open; cp "$WORK/response" "$WORK/s7770-published"
expect "4.7.0 photos: a picture from Media, saved and published in one step" "$(s7770_get stavba 2 src)|$(curl -s "$B/s7770" | grep -c "$S7770_SRC")" "$S7770_SRC|1"
expect "4.7.0 sample texts: the page is published and the note names them with links to their fields" \
  "$(sq "SELECT stavba_koncept IS NULL FROM ka_stranky WHERE ids = $S7770_P")|$(grep -c 'Na stránce zůstaly ukázkové texty: 3' "$WORK/s7770-published")|$(sed -n '/class="texty-ukazky"/,/<\/ul>/p' "$WORK/s7770-published" | grep -o 'href="#[^"]*"' | tr '\n' ' ')|$(grep -c 'id="text-ukazka-html-pole"' "$WORK/s7770-published")" \
  '1|1|href="#text-ukazka-html-pole" href="#text-cislo-cislo-pole" href="#text-druha-alt-pole" |1'
s7770_note() { php -r 'preg_match("#<div class=\"hlaska[^>]*><p>([^<]*)</p>\s*<ul class=\"texty-ukazky\">.*?</ul>#s", (string) file_get_contents($argv[1]), $m); preg_match_all("~href=\"#text-([^\"]*)-pole\"~", $m[0] ?? "", $l); echo $m === [] ? "none" : $m[1] . " " . implode(" ", $l[1]);' -- "$WORK/response"; }
S7770_LEFT="Na stránce zůstaly ukázkové texty: 3 ukazka-html cislo-cislo druha-alt"
S7770_NOTE=$(cp "$WORK/s7770-published" "$WORK/response"; s7770_note); s7770_open
expect "4.7.0 sample texts: the list stays whenever the form of a visible page is opened, only the word about publishing is there once" "$S7770_NOTE|$(s7770_note)" "Publikováno – změny jsou na webu. $S7770_LEFT|$S7770_LEFT"
s7770_send -F publikovat=1 > /dev/null; s7770_open
expect "4.7.0 sample texts: … also when there was nothing to publish" "$(grep -c 'Není co publikovat' "$WORK/response")|$(s7770_note)" "1|$S7770_LEFT"
s7770_send --form-string 'texty[cislo.cislo]=under <5 kg' > /dev/null
expect "4.7.0 sample texts: a refused form speaks of what was refused only" "$(grep -c 'class="hlaska hlaska-chyba"' "$WORK/response")|$(s7770_note)" "1|none"
sq "UPDATE ka_stranky SET zobrazit = 0 WHERE ids = $S7770_P" > /dev/null; s7770_open
expect "4.7.0 sample texts: a hidden page has no list when it is opened" "$(s7770_note)" "none"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7770_P" > /dev/null; s7770_open
s7770_send --form-string 'texty[ukazka.html]=Call us at 555 0100.' --form-string 'texty[cislo.cislo]=12' -F publikovat=1 > /dev/null; s7770_open
expect "4.7.0 sample texts: only the description of a photo is left – it is named too" "$(grep -c 'Na stránce zůstaly ukázkové texty: 1' "$WORK/response")|$(grep -c 'href="#text-druha-alt-pole">\[Jméno\]' "$WORK/response")" "1|1"
# every sample text of an element at once, each with its own field; the same words twice lead to two fields
S7770_M=$(page_new 'S7770 many' s7770-many)
S7770_ID="$S7770_M" app_db_php '
  [$build] = Kaleta\Builder\Build::sanitize(["deti" => [["id" => "sekce", "typ" => "sekce", "deti" => [
    ["id" => "ohlas", "typ" => "citat", "obsah" => ["text" => "[A short review from a real customer]", "autor" => "[Customer’s name]", "pozice" => "[Role, company]"]],
    ["id" => "otazky", "typ" => "faq", "obsah" => ["polozky" => [["otazka" => "Where?", "odpoved" => "<p>At [address].</p>"], ["otazka" => "And the garage?", "odpoved" => "<p>At [address].</p>"]]]],
    ["id" => "body", "typ" => "seznam", "obsah" => ["polozky" => "Open since [year]\nReal\n[number] people"]],
    ["id" => "tlac", "typ" => "tlacitko", "obsah" => ["text" => "[Call us]", "odkaz" => "/kontakt"]], ["id" => "cen", "typ" => "cenik", "obsah" => ["plany" => [["nazev" => "[Plan]", "cena" => "[price]"]]]]]]]]);
  $db->update("stranky", ["stavba" => Kaleta\Builder\Build::toJson($build), "zobrazit" => 1], ["ids" => (int) getenv("S7770_ID")]);' > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=texts&id=$S7770_M"
expect "4.7.0 sample texts: the first note names all of a testimonial, of both answers of the questions, of a list, a button and a price table" "$(s7770_note)" \
  "Na stránce zůstaly ukázkové texty: 10 ohlas-text ohlas-autor ohlas-pozice otazky-polozky-0-odpoved otazky-polozky-1-odpoved body-polozky body-polozky tlac-text cen-plany-0-nazev cen-plany-0-cena"
s7770_open; s7770_send --form-string 'texty[druha.alt]=Our shed' -F publikovat=1 > /dev/null; s7770_open
expect "4.7.0 sample texts: a page without them is published as before" "$(grep -c 'class="texty-ukazky"' "$WORK/response" || true)|$(grep -c 'class="hlaska hlaska-ok"' "$WORK/response")" "0|1"

expect "4.7.0 photos: few pictures – no word about the limit of the server" "$(grep -c 'Najednou lze uložit nejvýše' "$WORK/response" || true)" 0
S7770_ID="$S7770_P" app_db_php '$images = array_map(fn (int $i): array => ["id" => "f" . $i, "typ" => "obrazek", "obsah" => ["src" => "", "alt" => ""]], range(0, (int) ini_get("max_file_uploads")));
  $db->update("stranky", ["stavba" => Kaleta\Builder\Build::toJson(Kaleta\Builder\Build::sanitize(["deti" => [["id" => "sekce", "typ" => "sekce", "deti" => $images]]])[0])], ["ids" => (int) getenv("S7770_ID")]);' > /dev/null
s7770_open
expect "4.7.0 photos: more pictures than files the server takes at once – said where no script can stop the form" "$(grep '<noscript>' "$WORK/response" | grep -c 'Najednou lze uložit nejvýše [0-9]* nových fotek')" 1

# a new page: only the sign of the narrow screen leads to the texts
s7770_new() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=new"; TOKEN=$(csrf)
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=pages&action=save" -d "_csrf=$TOKEN" -d ids=0 --data-urlencode "titulek=$1" -d sablona=sluzby -d zobrazit=1 -d v_menu=0 -d text= "${@:2}" | sed -E 's/.*action=([a-z]+)&id=.*/\1/'; }
expect "4.7.0 new page: a ready-made layout from a narrow screen opens its texts, from a computer or without JavaScript the builder; an empty builder page always the builder" \
  "$(s7770_new 'S7770 phone' -d start=layout -d uzka_obrazovka=1)|$(s7770_new 'S7770 computer' -d start=layout -d uzka_obrazovka=)|$(s7770_new 'S7770 plain' -d start=layout)|$(s7770_new 'S7770 empty' -d start=builder -d uzka_obrazovka=1)" "texts|builder|builder|builder"
S7770_ROWS=$(sq "SELECT ido FROM ka_media WHERE obr_poloha LIKE '%s7770%'")
for S7770_I in $S7770_ROWS; do rm -f "$WORK/web/$(sq "SELECT obr_poloha FROM ka_media WHERE ido = $S7770_I" | sed 's/\.jpg$//')"*; done
sq "DELETE FROM ka_media WHERE obr_poloha LIKE '%s7770%'; DELETE FROM ka_stavba_revize WHERE ids = $S7770_P; DELETE FROM ka_stranky WHERE titulek LIKE '%S7770%'" > /dev/null
rm -f "$WORK"/s7770* "$WORK/IMG_7770.HEIC"
