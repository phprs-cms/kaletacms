echo "== 4.1.8: a mail server that accepts the connection and never answers is waited for once in a request, not once for every message"
T7140_KEYS="'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'"
background_jobs hold
sq "DROP TABLE IF EXISTS ka_t7140_set; CREATE TABLE ka_t7140_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T7140_KEYS)" > /dev/null
command php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo preg_replace("/.*:/", "", stream_socket_get_name($s, false)), "\n"; $k = []; while ($c = @stream_socket_accept($s, 120)) { $k[] = $c; }' > "$WORK/t7140port" 2>/dev/null & T7140_PID=$!
for i in $(seq 1 50); do [ -s "$WORK/t7140port" ] && break; sleep 0.1; done
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '$(head -1 "$WORK/t7140port")'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@example.cz')" > /dev/null
T7140_R=$(app_db_php '$s = $app->settings(); $t = microtime(true); $ok = [];
  foreach (["a", "b", "c"] as $n) { $ok[] = (int) Kaleta\Core\Mail::send($s, "$n-t7140@example.cz", "T7140 $n", "x"); } $error = Kaleta\Core\Mail::$error !== "" ? "error" : "-";
  Kaleta\Core\Mail::afterResponse($app); Kaleta\Core\Mail::processQueue($s);
  echo implode("", $ok), "|", $error, "|", microtime(true) - $t < 25 ? "once" : "again and again";')
expect "4.1.8: three messages and the queue after the response wait for the silent server once; the rest is queued without a try" \
  "$T7140_R|$(sq "SELECT GROUP_CONCAT(pokusu, IF(telo IS NULL, '-', '+'), IF(chyba = '', '-', '+') ORDER BY idp) FROM ka_posta WHERE komu LIKE '%-t7140@example.cz'")" "000|error|once|1++,0++,0++"
kill "$T7140_PID" 2>/dev/null || true; wait "$T7140_PID" 2>/dev/null || true
sq "DELETE FROM ka_posta WHERE komu LIKE '%-t7140@example.cz'; DELETE FROM ka_nastaveni WHERE promenna IN ($T7140_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t7140_set; DROP TABLE ka_t7140_set" > /dev/null
background_jobs resume
rm -f "$WORK/t7140port"
