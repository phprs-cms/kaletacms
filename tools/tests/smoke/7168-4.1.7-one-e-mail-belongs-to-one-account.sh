echo "== 4.1.7: an e-mail another account has is refused, in Users and in My account"
T7168_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, potvrzeno) VALUES ('t7168-a', '$T7168_HASH', 'T A', 't7168-a@example.cz', 1, '$(site_time)'), ('t7168-b', '$T7168_HASH', 'T B', 't7168-b@example.cz', 1, '$(site_time)'), ('t7168-c', '$T7168_HASH', 'T C', 't7168-b@example.cz', 1, '$(site_time)')" > /dev/null
t7168_mail() { sq "SELECT CONCAT(jmeno, '|', email) FROM ka_uzivatele WHERE user = 't7168-$1'"; }
t7168_id() { sq "SELECT idu FROM ka_uzivatele WHERE user = 't7168-$1'"; }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=users"; T7168_CSRF=$(csrf)
t7168_users() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=users&action=save" -d "_csrf=$T7168_CSRF" -d "idu=$1" -d "user=$2" -d "jmeno=$3" --data-urlencode "email=$4" -d admin=1 --data-urlencode "password=$5" --data-urlencode "soucasne=$PASSWORD"; }
t7168_users "$(t7168_id a)" t7168-a Novy T7168-B@example.cz ""
expect "4.1.7: Users refuses an e-mail of another account, in capitals too" "$(t7168_mail a)" "T A|t7168-a@example.cz"
t7168_users 0 t7168-new Novy t7168-a@example.cz "$PASSWORD"
expect "4.1.7: a new account with it is not created" "$(sq "SELECT COUNT(*) FROM ka_uzivatele WHERE user = 't7168-new'")" "0"
t7168_users "$(t7168_id c)" t7168-c Sdileny t7168-b@example.cz ""
expect "4.1.7: accounts that share an e-mail from before still save" "$(t7168_mail c)" "Sdileny|t7168-b@example.cz"
T7168_JAR="$WORK/jar7168"; rm -f "$T7168_JAR"; curl -s -c "$T7168_JAR" -o "$WORK/response" "$B/admin.php"
curl -s -b "$T7168_JAR" -c "$T7168_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf_of "$WORK/response")" -d user=t7168-a --data-urlencode "password=$PASSWORD"
t7168_account() { curl -s -b "$T7168_JAR" -c "$T7168_JAR" -o "$WORK/response" "$B/admin.php?action=account"; curl -s -b "$T7168_JAR" -c "$T7168_JAR" -o "$WORK/response" -X POST "$B/admin.php?action=account" -d "_csrf=$(csrf_of "$WORK/response")" -d co=profil -d "jmeno=$1" --data-urlencode "email=$2" --data-urlencode "soucasne=$PASSWORD"; }
t7168_account Ja t7168-b@example.cz
expect "4.1.7: My account refuses it" "$(t7168_mail a)" "T A|t7168-a@example.cz"
t7168_account Ja t7168-x@example.cz
expect "4.1.7: My account still takes a free one" "$(t7168_mail a)" "Ja|t7168-x@example.cz"
sq "DELETE FROM ka_uzivatele WHERE user LIKE 't7168-%'" > /dev/null
