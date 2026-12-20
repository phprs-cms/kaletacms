echo "== 4.1.7: after a status the list of pre-orders opens at the same order"
S7084_EXT=$(setting_or_empty extensions); features +preorders
S7084_DAY=$(site_time "+2 days" Y-m-d)
S7084_ID=$(sq "INSERT INTO ka_preorders (pickup_day, pickup_time, status, name, email, payment, food_total, token_hash, created_at, updated_at)
  VALUES ('$S7084_DAY', '11:00', 'new', 'S7084', 's7084@example.com', 'cash', 178, SHA2('s7084', 256), '2026-01-01 10:00:00', '2026-01-01 10:00:00'); SELECT LAST_INSERT_ID();")
admin_page "module=preorders&day=$S7084_DAY" > /dev/null; TOKEN=$(csrf)
expect "4.1.7: the row of an order has its anchor" "$(response_has_text "<tr id=\"order-$S7084_ID\"")" "1"
s7084_post() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=preorders&action=status" -d "_csrf=$TOKEN" -d "id=$S7084_ID" "$@" | sed "s#^$B##"; }
expect "4.1.7: a status from the list leads back to the order" "$(s7084_post -d status=preparing)|$(sq "SELECT status FROM ka_preorders WHERE id = $S7084_ID")" "/admin.php?module=preorders&day=$S7084_DAY#order-$S7084_ID|preparing"
expect "4.1.7: a status that no longer applies leads to its message at the top" "$(s7084_post -d status=preparing)" "/admin.php?module=preorders&day=$S7084_DAY"
sq "DELETE FROM ka_preorders WHERE id = $S7084_ID" > /dev/null; features --exact "$S7084_EXT"
