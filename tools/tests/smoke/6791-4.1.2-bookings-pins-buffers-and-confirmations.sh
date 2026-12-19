echo "== 4.1.2: bookings – a form fixed to somebody switched off, the buffer of the booking before, accepting under the lock of the person, no reminder right after the confirmation"
background_jobs hold
T6791_KEYS="'extensions', 'company_hours', 'booking_reminder_hours', 'booking_lead_hours', 'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'"
sq "DROP TABLE IF EXISTS ka_t6791_set; CREATE TABLE ka_t6791_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T6791_KEYS)" > /dev/null
features +bookings
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_hours', 'Po-Ne 11:00-00:00'), ('booking_reminder_hours', '24'), ('booking_lead_hours', '0'), ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '1'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@example.cz')" > /dev/null
t6791_service() { sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('$1 T6791', 60, $2, 1, $3); SELECT LAST_INSERT_ID();"; }
t6791_person() { sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('$1 T6791', '', 1); SELECT LAST_INSERT_ID();"; }
T6791_COLOUR=$(t6791_service Colour 30 0); T6791_CUT=$(t6791_service Cut 0 1); T6791_EVA=$(t6791_person Eva); T6791_JANA=$(t6791_person Jana)
sq "INSERT INTO ka_booking_staff_services (staff_id, service_id) VALUES ($T6791_EVA, $T6791_COLOUR), ($T6791_EVA, $T6791_CUT), ($T6791_JANA, $T6791_COLOUR), ($T6791_JANA, $T6791_CUT)" > /dev/null
T6791_DAY=$(site_date '+3 days')
t6791_slots() { curl -s "$B/_booking/slots?service=$1&staff=$2&day=$T6791_DAY" | grep -o '"[0-9][0-9]:[0-9][0-9]"' | tr -d '"' | tr '\n' ' '; }

# the site's hours close at 00:00: the person without hours of their own is offered until midnight
expect "4.1.2: opening hours until 00:00 – booking times until midnight" "$(t6791_slots "$T6791_CUT" "$T6791_EVA")" "11:00 12:00 13:00 14:00 15:00 16:00 17:00 18:00 19:00 20:00 21:00 22:00 23:00 "

# the buffer: Colour 11–12 with 30 minutes after it
t6791_book() { app_db_php '[$b, $e] = Kaleta\Core\Booking::book($app, ["service_id" => $a[0], "staff_id" => $a[1], "slot" => $a[2], "name" => "Test", "email" => $a[3] . "-t6791@example.cz", "by" => "customer"]); echo $b["id"] ?? $e;' "$@"; }
T6791_FIRST=$(t6791_book "$T6791_COLOUR" "$T6791_EVA" "$T6791_DAY 11:00" colour)
expect "4.1.2: after a booking its own buffer is kept free also from a service without one" \
  "$([ "$T6791_FIRST" -gt 0 ] && echo booked)|$(t6791_slots "$T6791_CUT" "$T6791_EVA" | cut -c1-12)|$(t6791_book "$T6791_CUT" "$T6791_EVA" "$T6791_DAY 12:00" cut)" "booked|13:00 14:00 |taken"

# fixed to Eva, who is then switched off: no times of others, the owner is told; switched on again the form is back
mcp vytvor_stranku '{"titulek":"Rezervace T6791","adresa":"rezervace-t6791","zobrazit":true}' > "$WORK/response"; mcp_text
T6791_PAGE=$(grep -o '"id":[0-9]*' "$WORK/text" | head -1 | sed 's/"id"://')
t6791_build() { mcp stavba_uloz "{\"id\":${T6791_PAGE:-0},\"publikovat\":true,\"stavba\":{\"v\":1,\"deti\":[{\"typ\":\"sekce\",\"deti\":[{\"id\":\"rz6791\",\"typ\":\"rezervace\",\"obsah\":{\"sluzba\":$1,\"osoba\":$2}}]}]}}" > "$WORK/response"; mcp_text; }
t6791_page() { curl -s -o "$WORK/t6791.html" "$B/rezervace-t6791"; echo "$(grep -c 'data-rezervace="rz6791"' "$WORK/t6791.html")/$(grep -c 'class="ka-rezervace-prazdne"' "$WORK/t6791.html")"; }
t6791_warned() { contains -q 'fixed to a' "$WORK/text" && echo warned || echo -; }
t6791_build "$T6791_COLOUR" "$T6791_EVA"; T6791_R="$(t6791_page) $(t6791_warned)"
sq "UPDATE ka_booking_staff SET active = 0 WHERE id = $T6791_EVA" > /dev/null; t6791_build "$T6791_COLOUR" "$T6791_EVA"; T6791_R="$T6791_R|$(t6791_page) $(t6791_warned)"
admin_page_as "module=pages&action=builder&id=${T6791_PAGE:-0}" > /dev/null; T6791_EDITOR=$(response_has_text 'má napevno osobu')
mcp site_audit '{}' > "$WORK/response"; mcp_text; T6791_R="$T6791_R $(t6791_warned)"
sq "UPDATE ka_booking_staff SET active = 1 WHERE id = $T6791_EVA; UPDATE ka_booking_services SET active = 0 WHERE id = $T6791_COLOUR" > /dev/null; t6791_build "$T6791_COLOUR" 0; T6791_R="$T6791_R|$(t6791_page) $(t6791_warned)"
sq "UPDATE ka_booking_services SET active = 1 WHERE id = $T6791_COLOUR" > /dev/null; t6791_build "$T6791_COLOUR" 0; T6791_R="$T6791_R|$(t6791_page) $(t6791_warned)"
expect "4.1.2: a Booking element fixed to a person or a service switched off offers nothing and the check says why, also the builder's" "$T6791_R|$T6791_EDITOR" "1/0 -|0/1 warned warned|0/1 warned|1/0 -|1"

# accepting a request whose hold ran out while a visitor books the same time (the transaction of book(), still open)
t6791_request() { sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, hold_until, token_hash, created_at, language) VALUES ($T6791_CUT, $T6791_JANA, '$2', '$3', '$1', '$1-t6791@example.cz', 'pending', '$(site_time '-1 hour')', SHA2('$1', 256), '$(site_time '-3 days')', ''); SELECT LAST_INSERT_ID();"; }
t6791_confirm() { app_db_php 'echo Kaleta\Core\Booking::confirm($app, Kaleta\Core\Booking::find($db, (int) $a[0]), "admin") ?? "accepted";' "$1"; }
T6791_LATE=$(t6791_request late "$T6791_DAY 15:00:00" "$T6791_DAY 16:00:00")
(cd "$WORK/web" && exec php -r 'require "system/bootstrap.php"; $db = (new Kaleta\Core\App(require "config.php"))->db(); $db->transaction(function ($db) use ($argv) { $db->all("SELECT id FROM {booking_staff} WHERE id = ? FOR UPDATE", [$argv[1]]);
  $db->run("INSERT INTO {bookings} (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at, language) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)", [$argv[2], $argv[1], "$argv[3] 15:00:00", "$argv[3] 16:00:00", "Visitor", "visitor-t6791@example.cz", "confirmed", hash("sha256", "visitor6791"), ""]);
  echo "open\n"; sleep(2); });' "$T6791_JANA" "$T6791_CUT" "$T6791_DAY") > "$WORK/t6791lock" & T6791_HOLD=$!
for i in $(seq 1 40); do grep -q open "$WORK/t6791lock" 2>/dev/null && break; sleep 0.1; done
T6791_R=$(t6791_confirm "$T6791_LATE"); wait "$T6791_HOLD"
expect "4.1.2: the request is refused as taken – one confirmed booking at the time, no e-mail to the other customer" \
  "${T6791_R%% –*}|$(sq "SELECT COUNT(*) FROM ka_bookings WHERE staff_id = $T6791_JANA AND starts_at = '$T6791_DAY 15:00:00' AND status = 'confirmed'")|$(sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 'late-t6791@example.cz'")" \
  "This time has been taken meanwhile|1|0"

# accepted inside the reminder window = the confirmation only; accepted earlier = reminded in time, once
T6791_SOON=$(t6791_request soon "$(site_time '+5 hours')" "$(site_time '+6 hours')"); T6791_FAR=$(t6791_request far "$(site_time '+50 hours')" "$(site_time '+51 hours')")
T6791_R="$(t6791_confirm "$T6791_SOON") $(t6791_confirm "$T6791_FAR")"
# the customer picks a proposed time inside the window (the day is tomorrow at this hour at the latest)
T6791_PICK=$(t6791_request pick "$(site_time '+70 hours')" "$(site_time '+71 hours')")
T6791_SLOT=$(app_db_php '$s = Kaleta\Core\Booking::service($db, (int) $a[0]); foreach ([date("Y-m-d"), date("Y-m-d", strtotime("+1 day"))] as $d) { foreach (array_keys(Kaleta\Core\Booking::availability($app, $s, (int) $a[1], $d, null, true)) as $t) { if ("$d $t" > date("Y-m-d H:i", strtotime("+1 hour")) && "$d $t" < date("Y-m-d H:i", strtotime("+23 hours"))) { echo "$d $t"; exit; } } }' "$T6791_CUT" "$T6791_EVA")
sq "UPDATE ka_bookings SET staff_id = $T6791_EVA WHERE id = $T6791_PICK" > /dev/null
T6791_PROPOSAL=$(sq "INSERT INTO ka_booking_proposals (booking_id, starts_at, ends_at) VALUES ($T6791_PICK, '$T6791_SLOT:00', '$T6791_SLOT:00' + INTERVAL 1 HOUR); SELECT LAST_INSERT_ID();")
T6791_R="$T6791_R $(app_db_php 'echo Kaleta\Core\Booking::acceptProposal($app, Kaleta\Core\Booking::find($db, (int) $a[0]), (int) $a[1]) ?? "picked";' "$T6791_PICK" "$T6791_PROPOSAL")"
t6791_mails() { for n in soon far pick; do sq "SELECT COUNT(*) FROM ka_posta WHERE komu = '$n-t6791@example.cz'"; done | tr '\n' ' '; }
app_db_php 'Kaleta\Core\Booking::remind($app);' > /dev/null; T6791_R="$T6791_R|$(t6791_mails)"
t6791_reminded() { mcp list_bookings '{"status":"all"}' > "$WORK/response"; mcp_text; for n in soon far pick; do php -r 'foreach (json_decode((string) file_get_contents($argv[1]), true)["bookings"] ?? [] as $b) { if ($b["email"] === $argv[2]) { echo $b["reminded"] ? "yes " : "no "; } }' -- "$WORK/text" "$n-t6791@example.cz"; done; }
t6791_detail() { admin_page_as "module=bookings&action=detail&id=$1" > /dev/null; echo "$(response_has_text 'není potřeba – ')$(response_has_text '<dd>odeslána ')$(response_has_text '<dd>zatím ne')"; }
T6791_SAYS="$(t6791_reminded)$(t6791_detail "$T6791_SOON") $(t6791_detail "$T6791_PICK") $(t6791_detail "$T6791_FAR")"
sq "UPDATE ka_bookings SET starts_at = starts_at - INTERVAL 30 HOUR, ends_at = ends_at - INTERVAL 30 HOUR WHERE id = $T6791_FAR" > /dev/null
app_db_php 'Kaleta\Core\Booking::remind($app); Kaleta\Core\Booking::remind($app);' > /dev/null
expect "4.1.2: accepted inside the reminder window – only the confirmation; accepted before it – the confirmation and later one reminder" "$T6791_R|$(t6791_mails)" "accepted accepted picked|1 1 1 |1 2 1 "
expect "4.1.2: only a reminder that went out is called sent – in the administration and over MCP" "$T6791_SAYS|$(t6791_reminded)$(t6791_detail "$T6791_FAR")" "no no no 100 100 001|no yes no 010"

sq "DELETE FROM ka_bookings WHERE email LIKE '%-t6791@example.cz'; DELETE FROM ka_booking_services WHERE name LIKE '% T6791'; DELETE FROM ka_booking_staff WHERE name LIKE '% T6791'; DELETE FROM ka_posta WHERE komu LIKE '%-t6791@example.cz'; DELETE FROM ka_stranky WHERE ids = ${T6791_PAGE:-0}" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ($T6791_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t6791_set; DROP TABLE ka_t6791_set" > /dev/null
background_jobs resume
rm -f "$WORK"/t6791*
