echo "== 4.1.7: the phone and the e-mail of an enquiry are links, the linked customer can be called"
S7086_EXT=$(setting_or_empty extensions); features +customers
sq "INSERT INTO ka_contacts (email, email_norm, name, phone, source, created_at, updated_at) VALUES ('s7086@example.com', 's7086@example.com', 'Jane S7086', '+420 777 708 600', 'manual', '$(site_time)', '$(site_time)')" > /dev/null
S7086_CONTACT=$(sq "SELECT id FROM ka_contacts WHERE email = 's7086@example.com'")
S7086_ID=$(sq "INSERT INTO ka_poptavky (datum, formular, stranka, email, contact_id, data, stav) VALUES ('$(site_time)', 'S7086', '/', 's7086@example.com', $S7086_CONTACT,
  '[[\"Mail\",\"s7086@example.com\"],[\"Mobile\",\"777 100 108\"],[\"Day\",\"12. 3. 2026\"],[\"Text\",\"<b>call</b> 777 100 108\"]]', 1); SELECT LAST_INSERT_ID();")
admin_page "module=enquiries&action=detail&id=$S7086_ID" > /dev/null
expect "4.1.7: the e-mail and the phone are links, a date and a text are not" \
  "$(response_has_text '<dd><a href="mailto:s7086@example.com">s7086@example.com</a></dd>')|$(response_has_text '<dd><a href="tel:777100108">777 100 108</a></dd>')|$(response_has_text '<dd>12. 3. 2026</dd>')|$(response_has_text '<dd>&lt;b&gt;call&lt;/b&gt; 777 100 108</dd>')" "1|1|1|1"
expect "4.1.7: the bar of the record calls the customer" "$(response_has_text 'href="tel:+420777708600" data-record-call')" "1"
sq "DELETE FROM ka_poptavky WHERE idp = $S7086_ID; DELETE FROM ka_contacts WHERE id = $S7086_CONTACT" > /dev/null; features --exact "$S7086_EXT"
