echo "== 4.1.6: a shared class changed since the builder loaded it is not overwritten or deleted unasked"
sq "INSERT INTO ka_tridy (nazev, styl, css) VALUES ('s6965', '{\"zaklad\":{\"pozadi\":\"plocha\"}}', '')" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; S6965_CSRF=$(csrf)
s6965_class() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=pages&action=build_class&id=1" -d "_csrf=$S6965_CSRF" -d name=s6965 "$@"; }
s6965_seen() { php -r 'echo json_decode(file_get_contents($argv[1]), true)["tridy"]["s6965"]["verze"] ?? "";' -- "$WORK/response"; }
S6965_STYLE='{"zaklad":{"pozadi":"plocha"}}'
expect "4.1.6: without a version (an older editor) the class is saved" "$(s6965_class --data-urlencode "styl=$S6965_STYLE" -d 'css=opacity: .9;')" 200
S6965_OLD=$(s6965_seen)
expect "4.1.6: from the version just loaded too" "$(s6965_class --data-urlencode "styl=$S6965_STYLE" -d 'css=letter-spacing: 1px;' -d "verze=$S6965_OLD")" 200
S6965_NEW=$(s6965_seen)
expect "4.1.6: from an older one it is refused, with the present class" "$(s6965_class --data-urlencode "styl=$S6965_STYLE" -d 'css=opacity: .5;' -d "verze=$S6965_OLD")|$(s6965_seen)|$(grep -c '"konflikt":true.*letter-spacing' "$WORK/response")" "409|$S6965_NEW|1"
expect "4.1.6: so is deleting it" "$(s6965_class -d smazat=1 -d "verze=$S6965_OLD")" 409
mcp publish_look '{}' > /dev/null
expect "4.1.6: publishing the look changes no version" "$(s6965_class --data-urlencode "styl=$S6965_STYLE" -d 'css=letter-spacing: 2px;' -d "verze=$S6965_NEW")" 200
expect "4.1.6: the present version can be deleted" "$(s6965_class -d smazat=1 -d "verze=$(s6965_seen)")" 200
mcp discard_look '{}' > /dev/null; sq "DELETE FROM ka_tridy WHERE nazev = 's6965'" > /dev/null
