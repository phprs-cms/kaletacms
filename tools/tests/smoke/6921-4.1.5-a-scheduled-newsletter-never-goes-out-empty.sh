echo "== 4.1.5: a scheduled newsletter whose news items are gone goes back to the drafts instead of going out empty"
s354_settings_save 6921
F6921_EXT=$(setting_stored extensions); features +newsletter +novinky
F6921_LIMIT=$(setting_stored newsletter_hourly_limit); setting newsletter_hourly_limit 300 # an earlier section may leave a lower one
background_jobs hold; s354_sending_site; s354_fixture
F6921_NEWS=$(s354_php 'echo $db->insert("novinky", ["titulek" => "S354 news", "seo_link" => "s354-news-6921", "uvod" => "x", "text" => "x", "datum" => Kaleta\Core\Clock::at("-1 hour"), "visible" => 1, "tema" => (int) $db->value("SELECT idt FROM {kategorie} LIMIT 1")]);')
F6921_GONE=$(s354_php '$id = Mailing::save($app, ["subject" => "S354 news gone", "news_mode" => "chosen", "news_ids" => [(int) $argv[1]]]); Mailing::send($app, $id, "2099-01-01 08:00"); echo $id;' "$F6921_NEWS")
F6921_PLAIN=$(s354_php '$id = Mailing::save($app, ["subject" => "S354 no news", "news_mode" => "none"]); Mailing::send($app, $id, "2099-01-01 08:00"); echo $id;')
sq "UPDATE ka_novinky SET visible = 0 WHERE idc = $F6921_NEWS; UPDATE ka_newsletters SET scheduled_at = '$(site_time '-1 minute')' WHERE id IN ($F6921_GONE, $F6921_PLAIN)" > /dev/null
F6921_MAIL=$(sq "SELECT email FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET email = 'admin@example.cz' WHERE user = 'admin'" > /dev/null
s354_php 'Mailing::processQueue($app);' > /dev/null
sq "UPDATE ka_uzivatele SET email = '$F6921_MAIL' WHERE user = 'admin'" > /dev/null
expect "4.1.5: nobody gets the empty one – it is a draft, the change log says why and its author gets one e-mail; one without news goes out as before" \
  "$(newsletter_state "$F6921_GONE")|$(sq "SELECT duvod FROM ka_protokol WHERE modul = 'newsletters' AND akce = 'unschedule' AND popis = 'S354 news gone'")|$(sq "SELECT COUNT(*) FROM ka_posta WHERE predmet LIKE '%S354 news gone'")|$(sq "SELECT status FROM ka_newsletters WHERE id = $F6921_PLAIN")" \
  "draft/0/0|not sent: it has no news items to send|1|sent"
sq "UPDATE ka_novinky SET visible = 1 WHERE idc = $F6921_NEWS" > /dev/null
s354_php 'if (Mailing::byId($db, (int) $argv[1])["status"] === "draft") { Mailing::send($app, (int) $argv[1], "2099-01-01 08:00"); }' "$F6921_GONE"
sq "UPDATE ka_newsletters SET scheduled_at = '$(site_time '-1 minute')' WHERE id = $F6921_GONE" > /dev/null
s354_php 'Mailing::processQueue($app);' > /dev/null
expect "4.1.5: with the news item published it goes out on time" "$(sq "SELECT status FROM ka_newsletters WHERE id = $F6921_GONE")" "sent"
sq "DELETE FROM ka_novinky WHERE idc = $F6921_NEWS; DELETE FROM ka_newsletter_queue; DELETE FROM ka_newsletters WHERE subject LIKE 'S354 %'; DELETE FROM ka_odberatele" > /dev/null
features --exact "$F6921_EXT"; s354_settings_restore 6921; setting newsletter_hourly_limit "${F6921_LIMIT:-300}"; background_jobs resume
