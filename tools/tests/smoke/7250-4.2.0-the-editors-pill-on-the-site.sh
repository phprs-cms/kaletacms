echo "== 4.2.0: the editor's pill on the site leads to the right editor on every kind of page, and only for whoever may edit it"
s7250_users() { sq "DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7250-%')"; sq "DELETE FROM ka_uzivatele WHERE user LIKE 's7250-%'"; }
s7250_users > /dev/null
S7250_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, potvrzeno, blokovat) VALUES ('s7250-author', '$S7250_HASH', 'Author S7250', 's7250-a@example.com', 'en', 0, '$(site_time)', 0), ('s7250-writer', '$S7250_HASH', 'Writer S7250', 's7250-w@example.com', 'en', 0, '$(site_time)', 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'news' FROM ka_uzivatele WHERE user = 's7250-author';
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's7250-writer';
  INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba, zverejnit_od) VALUES ('s7250-text', 'Text S7250', '<p>Text</p>', 0, 1, NULL, NULL), ('s7250-built', 'Built S7250', '', 0, 1, '{\"v\":1,\"deti\":[]}', NULL),
    ('s7250-hidden', 'Hidden S7250', '', 0, 0, '{\"v\":1,\"deti\":[]}', NULL), ('s7250-planned', 'Planned S7250', '<p>Text</p>', 0, 0, NULL, '2099-05-06 07:08:00');
  INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('Category S7250', 's7250', ''); INSERT INTO ka_stitky (nazev, seo_link) VALUES ('Tag S7250', 's7250');
  INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, autor, datum, visible) SELECT x.a, x.a, '', '<p>Text</p>', (SELECT idt FROM ka_kategorie WHERE seo_link = 's7250' LIMIT 1), (SELECT idu FROM ka_uzivatele WHERE user = x.b), x.c, x.d
    FROM (SELECT 's7250-live' a, 'admin' b, '2026-01-02' c, 1 d UNION SELECT 's7250-own', 's7250-author', '2026-01-02', 0 UNION SELECT 's7250-later', 'admin', '2099-05-06 07:08:00', 1) x;
  INSERT INTO ka_novinky_stitky (idc, ids) SELECT idc, (SELECT ids FROM ka_stitky WHERE seo_link = 's7250') FROM ka_novinky WHERE seo_link = 's7250-live';
  INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Collection S7250', 's7250-items', '[]', 1);
  INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, jazyk, datum) SELECT idk, 'Item S7250', 'one', '{}', 1, '', '2026-01-01' FROM ka_kolekce WHERE seo_link = 's7250-items'" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
s7250_ids() { sq "SELECT ids FROM ka_stranky WHERE seo_link = 's7250-$1'"; }; s7250_idc() { sq "SELECT idc FROM ka_novinky WHERE seo_link = 's7250-$1'"; }
# the links of the pill as addresses (the part after the site's root), the class of the state before them
s7250_pill() { curl -s -b "$1" "$B$2" | php -r '$h = stream_get_contents(STDIN); if (!preg_match("#<nav class=\"ka-upravit-zde\"[^>]*>(.*?)</nav>#s", $h, $m)) { echo "-"; exit; }
  preg_match("#ka-upravit-stav\">([^<]*)<#", $m[1], $s); preg_match_all("#href=\"([^\"]*)\"#", $m[1], $l); echo ($s ? (preg_match("/2099/", $s[1]) ? "planned " : "state ") : ""), implode(" ", array_map(fn ($a) => str_replace("admin.php?module=", "", ltrim(html_entity_decode($a), "/")), $l[1]));'; }
S7250_T=$(s7250_ids text); S7250_P=$(s7250_ids built); S7250_H=$(s7250_ids hidden); S7250_L=$(s7250_ids planned)
expect "4.2.0: a text page: its text and settings; a built page: the builder, the texts (for a phone) and settings" "$(s7250_pill "$JAR" /s7250-text) | $(s7250_pill "$JAR" /s7250-built)" \
  "s7250-text?edit=text pages&action=edit&id=$S7250_T | pages&id=$S7250_P&action=builder pages&id=$S7250_P&action=texts pages&id=$S7250_P&action=edit"
expect "4.2.0: a hidden page in its preview says so, a planned one says when; the links lead to the administration, never to a page that is not found; the draft of a live page and the canvas have no pill" \
  "$(s7250_pill "$JAR" '/s7250-hidden?build=koncept') | $(s7250_pill "$JAR" '/s7250-planned?build=koncept') | $(s7250_pill "$JAR" '/s7250-built?build=koncept') | $(s7250_pill "$JAR" '/s7250-hidden?build=koncept&editor=1')" \
  "state pages&id=$S7250_H&action=builder pages&id=$S7250_H&action=texts pages&id=$S7250_H&action=edit | planned pages&action=edit&id=$S7250_L | - | -"
expect "4.2.0: a news item: its text on the site and all settings; a draft and a planned one say so and keep the preview" \
  "$(s7250_pill "$JAR" /novinky/s7250-live) | $(s7250_pill "$JAR" '/novinky/s7250-own?preview=1') | $(s7250_pill "$JAR" '/novinky/s7250-later?preview=1')" \
  "novinky/s7250-live?edit=text news&action=edit&id=$(s7250_idc live) | state novinky/s7250-own?preview=1&edit=text news&action=edit&id=$(s7250_idc own) | planned novinky/s7250-later?preview=1&edit=text news&action=edit&id=$(s7250_idc later)"
expect "4.2.0: the news list, a category and a tag offer a new news item; past the end of the list and on a page not found nothing" \
  "$(for a in /novinky /novinky/kategorie/s7250 /novinky/stitek/s7250 '/novinky?page=999' /s7250-nothing; do s7250_pill "$JAR" "$a"; echo -n ' | '; done)" "news&action=new | news&action=new | news&action=new | - | - | "
S7250_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7250-items'"); S7250_I=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $S7250_K")
expect "4.2.0: an item of a collection leads to its own form, which opens" "$(s7250_pill "$JAR" /s7250-items/one)|$(admin_page "module=collections&action=item&id=$S7250_K&item=$S7250_I")|$(response_has_text 'Item S7250')" "collections&action=item&id=$S7250_K&item=$S7250_I|200|1"
S7250_A=$(login_jar s7250-author); S7250_W=$(login_jar s7250-writer)
expect "4.2.0: an author edits only their own news item, may write a new one, and has no pill on pages and items" \
  "$(s7250_pill "$S7250_A" /novinky/s7250-live) | $(s7250_pill "$S7250_A" '/novinky/s7250-own?preview=1') | $(s7250_pill "$S7250_A" /novinky) | $(s7250_pill "$S7250_A" /s7250-text) | $(s7250_pill "$S7250_A" /s7250-items/one)" \
  "- | state novinky/s7250-own?preview=1&edit=text news&action=edit&id=$(s7250_idc own) | news&action=new | - | -"
expect "4.2.0: whoever prepares pages without publishing them is not sent to edit a published text that would not be saved" "$(s7250_pill "$S7250_W" /s7250-text) | $(s7250_pill "$S7250_W" /novinky)" "pages&action=edit&id=$S7250_T | -"
# visitors: no pill, no cookie, and the page goes to the cache
S7250_SEEN=""; for a in / /novinky /novinky/s7250-live /s7250-items/one /s7250-text; do rm -f "$WORK"/web/storage/cache/stranky/*.html
  curl -s -D "$WORK/s7250-head" -o "$WORK/response" "$B$a"; S7250_SEEN="$S7250_SEEN$(response_has 'ka-upravit')$(grep -ci '^set-cookie' "$WORK/s7250-head" || true)$(ls "$WORK/web/storage/cache/stranky" | grep -c 'html$' || true) "; done
expect "4.2.0: a visitor gets no pill and no cookie, and the page is cached" "$S7250_SEEN" "001 001 001 001 001 "
sq "DELETE FROM ka_novinky WHERE seo_link LIKE 's7250-%'; DELETE FROM ka_stitky WHERE seo_link = 's7250'; DELETE FROM ka_kategorie WHERE seo_link = 's7250'; DELETE FROM ka_stranky WHERE seo_link LIKE 's7250-%'; DELETE FROM ka_kolekce_polozky WHERE idk = $S7250_K; DELETE FROM ka_kolekce WHERE idk = $S7250_K" > /dev/null
s7250_users > /dev/null; rm -f "$WORK"/web/storage/cache/stranky/*.html
