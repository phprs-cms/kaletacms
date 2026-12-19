echo "== 4.1.4: icon links of a WordPress page – a named one keeps its name, one without a name is said before the import"
cat > "$WORK/i6872.xml" <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel><title>I6872</title><link>https://i6872.example</link><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://i6872.example</wp:base_site_url>
<item><title>Follow I6872</title><link>https://i6872.example/follow-i6872/</link><dc:creator>admin</dc:creator><content:encoded><![CDATA[<!-- wp:html --><ul><li><a href="https://f.example/x" aria-label="Facebook"><svg viewBox="0 0 1 1"><path d="M0 0"/></svg></a></li><li><a href="https://n.example/x"><i class="fab"></i></a></li></ul><!-- /wp:html -->]]></content:encoded><wp:post_id>9700</wp:post_id><wp:post_name>follow-i6872</wp:post_name><wp:status>publish</wp:status><wp:post_type>page</wp:post_type></item>
</channel></rss>
XML
mcp upload_file "{\"filename\":\"i6872.xml\",\"data\":\"$(base64 < "$WORK/i6872.xml" | tr -d '\n')\"}" > /dev/null
mcp import_wordpress '{"file":"i6872.xml"}' > "$WORK/response"
for _ in 1 2 3; do [ "$(mcp_value phase)" = preview ] && break; mcp import_wordpress '{"import":"i6872.xml"}' > "$WORK/response"; done
mcp_text; expect "4.1.4 import_wordpress counts the link without a name" "$(grep -oE '"what":"icon_links[a-z_]*","count":[0-9]+' "$WORK/text" | tr -d '"')" "what:icon_links_without_name,count:1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer&action=preview&file=i6872.xml"
expect "4.1.4 and so does the import preview" "$(grep -c 'data-import-galerie' "$WORK/response")" "1"
mcp import_wordpress '{"import":"i6872.xml","confirm":true,"images":false,"menus":false}' > "$WORK/response"
for _ in 1 2 3; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress '{"import":"i6872.xml"}' > "$WORK/response"; done
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link = 'follow-i6872'" > /dev/null; rm -f "$WORK"/web/storage/cache/*.html
check "4.1.4 the imported page has the link with its name" 200 "/follow-i6872" '<a href="https://f.example/x"[^>]*>Facebook</a>'
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=transfer&action=delete_file" -d "_csrf=$(csrf)" -d soubor=i6872.xml
sq "DELETE FROM ka_import_mapa WHERE typ = 'stranka' AND nase_id IN (SELECT ids FROM ka_stranky WHERE seo_link = 'follow-i6872'); DELETE FROM ka_presmerovani WHERE na_adresu = 'follow-i6872'; DELETE FROM ka_stranky WHERE seo_link = 'follow-i6872'" > /dev/null
rm -f "$WORK"/web/storage/cache/*.html
