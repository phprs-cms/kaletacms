echo "== 4.3.1: enquiries – a new one stands out, a resolved one has no warning stripe"
S7340_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
s7340_add() { # name, state, days ago
  sq "INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav, prirazeno) VALUES ('$(site_time "-$3 days")', 'S7340', '/', '$1@s7340.example', '[[\"Name\",\"$1 S7340\"],[\"Message\",\"We need a new front door\"]]', $2, $S7340_ADMIN); SELECT LAST_INSERT_ID();"; }
S7340_OPEN=$(s7340_add Older 1 9); S7340_NEW=$(s7340_add Fresh 0 5); S7340_DONE=$(s7340_add Newest 2 1)
s7340_row() { perl -0ne 'for (m{<tr[^>]*>.*?</tr>}sg) { print if /action=detail&amp;id='"$1"'"/ }' "$WORK/response"; }
s7340_order() { grep -o "action=detail&amp;id=[0-9]*\"" "$WORK/response" | grep -oE '[0-9]+' | awk '!seen[$0]++' | grep -xE "$S7340_OPEN|$S7340_NEW|$S7340_DONE" | tr '\n' ' '; }
admin_page "module=enquiries&search=s7340" > /dev/null
expect "4.3.1: the name of a new enquiry is bold, of a resolved one not; no row has the stripe of hidden records" \
  "$(s7340_row "$S7340_NEW" | grep -c '<strong><bdi>Fresh')|$(s7340_row "$S7340_DONE" | grep -c '<strong>')|$(grep -c 'class="nevydany"' "$WORK/response")" "1|0|0"
admin_page "module=enquiries&status=moje&search=s7340" > /dev/null
expect "4.3.1: Mine lists the open enquiries first, the newest of them on top, then the resolved one" "$(s7340_order)" "$S7340_NEW $S7340_OPEN $S7340_DONE "
admin_page "module=enquiries&search=s7340" > /dev/null
expect "4.3.1: … All stays in the order they came" "$(s7340_order)" "$S7340_DONE $S7340_NEW $S7340_OPEN "
sq "DELETE FROM ka_poptavky WHERE formular = 'S7340'" > /dev/null
