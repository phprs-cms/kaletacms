echo "== 4.1.8: customers held by open deals never stop the retention of the others"
T7125_MONTHS=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'contacts_months'"); setting contacts_months 12
T7125_OUT=$(app_db_php 'use Kaleta\Core\Contacts; $n = Contacts::PURGE_BATCH; $old = "2001-01-01 08:00:00"; $db->transaction(function ($db) use ($n, $old): void {
    for ($i = 1; $i <= $n + 5; $i++) { $id = $db->insert("contacts", ["email" => "", "name" => "T7125 " . $i, "phone" => "", "language" => "", "source" => "manual", "last_activity_at" => $old, "created_at" => $old, "updated_at" => $old]);
      if ($i <= $n) { $db->insert("deals", ["title" => "T7125", "stage" => "new", "contact_id" => $id, "created_at" => $old, "updated_at" => $old]); } } });
  $first = (int) $db->value("SELECT MIN(id) FROM {contacts} WHERE name LIKE ?", ["T7125 %"]); Contacts::purge($app);
  echo $db->value("SELECT COUNT(*) FROM {contacts} WHERE id >= ? AND anonymised_at IS NULL AND name LIKE ?", [$first, "T7125 %"]) - $n, "|", $db->value("SELECT COUNT(*) FROM {deals} d JOIN {contacts} c ON c.id = d.contact_id WHERE d.title = ? AND c.anonymised_at IS NULL", ["T7125"]) - $n, "|", $first;' 2>&1) || true
expect "4.1.8: the overdue customers past a full batch of held ones are anonymised, the held ones stay" "${T7125_OUT%|*}" "0|0"
sq "DELETE FROM ka_deals WHERE title = 'T7125'; DELETE FROM ka_contacts WHERE id >= ${T7125_OUT##*|} AND last_activity_at = '2001-01-01 08:00:00'" > /dev/null
if [ -n "$T7125_MONTHS" ]; then setting contacts_months "$T7125_MONTHS"; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'contacts_months'" > /dev/null; fi
