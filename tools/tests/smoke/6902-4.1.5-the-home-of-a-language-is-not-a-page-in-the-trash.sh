echo "== 4.1.5: a language version's home page is its live translation, never one in the trash or a hidden second one"
T6902_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); T6902_LANG=$(setting_or_empty additional_languages); T6902_HOME=$(setting_or_empty home_page)
features +jazyky; setting additional_languages en,de
t6902_page() { sq "SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, text, jazyk, preklad_z, zobrazit, smazano) VALUES ('$1', '$1', '<p>Text of $1.</p>', '$2', $3, $4, $5); SELECT LAST_INSERT_ID();"; }
T6902_ORIGINAL=$(t6902_page t6902-home '' NULL 1 NULL); setting home_page "$T6902_ORIGINAL"
t6902_home() { rm -f "$WORK"/web/storage/cache/stranky/*.html; curl -s "$B/de/" | grep -o 'Text of t6902-[a-z-]*' | head -1 || true; }
t6902_search() { boot_php '$m = new ReflectionMethod(Kaleta\Core\SiteSearch::class, "home"); echo $m->invoke(null, $app, "de");'; }
t6902_origin() { boot_php 'echo Kaleta\Admin\EnquiryOrigin::pageByPath($app->db(), $app->settings(), "/de/")["ids"] ?? "none";'; }
# the replaced page sorts before the new one in the index of addresses – that is the order MySQL finds them in
t6902_page t6902-a-old de "$T6902_ORIGINAL" 0 "'2026-01-01 08:00:00'" > /dev/null; T6902_NEW=$(t6902_page t6902-b-new de "$T6902_ORIGINAL" 1 NULL)
expect "4.1.5: with the old German home page in the trash, /de/, the site search and the origin of an enquiry know the new one" \
  "$(t6902_home)|$(t6902_search)|$(t6902_origin)" "Text of t6902-b-new|$T6902_NEW|$T6902_NEW"
t6902_page t6902-a-draft de "$T6902_ORIGINAL" 0 NULL > /dev/null
expect "4.1.5: … and a hidden second translation does not take the home over" "$(t6902_home)|$(t6902_search)|$(t6902_origin)" "Text of t6902-b-new|$T6902_NEW|$T6902_NEW"
sq "DELETE FROM ka_stranky WHERE seo_link LIKE 't6902-%'"
setting home_page "$T6902_HOME"; setting additional_languages "$T6902_LANG"; features --exact "$T6902_EXT"; rm -f "$WORK"/web/storage/cache/stranky/*.html
