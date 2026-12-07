echo "== 4.0.6: a newsletter duplicated as a new draft; a closed deal resolves the enquiry it came from"
background_jobs hold; background_jobs settle
N6330_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); N6330_LANG=$(setting_or_empty additional_languages)
features +newsletter +jazyky +novinky +poptavky +customers +pipeline; setting additional_languages en,de
N6330_NL=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_newsletters"); N6330_NEWS=$(sq "SELECT IFNULL(MAX(idc), 0) FROM ka_novinky"); N6330_ENQ=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_poptavky")
N6330_DEAL=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_deals"); N6330_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol"); N6330_MAIL=$(sq "SELECT COUNT(*) FROM ka_posta"); N6330_APP=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_applications")
N6330_NOW=$(site_time); N6330_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
# a news author with Newsletters (writes drafts, may not send) and a seller with the Pipeline but without Enquiries
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, blokovat) VALUES ('writer-6330', '$N6330_HASH', 'Writer 6330', 'writer6330@example.com', 0, 0), ('seller-6330', '$N6330_HASH', 'Seller 6330', 'seller6330@example.com', 1, 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'newsletters' FROM ka_uzivatele WHERE user = 'writer-6330' UNION SELECT idu, 'pipeline' FROM ka_uzivatele WHERE user = 'seller-6330'" > /dev/null
N6330_WRITER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'writer-6330'"); N6330_SELLER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'seller-6330'")
admin_login "$WORK/jar-6330w" writer-6330; admin_login "$WORK/jar-6330s" seller-6330

# n6330_copy <jar> <id>: Duplicate with a fresh token, the page it opens is in $WORK/response; N6330_COPY = the new newsletter's id, 0 when none
n6330_copy() { local last t; last=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_newsletters"); t=$(jar_csrf "$1"); jar_post "$1" "module=newsletters&action=duplicate" -d "_csrf=$t" -d "id=$2"; N6330_COPY=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_newsletters WHERE id > $last"); }
n6330_content() { sq "SELECT CONCAT_WS('|', subject, preheader, intro, news_mode, news_count, news_ids, button_label, button_url, language) FROM ka_newsletters WHERE id = ${1:-0}"; }
n6330_news() { sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible) SELECT '$1-6330', '$1 6330', '', '', MIN(idt), '$(site_time "$2")', $3 FROM ka_kategorie; SELECT LAST_INSERT_ID();"; }
N6330_A=$(n6330_news one '-2 days' 1); N6330_B=$(n6330_news two '-3 days' 1)
# a newsletter sent to English customers: every column carries something, the subject is as long as it may be
N6330_SUBJECT=$(php -r 'echo str_pad("Newsletter 6330 ", 200, "ř");')
N6330_SENT=$(sq "INSERT INTO ka_newsletters (subject, preheader, intro, news_mode, news_count, news_ids, button_label, button_url, language, status, scheduled_at, html, text, recipients, sent_count, failed_count, skipped_count, author, created, changed,
  started_at, finished_at, paused_at, pause_reason, resumed_at, audience, audience_filter, unsubscribed_count) VALUES ('$N6330_SUBJECT', 'Preview 6330', 'Hello 6330', 'chosen', 5, '$N6330_B,$N6330_A', 'Shop', '/shop?x=1', 'en', 'sent', '$(site_time '-9 days')', '<p>frozen 6330</p>', 'frozen 6330',
  7, 5, 1, 1, 1, '$(site_time '-10 days')', '$(site_time '-9 days')', '$(site_time '-9 days')', '$(site_time '-8 days')', '$(site_time '-9 days')', 'manual', '$(site_time '-9 days')', 'language', 'customers', 2); SELECT LAST_INSERT_ID();")
N6330_BEFORE=$(sq "SELECT SHA2(CONCAT_WS('|', n.subject, n.status, n.changed, n.html, n.recipients, n.audience, n.audience_filter, n.finished_at), 256) FROM ka_newsletters n WHERE id = $N6330_SENT")

expect "4.0.6: Duplicate stands in the list and on the page of a sent newsletter, as a form" \
  "$(admin_page 'module=newsletters')|$(grep -A1 'data-newsletter-duplicate' "$WORK/response" | grep -c "name=\"id\" value=\"$N6330_SENT\"" | sed 's/^[1-9][0-9]*$/yes/')|$(admin_page "module=newsletters&action=edit&id=$N6330_SENT")|$(grep -c 'data-newsletter-duplicate.*Duplikovat jako nový koncept' "$WORK/response")" "200|yes|200|1"
expect "4.0.6: opening the address, a form without a token and a newsletter that does not exist create nothing" \
  "$(admin_page "module=newsletters&action=duplicate&id=$N6330_SENT")|$(curl -s -b "$JAR" -o /dev/null -X POST "$B/admin.php?module=newsletters&action=duplicate" -d "id=$N6330_SENT"; n6330_copy "$JAR" 99999999; response_has 'Newsletter neexistuje')|$(sq "SELECT COUNT(*) FROM ka_newsletters WHERE id > $N6330_SENT")" "302|1|0"

n6330_copy "$WORK/jar-6330w" "$N6330_SENT"
expect "4.0.6: the copy keeps the subject without a suffix, the texts, the news in their order, the button and the language" "$(n6330_content "$N6330_COPY")" "$(n6330_content "$N6330_SENT")"
expect "4.0.6: … and nothing else: a draft of the person who copied it, for everyone confirmed, without a schedule, a frozen e-mail, counts, dates or recipients" \
  "$(sq "SELECT CONCAT_WS('|', status, author, audience, audience_filter, recipients + sent_count + failed_count + skipped_count + unsubscribed_count, pause_reason, COALESCE(scheduled_at, html, text, started_at, finished_at, paused_at, resumed_at, 'empty'), created >= '$N6330_NOW', changed >= '$N6330_NOW',
    (SELECT COUNT(*) FROM ka_newsletter_queue q WHERE q.newsletter_id = n.id)) FROM ka_newsletters n WHERE id = $N6330_COPY")" "draft|$N6330_WRITER|all||0||empty|1|1|0"
expect "4.0.6: it opens for editing with a message; its author still may not send it" \
  "$(response_has "name=\"id\" value=\"$N6330_COPY\"")|$(response_has 'id="subject" name="subject"')|$(response_has 'Tohle je kopie, nový koncept. Půjde všem potvrzeným')|$(response_has 'nejsou vydané')|$(response_has 'name="expected"')" "1|1|1|0|0"
expect "4.0.6: the original is as it was; the change log names it once" \
  "$(sq "SELECT SHA2(CONCAT_WS('|', n.subject, n.status, n.changed, n.html, n.recipients, n.audience, n.audience_filter, n.finished_at), 256) = '$N6330_BEFORE' FROM ka_newsletters n WHERE id = $N6330_SENT")|$(sq "SELECT GROUP_CONCAT(modul, ' ', akce, ' ', popis) FROM ka_protokol WHERE idp > $N6330_LOG AND modul = 'newsletters'")" "1|newsletters duplicate #$N6330_SENT"
N6330_T=$(jar_csrf "$WORK/jar-6330s")
expect "4.0.6: without the Newsletters section nobody copies one" "$(curl -s -b "$WORK/jar-6330s" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=newsletters&action=duplicate" -d "_csrf=$N6330_T" -d "id=$N6330_SENT")|$(sq "SELECT COUNT(*) FROM ka_newsletters WHERE id > $N6330_COPY")" "403|0"
# a scheduled one: an author may not change it, the copy is a plain draft
sq "UPDATE ka_newsletters SET status = 'scheduled', scheduled_at = '2099-01-01 08:00:00' WHERE id = $N6330_COPY" > /dev/null; N6330_PLANNED=$N6330_COPY; n6330_copy "$WORK/jar-6330w" "$N6330_PLANNED"
expect "4.0.6: the copy of a scheduled newsletter is a draft, the schedule stays with the original" "$(sq "SELECT GROUP_CONCAT(status, ' ', IFNULL(scheduled_at, '-') ORDER BY id) FROM ka_newsletters WHERE id IN ($N6330_PLANNED, $N6330_COPY)")" "scheduled 2099-01-01 08:00:00,draft -"

# the world moved on: one news item is in the trash, then the other one is unpublished, then English is switched off
sq "UPDATE ka_novinky SET smazano = '$N6330_NOW' WHERE idc = $N6330_B" > /dev/null; n6330_copy "$JAR" "$N6330_SENT"
expect "4.0.6: a chosen news item in the trash is left out and the page says so" "$(sq "SELECT CONCAT(news_mode, ' ', news_ids) FROM ka_newsletters WHERE id = $N6330_COPY")|$(response_has 'Vybrané novinky, které teď nejsou vydané')" "chosen $N6330_A|1"
# chosen before they were ever published: one planned, one a draft (Claude prepares the news and the newsletter together)
N6330_C=$(n6330_news planned '+2 days' 1); N6330_F=$(n6330_news draft '-1 day' 0)
sq "UPDATE ka_newsletters SET news_mode = 'chosen', news_ids = '$N6330_C,$N6330_A,$N6330_F' WHERE id = $N6330_PLANNED" > /dev/null; n6330_copy "$JAR" "$N6330_PLANNED"
expect "4.0.6: a chosen item not published yet is left out like the form would; the page does not claim it was published and says when it can be chosen" \
  "$(sq "SELECT CONCAT(news_mode, ' ', news_ids) FROM ka_newsletters WHERE id = $N6330_COPY")|$(response_has 'které teď nejsou vydané, se do kopie nepřevzaly – půjdou vybrat, až budou vydané')|$(response_has "name=\"news_ids\[\]\" value=\"$N6330_A\" checked")$(response_has "name=\"news_ids\[\]\" value=\"$N6330_C\"")|$(response_has 'už nejsou vydané')" "chosen $N6330_A|1|10|0"
sq "UPDATE ka_novinky SET visible = 0 WHERE idc = $N6330_A; DELETE FROM ka_novinky WHERE idc = $N6330_B" > /dev/null; setting additional_languages de; n6330_copy "$JAR" "$N6330_SENT"
expect "4.0.6: no chosen item left and the language switched off – still a draft, without news, in the site language, and the page says both" \
  "$(sq "SELECT CONCAT_WS('|', status, news_mode, news_ids, language, intro) FROM ka_newsletters WHERE id = $N6330_COPY")|$(response_has 'Vybrané novinky, které teď nejsou vydané')|$(response_has 'Web už nemá jazyk původního newsletteru')" "draft|none|||Hello 6330|1|1"
setting additional_languages en,de

# ---------- the enquiry of a closed deal ----------
n6330_enquiry() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav, waiting_since) VALUES ('$N6330_NOW', 'Contact 6330', 'stranka:1', '/kontakt', 'customer6330@example.com', '[]', 1, '$N6330_NOW'); SELECT LAST_INSERT_ID();"; }
n6330_deal() { sq "INSERT INTO ka_deals (title, stage, closed_at, source_enquiry_id, created_at, updated_at) VALUES ('Deal 6330', '$2', $3, $1, '$N6330_NOW', '$N6330_NOW'); SELECT LAST_INSERT_ID();"; }
n6330_button() { admin_page_as "module=pipeline&action=detail&id=$1" "${2:-$JAR}" > /dev/null; grep -c 'data-deal-resolve-enquiry' "$WORK/response" || true; }
n6330_resolve() { local t; t=$(jar_csrf "${2:-$JAR}"); jar_post "${2:-$JAR}" "module=pipeline&action=resolve_enquiry" -d "_csrf=$t" -d "id=$1"; }
n6330_state() { sq "SELECT CONCAT(stav, ' ', IF(waiting_since IS NULL, 'no', 'waits')) FROM ka_poptavky WHERE idp = $1"; }
n6330_log() { sq "SELECT IFNULL(GROUP_CONCAT(modul, ' ', akce, ' ', popis ORDER BY idp), 'nothing') FROM ka_protokol WHERE idp > $N6330_LOG AND modul IN ('pipeline', 'enquiries')"; }
N6330_E=$(n6330_enquiry); N6330_D=$(n6330_deal "$N6330_E" new NULL)
N6330_OPEN=$(n6330_button "$N6330_D"); N6330_T=$(jar_csrf "$JAR"); jar_post "$JAR" "module=pipeline&action=move" -d "_csrf=$N6330_T" -d "id=$N6330_D" -d stage=won -d return=detail
expect "4.0.6: an open deal has no button; winning the deal leaves the enquiry alone and offers to resolve it, by its number" \
  "$N6330_OPEN|$(n6330_state "$N6330_E")|$(grep -c "data-deal-resolve-enquiry.*Vyřídit i poptávku #$N6330_E" "$WORK/response")" "0|1 waits|1"
expect "4.0.6: opening the address and a form without a token change nothing" \
  "$(admin_page "module=pipeline&action=resolve_enquiry&id=$N6330_D")|$(curl -s -b "$JAR" -o /dev/null -X POST "$B/admin.php?module=pipeline&action=resolve_enquiry" -d "id=$N6330_D")$(n6330_state "$N6330_E")" "302|1 waits"
N6330_T=$(jar_csrf "$WORK/jar-6330s")
expect "4.0.6: without the Enquiries section there is no button and the server refuses" \
  "$(n6330_button "$N6330_D" "$WORK/jar-6330s")|$(response_has 'data-deal-closed')|$(curl -s -b "$WORK/jar-6330s" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=pipeline&action=resolve_enquiry" -d "_csrf=$N6330_T" -d "id=$N6330_D")|$(n6330_state "$N6330_E")" "0|1|403|1 waits"
N6330_LOG=$(sq "SELECT MAX(idp) FROM ka_protokol"); N6330_T=$(jar_csrf "$JAR")
N6330_TO=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=pipeline&action=resolve_enquiry" -d "_csrf=$N6330_T" -d "id=$N6330_D" -d "idp=1" -d "return=https://example.org/"); admin_page "${N6330_TO#*admin.php?}" > /dev/null
expect "4.0.6: one click resolves it and ends the waiting, back on the deal with a message and without the button; the change log has the row of the enquiry's own button, once" \
  "${N6330_TO#"$B"}|$(n6330_state "$N6330_E")|$(response_has "Poptávka #$N6330_E je vyřízená.")|$(response_has 'data-deal-resolve-enquiry')|$(n6330_log)" "/admin.php?module=pipeline&action=detail&id=$N6330_D|2 no|1|0|enquiries status #$N6330_E"

# n6330_stale <label> <expected state> <SQL with ENQ and DEAL>: a lost deal offers it, the SQL changes the world, the page left open posts
n6330_stale() { local e d first sql; e=$(n6330_enquiry); d=$(n6330_deal "$e" lost "'$N6330_NOW'"); first=$(n6330_button "$d"); sql="${3//ENQ/$e}"; sq "${sql//DEAL/$d}" > /dev/null; N6330_LOG=$(sq "SELECT MAX(idp) FROM ka_protokol")
  n6330_resolve "$d"; expect "4.0.6: $1 – no button, and a page left open changes nothing" "$first|$(response_has 'Nic se nezměnilo')|$(n6330_button "$d")|$(n6330_state "$e")|$(n6330_log)" "1|1|0|$2|nothing"; }
n6330_stale "a deal opened again" "1 waits" "UPDATE ka_deals SET stage = 'new', closed_at = NULL WHERE id = DEAL"
n6330_stale "an enquiry resolved meanwhile" "2 no" "UPDATE ka_poptavky SET stav = 2, waiting_since = NULL WHERE idp = ENQ"
n6330_stale "an enquiry sorted as spam" "1 waits" "UPDATE ka_poptavky SET kategorie = 'spam' WHERE idp = ENQ"
n6330_stale "a deleted enquiry" "" "DELETE FROM ka_poptavky WHERE idp = ENQ"
n6330_stale "a deal without an enquiry" "1 waits" "UPDATE ka_deals SET source_enquiry_id = NULL WHERE id = DEAL"
n6330_stale "an enquiry that moved to Applications (nobody sees it)" "1 waits" "INSERT INTO ka_applications (source_enquiry_id, received_at, status_at, last_activity_at, data) VALUES (ENQ, '$N6330_NOW', '$N6330_NOW', '$N6330_NOW', '[]')"
N6330_T=$(jar_csrf "$JAR")
expect "4.0.6: a deal that does not exist; no e-mail went out in this section" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=pipeline&action=resolve_enquiry" -d "_csrf=$N6330_T" -d id=99999999)|$(sq "SELECT COUNT(*) - $N6330_MAIL FROM ka_posta")" "404|0"

sq "DELETE FROM ka_newsletters WHERE id > $N6330_NL; DELETE FROM ka_novinky WHERE idc > $N6330_NEWS; DELETE FROM ka_applications WHERE id > $N6330_APP; DELETE FROM ka_deal_stage_history WHERE deal_id > $N6330_DEAL; DELETE FROM ka_deals WHERE id > $N6330_DEAL; DELETE FROM ka_poptavky WHERE idp > $N6330_ENQ;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN ($N6330_WRITER, $N6330_SELLER); DELETE FROM ka_uzivatele WHERE idu IN ($N6330_WRITER, $N6330_SELLER)" > /dev/null
setting additional_languages "$N6330_LANG"; features --exact "$N6330_EXT"; rm -f "$WORK"/jar-6330*; background_jobs resume
