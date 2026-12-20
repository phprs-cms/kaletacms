echo "== 4.1.8: what the company gets about a form, an application, a report or a booking is in its language, not in the visitor's"
background_jobs hold
T7145_KEYS="'extensions', 'mail_from', 'site_email', 'site_language', 'whistleblowing_readers'"
sq "DROP TABLE IF EXISTS ka_t7145_set; CREATE TABLE ka_t7145_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T7145_KEYS)" > /dev/null
features +bookings +whistleblowing
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('site_email', 'site-t7145@example.cz'), ('site_language', 'cs')" > /dev/null
T7145_E0=$(sq "SELECT COALESCE(MAX(id), 0) FROM ka_events")
t7145_eml() { eml "$(grep -l "^X-Rcpt-To: $1" "$MAIL_SINK_DIR"/*.eml | sort | tail -1)" > "$WORK/t7145mail"; }
t7145_has() { contains -qF "$1" "$WORK/t7145mail" && echo 1 || echo 0; }
t7145_event() { sq "SELECT message FROM ka_events WHERE id > $T7145_E0 AND type = '$1' ORDER BY id DESC LIMIT 1"; }

# the visitor reads the German version while each of the notices is written
app_db_php 'use Kaleta\Core\Language; $s = $app->settings(); Language::set("de");
  $form = new Kaleta\Front\Forms($app); $element = ["id" => "t7145", "obsah" => ["nazev" => "Formular T7145", "prijemce" => "form-t7145@example.cz"]];
  (new ReflectionMethod($form, "notify"))->invoke($form, 7145, $element, [["Frage", "Haben Sie offen?"], ["Datei", "a.pdf (1 kB)", "x"]], "", "utm_source=x", "Produkt");
  (new ReflectionMethod(Kaleta\Core\Applications::class, "notifyRecipients"))->invoke(null, $app, 7145, ["prijemce" => "job-t7145@example.cz"], "Koch", [], "");
  echo Language::code();' > "$WORK/t7145code"
t7145_eml form-t7145@; T7145_R="$(t7145_has 'Téma:') $(t7145_has 'Poptávka v administraci') $(t7145_has 'Haben Sie offen?') $(t7145_has 'Thema:') $(t7145_has 'Hochgeladene')"
t7145_eml job-t7145@; T7145_R="$T7145_R|$(t7145_has 'Otevřete ji v administraci')|$(cat "$WORK/t7145code")"
expect "4.1.8: the notices of an enquiry and of an application are Czech for a Czech company, the visitor's words stay" "$T7145_R" "1 1 1 0 0|1|de"

T7145_S=$(sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('Cut T7145', 60, 0, 1, 0); SELECT LAST_INSERT_ID();")
T7145_P=$(sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('Eva T7145', '', 1); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at, language) VALUES ($T7145_S, $T7145_P, '$(site_time '+3 days')', '$(site_time '+3 days 1 hour')', 'Anna', 'anna-t7145@example.cz', 'confirmed', SHA2('t7145', 256), NOW(), 'de')" > /dev/null
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('t7145', 'x', 'Reader T7145', 'reader-t7145@example.cz', 2, '$(site_time)', '$(site_time)', 0, 'off')" > /dev/null
app_db_php 'Kaleta\Core\Language::set("de"); Kaleta\Core\Booking::cancel($app, Kaleta\Core\Booking::find($db, (int) $db->value("SELECT MAX(id) FROM {bookings}")), "customer");
  $readers = $db->value("SELECT idu FROM {uzivatele} WHERE user = \"t7145\""); $app->settings()->set("whistleblowing_readers", (string) $readers);
  $r = Kaleta\Core\Whistleblowing::submit($app, "T7145 report", "", "", null); echo is_array($r) ? $r["number"] : $r;' > "$WORK/t7145who"
t7145_eml reader-t7145@
expect "4.1.8: the notice and the event of a report and the event of a cancelled booking are Czech too" \
  "$(t7145_has 'oznamovacím kanálu')|$(t7145_event whistleblowing.received | grep -c 'přišlo nové oznámení')|$(t7145_event booking.cancelled | grep -c '^Termín byl zrušen')" "1|1|1"

sq "DELETE FROM ka_whistleblowing_cases WHERE number = '$(cat "$WORK/t7145who")'; DELETE FROM ka_uzivatele WHERE user = 't7145'; DELETE FROM ka_events WHERE id > $T7145_E0; DELETE FROM ka_bookings WHERE email = 'anna-t7145@example.cz'; DELETE FROM ka_booking_services WHERE name LIKE '% T7145'; DELETE FROM ka_booking_staff WHERE name LIKE '% T7145'; DELETE FROM ka_posta WHERE komu LIKE '%-t7145@example.cz'" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ($T7145_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t7145_set; DROP TABLE ka_t7145_set" > /dev/null
background_jobs resume
rm -f "$WORK"/t7145*
