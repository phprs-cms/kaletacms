echo "== 4.2.0: save_menu says which items visitors will not see and which links lead nowhere"
S7275_LOOK=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'look_draft'")
S7275_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'"); S7275_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'en')" > /dev/null
S7275_OK=$(mcp create_page '{"title":"S7275 shown","slug":"s7275-shown","content":"<p>x</p>","visible":true}' > "$WORK/response"; mcp_value id)
S7275_HID=$(mcp create_page '{"title":"S7275 hidden","slug":"s7275-hidden"}' > "$WORK/response"; mcp_value id)
mcp create_page '{"title":"S7275 English","slug":"s7275-english","content":"<p>x</p>","visible":true,"language":"en"}' > /dev/null
mcp save_menu "{\"location\":\"main\",\"items\":[{\"type\":\"page\",\"page_id\":$S7275_OK},{\"type\":\"page\",\"page_id\":999999},{\"type\":\"link\",\"text\":\"Out\",\"url\":\"https://example.org/x\"},{\"type\":\"link\",\"text\":\"Good\",\"url\":\"/s7275-shown?a=1#b\"},{\"type\":\"group\",\"text\":\"More\",\"children\":[{\"type\":\"page\",\"page_id\":$S7275_HID},{\"type\":\"link\",\"text\":\"Lost\",\"url\":\"/s7275-čaj\"}]}]}" > "$WORK/response"
expect "4.2.0: a missing page, a hidden page in a submenu and a link to a 404 are named; the items are saved" "$(response_value notes)|$(response_value items 4 children | grep -c Lost)" \
  '["An item points at a page that no longer exists.","The item “S7275 hidden” points at a hidden page – visitors do not see it in the menu.","The link /s7275-čaj leads to a page that does not exist."]|1'
mcp get_menu '{"location":"main"}' > "$WORK/response"
expect "4.2.0: get_menu answers as before" "$(response_value notes)" "null"
mcp save_menu '{"location":"main","language":"en","items":[{"type":"link","text":"E","url":"/s7275-english"},{"type":"link","text":"E","url":"/en/s7275-english"}]}' > "$WORK/response"
expect "4.2.0: a plain path in the menu of a language version leads to its page there – no note" "$(response_value notes)|$(response_value items | grep -o s7275-english | wc -l | tr -d ' ')" "null|2"
sq "DELETE FROM ka_stranky WHERE seo_link LIKE 's7275-%'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('look_draft', '$(printf %s "$S7275_LOOK" | sed "s/\\\\/\\\\\\\\/g;s/'/''/g")'), ('additional_languages', '$S7275_LANGS')" > /dev/null
features --exact "$S7275_FEATURES"
