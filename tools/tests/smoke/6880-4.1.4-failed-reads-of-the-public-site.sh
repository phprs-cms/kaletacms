echo "== 4.1.4: opening-hours exceptions, business facts and the booking set-up that cannot be read – the page shows without wrong information, is not cached and the log has one line"
T6880_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +bookings
T6880_LOG="$WORK/web/storage/log/chyby.log"; cp "$T6880_LOG" "$WORK/t6880-log" 2>/dev/null || : > "$WORK/t6880-log"
T6880_HOURS=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_hours'"); T6880_TYPE=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_type'")
# open around the clock, but closed today by an exception the notice bar shows
sq "REPLACE INTO ka_nastaveni VALUES ('company_hours', 'Mo-Su 0:00-24:00'), ('company_type', 'LocalBusiness');
  INSERT INTO ka_hours_exceptions (date_from, date_to, closed, hours, note, notice_days, proposed, created_at) VALUES ('$(site_date now)', '$(site_date '+1 day')', 1, '', 'T6880 holiday', 7, 0, '$(site_time)');
  INSERT INTO ka_facts (fact_key, language, label, type, value, updated_at) VALUES ('t6880', '', 'T6880', 'text', 'FACT-6880', '$(site_time)')" > /dev/null
sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, price_text, description, active, requires_confirmation, sort_order) VALUES ('T6880 service', 30, 0, '', '', 1, 0, 0);
  INSERT INTO ka_booking_staff (name, email, active, sort_order) VALUES ('T6880 person', 't6880@example.com', 1, 0);
  INSERT INTO ka_booking_staff_services (staff_id, service_id) SELECT m.id, s.id FROM ka_booking_staff m, ka_booking_services s WHERE m.name = 'T6880 person' AND s.name = 'T6880 service'" > /dev/null
T6880_SERVICE=$(sq "SELECT id FROM ka_booking_services WHERE name = 'T6880 service'")
mcp create_page '{"title":"T6880 page","slug":"t6880-page","visible":true,"text":"<p>Status: {{hours.status}}. Fact: {{fact.t6880}}. End.</p>"}' > /dev/null
mcp create_page '{"title":"T6880 booking","slug":"t6880-booking","visible":true,"text":"<p>x</p>"}' > /dev/null
T6880_PAGE=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 't6880-booking'")
sq "UPDATE ka_stranky SET stavba = '{\"v\":1,\"deti\":[{\"id\":\"h6880\",\"typ\":\"nadpis\",\"znacka\":\"h2\",\"obsah\":{\"text\":\"Heading-6880\"}},{\"id\":\"r6880\",\"typ\":\"rezervace\",\"obsah\":{\"sluzba\":\"$T6880_SERVICE\"}}]}' WHERE ids = ${T6880_PAGE:-0}" > /dev/null
# <page>: the code / the pages it left in the cache
t6880_load() { rm -f "$WORK"/web/storage/cache/stranky/*.html; curl -s -A "Mozilla/5.0 test" -o "$WORK/response" -w '%{http_code}/' "$B/$1"; { ls "$WORK/web/storage/cache/stranky" 2>/dev/null | grep -c '\.html$' || true; } | tr -d '\n'; }
# <table> <page>: the same while the table is away, then the new lines of the log that name the table
t6880_broken() {
  local before; before=$(wc -l < "$T6880_LOG" 2>/dev/null || echo 0)
  sq "RENAME TABLE ka_$1 TO ka_t6880_kept" > /dev/null; t6880_load "$2"; sq "RENAME TABLE ka_t6880_kept TO ka_$1" > /dev/null
  printf '/%s' "$(tail -n +$((before + 1)) "$T6880_LOG" | grep -c "ka_$1" || true)"
}
t6880_says() { if grep -q "$1" "$WORK/response"; then echo yes; else echo no; fi; }
expect "4.1.4: the page says it is closed today and shows the fact; it is cached" "$(t6880_load t6880-page)|$(t6880_says 'T6880 holiday')|$(t6880_says 'Fact: FACT-6880')" "200/1|yes|yes"
T6880_R=$(t6880_broken hours_exceptions t6880-page)
expect "4.1.4: without the exceptions the page shows, claims no opening status, is not cached and the log has one line" "$T6880_R|$(t6880_says 'Status: \. Fact: FACT-6880')" "200/0/1|yes"
T6880_R=$(t6880_broken facts t6880-page)
expect "4.1.4: without the facts the page shows with nothing in their place, is not cached, one line in the log" "$T6880_R|$(t6880_says 'T6880 holiday). Fact: \. End')" "200/0/1|yes"
expect "4.1.4: the next load is whole and cached again" "$(t6880_load t6880-page)|$(t6880_says 'Fact: FACT-6880')" "200/1|yes"
T6880_OK="$(t6880_load t6880-booking)|$(t6880_says 'data-rezervace')"
T6880_R=$(t6880_broken booking_services t6880-booking)
expect "4.1.4: without the booking services the rest of the page shows, not cached, one line in the log" "$T6880_OK|$T6880_R|$(t6880_says 'Heading-6880')|$(t6880_says 'data-rezervace')" "200/0|yes|200/0/1|yes|no"
# free times are never offered as if there were no exception, and never answered as "no such service"
T6880_DAYS="_booking/days?service=$T6880_SERVICE&staff=0&month=$(site_time now Y-m)"
T6880_R="$(t6880_broken hours_exceptions "$T6880_DAYS")|$(t6880_broken booking_staff "$T6880_DAYS")"
expect "4.1.4: free times are an error while the exceptions or the people cannot be read" "$T6880_R" "500/0/1|500/0/1"
sq "RENAME TABLE ka_hours_exceptions TO ka_t6880_kept" > /dev/null; mcp list_hours '{}' > "$WORK/response"; sq "RENAME TABLE ka_t6880_kept TO ka_hours_exceptions" > /dev/null
expect "4.1.4: Claude gets an error, not an empty list of exceptions" "$(t6880_says '"exceptions')|$(mcp list_hours '{}' | grep -c 'T6880 holiday')" "no|1"
sq "DELETE FROM ka_stranky WHERE seo_link IN ('t6880-page', 't6880-booking'); DELETE FROM ka_hours_exceptions WHERE note = 'T6880 holiday'; DELETE FROM ka_facts WHERE fact_key = 't6880';
  DELETE FROM ka_booking_staff_services WHERE service_id = ${T6880_SERVICE:-0}; DELETE FROM ka_booking_services WHERE id = ${T6880_SERVICE:-0}; DELETE FROM ka_booking_staff WHERE name = 'T6880 person';
  UPDATE ka_nastaveni SET hodnota = '$T6880_HOURS' WHERE promenna = 'company_hours'; UPDATE ka_nastaveni SET hodnota = '$T6880_TYPE' WHERE promenna = 'company_type'" > /dev/null
features --exact "$T6880_EXT"
cp "$WORK/t6880-log" "$T6880_LOG"; rm -f "$WORK"/t6880* "$WORK"/web/storage/cache/stranky/*.html
