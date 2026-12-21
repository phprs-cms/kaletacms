echo "== 4.1.8: a sign-in from before a block does not come back when the account is unblocked"
T7165_P="Heslo-$$-t7165" # built at run time (gitleaks)
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, potvrzeno) VALUES ('t7165', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$T7165_P")', 'Blocked T7165', 't7165@example.cz', 1, '$(site_time)')" > /dev/null
T7165_U=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 't7165'"); T7165_U="${T7165_U:-0}"
t7165_sign_in() { rm -f "$WORK/jar7165"; curl -s -c "$WORK/jar7165" -o "$WORK/response" "$B/admin.php"; curl -s -b "$WORK/jar7165" -c "$WORK/jar7165" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf_of "$WORK/response")" -d user=t7165 -d "password=$T7165_P"; }
t7165_state() { curl -s -b "$WORK/jar7165" -o "$WORK/response7165" "$B/admin.php"; grep -q 'autocomplete="current-password"' "$WORK/response7165" && echo out || echo in; }
t7165_save() { curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=users&action=edit&id=$T7165_U"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=users&action=save" -d "_csrf=$(csrf)" -d "idu=$T7165_U" -d user=t7165 -d "jmeno=Blocked T7165" -d email=t7165@example.cz -d admin=1 "$@"; }
t7165_blocked() { sq "SELECT blokovat FROM ka_uzivatele WHERE idu = $T7165_U"; }
t7165_sign_in; T7165_FIRST=$(t7165_state)
t7165_save -d zrusit_pripojeni=0; T7165_SAVED=$(t7165_state)
t7165_save -d blokovat=1; T7165_BLOCK="$(t7165_blocked)$(t7165_state)"
t7165_save -d zrusit_pripojeni=0
expect "4.1.8: an ordinary save keeps the sign-in; unblocking in the form ends it even when the connections are kept" "$T7165_FIRST|$T7165_SAVED|$T7165_BLOCK|$(t7165_blocked)$(t7165_state)" "in|in|1out|0out"
t7165_sign_in; T7165_AGAIN=$(t7165_state)
sq "UPDATE ka_uzivatele SET blokovat = 1 WHERE idu = $T7165_U" > /dev/null
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=users&action=edit&id=$T7165_U"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=users&action=reactivate" -d "_csrf=$(csrf)" -d "idu=$T7165_U"
expect "4.1.8: a new sign-in works after the unblock, and Reactivate ends the one from before the block too" "$T7165_AGAIN|$(t7165_blocked)$(t7165_state)" "in|0out"
sq "DELETE FROM ka_uzivatele_prava WHERE fk_id_user = $T7165_U; DELETE FROM ka_uzivatele WHERE idu = $T7165_U; DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
