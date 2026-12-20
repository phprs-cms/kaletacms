echo "== 4.1.7: update_page does not hide the home page"
S7102_HOME=$(setting_stored home_page)
mcp create_page '{"title":"Home S7102","slug":"home-s7102","content":"<p>S7102</p>","visible":true}' > "$WORK/response"; S7102_ID=$(mcp_value id)
s7102_visible() { sq "SELECT zobrazit FROM ka_stranky WHERE ids = $S7102_ID"; }
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('home_page', '$S7102_ID')" > /dev/null
# every call outside "$( )": bash 3.2 expands {…,…} there into more arguments
mcp update_page "{\"id\":$S7102_ID,\"visible\":false}" > "$WORK/response"
expect "4.1.7: hiding the home page is refused and says what to do" "$(grep -c 'home page cannot be hidden.*home_page' "$WORK/response") $(s7102_visible)" "1 1"
mcp update_page "{\"id\":$S7102_ID,\"title\":\"Home S7102 b\",\"visible\":true}" > /dev/null
expect "4.1.7: its other fields can be changed" "$(sq "SELECT titulek FROM ka_stranky WHERE ids = $S7102_ID")" "Home S7102 b"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('home_page', '$S7102_HOME')" > /dev/null
mcp update_page "{\"id\":$S7102_ID,\"visible\":false}" > /dev/null
expect "4.1.7: another page can be hidden" "$(s7102_visible)" "0"
sq "DELETE FROM ka_stranky WHERE ids = $S7102_ID" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
