echo "== 4.0.1: the record lists, Recently edited with collection items, browser tab titles, file names in Media"
u5861_get() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php${1:+?$1}"; }
u5861_title() { grep -o -m1 '<title>[^<]*</title>' "$WORK/response" | sed 's/<[^>]*>//g'; }
u5861_row() { grep -F "$1" "$WORK/response" | head -1; }
# the row may be missing (an earlier section left the default name), so it is kept aside and written whole
sq "DROP TABLE IF EXISTS ka_u5861_name; CREATE TABLE ka_u5861_name AS SELECT * FROM ka_nastaveni WHERE promenna = 'site_name'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('site_name', 'Acme & Sons 5861')" > /dev/null
echo "  (site_name rows before: $(sq "SELECT COUNT(*) FROM ka_u5861_name"))"

# a text page, a page with a published build, a page with a draft only, a collection with a live, a hidden and a trashed item
U5861_AT=$(site_time '+2 hours')
sq "INSERT INTO ka_stranky (seo_link, titulek, text, zmeneno) VALUES ('text-5861', 'Text & <b>5861</b>', 'x', '$U5861_AT'), ('build-5861', 'Build 5861', 'x', '$U5861_AT'), ('draft-5861', 'Draft 5861', 'x', '$U5861_AT');
  UPDATE ka_stranky SET stavba = '{\"v\":1,\"deti\":[]}' WHERE seo_link = 'build-5861'; UPDATE ka_stranky SET stavba_koncept = '{\"v\":1,\"deti\":[]}' WHERE seo_link = 'draft-5861';
  INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('Houses 5861', 'houses-5861', '[]');
  INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zmeneno, zobrazit, smazano) SELECT idk, 'Item 5861', 'item-5861', '{}', '2001-01-01', '$(site_time '+3 hours')', 1, NULL FROM ka_kolekce WHERE seo_link = 'houses-5861';
  INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zmeneno, zobrazit, smazano) SELECT idk, 'Hidden item 5861', 'hidden-item-5861', '{}', '$(site_time '+3 hours')', NULL, 0, NULL FROM ka_kolekce WHERE seo_link = 'houses-5861';
  INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zmeneno, zobrazit, smazano) SELECT idk, 'Trashed item 5861', 'trashed-item-5861', '{}', '$(site_time '+4 hours')', NULL, 0, '$U5861_AT' FROM ka_kolekce WHERE seo_link = 'houses-5861'" > /dev/null
u5861_id() { sq "SELECT ids FROM ka_stranky WHERE seo_link = '$1'"; }
U5861_TEXT=$(u5861_id text-5861); U5861_BUILD=$(u5861_id build-5861); U5861_DRAFT=$(u5861_id draft-5861)
U5861_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'houses-5861'"); U5861_IDP=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE seo_link = 'item-5861'")

# 4.5.0: the last three – first the items, then (the items left aside) the pages
u5861_get ''
expect "4.0.1 dashboard: Recently edited lists a live and a hidden collection item with the collection as its type, never one in the trash" \
  "$(grep -c "module=collections&amp;action=item&amp;id=$U5861_IDK&amp;item=$U5861_IDP\"><bdi>Item 5861</bdi></a>" "$WORK/response")|$(grep -A1 '<bdi>Hidden item 5861</bdi></a>' "$WORK/response" | grep -c 'Houses 5861 · skrytá')|$(grep -c '<span class="smltxt">Houses 5861 · ' "$WORK/response")|$(grep -c 'Trashed item 5861' "$WORK/response")" "1|1|2|0"
sq "UPDATE ka_kolekce_polozky SET smazano = '$U5861_AT' WHERE seo_link IN ('item-5861', 'hidden-item-5861')" > /dev/null; u5861_get ''; sq "UPDATE ka_kolekce_polozky SET smazano = NULL WHERE seo_link IN ('item-5861', 'hidden-item-5861')" > /dev/null
expect "4.0.1 dashboard: a page with a build or a draft build opens in the builder, a text page in its form" \
  "$(grep -c "module=pages&amp;action=builder&amp;id=$U5861_BUILD\">" "$WORK/response")|$(grep -c "module=pages&amp;action=builder&amp;id=$U5861_DRAFT\">" "$WORK/response")|$(grep -c "module=pages&amp;action=edit&amp;id=$U5861_TEXT\">" "$WORK/response")" "1|1|1"

u5861_get 'module=pages&search=5861'
U5861_LABELS=""; for id in "$U5861_TEXT" "$U5861_BUILD" "$U5861_DRAFT"; do
  row=$(u5861_row "class=\"vypis-nazev\"><a href=\"$(sed -n 's/.*href="\([^"]*admin\.php\)?module=pages.*/\1/p' "$WORK/response" | head -1)?module=pages&amp;action=edit&amp;id=$id\"")
  U5861_LABELS="$U5861_LABELS$(printf '%s' "$row" | grep -c 'stitek-vydano' || true)$(printf '%s' "$row" | grep -c 'stitek-koncept' || true) "; done
expect "4.0.1 Pages: without reading the builds the list still labels them – none, the builder, unpublished changes alone (4.6.1: one label)" "$U5861_LABELS" "00 10 01 "

u5861_get "module=pages&action=edit&id=$U5861_TEXT"; U5861_T1=$(u5861_title); U5861_H1=$(grep -c '<h1>[^<]*5861' "$WORK/response" || true)
u5861_get "module=pages&action=new"; U5861_T2=$(u5861_title)
u5861_get "module=pages&action=builder&id=$U5861_BUILD"; U5861_T3=$(u5861_title)
u5861_phone() { sed -n '/<div class="st-uzky"/,/<\/div>/p' "$WORK/response"; }
U5861_PHONE=$(u5861_phone); u5861_get 'module=parts&action=builder&type=hlavicka'
expect "4.0.1 tab titles: the open page (escaped) and the site's name, the heading of the form unchanged; a new page has no record; the builder names its page first" \
  "$(printf '%s' "$U5861_T1" | grep -c '^Text &amp; &lt;b&gt;5861&lt;/b&gt; · .* – Acme &amp; Sons 5861$')|$U5861_H1|$(printf '%s' "$U5861_T2" | grep -c ' · ')|$(printf '%s' "$U5861_T2" | grep -c ' – Acme &amp; Sons 5861$')|$(printf '%s' "$U5861_T3" | grep -c '^Build 5861 · .* – Acme &amp; Sons 5861$')" "1|0|0|1|1"
expect "4.0.1 builder on a phone: the notice links to the page's texts (4.0.7), settings, the page and the way back; a site part, which has no settings, to the site and back" \
  "$(printf '%s' "$U5861_PHONE" | grep -c "admin\.php?module=pages&amp;action=edit&amp;id=$U5861_BUILD\">")|$(printf '%s' "$U5861_PHONE" | grep -o '<a ' | grep -c .)|$(u5861_phone | grep -o '<a ' | grep -c .)" "1|4|2"
u5861_get 'module=settings&tab=general'; U5861_T1=$(u5861_title); u5861_get 'module=settings&tab=mail'; U5861_T2=$(u5861_title)
U5861_NEWS=$(sq "SELECT idc FROM ka_novinky WHERE smazano IS NULL ORDER BY idc LIMIT 1"); u5861_get "module=news&action=edit&id=$U5861_NEWS"; U5861_T3=$(u5861_title)
curl -s -o "$WORK/response" "$B/admin.php"; U5861_T4=$(u5861_title)
expect "4.0.1 tab titles: each tab of Settings has its own, a news item its headline, the sign-in page the site" \
  "$([ "$U5861_T1" != "$U5861_T2" ] && echo differ)|$(printf '%s' "$U5861_T1$U5861_T2$U5861_T3" | grep -o ' · ' | grep -c .)|$(printf '%s' "$U5861_T4" | grep -c ' – Acme &amp; Sons 5861$')" "differ|3|1"

mcp upload_file "{\"filename\":\"img-5861.png\",\"data\":\"$PNG\"}" > /dev/null
sq "UPDATE ka_media SET nazev = '' WHERE obr_poloha LIKE '%img-5861%'" > /dev/null
U5861_FILE=$(basename "$(sq "SELECT obr_poloha FROM ka_media WHERE obr_poloha LIKE '%img-5861%' LIMIT 1")")
u5861_get 'module=media&search=img-5861'
expect "4.0.1 Media: an upload without a name shows its file name (the searched words marked), its link says which file it opens, the alt text stays empty" \
  "$(grep -c "class=\"galerie-nazev-souboru\" title=\"$U5861_FILE\"" "$WORK/response")|$(grep -c "aria-label=\"[^\"]* $U5861_FILE[^\"]*\"><img src=\"[^\"]*\" alt=\"\"" "$WORK/response")" "1|1"

sq "DELETE FROM ka_nastaveni WHERE promenna = 'site_name'; INSERT INTO ka_nastaveni SELECT * FROM ka_u5861_name; DROP TABLE ka_u5861_name; DELETE FROM ka_stranky WHERE seo_link IN ('text-5861', 'build-5861', 'draft-5861'); DELETE FROM ka_kolekce WHERE seo_link = 'houses-5861'" > /dev/null
mcp delete_media "{\"id\":$(sq "SELECT ido FROM ka_media WHERE obr_poloha LIKE '%img-5861%' LIMIT 1")}" > /dev/null
