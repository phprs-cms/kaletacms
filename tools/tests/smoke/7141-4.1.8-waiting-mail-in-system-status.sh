echo "== 4.1.8: System status warns while messages keep failing, not only once the queue gave up"
background_jobs hold
sq "DROP TABLE IF EXISTS ka_t7141_posta; CREATE TABLE ka_t7141_posta AS SELECT * FROM ka_posta; DELETE FROM ka_posta" > /dev/null
t7141_row() { app_db_php 'foreach (Kaleta\Core\Language::runWith("en", fn (): array => Kaleta\Core\Health::checks($app, false, $a[0] === "1"), "admin-") as $r) { if (in_array("Mail delivery", $r, true)) { $t = implode(" | ", array_map(strval(...), $r)); echo str_contains($t, "varovani") ? "warning" : "ok", " ", preg_match("/\d+ message\(s\)[^–]*/u", $t, $m) ? trim($m[0]) : "-", str_contains($t, "T7141 refused") ? " why" : ""; } }' "${1:-1}"; }
t7141_mail() { sq "INSERT INTO ka_posta (komu, predmet, vytvoreno, pokusu, chyba, telo, dalsi_pokus) VALUES ('x-t7141@example.cz', 'T7141', '$(site_time "$2")', $1, 'T7141 refused', '{\"text\":\"x\"}', '$(site_time '+1 hour')')" > /dev/null; }
t7141_mail 1 '-1 hour'; T7141_R=$(t7141_row)
t7141_mail 2 '-1 hour'; t7141_mail 4 '-2 hours'; T7141_R="$T7141_R|$(t7141_row)|$(t7141_row 0)"
sq "UPDATE ka_posta SET odeslano = '$(site_time)', telo = NULL, dalsi_pokus = NULL, chyba = ''" > /dev/null
expect "4.1.8: one failed attempt is quiet, two and more warn with the number and the server's reason, delivered is fine again" "$T7141_R|$(t7141_row)" \
  "ok -|warning 2 message(s) could not be sent yet and wait for another attempt, see Settings → Mail why|warning 2 message(s) could not be sent yet and wait for another attempt, see Settings → Mail|ok -"
sq "DELETE FROM ka_posta; INSERT INTO ka_posta SELECT * FROM ka_t7141_posta; DROP TABLE ka_t7141_posta" > /dev/null
background_jobs resume
