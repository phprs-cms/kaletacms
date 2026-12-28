echo "== 4.0.7 the texts of a built page as a form for a phone: what was not edited stays, conflicts keep what was typed, publishing has the builder's rights"
sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('s6420', 'Texts S6420', '', 0, 1), ('s6420-plain', 'Plain S6420', '<p>x</p>', 0, 1)" > /dev/null
S6420_P=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's6420'"); S6420_T=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's6420-plain'")
# 120 buttons besides: more elements than one Edits call takes
S6420_ID="$S6420_P" app_db_php '
  $children = [["id" => "nadp", "typ" => "nadpis", "znacka" => "h1", "obsah" => ["text" => "Our work<mark>.</mark>"]], ["id" => "prvni", "typ" => "text", "obsah" => ["html" => "<p>First paragraph.</p>"]],
    ["id" => "druhy", "typ" => "text", "obsah" => ["html" => "<p>Call <a href=\"/kontakt\">us</a> v&nbsp;Praze {{fact.years}}</p>"]], ["id" => "popisek", "typ" => "obrazek", "obsah" => ["src" => "", "popisek" => "Our yard"]]];
  for ($i = 0; $i < 120; $i++) { $children[] = ["id" => "tlac" . $i, "typ" => "tlacitko", "obsah" => ["text" => "Button " . $i, "odkaz" => "/kontakt"]]; }
  [$build] = Kaleta\Builder\Build::sanitize(["deti" => [["id" => "sekce", "typ" => "sekce", "deti" => $children]]]);
  $db->update("stranky", ["stavba" => Kaleta\Builder\Build::toJson($build)], ["ids" => (int) getenv("S6420_ID")]);' > /dev/null
S6420_URL="$B/admin.php?module=pages&action=texts&id=$S6420_P"
s6420_open() { curl -s -b "${S6420_JAR:-$JAR}" -c "${S6420_JAR:-$JAR}" -o "$WORK/response" "$S6420_URL"; cp "$WORK/response" "$WORK/s6420-form"; }
# sends the opened form back as a browser does (every field, CRLF), with the changes given as key=value
s6420_send() { php -r '
  $d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
  foreach ($x->query("//form[contains(@class, \"texty-stranky\")]//*[self::input or self::textarea][@name]") as $f) { $out[$f->getAttribute("name")] = str_replace("\n", "\r\n", $f->nodeName === "input" ? $f->getAttribute("value") : $f->textContent); }
  foreach (array_slice($argv, 2) as $change) { [$k, $v] = explode("=", $change, 2); $out[$k] = $v; }
  echo http_build_query($out);' -- "$WORK/s6420-form" "$@" > "$WORK/s6420-post"
  curl -s -b "${S6420_JAR:-$JAR}" -c "${S6420_JAR:-$JAR}" -o "$WORK/response" -w '%{http_code}' -X POST "$S6420_URL" --data-binary "@$WORK/s6420-post"; }
s6420_text() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT($1, '\$.deti[0].deti[$2].obsah.$3')) FROM ka_stranky WHERE ids = $S6420_P"; }
s6420_state() { sq "SELECT CONCAT(stavba_koncept IS NULL, '|', SHA2(COALESCE(stavba_koncept, stavba), 256)) FROM ka_stranky WHERE ids = $S6420_P"; }

s6420_open; S6420_BEFORE=$(s6420_state); S6420_ROWS=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
expect "4.0.7 texts: with nothing to publish the link leads to the page on the site" "$(grep -c 'href="/s6420" target' "$WORK/response")" 1
expect "4.0.7 texts: every text of the page with its label (4.7.0: a picture and its description too), a formatted one for the editor, no link address among the fields" \
  "$(grep -c '<label for="text-' "$WORK/response")|$(grep -o 'data-editor="[a-z]*"' "$WORK/response" | sort | uniq -c | tr -s ' \n' ' ')|$(grep -c 'name="texty\[[a-z0-9]*\.odkaz' "$WORK/response" || true)|$(grep -c 'for="text-nadp-text"' "$WORK/response")" "126| 1 data-editor=\"radek\" 1 data-editor=\"texty\" |0|1"
S6420_STATUS=$(s6420_send)
expect "4.0.7 texts: the form sent back unchanged writes nothing – no draft, the same build, no row in the change log" "$S6420_STATUS|$(s6420_state)|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'pages' AND idp > $S6420_ROWS")" "302|$S6420_BEFORE|0"

s6420_open; s6420_send 'texty[prvni.html]=One
two

Three' 'texty[tlac0.text]=Changed 0' 'texty[tlac119.text]=Changed 119' > /dev/null
expect "4.0.7 texts: Save draft – typed lines are paragraphs, the site keeps the published build, the draft has its author" \
  "$(s6420_text stavba_koncept 1 html)|$(s6420_text stavba_koncept 4 text)|$(s6420_text stavba_koncept 123 text)|$(s6420_text stavba 1 html)|$(curl -s "$B/s6420" | grep -c 'First paragraph')" \
  "<p>One<br>two</p>\\n<p>Three</p>|Changed 0|Changed 119|<p>First paragraph.</p>|1"
expect "4.0.7 texts: formatting, a no-break space, a token and a link nobody touched are the same" \
  "$(s6420_text stavba_koncept 0 text)|$(s6420_text stavba_koncept 2 html)|$(s6420_text stavba_koncept 4 odkaz)" 'Our work<mark>.</mark>|<p>Call <a href="/kontakt">us</a> v&nbsp;Praze {{fact.years}}</p>|/kontakt'
s6420_open
expect "4.0.7 texts: other unpublished changes are announced, also next to Publish; the preview shows the draft" \
  "$(grep -c 'class="hlaska hlaska-varovani"' "$WORK/response")|$(sed -n '/class="texty-ulozit"/,/<\/div>/p' "$WORK/response" | grep -c 'class="napoveda"')|$(grep -c 'href="/s6420?build=koncept"' "$WORK/response")" "1|1|1"

# more than 100 edited elements at once
S6420_MANY=(); for S6420_I in $(seq 0 119); do S6420_MANY+=("texty[tlac$S6420_I.text]=Many $S6420_I"); done
s6420_send "${S6420_MANY[@]}" > /dev/null
expect "4.0.7 texts: 120 edited elements in one save are all written" "$(sq "SELECT (LENGTH(stavba_koncept) - LENGTH(REPLACE(stavba_koncept, '\"Many ', ''))) / 6 FROM ka_stranky WHERE ids = $S6420_P" | cut -d. -f1)" 120

# a text the element cannot hold: nothing is saved and the typed text stays
s6420_open; S6420_BEFORE=$(s6420_state); S6420_STATUS=$(s6420_send 'texty[tlac1.text]=under <5 kg' 'texty[tlac2.text]=Good one')
expect "4.0.7 texts: a text that would be cut is refused at its field, nothing is saved and what was typed stays in the form" \
  "$S6420_STATUS|$(s6420_state)|$(grep -c 'id="text-tlac1-text-chyba"' "$WORK/response")|$(grep -c 'value="under &lt;5 kg"' "$WORK/response")|$(grep -c 'value="Good one"' "$WORK/response")|$(grep -c 'data-unsaved-changed' "$WORK/response")|$(grep -c 'href="#text-tlac1-text-pole"' "$WORK/response")|$(grep -c 'id="text-tlac1-text-pole"' "$WORK/response")" "200|$S6420_BEFORE|1|1|1|1|1|1"

# someone else saves the draft while the form is open
s6420_open
sq "UPDATE ka_stranky SET stavba_koncept = REPLACE(REPLACE(REPLACE(stavba_koncept, 'Many 5\"', 'Theirs 5\"'), 'Many 6\"', 'Theirs 6\"'), '\"tlac7\"', '\"other7\"') WHERE ids = $S6420_P" > /dev/null; S6420_BEFORE=$(s6420_state)
s6420_send 'texty[tlac5.text]=Mine 5' 'texty[tlac7.text]=Mine 7' 'texty[tlac8.text]=Mine 8' 'publikovat=1' > /dev/null; cp "$WORK/response" "$WORK/s6420-form"
expect "4.0.7 texts: a conflict saves and publishes nothing; typed texts stay, the other ones are the newer ones, a text both changed shows theirs, one without a place is given back" \
  "$(s6420_state)|$(grep -c 'value="Mine 5"' "$WORK/response")|$(grep -c 'value="Mine 8"' "$WORK/response")|$(grep -c 'value="Theirs 6"' "$WORK/response")|$(sed -n '/id="text-tlac5-text-nyni"/p' "$WORK/response" | grep -c 'Theirs 5')|$(grep -c '<blockquote class="texty-nyni">Mine 7' "$WORK/response")|$(sq "SELECT stavba LIKE '%Mine%' FROM ka_stranky WHERE ids = $S6420_P")" \
  "$S6420_BEFORE|1|1|1|1|1|0"
s6420_send > /dev/null
expect "4.0.7 texts: saved again after the conflict – mine and theirs are both in the draft" "$(s6420_text stavba_koncept 9 text)|$(s6420_text stavba_koncept 10 text)|$(s6420_text stavba_koncept 12 text)" "Mine 5|Theirs 6|Mine 8"
s6420_open; S6420_BEFORE=$(s6420_state); s6420_send 'texty[tlac8.text]=No version' 'verze=' > /dev/null
expect "4.0.7 texts: a form without its version never overwrites the draft" "$(s6420_state)" "$S6420_BEFORE"

# a role that does not publish
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat) VALUES ('s6420', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")', 'Writer S6420', 's6420@example.com', 'en', 0, '$(site_time)', '$(site_time)', 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's6420'; DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
S6420_JAR="$WORK/jar-s6420"; rm -f "$S6420_JAR"
curl -s -c "$S6420_JAR" -o "$WORK/response" "$B/admin.php"; curl -s -b "$S6420_JAR" -c "$S6420_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s6420 --data-urlencode "password=$PASSWORD"
s6420_open; S6420_BUTTON=$(grep -c 'name="publikovat"' "$WORK/response" || true); s6420_send 'texty[tlac9.text]=Writer 9' 'publikovat=1' > /dev/null
expect "4.0.7 texts: who may not publish has no Publish button and a forged one only saves the draft" "$S6420_BUTTON|$(s6420_text stavba_koncept 13 text)|$(s6420_text stavba 13 text)" "0|Writer 9|Button 9"
sq "DELETE FROM ka_uzivatele_prava WHERE fk_id_user = (SELECT idu FROM ka_uzivatele WHERE user = 's6420' ) AND ident_modulu = 'pages'" > /dev/null
s6420_open; expect "4.0.7 texts: without the section Pages there is no form" "$(grep -c 'texty-stranky' "$WORK/response" || true)" 0
S6420_JAR=

# publishing: the site, the history and the change log as from the builder
s6420_open; S6420_LOG=$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'pages' AND akce = 'build published' AND popis = 'Texts S6420'"); S6420_REV=$(sq "SELECT COUNT(*) FROM ka_stavba_revize WHERE cast IS NULL AND ids = $S6420_P")
s6420_send 'texty[nadp.text]=Our <strong>new</strong> work<mark>.</mark>' 'texty[tlac0.text]=' 'publikovat=1' > /dev/null
expect "4.0.7 texts: Save and publish puts the draft on the site, the previous build to the versions and one row to the change log; an emptied text stays empty" \
  "$(curl -s "$B/s6420" | grep -c 'Our <strong>new</strong> work<mark>.</mark>')|$(s6420_text stavba 4 text)|$(sq "SELECT stavba_koncept IS NULL FROM ka_stranky WHERE ids = $S6420_P")|$(( $(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'pages' AND akce = 'build published' AND popis = 'Texts S6420'") - S6420_LOG ))|$(( $(sq "SELECT COUNT(*) FROM ka_stavba_revize WHERE cast IS NULL AND ids = $S6420_P") - S6420_REV ))" "1||1|1|1"
S6420_STATUS=$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' -X POST "$S6420_URL" -d 'texty[tlac1.text]=No token' -d "verze=x")
expect "4.0.7 texts: a POST without the form token changes nothing" "$([ "$S6420_STATUS" = 200 ] && echo accepted || echo refused)|$(sq "SELECT stavba_koncept IS NULL FROM ka_stranky WHERE ids = $S6420_P")" "refused|1"

# where it is offered, and where it is not
expect "4.0.7 texts: the builder's notice offers the texts first; a site part does not" \
  "$(curl -s -b "$JAR" "$B/admin.php?module=pages&action=builder&id=$S6420_P" | sed -n '/class="st-uzky"/,/<\/div>/p' | grep -o 'href="[^"]*action=[a-z]*' | sed 's/.*action=//' | tr '\n' ' ')|$(curl -s -b "$JAR" "$B/admin.php?module=parts&action=builder&type=hlavicka" | sed -n '/class="st-uzky"/,/<\/div>/p' | grep -c 'action=texts' || true)" "texts edit |0"
expect "4.0.7 texts: the list and the settings offer it for a built page only" \
  "$(curl -s -b "$JAR" "$B/admin.php?module=pages&search=S6420" | grep -o 'action=texts&amp;id=[0-9]*' | tr '\n' ' ')|$(curl -s -b "$JAR" "$B/admin.php?module=pages&action=edit&id=$S6420_P" | grep -c 'action=texts')|$(curl -s -b "$JAR" "$B/admin.php?module=pages&action=edit&id=$S6420_T" | grep -c 'action=texts' || true)" "action=texts&amp;id=$S6420_P |1|0"
S6420_PLAIN=$(curl -s -b "$JAR" -o /dev/null -w '%{redirect_url}' "$B/admin.php?module=pages&action=texts&id=$S6420_T")
sq "UPDATE ka_stranky SET smazano = '$(site_time)' WHERE ids = $S6420_P" > /dev/null
expect "4.0.7 texts: a text page leads to its form, a page in the trash does not exist" "${S6420_PLAIN#*admin.php?}|$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$S6420_URL")" "module=pages&action=edit&id=$S6420_T|404"
sq "DELETE FROM ka_stavba_revize WHERE ids = $S6420_P; DELETE FROM ka_stranky WHERE seo_link LIKE 's6420%'; DELETE FROM ka_uzivatele WHERE user = 's6420'" > /dev/null
rm -f "$WORK/s6420-form" "$WORK/s6420-post"
