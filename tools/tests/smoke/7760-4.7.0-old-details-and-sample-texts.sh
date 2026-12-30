echo "== 4.7.0: Business details say where the old phone, e-mail or address still stands, and the dashboard says that sample texts are online"
S7760_KEYS="'company_phone', 'company_email', 'company_street', 'company_city', 'company_postcode'"
sq "DROP TABLE IF EXISTS ka_s7760_s, ka_s7760_p; CREATE TABLE ka_s7760_s AS SELECT * FROM ka_nastaveni WHERE promenna IN ($S7760_KEYS); CREATE TABLE ka_s7760_p AS SELECT ids, zobrazit FROM ka_stranky" > /dev/null
S7760_LANG=$(sq "SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'" > /dev/null
s7760_user() { sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, potvrzeno) VALUES ('$1', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")', '$1', '', 'en', $2, '$(site_time)');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN ($3) m WHERE user = '$1'" > /dev/null; login_jar "$1"; }
S7760_EDITOR=$(s7760_user s7760-editor 1 "SELECT 'pages' AS ident UNION SELECT 'business' UNION SELECT 'requests'"); S7760_SHOP=$(s7760_user s7760-shop 1 "SELECT 'news' AS ident UNION SELECT 'business'")
s7760_build() { printf '{"v":1,"deti":[{"id":"%s","typ":"sekce","znacka":"section","deti":[{"id":"%st","typ":"text","znacka":"div","obsah":{"html":"%s"}}]}]}' "$1" "$1" "$2"; }
S7760_PAGE=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('s7760-contact', 'S7760 Contact <b>', '', 1, 0, '$(s7760_build s7760a '<p>Call +420 577 123 456 or write to Info@s7760.example.com.</p>')'); SELECT LAST_INSERT_ID()")
S7760_LINK=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('s7760-link', 'S7760 Only a link', '<p><a href=\"tel:00420577123456\">Call us</a></p>', 1, 0); SELECT LAST_INSERT_ID()")
sq "SET sql_mode = ''; INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('s7760-other', 'S7760 Other number', '<p>Account 19-577123456/0800, item 1577123456, abroad +421 577 123 456</p>', 1, 0);
  INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, smazano) VALUES ('s7760-trash', 'S7760 In the trash', '<p>577 123 456</p>', 1, 0, '$(site_time)');
  INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible) SELECT 'S7760 Moved', 's7760-moved', '', '<p>Find us at Stará 7760/1<br>760 01 Vzorov, phone 577123456</p>', MIN(idt), 1, '$(site_time)', 1 FROM ka_kategorie;
  INSERT INTO ka_casti (typ, jazyk, varianta, nazev, stavba) VALUES ('paticka', '', 's7760', 'S7760 landing', '$(s7760_build s7760b '<p>577 123 456</p>')');
  INSERT INTO ka_popupy (nazev, stavba) VALUES ('S7760 pop-up', '$(s7760_build s7760c '<p>577 123 456</p>')'); INSERT INTO ka_komponenty (nazev, stavba) VALUES ('S7760 component', '$(s7760_build s7760d '<p>577 123 456</p>')')" > /dev/null
# s7760_save <jar> <field=value>…: Save settings with these fields and the screen after it
s7760_save() { local jar="$1" a=() f; shift; for f in "$@"; do a+=(--data-urlencode "$f"); done; admin_page_as "module=business" "$jar" > /dev/null
  curl -s -b "$jar" -c "$jar" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=business&action=save" -d "_csrf=$(csrf)" -d tab=company "${a[@]}" > /dev/null; admin_page_as "module=business" "$jar" > /dev/null; }
s7760_set() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_phone', '+420 577 123 456'), ('company_email', 'info@s7760.example.com'), ('company_street', 'Stará 7760/1'), ('company_city', 'Vzorov'), ('company_postcode', '760 01')" > /dev/null; }
# the places of the message: the names of its links in their order, S7760 only
s7760_places() { php -r 'preg_match("#<section class=\"hlaska[^>]*stare-udaje.*?</section>#s", (string) file_get_contents($argv[1]), $m); preg_match_all("#<li><a href=\"([^\"]*)\">([^<]*)</a>#", $m[0] ?? "", $l); echo $m === [] ? "none" : implode("|", $l[2]);' -- "$WORK/response"; }

s7760_set; s7760_save "$JAR" 'company_phone=+420 577 999 999'
expect "4.7.0 a new phone: every place with the old one, however it is written, also only in a link; no longer number, no other country, no trash" "$(s7760_places)" \
  "Page: S7760 Contact &lt;b&gt;|Page: S7760 Only a link|News item: S7760 Moved|Site part: Footer – S7760 landing|Pop-up: S7760 pop-up|Component: S7760 component"
expect "4.7.0 … the message says the old number, leads to the places and stands before the form of the details" \
  "$(response_has_text 'The old phone number +420 577 123 456 is still written in the texts of the website. Places: 6')|$(response_has_text "module=pages&amp;action=builder&amp;id=$S7760_PAGE\"")$(response_has_text "module=pages&amp;action=edit&amp;id=$S7760_LINK\"")$(response_has_text 'module=parts&amp;action=builder&amp;type=paticka&amp;language=&amp;variant=s7760"')|$(php -r '$h = (string) file_get_contents($argv[1]); echo (int) (strpos($h, "stare-udaje") < strpos($h, "<form class=\"formular\""));' -- "$WORK/response")" "1|111|1"
S7760_CSRF=$(csrf); S7760_TEXT=$(php -r 'preg_match("#<textarea name=\"text\" hidden>\n?(.*?)</textarea>#s", (string) file_get_contents($argv[1]), $m); echo html_entity_decode($m[1] ?? "", ENT_QUOTES);' -- "$WORK/response")
admin_page "module=business" > /dev/null; expect "4.7.0 … once: the next visit says nothing" "$(s7760_places)" "none"
S7760_REQUESTS=$(sq "SELECT COUNT(*) FROM ka_requests")
expect "4.7.0 Ask Claude to correct it: a new request with the text, nothing saved, nothing in the address" \
  "$(curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?module=requests&action=new" -d "_csrf=$S7760_CSRF" --data-urlencode "text=$S7760_TEXT")|$(response_has_text 'change the old phone number +420 577 123 456 to +420 577 999 999.')$(response_has_text '- Page: S7760 Contact &lt;b&gt;')$(response_has_text '- Component: S7760 component')|$(( $(sq "SELECT COUNT(*) FROM ka_requests") - S7760_REQUESTS ))" "200||111|0"
expect "4.7.0 … no page was changed" "$(sq "SELECT COUNT(*) FROM ka_stranky WHERE seo_link = 's7760-contact' AND stavba LIKE '%+420 577 123 456%' AND stavba_koncept IS NULL")" "1"

s7760_save "$JAR" 'company_phone=577 999 999'; expect "4.7.0 the same number written another way: nothing" "$(s7760_places)" "none"
s7760_save "$JAR" 'company_phone=+420 577 000 111'; expect "4.7.0 an old number found nowhere: nothing" "$(s7760_places)" "none"
s7760_set; s7760_save "$JAR" 'company_name=S7760 Ltd'; expect "4.7.0 no phone, e-mail or address changed: nothing" "$(s7760_places)" "none"
s7760_save "$JAR" 'company_email=not an address'; expect "4.7.0 a refused value changed nothing" "$(s7760_places)" "none"
s7760_save "$JAR" 'company_email=new@s7760.example.com'; expect "4.7.0 a new e-mail, any case" "$(s7760_places)|$(response_has_text 'The old e-mail info@s7760.example.com is still written')" "Page: S7760 Contact &lt;b&gt;|1"
S7760_FORM=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('s7760-form', 'S7760 Form', '', 1, 0, '{\"v\":1,\"deti\":[{\"id\":\"s7760f\",\"typ\":\"formular\",\"znacka\":\"form\",\"obsah\":{\"prijemce\":\"info@s7760.example.com\"}},{\"id\":\"s7760g\",\"typ\":\"tlacitko\",\"znacka\":\"a\",\"obsah\":{\"text\":\"WhatsApp\",\"odkaz\":\"https://wa.me/420577123456\"}}]}'); SELECT LAST_INSERT_ID()")
s7760_set; s7760_save "$JAR" 'company_email=new@s7760.example.com'; expect "4.7.0 who gets the enquiries of a form is not a text of the website" "$(s7760_places)" "Page: S7760 Contact &lt;b&gt;"
sq "UPDATE ka_nastaveni SET hodnota = '577 123 456' WHERE promenna = 'company_phone'" > /dev/null; s7760_save "$JAR" 'company_phone=577 123 456 / 602 111 222'; expect "4.7.0 a second number added: the first is not old" "$(s7760_places)" "none"
s7760_save "$JAR" 'company_phone=602 111 222'; expect "4.7.0 … the first one removed: only it is old, also in a WhatsApp link with the country code; without a code in the details any country may be meant" \
  "$(s7760_places)|$(response_has_text 'The old phone number 577 123 456 is still written')" \
  "Page: S7760 Contact &lt;b&gt;|Page: S7760 Only a link|Page: S7760 Other number|Page: S7760 Form|News item: S7760 Moved|Site part: Footer – S7760 landing|Pop-up: S7760 pop-up|Component: S7760 component|1"
sq "DELETE FROM ka_stranky WHERE ids = $S7760_FORM" > /dev/null
s7760_set; s7760_save "$JAR" 'company_street=Nová 5' 'company_city=Jinov' 'company_postcode=100 00'; expect "4.7.0 a new address, one message for all of it" "$(s7760_places)|$(response_has_text 'The old address (Stará 7760/1, 760 01 Vzorov) is still written')" "News item: S7760 Moved|1"
s7760_set; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=save" -d "_csrf=forged" -d company_phone=577000222; admin_page "module=business" > /dev/null
expect "4.7.0 without the form token nothing is saved and nothing is said" "$(s7760_places)|$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_phone'")" "none|+420 577 123 456"

# rights: names only of what the person may open; the button only for whoever writes requests
s7760_save "$S7760_EDITOR" 'company_phone=+420 577 999 999'
expect "4.7.0 an editor with Pages: the two pages, the other four places as a number without their names, and the button" "$(s7760_places)|$(response_has_text 'Places in sections you cannot open: 4')|$(response_has 'S7760 Moved\|S7760 landing\|S7760 pop-up')|$(response_has_text 'Ask Claude to correct it')" "Page: S7760 Contact &lt;b&gt;|Page: S7760 Only a link|1|0|1"
s7760_set; s7760_save "$S7760_SHOP" 'company_phone=+420 577 999 999'
expect "4.7.0 an editor without Pages and Requests: no page by its name, no button" "$(s7760_places)|$(response_has_text 'Places in sections you cannot open: 5')|$(response_has 'S7760 Contact')|$(response_has_text 'Ask Claude to correct it')" "News item: S7760 Moved|1|0|0"

# what visitors do not see is named with its state
sq "UPDATE ka_stranky SET zobrazit = 0 WHERE ids = $S7760_LINK; UPDATE ka_novinky SET visible = 0 WHERE seo_link = 's7760-moved';
  INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible) SELECT 'S7760 Later', 's7760-later', '', '<p>577 123 456</p>', MIN(idt), 1, '$(site_time '+3 days')', 1 FROM ka_kategorie" > /dev/null
s7760_set; s7760_save "$JAR" 'company_phone=+420 577 999 999'
expect "4.7.0 a hidden page, a draft and a scheduled news item say so; what is on the site has no state" "$(s7760_places | tr '|' '\n' | sed -n 1,4p | tr '\n' '|')$(response_has_text '- News item: S7760 Moved – draft')" \
  "Page: S7760 Contact &lt;b&gt;|Page: S7760 Only a link – hidden|News item: S7760 Moved – draft|News item: S7760 Later – scheduled|1"
sq "DELETE FROM ka_novinky WHERE seo_link = 's7760-later'; UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7760_LINK; UPDATE ka_novinky SET visible = 1 WHERE seo_link = 's7760-moved'" > /dev/null

# more than fifty places
s7760_set; sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) SELECT CONCAT('s7760-many-', n), CONCAT('S7760 many ', n), '<p>577 123 456</p>', 1, 0 FROM (WITH RECURSIVE s (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM s WHERE n < 55) SELECT n FROM s) q" > /dev/null
s7760_save "$JAR" 'company_phone=+420 577 999 999'; expect "4.7.0 at most fifty places, five in view, then and more" "$(s7760_places | tr '|' '\n' | grep -c .)|$(response_has_text '<summary>Show 45 more</summary>')$(response_has_text '<p>and more</p>')$(response_has_text 'Places: 50+')" "50|111"
sq "DELETE FROM ka_stranky WHERE seo_link LIKE 's7760-many-%'" > /dev/null

# --- the dashboard: pages with sample texts ---
sq "UPDATE ka_stranky SET zobrazit = 0" > /dev/null
s7760_row() { admin_page_as "" "${1:-$JAR}" > /dev/null; php -r 'preg_match("#data-kind=\"samples\".*?</li>#s", (string) file_get_contents($argv[1]), $m); preg_match("#<strong>(\d+)</strong>#", $m[0] ?? "", $n); echo $m === [] ? "none" : $n[1] . (str_contains($m[0], "module=pages&amp;status=sample") ? " leads" : "");' -- "$WORK/response"; }
S7760_CACHE="$WORK/web/storage/cache/sample-pages.json"
expect "4.7.0 samples: no visible page has any – no row" "$(s7760_row)" "none"
S7760_SAMPLE=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('s7760-sample', 'S7760 Sample', '<p>Call us at [your phone number].</p>', 1, 0); SELECT LAST_INSERT_ID()")
expect "4.7.0 samples: a visible page with a placeholder is a row right away, for an administrator and an editor with Pages; without Pages it is not" "$(s7760_row)|$(s7760_row "$S7760_EDITOR")|$(s7760_row "$S7760_SHOP")" "1 leads|1 leads|none"
admin_page "" > /dev/null; expect "4.7.0 samples: … and not everything is all right" "$(response_has 'class="pozornost-klid"')" "0"
admin_page_as "module=pages&status=sample" "$S7760_EDITOR" > /dev/null; expect "4.7.0 samples: the row leads to the list of those pages; the tab is there only while it is open" "$(response_has_text 'S7760 Sample')$(response_has_text 'S7760 Contact')$(response_has_text 'Sample texts')|$(admin_page "module=pages")$(response_has_text 'Sample texts')" "101|2000"
S7760_QUERIES=$(admin_queries ''); sq "UPDATE ka_stranky SET stavba = '$(s7760_build s7760e '<p>Call [your phone].</p>')' WHERE ids = $S7760_PAGE; UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7760_PAGE" > /dev/null
expect "4.7.0 samples: published and shown – counted at once; what was read is remembered, the next dashboard costs no more than before" "$(s7760_row)|$([ "$(admin_queries '')" -le "$S7760_QUERIES" ] && echo same)" "2 leads|same"
admin_page "module=pages&status=sample" > /dev/null; S7760_TELLS=$(response_has 'class="smltxt jen-pocitac">“Change the texts” lists the sample texts' || true)$(response_has '<a href="[^"]*action=texts' || true)$(response_has '<a class="jen-telefon" href="[^"]*action=texts' || true); admin_page "module=pages" > /dev/null
expect "4.7.0 samples: the tab says on a computer what to do and leads to the texts of a page there too, the list of all pages does not" "$S7760_TELLS|$(response_has 'lists the sample texts')$(response_has '<a href="[^"]*action=texts')$(response_has '<a class="jen-telefon" href="[^"]*action=texts')" "110|001"
sq "UPDATE ka_stranky SET stavba = '$(s7760_build s7760e '<p>Call 577 999 999.</p>')' WHERE ids = $S7760_PAGE" > /dev/null; expect "4.7.0 samples: written over – one left" "$(s7760_row)" "1 leads"
sq "UPDATE ka_stranky SET zobrazit = 0 WHERE ids = $S7760_SAMPLE" > /dev/null; S7760_HIDDEN=$(s7760_row); sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7760_SAMPLE" > /dev/null; S7760_SHOWN=$(s7760_row)
sq "UPDATE ka_stranky SET smazano = '$(site_time)' WHERE ids = $S7760_SAMPLE" > /dev/null; S7760_GONE=$(s7760_row); sq "UPDATE ka_stranky SET smazano = NULL WHERE ids = $S7760_SAMPLE" > /dev/null
expect "4.7.0 samples: hidden, shown, deleted, restored" "$S7760_HIDDEN|$S7760_SHOWN|$S7760_GONE|$(s7760_row)" "none|1 leads|none|1 leads"
printf 'broken' > "$S7760_CACHE"; S7760_BROKEN=$(s7760_row); rm -f "$S7760_CACHE"; expect "4.7.0 samples: a damaged or missing cache is only counted again" "$S7760_BROKEN|$(s7760_row)|$([ -s "$S7760_CACHE" ] && echo saved)" "1 leads|1 leads|saved"

sq "DELETE FROM ka_stranky WHERE seo_link LIKE 's7760-%'; DELETE FROM ka_novinky WHERE seo_link = 's7760-moved'; DELETE FROM ka_casti WHERE varianta = 's7760'; DELETE FROM ka_popupy WHERE nazev LIKE 'S7760%'; DELETE FROM ka_komponenty WHERE nazev LIKE 'S7760%';
  UPDATE ka_stranky s JOIN ka_s7760_p p ON p.ids = s.ids SET s.zobrazit = p.zobrazit; DELETE FROM ka_nastaveni WHERE promenna IN ($S7760_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_s7760_s; UPDATE ka_uzivatele SET jazyk = '$S7760_LANG' WHERE user = 'admin';
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7760-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7760-%'; DROP TABLE ka_s7760_s, ka_s7760_p" > /dev/null
rm -f "$S7760_CACHE" "$WORK"/web/storage/cache/stranky/*.html
