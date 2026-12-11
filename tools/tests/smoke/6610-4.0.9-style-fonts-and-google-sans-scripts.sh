echo "== 4.0.9 Site appearance: a style is current only when it changes no font; Google Sans says which languages it lacks"
M6610_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
M6610_LANG=$(sq "SELECT jazyk FROM ka_uzivatele WHERE idu = $M6610_ADMIN")
M6610_DRAFT=$(sq "SELECT COUNT(*) FROM ka_nastaveni WHERE promenna = 'look_draft'")
sq "DROP TABLE IF EXISTS ka_m6610_set; CREATE TABLE ka_m6610_set AS SELECT * FROM ka_nastaveni WHERE promenna = 'look_draft';
  UPDATE ka_uzivatele SET jazyk = 'en' WHERE idu = $M6610_ADMIN" > /dev/null
m6610_draft() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('look_draft', '{\"design_system\":{\"barvy\":{\"primarni\":\"#2b5be3\",\"sekundarni\":\"#0f766e\"},\"pismo_titulky\":\"$1\",\"pismo_text\":\"$2\"}}')" > /dev/null; }
m6610_n() { grep -oF -- "$1" "$WORK/response" | wc -l | tr -d " "; } # how many times the text, as written, is on the page

# a site from before 4.0.8: the Business colours with the system font – the Business style would switch it to Google Sans
m6610_draft moderni moderni
check "4.0.9 F4: Site appearance opens for a site with the Business colours and the system font" 200 "/admin.php?module=appearance" 'data-predvolba'
expect "4.0.9 F4: … the Business style says current colours and that clicking it changes the fonts to Google Sans – never plain current" \
  "$(m6610_n '>current colours<')|$(m6610_n 'Clicking it changes the fonts to Google Sans.')|$(m6610_n '>current<')" "1|1|0"
expect "4.0.9 F1: … under the font choice it says which languages Google Sans has and that Chinese, Japanese, Korean and Hindi use the device font" \
  "$(m6610_n "Google Sans has Latin, Vietnamese, Cyrillic, Greek, Hebrew and Arabic letters; Chinese, Japanese, Korean and Hindi are shown in the device&#039;s own font.")" "1"

# only the text font differs: the note names just that one
m6610_draft google-sans moderni
check "4.0.9 F4: with Google Sans headings and system text" 200 "/admin.php?module=appearance" 'data-predvolba'
expect "4.0.9 F4: … the note names only the text font" \
  "$(m6610_n '>current colours<')|$(m6610_n 'Clicking it changes the text font to Google Sans.')|$(m6610_n 'Clicking it changes the fonts')" "1|1|0"

# a new site: the style's own fonts – plain current, no note
m6610_draft google-sans google-sans
check "4.0.9 F4: with the Business style's own fonts" 200 "/admin.php?module=appearance" 'data-predvolba'
expect "4.0.9 F4: … the style is plain current, without a note" \
  "$(m6610_n '>current<')|$(m6610_n '>current colours<')|$(m6610_n 'Clicking it changes')" "1|0|0"

sq "DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'; INSERT INTO ka_nastaveni SELECT * FROM ka_m6610_set; DROP TABLE ka_m6610_set;
  UPDATE ka_uzivatele SET jazyk = '$M6610_LANG' WHERE idu = $M6610_ADMIN" > /dev/null
expect "4.0.9: the draft look and the admin's language are as before" "$(sq "SELECT COUNT(*) FROM ka_nastaveni WHERE promenna = 'look_draft'")|$(sq "SELECT jazyk FROM ka_uzivatele WHERE idu = $M6610_ADMIN")" "$M6610_DRAFT|$M6610_LANG"
