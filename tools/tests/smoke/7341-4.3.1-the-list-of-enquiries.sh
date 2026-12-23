echo "== 4.3.1: the list of enquiries – the message once, one row of filters, the rest in the row menu"
S7341_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
S7341_DATA='[["Name","Jane S7341"],["E-mail","jane@s7341.example"],["Phone","+420 604 734 100"],["Company","Oakdoors S7341"],["Message","We need twelve interior doors with frames"],["Consent","ano"]]'
s7341_add() { sq "INSERT INTO ka_poptavky (datum, formular, stranka, zdroj, tema, email, data, stav, kategorie, priorita, prirazeno) VALUES ('$(site_time)', 'Form S7341', '$1', '$2', '$3', 'jane@s7341.example', '$S7341_DATA', 1, 'sales', 3, $S7341_ADMIN); SELECT LAST_INSERT_ID();"; }
S7341_A=$(s7341_add /doors 'kolekce:1' 'Oak door S7341'); S7341_B=$(s7341_add 'javascript:alert(7341)' 'stranka:1' 'Outside S7341')
s7341_row() { perl -0ne 'for (m{<tr[^>]*>.*?</tr>}sg) { print if /action=detail&amp;id='"$1"'"/ }' "$WORK/response" > "$WORK/s7341-row"; }
s7341_has() { grep -oF -- "$1" "$WORK/s7341-row" | wc -l | tr -d ' '; }
admin_page "module=enquiries&status=moje&category=sales" > /dev/null; s7341_row "$S7341_A"
expect "4.3.1: the message once, led by the product; no phone and no consent in the row" \
  "$(s7341_has '<bdi>Oak door S7341 – We need twelve interior doors with frames</bdi>')|$(s7341_has 'twelve interior')|$(s7341_has '604 734')|$(s7341_has 'Souhlas')" "1|1|0|0"
expect "4.3.1: the row menu – the form, the e-mail, the kind, who handles it, Mark as resolved and the topic's page" \
  "$(s7341_has '<bdi>Form S7341</bdi> · <bdi>jane@s7341.example</bdi> · ')|$(s7341_has "form=\"poptavka-stav-2\" name=\"idp\" value=\"$S7341_A\"")|$(s7341_has '<a href="/doors" target="_blank"')" "1|1|1"
expect "4.3.1: the state and urgent on one line; the tabs keep the kind, the kind is a select that keeps the tab" \
  "$(s7341_has 'stitek-chyba')|$(response_has_text 'module=enquiries&amp;status=otevrene&amp;category=sales"')|$(response_has_text '<option value="sales" selected>')|$(response_has_text 'name="status" value="moje"')" "1|1|1|1"
s7341_row "$S7341_B"
expect "4.3.1: a topic whose page is no safe address is a note, never a link" "$(s7341_has 'javascript:')|$(s7341_has '<bdi>Outside S7341</bdi>')" "0|1"
admin_page "module=enquiries&search=oakdoors+s7341" > /dev/null; s7341_row "$S7341_A"
expect "4.3.1: a search shows the field with the word when it is not in the message" "$(s7341_has '<mark>Oakdoors</mark>')" "1"
admin_page "module=enquiries&search=jane@s7341.example" > /dev/null; s7341_row "$S7341_A"
expect "4.3.1: … an address stands marked under the name" "$(s7341_has '<small><bdi><mark>jane@s7341.example</mark></bdi></small>')" "1"
admin_page "module=enquiries&status=moje&category=sales" > /dev/null
S7341_BACK=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=enquiries&action=status" -d "_csrf=$(csrf)" -d stav=2 -d "idp=$S7341_A" | sed "s#^$B##")
admin_page "module=enquiries&status=vyrizene" > /dev/null; s7341_row "$S7341_A"
expect "4.3.1: resolved from the menu – back to the filtered list, then the menu offers Reopen and urgent is gone" \
  "$S7341_BACK|$(s7341_has "form=\"poptavka-stav-1\" name=\"idp\"")|$(s7341_has 'stitek-chyba')" "/admin.php?module=enquiries&status=moje&category=sales|1|0"
sq "DELETE FROM ka_poptavky WHERE formular = 'Form S7341'; DELETE FROM ka_contacts WHERE email_norm = 'jane@s7341.example'" > /dev/null
