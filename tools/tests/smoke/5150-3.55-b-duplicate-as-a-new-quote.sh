echo "== 3.55 B: Duplicate as a new quote – the same customer keeps their terms, another customer gets their own price list, nothing links back"
D5150_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +quotes +poptavky
d5150_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db(); $a = array_slice($argv, 1); '"$1" -- "${@:2}"); }
# d5150_post <jar> <fields…>: the Create draft of the duplicate page with a fresh token; prints the id of the draft it opens (the editor's address)
d5150_post() { local jar="$1"; shift; curl -s -b "$jar" -c "$jar" -o "$WORK/response" "$B/admin.php?module=quotes&action=duplicate&id=$D5150_S1"
  curl -s -b "$jar" -c "$jar" -o /dev/null -D "$WORK/d5150-headers" -X POST "$B/admin.php?module=quotes&action=duplicate" -d "_csrf=$(csrf)" "$@"
  { grep -i '^location:' "$WORK/d5150-headers" || true; } | tr -d '\r' | sed -n 's/.*action=edit&id=\([0-9]*\).*/\1/p'; }
d5150_lines() { sq "SELECT IFNULL(GROUP_CONCAT(CONCAT(name, ':', IFNULL(unit_price, '-'), ':', discount_percent) ORDER BY position SEPARATOR '|'), '') FROM ka_quote_lines WHERE quote_id = ${1:-0}"; }
d5150_source() { sq "SELECT CONCAT_WS('|', status, number, updated_at, SHA2(history, 256), total_net, valid_until, enquiry_id, deal_id, owner_id, (SELECT COUNT(*) FROM ka_quote_lines WHERE quote_id = q.id)) FROM ka_quotes q WHERE id = ${D5150_S1:-0}"; }
D5150_NOW=$(site_time)
D5150_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
D5150_FIRST=$(sq "SELECT IFNULL(MAX(id), 0) + 1 FROM ka_quotes")

# a products collection with a drill and a saw; the default list (CZK) and an export list in EUR
mcp_call "$API_TOKEN" create_collection '{"name":"Nářadí 5150","preset":"products"}' > /dev/null
D5150_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'naradi-5150'"); D5150_IDK="${D5150_IDK:-0}"
mcp_call "$API_TOKEN" save_collection_item '{"collection":"naradi-5150","name":"Vrtačka 5150","slug":"vrtacka-5150","values":{"code":"D5150"},"visible":true}' > /dev/null
mcp_call "$API_TOKEN" save_collection_item '{"collection":"naradi-5150","name":"Pila 5150","slug":"pila-5150","values":{"code":"P5150"},"visible":true}' > /dev/null
D5150_DRILL=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $D5150_IDK AND seo_link = 'vrtacka-5150'"); D5150_DRILL="${D5150_DRILL:-0}"
D5150_SAW=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $D5150_IDK AND seo_link = 'pila-5150'"); D5150_SAW="${D5150_SAW:-0}"
D5150_DEFAULT=$(d5150_php 'echo Kaleta\Core\Prices::defaultList($db, $app->settings())["id"];')
D5150_CURRENCY=$(sq "SELECT currency FROM ka_price_lists WHERE id = $D5150_DEFAULT")
sq "INSERT INTO ka_price_lists (name, currency, is_default, created_at, updated_at) VALUES ('Export 5150', 'EUR', 0, '$D5150_NOW', '$D5150_NOW')" > /dev/null
D5150_EUR=$(sq "SELECT id FROM ka_price_lists WHERE name = 'Export 5150'"); D5150_EUR="${D5150_EUR:-0}"
sq "INSERT INTO ka_prices (price_list_id, item_id, variant_code, code, label, unit_price, unit, vat_rate, note, updated_at) VALUES
  ($D5150_DEFAULT, $D5150_DRILL, '', 'D5150', '', 1000.00, 'ks', 21.00, '', '$D5150_NOW'), ($D5150_DEFAULT, $D5150_SAW, '', 'P5150', '', 500.00, 'ks', 21.00, '', '$D5150_NOW'),
  ($D5150_DEFAULT, NULL, '', 'MONT5150', 'Montáž 5150', 300.00, 'h', 21.00, '', '$D5150_NOW'),
  ($D5150_EUR, $D5150_DRILL, '', 'D5150', '', 40.00, 'ks', 21.00, '', '$D5150_NOW'), ($D5150_EUR, NULL, '', 'MONT5150', 'Montáž 5150', 12.00, 'h', 21.00, '', '$D5150_NOW')" > /dev/null
# customer A (the default list) and customer B, whose company has the EUR list
sq "INSERT INTO ka_companies (name, registration_no, vat_id, created_at, updated_at) VALUES ('Firma A 5150', '5150', 'CZ5150', '$D5150_NOW', '$D5150_NOW'), ('Firma B 5150', '', '', '$D5150_NOW', '$D5150_NOW')" > /dev/null
D5150_CA=$(sq "SELECT id FROM ka_companies WHERE name = 'Firma A 5150'"); D5150_CA="${D5150_CA:-0}"
D5150_CB=$(sq "SELECT id FROM ka_companies WHERE name = 'Firma B 5150'"); D5150_CB="${D5150_CB:-0}"
sq "UPDATE ka_companies SET price_list_id = $D5150_EUR WHERE id = $D5150_CB;
  INSERT INTO ka_contacts (email, email_norm, name, company_id, source, created_at, updated_at) VALUES ('anna5150@example.cz', 'anna5150@example.cz', 'Anna 5150', $D5150_CA, 'manual', '$D5150_NOW', '$D5150_NOW'),
  ('bara5150@example.cz', 'bara5150@example.cz', 'Bára 5150', $D5150_CB, 'manual', '$D5150_NOW', '$D5150_NOW')" > /dev/null
D5150_A=$(sq "SELECT id FROM ka_contacts WHERE email = 'anna5150@example.cz'"); D5150_A="${D5150_A:-0}"
D5150_BC=$(sq "SELECT id FROM ka_contacts WHERE email = 'bara5150@example.cz'"); D5150_BC="${D5150_BC:-0}"
D5150_ENQ=$(sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$D5150_NOW', 'Poptávka 5150', 'stranka:1', '/kontakt', 'anna5150@example.cz', '[]', 1); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, blokovat) VALUES ('nabidky-5150', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")', 'Jen Nabídky 5150', 'nabidky5150@example.cz', 1, 0)" > /dev/null
D5150_USER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'nabidky-5150'"); D5150_USER="${D5150_USER:-0}"
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($D5150_USER, 'quotes')" > /dev/null

# the source: customer A with an address, a title, texts, a 5 % discount, reverse charge and four lines (a manual price with a
# line discount, an own row, a free line, a saw); finalised, then linked to an enquiry and a deal, owned by someone else, expired validity
D5150_S1=$(d5150_php '$d = Kaleta\Core\Deals::save($app, null, ["title" => "Obchod 5150", "contact_id" => (int) $a[1]], (int) $a[0]);
  $q = Kaleta\Core\Quotes::save($app, null, ["contact_id" => (int) $a[1], "customer" => ["name" => "Anna 5150", "company" => "Firma A 5150", "address" => "Dílenská 1, Praha", "reg_no" => "5150", "vat_id" => "CZ5150", "email" => "anna5150@example.cz"],
    "title" => "Dílna 5150", "intro" => "Úvod 5150", "terms" => "Podmínky 5150", "discount_percent" => "5", "vat_mode" => "reverse_charge",
    "lines" => [["item_id" => (int) $a[2], "quantity" => "2", "unit_price" => "900", "discount_percent" => "10"], ["code" => "MONT5150", "quantity" => "1"],
      ["name" => "Doprava 5150", "quantity" => "1", "unit_price" => "250", "vat_rate" => "21"], ["item_id" => (int) $a[3], "quantity" => "1"]]], (int) $a[0])["id"];
  Kaleta\Core\Quotes::finalise($app, $q, (int) $a[0]);
  $db->run("UPDATE {quotes} SET deal_id = ?, enquiry_id = ?, owner_id = ?, valid_until = ? WHERE id = ?", [$d, (int) $a[4], (int) $a[5], Kaleta\Core\Clock::day("-10 days"), $q]); echo $q;' \
  "$D5150_ADMIN" "$D5150_A" "$D5150_DRILL" "$D5150_SAW" "$D5150_ENQ" "$D5150_USER")
D5150_S1="${D5150_S1:-0}"
D5150_N1=$(sq "SELECT number FROM ka_quotes WHERE id = $D5150_S1")
D5150_DEAL=$(sq "SELECT IFNULL(deal_id, 0) FROM ka_quotes WHERE id = $D5150_S1")
D5150_BEFORE=$(d5150_source)
expect "3.55 B: the source is a finalised quote of customer A with four lines, an enquiry and a deal" \
  "$(sq "SELECT CONCAT_WS('|', status, contact_id, company_id, price_list_id, enquiry_id > 0, deal_id > 0, owner_id) FROM ka_quotes WHERE id = $D5150_S1")|$(d5150_lines "$D5150_S1")" \
  "sent|$D5150_A|$D5150_CA|$D5150_DEFAULT|1|1|$D5150_USER|Vrtačka 5150:900.00:10.00|Montáž 5150:300.00:0.00|Doprava 5150:250.00:0.00|Pila 5150:500.00:0.00"

# the entry: More on the detail; the page with the pickers preselected with the source's customer
check "3.55 B: the quote detail offers Duplicate as a new quote in More" 200 "/admin.php?module=quotes&action=detail&id=$D5150_S1" 'data-quote-duplicate>'
check "3.55 B: the duplicate page names the source and preselects its customer" 200 "/admin.php?module=quotes&action=duplicate&id=$D5150_S1" 'data-quote-duplicate-form'
expect "3.55 B: … the contact and the company chosen, the source's number, the price list sentence, Create draft" \
  "$(sed -n '/id="kopie-kontakt"/,/<\/select>/p' "$WORK/response" | grep -c "<option value=\"$D5150_A\" selected>")|$(sed -n '/id="kopie-firma"/,/<\/select>/p' "$WORK/response" | grep -c "<option value=\"$D5150_CA\" selected>")|$(grep -c "$D5150_N1" "$WORK/response")|$(grep -c 'Produkty se ocení podle ceníku vybraného zákazníka' "$WORK/response")|$(grep -c 'data-quote-duplicate-create' "$WORK/response")" "1|1|1|1|1"

# the same customer: block with the address, title, discounts, reverse charge and manual prices stay; no enquiry, deal, revision, number; a fresh validity; the creator owns it
D5150_Q1=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_A -d company_id=$D5150_CA); D5150_Q1="${D5150_Q1:-0}"
expect "3.55 B: the same customer – a new draft (the editor opens) with the block, address, title, texts, discount, VAT mode and the source's list" \
  "$([ "$D5150_Q1" -ge "$D5150_FIRST" ] && echo new)|$(sq "SELECT CONCAT_WS('|', status, IFNULL(number, '-'), contact_id, company_id, customer_name, customer_company, customer_address, customer_vat_id, title, intro, terms, discount_percent, vat_mode, price_list_id, currency) FROM ka_quotes WHERE id = $D5150_Q1")" \
  "new|draft|-|$D5150_A|$D5150_CA|Anna 5150|Firma A 5150|Dílenská 1, Praha|CZ5150|Dílna 5150|Úvod 5150|Podmínky 5150|5.00|reverse_charge|$D5150_DEFAULT|$D5150_CURRENCY"
expect "3.55 B: … every line as it was, the manual price and the line discount included" "$(d5150_lines "$D5150_Q1")" "Vrtačka 5150:900.00:10.00|Montáž 5150:300.00:0.00|Doprava 5150:250.00:0.00|Pila 5150:500.00:0.00"
expect "3.55 B: … never copied: enquiry, deal, revision, the owner (the creator owns it), the expired validity (a fresh one)" \
  "$(sq "SELECT CONCAT_WS('|', IFNULL(enquiry_id, '-'), IFNULL(deal_id, '-'), IFNULL(revision_of, '-'), IFNULL(owner_id, '-'), IFNULL(valid_until, '-'), token_hash IS NULL, snapshot IS NULL, sent_at IS NULL) FROM ka_quotes WHERE id = $D5150_Q1")" \
  "-|-|-|$D5150_ADMIN|$(site_date '+30 days')|1|1|1"
expect "3.55 B: … the history says created, then duplicated from the source's number; the change log names the source" \
  "$(sq "SELECT history FROM ka_quotes WHERE id = $D5150_Q1" | php -r 'echo implode(",", array_map(fn ($h) => $h["action"] . (isset($h["note"]) ? ":" . $h["note"] : ""), json_decode(stream_get_contents(STDIN), true)));')|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'quotes' AND akce = 'duplicate' AND popis LIKE '%$D5150_N1%'")" \
  "created,duplicated:$D5150_N1|1"
check "3.55 B: the copy's detail shows Made as a copy of the source" 200 "/admin.php?module=quotes&action=detail&id=$D5150_Q1" "Vytvořena jako kopie $D5150_N1"

# another customer with an EUR list: their list prices, no discounts, the default VAT mode, no title, the free line without a price and a warning
D5150_Q2=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_BC -d company_id=0); D5150_Q2="${D5150_Q2:-0}"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/d5150-edit" "$B/admin.php?module=quotes&action=edit&id=$D5150_Q2"
expect "3.55 B: another customer – their block (no address), the company's EUR list, no discount, standard VAT, no title, the texts kept" \
  "$(sq "SELECT CONCAT_WS('|', contact_id, company_id, customer_name, customer_company, customer_address, title, intro, discount_percent, vat_mode, price_list_id, currency, IFNULL(enquiry_id, '-'), IFNULL(deal_id, '-'), IFNULL(revision_of, '-')) FROM ka_quotes WHERE id = $D5150_Q2")" \
  "$D5150_BC|$D5150_CB|Bára 5150|Firma B 5150|||Úvod 5150|0.00|standard|$D5150_EUR|EUR|-|-|-"
expect "3.55 B: … products and own rows priced from the EUR list, no line discount, the free line and the unpriced saw without a price" \
  "$(d5150_lines "$D5150_Q2")" "Vrtačka 5150:40.00:0.00|Montáž 5150:12.00:0.00|Doprava 5150:-:0.00|Pila 5150:-:0.00"
expect "3.55 B: … the editor says the free lines came without a price and asks to check the texts" \
  "$(grep -c 'volné řádky přišly bez ceny' "$WORK/d5150-edit")|$(grep -c 'Zkontrolujte úvod a podmínky' "$WORK/d5150-edit")" "1|1"

# a draft is a source too; a vanished product is left out with a warning and the draft is still made
D5150_Q3=$(d5150_php '$r = Kaleta\Core\Quotes::duplicate($app, (int) $a[0], (int) $a[1], (int) $a[2], (int) $a[3]); echo $r["id"];' "$D5150_Q2" "$D5150_BC" "$D5150_CB" "$D5150_ADMIN"); D5150_Q3="${D5150_Q3:-0}"
expect "3.55 B: a draft is copied too (same customer: its list and lines)" "$(sq "SELECT CONCAT_WS('|', status, currency, contact_id) FROM ka_quotes WHERE id = $D5150_Q3")|$(d5150_lines "$D5150_Q3")" \
  "draft|EUR|$D5150_BC|Vrtačka 5150:40.00:0.00|Montáž 5150:12.00:0.00|Doprava 5150:-:0.00|Pila 5150:-:0.00"
sq "UPDATE ka_kolekce_polozky SET smazano = '$D5150_NOW' WHERE idp = $D5150_SAW" > /dev/null
D5150_Q4=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_A -d company_id=$D5150_CA); D5150_Q4="${D5150_Q4:-0}"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/d5150-edit" "$B/admin.php?module=quotes&action=edit&id=$D5150_Q4"
expect "3.55 B: a product gone to the trash – its line is left out, named in a warning, and the draft is made" \
  "$([ "$D5150_Q4" -gt "$D5150_Q3" ] && echo new)|$(d5150_lines "$D5150_Q4")|$(grep -c 'Řádek 4 (Pila 5150) byl vynechán' "$WORK/d5150-edit")" \
  "new|Vrtačka 5150:900.00:10.00|Montáž 5150:300.00:0.00|Doprava 5150:250.00:0.00|1"

# without Customers: no pickers, the copy keeps the block as text and stores no ids
sq "DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
JAR_D5150="$WORK/jar-d5150"; rm -f "$JAR_D5150"
curl -s -c "$JAR_D5150" -o "$WORK/response" "$B/admin.php"
curl -s -b "$JAR_D5150" -c "$JAR_D5150" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=nabidky-5150 --data-urlencode "password=$PASSWORD"
curl -s -b "$JAR_D5150" -c "$JAR_D5150" -o "$WORK/response" "$B/admin.php?module=quotes&action=duplicate&id=$D5150_S1"
expect "3.55 B: without Customers the page has no picker and says the copy keeps the details as text" \
  "$(grep -c 'data-pick=' "$WORK/response")|$(grep -c 'data-quote-duplicate-text' "$WORK/response")" "0|1"
D5150_Q5=$(d5150_post "$JAR_D5150" -d id=$D5150_S1 -d contact_id=$D5150_BC -d company_id=$D5150_CB); D5150_Q5="${D5150_Q5:-0}"
curl -s -b "$JAR_D5150" -c "$JAR_D5150" -o "$WORK/d5150-edit" "$B/admin.php?module=quotes&action=edit&id=$D5150_Q5"
expect "3.55 B: … a forged customer is ignored, no ids are stored, the block and terms stay, and the flash says the link was not kept" \
  "$([ "$D5150_Q5" -gt "$D5150_Q4" ] && echo new)|$(sq "SELECT CONCAT_WS('|', IFNULL(contact_id, '-'), IFNULL(company_id, '-'), customer_company, customer_address, discount_percent, owner_id) FROM ka_quotes WHERE id = $D5150_Q5")|$(grep -c 'propojení se záznamem zákazníka se nezachovalo' "$WORK/d5150-edit")" \
  "new|-|-|Firma A 5150|Dílenská 1, Praha|5.00|$D5150_USER|1"

# the copy's first send gets a fresh number of its own; the source never changed
D5150_N2=$(d5150_php 'echo Kaleta\Core\Quotes::finalise($app, (int) $a[0], (int) $a[1])["number"];' "$D5150_Q1" "$D5150_ADMIN")
expect "3.55 B: the copy finalised gets a new number (no /2 of a revision); the source – status, number, history, lines, links – is unchanged" \
  "$([ -n "$D5150_N2" ] && [ "$D5150_N2" != "$D5150_N1" ] && [ "${D5150_N2#"$D5150_N1"/}" = "$D5150_N2" ] && echo fresh)|$(d5150_source)" "fresh|$D5150_BEFORE"
expect "3.55 B: an unknown quote answers 404" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$B/admin.php?module=quotes&action=duplicate&id=99999999")" "404"

# review: only the Customer picker changed – the preselected company of the source is not the new person's company; it follows
# the contact (Firma B and its EUR list), never Firma A's name, registration number, VAT ID and list
D5150_Q6=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_BC -d company_id=$D5150_CA); D5150_Q6="${D5150_Q6:-0}"
expect "3.55 B review: another contact with the source's company still chosen – the company follows the contact (block and list of Firma B)" \
  "$([ "$D5150_Q6" -gt "$D5150_Q5" ] && echo new)|$(sq "SELECT CONCAT_WS('|', contact_id, company_id, customer_name, customer_company, customer_reg_no, customer_vat_id, price_list_id, currency, discount_percent) FROM ka_quotes WHERE id = $D5150_Q6")|$(d5150_lines "$D5150_Q6")" \
  "new|$D5150_BC|$D5150_CB|Bára 5150|Firma B 5150|||$D5150_EUR|EUR|0.00|Vrtačka 5150:40.00:0.00|Montáž 5150:12.00:0.00|Doprava 5150:-:0.00"

# review: another customer on the same (default) price list – products and own rows take today's list price, never the old
# customer's manual 900; the free line keeps its price; no discounts
sq "INSERT INTO ka_contacts (email, email_norm, name, company_id, source, created_at, updated_at) VALUES ('cyril5150@example.cz', 'cyril5150@example.cz', 'Cyril 5150', NULL, 'manual', '$D5150_NOW', '$D5150_NOW')" > /dev/null
D5150_CC=$(sq "SELECT id FROM ka_contacts WHERE email = 'cyril5150@example.cz'"); D5150_CC="${D5150_CC:-0}"
D5150_Q7=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_CC -d company_id=0); D5150_Q7="${D5150_Q7:-0}"
expect "3.55 B review: another customer on the same list – the drill at today's list price (not the manual 900), the free line kept, no discounts" \
  "$([ "$D5150_Q7" -gt "$D5150_Q6" ] && echo new)|$(sq "SELECT CONCAT_WS('|', contact_id, IFNULL(company_id, '-'), price_list_id, discount_percent) FROM ka_quotes WHERE id = $D5150_Q7")|$(d5150_lines "$D5150_Q7")" \
  "new|$D5150_CC|-|$D5150_DEFAULT|0.00|Vrtačka 5150:1000.00:0.00|Montáž 5150:300.00:0.00|Doprava 5150:250.00:0.00"

# review: a contact with no company of their own and the source's company left chosen – the company stays (block and list)
D5150_Q8=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_CC -d company_id=$D5150_CA); D5150_Q8="${D5150_Q8:-0}"
expect "3.55 B review: a contact without a company keeps the company left chosen – Firma A's name, reg. no. and VAT ID, its list" \
  "$([ "$D5150_Q8" -gt "$D5150_Q7" ] && echo new)|$(sq "SELECT CONCAT_WS('|', contact_id, company_id, customer_name, customer_company, customer_reg_no, customer_vat_id, price_list_id) FROM ka_quotes WHERE id = $D5150_Q8")" \
  "new|$D5150_CC|$D5150_CA|Cyril 5150|Firma A 5150|5150|CZ5150|$D5150_DEFAULT"

# review (mirror of the fixed bug): only the Company picker changed – Anna of Firma A does not go to Firma B's copy
D5150_Q9=$(d5150_post "$JAR" -d id=$D5150_S1 -d contact_id=$D5150_A -d company_id=$D5150_CB); D5150_Q9="${D5150_Q9:-0}"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/d5150-edit" "$B/admin.php?module=quotes&action=edit&id=$D5150_Q9"
expect "3.55 B review: another company with the source's contact still chosen – no contact, no old e-mail, Firma B's block and EUR list, and a warning" \
  "$([ "$D5150_Q9" -gt "$D5150_Q8" ] && echo new)|$(sq "SELECT CONCAT_WS('|', IFNULL(contact_id, '-'), company_id, customer_company, customer_email, price_list_id) FROM ka_quotes WHERE id = $D5150_Q9")|$(grep -c 'Kontaktní osoba původní nabídky patří k jiné firmě' "$WORK/d5150-edit")" \
  "new|-|$D5150_CB|Firma B 5150||$D5150_EUR|1"

# review: without Customers a copy for the same customer stays on the source's price list (Q2: Bára's EUR list), not the default
D5150_Q10=$(d5150_post "$JAR_D5150" -d id=$D5150_Q2); D5150_Q10="${D5150_Q10:-0}"
expect "3.55 B review: without Customers the copy keeps the source's EUR list and its prices, the details as text" \
  "$([ "$D5150_Q10" -gt "$D5150_Q9" ] && echo new)|$(sq "SELECT CONCAT_WS('|', IFNULL(contact_id, '-'), customer_company, price_list_id, currency) FROM ka_quotes WHERE id = $D5150_Q10")|$(d5150_lines "$D5150_Q10")" \
  "new|-|Firma B 5150|$D5150_EUR|EUR|Vrtačka 5150:40.00:0.00|Montáž 5150:12.00:0.00|Doprava 5150:-:0.00"

# clean up
sq "DELETE FROM ka_quote_lines WHERE quote_id >= $D5150_FIRST; DELETE FROM ka_quotes WHERE id >= $D5150_FIRST;
  DELETE FROM ka_deal_stage_history WHERE deal_id = $D5150_DEAL; DELETE FROM ka_deals WHERE id = $D5150_DEAL; DELETE FROM ka_poptavky WHERE idp = ${D5150_ENQ:-0};
  DELETE FROM ka_prices WHERE price_list_id = $D5150_EUR OR code IN ('D5150', 'P5150', 'MONT5150'); DELETE FROM ka_price_lists WHERE id = $D5150_EUR;
  DELETE FROM ka_contacts WHERE id IN ($D5150_A, $D5150_BC, ${D5150_CC:-0}); DELETE FROM ka_companies WHERE id IN ($D5150_CA, $D5150_CB);
  DELETE FROM ka_kolekce_polozky WHERE idk = $D5150_IDK; DELETE FROM ka_kolekce WHERE idk = $D5150_IDK;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user = $D5150_USER; DELETE FROM ka_uzivatele WHERE idu = $D5150_USER" > /dev/null
features --exact "$D5150_EXT"
