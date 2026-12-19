echo "== 4.1.5: the unsubscribe link of a newsletter opens the page in the newsletter's language"
s354_settings_save 6924
F6924_EXT=$(setting_stored extensions); features +newsletter +jazyky
F6924_LIMIT=$(setting_stored newsletter_hourly_limit); setting newsletter_hourly_limit 300 # an earlier section may leave a lower one
background_jobs hold; s354_sending_site; s354_fixture
f6924_link() { # <subject> <language>: sends it to its language and prints the List-Unsubscribe address of one of its e-mails
  local id i line=""
  id=$(s354_php '$id = Mailing::save($app, ["subject" => $argv[1], "news_mode" => "none", "language" => $argv[2], "audience" => "language"]); Mailing::send($app, $id); Mailing::processQueue($app); echo $id;' "$1" "$2")
  for i in $(seq 1 25); do line=$(cat "$MAIL_SINK_DIR"/*.eml 2>/dev/null | tr -d '\r' | sed -n "s/^List-Unsubscribe: <\(.*newsletter=$id\)>\$/\1/p" | head -1 || true); [ -n "$line" ] && break; sleep 0.2; done
  printf '%s' "$line"; }
F6924_EN=$(f6924_link "S354 English" en); F6924_CS=$(f6924_link "S354 česky" '')
expect "4.1.5: the English newsletter links to the English version, the one in the site language as before" \
  "$(echo "$F6924_EN" | grep -c '/en/[a-z]*?unsubscribe=' || true)|$(echo "$F6924_CS" | grep -c '/en/\|/cs/' || true)|$(echo "$F6924_CS" | grep -c '?unsubscribe=' || true)" "1|0|1"
F6924_PATH="/${F6924_EN#*://*/}"
curl -s -o "$WORK/response" "$B$F6924_PATH"
expect "4.1.5: the page it opens is English" "$(grep -c '<html lang="en"' "$WORK/response" || true)|$(grep -c '<h1[^>]*>Unsubscribe<' "$WORK/response" || true)" "1|1"
F6924_BEFORE=$(sq "SELECT COUNT(*) FROM ka_odberatele WHERE language = 'en'")
expect "4.1.5: the one-click unsubscribe of the mail client works on that address" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$B$F6924_PATH" -d 'List-Unsubscribe=One-Click')|$((F6924_BEFORE - $(sq "SELECT COUNT(*) FROM ka_odberatele WHERE language = 'en'")))" "200|1"
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=subscribers&action=csv"
expect "4.1.5: the export gives each subscriber the link in their own language" \
  "$(grep 's354-en' "$WORK/response" | grep -c '/en/[a-z]*?unsubscribe=' || true)|$(grep 's354-de1' "$WORK/response" | grep -c '/de/[a-z]*?unsubscribe=' || true)|$(grep 's354-cs1' "$WORK/response" | grep -c '/en/\|/de/' || true)" "1|1|0"
setting additional_languages de
expect "4.1.5: a language the site no longer has gives the plain address, not a page that does not exist" \
  "$(s354_php 'echo Kaleta\Front\Subscription::unsubscribeLink($app, str_repeat("a", 32), 5, "en");' | grep -c '/en/' || true)" "0"
sq "DELETE FROM ka_newsletter_queue; DELETE FROM ka_newsletters WHERE subject LIKE 'S354 %'; DELETE FROM ka_odberatele" > /dev/null
features --exact "$F6924_EXT"; s354_settings_restore 6924; setting newsletter_hourly_limit "${F6924_LIMIT:-300}"; background_jobs resume
