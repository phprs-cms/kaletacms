echo "== 4.1.8: the old category and tag archives of a WordPress blog redirect to the imported ones"
t7161_post() { # <id> <slug> <category slug|name> <tag slug|name>
  echo "<item><title>$2</title><link>https://t7161.example/2020/$2/</link><dc:creator>admin</dc:creator><category domain=\"category\" nicename=\"${3%%|*}\"><![CDATA[${3#*|}]]></category><category domain=\"post_tag\" nicename=\"${4%%|*}\"><![CDATA[${4#*|}]]></category><content:encoded><![CDATA[<p>Text.</p>]]></content:encoded><wp:post_id>$1</wp:post_id><wp:post_name>$2</wp:post_name><wp:status>publish</wp:status><wp:post_type>post</wp:post_type></item>"
}
{ cat <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel><title>T7161</title><link>https://t7161.example</link><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://t7161.example</wp:base_site_url>
<wp:category><wp:term_id>1</wp:term_id><wp:category_nicename>blog-t7161</wp:category_nicename><wp:category_parent></wp:category_parent><wp:cat_name><![CDATA[Blog T7161]]></wp:cat_name></wp:category>
<wp:category><wp:term_id>2</wp:term_id><wp:category_nicename>sub-t7161</wp:category_nicename><wp:category_parent>blog-t7161</wp:category_parent><wp:cat_name><![CDATA[Sub T7161]]></wp:cat_name></wp:category>
<wp:category><wp:term_id>3</wp:term_id><wp:category_nicename>deep-t7161</wp:category_nicename><wp:category_parent>sub-t7161</wp:category_parent><wp:cat_name><![CDATA[Deep T7161]]></wp:cat_name></wp:category>
<wp:category><wp:term_id>4</wp:term_id><wp:category_nicename>loop-a-t7161</wp:category_nicename><wp:category_parent>loop-b-t7161</wp:category_parent><wp:cat_name><![CDATA[Loop A]]></wp:cat_name></wp:category>
<wp:category><wp:term_id>5</wp:term_id><wp:category_nicename>loop-b-t7161</wp:category_nicename><wp:category_parent>loop-a-t7161</wp:category_parent><wp:cat_name><![CDATA[Loop B]]></wp:cat_name></wp:category>
XML
  t7161_post 97161 one-t7161 'blog-t7161|Blog T7161' 'c-t7161|C sharp T7161'
  t7161_post 97162 two-t7161 'sub-t7161|Sub T7161' 'c-t7161|C sharp T7161'
  t7161_post 97163 three-t7161 'deep-t7161|Deep T7161' '%e4%ba%a7%e5%93%81|产品'
  t7161_post 97164 four-t7161 'loop-a-t7161|Loop A' 'c-t7161|C sharp T7161'
  echo '</channel></rss>'; } > "$WORK/t7161.xml"
t7161_run() {
  mcp import_wordpress '{"file":"t7161.xml","confirm":true,"images":false,"menus":false}' > "$WORK/response"
  for _ in 1 2 3; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress '{"import":"t7161.xml"}' > "$WORK/response"; done
}
t7161_code() { rcode "$1" | sed "s#$B##"; }
mcp upload_file "{\"filename\":\"t7161.xml\",\"data\":\"$(base64 < "$WORK/t7161.xml" | tr -d '\n')\"}" > /dev/null
t7161_run
expect "4.1.8 the old category archives redirect – a child with its parents and without them" \
  "$(t7161_code /category/blog-t7161)|$(t7161_code /category/blog-t7161/sub-t7161)|$(t7161_code /category/sub-t7161)|$(t7161_code /category/blog-t7161/sub-t7161/deep-t7161)|$(t7161_code /category/loop-a-t7161)" \
  "301 /novinky/kategorie/blog-t7161|301 /novinky/kategorie/sub-t7161|301 /novinky/kategorie/sub-t7161|301 /novinky/kategorie/deep-t7161|301 /novinky/kategorie/loop-a-t7161"
expect "4.1.8 and the old tag archives, also when the tag's address here differs or was written in percent codes" \
  "$(t7161_code /tag/c-t7161)|$(t7161_code "/tag/%E4%BA%A7%E5%93%81" | sed 's/tag-[0-9]*$/tag-ID/')|$(curl -s -o /dev/null -w '%{http_code}' "$B/novinky/stitek/c-sharp-t7161")" \
  "301 /novinky/stitek/c-sharp-t7161|301 /novinky/stitek/tag-ID|200"
# an import from before 4.1.8 run again: the posts are already here, the missing redirects are added – once
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE 'category/%t7161' OR z_adresy = 'tag/c-t7161'" > /dev/null
t7161_run; T7161_AGAIN="$(mcp_value phase)|$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy LIKE 'category/%t7161' OR z_adresy = 'tag/c-t7161'")"
t7161_run
expect "4.1.8 the same export imported again adds the missing ones, and nothing the third time" \
  "$T7161_AGAIN|$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy LIKE 'category/%t7161' OR z_adresy = 'tag/c-t7161'")|$(sq "SELECT COUNT(*) FROM ka_novinky WHERE seo_link LIKE '%-t7161'")" "done|8|8|4"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=transfer&action=delete_file" -d "_csrf=$(csrf)" -d soubor=t7161.xml
sq "DELETE FROM ka_novinky_stitky WHERE idc IN (SELECT idc FROM ka_novinky WHERE seo_link LIKE '%-t7161'); DELETE FROM ka_novinky WHERE seo_link LIKE '%-t7161'; DELETE FROM ka_kategorie WHERE seo_link LIKE '%-t7161';
  DELETE FROM ka_stitky WHERE seo_link = 'c-sharp-t7161' OR nazev = '产品'; DELETE FROM ka_import_mapa WHERE zdroj LIKE '%t7161%'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%t7161%' OR z_adresy = 'tag/产品' OR na_adresu LIKE '%t7161'" > /dev/null
rm -f "$WORK"/web/storage/cache/*.html
