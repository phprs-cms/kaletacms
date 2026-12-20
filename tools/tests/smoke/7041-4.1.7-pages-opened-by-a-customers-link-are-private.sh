echo "== 4.1.7: a page whose address is the customer's key carries no analytics, head code or chat widget, and the key stays out of the 404 log"
S7041_OLD="$(setting_stored ga4_id)|$(setting_stored plausible_domain)"; S7041_HEAD=$(setting_stored head_code)
setting ga4_id G-S7041; setting plausible_domain s7041.example; setting head_code '<script src="https://chat.example.test/s7041.js"></script>'
S7041_BOOKING=cafe7041cafe7041cafe7041cafe7041; S7041_SUB=beef7041beef7041beef7041beef7041
sq "INSERT INTO ka_booking_services (name, duration_min) VALUES ('Sluzba S7041', 30)" > /dev/null
sq "INSERT INTO ka_booking_staff (name) VALUES ('Osoba S7041')" > /dev/null
sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, token_hash, created_at)
  SELECT (SELECT MAX(id) FROM ka_booking_services), (SELECT MAX(id) FROM ka_booking_staff), '$(site_time)' + INTERVAL 10 DAY, '$(site_time)' + INTERVAL 10 DAY + INTERVAL 30 MINUTE, 'Zakaznik S7041', 's7041@example.cz', SHA2('$S7041_BOOKING', 256), '$(site_time)'" > /dev/null
sq "INSERT INTO ka_odberatele (email, stav, token, datum) VALUES ('s7041@example.cz', 0, '$S7041_SUB', '$(site_time)')" > /dev/null
S7041_ENQUIRY=$(sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time)', 'Kontakt', 'stranka:1', '/kontakt', 's7041@example.cz', '[]', 2); SELECT LAST_INSERT_ID();")
mcp request_testimonial "{\"id\":$S7041_ENQUIRY,\"send\":false}" > "$WORK/response"; S7041_WORDS=_testimonial/$(mcp_value link | grep -o "[a-f0-9]\{32\}$" || true)
# status | the code of other sites | the private policy and the two headers
s7041_private() { curl -s -D "$WORK/headers" -o "$WORK/formular.html" "$@"; echo "$(sed -n '1s/^[^ ]* \([0-9]*\).*/\1/p' "$WORK/headers")|$(grep -c 'G-S7041\|s7041[.]example\|chat.example.test' "$WORK/formular.html" || true)|$(grep -ci "^content-security-policy: .*script-src 'self'\|^referrer-policy: no-referrer\|^cache-control: private, no-store" "$WORK/headers" || true)"; }
rm -f "$WORK"/web/storage/cache/stranky/*.html; curl -s -o "$WORK/response" "$B/"; expect "4.1.7: (an ordinary page does carry them)" "$(grep -q 'chat.example.test' "$WORK/response" && echo yes || echo no)" "yes"
expect "4.1.7: the cancel and choose pages of a booking" "$(s7041_private "$B/_booking/cancel/$S7041_BOOKING") $(s7041_private "$B/_booking/choose/$S7041_BOOKING")" "200|0|3 200|0|3"
expect "4.1.7: the confirm and unsubscribe links of the newsletter" "$(s7041_private "$B/odber?unsubscribe=$S7041_SUB") $(s7041_private "$B/odber?confirm=$S7041_SUB")" "200|0|3 200|0|3"
expect "4.1.7: the page for a testimonial, also with the refuse link" "$(s7041_private "$B/$S7041_WORDS?refuse=x") $(s7041_private "$B/$S7041_WORDS")" "200|0|3 200|0|3"
# the forms still work without a referrer (Origin: null): the words with a photo, the cancelling
S7041_TIME=$(field_value as_cas || true); S7041_SIGN=$(field_value as_podpis || true); as_backdate "testimonial|${S7041_WORDS#_testimonial/}" S7041_TIME S7041_SIGN
php -r '$i = imagecreatetruecolor(80, 80); imagefill($i, 0, 0, imagecolorallocate($i, 10, 120, 90)); imagejpeg($i, $argv[1]);' "$WORK/s7041.jpg"
expect "4.1.7: the customer sends the words with a photo" \
  "$(s7041_private -X POST -H 'Origin: null' "$B/$S7041_WORDS" -F "as_cas=$S7041_TIME" -F "as_podpis=$S7041_SIGN" -F 'text=Vse v poradku.' -F 'name=Eva S7041' -F consent_words=1 -F consent_photo=1 -F "photo=@$WORK/s7041.jpg;type=image/jpeg")|$(sq "SELECT COUNT(*) FROM ka_media WHERE nazev = 'Eva S7041'")|$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE nazev = 'Eva S7041'")" "200|0|3|1|1"
expect "4.1.7: the customer cancels" "$(s7041_private -X POST -H 'Origin: null' -d zrusit=1 "$B/_booking/cancel/$S7041_BOOKING")|$(sq "SELECT status FROM ka_bookings WHERE email = 's7041@example.cz'")" "200|0|3|cancelled"
# links a mail client broke: the key is neither logged nor handed over by the not-found page
expect "4.1.7: a mangled link is a private not-found page" "$(s7041_private "$B/_booking/cancel/$S7041_BOOKING.") $(s7041_private "$B/en/_testimonial/$S7041_BOOKING)")" "404|0|3 404|0|3"
curl -s -o /dev/null "$B/_preorder/cancel/$S7041_BOOKING."
expect "4.1.7: and its key is not among the addresses not found" "$(sq "SELECT COUNT(*) FROM ka_nenalezeno WHERE cesta LIKE '%$S7041_BOOKING%'")" "0"
setting ga4_id "${S7041_OLD%%|*}"; setting plausible_domain "${S7041_OLD#*|}"; sq "UPDATE ka_nastaveni SET hodnota = '$(printf '%s' "$S7041_HEAD" | sed "s/'/''/g")' WHERE promenna = 'head_code'" > /dev/null
sq "DELETE FROM ka_bookings WHERE email = 's7041@example.cz'; DELETE FROM ka_booking_staff WHERE name = 'Osoba S7041'; DELETE FROM ka_booking_services WHERE name = 'Sluzba S7041'; DELETE FROM ka_odberatele WHERE email = 's7041@example.cz';
  DELETE FROM ka_testimonial_requests WHERE idp = $S7041_ENQUIRY; DELETE FROM ka_poptavky WHERE idp = $S7041_ENQUIRY; DELETE FROM ka_kolekce_polozky WHERE nazev = 'Eva S7041'; DELETE FROM ka_media WHERE nazev = 'Eva S7041'" > /dev/null
rm -f "$WORK/s7041.jpg" "$WORK"/web/storage/cache/stranky/*.html
