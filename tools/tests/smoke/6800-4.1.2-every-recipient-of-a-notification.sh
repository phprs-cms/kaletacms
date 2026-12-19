echo "== 4.1.2: a queued notification keeps its whole recipient list; an address the mail server refuses for good is shown to the administrator and does not stop the others"
T6800_FROM=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'mail_from'"); setting mail_from web@t6800.example
smtp_down
T6800_LONG=$(php -r 'echo implode(", ", array_map(fn (int $i): string => "prijemce-cislo-$i-s-dlouhym-jmenem@t6800.example", range(1, 5)));')
app_db_settings_php 'Kaleta\Core\Mail::send($s, $a[0], "T6800 long", "Text.");' "$T6800_LONG" > /dev/null
smtp_up; sq "UPDATE ka_posta SET dalsi_pokus = '$(site_time '-1 minute')' WHERE predmet = 'T6800 long'" > /dev/null
app_db_settings_php 'Kaleta\Core\Mail::processQueue($s, only: [(int) $db->value("SELECT idp FROM {posta} WHERE predmet = ?", ["T6800 long"])]);'
t6800_rcpt() { grep -l "^X-Rcpt-To: .*$1" "$MAIL_SINK_DIR"/*.eml 2>/dev/null | head -1 | xargs -I{} sed -n '1s/^X-Rcpt-To: //p' {} | tr -d '\r'; }
expect "4.1.2: the retry of a message to five long addresses (over 190 characters) goes to all five" \
  "${#T6800_LONG}|$(sq "SELECT CONCAT(odeslano IS NOT NULL, '|', telo IS NULL, '|', CHAR_LENGTH(komu)) FROM ka_posta WHERE predmet = 'T6800 long'")|$(t6800_rcpt prijemce-cislo-1-s)" "243|1|1|190|$T6800_LONG"
t6800_health() { boot_php 'foreach (Kaleta\Core\Language::runWith("en", fn () => Kaleta\Core\Health::checks($app), "admin-") as $c) { if (str_contains(json_encode($c), "Mail delivery")) { echo str_contains(json_encode($c), "did not reach every recipient") ? "warned" : "silent"; } }'; }
T6800_BEFORE=$(t6800_health)
app_db_settings_php 'Kaleta\Core\Mail::send($s, "info@t6800.example, odmitnout.byvaly@t6800.example", "T6800 refused", "Text.");' > /dev/null
check "4.1.2: the mail log names the refused address and the server's answer at the sent message" 200 "/admin.php?module=settings&tab=mail" "odmitnout.byvaly@t6800.example – "
expect "4.1.2: the living address got the message once, nothing waits for another attempt; System status warns about it" \
  "$(t6800_rcpt info@t6800.example)|$(sq "SELECT CONCAT(odeslano IS NOT NULL, '|', telo IS NULL, '|', dalsi_pokus IS NULL, '|', chyba LIKE 'odmitnout.byvaly@t6800.example – %550 5.1.1%') FROM ka_posta WHERE predmet = 'T6800 refused'")|$T6800_BEFORE|$(t6800_health)" \
  "info@t6800.example|1|1|1|1|silent|warned"
# the log shows 30 messages – the one System status speaks of is among them also after 30 later ones
sq "INSERT INTO ka_posta (komu, predmet, vytvoreno, odeslano) VALUES $(php -r 'echo implode(", ", array_fill(0, 31, "(\x27later@t6800.example\x27, \x27T6800 later\x27, \x27$argv[1]\x27, \x27$argv[1]\x27)"));' -- "$(site_time)")" > /dev/null
check "4.1.2: the refused address stays in the mail log for as long as System status warns" 200 "/admin.php?module=settings&tab=mail" "odmitnout.byvaly@t6800.example – "
sq "DELETE FROM ka_posta WHERE predmet LIKE 'T6800 %'" > /dev/null
setting mail_from "$T6800_FROM"
