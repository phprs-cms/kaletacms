echo "== 4.1.6: a menu icon, an earlier file of a document, a category image and text, language templates and facts keep their files"
S6952_D="$WORK/s6952"; mkdir -p "$S6952_D"
php -r '$i = imagecreatetruecolor(60, 40); foreach (explode(" ", $argv[2]) as $n => $name) { imagefill($i, 0, 0, imagecolorallocate($i, 5 + 20 * $n, 30, 120)); imagejpeg($i, "$argv[1]/s6952-$name.jpg"); }' "$S6952_D" "menu version catimg catdesc tpl cattpl fact service free"
for n in menu version catimg catdesc tpl cattpl fact service free; do
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$S6952_D/s6952-$n.jpg"
done
s6952_path() { sq "SELECT obr_poloha FROM ka_media WHERE obr_poloha LIKE 'media/%/s6952-$1-%' ORDER BY ido DESC LIMIT 1"; }
mcp create_collection '{"name":"Sbirka S6952","slug":"s6952","item_pages":true,"fields":[{"label":"File","type":"file"}]}' > /dev/null
mcp save_collection_item '{"collection":"s6952","name":"Cenik S6952","slug":"cenik"}' > /dev/null
S6952_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's6952'"); S6952_P=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = 'Cenik S6952'")
sq "INSERT INTO ka_menu (umisteni, jazyk, polozky) VALUES ('s6952', '', '[{\"ikona\":\"$(s6952_path menu)\"}]');
  INSERT INTO ka_document_versions (idp, file, replaced_at) VALUES ($S6952_P, '$(s6952_path version)', '$(site_time)');
  INSERT INTO ka_collection_categories (idk, image) VALUES ($S6952_K, '$(s6952_path catimg)');
  INSERT INTO ka_collection_category_texts (category_id, idk, name, slug, description) SELECT id, idk, 'Kategorie S6952', 'kat', '<img src=\"/$(s6952_path catdesc)\">' FROM ka_collection_categories WHERE idk = $S6952_K;
  INSERT INTO ka_kolekce_sablony (idk, jazyk, stavba_koncept) VALUES ($S6952_K, 'de', '{\"src\":\"$(s6952_path tpl)\"}');
  INSERT INTO ka_collection_category_templates (idk, jazyk, stavba) VALUES ($S6952_K, '', '{\"src\":\"$(s6952_path cattpl)\"}');
  INSERT INTO ka_facts (fact_key, value, updated_at) VALUES ('s6952', '/$(s6952_path fact)', '$(site_time)');
  INSERT INTO ka_booking_services (name, description, active) VALUES ('Sluzba S6952', '/$(s6952_path service)', 0)" > /dev/null
S6952_ARGS=(); for i in $(sq "SELECT ido FROM ka_media WHERE obr_poloha LIKE 'media/%/s6952-%'"); do S6952_ARGS+=(-d "oznacene[]=$i"); done
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=bulk" -d "_csrf=$TOKEN" -d provest=smazat -d zpet=cleanup "${S6952_ARGS[@]}"
expect "4.1.6: the bulk delete removes only the file nothing uses" "$(sq "SELECT GROUP_CONCAT(SUBSTRING_INDEX(SUBSTRING_INDEX(obr_poloha, '/s6952-', -1), '-', 1) ORDER BY ido) FROM ka_media WHERE obr_poloha LIKE 'media/%/s6952-%'")" "menu,version,catimg,catdesc,tpl,cattpl,fact,service"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=media&search=s6952-catdesc"
expect "4.1.6: Media names the category" "$(response_has_text 'Kategorie S6952')" "1"
sq "DELETE FROM ka_menu WHERE umisteni = 's6952'; DELETE FROM ka_facts WHERE fact_key = 's6952'; DELETE FROM ka_booking_services WHERE name = 'Sluzba S6952'" > /dev/null
