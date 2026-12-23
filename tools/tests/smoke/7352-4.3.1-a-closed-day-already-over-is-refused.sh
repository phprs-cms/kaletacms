echo "== 4.3.1: a closed day that is already over (last year's date in January) is refused, never saved out of sight"
s7352_day() { php -r 'echo (new DateTimeImmutable($argv[1], new DateTimeZone($argv[2])))->format("Y-m-d");' -- "$1" "$(setting_plain time_zone)"; }
s7352_add() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=$1" -d "_csrf=$(csrf)" -d "exception_from=$2" -d "exception_to=$3" -d exception_closed=1 -d "exception_note=S7352 $4" -d exception_notice=6
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"; }
S7352_YESTERDAY=$(s7352_day yesterday); S7352_TODAY=$(s7352_day today); S7352_TOMORROW=$(s7352_day tomorrow); S7352_LAST=$(s7352_day '-1 year')
for a in hours_add save; do
  s7352_add $a "$S7352_LAST" "" past
  expect "4.3.1: $a – a day that is over: an error, no row, what was typed comes back" "$(grep -c 'class="hlaska hlaska-chyba"' "$WORK/response") $(sq "SELECT COUNT(*) FROM ka_hours_exceptions WHERE note LIKE 'S7352%'") $(grep -c "name=\"exception_from\" value=\"$S7352_LAST\"" "$WORK/response") $(grep -c 'value="S7352 past"' "$WORK/response")" "1 0 1 1"
done
s7352_add hours_add "$S7352_LAST" "$S7352_YESTERDAY" range
expect "4.3.1: a range that ended yesterday is over too" "$(sq "SELECT COUNT(*) FROM ka_hours_exceptions WHERE note LIKE 'S7352%'")" "0"
s7352_add hours_add "$S7352_YESTERDAY" "$S7352_TOMORROW" running
s7352_add hours_add "$S7352_TODAY" "" today
s7352_add hours_add "$S7352_TOMORROW" "" next
expect "4.3.1: one that still runs, today and tomorrow are saved" "$(sq "SELECT GROUP_CONCAT(CONCAT(note, ' ', date_from, ' ', date_to) ORDER BY id) FROM ka_hours_exceptions WHERE note LIKE 'S7352%'")" "S7352 running $S7352_YESTERDAY $S7352_TOMORROW,S7352 today $S7352_TODAY $S7352_TODAY,S7352 next $S7352_TOMORROW $S7352_TOMORROW"
sq "DELETE FROM ka_hours_exceptions WHERE note LIKE 'S7352%'" > /dev/null
