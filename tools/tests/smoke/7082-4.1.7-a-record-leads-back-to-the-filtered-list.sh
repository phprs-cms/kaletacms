echo "== 4.1.7: an enquiry and a booking lead back to the list as it was filtered"
sq "INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav) VALUES ('$(site_time)', 'S7082', '/', 's7082@example.com', '[[\"Name\",\"Jane S7082\"]]', 1)" > /dev/null
S7082_IDP=$(sq "SELECT MAX(idp) FROM ka_poptavky WHERE formular = 'S7082'")
admin_page "module=enquiries&status=otevrene&category=-&search=s7082" > /dev/null; TOKEN=$(csrf)
admin_page "module=enquiries&action=detail&id=$S7082_IDP" > /dev/null
expect "4.1.7: the back link keeps the filter" "$(response_has_text 'href="/admin.php?module=enquiries&amp;status=otevrene&amp;category=-&amp;search=s7082">←')" "1"
s7082_post() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=enquiries&action=$1" -d "_csrf=$TOKEN" "${@:2}" | sed "s#^$B##"; }
expect "4.1.7: resolving returns to the filtered list" "$(s7082_post status -d "idp=$S7082_IDP" -d stav=2)" "/admin.php?module=enquiries&status=otevrene&category=-&search=s7082"
expect "4.1.7: so do the actions on the selected ones" "$(s7082_post bulk -d "oznacene[]=$S7082_IDP" -d provest=vyridit)" "/admin.php?module=enquiries&status=otevrene&category=-&search=s7082"
admin_page "module=enquiries" > /dev/null
expect "4.1.7: the list opened from the menu forgets the filter" "$(s7082_post status -d "idp=$S7082_IDP" -d stav=1)" "/admin.php?module=enquiries"
admin_page "module=enquiries&status=nonsense&category=nonsense" > /dev/null
expect "4.1.7: an unknown filter value is not kept" "$(s7082_post delete -d "idp=$S7082_IDP")" "/admin.php?module=enquiries"
S7082_EXT=$(setting_or_empty extensions); features +bookings
sq "INSERT INTO ka_booking_services (id, name, duration_min) VALUES (7082, 'S7082', 60); INSERT INTO ka_booking_staff (id, name) VALUES (7082, 'S7082');
  INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, status, name, email, token_hash, created_at) VALUES (7082, 7082, '2031-01-06 10:00:00', '2031-01-06 11:00:00', 'confirmed', 'Jane', 's7082@example.com', SHA2('s7082', 256), '$(site_time)')" > /dev/null
admin_page "module=bookings&view=vse&staff=7082" > /dev/null
admin_page "module=bookings&action=detail&id=$(sq "SELECT MAX(id) FROM ka_bookings WHERE service_id = 7082")" > /dev/null
expect "4.1.7: a booking leads back to the filtered list too" "$(response_has_text 'href="/admin.php?module=bookings&amp;view=vse&amp;staff=7082">←')" "1"
sq "DELETE FROM ka_bookings WHERE service_id = 7082; DELETE FROM ka_booking_services WHERE id = 7082; DELETE FROM ka_booking_staff WHERE id = 7082" > /dev/null; features --exact "$S7082_EXT"
