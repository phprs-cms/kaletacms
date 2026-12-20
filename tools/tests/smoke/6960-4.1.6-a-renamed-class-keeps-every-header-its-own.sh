echo "== 4.1.6: renaming a shared class renames it in every language and variant of a header, in pop-ups and in all templates – and mixes none of them up"
s6960_build() { printf '{"v":1,"deti":[{"id":"n1","typ":"nadpis","znacka":"h2","obsah":{"text":"%s"},"tridy":["s6960"]}]}' "$1"; }
s6960_read() { sq "SELECT GROUP_CONCAT(CONCAT(JSON_UNQUOTE(JSON_EXTRACT($2, '\$.deti[0].obsah.text')), ':', JSON_UNQUOTE(JSON_EXTRACT($2, '\$.deti[0].tridy[0]'))) ORDER BY JSON_UNQUOTE(JSON_EXTRACT($2, '\$.deti[0].obsah.text')) SEPARATOR ' ') FROM $1 WHERE $2 LIKE '%s6960%'"; }
sq "INSERT INTO ka_tridy (nazev, styl, css) VALUES ('s6960', '{}', 'letter-spacing: 0.01em');
  INSERT INTO ka_casti (typ, jazyk, varianta, nazev, stavba, stavba_koncept) VALUES ('s6960', '', '', '', '$(s6960_build CS)', NULL),
    ('s6960', '', 'kampan', 'Kampan S6960', '$(s6960_build KAMPAN)', '$(s6960_build KAMPAN-DRAFT)'), ('s6960', 'en', '', '', '$(s6960_build EN)', NULL);
  INSERT INTO ka_popupy (nazev, adresa, pravidla, stavba) VALUES ('Okno S6960', 'okno-s6960', '{}', '$(s6960_build OKNO)')" > /dev/null
mcp create_collection '{"name":"Kolekce S6960","slug":"kolekce-s6960","item_pages":true,"fields":[{"label":"Text","type":"text"}]}' > /dev/null
S6960_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'kolekce-s6960'")
sq "INSERT INTO ka_kolekce_sablony (idk, jazyk, stavba) VALUES (${S6960_IDK:-0}, 'en', '$(s6960_build ITEM-EN)'), (${S6960_IDK:-0}, 'de', '$(s6960_build ITEM-DE)');
  INSERT INTO ka_collection_category_templates (idk, jazyk, stavba) VALUES (${S6960_IDK:-0}, '', '$(s6960_build CAT)')" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; S6960_CSRF=$(csrf)
s6960_class() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=pages&action=build_class&id=1" -d "_csrf=$S6960_CSRF" "$@"; }
s6960_class -d name=s6960 -d pouziti=1
expect "4.1.6: 'Where it is used' lists each language and variant, the pop-up and the templates" \
  "$(php -r '$u = json_decode(file_get_contents($argv[1]), true)["pouziti"] ?? []; echo count($u), "|", count(preg_grep("/S6960( \((en|de)\))?$/", $u)), "|", count(preg_grep("/s6960( \(en\))?$/", $u));' -- "$WORK/response")" "7|5|2"
s6960_class -d name=s6960 -d novy_nazev=s6960-nova
expect "4.1.6: every header keeps its own build under the new class name, drafts too" "$(s6960_read ka_casti stavba)|$(s6960_read ka_casti stavba_koncept)" \
  "CS:s6960-nova EN:s6960-nova KAMPAN:s6960-nova|KAMPAN-DRAFT:s6960-nova"
expect "4.1.6: so do pop-ups and the templates of items and categories" "$(s6960_read ka_popupy stavba)|$(s6960_read ka_kolekce_sablony stavba)|$(s6960_read ka_collection_category_templates stavba)" \
  "OKNO:s6960-nova|ITEM-DE:s6960-nova ITEM-EN:s6960-nova|CAT:s6960-nova"
sq "DELETE FROM ka_casti WHERE typ = 's6960'; DELETE FROM ka_popupy WHERE adresa = 'okno-s6960'; DELETE FROM ka_kolekce WHERE seo_link = 'kolekce-s6960'; DELETE FROM ka_tridy WHERE nazev LIKE 's6960%'" > /dev/null
