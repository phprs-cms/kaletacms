echo "== 4.1.5: undoing a Claude session keeps a collection or category it created when a person has put something in it"
t6940_collection() { claude_session_new; mcp create_collection "{\"name\":\"$1\",\"slug\":\"$1\",\"item_pages\":true,\"fields\":[{\"label\":\"Place\",\"type\":\"text\"}]}" > /dev/null; T6940=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = '$1'"); }
t6940_person() { sq "SET sql_mode = ''; INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit) VALUES ($T6940, '$1', '$1', '{}', 1); SELECT LAST_INSERT_ID();"; }
t6940_names() { sq "SELECT GROUP_CONCAT(nazev ORDER BY nazev) FROM ka_kolekce_polozky WHERE idk = $T6940"; }
t6940_conflicts() { php -r '$o = []; foreach (json_decode(file_get_contents($argv[1]), true)["conflicts"] ?? [] as $c) { $o[] = $c["table"] . (str_contains($c["reason"], "other content") ? "+" : "-"); } sort($o); echo implode(" ", $o);' "$WORK/text"; }
t6940_drop() { sq "DELETE FROM ka_kolekce WHERE idk = $T6940"; }

for T6940_FORCE in '' ',"force":true'; do
  t6940_collection t6940-a
  mcp save_collection_item '{"collection":"t6940-a","name":"claude","slug":"claude","visible":true}' > /dev/null
  t6940_person person > /dev/null
  claude_undo "$T6940_FORCE"
  expect "4.1.5: undo${T6940_FORCE:+ with force} – the collection stays with the item a person added, the item of Claude goes" "$(t6940_names)|$(t6940_conflicts)" "person|kolekce+"
  t6940_drop
done

t6940_collection t6940-b
mcp save_collection_items '{"collection":"t6940-b","items":[{"name":"one","slug":"one","visible":true},{"name":"two","slug":"two","visible":true}]}' > /dev/null
sq "UPDATE ka_kolekce_polozky SET data = '{\"place\":\"Brno\"}' WHERE idk = $T6940 AND nazev = 'one'"
claude_undo
expect "4.1.5: an item of the session that a person edited stays, and so does its collection" "$(t6940_names)|$(t6940_conflicts)" "one|kolekce+ kolekce_polozky-"
t6940_drop

# a page a person designed for the collection: the category page, the item page of another language
for T6940_TABLE in collection_category_templates kolekce_sablony; do
  t6940_collection t6940-e
  sq "INSERT INTO ka_$T6940_TABLE (idk, jazyk, stavba_koncept) VALUES ($T6940, 'en', '{\"v\":1,\"deti\":[]}')"
  claude_undo
  expect "4.1.5: a collection with a template of a person stays ($T6940_TABLE)" "$(sq "SELECT COUNT(*) FROM ka_$T6940_TABLE WHERE idk = $T6940")|$(t6940_conflicts)" "1|kolekce+"
  t6940_drop
done

# categories: the collection is older, the category is of the session
t6940_collection t6940-c; T6940_ITEM=$(t6940_person person)
t6940_category() { claude_session_new; mcp save_collection_category '{"collection":"t6940-c","name":"T6940","slug":"t6940","visible":true}' > /dev/null
  T6940_CAT=$(sq "SELECT category_id FROM ka_collection_category_texts WHERE idk = $T6940 AND slug = 't6940'"); }
t6940_left() { sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_collection_categories WHERE idk = $T6940), '/', (SELECT COUNT(*) FROM ka_collection_category_texts WHERE idk = $T6940 AND name = 'T6940'))"; }
t6940_category
sq "INSERT INTO ka_collection_categories (idk, parent_id) VALUES ($T6940, $T6940_CAT)"
claude_undo
expect "4.1.5: a category with a subcategory of a person stays, with its name" "$(t6940_left)|$(t6940_conflicts)" "2/1|collection_categories+ collection_category_texts+"
sq "DELETE FROM ka_collection_categories WHERE idk = $T6940"; t6940_category
sq "INSERT INTO ka_collection_item_categories (idp, category_id) VALUES ($T6940_ITEM, $T6940_CAT)"
claude_undo
expect "4.1.5: … and so does one a person has put an item in" "$(t6940_left)|$(t6940_conflicts)" "1/1|collection_categories+ collection_category_texts+"
# a text Claude added to a category that was there before is taken back, whatever the category holds
claude_session_new
(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $db = Kaleta\Core\App::boot()->db(); $db->journal = Kaleta\Core\AgentJournal::start($db, "t6940", "ext_test_write");
  $db->insert("collection_category_texts", ["category_id" => (int) $argv[1], "language" => "en", "idk" => (int) $argv[2], "name" => "T6940", "slug" => "t6940", "description" => ""]);' -- "$T6940_CAT" "$T6940")
claude_undo
expect "4.1.5: a translation of an older category is undone" "$(t6940_left)|$(t6940_conflicts)" "1/1|"
t6940_drop

# nothing of a person: the whole session goes
t6940_collection t6940-d
mcp save_collection_category '{"collection":"t6940-d","name":"T6940","slug":"cat","visible":true}' > /dev/null
T6940_CAT=$(sq "SELECT category_id FROM ka_collection_category_texts WHERE idk = $T6940 AND slug = 'cat'")
mcp save_collection_category "{\"collection\":\"t6940-d\",\"name\":\"T6940 sub\",\"slug\":\"sub\",\"parent_id\":${T6940_CAT:-0},\"parent\":\"cat\",\"visible\":true}" > /dev/null
mcp save_collection_item '{"collection":"t6940-d","name":"claude","slug":"claude","visible":true,"categories":["cat"]}' > /dev/null
T6940_BEFORE="$(t6940_names)$(sq "SELECT COUNT(*) FROM ka_collection_categories WHERE idk = $T6940")"
claude_undo
expect "4.1.5: a collection with only the session's own items and categories is removed whole" \
  "$T6940_BEFORE|$(sq "SELECT COUNT(*) FROM ka_kolekce WHERE idk = $T6940")$(sq "SELECT COUNT(*) FROM ka_collection_categories WHERE idk = $T6940")|$(t6940_conflicts)" "claude2|00|"
claude_session_new
