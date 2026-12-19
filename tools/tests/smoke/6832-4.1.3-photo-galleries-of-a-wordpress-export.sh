echo "== 4.1.3: a WordPress page with photo galleries – every photo on the page, missing ones named before and after the import"
G68_UP="https://g68.example/wp-content/uploads"
cat > "$WORK/g68.xml" <<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel><title>G68</title><link>https://g68.example</link><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://g68.example</wp:base_site_url>
<item><title>Photos G68</title><link>https://g68.example/photos-g68/</link><dc:creator>admin</dc:creator><content:encoded><![CDATA[<!-- wp:gallery --><figure class="wp-block-gallery"><figure><img src="$G68_UP/a1.jpg" alt=""/><figcaption>Front gate</figcaption></figure><figure><a href="https://g68.example/shop"><img src="$G68_UP/a2.jpg" alt="Shop"/></a></figure><figure><img src="$G68_UP/a3.jpg" alt="Yard"/></figure></figure><!-- /wp:gallery -->
<p>And older ones:</p>[gallery ids="9601,9602,9603"][gallery]]]></content:encoded><wp:post_id>9600</wp:post_id><wp:post_name>photos-g68</wp:post_name><wp:status>publish</wp:status><wp:post_type>page</wp:post_type></item>
<item><title>b1</title><link>https://g68.example/b1/</link><dc:creator>admin</dc:creator><content:encoded></content:encoded><wp:post_id>9601</wp:post_id><wp:status>inherit</wp:status><wp:post_type>attachment</wp:post_type><wp:attachment_url>$G68_UP/b1.jpg</wp:attachment_url></item>
<item><title>b2</title><link>https://g68.example/b2/</link><dc:creator>admin</dc:creator><content:encoded></content:encoded><wp:post_id>9602</wp:post_id><wp:status>inherit</wp:status><wp:post_type>attachment</wp:post_type><wp:attachment_url>$G68_UP/b2.jpg</wp:attachment_url></item>
</channel></rss>
XML
mcp upload_file "{\"filename\":\"g68.xml\",\"data\":\"$(base64 < "$WORK/g68.xml" | tr -d '\n')\"}" > /dev/null
mcp import_wordpress '{"file":"g68.xml"}' > "$WORK/response"
for _ in 1 2 3; do [ "$(mcp_value phase)" = preview ] && break; mcp import_wordpress '{"import":"g68.xml"}' > "$WORK/response"; done
mcp_text; expect "4.1.3 import_wordpress names the missing photo, the gallery without numbers and the dropped link before the import" \
  "$(grep -oE '"what":"galler[a-z_]*","count":[0-9]+' "$WORK/text" | tr -d '"' | tr '\n' ' ')" "what:gallery_photos,count:1 what:galleries_without_photos,count:1 what:gallery_links,count:1 "
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer&action=preview&file=g68.xml"
expect "4.1.3 the import preview lists them too" "$(grep -c 'data-import-galerie' "$WORK/response")" "3"
mcp import_wordpress '{"import":"g68.xml","confirm":true,"images":false,"menus":false}' > "$WORK/response"
for _ in 1 2 3; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress '{"import":"g68.xml"}' > "$WORK/response"; done
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer&action=progress&file=g68.xml"
expect "4.1.3 and so does the result" "$(grep -c 'data-import-galerie' "$WORK/response")" "3"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link = 'photos-g68'" > /dev/null; rm -f "$WORK"/web/storage/cache/*.html
check "4.1.3 the imported page shows the photos" 200 "/photos-g68" 'alt="Front gate"'
expect "4.1.3 every photo of both galleries is on the page (one used to be left of each)" \
  "$(grep -oE "<img[^>]*src=\"$G68_UP/[ab][0-9]\.jpg\"" "$WORK/response" | grep -oE '[ab][0-9]\.jpg' | tr '\n' ' ')" "a1.jpg a2.jpg a3.jpg b1.jpg b2.jpg "
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=transfer&action=delete_file" -d "_csrf=$(csrf)" -d soubor=g68.xml
sq "DELETE FROM ka_import_mapa WHERE typ = 'stranka' AND nase_id IN (SELECT ids FROM ka_stranky WHERE seo_link = 'photos-g68'); DELETE FROM ka_presmerovani WHERE na_adresu = 'photos-g68'; DELETE FROM ka_stranky WHERE seo_link = 'photos-g68'" > /dev/null
rm -f "$WORK"/web/storage/cache/*.html
