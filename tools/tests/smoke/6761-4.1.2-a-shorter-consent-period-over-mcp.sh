echo "== 4.1.2 (N173): update_settings – a shorter period of the consent records waits for a person in the administration"
R6761_TOKEN="kaleta_$(openssl rand -hex 24)"; R6761_BEFORE=$(setting_stored cookies_log_months)
sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, 'r6761 admin', 'full', 'all', SHA2('$R6761_TOKEN', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin';
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('cookies_log_months', '24')" > /dev/null
r6761_set() { mcp_result "$R6761_TOKEN" update_settings "{\"settings\":{\"cookies_log_months\":$1,\"news_per_page\":$(setting_stored news_per_page | grep . || echo 10)}}" > "$WORK/response"; printf '%s/%s/%s' "$(setting_stored cookies_log_months)" "$(grep -c 'Privacy and cookies' "$WORK/response" || true)" "$(grep -c '"news_per_page"' "$WORK/response" || true)"; }
expect "4.1.2 N173: 24 → 1 is refused with the way to the confirmation screen (the other setting of the call is saved), 24 and 36 are saved" "$(r6761_set 1) $(r6761_set 24) $(r6761_set 36)" "24/1/1 24/0/1 36/0/1"
sq "UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'cookies_log_months'" > /dev/null
expect "4.1.2 N173: a period where the records were kept without limit is shorter too" "$(r6761_set 120)" "0/1/1"
sq "DELETE FROM ka_api_tokeny WHERE nazev = 'r6761 admin'; DELETE FROM ka_nastaveni WHERE promenna = 'cookies_log_months'" > /dev/null
[ -z "$R6761_BEFORE" ] || sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('cookies_log_months', '$R6761_BEFORE')" > /dev/null
