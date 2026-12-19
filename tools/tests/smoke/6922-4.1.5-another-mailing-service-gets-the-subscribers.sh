echo "== 4.1.5: after changing the mailing service or its list, Send all confirmed subscribers really sends them"
F6922_EXT=$(setting_stored extensions); features +newsletter; background_jobs hold
f6922_rows() { sq "DELETE FROM ka_odber_fronta; DELETE FROM ka_odberatele; INSERT INTO ka_odberatele (email, stav, token, datum, potvrzeno, sync) VALUES ('f6922-a@example.com', 1, SUBSTRING(SHA2('f6922a', 256), 1, 32), NOW(), NOW(), 'ok'), ('f6922-b@example.com', 1, SUBSTRING(SHA2('f6922b', 256), 1, 32), NOW(), NOW(), 'ok'), ('f6922-c@example.com', 1, SUBSTRING(SHA2('f6922c', 256), 1, 32), NOW(), NOW(), 'chyba')" > /dev/null; }
f6922_sync() { sq "SELECT GROUP_CONCAT(IF(sync = '', '-', sync) ORDER BY email) FROM ka_odberatele"; }
f6922_set() { f6922_rows; s354_php 'for ($i = 1; $i < count($argv); $i += 2) { $app->settings()->set($argv[$i], $argv[$i + 1]); }' "$@"; f6922_sync; }
setting newsletter_service brevo; setting newsletter_key f6922-key; setting newsletter_list 7; setting newsletter_webhook ''
f6922_rows
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=extensions"; F6922_POST=()
for F6922_E in $(setting_stored extensions | tr ',' ' '); do F6922_POST+=(-d "rozsireni[]=$F6922_E"); done
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=extensions&action=save" -d "_csrf=$(csrf)" -d tab=extensions -d newsletter_service=ecomail -d newsletter_list=7 "${F6922_POST[@]}"
expect "4.1.5: Features saved with another service – everybody in the old one is unsent again, and the button queues all three" \
  "$(setting_stored newsletter_service)|$(f6922_sync)|$(s354_php 'echo Kaleta\Core\Newsletter::enqueueAll($app);')" "ecomail|-,-,chyba|3"
expect "4.1.5: another list counts too; the same values, another key and the address of a webhook that is not used change nothing" \
  "$(f6922_set newsletter_list 8)|$(f6922_set newsletter_service ecomail newsletter_list 8)|$(f6922_set newsletter_key other-key)|$(f6922_set newsletter_webhook https://hook.example.com/one)" \
  "-,-,chyba|ok,ok,chyba|ok,ok,chyba|ok,ok,chyba"
expect "4.1.5: switching the service off changes nothing, the webhook service follows its address (not the list)" \
  "$(f6922_set newsletter_service '')|$(f6922_set newsletter_service webhook)|$(f6922_set newsletter_list 9)|$(f6922_set newsletter_webhook https://hook.example.com/two)" \
  "ok,ok,chyba|-,-,chyba|ok,ok,chyba|-,-,chyba"
for F6922_KEY in service key list webhook; do setting "newsletter_$F6922_KEY" ''; done
sq "DELETE FROM ka_odber_fronta; DELETE FROM ka_odberatele" > /dev/null
features --exact "$F6922_EXT"; background_jobs resume
