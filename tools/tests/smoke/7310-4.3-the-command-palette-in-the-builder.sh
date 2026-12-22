echo "== 4.3: the command palette (Ctrl+K) in the builder – for whoever may open Pages, with only their own sections"
S7310_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
s7310_clean() { sq "DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7310-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7310-%'; DELETE FROM ka_stranky WHERE seo_link LIKE 's7310-%'; DELETE FROM ka_komponenty WHERE nazev = 'S7310'"; }
s7310_clean > /dev/null
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, potvrzeno, blokovat) VALUES ('s7310-pages', '$S7310_HASH', 'Pages S7310', 's7310-p@example.com', 'en', 1, '$(site_time)', 0), ('s7310-parts', '$S7310_HASH', 'No pages S7310', 's7310-n@example.com', 'en', 1, '$(site_time)', 0);
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's7310-pages';
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'appearance_area' FROM ka_uzivatele WHERE user = 's7310-parts';
  INSERT INTO ka_komponenty (nazev, vlastnosti, stavba) VALUES ('S7310', '[]', '{\"v\":1,\"deti\":[]}');
  INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba, stavba_koncept) VALUES ('s7310-built', 'Built S7310', '', 0, 1, '{\"v\":1,\"deti\":[]}', NULL), ('s7310-draft', 'Draft S7310', '', 0, 0, NULL, '{\"v\":1,\"deti\":[]}'), ('s7310-text', 'Text S7310', '<p>Text</p>', 0, 1, NULL, NULL)" > /dev/null
S7310_ID=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 's7310-built'"); S7310_IDM=$(sq "SELECT idm FROM ka_komponenty WHERE nazev = 'S7310'")
S7310_PJ=$(login_jar s7310-pages); S7310_NJ=$(login_jar s7310-parts)
# what the palette of a builder says: whose it is (the sign-in mark), the open page, whether it names Settings, Site parts and the header
s7310_palette() { curl -s -b "$1" "$B/admin.php?module=$2" | php -r '$h = stream_get_contents(STDIN); if (!str_contains($h, "id=\"stavitel\"")) { echo "no builder"; exit; }
  if (!preg_match("#<dialog class=\"paleta\"([^>]*)>.*?id=\"paleta-data\">(.*?)</script>#s", $h, $m)) { echo "builder without a palette"; exit; }
  preg_match("#data-paleta-prihlaseni=\"(\d+):[1-9]\d*\"#", $m[1], $who); preg_match("#data-paleta-builder=\"([^\"]*)\"#", $m[1], $b); $page = json_decode(html_entity_decode($b[1] ?? ""), true);
  $u = array_column(json_decode($m[2], true) ?: [], "u"); $has = fn (string $q): int => (int) (array_filter($u, fn ($a) => str_contains($a, $q)) !== []);
  echo $who[1] ?? "?", "|", $page["n"] ?? "-", "|", (int) str_contains($page["b"] ?? "", "action=builder"), "|", $has("module=settings"), $has("module=parts&action=builder&type=hlavicka"), $has("module=news"), $has("module=pages");'; }
S7310_PART=$(sq "SELECT COUNT(*) FROM ka_casti WHERE typ = 'hlavicka' AND jazyk = '' AND varianta = ''") # a header made only for this section goes with it
sq "INSERT INTO ka_casti (typ, jazyk, varianta, stavba) SELECT 'hlavicka', '', '', '{\"v\":1,\"deti\":[]}' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ka_casti WHERE typ = 'hlavicka' AND jazyk = '' AND varianta = '')" > /dev/null
expect "4.3: the administrator's palette in the builder carries the sign-in mark and the page, and offers Settings and the header; an editor with Pages only gets Pages only" \
  "$(s7310_palette "$JAR" "pages&action=builder&id=$S7310_ID") $(s7310_palette "$S7310_PJ" "pages&action=builder&id=$S7310_ID")" \
  "$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")|Built S7310|1|1111 $(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7310-pages'")|Built S7310|1|0001"
expect "4.3: a role without Pages sees nothing new – the builder of a component has no palette; the administrator's has one that names no page" \
  "$(s7310_palette "$S7310_NJ" "components&action=builder&id=$S7310_IDM") / $(s7310_palette "$JAR" "components&action=builder&id=$S7310_IDM" | cut -d'|' -f2,3)" "builder without a palette / -|0"
s7310_found() { curl -s -G -b "$1" "$B/admin.php" -d action=palette_search --data-urlencode "q=S7310" | php -r '$d = json_decode(stream_get_contents(STDIN), true); $o = []; foreach ($d["groups"] as $g) { if ($g["type"] === "page") { foreach ($g["items"] as $i) { $o[] = $i["title"] . "=" . (int) str_contains($i["builder"], "action=builder") . (int) str_contains($i["url"], "action=edit"); } } } sort($o); echo implode(",", $o);'; }
expect "4.3: the search gives the builder of a page that has a build (a draft too) beside its settings, a text page has only settings; without Pages no page" \
  "$(s7310_found "$S7310_PJ")|$(s7310_found "$S7310_NJ")" "Built S7310=11,Draft S7310=11,Text S7310=01|"
s7310_clean > /dev/null
[ "$S7310_PART" != 0 ] || sq "DELETE FROM ka_casti WHERE typ = 'hlavicka' AND jazyk = '' AND varianta = ''" > /dev/null
