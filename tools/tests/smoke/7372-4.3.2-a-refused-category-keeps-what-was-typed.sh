echo "== 4.3.2: a refused save of a category of a collection brings the form back with everything that was typed; nothing is stored"
S7372_K=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7372', 's7372', '[]', 1); SELECT LAST_INSERT_ID()"); S7372_K2=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7372b', 's7372b', '[]', 1); SELECT LAST_INSERT_ID()")
s7372_category() { local id; id=$(sq "INSERT INTO ka_collection_categories (idk, visible, updated_at) VALUES ($1, 1, NOW()); SELECT LAST_INSERT_ID()"); sq "INSERT INTO ka_collection_category_texts (category_id, language, idk, name, slug, description) VALUES ($id, '', $1, '$2', '$3', '')" > /dev/null; echo "$id"; }
S7372_A=$(s7372_category "$S7372_K" 'Stored category' stored-cat); S7372_B=$(s7372_category "$S7372_K" 'Parent category' parent-cat); S7372_F=$(s7372_category "$S7372_K2" 'Secret foreign category' foreign-cat)
s7372_state() { sq "SELECT SHA2(CONCAT((SELECT GROUP_CONCAT(CONCAT_WS('|', id, COALESCE(parent_id, ''), sort_order, visible, image) ORDER BY id) FROM ka_collection_categories), (SELECT GROUP_CONCAT(CONCAT_WS('|', category_id, language, name, slug) ORDER BY category_id, language) FROM ka_collection_category_texts), (SELECT COUNT(*) FROM ka_protokol)), 256)"; }
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=category&id=$S7372_K"; S7372_CSRF=$(csrf); S7372_BEFORE=$(s7372_state)
# s7372_save <id> <name> <slug>
s7372_save() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}|%{redirect_url}' -X POST "$B/admin.php?module=collections&action=save_category&id=$S7372_K" -d "_csrf=$S7372_CSRF" -d "idk=$S7372_K" -d "id=$1" --data-urlencode "name=$2" -d "slug=$3" \
  --data-urlencode 'description=<p>Typed <strong>text</strong></p><script>alert(7372)</script>' --data-urlencode 'seo_title=Typed "SEO"' -d 'seo_description=Typed description' -d "parent_id=$S7372_B" -d image=media/typed.jpg -d sort_order=55; }
s7372_seen() { local n; for n in 'value="Typed &quot;SEO&quot;"' 'value="Typed description"' "<option value=\"$S7372_B\" selected" 'value="media/typed.jpg"' 'name="sort_order" value="55"' '&lt;strong&gt;text' 'name="visible" value="1">' 'data-unsaved-changed' 'class="hlaska hlaska-chyba"' "name=\"id\" value=\"$1\""; do grep -qF -- "$n" "$WORK/response" && printf 1 || printf 0; done; }
S7372_OUT=$(s7372_save "$S7372_A" 'Typed name' parent-cat)
expect "4.3.2: a taken address – the form itself with the typed values and the message, no script" "$S7372_OUT|$(s7372_seen "$S7372_A")|$(grep -c 'name="name" value="Typed name"' "$WORK/response")|$(grep -c 'name="slug" value="parent-cat"' "$WORK/response")|$(grep -c 'alert(7372)' "$WORK/response" || true)" "200||1111111111|1|1|0"
S7372_OUT=$(s7372_save 0 ' ' '')
expect "4.3.2: a new category without a name" "$S7372_OUT|$(s7372_seen 0)" "200||1111111111"
s7372_save "$S7372_F" 'Typed name' new-one > /dev/null
expect "4.3.2: the number of a category of another collection opens nothing of it" "$(s7372_seen 0)|$(grep -c 'Secret foreign' "$WORK/response" || true)" "1111111111|0"
expect "4.3.2: nothing was stored or logged" "$(s7372_state)" "$S7372_BEFORE"
S7372_OUT=$(s7372_save "$S7372_A" 'Typed name' typed-cat)
expect "4.3.2: the corrected form is saved as before" "${S7372_OUT%%|*}|$(sq "SELECT CONCAT_WS(',', name, slug) FROM ka_collection_category_texts WHERE category_id = $S7372_A")" "302|Typed name,typed-cat"
sq "DELETE FROM ka_collection_category_texts WHERE idk IN ($S7372_K, $S7372_K2); DELETE FROM ka_collection_categories WHERE idk IN ($S7372_K, $S7372_K2); DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7372%'; DELETE FROM ka_kolekce WHERE idk IN ($S7372_K, $S7372_K2)" > /dev/null
