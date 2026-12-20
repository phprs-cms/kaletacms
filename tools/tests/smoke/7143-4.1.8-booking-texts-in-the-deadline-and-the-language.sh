echo "== 4.1.8: a booking too late to cancel online gets no cancel link; the site's own booking texts only in the site's language"
background_jobs hold
T7143_KEYS="'extensions', 'booking_cancel_hours', 'booking_pending_mail', 'booking_declined_mail', 'booking_pending_thanks', 'company_phone', 'company_email', 'mail_from'"
sq "DROP TABLE IF EXISTS ka_t7143_set; CREATE TABLE ka_t7143_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T7143_KEYS)" > /dev/null
features +bookings
T7143_S=$(sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('Cut T7143', 60, 0, 1, 0); SELECT LAST_INSERT_ID();")
T7143_P=$(sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('Eva T7143', '', 1); SELECT LAST_INSERT_ID();")
# t7143_mail <method> <starts> <language> [arguments]: the text the customer gets
t7143_mail() { T7143_N=$((${T7143_N:-0}+1)); sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at, language) VALUES ($T7143_S, $T7143_P, '$(site_time "$2")', '$(site_time "$2 +1 hour")', 'Anna', 'n$T7143_N-t7143@example.cz', 'confirmed', SHA2('t7143$T7143_N', 256), NOW(), '$3')" > /dev/null
  app_db_php '$b = Kaleta\Core\Booking::find($db, (int) $db->value("SELECT MAX(id) FROM {bookings}")) + ["token" => "x7143"]; (new ReflectionMethod(Kaleta\Core\Booking::class, $a[0]))->invoke(null, $app, $b, ...json_decode($a[1] ?? "[]", true));' "$1" "${4:-[]}" > /dev/null
  eml "$(grep -l "^X-Rcpt-To: n$T7143_N-t7143@" "$MAIL_SINK_DIR"/*.eml | head -1)" > "$WORK/t7143mail"; }
t7143_has() { contains -qF "$1" "$WORK/t7143mail" && echo 1 || echo 0; }

sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('booking_cancel_hours', '24'), ('company_phone', '+420 571 000 714'), ('company_email', 'salon-t7143@example.cz')" > /dev/null
t7143_mail sendConfirmation '+3 hours' en; T7143_R="$(t7143_has '_booking/cancel/') $(t7143_has '_booking/ics/') $(t7143_has 'If you cannot come, please contact us.') $(t7143_has '+420 571 000 714, salon-t7143@example.cz')"
t7143_mail sendConfirmation '+30 hours' en; T7143_R="$T7143_R|$(t7143_has '_booking/cancel/') $(t7143_has 'please contact us')"
expect "4.1.8: the deadline has passed – no cancel link, whom to contact instead; before it the link as ever" "$T7143_R" "0 1 1 1|1 0"

sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('booking_pending_mail', 'Vlastní text T7143 pro {name}'), ('booking_declined_mail', 'Vlastní odmítnutí T7143'), ('booking_pending_thanks', 'Vlastní díky T7143')" > /dev/null
T7143_R=""
for l in '' cs en; do t7143_mail sendPending '+3 days' "$l"; T7143_R="$T7143_R$(t7143_has 'Vlastní text T7143 pro Anna')"; t7143_mail sendDeclined '+3 days' "$l" '[""]'; T7143_R="$T7143_R$(t7143_has 'Vlastní odmítnutí T7143') "; done
T7143_R="$T7143_R$(app_db_php 'use Kaleta\Core\Booking; $s = $app->settings(); Kaleta\Core\Language::setSite($s, "cs"); echo (int) str_contains(Booking::pendingThanks($s), "T7143"); Kaleta\Core\Language::setSite($s, "en"); echo Booking::pendingThanks($s) === Kaleta\Core\Language::t("Thank you, we have received your request and will get back to you soon. A note is on its way to your e-mail.") ? 1 : 0;')"
expect "4.1.8: the own texts go to customers of the site's default language, another version gets the built-in text in its language" "$T7143_R" "11 11 00 11"

sq "DELETE FROM ka_bookings WHERE email LIKE '%-t7143@example.cz'; DELETE FROM ka_booking_services WHERE name LIKE '% T7143'; DELETE FROM ka_booking_staff WHERE name LIKE '% T7143'; DELETE FROM ka_posta WHERE komu LIKE '%-t7143@example.cz'" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ($T7143_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t7143_set; DROP TABLE ka_t7143_set" > /dev/null
background_jobs resume
rm -f "$WORK/t7143mail"
