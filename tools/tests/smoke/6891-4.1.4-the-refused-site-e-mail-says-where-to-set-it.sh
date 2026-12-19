echo "== 4.1.4: the site e-mail stays refused through Claude and the answer says where to set it"
S6891_USER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
S6891_TOKEN=$(api_token 8 "$S6891_USER" 's6891' 'all')
S6891_MAIL=$(setting_or_empty site_email)
S6891_ANSWER=$(mcp_result "$S6891_TOKEN" update_settings '{"settings":{"site_email":"s6891@example.com"}}')
expect "4.1.4 site_email stays refused through Claude" "$(setting_or_empty site_email)" "$S6891_MAIL"
expect "4.1.4 the refusal names the place in the administration and the address of a form" "$(printf '%s' "$S6891_ANSWER" | input_has 'Settings → General')$(printf '%s' "$S6891_ANSWER" | input_has 'recipient')" "11"
sq "DELETE FROM ka_api_tokeny WHERE nazev = 's6891'" > /dev/null
