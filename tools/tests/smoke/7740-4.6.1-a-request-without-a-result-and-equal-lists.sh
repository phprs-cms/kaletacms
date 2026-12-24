echo "== 4.6.1: a request without a result is sent again with the reply or closed; the form offers only what a person may open; the lists look the same"
S7740_LANG=$(sq "SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'" > /dev/null
S7740_ADMIN=$(user_id admin); S7740_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +novinky
# s7740_new <title> <status> <sender of the last message> <minutes ago>
s7740_new() { sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) VALUES ('$(site_time '-1 day')', '$(site_time "-$4 minutes")', $S7740_ADMIN, 'S7740 $1', 'x', '$2', '$(site_time "-$4 minutes")'); SET @r = LAST_INSERT_ID();
  INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES (@r, 'claude', 'Claude', 'S7740 note', '$(site_time "-$(($4 + 1)) minutes")'); INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) SELECT @r, '$3', 'x', '', '$(site_time "-$4 minutes")' FROM DUAL WHERE '$3' <> 'claude'; SELECT @r"; }
s7740_post() { admin_page "module=requests&action=detail&id=$2" > /dev/null; curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=requests&action=$1" -d "_csrf=$(csrf)" -d "id=$2" "${@:3}"; }
s7740_person() { sq "SELECT COALESCE(GROUP_CONCAT(text ORDER BY id SEPARATOR ';'), '') FROM ka_request_messages WHERE request_id = $1 AND sender = 'person'"; }
s7740_mine() { admin_page "" > /dev/null; sed -n '/class="pozornost/,/<\/ul>/p' "$WORK/response" | grep -o '>S7740 [^<]*<' | tr -d '<>' | tr '\n' ',' ; }

S7740_NO=$(s7740_new declined declined claude 1); S7740_BACK=$(s7740_new undone declined undo 2); S7740_OK=$(s7740_new review "done" finished 90)
expect "4.6.1 waiting: ready for review stands above the newer declined and taken back ones" "$(boot_php 'foreach (Kaleta\Core\Requests::waiting($app->db(), '"$S7740_ADMIN"') as $r) { if (str_starts_with($r["title"], "S7740")) { echo $r["state"], " "; } }')" "review declined undone "
expect "4.6.1 dashboard: the second line of a request says what to do" "$(s7740_mine | grep -c 'S7740 review')$(response_has 'Check what Claude did · ')" "11"
for S7740_ID in "$S7740_NO" "$S7740_BACK"; do
  admin_page "module=requests&action=detail&id=$S7740_ID" > /dev/null
  expect "4.6.1 request $S7740_ID: the reply box sends it again, one button closes it, no tabs of the section, its whole title in the details" "$(response_has 'action="[^"]*action=again"')$(response_has_text '>Send to Claude again</button>')$(response_has_text '>Close the request</button>')$(response_has_text 'zalozky-hub')$(response_has '<dt>Title</dt><dd><bdi>S7740')" "11101"
done
s7740_post again "$S7740_BACK" --data-urlencode 'text=S7740 keep it <b>serious</b>'
expect "4.6.1 again: what was typed goes with it, in one step" "$(response_has_text 'Sent to Claude again with your reply.')|$(request_shown_state "$S7740_BACK")|$(s7740_person "$S7740_BACK")" "1|new|S7740 keep it <b>serious</b>"
s7740_post again "$S7740_BACK" --data-urlencode 'text=S7740 and one more thing'
expect "4.6.1 again: open already (sent in another tab) – the reply is added, not lost" "$(s7740_person "$S7740_BACK")" "S7740 keep it <b>serious</b>;S7740 and one more thing"
s7740_post reviewed "$S7740_NO"
expect "4.6.1 declined: closed, it waits nowhere, says so once and stays in the list" "$(response_has_text 'The request is closed.')|$(request_shown_state "$S7740_NO")|$(response_has_text '>Close the request</button>')$(response_has_text '>Send to Claude again</button>')|$(boot_php 'echo count(array_filter(Kaleta\Core\Requests::waiting($app->db(), '"$S7740_ADMIN"'), fn ($r) => $r["id"] === '"$S7740_NO"'));')" "1|declined|01|0"
s7740_post again "$S7740_NO" -d 'text='
expect "4.6.1 declined: sent again without a word" "$(response_has_text '>Sent to Claude again.')|$(request_shown_state "$S7740_NO")|$(s7740_person "$S7740_NO")" "1|new|"
s7740_post again "$S7740_OK" -d 'text='
expect "4.6.1 again: not for a request that waits for a review" "$(request_shown_state "$S7740_OK")" "review"
admin_page "module=requests" > /dev/null; S7740_TABS=$(response_has_text 'zalozky-hub'); admin_page "module=requests&action=new" > /dev/null
expect "4.6.1: the tabs of the section stand over the list, not over a new request" "$S7740_TABS$(response_has_text 'zalozky-hub')" "10"

# the field "It is about": the sections of the person, and for a news author their own items
S7740_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno) VALUES ('s7740-office', '$S7740_HASH', 'Office S7740', '', 'en', 1, '$(site_time)', '$(site_time)'), ('s7740-writer', '$S7740_HASH', 'Writer S7740', '', 'en', 0, '$(site_time)', '$(site_time)');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN (SELECT 'pages' AS ident UNION SELECT 'requests') m WHERE user = 's7740-office'; INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN (SELECT 'news' AS ident UNION SELECT 'requests') m WHERE user = 's7740-writer'" > /dev/null
S7740_WRITER=$(user_id s7740-writer)
S7740_PAGE=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('s7740', 'S7740 page', 'x', 1, 0); SELECT LAST_INSERT_ID()")
s7740_news() { sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, datum, visible, autor, tema) SELECT '$1', '$2', '', '', '$(site_time)', $4, $3, MIN(idt) FROM ka_kategorie; SELECT LAST_INSERT_ID()"; }
S7740_SECRET=$(s7740_news s7740-a 'S7740 secret draft' "$S7740_ADMIN" 0); S7740_OWN=$(s7740_news s7740-b 'S7740 own draft' "$S7740_WRITER" 0)
S7740_COL=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7740 cars', 's7740-cars', '[]', 1); SELECT LAST_INSERT_ID()"); S7740_ITEM=$(sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, datum) VALUES ($S7740_COL, 'S7740 van', 's7740-van', '{}', 1, '$(site_time)'); SELECT LAST_INSERT_ID()")
s7740_offer() { admin_page_as "module=requests&action=new" "$1" > /dev/null; echo "$(response_has "value=\"page:$S7740_PAGE\"")$(response_has "value=\"news:$S7740_SECRET\"")$(response_has "value=\"news:$S7740_OWN\"")$(response_has "value=\"item:$S7740_ITEM\"")$(response_has 'secret draft')"; }
expect "4.6.1 It is about: an administrator sees all, an editor of pages only pages, a news author only their own news" "$(s7740_offer "$JAR")|$(s7740_offer "$(login_jar s7740-office)")|$(s7740_offer "$(login_jar s7740-writer)")" "11111|10000|00100"

# the same controls in the lists
s7740_filter() { admin_page "$1" > /dev/null; { grep -o '<button[^>]*>Filter</button>' "$WORK/response" || true; } | sort -u | tr '\n' ' '; }
for S7740_Q in module=pages module=news module=enquiries "module=collections&action=items&id=$S7740_COL" module=redirects module=changelog; do
  expect "4.6.1 lists: Filter is a secondary button ($S7740_Q)" "$(s7740_filter "$S7740_Q")" '<button class="navigace" type="submit">Filter</button> '
done
expect "4.6.1 collection items: View, as in News" "$(admin_page "module=collections&action=items&id=$S7740_COL")$(response_has_text '>View</a>')$(response_has_text '>Show</a>')" "20010"
s7740_tabs() { admin_page_as "module=news" "$1" > /dev/null; grep -o '<a [^>]*status=[a-z]*"[^>]*>[^<]*([0-9]*)</a>\|<a [^>]*>All ([0-9]*)</a>' "$WORK/response" | sed 's/<[^>]*>//g' | grep -v Trash | tr '\n' ' '; }
expect "4.6.1 News: every tab has its count, for an author of their own items" "$(s7740_tabs "$(login_jar s7740-writer)")" "All (1) Published (0) Scheduled (0) Drafts (1) "

sq "DELETE FROM ka_requests WHERE title LIKE 'S7740%'; DELETE FROM ka_request_messages WHERE request_id IN ($S7740_NO, $S7740_BACK, $S7740_OK); DELETE FROM ka_stranky WHERE seo_link = 's7740'; DELETE FROM ka_novinky WHERE seo_link LIKE 's7740-%'; DELETE FROM ka_kolekce_polozky WHERE idk = $S7740_COL; DELETE FROM ka_kolekce WHERE idk = $S7740_COL;
  DELETE p FROM ka_uzivatele_prava p JOIN ka_uzivatele u ON u.idu = p.fk_id_user WHERE u.user LIKE 's7740-%'; DELETE FROM ka_uzivatele WHERE user LIKE 's7740-%'; UPDATE ka_uzivatele SET jazyk = '$S7740_LANG' WHERE user = 'admin'" > /dev/null
features --exact "$S7740_FEATURES"
