echo "== 4.0.6: booking requests nobody answered are closed silently; the newsletter form keeps its chosen news"
background_jobs hold; background_jobs settle
X6340_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +bookings +newsletter +novinky +customers
X6340_HOURS=$(setting_or_empty booking_reminder_hours); setting booking_reminder_hours 0 # the closing does not depend on the reminders
# mail fails here, so every e-mail stays in the queue and is counted
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '1'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@example.cz')" > /dev/null
# open requests of earlier sections are put aside, so the counts here are this section's own
sq "DROP TABLE IF EXISTS ka_x6340_open; CREATE TABLE ka_x6340_open AS SELECT id FROM ka_bookings WHERE status = 'pending'; UPDATE ka_bookings SET status = 'declined' WHERE status = 'pending'" > /dev/null
X6340_SERVICE=$(sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('X6340 service', 60, 0, 1, 1); SELECT LAST_INSERT_ID();")
X6340_STAFF=$(sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('Person X6340', 'person-x6340@example.com', 1); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_booking_staff_services (staff_id, service_id) VALUES ($X6340_STAFF, $X6340_SERVICE);
  INSERT INTO ka_booking_hours (staff_id, weekday, time_from, time_to) VALUES ($X6340_STAFF, 1, '09:00', '12:00'), ($X6340_STAFF, 2, '09:00', '12:00'), ($X6340_STAFF, 3, '09:00', '12:00'), ($X6340_STAFF, 4, '09:00', '12:00'), ($X6340_STAFF, 5, '09:00', '12:00'), ($X6340_STAFF, 6, '09:00', '12:00'), ($X6340_STAFF, 7, '09:00', '12:00')" > /dev/null
X6340_CONTACT=$(sq "INSERT INTO ka_contacts (email, name, phone, source, created_at, updated_at) VALUES ('', 'Customer X6340', '', 'manual', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID();")
X6340_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events"); X6340_DAY=$(site_date '+5 days')
# x6340_request <name> <ended, as "-25 hours"> [status]: booked in March 2019 (the month of the report below); prints its id
x6340_request() { sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, hold_until, hold_reminded_at, token_hash, created_at, language, contact_id) VALUES ($X6340_SERVICE, $X6340_STAFF, '$(site_time "$2 -1 hour")', '$(site_time "$2")', '$1 X6340', '$1-x6340@example.com', '${3:-pending}', '$(site_time '-30 days')', '$(site_time '-30 days')', SHA2('token-$1-x6340', 256), '2019-03-10 10:00:00', '', $X6340_CONTACT); SELECT LAST_INSERT_ID();"; }
x6340_proposal() { sq "INSERT INTO ka_booking_proposals (booking_id, starts_at, ends_at) VALUES ($1, '$2', '$2' + INTERVAL 1 HOUR)" > /dev/null; }
x6340_remind() { app_db_php 'echo Kaleta\Core\Booking::remind($app);'; }
x6340_state() { sq "SELECT CONCAT_WS(' ', status, cancelled_by, IF(cancelled_at IS NULL, '-', 'closed'), IF(hold_until IS NULL, '-', 'held'), (SELECT COUNT(*) FROM ka_booking_proposals p WHERE p.booking_id = b.id)) FROM ka_bookings b WHERE id = $1"; }
x6340_mails() { sq "SELECT COUNT(*) FROM ka_posta WHERE komu LIKE '%-x6340@example.com'"; }
x6340_events() { sq "SELECT IFNULL(GROUP_CONCAT(severity, ' ', JSON_EXTRACT(data, '\$.count'), ' ', JSON_LENGTH(data, '\$.bookings') ORDER BY id), '-') FROM ka_events WHERE id > $X6340_EVENT AND type LIKE 'booking.%'"; }

X6340_GONE=$(x6340_request gone '-25 hours'); X6340_YOUNG=$(x6340_request young '-23 hours')
X6340_CHOICE=$(x6340_request choice '-10 days'); x6340_proposal "$X6340_CHOICE" "$X6340_DAY 10:00:00"; x6340_proposal "$X6340_CHOICE" "$(site_time '-2 days')"
X6340_OFFERED=$(x6340_request offered '-10 days'); x6340_proposal "$X6340_OFFERED" "$(site_time '-2 days')"
X6340_LATELY=$(x6340_request lately '-10 days'); x6340_proposal "$X6340_LATELY" "$(site_time '-2 hours')" # the staff have a day after the proposed time too
X6340_REFUSED=$(x6340_request refused '-10 days' declined); X6340_CAME=$(x6340_request came '-10 days' confirmed)

features -bookings
expect "4.0.6: with Bookings switched off nothing is closed" "$(x6340_remind)|$(x6340_state "$X6340_GONE")" "off|pending  - held 0"
features +bookings
expect "4.0.6: the hourly job closes the two requests that ended over a day ago, also with the reminders off" "$(x6340_remind)|$(x6340_state "$X6340_GONE")|$(x6340_state "$X6340_OFFERED")" "closed 2|declined expired closed - 0|declined expired closed - 0"
expect "4.0.6: the first day after it, a proposed time ahead or passed less than a day ago and other statuses stay as they were" \
  "$(x6340_state "$X6340_YOUNG")|$(x6340_state "$X6340_CHOICE")|$(x6340_state "$X6340_LATELY")|$(x6340_state "$X6340_REFUSED")|$(x6340_state "$X6340_CAME")" "pending  - held 0|pending  - held 2|pending  - held 1|declined  - held 0|confirmed  - held 0"
expect "4.0.6: no e-mail to anybody, one event for the run; the next run has nothing to do and says nothing" "$(x6340_remind)|$(x6340_mails)|$(x6340_events)" "off|0|info 2 2"
expect "4.0.6: what stays in the notice is the last day after its own or a proposed time, and the request with a proposed time ahead" "$(app_db_php 'echo Kaleta\Core\Booking::passedCount($db);')" "3"

# what the administration, the customer, Claude and the report say about it
expect "4.0.6: the detail says it expired and Kaleta closed it, not that somebody declined it in the administration" \
  "$(admin_page_as "module=bookings&action=detail&id=$X6340_GONE")|$(grep -c 'vypršelo bez odpovědi · .*(uzavřela Kaleta, zákazník nedostal žádný e-mail)' "$WORK/response")|$(response_has 'odmítnuto')|$(response_has 'action=propose')" "200|1|0|0"
expect "4.0.6: the detail of an open one says when it will be closed; with a proposed time ahead it does not" \
  "$(admin_page_as "module=bookings&action=detail&id=$X6340_YOUNG")|$(response_has 'případně po posledním navrženém, ji Kaleta sama uzavře')|$(admin_page_as "module=bookings&action=detail&id=$X6340_CHOICE")|$(response_has 'případně po posledním navrženém, ji Kaleta sama uzavře')" "200|1|200|0"
expect "4.0.6: the list labels it and finds the expired ones alone" \
  "$(admin_page_as "module=bookings&view=vse&status=expired&service=$X6340_SERVICE")|$(grep -c '<td>vypršelo bez odpovědi' "$WORK/response")|$(response_has 'refused X6340')" "200|2|0"
expect "4.0.6: … and the filter \"declined\" only what somebody declined" \
  "$(admin_page_as "module=bookings&view=vse&status=declined&service=$X6340_SERVICE")|$(grep -c '<td>odmítnuto' "$WORK/response")|$(grep -c '<td>vypršelo' "$WORK/response" || true)|$(response_has 'refused X6340')" "200|1|0|1"
# the customer's tokens are 32 hexadecimal characters
X6340_T1=$(openssl rand -hex 16); X6340_T2=$(openssl rand -hex 16); sq "UPDATE ka_bookings SET token_hash = SHA2('$X6340_T1', 256) WHERE id = $X6340_GONE; UPDATE ka_bookings SET token_hash = SHA2('$X6340_T2', 256) WHERE id = $X6340_REFUSED" > /dev/null
x6340_customer() { curl -s -o "$WORK/response" -w '%{http_code}' "$B/_booking/$1/$2"; }
expect "4.0.6: the customer's page says the time passed without a confirmation – not declined, not cancelled; a declined one as before" \
  "$(x6340_customer cancel "$X6340_T1")|$(response_has 'Termín této žádosti už uplynul a nebyl potvrzen')|$(response_has 'zrušen')|$(x6340_customer choose "$X6340_T1")|$(response_has 'name="proposal"')|$(x6340_customer cancel "$X6340_T2")|$(response_has 'Tento termín je zrušen')" "200|1|0|200|0|200|1"
mcp list_bookings "{\"from\":\"$(site_date '-12 days')\",\"status\":\"declined\",\"service\":$X6340_SERVICE}" > "$WORK/mcp-6340.json"
expect "4.0.6: list_bookings keeps the status and marks the expired ones; the note says once what that means" \
  "$(php -r '$r = json_decode(file_get_contents($argv[1]), true); $d = json_decode($r["result"]["content"][0]["text"] ?? "", true); $o = []; foreach ($d["bookings"] ?? [] as $b) { $o[] = strtok($b["name"], " ") . " " . $b["status"] . (($b["expired"] ?? false) === true ? " expired" : ""); } sort($o); echo implode(",", $o), "|", substr_count(json_encode($d), "nobody declined it");' -- "$WORK/mcp-6340.json")" "gone declined expired,offered declined expired,refused declined|1"
mcp get_contact "{\"id\":$X6340_CONTACT}" > "$WORK/mcp-6340.json"
expect "4.0.6: get_contact says it as list_bookings – the stored status and the mark" \
  "$(php -r '$r = json_decode(file_get_contents($argv[1]), true); $d = json_decode($r["result"]["content"][0]["text"] ?? "", true); $o = []; foreach ($d["timeline"] ?? [] as $e) { $o[] = $e["status"] . (($e["expired"] ?? false) === true ? " expired" : ""); } $o = array_count_values($o); ksort($o); echo json_encode($o);' -- "$WORK/mcp-6340.json")" '{"confirmed":1,"declined":1,"declined expired":2,"pending":3}'
X6340_SAID=""; for tool in confirm_booking decline_booking propose_booking_times cancel_booking; do mcp "$tool" "{\"id\":$X6340_GONE,\"confirm\":true,\"times\":[\"$X6340_DAY 09:00\"]}" > "$WORK/response"; X6340_SAID="$X6340_SAID$(response_has 'its time passed without an answer')$(response_has 'is declined' || true) "; done
expect "4.0.6: Claude answering or cancelling it is told that it expired, not that it is declined" "$X6340_SAID|$(x6340_mails)" "10 10 10 10 |0"
expect "4.0.6: the monthly report counts them apart from the refusals and from those waiting; the customer's timeline and the export for the person say the same" \
  "$(app_db_php '$s = Kaleta\Core\MonthlyReport::build($app, new DateTimeImmutable("2019-03-01"))["bookings"]["statuses"]; ksort($s); echo json_encode($s), "|"; $t = array_count_values(array_column(Kaleta\Core\Contacts::timeline($db, (int) $a[0]), "status")); echo $t["expired"], $t["declined"], "|", Kaleta\Core\PersonalData::find($db, "gone-x6340@example.com")["bookings"][0]["status"];' "$X6340_CONTACT")" \
  '{"confirmed":1,"declined":1,"expired":2,"pending":3}|21|expired'

# other times proposed from a page read before the request was closed: nothing attaches, nothing is sent, the staff are told
X6340_PROPOSE='$b = Kaleta\Core\Booking::find($db, (int) $a[0]); $b["status"] = "pending"; $e = Kaleta\Core\Booking::propose($app, $b, [$a[1] . " 09:00"], "", "admin"); echo $e === null ? "sent" : (str_contains($e, "answered or closed meanwhile") ? "refused" : "[" . $e . "]");'
X6340_HASH=$(sq "SELECT token_hash FROM ka_bookings WHERE id = $X6340_GONE")
expect "4.0.6: a proposal does not attach to a request closed meanwhile – no e-mail, the customer's link stays" \
  "$(app_db_php "$X6340_PROPOSE" "$X6340_GONE" "$X6340_DAY")|$(x6340_state "$X6340_GONE")|$(x6340_mails)|$(sq "SELECT token_hash = '$X6340_HASH' FROM ka_bookings WHERE id = $X6340_GONE")" "refused|declined expired closed - 0|0|1"
expect "4.0.6: … to an open one it does, which then stays open" "$(app_db_php "$X6340_PROPOSE" "$X6340_YOUNG" "$X6340_DAY")|$(sq "UPDATE ka_bookings SET starts_at = starts_at - INTERVAL 3 DAY, ends_at = ends_at - INTERVAL 3 DAY WHERE id = $X6340_YOUNG")$(x6340_remind)|$(x6340_state "$X6340_YOUNG")|$(x6340_mails)" "sent|off|pending  - held 1|1"

sq "UPDATE ka_booking_proposals SET starts_at = starts_at - INTERVAL 24 HOUR, ends_at = ends_at - INTERVAL 24 HOUR WHERE booking_id = $X6340_LATELY" > /dev/null
expect "4.0.6: a day after the last proposed time the request is closed as well" "$(x6340_remind)|$(x6340_state "$X6340_LATELY")|$(x6340_mails)" "closed 1|declined expired closed - 0|1"

# a backlog from before the update: 200 in a run, the rest in the next one; one event each
X6340_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events")
app_db_php 'for ($i = 0; $i < 203; $i++) { $db->insert("bookings", ["service_id" => (int) $a[0], "staff_id" => (int) $a[1], "starts_at" => $a[2], "ends_at" => $a[3], "status" => "pending", "token_hash" => hash("sha256", "backlog-x6340-" . $i), "created_at" => $a[2], "anonymised_at" => $a[3]]); }' "$X6340_SERVICE" "$X6340_STAFF" "$(site_time '-200 days')" "$(site_time '-199 days')"
expect "4.0.6: an old backlog, also without the person, is closed over several runs with one event each and no e-mail" "$(x6340_remind)|$(x6340_remind)|$(x6340_remind)|$(x6340_events)|$(x6340_mails)" "closed 200|closed 3|off|info 200 200,info 3 3|1"

sq "DELETE FROM ka_booking_proposals WHERE booking_id IN (SELECT id FROM ka_bookings WHERE service_id = $X6340_SERVICE); DELETE FROM ka_bookings WHERE service_id = $X6340_SERVICE; DELETE FROM ka_booking_hours WHERE staff_id = $X6340_STAFF; DELETE FROM ka_booking_staff_services WHERE staff_id = $X6340_STAFF;
  DELETE FROM ka_contacts WHERE id = $X6340_CONTACT; DELETE FROM ka_booking_staff WHERE id = $X6340_STAFF; DELETE FROM ka_booking_services WHERE id = $X6340_SERVICE; DELETE FROM ka_posta WHERE komu LIKE '%-x6340@example.com';
  UPDATE ka_bookings SET status = 'pending' WHERE id IN (SELECT id FROM ka_x6340_open); DROP TABLE ka_x6340_open; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES" > /dev/null
if [ -n "$X6340_HOURS" ]; then setting booking_reminder_hours "$X6340_HOURS"; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'booking_reminder_hours'" > /dev/null; fi

# ---------- the newsletter form: 41 newer items push the chosen ones out of the 40 newest ----------
X6340_NEWS=$(sq "SELECT IFNULL(MAX(idc), 0) FROM ka_novinky")
app_db_php '$tema = (int) $db->value("SELECT MIN(idt) FROM {kategorie}"); $add = fn (string $name, string $when, int $visible) => $db->insert("novinky", ["seo_link" => $name . "-6340", "titulek" => $name . " 6340", "uvod" => "", "text" => "", "tema" => $tema, "datum" => Kaleta\Core\Clock::at($when), "visible" => $visible]);
  $add("old-a", "-4000 days", 1); $add("old-b", "-4001 days", 1); $add("old-hidden", "-4002 days", 0); $add("old-other", "-4003 days", 1); for ($i = 1; $i <= 41; $i++) { $add("new" . $i, "-" . $i . " minutes", 1); }'
x6340_news() { sq "SELECT idc FROM ka_novinky WHERE seo_link = '$1-6340'"; }
X6340_A=$(x6340_news old-a); X6340_B=$(x6340_news old-b); X6340_H=$(x6340_news old-hidden); X6340_N=$(x6340_news new1); X6340_N5=$(x6340_news new5)
X6340_NL=$(sq "INSERT INTO ka_newsletters (subject, intro, news_mode, news_count, news_ids, status, created, changed) VALUES ('Letter 6340', '', 'chosen', 3, '$X6340_B,$X6340_N5,$X6340_H,$X6340_A', 'draft', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID();")
# x6340_boxes [checked]: the news ids the form lists (or only the ticked ones), in the order a browser sends them
x6340_boxes() { grep -o "name=\"news_ids\[\]\" value=\"[0-9]*\"${1:+ $1}" "$WORK/response" | sed 's/.*value="//;s/".*//' | paste -sd, -; }
x6340_save() { local id args=(); admin_page "module=newsletters&action=edit&id=$X6340_NL" > /dev/null; for id in $(x6340_boxes checked | tr ',' ' ') "$@"; do args+=(-d "news_ids[]=$id"); done
  jar_post "$JAR" "module=newsletters&action=save" -d "_csrf=$(csrf)" -d "id=$X6340_NL" -d "subject=Letter 6340" -d news_mode=chosen -d news_count=3 "${args[@]}"; }
X6340_TOP=$(sq "SELECT idc FROM ka_novinky WHERE visible = 1 AND smazano IS NULL AND datum <= '$(site_time)' ORDER BY datum DESC LIMIT 1") # may be an item of the installation
admin_page "module=newsletters&action=edit&id=$X6340_NL" > /dev/null
expect "4.0.6: the form ticks the chosen items that are still published, also older than the 40 newest, in their order; each item is there once, an unpublished one and other old ones never" \
  "$(x6340_boxes checked)|$(x6340_boxes | tr ',' '\n' | head -4 | paste -sd, -)|$(x6340_boxes | tr ',' '\n' | sort | uniq -d | wc -l | tr -d ' ')|$(x6340_boxes | tr ',' '\n' | wc -l | tr -d ' ')|$(response_has 'old-hidden 6340')|$(response_has 'old-other 6340')" \
  "$X6340_B,$X6340_N5,$X6340_A|$X6340_B,$X6340_N5,$X6340_A,$X6340_TOP|0|42|0|0"
x6340_save "$X6340_N"
expect "4.0.6: saving keeps the older chosen items and their order, a newly ticked one comes after them" "$(sq "SELECT news_ids FROM ka_newsletters WHERE id = $X6340_NL")" "$X6340_B,$X6340_N5,$X6340_A,$X6340_N"
admin_page "module=newsletters&action=new" > /dev/null
expect "4.0.6: a new newsletter lists the 40 newest, none ticked" "$(x6340_boxes | tr ',' '\n' | wc -l | tr -d ' ')|$(x6340_boxes checked)" "40|"
sq "DELETE FROM ka_newsletters WHERE id = $X6340_NL; DELETE FROM ka_novinky WHERE idc > $X6340_NEWS" > /dev/null
features --exact "$X6340_EXT"; background_jobs resume
