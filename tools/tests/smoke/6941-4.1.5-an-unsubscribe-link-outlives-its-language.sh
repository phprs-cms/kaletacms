echo "== 4.1.5: an unsubscribe link already sent works after its language version is gone"
F6941_EXT=$(setting_stored extensions); F6941_LANGS=$(setting_stored additional_languages); features +newsletter +jazyky; setting additional_languages en
f6941_person() { sq "SET sql_mode = ''; INSERT INTO ka_odberatele (email, token, stav, language, datum, potvrzeno) VALUES ('t6941@example.com', '$F6941_TOKEN', 1, 'en', '2026-01-01', '2026-01-01')"; }
f6941_post() { curl -s -o /dev/null -w '%{http_code}' -X POST "$B$F6941_PATH" -d 'List-Unsubscribe=One-Click'; echo "/$(sq "SELECT COUNT(*) FROM ka_odberatele WHERE email = 't6941@example.com'")"; }
F6941_TOKEN=$(printf 'a%.0s' $(seq 1 32)); f6941_person
F6941_LINK=$(app_php 'echo Kaleta\Front\Subscription::unsubscribeLink($app, str_repeat("a", 32), 5, "en");'); F6941_PATH="/${F6941_LINK#*://*/}"
expect "4.1.5: the link has the prefix of the language version" "$(echo "$F6941_PATH" | grep -c '^/en/')|$(rcode "$F6941_PATH")" "1|200 "
setting additional_languages ''
expect "4.1.5: the language removed – the page opens, the one-click unsubscribe of the mail client works" "$(rcode "$F6941_PATH")|$(f6941_post)" "200 |200/0"
setting additional_languages en; features -jazyky; f6941_person
expect "4.1.5: … and with the Languages feature switched off" "$(rcode "$F6941_PATH")|$(f6941_post)" "200 |200/0"
expect "4.1.5: another page of the removed version is still not found" "$(rcode /en/kontakt | cut -c1-3)" "404"
setting additional_languages "$F6941_LANGS"; features --exact "$F6941_EXT"; sq "DELETE FROM ka_odberatele WHERE email = 't6941@example.com'"
