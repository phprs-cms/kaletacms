echo "== 4.4.0: what publishing in the lists of News and Collections and applying proposed hours does – the same with one shared step behind it (Core\\PublishOne); pages are in 7400"
S7500_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'")
features +novinky
S7500_OLD=$(site_time '-3 days'); S7500_LATER=$(site_time '+40 days'); S7500_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
for u in editor:1 author:0; do
  sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s7500-${u%:*}', '$S7500_HASH', 'S7500 ${u%:*}', 's7500-${u%:*}@example.com', 'en', ${u#*:}, '$S7500_OLD', '$S7500_OLD', 0, 'off');
    INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.i FROM ka_uzivatele, (SELECT 'news' i UNION SELECT 'collections' UNION SELECT 'business') m WHERE user = 's7500-${u%:*}'" > /dev/null
  login_to "s7500-${u%:*}" "$WORK/s7500-${u%:*}.jar"
done
S7500_EDITOR=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7500-editor'"); S7500_AUTHOR=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7500-author'")
s7500_mark() { S7500_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol"); }
s7500_log() { sq "SELECT COALESCE(GROUP_CONCAT(modul, ' ', akce, ' ', popis ORDER BY idp SEPARATOR ', '), '') FROM ka_protokol WHERE idp > $S7500_LOG AND modul IN ('news', 'collections', 'settings', 'business')"; }
# s7500_send <account> <screen> <module> <action> <fields…>: opens the screen (the form token), sends the form; the page it lands on is in s7500.html
s7500_send() { local jar="$WORK/s7500-$1.jar" screen="$2" to="module=$3&action=$4"; shift 4
  curl -s -b "$jar" -c "$jar" -o "$WORK/response" "$B/admin.php?$screen"
  curl -s -L -b "$jar" -c "$jar" -o "$WORK/s7500.html" -X POST "$B/admin.php?$to" -d "_csrf=$(csrf)" "$@"; }
s7500_says() { php -r 'preg_match_all("~<p class=\"hlaska hlaska-(ok|chyba|info)\" role=\"status\">(.*?)</p>~s", file_get_contents($argv[1]), $m); foreach ($m[1] as $i => $type) { echo $type, ": ", html_entity_decode(strip_tags($m[2][$i]), ENT_QUOTES); }' -- "$WORK/s7500.html"; }

# ---------- news ----------
sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7500', 's7500', '')" > /dev/null; S7500_CAT=$(sq "SELECT idt FROM ka_kategorie WHERE seo_link = 's7500'")
s7500_news() { sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, autor, datum, visible, zmeneno, oznameno) VALUES ('s7500-$1', 'S7500 $1', '', '<p>S7500</p>', $S7500_CAT, $S7500_AUTHOR, '$2', $3, '$S7500_OLD', $4); SELECT LAST_INSERT_ID();"; }
s7500_news_row() { sq "SELECT CONCAT(visible, '|', zmeneno = '$S7500_OLD', '|', oznameno IS NOT NULL) FROM ka_novinky WHERE idc = $1"; } # published | not touched | announced
s7500_news_bulk() { local who="$1" action="$2" id ids=(); shift 2; for id in "$@"; do ids+=(-d "smaz[]=$id"); done; s7500_send "$who" module=news news bulk -d "provest=$action" "${ids[@]}"; }
S7500_N1=$(s7500_news draft "$S7500_OLD" 0 NULL); S7500_N2=$(s7500_news later "$S7500_LATER" 0 NULL); S7500_N3=$(s7500_news live "$S7500_OLD" 1 "'$S7500_OLD'"); S7500_N4=$(s7500_news trashed "$S7500_OLD" 0 NULL)
sq "UPDATE ka_novinky SET smazano = '$S7500_OLD' WHERE idc = $S7500_N4" > /dev/null
S7500_LIST="$B/novinky/kategorie/s7500" # the category, not all the news: the items of other tests would push this one to another page
curl -s -o /dev/null "$S7500_LIST"; curl -s -o "$WORK/s7500-site.html" "$S7500_LIST" # in the page cache without the draft
s7500_mark; s7500_news_bulk editor vydat "$S7500_N1" "$S7500_N2" "$S7500_N4"
expect "4.4.0: published news go out and are announced, one with a future date only waits for it, one in the trash is left" "$(s7500_news_row "$S7500_N1") $(s7500_news_row "$S7500_N2") $(s7500_news_row "$S7500_N4")" "1|0|1 1|0|0 0|1|0"
expect "4.4.0: … the message and the change log" "$(s7500_says)|$(s7500_log)" "ok: News items published: 2. Skipped: 1 (no permission).|news bulk published S7500 draft, news bulk published S7500 later"
expect "4.4.0: … a visitor sees the item at once, the scheduled one not" "$(grep -c 'S7500 draft' "$WORK/s7500-site.html" || true)|$(curl -s "$S7500_LIST" | grep -c 'S7500 draft' | sed 's/[1-9][0-9]*/yes/')|$(curl -s "$S7500_LIST" | grep -c 'S7500 later' || true)" "0|yes|0"
S7500_N5=$(s7500_news next "$S7500_OLD" 0 NULL); s7500_mark; s7500_news_bulk editor vydat "$S7500_N3" "$S7500_N5"
expect "4.4.0: an item already published is counted as before" "$(s7500_says)|$(s7500_news_row "$S7500_N5")" "ok: News items published: 2.|1|0|1"
expect "4.4.0: … but it is not published again: no new edit time, no row in the change log" "$(s7500_news_row "$S7500_N3")|$(s7500_log)" "1|1|1|news bulk published S7500 next"
s7500_mark; s7500_news_bulk editor vydat "$S7500_N3"
expect "4.4.0: … also alone: the message is the same and nothing is logged" "$(s7500_says)|$(s7500_news_row "$S7500_N3")|$(s7500_log)" "ok: News items published: 1.|1|1|1|"
S7500_N6=$(s7500_news mine "$S7500_OLD" 0 NULL); s7500_mark; s7500_news_bulk author vydat "$S7500_N6"
expect "4.4.0: a news author publishes nothing, not even their own item" "$(s7500_says)|$(s7500_news_row "$S7500_N6")|$(s7500_log)" "chyba: News items published: 0. Skipped: 1 (no permission).|0|1|0|"
s7500_mark; s7500_news_bulk editor koncept "$S7500_N1"; S7500_BACK="$(s7500_says)|$(s7500_log)"; s7500_news_bulk editor kos "$S7500_N1"
expect "4.4.0: back to draft and the trash work as before" "$S7500_BACK|$(s7500_says)|$(sq "SELECT CONCAT(visible, smazano IS NOT NULL) FROM ka_novinky WHERE idc = $S7500_N1")" \
  "ok: News items back as drafts: 1.|news bulk back to draft S7500 draft|ok: News items moved to the trash: 1. They can be restored for 30 days (News → Trash).|01"

# ---------- collection items ----------
sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7500', 's7500c', '[]', 0)" > /dev/null; S7500_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7500c'")
s7500_category() { sq "INSERT INTO ka_collection_categories (idk, visible) VALUES ($S7500_IDK, 0); INSERT INTO ka_collection_category_texts (category_id, idk, name, slug, description) VALUES (LAST_INSERT_ID(), $S7500_IDK, 'S7500 $1', 's7500-$1', ''); SELECT MAX(id) FROM ka_collection_categories;"; }
s7500_item() { sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, zverejnit_od, datum, zmeneno) VALUES ($S7500_IDK, 'S7500 $1', 's7500-$1', '{}', $2, $3, '$S7500_OLD', '$S7500_OLD'); SELECT LAST_INSERT_ID();"; }
s7500_item_row() { sq "SELECT CONCAT(zobrazit, '|', zverejnit_od IS NULL, '|', zmeneno = '$S7500_OLD') FROM ka_kolekce_polozky WHERE idp = $1"; } # shown | no date | not touched
s7500_items_bulk() { local who="$1" action="$2" id ids=(); shift 2; for id in "$@"; do ids+=(-d "oznacene[]=$id"); done; s7500_send "$who" "module=collections&action=items&id=$S7500_IDK" collections bulk_items -d "idk=$S7500_IDK" -d "provest=$action" "${ids[@]}"; }
S7500_C1=$(s7500_category first); S7500_C2=$(s7500_category second); S7500_C3=$(s7500_category unread)
S7500_PENDING=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'categories_pending_review'")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('categories_pending_review', '$S7500_C3')" > /dev/null
S7500_I1=$(s7500_item one 0 NULL); S7500_I2=$(s7500_item two 0 "'$S7500_LATER'"); S7500_I3=$(s7500_item shown 1 NULL)
sq "INSERT INTO ka_collection_item_categories (idp, category_id) VALUES ($S7500_I1, $S7500_C1), ($S7500_I2, $S7500_C2), ($S7500_I2, $S7500_C3)" > /dev/null
s7500_mark; s7500_items_bulk editor zobrazit "$S7500_I1" "$S7500_I2" 99999999
expect "4.4.0: hidden items are shown now, one with a date too; the date is gone" "$(s7500_item_row "$S7500_I1") $(s7500_item_row "$S7500_I2")" "1|1|0 1|1|0"
expect "4.4.0: … their hidden categories appear with them, the one waiting for review stays hidden" "$(sq "SELECT GROUP_CONCAT(visible ORDER BY id) FROM ka_collection_categories WHERE idk = $S7500_IDK")" "1,1,0"
expect "4.4.0: … the message names both and the change log has one row for the categories" "$(s7500_says)|$(s7500_log)" \
  "ok: Items published: 2. Skipped: 1 (the address is taken in that language). Hidden categories shown with their first published item: S7500 first, S7500 second. Left hidden for review (written by a drafts-only Claude connection): S7500 unread – check them and show them in Categories.|collections bulk shown s7500c: S7500 one, collections bulk shown s7500c: S7500 two, collections category_shown S7500 first, S7500 second"
S7500_I4=$(s7500_item four 0 NULL); s7500_mark; s7500_items_bulk editor zobrazit "$S7500_I3" "$S7500_I4"
expect "4.4.0: an item already shown is counted as before" "$(s7500_says)|$(s7500_item_row "$S7500_I4")" "ok: Items published: 2.|1|1|0"
expect "4.4.0: … but it is not published again: no new edit time, no row in the change log" "$(s7500_item_row "$S7500_I3")|$(s7500_log)" "1|1|1|collections bulk shown s7500c: S7500 four"
s7500_mark; s7500_items_bulk editor zobrazit "$S7500_I3"
expect "4.4.0: … also alone: the message is the same and nothing is logged" "$(s7500_says)|$(s7500_item_row "$S7500_I3")|$(s7500_log)" "ok: Items published: 1.|1|1|1|"
S7500_I5=$(s7500_item five 0 NULL); s7500_mark; s7500_items_bulk author zobrazit "$S7500_I5"
expect "4.4.0: a role without publishing shows no item" "$(s7500_says | cut -c1-6)|$(s7500_item_row "$S7500_I5")|$(s7500_log)" "chyba:|0|1|1|"
s7500_mark; s7500_items_bulk editor skryt "$S7500_I4"
expect "4.4.0: hiding works as before" "$(s7500_says)|$(s7500_log)|$(s7500_item_row "$S7500_I4")" "ok: Items hidden: 1.|collections bulk hidden s7500c: S7500 four|0|1|0"
if [ -n "$S7500_PENDING" ]; then sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('categories_pending_review', '$S7500_PENDING')" > /dev/null; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'categories_pending_review'" > /dev/null; fi

# ---------- proposed opening hours ----------
S7500_DAY=$(site_date '+50 days')
s7500_hours() { sq "INSERT INTO ka_hours_exceptions (date_from, date_to, closed, note, proposed, created_at) VALUES ('$S7500_DAY', '$S7500_DAY', 1, 'S7500 $1', 1, '$S7500_OLD'); SELECT LAST_INSERT_ID();"; }
S7500_H1=$(s7500_hours one); s7500_mark; s7500_send editor module=business business hours_apply -d "exception=$S7500_H1"
expect "4.4.0: a proposed closed day is applied" "$(s7500_says)|$(sq "SELECT proposed FROM ka_hours_exceptions WHERE id = $S7500_H1")|$(s7500_log)" "ok: The exception is applied.|0|settings hours_exception_applied $S7500_DAY–$S7500_DAY"
s7500_mark; s7500_send editor module=business business hours_apply -d "exception=$S7500_H1"
expect "4.4.0: … a second click finds no proposal any more" "$(s7500_says)|$(s7500_log)" "chyba: The proposal no longer exists.|"
S7500_H2=$(s7500_hours two); s7500_send author module=business business hours_apply -d "exception=$S7500_H2"
expect "4.4.0: whoever may open Business details applies it, as before" "$(s7500_says)|$(sq "SELECT proposed FROM ka_hours_exceptions WHERE id = $S7500_H2")" "ok: The exception is applied.|0"

sq "DELETE FROM ka_hours_exceptions WHERE note LIKE 'S7500 %'; DELETE FROM ka_kolekce WHERE idk = $S7500_IDK; DELETE FROM ka_novinky WHERE tema = $S7500_CAT; DELETE FROM ka_kategorie WHERE idt = $S7500_CAT;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN ($S7500_EDITOR, $S7500_AUTHOR); DELETE FROM ka_uzivatele WHERE idu IN ($S7500_EDITOR, $S7500_AUTHOR)" > /dev/null
features --exact "$S7500_FEATURES"; rm -f "$WORK"/s7500*.jar "$WORK"/s7500*.html "$WORK"/web/storage/cache/stranky/*.html
