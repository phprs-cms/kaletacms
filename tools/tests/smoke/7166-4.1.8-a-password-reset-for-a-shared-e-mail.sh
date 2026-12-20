echo "== 4.1.8: a password reset by an e-mail two accounts share sends a link to each of them"
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, blokovat, potvrzeno) VALUES ('t7166-a', '!', 'T A', 't7166@example.cz', 1, 0, '$(site_time)'), ('t7166-b', '!', 'T B', 'T7166@example.cz', 2, 0, '$(site_time)'),
  ('t7166-c', '!', 'T C', 't7166@example.cz', 1, 1, '$(site_time)'), ('t7166-d', '!', 'T D', 't7166-d@example.cz', 1, 0, '$(site_time)'); DELETE FROM ka_kontrola_ip WHERE typ = 'obnova'" > /dev/null
t7166_request() { rm -f "$WORK/jar7166"; curl -s -c "$WORK/jar7166" -o "$WORK/response" "$B/admin.php?action=password"; curl -s -b "$WORK/jar7166" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?action=password" -d "_csrf=$(csrf_of "$WORK/response")" --data-urlencode "kdo=$1"; }
t7166_links() { sq "SELECT GROUP_CONCAT(CONCAT(RIGHT(user, 1), obnova_otisk <> '') ORDER BY user) FROM ka_uzivatele WHERE user LIKE 't7166-%'"; }
expect "4.1.8: both accounts get their own link, a blocked one and another address none" "$(t7166_request t7166@example.cz)|$(t7166_links)" "200|a1,b1,c0,d0"
T7166_HASH=$(sq "SELECT GROUP_CONCAT(obnova_otisk ORDER BY user) FROM ka_uzivatele WHERE user LIKE 't7166-%'")
expect "4.1.8: asked again right away, the links that wait stay; by the user name only that account is asked for" \
  "$(t7166_request t7166@example.cz)|$([ "$T7166_HASH" = "$(sq "SELECT GROUP_CONCAT(obnova_otisk ORDER BY user) FROM ka_uzivatele WHERE user LIKE 't7166-%'")" ] && echo same)|$(sq "UPDATE ka_uzivatele SET obnova_otisk = '', obnova_cas = NULL WHERE user LIKE 't7166-%'")$(t7166_request t7166-b)|$(t7166_links)" "200|same|200|a0,b1,c0,d0"
sq "DELETE FROM ka_uzivatele WHERE user LIKE 't7166-%'; DELETE FROM ka_kontrola_ip WHERE typ = 'obnova'" > /dev/null
