echo "== 4.1.2: find_claims needs Business details as its screen does; delete_enquiry clears the waiting deliveries of the enquiry as the administration does"
T6802_USER=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno) SELECT 't6802', password, 'T6802', 't6802@example.com', 'en', 0, '$(site_time)', '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'; SELECT LAST_INSERT_ID();")
T6802_TOKEN=$(api_token 2 "$T6802_USER" t6802 all)
T6802_PAGE=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('t6802-hidden', 'T6802 hidden', '<p>Internal margin T6802 is 42 % on all orders.</p>', 0, 0); SELECT LAST_INSERT_ID();")
t6802_claims() { mcp_result "$T6802_TOKEN" find_claims "{\"text\":\"T6802\"$1}" | php -r '$t = stream_get_contents(STDIN); echo str_contains($t, "margin") ? "read" : (str_contains($t, "Business details") ? "refused" : $t);'; }
T6802_R=$(t6802_claims ""); sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($T6802_USER, 'business')" > /dev/null
expect "4.1.2: an account without Business details cannot read a hidden page through find_claims; with the section it can" "$T6802_R|$(t6802_claims ', "limit": 5')" "refused|read"

t6802_enquiry() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time)', 'T6802', 'stranka:1', '/kontakt', 'jana-t6802@example.com', '[[\"Name\",\"Jana T6802\"]]', 0); SELECT LAST_INSERT_ID();"; }
t6802_queue() { sq "INSERT INTO ka_webhook_deliveries (event, url, body, created, next_attempt) VALUES ('nova_poptavka', 'https://t6802.example/hook', '{\"udalost\":\"nova_poptavka\",\"id\":$1,\"data\":{\"Name\":\"Jana T6802\"}}', '$(site_time)', '$(site_time '+1 hour')');
  INSERT INTO ka_connector_queue (action, payload, created_at, next_attempt) VALUES ('t6802', '{\"enquiry\":$1,\"fields\":{\"Name\":\"Jana T6802\"}}', '$(site_time)', '$(site_time '+1 hour')')" > /dev/null; }
t6802_left() { sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_poptavky WHERE formular = 'T6802'), '|', (SELECT COUNT(*) FROM ka_webhook_deliveries WHERE url = 'https://t6802.example/hook' AND (body IS NOT NULL OR next_attempt IS NOT NULL)), '|', (SELECT COUNT(*) FROM ka_connector_queue WHERE action = 't6802' AND (payload IS NOT NULL OR next_attempt IS NOT NULL)))"; }
T6802_A=$(t6802_enquiry); T6802_B=$(t6802_enquiry); T6802_C=$(t6802_enquiry); T6802_D=$(t6802_enquiry)
for i in "$T6802_A" "$T6802_B" "$T6802_C" "$T6802_D"; do t6802_queue "$i"; done
mcp delete_enquiry "{\"id\":$T6802_A}" > /dev/null; T6802_R=$(t6802_left)
enquiry_action delete -d "idp=$T6802_B"; T6802_R="$T6802_R $(t6802_left)"
enquiry_action bulk -d provest=smazat -d "oznacene[]=$T6802_C" -d "oznacene[]=$T6802_D"
expect "4.1.2: after delete_enquiry, the Delete of the detail and the bulk delete nothing of those enquiries waits to be sent – the others keep their deliveries" "$T6802_R $(t6802_left)" "3|3|3 2|2|2 0|0|0"
sq "DELETE FROM ka_webhook_deliveries WHERE url = 'https://t6802.example/hook'; DELETE FROM ka_connector_queue WHERE action = 't6802'; DELETE FROM ka_poptavky WHERE formular = 'T6802'; DELETE FROM ka_stranky WHERE ids = ${T6802_PAGE:-0};
  DELETE FROM ka_api_tokeny WHERE idu = $T6802_USER; DELETE FROM ka_uzivatele_prava WHERE fk_id_user = $T6802_USER; DELETE FROM ka_uzivatele WHERE idu = $T6802_USER" > /dev/null
