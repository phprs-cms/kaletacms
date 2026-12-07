echo "== 4.0.6: a booking request whose time has passed – not accepted any more, still found, its proposed times live on"
background_jobs hold; background_jobs settle
H6310_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +bookings
# mail fails here, so every e-mail keeps its body in the queue
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '1'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@example.cz')" > /dev/null
# open requests of earlier sections are put aside, so the counts here are this section's own
sq "DROP TABLE IF EXISTS ka_h6310_open; CREATE TABLE ka_h6310_open AS SELECT id FROM ka_bookings WHERE status = 'pending'; UPDATE ka_bookings SET status = 'declined' WHERE status = 'pending'" > /dev/null
H6310_SERVICE=$(sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('H6310 service', 60, 0, 1, 1); SELECT LAST_INSERT_ID();")
H6310_STAFF=$(sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('Person H6310', 'person-h6310@example.com', 1); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_booking_staff_services (staff_id, service_id) VALUES ($H6310_STAFF, $H6310_SERVICE);
  INSERT INTO ka_booking_hours (staff_id, weekday, time_from, time_to) VALUES ($H6310_STAFF, 1, '09:00', '12:00'), ($H6310_STAFF, 2, '09:00', '12:00'), ($H6310_STAFF, 3, '09:00', '12:00'), ($H6310_STAFF, 4, '09:00', '12:00'), ($H6310_STAFF, 5, '09:00', '12:00'), ($H6310_STAFF, 6, '09:00', '12:00'), ($H6310_STAFF, 7, '09:00', '12:00')" > /dev/null
H6310_OLD=$(site_date '-3 days'); H6310_DAY=$(site_date '+5 days'); H6310_DAY2=$(site_date '+6 days')
# h6310_request <name> <start> <end> [token]: an open request; prints its id
h6310_request() { sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, hold_until, token_hash, created_at, language) VALUES ($H6310_SERVICE, $H6310_STAFF, '$2', '$3', '$1 H6310', '$1-h6310@example.com', 'pending', '$(site_time '-1 day')', SHA2('${4:-$(openssl rand -hex 16)}', 256), '$(site_time '-6 days')', ''); SELECT LAST_INSERT_ID();"; }
h6310_proposal() { sq "INSERT INTO ka_booking_proposals (booking_id, starts_at, ends_at) VALUES ($1, '$2 $3:00:00', '$2 $(($3 + 1)):00:00'); SELECT LAST_INSERT_ID();"; }
h6310_status() { sq "SELECT CONCAT(status, '|', starts_at) FROM ka_bookings WHERE id = $1"; }
h6310_mails() { sq "SELECT COUNT(*) FROM ka_posta WHERE komu = '$1-h6310@example.com'"; }
h6310_choose() { curl -s -o "$WORK/response" -w '%{http_code}' "$B/_booking/choose/$1" "${@:2}"; }
h6310_post() { local token; token=$(jar_csrf "$JAR" "module=bookings&action=detail&id=$2"); jar_post "$JAR" "module=bookings&action=$1" -d "_csrf=$token" -d "id=$2" "${@:3}"; }

H6310_GONE=$(h6310_request gone "$H6310_OLD 10:00:00" "$H6310_OLD 11:00:00")
H6310_NOW=$(h6310_request now "$(site_time '-10 minutes')" "$(site_time '+50 minutes')")
H6310_LIVE=$(h6310_request live "$H6310_DAY 09:00:00" "$H6310_DAY 10:00:00")

# the Bookings screen: only what can be accepted is in the badge and in "waiting"; the rest has its own line and label
expect "4.0.6: the badge and the fleet console count only requests that can still be accepted; the passed ones are counted apart" \
  "$(app_db_php 'echo Kaleta\Admin\Modules\Bookings::badge($app), "|", Kaleta\Fleet\Heartbeat::build($app)["bookings_pending"] ?? "-", "|", Kaleta\Core\Booking::passedCount($db);')" "1|1|2"
expect "4.0.6: the list says how many requests are open after their time and links to the open requests" \
  "$(admin_page_as 'module=bookings')|$(grep -A1 'data-bookings-passed' "$WORK/response" | grep -c 'status=pending&amp;view=vse.*: 2<')" "200|1"
expect "4.0.6: … where both are found, labelled, next to the one that can be accepted" \
  "$(admin_page_as 'module=bookings&status=pending&view=vse')|$(response_has 'gone H6310')|$(response_has 'now H6310')|$(response_has 'live H6310')|$(grep -o 'data-booking-passed' "$WORK/response" | wc -l | tr -d ' ')" "200|1|1|1|2"
expect "4.0.6: the detail of a passed request says so and offers other times and Decline, not Accept" \
  "$(admin_page_as "module=bookings&action=detail&id=$H6310_GONE")|$(response_has 'data-booking-passed')|$(response_has 'action=confirm')|$(response_has 'action=decline')|$(response_has 'id="propose-slots"')" "200|1|0|1|1"
expect "4.0.6: the detail of a request ahead offers all three as before" \
  "$(admin_page_as "module=bookings&action=detail&id=$H6310_LIVE")|$(response_has 'data-booking-passed')|$(response_has 'action=confirm')|$(response_has 'action=decline')|$(response_has 'id="propose-slots"')" "200|0|1|1|1"

# accepting: the administration (a form opened before), Claude, and a request read while its time was still ahead
h6310_post confirm "$H6310_GONE"
expect "4.0.6: a form sent for a passed request is refused with what to do instead; nothing changed, no e-mail" \
  "$(response_has 'Termín této žádosti už uplynul')|$(h6310_status "$H6310_GONE")|$(h6310_mails gone)" "1|pending|$H6310_OLD 10:00:00|0"
mcp confirm_booking "{\"id\":$H6310_NOW,\"confirm\":true}" > "$WORK/response"
expect "4.0.6: Claude cannot accept a request that has started, and is told to propose other times or decline" \
  "$(response_has 'propose other times or decline the request')|$(sq "SELECT status FROM ka_bookings WHERE id = $H6310_NOW")|$(h6310_mails now)" "1|pending|0"
expect "4.0.6: a time that comes between reading the request and writing the answer is refused by the write itself" \
  "$(app_db_php '$b = Kaleta\Core\Booking::find($db, (int) $a[0]); $b["starts_at"] = $a[1] . " 09:00:00"; $b["ends_at"] = $a[1] . " 10:00:00"; $e = (string) Kaleta\Core\Booking::confirm($app, $b, "admin"); echo str_contains($e, "has passed") ? "refused" : "[" . $e . "]";' "$H6310_GONE" "$H6310_DAY2")|$(h6310_status "$H6310_GONE")|$(h6310_mails gone)" \
  "refused|pending|$H6310_OLD 10:00:00|0"
h6310_post confirm "$H6310_LIVE"
expect "4.0.6: a request ahead is accepted as before and the customer gets the confirmation" "$(h6310_status "$H6310_LIVE")|$(h6310_mails live)" "confirmed|$H6310_DAY 09:00:00|1"

# the provider's one reminder, when nobody answered before the start (the hold ends there at the latest): it no longer tells them to accept
app_db_php 'Kaleta\Core\Booking::remind($app);' > /dev/null
expect "4.0.6: the reminder of a request that has started says its time has passed; nothing goes to the customer" \
  "$(sq "SELECT CONCAT(COUNT(*), '|', IFNULL(SUM(JSON_UNQUOTE(JSON_EXTRACT(telo, '\$.text')) LIKE '%Její termín už uplynul%'), 0), '|', IFNULL(SUM(JSON_UNQUOTE(JSON_EXTRACT(telo, '\$.text')) LIKE '%Přijměte ji tam%'), 0)) FROM ka_posta WHERE komu = 'person-h6310@example.com' AND predmet LIKE 'Stále čeká%'")|$(h6310_mails now)" "1|1|0|0"

# other times for a passed request: proposed in the administration, the customer picks one – its own time does not matter
h6310_post propose "$H6310_GONE" --data-urlencode "slots[]=$H6310_DAY 10:00" --data-urlencode "slots[]=$H6310_DAY 11:00"
expect "4.0.6: other times can be proposed for a passed request" "$(h6310_status "$H6310_GONE")|$(sq "SELECT COUNT(*) FROM ka_booking_proposals WHERE booking_id = $H6310_GONE")|$(h6310_mails gone)" "pending|$H6310_OLD 10:00:00|2|1"
H6310_TOKEN=$(openssl rand -hex 16); sq "UPDATE ka_bookings SET token_hash = SHA2('$H6310_TOKEN', 256) WHERE id = $H6310_GONE" > /dev/null
H6310_PICK=$(sq "SELECT id FROM ka_booking_proposals WHERE booking_id = $H6310_GONE AND starts_at = '$H6310_DAY 11:00:00'")
# one of the two passes while the customer thinks
sq "UPDATE ka_booking_proposals SET starts_at = '$H6310_OLD 09:00:00', ends_at = '$H6310_OLD 10:00:00' WHERE booking_id = $H6310_GONE AND id <> $H6310_PICK" > /dev/null
H6310_LATE=$(sq "SELECT id FROM ka_booking_proposals WHERE booking_id = $H6310_GONE AND id <> $H6310_PICK")
expect "4.0.6: the customer's page offers only the proposed time still ahead" "$(h6310_choose "$H6310_TOKEN")|$(response_has "name=\"proposal\" value=\"$H6310_PICK\"")|$(response_has "value=\"$H6310_LATE\"")" "200|1|0"
expect "4.0.6: the detail labels the proposed time that passed and says the customer can still pick the other" \
  "$(admin_page_as "module=bookings&action=detail&id=$H6310_GONE")|$(grep -o 'data-proposal-passed' "$WORK/response" | wc -l | tr -d ' ')|$(response_has 'Zákazník si pořád může vybrat')" "200|1|1"
expect "4.0.6: picking the passed one from an older page is refused as passed, not as taken, and the other stays on offer" \
  "$(h6310_choose "$H6310_TOKEN" -d "proposal=$H6310_LATE")|$(response_has 'Tento čas už uplynul')|$(response_has "value=\"$H6310_PICK\"")|$(h6310_status "$H6310_GONE")" "200|1|1|pending|$H6310_OLD 10:00:00"
expect "4.0.6: the customer accepts the proposed time ahead although the request's own time has passed" \
  "$(h6310_choose "$H6310_TOKEN" -d "proposal=$H6310_PICK")|$(h6310_status "$H6310_GONE")|$(h6310_mails gone)" "200|confirmed|$H6310_DAY 11:00:00|2"

# every proposed time has passed: a page that says so, with nothing to press; a form sent anyway changes nothing
H6310_TOKEN2=$(openssl rand -hex 16); H6310_DEAD=$(h6310_request dead "$H6310_OLD 11:00:00" "$H6310_OLD 12:00:00" "$H6310_TOKEN2"); H6310_P=$(h6310_proposal "$H6310_DEAD" "$(site_date '-2 days')" 10)
expect "4.0.6: all proposed times have passed – the customer's page says so and offers nothing" \
  "$(h6310_choose "$H6310_TOKEN2")|$(response_has 'Nabídnuté termíny už uplynuly')|$(response_has 'name="proposal"')" "200|1|0"
expect "4.0.6: … a form sent anyway is refused with the same page" \
  "$(h6310_choose "$H6310_TOKEN2" -d "proposal=$H6310_P")|$(response_has 'Nabídnuté termíny už uplynuly')|$(h6310_status "$H6310_DEAD")|$(h6310_mails dead)" "200|1|pending|$H6310_OLD 11:00:00|0"
h6310_post decline "$H6310_DEAD"
expect "4.0.6: a passed request can be declined, and nothing closed the other one by itself" "$(h6310_status "$H6310_DEAD")|$(sq "SELECT status FROM ka_bookings WHERE id = $H6310_NOW")" "declined|$H6310_OLD 11:00:00|pending"

# forgotten long ago, or without the person: in the list, but not in the notice – clearing it must not take an e-mail to the customer
h6310_request ancient "$(site_date '-90 days') 10:00:00" "$(site_date '-90 days') 11:00:00" > /dev/null
H6310_BLANK=$(h6310_request blank "$H6310_OLD 09:00:00" "$H6310_OLD 10:00:00"); app_db_php "Kaleta\\Core\\Booking::anonymise(\$app, $H6310_BLANK);" > /dev/null
expect "4.0.6: the notice leaves out requests older than 30 days and anonymised ones; the list still has them" \
  "$(app_db_php 'echo Kaleta\Core\Booking::passedCount($db);')|$(admin_page_as 'module=bookings&status=pending&view=vse')|$(response_has 'ancient H6310')|$(response_has "action=detail&amp;id=$H6310_BLANK\"")" "1|200|1|1"
expect "4.0.6: without an e-mail address the detail names only Decline, not other times" \
  "$(admin_page_as "module=bookings&action=detail&id=$H6310_BLANK")|$(response_has 'Pořád ji můžete odmítnout')|$(response_has 'navrhněte jiné termíny')|$(response_has 'není žádný volný čas')|$(response_has 'id="propose-slots"')" "200|1|0|0|0"
sq "DELETE FROM ka_booking_hours WHERE staff_id = $H6310_STAFF" > /dev/null
expect "4.0.6: … and with no free time it says why no times can be proposed" \
  "$(admin_page_as "module=bookings&action=detail&id=$H6310_NOW")|$(response_has 'Pořád ji můžete odmítnout')|$(response_has 'navrhněte jiné termíny')|$(response_has 'není žádný volný čas')|$(response_has 'id="propose-slots"')" "200|1|0|1|0"

sq "DELETE FROM ka_booking_proposals WHERE booking_id IN (SELECT id FROM ka_bookings WHERE service_id = $H6310_SERVICE); DELETE FROM ka_bookings WHERE service_id = $H6310_SERVICE; DELETE FROM ka_booking_hours WHERE staff_id = $H6310_STAFF; DELETE FROM ka_booking_staff_services WHERE staff_id = $H6310_STAFF;
  DELETE FROM ka_booking_staff WHERE id = $H6310_STAFF; DELETE FROM ka_booking_services WHERE id = $H6310_SERVICE; DELETE FROM ka_posta WHERE komu LIKE '%-h6310@example.com';
  UPDATE ka_bookings SET status = 'pending' WHERE id IN (SELECT id FROM ka_h6310_open); DROP TABLE ka_h6310_open; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES" > /dev/null
features --exact "$H6310_EXT"; background_jobs resume
