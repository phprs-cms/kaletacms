echo "== 4.1.5: Cancel scheduling of a newsletter that has started in the meantime says so – it never claims the newsletter is a draft again"
s354_settings_save 6920
F6920_EXT=$(setting_stored extensions); features +newsletter +claude
background_jobs hold; s354_sending_site; s354_fixture
f6920_try() { s354_php 'try { Mailing::unschedule($app, (int) $argv[1]); echo "ok"; } catch (\InvalidArgumentException | \DomainException $e) { echo $e->getMessage(); }' "$1"; }
F6920_ID=$(s354_php '$id = Mailing::save($app, ["subject" => "S354 unschedule", "news_mode" => "none"]); Mailing::send($app, $id, "2099-01-01 08:00"); echo $id;')
f6920_status() { sq "SELECT status FROM ka_newsletters WHERE id = $F6920_ID"; }
f6920_post() { curl -s -b "$JAR" -c "$JAR" -L -o "$WORK/response" -X POST "$B/admin.php?module=newsletters&action=unschedule" -d "_csrf=$1" -d "id=$F6920_ID"; }
# the form was opened while it was scheduled; cron starts the send before the click
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=newsletters&action=edit&id=$F6920_ID"; F6920_CSRF=$(csrf)
sq "UPDATE ka_newsletters SET status = 'sending', scheduled_at = '$(site_time '-1 minute')', started_at = '$(site_time)', recipients = 7 WHERE id = $F6920_ID" > /dev/null
f6920_post "$F6920_CSRF"
expect "4.1.5: the administration does not say „scheduling was cancelled“ and the newsletter is still being sent" \
  "$(grep -c 'Naplánování je zrušené' "$WORK/response" || true)|$(f6920_status)" "0|sending"
expect "4.1.5: Mailing::unschedule names the state – being sent, paused, sent, gone" \
  "$(f6920_try "$F6920_ID")|$(sq "UPDATE ka_newsletters SET status = 'paused' WHERE id = $F6920_ID"; f6920_try "$F6920_ID")|$(sq "UPDATE ka_newsletters SET status = 'sent' WHERE id = $F6920_ID"; f6920_try "$F6920_ID")|$(f6920_try 99999999)" \
  "The newsletter has already started – pause or cancel it.|The newsletter has already started – pause or cancel it.|The newsletter has already been sent.|The newsletter does not exist."
# Claude hears it too
F6920_TOKEN="kaleta_$(openssl rand -hex 24)"
sq "UPDATE ka_newsletters SET status = 'sending' WHERE id = $F6920_ID; INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, 'f6920', 'full', 'all', SHA2('$F6920_TOKEN', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
F6920_MCP=$(mcp_result "$F6920_TOKEN" send_newsletter "{\"id\":$F6920_ID,\"unschedule\":true}")
expect "4.1.5: send_newsletter unschedule of a started one is an error" "$(echo "$F6920_MCP" | grep -c 'The newsletter has already started' || true)" "1"
# a scheduled one is cancelled as before; a double click stays silent
sq "UPDATE ka_newsletters SET status = 'scheduled', started_at = NULL WHERE id = $F6920_ID" > /dev/null
f6920_post "$F6920_CSRF"
expect "4.1.5: a scheduled one is a draft again and the page says so; the second click of a double click is no error" \
  "$(grep -c 'Naplánování je zrušené' "$WORK/response" || true)|$(f6920_status)|$(f6920_try "$F6920_ID")" "1|draft|ok"
sq "DELETE FROM ka_api_tokeny WHERE nazev = 'f6920'; DELETE FROM ka_newsletter_queue; DELETE FROM ka_newsletters WHERE subject LIKE 'S354 %'; DELETE FROM ka_odberatele" > /dev/null
features --exact "$F6920_EXT"; s354_settings_restore 6920; background_jobs resume
