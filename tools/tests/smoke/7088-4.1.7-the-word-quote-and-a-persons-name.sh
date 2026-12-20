echo "== 4.1.7: a price quote is not labelled with the word for a quotation, a person's name not with the word for a thing's"
S7088_EXT=$(setting_or_empty extensions); features +quotes +customers +bookings
sq "INSERT INTO ka_contacts (email, email_norm, name, source, created_at, updated_at) VALUES ('s7088@example.com', 's7088@example.com', 'Jane S7088', 'manual', '$(site_time)', '$(site_time)')" > /dev/null
S7088_CONTACT=$(sq "SELECT id FROM ka_contacts WHERE email = 's7088@example.com'")
admin_page "module=bookings&action=new" > /dev/null
S7088_LANG=$(grep -o '<html lang="[a-z-]*"' "$WORK/response" | cut -d'"' -f2)
s7088_text() { boot_php 'Kaleta\Core\Language::set("'"$S7088_LANG"'", "admin-"); echo e(t("'"$1"'"));'; }
expect "4.1.7: the customer of a new booking" "$(response_has_text "<label for=\"jmeno\">$(s7088_text 'Full name')</label>")" "1"
admin_page "module=bookings&action=staff_edit" > /dev/null
expect "4.1.7: a person who takes bookings" "$(response_has_text "<label for=\"name\">$(s7088_text 'Full name')</label>")" "1"
sq "INSERT INTO ka_quotes (number, status, contact_id, price_list_id, currency, created_at, updated_at) VALUES ('S7088', 'draft', $S7088_CONTACT, 0, 'CZK', '$(site_time)', '$(site_time)')" > /dev/null
admin_page "module=quotes" > /dev/null
expect "4.1.7: the list of quotes" "$(response_has_text "<th scope=\"col\">$(s7088_text 'Price quote')</th>")" "1"
sq "DELETE FROM ka_quotes WHERE number = 'S7088'; DELETE FROM ka_contacts WHERE id = $S7088_CONTACT" > /dev/null; features --exact "$S7088_EXT"
