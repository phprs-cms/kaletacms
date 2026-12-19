echo "== 4.1.2: pre-orders – a hand-out or a \"not collected\" marked by mistake is taken back"
U6771_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +preorders
U6771_DAY=$(site_time "+2 days" Y-m-d); U6771_PAST=$(site_time "-2 days" Y-m-d)
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=preorders"; U6771_TOKEN=$(csrf)
u6771_order() { sq "INSERT INTO ka_preorders (pickup_day, pickup_time, status, name, email, payment, food_total, token_hash, created_at, updated_at)
  VALUES ('$2', '11:00', 'ready', 'Test $1', '$1-6771@example.cz', 'cash', 178, SHA2('$1-6771', 256), '2026-01-01 10:00:00', '2026-01-01 10:00:00'); SELECT LAST_INSERT_ID();"; }
u6771_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=preorders&action=$1" -d "id=$2" "${@:3}"; }
u6771_seen() { curl -s -b "$JAR" "$B/admin.php?module=preorders&action=detail&id=$1" | { grep -o 'name="zmeneno" value="[^"]*"' || true; } | head -1 | sed 's/.*value="//;s/"$//'; }
u6771_row() { sq "SELECT CONCAT_WS('|', status, IFNULL(packaging, '-'), IFNULL(paid_total, '-'), IFNULL(paid_by, '-'), IFNULL(handed_at, '-')) FROM ka_preorders WHERE id = $1"; }
u6771_taken() { boot_php '$t = Kaleta\Core\Preorders::totals(Kaleta\Core\Preorders::ofDay($app->db(), "'"$U6771_DAY"'")); echo $t["handed"], "|", $t["taken"]["cash"], "|", $t["packaging"];'; }
U6771_A=$(u6771_order a "$U6771_DAY")
u6771_post hand "$U6771_A" -d "_csrf=$U6771_TOKEN" -d obaly=12,50 -d platba=cash -d obaly_puvodni= > /dev/null
U6771_SEEN=$(u6771_seen "$U6771_A")
expect "4.1.2 undo: the hand-out is in the totals of the day, its page offers the undo with a confirmation" \
  "$(u6771_taken)|$(curl -s -b "$JAR" "$B/admin.php?module=preorders&action=detail&id=$U6771_A" | grep -c 'action=undo" data-potvrdit="')" "1|190.5|12.5|1"
u6771_post undo "$U6771_A" --data-urlencode "zmeneno=$U6771_SEEN" > /dev/null
curl -s -b "$JAR" -o /dev/null "$B/admin.php?module=preorders&action=undo&id=$U6771_A&zmeneno=$(php -r 'echo rawurlencode($argv[1]);' "$U6771_SEEN")"
u6771_post undo "$U6771_A" -d "_csrf=$U6771_TOKEN" --data-urlencode "zmeneno=2026-01-01 10:00:00" > /dev/null
u6771_post undo "$U6771_A" -d "_csrf=$U6771_TOKEN" > /dev/null
expect "4.1.2 undo: without the form token, as a link and from a stale page nothing changes" "$(sq "SELECT CONCAT(status, '|', paid_total) FROM ka_preorders WHERE id = $U6771_A")" "handed|190.50"
u6771_post undo "$U6771_A" -d "_csrf=$U6771_TOKEN" --data-urlencode "zmeneno=$U6771_SEEN" > /dev/null
expect "4.1.2 undo: the order is ready again, packaging and payment are cleared, the totals of the day dropped by them" "$(u6771_row "$U6771_A")#$(u6771_taken)" "ready|-|-|-|-#0|0|0"
expect "4.1.2 undo: the history keeps the hand-out with its amount and the undo, both with the person; the change log has one line" \
  "$(sq "SELECT GROUP_CONCAT(CONCAT(action, ':', detail, ':', user_id IS NOT NULL) ORDER BY id SEPARATOR ',') FROM ka_preorder_log WHERE preorder_id = $U6771_A")|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'preorders' AND akce = 'undo_hand'")" \
  "handed:cash 190.50:1,hand_undone:cash 190.50:1|1"
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=preorders&action=detail&id=$U6771_A"
expect "4.1.2 undo: the history on the screen shows both amounts" "$(grep '^<li>' "$WORK/response" | grep -c '190,50')" "2"
u6771_post undo "$U6771_A" -d "_csrf=$U6771_TOKEN" --data-urlencode "zmeneno=$U6771_SEEN" > /dev/null
u6771_post hand "$U6771_A" -d "_csrf=$U6771_TOKEN" -d obaly=5 -d platba=card -d obaly_puvodni= > /dev/null
expect "4.1.2 undo: a second click changes nothing, the order can be handed out again" "$(sq "SELECT CONCAT(status, '|', paid_total, '|', paid_by) FROM ka_preorders WHERE id = $U6771_A")" "handed|183.00|card"
# "not collected" by mistake: back while the pickup time lasts (the packaging saved ahead stays); afterwards the hourly job would mark it again
U6771_B=$(u6771_order b "$U6771_DAY"); U6771_C=$(u6771_order c "$U6771_PAST")
for U6771_I in "$U6771_B" "$U6771_C"; do
  u6771_post packaging "$U6771_I" -d "_csrf=$U6771_TOKEN" -d obaly=10 > /dev/null; u6771_post noshow "$U6771_I" -d "_csrf=$U6771_TOKEN" > /dev/null
  u6771_post undo "$U6771_I" -d "_csrf=$U6771_TOKEN" --data-urlencode "zmeneno=$(sq "SELECT updated_at FROM ka_preorders WHERE id = $U6771_I")" > /dev/null
done
expect "4.1.2 undo: not collected goes back to ready before the pickup time is over, with its packaging; after it only the hand-out is left" "$(u6771_row "$U6771_B")#$(u6771_row "$U6771_C")" "ready|10.00|-|-|-#no_show|10.00|-|-|-"
# the retention removed the person: the order is closed, and the page says why
sq "UPDATE ka_preorders SET name = '', email = '', anonymised_at = NOW() WHERE id = $U6771_A" > /dev/null
u6771_post undo "$U6771_A" -d "_csrf=$U6771_TOKEN" --data-urlencode "zmeneno=$(sq "SELECT updated_at FROM ka_preorders WHERE id = $U6771_A")" > /dev/null
expect "4.1.2 undo: an order whose personal data are removed stays handed out, its page has no undo" \
  "$(sq "SELECT CONCAT(status, '|', paid_total) FROM ka_preorders WHERE id = $U6771_A")|$(curl -s -b "$JAR" "$B/admin.php?module=preorders&action=detail&id=$U6771_A" | grep -c 'action=undo')" "handed|183.00|0"
sq "DELETE FROM ka_preorders WHERE id IN ($U6771_A, $U6771_B, $U6771_C)" > /dev/null # the history goes with them (foreign key)
features --exact "$U6771_EXT"
