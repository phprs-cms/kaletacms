echo "== 4.4.0: Core\\PublishOne publishes one page, news item, collection item or proposed exception only as it was shown"
S7501_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'")
features +novinky +applications +poptavky
S7501_OLD=$(site_time '-3 days'); S7501_LATER=$(site_time '+40 days'); S7501_DAY=$(site_date '+51 days')
# editor = every section, part = an editor with News only, author = a role without publishing
for u in editor:1 part:1 author:0; do sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, notify_email) VALUES ('s7501-${u%:*}', 'x', 'S7501 ${u%:*}', 's7501-${u%:*}@example.com', 'en', ${u#*:}, 'off')" > /dev/null; done
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.i FROM ka_uzivatele, (SELECT 'news' i UNION SELECT 'pages' UNION SELECT 'collections' UNION SELECT 'business') m WHERE user IN ('s7501-editor', 's7501-author') OR (user = 's7501-part' AND m.i = 'news')" > /dev/null
s7501_php() { local who="$1"; shift; app_db_php 'use Kaleta\Core\PublishOne; Kaleta\Core\Language::set("en", "admin-"); $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE user = ?", ["s7501-" . array_shift($a)])); '"$1" "$who" "${@:2}"; }
s7501_print() { app_db_php 'echo Kaleta\Core\PublishOne::fingerprint($db, $a[0], (int) $a[1]) ?? "none";' "$1" "$2"; }
# s7501_publish <account> <kind> <id> <fingerprint>: result|title|at|categories|waiting|samples
s7501_publish() { s7501_php "$1" '$r = PublishOne::publish($app, $a[0], (int) $a[1], $a[2]); echo implode("|", [$r["result"], $r["title"], $r["at"] ?? "", implode(",", $r["categories"]), implode(",", $r["waiting"]), (int) $r["samples"]]); echo $r["reason"] !== "" ? "|" . $r["reason"] : "";' "$2" "$3" "$4"; }
s7501_mark() { S7501_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol"); }
s7501_log() { sq "SELECT COALESCE(GROUP_CONCAT(modul, ' ', akce, ' ', popis, ' ', jmeno ORDER BY idp SEPARATOR ', '), '') FROM ka_protokol WHERE idp > $S7501_LOG AND popis LIKE '%${1:-S7501}%'"; }
s7501_build() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; Kaleta\Core\App::boot(); Kaleta\Builder\Build::$purposeAllowed = true; echo Kaleta\Builder\Build::toJson(Kaleta\Builder\Build::sanitize(json_decode($argv[1], true))[0]);' -- "{\"v\":1,\"deti\":[{\"id\":\"s7501s\",\"typ\":\"sekce\",\"deti\":[$1]}]}"); }
s7501_text() { s7501_build "{\"id\":\"s7501t\",\"typ\":\"text\",\"obsah\":{\"html\":\"<p>$1</p>\"}}"; }

expect "4.4.0: who may publish what – publishing and the section of the kind, nothing for a kind that does not exist" \
  "$(for who in editor part author; do s7501_php $who 'foreach ([...PublishOne::KINDS, "menu"] as $kind) { echo (int) PublishOne::may($app, $kind); } echo " ";'; done)" "11110 01000 00000 "

# ---------- news ----------
sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7501', 's7501', '')" > /dev/null; S7501_CAT=$(sq "SELECT idt FROM ka_kategorie WHERE seo_link = 's7501'")
s7501_news() { sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible, zmeneno) VALUES ('s7501-$1', 'S7501 $1', '', '<p>S7501</p>', $S7501_CAT, '$2', 0, '$S7501_OLD'); SELECT LAST_INSERT_ID();"; }
s7501_news_row() { sq "SELECT CONCAT(visible, zmeneno = '$S7501_OLD', oznameno IS NOT NULL) FROM ka_novinky WHERE idc = $1"; } # published, not touched, announced
S7501_N=$(s7501_news one "$S7501_OLD"); S7501_F=$(s7501_print news "$S7501_N")
sq "UPDATE ka_novinky SET visit = visit + 5, odkazy_cas = '$S7501_LATER', hledani = 's7501' WHERE idc = $S7501_N" > /dev/null
S7501_SAME=$(s7501_print news "$S7501_N"); sq "UPDATE ka_novinky SET text = '<p>S7501 by a colleague</p>' WHERE idc = $S7501_N" > /dev/null
s7501_mark; S7501_SAID=$(s7501_publish editor news "$S7501_N" "$S7501_F")
expect "4.4.0: a visit and the link check change no fingerprint; an edit after the screen was opened leaves the item out and writes nothing" \
  "$([ "$S7501_F" = "$S7501_SAME" ] && echo same)|$S7501_SAID|$(s7501_news_row "$S7501_N")|$(s7501_log)" "same|changed|S7501 one||||0|010|"
S7501_F=$(s7501_print news "$S7501_N")
expect "4.4.0: a role without publishing and a kind that does not exist are refused with a reason, the title is not told" "$(s7501_publish author news "$S7501_N" "$S7501_F") $(s7501_publish editor menu "$S7501_N" "$S7501_F" | cut -c1-12) $(s7501_news_row "$S7501_N")" \
  "refused|||||0|Only an editor or administrator can publish. Your changes stay saved as a draft. refused||||| 010"
S7501_SAID=$(s7501_publish editor news "$S7501_N" "$S7501_F")
expect "4.4.0: as shown it is published, announced and logged with the person" "$S7501_SAID|$(s7501_news_row "$S7501_N")|$(s7501_log)" "live|S7501 one||||0|101|news bulk published S7501 one S7501 editor"
expect "4.4.0: a second click publishes nothing" "$(s7501_publish editor news "$S7501_N" "$S7501_F")|$(s7501_print news "$S7501_N")|$(s7501_log)" "nothing|S7501 one||||0|none|news bulk published S7501 one S7501 editor"
S7501_N2=$(s7501_news two "$S7501_LATER")
expect "4.4.0: news with a future date is scheduled for it and not announced yet" "$(s7501_publish part news "$S7501_N2" "$(s7501_print news "$S7501_N2")")|$(s7501_news_row "$S7501_N2")" "scheduled|S7501 two|$S7501_LATER|||0|100"

# somebody is saving right now: the comparison waits for the save and sees it
S7501_N3=$(s7501_news three "$S7501_OLD"); S7501_F=$(s7501_print news "$S7501_N3")
sq "START TRANSACTION; UPDATE ka_novinky SET text = '<p>S7501 a moment later</p>' WHERE idc = $S7501_N3; SELECT SLEEP(3) AS s7501_saving; COMMIT;" > /dev/null & S7501_PID=$!
for i in $(seq 1 50); do [ "$(sq "SELECT COUNT(*) FROM information_schema.processlist WHERE info LIKE 'SELECT SLEEP(3) AS s7501_saving%'")" = 0 ] || break; sleep 0.1; done
S7501_SAID=$(s7501_publish editor news "$S7501_N3" "$S7501_F"); await_pids "$S7501_PID"
expect "4.4.0: a save that ends during the click is not published unseen" "$S7501_SAID|$(s7501_news_row "$S7501_N3")" "changed|S7501 three||||0|010"

# ---------- collection items ----------
sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7501', 's7501c', '[]', 0)" > /dev/null; S7501_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7501c'")
S7501_I=$(sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, datum, zmeneno) VALUES ($S7501_IDK, 'S7501 item', 's7501-item', '{}', 0, '$S7501_OLD', '$S7501_OLD'); SELECT LAST_INSERT_ID();")
for i in open unread; do sq "INSERT INTO ka_collection_categories (idk, visible) VALUES ($S7501_IDK, 0); SET @c = LAST_INSERT_ID(); INSERT INTO ka_collection_category_texts (category_id, idk, name, slug, description) VALUES (@c, $S7501_IDK, 'S7501 $i', 's7501-$i', ''); INSERT INTO ka_collection_item_categories (idp, category_id) VALUES ($S7501_I, @c)" > /dev/null; done
S7501_PENDING=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'categories_pending_review'")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) SELECT 'categories_pending_review', category_id FROM ka_collection_category_texts WHERE slug = 's7501-unread'" > /dev/null
S7501_F=$(s7501_print item "$S7501_I"); S7501_SAID=$(s7501_publish part item "$S7501_I" "$S7501_F")
expect "4.4.0: an editor without Collections publishes no item" "$S7501_SAID|$(sq "SELECT zobrazit FROM ka_kolekce_polozky WHERE idp = $S7501_I")" "refused|||||0|You do not have access to this module.|0"
s7501_mark
expect "4.4.0: a published item names the categories shown with it and those left for review" "$(s7501_publish editor item "$S7501_I" "$S7501_F")|$(s7501_print item "$S7501_I")|$(s7501_log)" \
  "live|S7501 item||S7501 open|S7501 unread|0|none|collections bulk shown s7501c: S7501 item S7501 editor, collections category_shown S7501 open S7501 editor"
if [ -n "$S7501_PENDING" ]; then sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('categories_pending_review', '$S7501_PENDING')" > /dev/null; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'categories_pending_review'" > /dev/null; fi

# ---------- pages ----------
s7501_page() { sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, stavba, stavba_koncept) VALUES ('s7501-$1', 'S7501 $1', '<p>S7501 text</p>', $2, 0, '$S7501_OLD', NULLIF('$3', ''), NULLIF('$4', '')); SELECT LAST_INSERT_ID();"; }
s7501_page_row() { sq "SELECT CONCAT(zobrazit, IFNULL(stavba LIKE '%New%', 0), stavba_koncept IS NOT NULL, zmeneno = '$S7501_OLD') FROM ka_stranky WHERE ids = $1"; } # visible, new build, a draft waits, not touched
S7501_P=$(s7501_page live 1 "$(s7501_text Old)" "$(s7501_text 'New [your number]')"); S7501_F=$(s7501_print page "$S7501_P")
curl -s -o /dev/null "$B/s7501-live"; curl -s -o "$WORK/s7501-site.html" "$B/s7501-live" # in the page cache with the old words
s7501_mark; S7501_SAID=$(s7501_publish editor page "$S7501_P" "$S7501_F")
expect "4.4.0: a page is published as the builder does it: the version, the log, the page cache; sample texts are told" \
  "$S7501_SAID|$(s7501_page_row "$S7501_P")|$(s7501_log)|$(sq "SELECT COUNT(*) FROM ka_stavba_revize WHERE ids = $S7501_P AND cast IS NULL")|$(grep -c '>Old<' "$WORK/s7501-site.html")$(curl -s "$B/s7501-live" | grep -c 'your number')" \
  "live|S7501 live||||1|1100|pages build published S7501 live S7501 editor|1|11"
S7501_P2=$(s7501_page hidden 0 "$(s7501_text Old)" "$(s7501_text New)"); S7501_P3=$(s7501_page dated 0 "$(s7501_text Old)" "$(s7501_text New)"); sq "UPDATE ka_stranky SET zverejnit_od = '$S7501_LATER' WHERE ids = $S7501_P3" > /dev/null
expect "4.4.0: a hidden page stays hidden; one with a publish date says when it shows" "$(s7501_publish editor page "$S7501_P2" "$(s7501_print page "$S7501_P2")") $(s7501_publish editor page "$S7501_P3" "$(s7501_print page "$S7501_P3")")" "hidden|S7501 hidden||||0 hidden|S7501 dated|$S7501_LATER|||0"
S7501_FORM=$(s7501_build '{"id":"s7501f","typ":"formular","obsah":{"nazev":"Apply","ucel":"uchazec","pole":[{"typ":"text","popisek":"Name"}]}}')
S7501_P4=$(s7501_page job 1 "$S7501_FORM" "$(s7501_text New)"); s7501_mark
expect "4.4.0: the guard of an application form refuses with its own sentence and nothing is written" "$(s7501_publish editor page "$S7501_P4" "$(s7501_print page "$S7501_P4")")|$(s7501_page_row "$S7501_P4")|$(s7501_log)" \
  "refused|S7501 job||||0|Only a user who may open Applications can remove or replace a job application form. Nothing was published; your changes stay saved as a draft.|1011|"
S7501_P5=$(s7501_page opened 1 "" ""); app_db_php '$p = $db->one("SELECT titulek, text FROM {stranky} WHERE ids = ?", [(int) $a[0]]); $db->update("stranky", ["stavba_koncept" => Kaleta\Builder\Build::toJson(Kaleta\Builder\Build::fromText($p["titulek"], $p["text"]))], ["ids" => (int) $a[0]]);' "$S7501_P5"
expect "4.4.0: a draft made only by opening the builder is nothing to publish; a page that is not there neither" "$(s7501_print page "$S7501_P5")|$(s7501_publish editor page "$S7501_P5" "0123456789abcdef")|$(s7501_page_row "$S7501_P5")|$(s7501_publish editor page 99999999 "0123456789abcdef")" "none|nothing|S7501 opened||||0|1011|nothing|||||0"

# ---------- opening hours ----------
S7501_H=$(sq "INSERT INTO ka_hours_exceptions (date_from, date_to, closed, note, proposed, created_at) VALUES ('$S7501_DAY', '$S7501_DAY', 1, 'S7501', 1, '$S7501_OLD'); SELECT LAST_INSERT_ID();"); S7501_F=$(s7501_print hours "$S7501_H")
sq "UPDATE ka_hours_exceptions SET closed = 0, hours = '9-12' WHERE id = $S7501_H" > /dev/null; S7501_SAID=$(s7501_publish editor hours "$S7501_H" "$S7501_F" | cut -d'|' -f1)
s7501_mark; S7501_LIVE=$(s7501_publish editor hours "$S7501_H" "$(s7501_print hours "$S7501_H")")
expect "4.4.0: a proposed exception changed since is left out, as shown it is applied and named" "$S7501_SAID|$(echo "$S7501_LIVE" | cut -d'|' -f1)|$(echo "$S7501_LIVE" | grep -c '9:00–12:00 (S7501)')|$(sq "SELECT proposed FROM ka_hours_exceptions WHERE id = $S7501_H")|$(s7501_log "$S7501_DAY")" "changed|live|1|0|settings hours_exception_applied $S7501_DAY–$S7501_DAY S7501 editor"
S7501_H2=$(sq "INSERT INTO ka_hours_exceptions (date_from, date_to, closed, note, proposed, created_at) VALUES ('2020-01-01', '2020-01-01', 1, 'S7501 over', 1, '$S7501_OLD'); SELECT LAST_INSERT_ID();")
expect "4.4.0: a proposed day that is over has nothing to publish" "$(s7501_print hours "$S7501_H2")" "none"

sq "DELETE FROM ka_hours_exceptions WHERE note LIKE 'S7501%'; DELETE FROM ka_kolekce WHERE idk = $S7501_IDK; DELETE FROM ka_novinky WHERE tema = $S7501_CAT; DELETE FROM ka_kategorie WHERE idt = $S7501_CAT;
  DELETE FROM ka_stavba_revize WHERE ids IN (SELECT ids FROM ka_stranky WHERE seo_link LIKE 's7501-%'); DELETE FROM ka_stranky WHERE seo_link LIKE 's7501-%';
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7501-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7501-%'" > /dev/null
features --exact "$S7501_FEATURES"; rm -f "$WORK/s7501-site.html" "$WORK"/web/storage/cache/stranky/*.html
