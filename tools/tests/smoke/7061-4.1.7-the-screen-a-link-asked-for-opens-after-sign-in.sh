echo "== 4.1.7: a link to a screen of the administration opens after the sign-in"
S7061_JAR="$WORK/jar7061"
s7061_sign_in() { # s7061_sign_in <user> <admin.php query>: opens the link signed out, signs in → where the sign-in goes
  local token; rm -f "$S7061_JAR"
  token=$(curl -s -c "$S7061_JAR" "$B/admin.php?$2" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -b "$S7061_JAR" -c "$S7061_JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php" -d "_csrf=$token" -d "user=$1" --data-urlencode "password=$PASSWORD" | sed "s#^$B##"
}
expect "4.1.7: the detail of an enquiry from the notification e-mail" "$(s7061_sign_in admin 'module=enquiries&action=detail&id=1')" "/admin.php?module=enquiries&action=detail&id=1"
expect "4.1.7: a notification (a mention, an assignment)" "$(s7061_sign_in admin 'action=inbox&open=1')" "/admin.php?action=inbox&open=1"
expect "4.1.7: not an action, not an unknown section" "$(s7061_sign_in admin 'module=pages&action=delete&id=1')|$(s7061_sign_in admin 'module=nonsense')" "/admin.php|/admin.php"
expect "4.1.7: a section the person may not open leaves them on their home screen" "$(s7061_sign_in autor 'module=users')|$(s7061_sign_in autor 'module=news')" "/admin.php|/admin.php?module=news"
