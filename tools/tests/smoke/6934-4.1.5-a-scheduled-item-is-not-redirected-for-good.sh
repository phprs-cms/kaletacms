echo "== 4.1.5: 'Hidden items redirect to' is temporary for an item that is scheduled, and for the address of the latest file"
mcp create_collection '{"name":"Dok S6934","slug":"dok-s6934","item_pages":true,"redirect_hidden_to":"/kontakt","fields":[{"label":"File","type":"file"}]}' > /dev/null
mcp save_collection_items '{"collection":"dok-s6934","items":[{"name":"Brzy S6934","slug":"brzy","visible":false},{"name":"Pryc S6934","slug":"pryc","visible":false},{"name":"Kos S6934","slug":"kos","visible":false}]}' > /dev/null
sq "UPDATE ka_kolekce_polozky SET zverejnit_od = '2099-01-10 08:00:00' WHERE nazev IN ('Brzy S6934', 'Kos S6934');
  UPDATE ka_kolekce_polozky SET smazano = '$(site_time)' WHERE nazev = 'Kos S6934'" > /dev/null
expect "4.1.5: scheduled – 302; hidden or in the trash – 301; never there – 404" "$(rcode /dok-s6934/brzy)|$(rcode /dok-s6934/pryc)|$(rcode /dok-s6934/kos)|$(rcode /dok-s6934/neni)" "302 $B/kontakt|301 $B/kontakt|301 $B/kontakt|404 "
mcp create_collection '{"name":"Listiny S6934","preset":"documents"}' > /dev/null
S6934_DOCS=$(sq "SELECT seo_link FROM ka_kolekce WHERE nazev = 'Listiny S6934'")
mcp update_collection "{\"collection\":\"$S6934_DOCS\",\"redirect_hidden_to\":\"/kontakt\"}" > /dev/null
mcp save_collection_item "{\"collection\":\"$S6934_DOCS\",\"name\":\"Cenik S6934\",\"slug\":\"cenik\",\"visible\":false}" > /dev/null
expect "4.1.5: the address of the latest file of a hidden document – 302" "$(rcode "/$S6934_DOCS/cenik/latest")" "302 $B/kontakt"
