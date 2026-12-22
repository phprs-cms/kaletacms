echo "== 4.2.0: an enquiry – the message once, the reply panel with its options, the note below; the button of the newsletter links"
features +poptavky
T7221_KEYS="'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'"
T7221_HAD=$(sq "SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN ($T7221_KEYS)")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '9'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web7221@example.cz')" > /dev/null
t7221_new() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time '-1 hour')', 'Poptávka 7221', 'stranka:1', '/kontakt', '$1', '[[\"Zpráva\",\"Kolik stojí schodiště 7221?\"]]', 1); SELECT LAST_INSERT_ID();"; }
t7221_main() { tr '\n' ' ' < "$WORK/response" | sed 's/.*class="zaznam-hlavni"//; s/class="zaznam-bok".*//'; }
T7221=$(t7221_new t7221@example.cz)
check "4.2.0: the detail of an enquiry with its first message only" 200 "/admin.php?module=enquiries&action=detail&id=$T7221" 'data-reply-form'
expect "4.2.0: the text once in the fields and once in the line with the subject and its field, no conversation, #thread is the panel of the fields" \
  "$(t7221_main | grep -o '>Kolik stojí schodiště 7221?<' | wc -l | tr -d ' ')|$(grep -c 'data-thread-item' "$WORK/response" || true)|$(grep -c '<section class="zaznam-panel" id="thread"' "$WORK/response")|$(grep -c 'id="thread"' "$WORK/response")" "1|0|1|1"
expect "4.2.0: the options and the note are closed, the line names the subject and what happens after sending, the order is reply, send, note" \
  "$(grep -c 'data-reply-options>' "$WORK/response")|$(grep -c 'class="zaznam-panel poptavka-poznamka">' "$WORK/response")|$(grep -c 'data-summary="subject">Re: Kolik stojí schodiště 7221?<' "$WORK/response")|$(t7221_main | grep -oE 'id="odpoved-text"|data-reply-options|name="subject"|name="after" value="open"|data-reply-follow-up|data-note-form' | tr '\n' ' ')" \
  '1|1|1|id="odpoved-text" data-reply-options name="subject" name="after" value="open" data-reply-follow-up data-note-form '
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=reply" -d "_csrf=$(csrf)" -d "id=$T7221" --data-urlencode "subject=Re: 7221" --data-urlencode "text=  "
check "4.2.0: a refused reply comes back with its options open" 200 "/admin.php?module=enquiries&action=detail&id=$T7221" 'data-reply-options open>'
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=note" -d "_csrf=$(csrf)" -d "idp=$T7221" --data-urlencode "add_note=Volat zítra 7221"
check "4.2.0: with a note the conversation is back" 200 "/admin.php?module=enquiries&action=detail&id=$T7221" '<h2 id="thread">'
expect "4.2.0: … the message and the note in it" "$(grep -o 'data-thread-item="[a-z]*"' "$WORK/response" | tr '\n' ' ')|$(grep -c 'id="thread"' "$WORK/response")" 'data-thread-item="customer" data-thread-item="note" |1'
sq "UPDATE ka_poptavky SET waiting_since = '$(site_time)' WHERE idp = $T7221" > /dev/null
check "4.2.0: an enquiry waiting for the customer has the options open" 200 "/admin.php?module=enquiries&action=detail&id=$T7221" 'data-reply-options open>'
T7221_N=$(t7221_new "")
check "4.2.0: without an e-mail address the note is open" 200 "/admin.php?module=enquiries&action=detail&id=$T7221_N" 'class="zaznam-panel poptavka-poznamka" open>'
T7221_CODE=$(printf '7221%.0s' 1 2 3 4 5 6 7 8)
sq "INSERT INTO ka_odberatele (email, token, datum, stav) VALUES ('t7221@example.cz', '$T7221_CODE', '$(site_time)', 0)" > /dev/null
for T7221_LINK in confirm unsubscribe; do
  check "4.2.0: the $T7221_LINK page has the button of the site" 200 "/odber?$T7221_LINK=$T7221_CODE" '<button class="ka-tlacitko ka-tlacitko--primarni" type="submit">'
  expect "4.2.0: … with its style on the page" "$(grep -c '\.ka-tlacitko--primarni {' "$WORK/response")" "1"
done
sq "DELETE FROM ka_odberatele WHERE email = 't7221@example.cz'; DELETE FROM ka_comments WHERE target = 'enquiry:$T7221'; DELETE FROM ka_poptavky WHERE idp IN ($T7221, $T7221_N); DELETE FROM ka_nastaveni WHERE promenna IN ($T7221_KEYS)" > /dev/null
while IFS=$'\t' read -r T7221_K T7221_V; do [ -z "$T7221_K" ] || sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('$T7221_K', '$T7221_V')" > /dev/null; done <<< "$T7221_HAD"
