echo "== 4.2.0: Pages, News and collection items – one visible action per row, the rest in a popover menu under ⋯"
L7230_BEFORE=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'home_page'") # earlier sections change the home page: this one brings its own
sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('l7230-home', 'L7230 home page', '', 1, 0, '{\"v\":1,\"deti\":[]}')" > /dev/null
L7230_HOME=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'l7230-home'"); sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('home_page', '$L7230_HOME')" > /dev/null
sq "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('l7230-text', 'L7230 text page', '<p>x</p>', 1, 0)" > /dev/null
L7230_TEXT=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'l7230-text'")
admin_page 'module=pages' > /dev/null
l7230_row() { php -r 'preg_match("~<tr[^>]*>(?:(?!</tr>).)*popovertarget=\"vice-stranka-" . $argv[2] . "\"(?:(?!</tr>).)*</tr>~s", file_get_contents($argv[1]), $m); echo $m[0] ?? "";' -- "$WORK/response" "$1"; }
L7230_ROWS=$(grep -c '<td class="akce">' "$WORK/response")
expect "4.2.0: every page row has one ⋯ button and one menu" "$(grep -c 'class="radek-vice" type="button" popovertarget="vice-stranka-' "$WORK/response")|$(grep -c 'class="radek-vice-menu" id="vice-stranka-[0-9]*" popover' "$WORK/response")" "$L7230_ROWS|$L7230_ROWS"
expect "4.2.0: no id is used twice on the Pages list" "$(grep -o ' id="[^"]*"' "$WORK/response" | sort | uniq -d | head -1)" ""
l7230_row "$L7230_TEXT" > "$WORK/row7230"
expect "4.2.0: a text page – its form as the visible action, the menu has the builder, a subpage, Duplicate and the trash" \
  "$(grep -c "<td class=\"akce\">[[:space:]]*<a href=\"[^\"]*action=edit&amp;id=$L7230_TEXT\">" "$WORK/row7230")|$(grep -c "action=builder&amp;id=$L7230_TEXT\">" "$WORK/row7230")|$(grep -c "action=new&amp;parent=$L7230_TEXT\"" "$WORK/row7230")|$(grep -c 'action=duplicate">' "$WORK/row7230")|$(grep -c 'action=delete" data-potvrdit="[^"]*">.*<button class="nebezpecne" type="submit">' "$WORK/row7230")" "1|1|1|1|1"
l7230_row "$L7230_HOME" > "$WORK/row7230"
expect "4.2.0: the home page (built) – the texts on a phone, the builder on a computer, the settings in the menu, never the trash" \
  "$(grep -c 'class="jen-telefon" href="[^"]*action=texts' "$WORK/row7230")|$(grep -c 'class="jen-pocitac" href="[^"]*action=builder' "$WORK/row7230")|$(grep -c "^[[:space:]]*<a href=\"[^\"]*action=edit&amp;id=$L7230_HOME\">" "$WORK/row7230")|$(grep -c 'action=delete"' "$WORK/row7230")" "1|1|1|0"
L7230_CSRF=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=duplicate" -d "_csrf=$L7230_CSRF" -d "ids=$L7230_TEXT" --data-urlencode "titulek=L7230 text page"
expect "4.2.0: Duplicate from the menu posts the same form as before" "$(sq "SELECT COUNT(*) FROM ka_stranky WHERE titulek LIKE 'L7230 text page%' AND smazano IS NULL")" "2"
admin_page 'module=news' > /dev/null
L7230_NEWS=$(grep -c 'popovertarget="vice-novinka-' "$WORK/response")
expect "4.2.0: News – the checkbox leads the row and belongs to the bulk form, no separate Edit link, Duplicate in the menu" \
  "$(grep -c '<td><input type="checkbox" name="smaz\[\]" value="[0-9]*" form="hromadne"' "$WORK/response")|$(grep -c '<td class="akce"><a href="[^"]*action=edit' "$WORK/response")|$(grep -c 'formaction="[^"]*action=duplicate" name="idc"' "$WORK/response")|$(grep -c 'data-vybrat-vse="hromadne"' "$WORK/response")" "$L7230_NEWS|0|$L7230_NEWS|1"
sq "DELETE FROM ka_stranky WHERE titulek LIKE 'L7230 text page%'" > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('home_page', '$L7230_BEFORE'); DELETE FROM ka_stranky WHERE seo_link = 'l7230-home'" > /dev/null
