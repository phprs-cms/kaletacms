echo "== 4.1.8: after an outage of the mail server nobody gets 'booked' after 'cancelled' nor a reminder of an appointment already over"
background_jobs hold
T7142_KEYS="'extensions', 'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from', 'site_email', 'booking_pending_mail'"
sq "DROP TABLE IF EXISTS ka_t7142_set; CREATE TABLE ka_t7142_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T7142_KEYS)" > /dev/null
features +bookings
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '1'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@example.cz'), ('site_email', 'site-t7142@example.cz')" > /dev/null
T7142_S=$(sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('Cut T7142', 60, 0, 1, 0); SELECT LAST_INSERT_ID();")
T7142_P=$(sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('Eva T7142', 'eva-t7142@example.cz', 1); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_booking_staff_services (staff_id, service_id) VALUES ($T7142_P, $T7142_S)" > /dev/null
t7142_booking() { sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at, language) VALUES ($T7142_S, $T7142_P, '$(site_time "$3")', '$(site_time "$3 +1 hour")', '$1', '$1-t7142@example.cz', '$2', SHA2('$1', 256), '$(site_time '-3 days')', ''); SELECT LAST_INSERT_ID();"; }
# t7142_do <name of a private or public method> <id> [more arguments as JSON]
t7142_do() { app_db_php '$b = Kaleta\Core\Booking::find($db, (int) $a[1]) + ["token" => "x"]; $r = (new ReflectionMethod(Kaleta\Core\Booking::class, $a[0]))->invoke(null, $app, $b, ...json_decode($a[2] ?? "[]", true)); echo is_string($r) ? $r : (int) $r;' "$@" > /dev/null; }
# what still waits in the queue and would go out now: address (its name), subject kind by the dictionary-free part
t7142_queue() { sq "SELECT COALESCE(GROUP_CONCAT(SUBSTRING_INDEX(komu, '-', 1) ORDER BY idp SEPARATOR ' '), '') FROM ka_posta WHERE komu LIKE '%-t7142@example.cz' AND odeslano IS NULL AND telo IS NOT NULL"; }

T7142_A=$(t7142_booking anna confirmed '+3 days'); T7142_OTHER=$(t7142_booking otto confirmed '+3 days 2 hours')
t7142_do sendConfirmation "$T7142_A"; t7142_do notifyStaff "$T7142_A" '["new"]'; t7142_do sendConfirmation "$T7142_OTHER"; T7142_R=$(t7142_queue)
setting smtp_port "$MAIL_SINK_PORT"; t7142_do cancel "$T7142_A" '["admin"]'
expect "4.1.8: a cancelled booking drops its own waiting messages, another booking keeps its confirmation" "$T7142_R|$(t7142_queue)|$(sink_mails anna-t7142@example.cz) $(sink_mails eva-t7142@example.cz)" "anna eva otto|otto|1 1"

# a request: accepting it drops the acknowledgement to the customer, the notice to the staff stays (no other tells them)
setting smtp_port 1; sq "DELETE FROM ka_posta WHERE komu LIKE '%-t7142@example.cz'" > /dev/null
T7142_B=$(t7142_booking bara pending '+4 days'); t7142_do sendPending "$T7142_B"; t7142_do notifyStaff "$T7142_B" '["pending"]'; T7142_R=$(t7142_queue)
t7142_do confirm "$T7142_B" '["admin"]'; T7142_R="$T7142_R|$(t7142_queue)"
T7142_C=$(t7142_booking cyril pending '+5 days'); sq "DELETE FROM ka_posta WHERE komu LIKE '%-t7142@example.cz'" > /dev/null
t7142_do sendPending "$T7142_C"; t7142_do notifyStaff "$T7142_C" '["pending"]'; t7142_do decline "$T7142_C" '["", "admin"]'
expect "4.1.8: accepting a request drops the waiting acknowledgement, declining it also the notice that it waits for an answer" "$T7142_R|$(t7142_queue) $(sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 'cyril-t7142@example.cz' AND telo IS NOT NULL")" "bara eva|eva bara|cyril 1"

# the time passed while the messages waited
sq "DELETE FROM ka_posta WHERE komu LIKE '%-t7142@example.cz'" > /dev/null
T7142_D=$(t7142_booking dana confirmed '-2 hours'); t7142_do sendConfirmation "$T7142_D"; t7142_do sendReminder "$T7142_D"; t7142_do notifyStaff "$T7142_D" '["new"]'
T7142_E=$(t7142_booking emil confirmed '+2 hours'); t7142_do sendReminder "$T7142_E"
setting smtp_port "$MAIL_SINK_PORT"; sq "UPDATE ka_posta SET dalsi_pokus = '2020-01-01 00:00:00' WHERE komu LIKE '%-t7142@example.cz' AND telo IS NOT NULL" > /dev/null
app_db_php 'Kaleta\Core\Mail::processQueue($app->settings(), 500);' > /dev/null
expect "4.1.8: a confirmation and a reminder of an appointment that already started are dropped, one still ahead goes out" \
  "$(sq "SELECT GROUP_CONCAT(SUBSTRING_INDEX(komu, '-', 1), IF(odeslano IS NULL, '-', '+') ORDER BY idp SEPARATOR ' ') FROM ka_posta WHERE komu LIKE '%-t7142@example.cz'")" "dana- dana- eva- emil+"

sq "DELETE FROM ka_bookings WHERE email LIKE '%-t7142@example.cz'; DELETE FROM ka_booking_services WHERE name LIKE '% T7142'; DELETE FROM ka_booking_staff WHERE name LIKE '% T7142'; DELETE FROM ka_posta WHERE komu LIKE '%-t7142@example.cz'" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ($T7142_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t7142_set; DROP TABLE ka_t7142_set" > /dev/null
background_jobs resume
