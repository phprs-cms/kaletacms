echo "== 4.6.0: a request to Claude starts at a row or with a typed text, and a refused one comes back whole"
S7700_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno) VALUES ('s7700-writer', '$S7700_HASH', 'Writer S7700', '', 'en', 0, '$(site_time)', '$(site_time)'), ('s7700-pages', '$S7700_HASH', 'Pages S7700', '', 'en', 1, '$(site_time)', '$(site_time)');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN (SELECT 'news' AS ident UNION SELECT 'requests') m WHERE user = 's7700-writer'; INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's7700-pages'" > /dev/null
S7700_WRITER=$(login_jar s7700-writer); S7700_PAGES=$(login_jar s7700-pages); S7700_ME=$(user_id s7700-writer)
S7700_LANG=$(sq "SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'" > /dev/null
S7700_PAGE=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('s7700', 'S7700 <b>Prices</b> & more', '<p>x</p>', 1, 0); SELECT LAST_INSERT_ID()")
S7700_TRASHED=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, smazano) VALUES ('s7700-trash', 'S7700 thrown away', '', 0, 0, '$(site_time)'); SELECT LAST_INSERT_ID()")
# the oldest news item is not among the 100 the form lists
s7700_news() { sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, datum, visible, autor, tema) SELECT '$1', '$2', '', '', '2001-01-01 10:00:00', 1, $3, MIN(idt) FROM ka_kategorie; SELECT LAST_INSERT_ID()"; }
S7700_NEWS=$(s7700_news s7700-old 'S7700 old news' 1); S7700_OWN=$(s7700_news s7700-own 'S7700 own news' "$S7700_ME")
S7700_COL=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7700 cars', 's7700-cars', '[]', 1); SELECT LAST_INSERT_ID()"); S7700_ITEM=$(sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, datum) VALUES ($S7700_COL, 'S7700 van', 's7700-van', '{}', 1, '$(site_time)'); SELECT LAST_INSERT_ID()")
s7700_about() { grep -o 'id="req-about-name"[^>]*>[^<]*<strong>.*</strong>' "$WORK/response" | sed 's/^id="req-about-name"//;s/<bdi>//;s/<\/bdi>//;s/>[^<]*<strong>/|/;s/<\/strong>//' ; } # " hidden|" or "|name"
s7700_chosen() { { grep -o '<option value="[^"]*" selected' "$WORK/response" || true; } | sed 's/.*value="//;s/".*//' | tr '\n' ' ' | sed 's/ $//'; }
s7700_form() { admin_page_as "module=requests&action=new&about=$1" "${2:-$JAR}"; }

expect "4.6.0 about a page: named above the text and escaped, chosen in the list" "$(s7700_form "page:$S7700_PAGE")$(s7700_about)|$(s7700_chosen)" "200|S7700 &lt;b&gt;Prices&lt;/b&gt; &amp; more|page:$S7700_PAGE"
expect "4.6.0 about an old news item: in the list once, though it is not one of the newest" "$(s7700_form "news:$S7700_NEWS")$(s7700_about)|$(s7700_chosen)|$(grep -o "value=\"news:$S7700_NEWS\"" "$WORK/response" | wc -l | tr -d ' ')" "200|S7700 old news|news:$S7700_NEWS|1"
expect "4.6.0 about a collection item" "$(s7700_form "item:$S7700_ITEM")$(s7700_about)|$(s7700_chosen)" "200|S7700 cars – S7700 van|item:$S7700_ITEM"
for S7700_BAD in "page:$S7700_TRASHED" page:99999999 news:0 item:x "page:$S7700_PAGE%20OR%201" 'https://example.cz/%3Cb%3E' '%2Fcontact'; do
  expect "4.6.0 about $S7700_BAD: the plain form, nothing said" "$(s7700_form "$S7700_BAD")$(s7700_about)|$(s7700_chosen)|$(response_has 'thrown away')$(response_has 'class="hlaska hlaska-chyba')" "200 hidden|||00"
done
expect "4.6.0 rights: a news author starts a request about their own item, a colleague's is the plain form, and so is a page without the Pages section" \
  "$(s7700_form "news:$S7700_OWN" "$S7700_WRITER")$(s7700_about)|$(s7700_form "news:$S7700_NEWS" "$S7700_WRITER")$(s7700_about)$(s7700_chosen)|$(s7700_form "page:$S7700_PAGE" "$S7700_WRITER")$(s7700_about)$(s7700_chosen)" "200|S7700 own news|200 hidden||200 hidden|"

# a text from the search window: the form shows it and saves nothing
S7700_ROWS=$(sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_requests), '|', (SELECT COUNT(*) FROM ka_protokol))")
admin_page "module=requests&action=new" > /dev/null; S7700_T=$(csrf)
S7700_CODE=$(curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?module=requests&action=new" -d "_csrf=$S7700_T" --data-urlencode 'text=S7700 </textarea><b>new</b> photo & "footer"')
expect "4.6.0 a typed text: in the form, escaped, no redirect, nothing saved or logged" "$S7700_CODE|$(response_has_text 'S7700 &lt;/textarea&gt;&lt;b&gt;new&lt;/b&gt; photo &amp; &quot;footer&quot;</textarea>')|$(sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_requests), '|', (SELECT COUNT(*) FROM ka_protokol))")" "200||1|$S7700_ROWS"
expect "4.6.0 a typed text without the form token is refused" "$(curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=requests&action=new" --data-urlencode 'text=S7700 forged')|$(response_has 'S7700 forged')" "400|0"
admin_page "module=requests&action=new&text=S7700address" > /dev/null; expect "4.6.0 a text in the address is not read" "$(response_has 'S7700address')" "0"

# a refused save keeps everything; an empty title is the first sentence
s7700_save() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?module=requests&action=save" -F "_csrf=$S7700_T" "$@"; }
printf 'MZ not a document' > "$WORK/s7700.exe"
expect "4.6.0 refused: a bad attachment – title, text, record and address stay, the reason and the files are said, no redirect" \
  "$(s7700_save -F 'title=S7700 "T"' -F 'text=S7700 <i>kept</i> text' -F "about=news:$S7700_NEWS" -F 'about_url=' -F "prilohy[]=@$WORK/s7700.exe")|$(response_has_text 'value="S7700 &quot;T&quot;"')$(response_has_text 'S7700 &lt;i&gt;kept&lt;/i&gt; text</textarea>')|$(s7700_chosen)|$(response_has_text 'The attachment s7700.exe could not be saved')$(response_has_text 'choose them again')|$(sq "SELECT COUNT(*) FROM ka_requests WHERE title LIKE 'S7700%'")" "200||11|news:$S7700_NEWS|11|0"
expect "4.6.0 refused: no text – the title and the pasted address stay" "$(s7700_save -F 'title=S7700 title' -F 'text= ' -F 'about=' -F 'about_url=/s7700')|$(response_has_text 'value="S7700 title"')$(response_has_text 'value="/s7700"')$(s7700_about)|$(response_has_text 'Write what should change.')" "200||11|/s7700|1"
expect "4.6.0 refused from the dashboard box: the text is in the form" "$(s7700_save -F from=dashboard -F 'text=S7700 from the box' -F "prilohy[]=@$WORK/s7700.exe")|$(response_has_text 'S7700 from the box</textarea>')$(response_has_text 'The attachment s7700.exe')" "200||11"
expect "4.6.0 refused: only non-breaking spaces are no text" "$(s7700_save -F 'title=' -F "text=$(printf '\302\240\302\240')")|$(response_has_text 'Write what should change.')$(response_has_text 'Give the request a title.')" "200||10"
S7700_SCRUB=$(s7700_save -F 'title=' -F "text=$(printf 'S7700 ab\377cd kept')"); expect "4.6.0 a text with a broken character is saved, the character replaced" "${S7700_SCRUB%%|*}|$(sq "SELECT CONCAT(title, '|', text) FROM ka_requests WHERE title LIKE 'S7700 ab%'")" "302|S7700 ab?cd kept|S7700 ab?cd kept"
sq "DELETE FROM ka_requests WHERE title LIKE 'S7700 ab%'" > /dev/null
S7700_URL=$(s7700_save -F 'title=' -F 'text=S7700 change the hours on Monday. The rest stays as it is.' -F "about=page:$S7700_PAGE")
expect "4.6.0 saved without a title: the first sentence, the record, and the request itself opens" "$(sq "SELECT CONCAT(title, '|', about) FROM ka_requests WHERE title LIKE 'S7700%'")|${S7700_URL##*id=}" "S7700 change the hours on Monday.|page:$S7700_PAGE|$(sq "SELECT id FROM ka_requests WHERE title LIKE 'S7700%'")"
expect "4.6.0 the typed texts are in no log of the site" "$({ grep -rlE 'S7700 (from the box|.{0,12}kept|forged)' "$WORK/web/storage" "$WORK/server.log" 2>/dev/null || true; } | wc -l | tr -d ' ')$(sq "SELECT COUNT(*) FROM ka_protokol WHERE popis LIKE '%from the box%' OR popis LIKE '%kept%'")" "00"

# the rows: twice in the page (beside the action, in the menu), the same address and name; nothing in the trash
s7700_row() { { grep -o "<a class=\"[^\"]*zeptat-se\" href=\"/admin.php?module=requests&amp;action=new&amp;about=$1\" aria-label=\"[^\"]*\"" "$WORK/response" || true; } | sed 's/.*aria-label="//;s/"$//' | sort | uniq -c | sed 's/^ *//'; }
admin_page "module=pages&search=S7700" > /dev/null; expect "4.6.0 Pages: Ask Claude about the page" "$(s7700_row "page:$S7700_PAGE")" "2 Ask Claude about S7700 &lt;b&gt;Prices&lt;/b&gt; &amp; more"
admin_page "module=news&search=S7700" > /dev/null; expect "4.6.0 News: Ask Claude about the item" "$(s7700_row "news:$S7700_NEWS")" "2 Ask Claude about S7700 old news"
admin_page "module=collections&action=items&id=$S7700_COL" > /dev/null; expect "4.6.0 Collection items: Ask Claude about the item" "$(s7700_row "item:$S7700_ITEM")" "2 Ask Claude about S7700 van"
expect "4.6.0 the search window: its last row knows the way" "$(response_has 'data-paleta-ask="/admin.php?module=requests&amp;action=new"')" "1"
admin_page "module=pages&status=kos" > /dev/null; expect "4.6.0 the trash offers nothing" "$(response_has 'thrown away')$(response_has 'zeptat-se')" "10"
admin_page_as "module=pages" "$S7700_PAGES" > /dev/null; expect "4.6.0 rights: without the requests no row and no search window offers it" "$(response_has 'radek-vice-menu')$(response_has 'zeptat-se')$(response_has 'data-paleta-ask')" "100"
features -claude; admin_page "module=pages" > /dev/null; expect "4.6.0 the Claude feature off: neither" "$(response_has 'radek-vice-menu')$(response_has 'zeptat-se')$(response_has 'data-paleta-ask')" "100"; features +claude

sq "DELETE FROM ka_requests WHERE title LIKE 'S7700%'; DELETE FROM ka_stranky WHERE seo_link LIKE 's7700%'; DELETE FROM ka_novinky WHERE seo_link LIKE 's7700%'; DELETE FROM ka_kolekce_polozky WHERE idk = $S7700_COL; DELETE FROM ka_kolekce WHERE idk = $S7700_COL;
  DELETE p FROM ka_uzivatele_prava p JOIN ka_uzivatele u ON u.idu = p.fk_id_user WHERE u.user LIKE 's7700%'; DELETE FROM ka_uzivatele WHERE user LIKE 's7700%'; UPDATE ka_uzivatele SET jazyk = '$S7700_LANG' WHERE user = 'admin'" > /dev/null
