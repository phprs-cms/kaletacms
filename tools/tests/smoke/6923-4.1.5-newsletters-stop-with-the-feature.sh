echo "== 4.1.5: switching the Newsletter feature off stops the scheduled and the running newsletters"
s354_settings_save 6923
F6923_EXT=$(setting_stored extensions); features +newsletter
F6923_LIMIT=$(setting_stored newsletter_hourly_limit); setting newsletter_hourly_limit 300 # an earlier section may leave a lower one
background_jobs hold; s354_sending_site; s354_fixture
f6923_planned() { s354_php '$id = Mailing::save($app, ["subject" => $argv[1], "news_mode" => "none"]); Mailing::send($app, $id, "2099-01-01 08:00"); echo $id;' "$1"; }
F6923_DUE=$(f6923_planned "S354 due"); F6923_LATER=$(f6923_planned "S354 later")
F6923_RUN=$(s354_php '$id = Mailing::save($app, ["subject" => "S354 running", "news_mode" => "none"]); Mailing::send($app, $id); echo $id;')
sq "UPDATE ka_newsletters SET scheduled_at = '$(site_time '-1 minute')' WHERE id = $F6923_DUE" > /dev/null
features -newsletter
F6923_MAIL=$(sq "SELECT email FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET email = 'admin@example.cz' WHERE user = 'admin'" > /dev/null
F6923_SENT=$(s354_php 'echo Mailing::processQueue($app);')
sq "UPDATE ka_uzivatele SET email = '$F6923_MAIL' WHERE user = 'admin'" > /dev/null
expect "4.1.5: with the feature off cron sends nothing – the due one is a draft (its author is told), the running one paused, the one for later still scheduled" \
  "$F6923_SENT|$(newsletter_state "$F6923_DUE")|$(sq "SELECT CONCAT(status, '/', pause_reason, '/', sent_count) FROM ka_newsletters WHERE id = $F6923_RUN")|$(sq "SELECT status FROM ka_newsletters WHERE id = $F6923_LATER")|$(sq "SELECT COUNT(*) FROM ka_posta WHERE predmet LIKE '%S354 due'")" \
  "0|draft/0/0|paused/manual/0|scheduled|1"
expect "4.1.5: the change log says why" "$(sq "SELECT GROUP_CONCAT(CONCAT(akce, ': ', duvod) ORDER BY akce SEPARATOR '; ') FROM ka_protokol WHERE modul = 'newsletters' AND popis IN ('S354 due', 'S354 running') AND duvod <> ''")" \
  "pause: the Newsletter feature is switched off; unschedule: not sent: the Newsletter feature is switched off"
features +newsletter
expect "4.1.5: switched on again nothing goes out late; a person resumes the paused one and it goes on" \
  "$(s354_php 'echo Mailing::processQueue($app); if (Mailing::byId($db, (int) $argv[1])["status"] === "paused") { Mailing::resume($app, (int) $argv[1]); Mailing::processQueue($app); }' "$F6923_RUN")|$(sq "SELECT status FROM ka_newsletters WHERE id = $F6923_DUE")|$(sq "SELECT status FROM ka_newsletters WHERE id = $F6923_RUN")" "0|draft|sent"
sq "DELETE FROM ka_newsletter_queue; DELETE FROM ka_newsletters WHERE subject LIKE 'S354 %'; DELETE FROM ka_odberatele" > /dev/null
features --exact "$F6923_EXT"; s354_settings_restore 6923; setting newsletter_hourly_limit "${F6923_LIMIT:-300}"; background_jobs resume
