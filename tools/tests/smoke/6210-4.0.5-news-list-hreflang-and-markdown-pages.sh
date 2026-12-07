echo "== 4.0.5: the news lists of two language versions are a pair for search engines; a page as plain text (/<page>.md)"
background_jobs hold; background_jobs settle
M6210_KEYS="'extensions', 'additional_languages', 'home_page', 'news_slug', 'url_slash', 'news_per_page', 'markdown_news', 'indexing', 'maintenance', 'addons_enabled', 'company_street', 'company_postcode', 'company_city', 'company_phone', 'company_hours'"
sq "DROP TABLE IF EXISTS ka_m6210_set, ka_m6210_news; CREATE TABLE ka_m6210_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($M6210_KEYS);
  CREATE TABLE ka_m6210_news AS SELECT idc FROM ka_novinky WHERE jazyk = 'en' AND visible = 1; UPDATE ka_novinky SET visible = 0 WHERE jazyk = 'en';
  DELETE FROM ka_nastaveni WHERE promenna IN ('news_slug', 'url_slash', 'markdown_news', 'maintenance')" > /dev/null
setting indexing 1; setting additional_languages en; features +jazyky +novinky +presmerovani
m6210_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db(); '"$1" -- "${@:2}"); }
# m6210_page <slug> <language> <text> [column=value …]: a shown page → its number
m6210_page() { m6210_php '$row = ["seo_link" => $argv[1], "jazyk" => $argv[2], "titulek" => "Page " . $argv[1], "text" => $argv[3], "zobrazit" => 1, "v_menu" => 0, "zmeneno" => "2026-11-05 10:00:00"];
  foreach (array_slice($argv, 4) as $pair) { [$k, $v] = explode("=", $pair, 2); $row[$k] = $v; } echo $db->insert("stranky", $row);' "$@"; }
# m6210_pair <path>: the set in <head> as "code=address", without the host; "none" when there is none
m6210_pair() { get39 "$1" > /dev/null; php -r 'preg_match_all("#<link rel=\"alternate\" hreflang=\"([^\"]+)\" href=\"https?://[^/]+([^\"]*)\"#", file_get_contents($argv[1]), $m, PREG_SET_ORDER); echo implode(" ", array_map(fn ($x) => "$x[1]=$x[2]", $m)) ?: "none";' -- "$WORK/response"; }
# m6210_codes <path> …: the answer of each address, a redirect shows as 301
m6210_codes() { local p o=""; for p in "$@"; do o="$o$(curl -s -o /dev/null -w '%{http_code}' "$B$p") "; done; echo "${o% }"; }

M6210_HOME=$(m6210_page home-m6210 '' '<p>Uvod M6210</p>'); M6210_HOME_EN=$(m6210_page home-en-m6210 en '<p>Home M6210</p>' "preklad_z=$M6210_HOME")
setting home_page "$M6210_HOME"
M6210_CAT=$(sq "INSERT INTO ka_kategorie (nazev, popis, seo_link, jazyk) VALUES ('Cat M6210', '', 'kat-m6210', ''); SELECT LAST_INSERT_ID()")
M6210_CAT_EN=$(sq "INSERT INTO ka_kategorie (nazev, popis, seo_link, jazyk, preklad_z) VALUES ('Cat EN M6210', '', 'cat-m6210', 'en', $M6210_CAT); SELECT LAST_INSERT_ID()")
M6210_NEWS=$(sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible, jazyk) VALUES ('zprava-m6210', 'Zprava M6210', '<p>Uvod</p>', '<p>Telo M6210</p>', $M6210_CAT, '$(site_time '-1 day')', 1, ''); SELECT LAST_INSERT_ID()")
expect "4.0.5: while English has no published news item, the Czech list names only itself and the empty English one prints no set" \
  "$(m6210_pair /novinky)|$(m6210_pair /en/news)" "cs=/novinky x-default=/novinky|none"
M6210_NEWS_EN=$(sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible, jazyk, preklad_z) VALUES ('item-m6210', 'Item M6210', '<p>Intro</p>', '<p>Body M6210</p>', $M6210_CAT_EN, '$(site_time '-1 day')', 1, 'en', $M6210_NEWS); SELECT LAST_INSERT_ID()")
expect "4.0.5: the Czech and the English news list name each other, the Czech one is x-default, and no address redirects" \
  "$(m6210_pair /novinky)|$(m6210_pair /en/news)|$(m6210_codes /novinky /en/news)" "cs=/novinky x-default=/novinky en=/en/news|cs=/novinky x-default=/novinky en=/en/news|200 200"
get39 /novinky > /dev/null; M6210_SWITCH=$(grep -o '<a [^>]*href="/en/news"[^>]*>' "$WORK/response" | grep -c 'hreflang="en"' || true)
expect "4.0.5: the language switcher of the list leads to the other list" "$([ "$M6210_SWITCH" -gt 0 ] && echo yes)" "yes"
M6210_ITEMS="cs=/novinky/zprava-m6210 x-default=/novinky/zprava-m6210 en=/en/news/item-m6210"; M6210_CATS="cs=/novinky/kategorie/kat-m6210 x-default=/novinky/kategorie/kat-m6210 en=/en/news/category/cat-m6210"
expect "4.0.5: a news item and a category name the final English address, not the one that redirects there" \
  "$(m6210_pair /novinky/zprava-m6210)|$(m6210_pair /en/news/item-m6210)|$(m6210_pair /novinky/kategorie/kat-m6210)|$(m6210_codes /en/news/item-m6210 /en/news/category/cat-m6210)" "$M6210_ITEMS|$M6210_ITEMS|$M6210_CATS|200 200"
sq "UPDATE ka_novinky SET noindex = 1 WHERE idc = $M6210_NEWS_EN" > /dev/null
expect "4.0.5: a noindex translation is in no set and prints none itself" "$(m6210_pair /novinky/zprava-m6210)|$(m6210_pair /en/news/item-m6210)" "cs=/novinky/zprava-m6210 x-default=/novinky/zprava-m6210|none"
# the script of the site sends a visitor to the version in the browser's language also where search engines get no pair
m6210_versions() { get39 "$1" > /dev/null; php -r '$h = file_get_contents($argv[1]); preg_match("#<meta name=\"ka-versions\" content=\"([^\"]*)\"#", $h, $m); echo html_entity_decode($m[1] ?? "none"), str_contains($h, "/image/web.js") ? " script" : "";' -- "$WORK/response"; }
M6210_BOTH='{"cs":"/novinky/zprava-m6210","en":"/en/news/item-m6210"} script'
expect "4.0.5: … but the script of the site still knows both versions, on both pages" "$(m6210_versions /novinky/zprava-m6210)|$(m6210_versions /en/news/item-m6210)" "$M6210_BOTH|$M6210_BOTH"
sq "UPDATE ka_novinky SET noindex = 0 WHERE idc = $M6210_NEWS_EN; INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible, jazyk) VALUES ('druha-m6210', 'Druha M6210', '', '<p>x</p>', $M6210_CAT, '$(site_time '-2 days')', 1, '')" > /dev/null
setting news_per_page 1
expect "4.0.5: the versions for the script are printed only where the set does not hold them (a further page of a category)" \
  "$(m6210_versions /novinky/zprava-m6210)|$(m6210_versions '/novinky/kategorie/kat-m6210?page=2')" 'none script|{"cs":"/novinky/kategorie/kat-m6210","en":"/en/news/category/cat-m6210"} script'
expect "4.0.5: the second page of a list has no counterpart – it prints no set" "$(m6210_pair '/novinky?page=2')|$(curl -s -o /dev/null -w '%{http_code}' "$B/novinky?page=2")" "none|200"
setting url_slash html
expect "4.0.5: with .html addresses the pair has them too, and they answer" "$(m6210_pair /novinky.html)|$(m6210_codes /novinky.html /en/news.html)" "cs=/novinky.html x-default=/novinky.html en=/en/news.html|200 200"
setting url_slash s; setting news_slug blog
M6210_PAIR=$(m6210_pair /blog/)
expect "4.0.5: a custom news address with a slash at the end – the set holds exactly what answers" "$M6210_PAIR|$(m6210_pair "$(sed 's/.* en=//' <<<"$M6210_PAIR")")|$(m6210_codes $(tr ' ' '\n' <<<"$M6210_PAIR" | sed 's/^[^=]*=//'))" "$M6210_PAIR|$M6210_PAIR|200 200 200"
expect "4.0.5: … with the Czech list at /blog/" "$(cut -d' ' -f1,2 <<<"$M6210_PAIR")" "cs=/blog/ x-default=/blog/"
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('url_slash', 'news_slug')" > /dev/null
sq "UPDATE ka_stranky SET zobrazit = 0 WHERE ids = $M6210_HOME_EN" > /dev/null
expect "4.0.5: a language version in progress is in no set and its list prints none" "$(m6210_pair /novinky)|$(m6210_pair /en/news)" "none|none"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $M6210_HOME_EN" > /dev/null
expect "4.0.5: the home pages are a pair as before" "$(m6210_pair /)|$(m6210_pair /en/)" "cs=/ x-default=/ en=/en/|cs=/ x-default=/ en=/en/"
setting home_page 0
expect "4.0.5: the news list as the home page pairs the roots of the versions" "$(m6210_pair /)|$(m6210_pair /en/)" "cs=/ x-default=/ en=/en/|cs=/ x-default=/ en=/en/"
setting home_page "$M6210_HOME"; features -novinky
expect "4.0.5: with News off there is no list and no set" "$(m6210_pair /novinky)|$(m6210_codes /novinky /en/news)" "none|404 404"
features +novinky

# the plain text of a page
m6210_md() { curl -s -o "$WORK/response" -w '%{http_code}' "$B$1"; }
M6210_TEXT=$(m6210_page sluzby-m6210 '' '<h1>Page sluzby-m6210</h1><h2>Cenik</h2><p>Servis <strong>denne</strong> M6210</p><ul><li>Jedna</li><li>Dve</li></ul>')
M6210_TEXT_EN=$(m6210_page services-m6210 en '<p>English service M6210</p>' "preklad_z=$M6210_TEXT")
curl -s -D "$WORK/headers" -o "$WORK/response" "$B/sluzby-m6210.md"
printf '# Page sluzby-m6210\n\n- %s: 2026-11-05\n- %s: %s/sluzby-m6210\n\n## Cenik\n\nServis **denne** M6210\n\n- Jedna\n- Dve\n' "$(m6210_php 'Kaleta\Core\Language::set("cs"); echo t("Updated");')" "$(m6210_php 'Kaleta\Core\Language::set("cs"); echo t("Source");')" "$B" > "$WORK/m6210.md"
expect "4.0.5: /<page>.md is the title, the date, the source and the text in Markdown – out of search engines, not a page" \
  "$(head -1 "$WORK/headers" | cut -d' ' -f2)|$(tr -d '\r' < "$WORK/headers" | grep -icE '^(content-type: text/markdown; charset=utf-8|x-robots-tag: noindex)$')|$(diff "$WORK/m6210.md" "$WORK/response" > "$WORK/m6210.diff" && echo same || cat "$WORK/m6210.diff")" "200|2|same"
m6210_php '[$b] = Kaleta\Builder\Build::sanitize(["v" => 1, "deti" => [["typ" => "sekce", "deti" => [
    ["typ" => "nadpis", "obsah" => ["text" => "Shown M6210"]], ["typ" => "nadpis", "obsah" => ["text" => "Signed M6210"], "podminky" => ["prihlaseni" => "ano"]],
    ["typ" => "nadpis", "obsah" => ["text" => "Campaign M6210"], "podminky" => ["parametr" => ["nazev" => "utm_campaign", "hodnota" => "jaro"]]],
    ["typ" => "nadpis", "obsah" => ["text" => "Later M6210"], "podminky" => ["od" => "2099-01-01"]],
    ["typ" => "nadpis", "obsah" => ["text" => "OnlyEnglish M6210"], "podminky" => ["jazyky" => ["en"]]]]]]]);
  [$d] = Kaleta\Builder\Build::sanitize(["v" => 1, "deti" => [["typ" => "nadpis", "obsah" => ["text" => "Draft M6210"]]]]);
  [$one] = Kaleta\Builder\Build::sanitize(["v" => 1, "deti" => [["typ" => "oddelovac"]]]);
  foreach ([["stavba-m6210", $b, $d], ["prazdna-m6210", $one, null]] as [$slug, $build, $draft]) {
    $db->insert("stranky", ["seo_link" => $slug, "jazyk" => "", "titulek" => "Page " . $slug, "text" => "<p>Stale M6210</p>", "zobrazit" => 1, "v_menu" => 0, "stavba" => json_encode($build), "stavba_koncept" => $draft === null ? null : json_encode($draft)]); }'
M6210_CODE=$(m6210_md /stavba-m6210.md)
expect "4.0.5: a builder page gives its published build without what a visitor does not see – no draft, no condition, no other language, no old text" \
  "$M6210_CODE|$(grep -o '[A-Za-z]* M6210' "$WORK/response" | tr '\n' ',')" "200|Shown M6210,"
expect "4.0.5: … also for whoever is signed in and asks for the draft" "$(curl -s -b "$JAR" "$B/stavba-m6210.md?build=koncept" | grep -o '[A-Za-z]* M6210' | tr '\n' ',')" "Shown M6210,"
get39 /stavba-m6210 > /dev/null; M6210_LINK=$(grep -c 'type="text/markdown" href="[^"]*/stavba-m6210\.md"' "$WORK/response" || true); get39 /prazdna-m6210 > /dev/null
expect "4.0.5: the head of the page links to it; a page whose build has no text has neither the link nor the address" "$M6210_LINK|$(grep -c 'text/markdown' "$WORK/response" || true)|$(m6210_codes /prazdna-m6210 /prazdna-m6210.md)" "1|0|200 404"
# the text holds everything a visitor reads (Front\PageText), or the page has none: business details, a component, a list of a collection
setting company_street 'Dlouha 5 & M6210'; setting company_postcode '602 00'; setting company_city Brno; setting company_phone '+420 111 222 333'; setting company_hours 'Po-Pa 8:00-16:00'
M6210_COMP=$(m6210_php '[$b] = Kaleta\Builder\Build::sanitize(["v" => 1, "deti" => [["typ" => "nadpis", "obsah" => ["text" => "{{jmeno}}"]], ["typ" => "citat", "obsah" => ["text" => "Quoted M6210", "autor" => "", "pozice" => "Director M6210"]]]]);
  echo $db->insert("komponenty", ["nazev" => "Comp M6210", "vlastnosti" => json_encode([["klic" => "jmeno", "popisek" => "Name", "typ" => "text", "vychozi" => "Default M6210"]]), "stavba" => json_encode($b)]);')
m6210_php '$detail = fn (string $d): array => ["typ" => "udaje", "obsah" => ["udaj" => $d]]; $heading = ["typ" => "nadpis", "obsah" => ["text" => "Own text"]];
  foreach (["kontakt-m6210" => ["", [$detail("adresa"), $detail("telefon"), $detail("hodiny"), ["typ" => "formular"]]], "imprint-m6210" => ["en", [$detail("tiraz"), ["typ" => "kontejner", "obsah" => ["odkaz" => "/en/card-m6210"], "deti" => [$heading, ["typ" => "obrazek", "obsah" => ["src" => "media/2026/01/m6210.jpg", "alt" => "Photo"]]]]]],
      "komponenta-m6210" => ["", [["typ" => "komponenta", "obsah" => ["komponenta" => $argv[1], "hodnoty" => ["jmeno" => "Value M6210"]]]]], "vypis-m6210" => ["", [$heading, ["typ" => "kolekce"]]],
      "skrytyvypis-m6210" => ["", [$heading, ["typ" => "kolekce", "podminky" => ["prihlaseni" => "ano"]]]]] as $slug => [$language, $elements]) {
    [$b] = Kaleta\Builder\Build::sanitize(["v" => 1, "deti" => [["typ" => "sekce", "deti" => $elements]]]);
    $db->insert("stranky", ["seo_link" => $slug, "jazyk" => $language, "titulek" => "Page " . $slug, "text" => "", "zobrazit" => 1, "v_menu" => 0, "stavba" => json_encode($b)]); }' "$M6210_COMP"
M6210_CODE=$(m6210_md /kontakt-m6210.md)
expect "4.0.5: a contact page has the address, the phone and the opening hours from Business details in its plain text; the form beside them has nothing to read" \
  "$M6210_CODE|$(sed '1,/^- .*kontakt-m6210$/d' "$WORK/response" | grep -v '^$' | tr '\n' '~')" "200|Dlouha 5 & M6210~602 00 Brno~[+420 111 222 333](tel:+420111222333)~- Po-Pa 8:00-16:00~"
expect "4.0.5: … the imprint of the English version is in English" "$(curl -s "$B/en/imprint-m6210.md" | grep -cE '^- (Registered office: Dlouha 5 & M6210|Phone: \[\+420 111 222 333\].*)$' || true)" "2"
expect "4.0.5: … a card keeps its link and an image has its whole address, also under /en/" "$(curl -s "$B/en/imprint-m6210.md" | grep -cxF -e "## [Own text](/en/card-m6210)" -e "![Photo]($B/media/2026/01/m6210.jpg)" || true)" "2"
expect "4.0.5: a component is in the plain text with the values of its use" "$(m6210_md /komponenta-m6210.md)|$(grep -o '[A-Za-z]* M6210' "$WORK/response" | tr '\n' ',')" "200|Value M6210,Quoted M6210,Director M6210,"
get39 /vypis-m6210 > /dev/null; M6210_LINK=$(grep -c 'text/markdown' "$WORK/response" || true); get39 /skrytyvypis-m6210 > /dev/null
expect "4.0.5: a page with a list of a collection has no plain text and no link to one; a list its visitors do not see does not matter" \
  "$(m6210_codes /vypis-m6210 /vypis-m6210.md /skrytyvypis-m6210.md)|$M6210_LINK|$(grep -c 'text/markdown' "$WORK/response" || true)" "200 404 200|0|1"
get39 /llms.txt > /dev/null
expect "4.0.5: … and llms.txt links the page itself" "$(grep -oE '/(kontakt|komponenta|vypis|skrytyvypis)-m6210[^)]*\)' "$WORK/response" | sort | tr -d '\n')" "/komponenta-m6210.md)/kontakt-m6210.md)/skrytyvypis-m6210.md)/vypis-m6210)"
sq "DELETE FROM ka_stranky WHERE seo_link IN ('kontakt-m6210', 'imprint-m6210', 'komponenta-m6210', 'vypis-m6210', 'skrytyvypis-m6210'); DELETE FROM ka_komponenty WHERE idm = $M6210_COMP" > /dev/null
mcp save_fact '{"key":"m6210","label":"Staff","type":"number","value":"37"}' > /dev/null; m6210_page fakta-m6210 '' '<p>Staff: {{fact.m6210}} people</p>' noindex=0 > /dev/null
expect "4.0.5: a business fact is its value" "$(curl -s "$B/fakta-m6210.md" | grep -c '^Staff: 37 people$' || true)" "1"
# an add-on whose token counts its calls: a view of the page fills it once, llms.txt never, the plain text once
mkdir -p "$WORK/web/extensions/mcounter" && printf '%s' '{"name":"Counter","class":"MCounter\\Ext","requires":{"api":1}}' > "$WORK/web/extensions/mcounter/extension.json"
printf '%s\n' '<?php namespace MCounter; final class Ext implements \Kaleta\Extension\ExtensionInterface { public function register(\Kaleta\Extension\Api $api): void { $api->token("calls", function (array $a): string { file_put_contents(KALETA_ROOT . "/storage/m6210-calls", "x", FILE_APPEND); return "Counted"; }); } }' > "$WORK/web/extensions/mcounter/Extension.php"
setting addons_enabled mcounter
M6210_TOKEN='{{ext.mcounter.calls}}'; m6210_page token-m6210 '' "<p>Own text $M6210_TOKEN</p>" > /dev/null; m6210_page jentoken-m6210 '' "<p>$M6210_TOKEN</p>" > /dev/null
m6210_calls() { rm -f "$WORK/web/storage/m6210-calls" "$WORK"/web/storage/cache/stranky/*; curl -s "$B$1" > "$WORK/response"; printf %s "$(cat "$WORK/web/storage/m6210-calls" 2>/dev/null)" | wc -c | tr -d ' '; }
expect "4.0.5: the token of an add-on runs once in a view of the page and in its plain text, never for a link to it" \
  "$(m6210_calls /token-m6210)|$(m6210_calls /token-m6210.md)$(grep -c '^Own text Counted$' "$WORK/response" || true)|$(m6210_calls /llms.txt)$(grep -c '/token-m6210\.md)' "$WORK/response" || true)" "1|11|01"
expect "4.0.5: a page of nothing but a token has no plain text and no link to one" "$(m6210_codes /jentoken-m6210 /jentoken-m6210.md)|$(curl -s "$B/jentoken-m6210" | grep -c 'text/markdown' || true)" "200 404|0"
sq "DELETE FROM ka_nastaveni WHERE promenna = 'addons_enabled'; DELETE FROM ka_stranky WHERE seo_link LIKE '%token-m6210'" > /dev/null; rm -rf "$WORK/web/extensions/mcounter" "$WORK/web/storage/m6210-calls"
mcp delete_fact '{"key":"m6210"}' > /dev/null; sq "DELETE FROM ka_stranky WHERE seo_link = 'fakta-m6210'" > /dev/null
m6210_page skupina-m6210/podstranka '' '<p>Nested M6210</p>' > /dev/null
expect "4.0.5: a nested page, the home pages under their slugs and the English version answer; a page of the other version does not" \
  "$(m6210_codes /skupina-m6210/podstranka.md /home-m6210.md /en/home-en-m6210.md /en/services-m6210.md /services-m6210.md /en/sluzby-m6210.md)" "200 200 200 200 404 404"
curl -s "$B/home-m6210.md" > "$WORK/response"; expect "4.0.5: the source of the home page is the root of the site" "$(grep -c ": $B/\$" "$WORK/response" || true)" "1"
m6210_page skryta-m6210 '' '<p>Secret M6210</p>' zobrazit=0 > /dev/null; m6210_page kos-m6210 '' '<p>Secret M6210</p>' zobrazit=0 "smazano=$(site_time)" > /dev/null
m6210_page noindex-m6210 '' '<p>Secret M6210</p>' noindex=1 > /dev/null; m6210_page heslo-m6210 '' '<p>Secret M6210</p>' "heslo_hash=$(php -r 'echo password_hash("m6210", PASSWORD_DEFAULT);')" > /dev/null
m6210_page plan-m6210 '' '<p>Secret M6210</p>' zobrazit=0 "zverejnit_od=$(site_time '+2 days')" > /dev/null
M6210_HIDDEN="/skryta-m6210.md /kos-m6210.md /noindex-m6210.md /heslo-m6210.md /plan-m6210.md /neni-m6210.md"
M6210_LEAK=0; for p in $M6210_HIDDEN; do M6210_LEAK=$((M6210_LEAK + $(curl -s -b "$JAR" "$B$p" | grep -c 'Secret M6210' || true))); done
expect "4.0.5: a hidden, trashed, noindex, locked or scheduled page has no plain text – not even for the administrator" "$(m6210_codes $M6210_HIDDEN)|$M6210_LEAK" "404 404 404 404 404 404|0"
expect "4.0.5: … and the locked and the noindex page do not link to one" "$(curl -s "$B/heslo-m6210" | grep -c 'text/markdown' || true)|$(curl -s "$B/noindex-m6210" | grep -c 'text/markdown' || true)" "0|0"

# m6210_llms <path>: every link of llms.txt to this site answers 200; prints the number of wrong ones and the .md pages of this section
m6210_llms() { local u bad=0; get39 "$1" > /dev/null; cp "$WORK/response" "$WORK/m6210-llms"; for u in $(grep -o "]($B[^)]*m6210[^)]*)" "$WORK/m6210-llms" | sed 's/^](//;s/)$//' | sort -u); do [ "$(curl -s -o /dev/null -w '%{http_code}' "$u")" = 200 ] || { bad=$((bad+1)); echo "$u" >&2; }; done
  echo "$bad|$(grep -o "$B/[^)]*m6210[^)]*" "$WORK/m6210-llms" | grep -v 'novinky\|/news/' | sed "s#^$B##" | sort -u | tr '\n' ' ')"; }
M6210_LIST="/home-m6210.md /prazdna-m6210 /skupina-m6210/podstranka.md /sluzby-m6210.md /stavba-m6210.md "
expect "4.0.5: llms.txt links the plain text where there is one, the page elsewhere, nothing hidden – and every link answers" "$(m6210_llms /llms.txt)" "0|$M6210_LIST"
setting url_slash html
expect "4.0.5: with .html addresses the plain text stays at <page>.md and its source is the .html address" "$(m6210_codes /sluzby-m6210.md /sluzby-m6210.html)|$(curl -s "$B/sluzby-m6210.md" | grep -c ": $B/sluzby-m6210.html\$" || true)|$(m6210_llms /llms.txt)" "200 200|1|0|${M6210_LIST/prazdna-m6210 /prazdna-m6210.html }"
sq "DELETE FROM ka_nastaveni WHERE promenna = 'url_slash'" > /dev/null
setting maintenance 1; expect "4.0.5: in maintenance the plain text is closed like the page" "$(m6210_codes /sluzby-m6210 /sluzby-m6210.md)" "503 503"; setting maintenance 0
setting indexing 0; expect "4.0.5: a site closed to search engines has no plain text of pages" "$(m6210_codes /sluzby-m6210 /sluzby-m6210.md)|$(get39 /sluzby-m6210)$(grep -c 'text/markdown' "$WORK/response" || true)" "200 404|200 0"; setting indexing 1
setting markdown_news 0
expect "4.0.5: the switch off – no plain text of pages or news, no link to one" "$(m6210_codes /sluzby-m6210.md /novinky/zprava-m6210.md)|$(get39 /sluzby-m6210)$(grep -c 'text/markdown' "$WORK/response" || true)|$(get39 /llms.txt)$(grep -c '\.md)' "$WORK/response" || true)" "404 404|200 0|200 0"
setting markdown_news 1; expect "4.0.5: … on again, a news item answers as before" "$(m6210_md /novinky/zprava-m6210.md)|$(grep -c 'Telo M6210' "$WORK/response" || true)" "200|1"

sq "DELETE FROM ka_stranky WHERE seo_link LIKE '%m6210%'; DELETE FROM ka_novinky WHERE seo_link LIKE '%m6210'; DELETE FROM ka_kategorie WHERE seo_link LIKE '%m6210'; DELETE FROM ka_nenalezeno WHERE cesta LIKE '%m6210%';
  UPDATE ka_novinky SET visible = 1 WHERE idc IN (SELECT idc FROM ka_m6210_news); DELETE FROM ka_nastaveni WHERE promenna IN ($M6210_KEYS);
  INSERT INTO ka_nastaveni SELECT * FROM ka_m6210_set; DROP TABLE ka_m6210_set, ka_m6210_news" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html "$WORK"/m6210*; background_jobs resume
