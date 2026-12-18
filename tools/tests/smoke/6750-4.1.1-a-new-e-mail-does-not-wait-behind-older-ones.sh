echo "== 4.1.1: an e-mail queued by a request goes right after its answer, also when older messages wait for another attempt"
M6750_P0=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_posta"); M6750_E0=$(sq "SELECT COALESCE(MAX(id), 0) FROM ka_events")
M6750_SITE=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_email'"); [ -n "$M6750_SITE" ] || setting site_email web-m6750@example.com
# more older messages than one request sends (10), all due and all refused by the server; they are first in the queue
sq "INSERT INTO ka_posta (komu, predmet, vytvoreno, pokusu, chyba, telo, dalsi_pokus) VALUES $(for i in $(seq 1 12); do printf "%s('odmitnout-%s-m6750@example.com', 'M6750 old', '%s', 1, 'x', '{\"text\":\"x\"}', '2020-01-01 00:00:00')" "$([ "$i" = 1 ] || echo ', ')" "$i" "$(site_time)"; done)" > /dev/null
m6750_state() { sq "SELECT CONCAT(SUM(predmet = 'M6750 new' AND odeslano IS NOT NULL), '|', SUM(predmet = 'M6750 copy' AND odeslano IS NOT NULL), '|', SUM(predmet = 'M6750 old' AND pokusu = 1)) FROM ka_posta WHERE idp > $M6750_P0"; }
app_db_php '$s = $app->settings(); Kaleta\Core\Mail::later($s, "new-m6750@example.com", "M6750 new", "x"); Kaleta\Core\Mail::send($s, "copy-m6750@example.com", "M6750 copy", "x", tryNow: false); Kaleta\Core\Mail::afterResponse($app);' > /dev/null
expect "4.1.1: both messages of the request (later() and a copy queued by send()) are delivered behind 12 older ones, which keep waiting" \
  "$(m6750_state)|$(sink_mails new-m6750@example.com)|$(sink_mails copy-m6750@example.com)" "1|1|12|1|1"
app_db_php 'Kaleta\Core\Mail::afterResponse($app);' > /dev/null
expect "4.1.1: a request that queued nothing leaves the older messages to the background jobs" "$(m6750_state)" "1|1|12"
app_db_php 'Kaleta\Core\Mail::processQueue($app->settings(), 500);' > /dev/null
expect "4.1.1: the background jobs still try the older messages" "$(m6750_state)" "1|1|0"
sq "DELETE FROM ka_posta WHERE idp > $M6750_P0; DELETE FROM ka_events WHERE id > $M6750_E0 AND type = 'mail.failed'" > /dev/null
[ -n "$M6750_SITE" ] || sq "DELETE FROM ka_nastaveni WHERE promenna = 'site_email'" > /dev/null
