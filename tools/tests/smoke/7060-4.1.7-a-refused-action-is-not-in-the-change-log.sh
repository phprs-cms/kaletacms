echo "== 4.1.7: an action that silently refused a record writes nothing to the change log"
S7060_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol"); S7060_NEWS=$(sq "SELECT COUNT(*) FROM ka_novinky")
s7060_rows() { sq "SELECT GROUP_CONCAT(CONCAT(modul, '/', akce) ORDER BY idp) FROM ka_protokol WHERE idp > $S7060_LOG"; }
sq "INSERT INTO ka_novinky (titulek, seo_link, uvod, text, datum, autor, tema, visible) SELECT 'Cizí S7060', 'cizi-s7060', '', '', NOW(), (SELECT idu FROM ka_uzivatele WHERE user = 'admin'), MIN(idt), 0 FROM ka_kategorie WHERE jazyk = ''" > /dev/null
S7060_ID=$(sq "SELECT idc FROM ka_novinky WHERE seo_link = 'cizi-s7060'")
curl -s -b "$JAR2" -c "$JAR2" -o "$WORK/response" "$B/admin.php?module=news"; S7060_TOKEN2=$(csrf)
for action in duplicate social_suggest; do
  curl -s -b "$JAR2" -c "$JAR2" -o /dev/null -X POST "$B/admin.php?module=news&action=$action" -d "_csrf=$S7060_TOKEN2" -d "idc=$S7060_ID" -d "id=$S7060_ID" --data-urlencode 'titulek=Published on request of the director'
done
expect "4.1.7: the author's duplicate of somebody else's news item copies nothing and leaves no row" "$(sq "SELECT COUNT(*) - 1 - $S7060_NEWS FROM ka_novinky")|$(s7060_rows)" "0|NULL"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news"; S7060_TOKEN=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=news&action=duplicate" -d "_csrf=$S7060_TOKEN" -d "idc=$S7060_ID"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=transfer&action=web_start" -d "_csrf=$S7060_TOKEN" -d adresa=https://s7060.example.test
expect "4.1.7: … the administrator's leaves one, and so does a started import (an answer without a message)" "$(s7060_rows)" "news/duplicate,transfer/web_start"
sq "DELETE FROM ka_novinky WHERE seo_link LIKE 'cizi-s7060%'" > /dev/null
rm -f "$WORK"/web/storage/import/web-*.json
