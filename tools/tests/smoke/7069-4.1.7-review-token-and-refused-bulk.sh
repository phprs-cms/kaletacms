echo "== 4.1.7 review: the form token names its account; a refused bulk action with a filter leaves no change-log row"
expect "4.1.7 review: action=token answers with the token and the account signed in" \
  "$(curl -s -b "$JAR" -c "$JAR" "$B/admin.php?action=token" | php -r '$j = json_decode(stream_get_contents(STDIN), true); echo strlen((string) ($j["csrf"] ?? "")) > 10 ? "csrf" : "-", " ", $j["user"] ?? "-";')" \
  "csrf $(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries&status=otevrene&search=Jan"; T7069_CSRF=$(csrf)
T7069_LOG=$(sq "SELECT COUNT(*) FROM ka_protokol")
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=bulk" -d "_csrf=$T7069_CSRF" -d 'oznacene[]=987654' -d provest=vyrizeno
expect "4.1.7 review: a bulk action on enquiries nobody can see, with a filter, leaves no change-log row" "$(sq "SELECT COUNT(*) FROM ka_protokol")" "$T7069_LOG"
