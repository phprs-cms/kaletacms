#!/usr/bin/env bash
# Kaleta – English must not show Czech. Clean English installs of every starter site; the installer screens, the public site
# (every starter page, news, search, 404, privacy policy) and the admin screens (including messages after saving) are rendered
# and their visible text, titles, placeholders and labels checked by tools/find-czech.php: Czech letters, Czech dictionary keys that
# have an English translation (= a missing t() or lookup) and frequent Czech words without diacritics. Admin scripts: every Czech
# text in image/*.js needs an entry in image/jazyky/admin-en.js. A hit means a string without a translation (tools/add-translations.py)
# or a text printed without t(). Same env as tools/test.sh: DB_HOST DB_PORT DB_NAME (kaleta_test_en) DB_USER DB_PASS PORT (8096).
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DB_HOST="${DB_HOST:-127.0.0.1}"; DB_PORT="${DB_PORT:-3306}"; DB_NAME="${DB_NAME:-kaleta_test_en}"; DB_USER="${DB_USER:-root}"; DB_PASS="${DB_PASS:-}"; PORT="${PORT:-8096}"
WORK="$(mktemp -d)"; B="http://127.0.0.1:$PORT"; JAR="$WORK/jar"; FOUND=0; SCREENS=0
MYSQL=(mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" --init-command="SET time_zone = '+00:00'"); [ -n "$DB_PASS" ] && MYSQL+=(-p"$DB_PASS")
cleanup() { for pid in "${SERVER_PID:-}" "${ENV_PID:-}"; do [ -z "$pid" ] || kill "$pid" 2>/dev/null || true; done; rm -rf "$WORK"; }
trap cleanup EXIT

fail() { echo "  CHYBA  $1"; FOUND=$((FOUND+1)); }
sql() { "${MYSQL[@]}" "$DB_NAME" -N -e "$1"; }
token() { grep -o 'name="_csrf" value="[a-f0-9]*"' "$1" | head -1 | sed 's/.*value="//;s/"//'; }
# check <label> <file>: the visible text of a saved page has no Czech
check() { SCREENS=$((SCREENS+1)); local hits; hits=$(php "$ROOT/tools/find-czech.php" ${GERMAN:+--de} "$2") || { fail "$1"; echo "$hits"; }; }
# page <label> <path> [expected HTTP code] [cookie jar]: fetch a page and check it
page() {
  local code; code=$(curl -s ${4:+-b "$4"} -o "$WORK/page.html" -w '%{http_code}' "$B$2")
  [ "$code" = "${3:-200}" ] || fail "$1 ($2): HTTP $code, expected ${3:-200}"
  check "$1 ($2)" "$WORK/page.html"
}
# headings <label>: the page in page.html has exactly one h1 and its headings do not skip a level (the builder's pre-publish check)
headings() {
  local msg; msg=$(php -r 'require $argv[2] . "/system/bootstrap.php"; $d = Dom\HTMLDocument::createFromString(file_get_contents($argv[1]), LIBXML_NOERROR);
    $h = array_map(fn ($e) => (int) $e->tagName[1], iterator_to_array($d->querySelectorAll("main h1, main h2, main h3, main h4, main h5, main h6")));
    $single = count(array_keys($h, 1)); if ($single !== 1) { echo "$single h1"; exit; }
    foreach ($h as $i => $u) { if ($i > 0 && $u > $h[$i - 1] + 1) { echo "h", $h[$i - 1], " → h", $u; exit; } }' -- "$WORK/page.html" "$ROOT")
  [ -z "$msg" ] || fail "$1: headings ($msg)"
}
login() { # login <jar> <user> <password>
  curl -s -c "$1" -o "$WORK/login.html" "$B/admin.php"
  curl -s -b "$1" -c "$1" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(token "$WORK/login.html")" -d "user=$2" --data-urlencode "password=$3"
}
PASSWORD="En-$(date +%s)-check"
ALL=(novinky poptavky customers pipeline newsletter bookings preorders statistika presmerovani jazyky api asistent whistleblowing claude) # 3.2: Bookings and Whistleblowing are features, off unless ticked; 4.1.0: Pre-orders too
install() { # install <starter> <extension…>: a clean English install (the installer removes itself, it is put back for the next one)
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
  rm -f "$WORK/web/config.php" "$JAR"; cp "$WORK/install.php" "$WORK/web/install.php"; rm -rf "$WORK/web/storage/cache"; mkdir -p "$WORK/web/storage/cache"
  local ext=(); for e in "${@:2}"; do ext+=(-d "rozsireni[]=$e"); done
  curl -s -o "$WORK/install.html" -X POST "$B/install.php" -d jazyk=en --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$DB_NAME" -d "db_user=$DB_USER" \
    --data-urlencode "db_password=$DB_PASS" -d db_prefix=ka_ -d nazev_webu=Acme -d "web=$1" -d user=admin -d jmeno=Alex -d email=office@example.com \
    --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD" "${ext[@]}"
  [ ! -f "$WORK/web/install.php" ] || { echo "  CHYBA  English install of $1 failed"; sed 's/<[^>]*>//g' "$WORK/install.html" | grep -v '^\s*$' | head -20; exit 1; }
  check "installer: finished ($1)" "$WORK/install.html"
  if [[ " ${*:2} " == *" claude "* ]]; then grep -q "<code>$B/mcp</code>" "$WORK/install.html" || fail "installer: no Claude address after installing ($1)"; fi
}
public_site() { # public_site <starter>: every visible page, news, search, 404 and the privacy policy, as a visitor sees them
  local slug
  for slug in $(sql "SELECT IF(ids = (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'home_page'), '', seo_link) FROM ka_stranky WHERE zobrazit = 1 ORDER BY poradi"); do
    page "$1: page" "/$slug"; headings "$1: page /$slug"
  done
  [ "$(sql "SELECT COUNT(*) FROM ka_stranky WHERE stavba LIKE '%\"typ\":\"obrazek\"%' AND stavba NOT LIKE '%\"src\":\"media/%'")" = 0 ] || fail "$1: a starter page has an image slot without an image"
  if [ -n "$(sql "SELECT 1 FROM ka_nastaveni WHERE promenna = 'extensions' AND FIND_IN_SET('novinky', hodnota)")" ]; then
    page "$1: news" /news
    code=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/novinky/kategorie/x")
    [ "$code" = "301 $B/news/category/x" ] || fail "$1: the Czech address /novinky/kategorie/x does not redirect to /news/category/x ($code)"
    page "$1: news item" "/news/$(sql "SELECT seo_link FROM ka_novinky LIMIT 1")"
    page "$1: news item, signed in" "/news/$(sql "SELECT seo_link FROM ka_novinky LIMIT 1")" 200 "$JAR"
    page "$1: news category" "/news/category/$(sql "SELECT seo_link FROM ka_kategorie LIMIT 1")"
  fi
  page "$1: search with results" "/search?q=contact"
  grep -q 'href="/contact"' "$WORK/page.html" || fail "$1: search does not find the Contact page"
  grep -q '<title>Search: contact' "$WORK/page.html" || fail "$1: the search results page is not titled Search: … (3.52)"
  page "$1: search without results" "/search?q=zzqqxx"
  grep -q 'Nothing found. Try other or fewer words' "$WORK/page.html" || fail "$1: a search without results gives no advice (3.52)"
  page "$1: not found" /this-page-does-not-exist 404
  sql "UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link = 'privacy-policy'"; rm -rf "$WORK/web/storage/cache/stranky"
  page "$1: privacy policy (published)" /privacy-policy
}

echo "== Admin scripts: every Czech text has an English entry"
if hits=$(php "$ROOT/tools/find-czech.php" --js); then echo "  ok     image/*.js ↔ image/jazyky/admin-en.js"; else fail "texts in image/*.js without an entry in image/jazyky/admin-en.js"; echo "$hits" | sed 's/^/         /'; fi
# 3.5: a Czech text outside t() in the PHP sources reaches an English administration as it is (the Mail tab showed one)
if hits=$(php "$ROOT/tools/find-czech.php" --php); then echo "  ok     no untranslated Czech literals in the PHP sources"; else fail "Czech literals outside t() in the PHP sources"; echo "$hits" | sed 's/^/         /'; fi

mkdir "$WORK/web"
(cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' f; do [ -e "$f" ] && printf '%s\0' "$f"; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web")
cp "$WORK/web/install.php" "$WORK/install.php"
mkdir -p "$WORK/web/media" "$WORK/web/storage/log" "$WORK/web/storage/cache"
# 3.43 review (L5): as in the smoke suite, PHP's mail() fails for every PHP process here (sendmail_path = false) – the
# installs keep office@example.com, and a test must never hand a message to the machine's own sendmail
mkdir -p "$WORK/php-ini"; printf '%s\n' 'sendmail_path = "false"' > "$WORK/php-ini/zz-kaleta-english.ini"
export PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$WORK/php-ini" # an empty entry keeps PHP's own scan directory (extensions)
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
(cd "$WORK/web" && exec php -S "127.0.0.1:$PORT" system/dev-router.php > "$WORK/server.log" 2>&1) & SERVER_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$B/install.php" && break; sleep 0.3; done

echo "== Installer"
page "installer" "/install.php?language=en"
grep -q 'the /news listing' "$WORK/page.html" && ! grep -q '/novinky' "$WORK/page.html" || fail "installer: the News feature does not name the English news address"
GERMAN=1; page "German installer" "/install.php?language=de"; GERMAN=
grep -q 'Datenbank' "$WORK/page.html" || fail "German installer: not in German"
curl -s -o "$WORK/page.html" -X POST "$B/install.php" -d jazyk=en --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$DB_NAME" -d db_user=nosuchuser \
  -d db_password=wrong -d db_prefix=ka_ -d nazev_webu=Acme -d web=firemni -d user=admin -d email= --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD"
check "installer: wrong database user" "$WORK/page.html"
# (with the bootstrap: on PHP 8.3 Dom\HTMLDocument comes from system/compat)
php -r 'require $argv[2] . "/system/bootstrap.php"; $d = Dom\HTMLDocument::createFromString(file_get_contents($argv[1]), LIBXML_NOERROR); $c = $d->querySelector("#db_user")?->parentNode?->textContent ?? "";
  exit(str_contains($c, "user name or password") && !str_contains(file_get_contents($argv[1]), "SQLSTATE") ? 0 : 1);' -- "$WORK/page.html" "$ROOT" \
  || fail "installer: a wrong database user is not reported in plain words at the User field"
curl -s -o "$WORK/page.html" -X POST "$B/install.php" -d jazyk=en -d db_name= -d db_user= -d user=admin --data-urlencode "password=$PASSWORD" -d password2=other
check "installer: missing fields and passwords that do not match" "$WORK/page.html"

echo "== German installation through the web installer (2.5)"
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
rm -f "$WORK/web/config.php"; cp "$WORK/install.php" "$WORK/web/install.php"
curl -s -o "$WORK/install.html" -X POST "$B/install.php" -d jazyk=de -d register=informal -d jazyk_webu=de --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$DB_NAME" -d "db_user=$DB_USER" \
  --data-urlencode "db_password=$DB_PASS" -d db_prefix=ka_ --data-urlencode "nazev_webu=Acme GmbH" -d web=firemni -d user=admin -d email=office@example.com \
  --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD" -d 'rozsireni[]=claude'
GERMAN=1; check "German installer: finished" "$WORK/install.html"; GERMAN=
grep -q 'Mit Claude aufbauen' "$WORK/install.html" && grep -q "<code>$B/mcp</code>" "$WORK/install.html" || fail "German installer: no Claude address on the last screen"
[ ! -f "$WORK/web/install.php" ] || fail "German installer: install.php did not delete itself"
[ "$(sql "SELECT CONCAT(u.user, ':', u.jazyk, ':', n.hodnota) FROM ka_uzivatele u, ka_nastaveni n WHERE n.promenna = 'site_language'")" = "admin:de:de" ] || fail "German installer: the admin and the site are not German"
[ "$(sql "SELECT CONCAT(u.register, ':', n.hodnota) FROM ka_uzivatele u, ka_nastaveni n WHERE n.promenna = 'german_register'")" = "informal:informal" ] || fail "German installer: the form of address (du) is not saved for the admin and the site"
curl -s -o "$WORK/page.html" "$B/"; grep -q 'lang="de"' "$WORK/page.html" && grep -q 'Acme GmbH' "$WORK/page.html" || fail "German installer: the German home page is not there"
login "$JAR" admin "$PASSWORD"; GERMAN=1; page "German admin after the installation" "/admin.php" 200 "$JAR"; GERMAN=
grep -q 'Einstellungen' "$WORK/page.html" || fail "German installer: the first administrator does not see the German admin"
grep -q 'admin-de-du.js' "$WORK/page.html" || fail "German installer: the first administrator (du) does not get the script overlay"
echo "  ok     German installation: German site, admin and the Claude address"

echo "== Spanish installation through the web installer (3.13)"
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
rm -f "$WORK/web/config.php" "$JAR"; cp "$WORK/install.php" "$WORK/web/install.php"
curl -s -o "$WORK/install.html" -X POST "$B/install.php" -d jazyk=es -d jazyk_webu=es --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$DB_NAME" -d "db_user=$DB_USER" \
  --data-urlencode "db_password=$DB_PASS" -d db_prefix=ka_ --data-urlencode "nazev_webu=Acme S.L." -d web=firemni -d user=admin -d email=office@example.com \
  --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD" -d 'rozsireni[]=claude' -d 'rozsireni[]=novinky'
[ ! -f "$WORK/web/install.php" ] || { fail "Spanish installer: the installation did not finish"; sed 's/<[^>]*>//g' "$WORK/install.html" | grep -v '^\s*$' | head -10; }
grep -q '<html lang="es">' "$WORK/install.html" && grep -q "<code>$B/mcp</code>" "$WORK/install.html" || fail "Spanish installer: the last screen is not Spanish or has no Claude address"
[ "$(sql "SELECT CONCAT(u.user, ':', u.jazyk, ':', n.hodnota) FROM ka_uzivatele u, ka_nastaveni n WHERE n.promenna = 'site_language'")" = "admin:es:es" ] || fail "Spanish installer: the admin and the site are not Spanish"
[ "$(sql "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'time_zone'")" = "Europe/Madrid" ] || fail "Spanish installer: the time zone is not Europe/Madrid"
curl -s -o "$WORK/page.html" "$B/"; grep -q 'lang="es"' "$WORK/page.html" && grep -q 'Acme S.L.' "$WORK/page.html" || fail "Spanish installer: the Spanish home page is not there"
login "$JAR" admin "$PASSWORD"; curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php"
grep -q '<html lang="es"' "$WORK/page.html" && grep -q 'Ajustes' "$WORK/page.html" && grep -q 'admin-es.js' "$WORK/page.html" || fail "Spanish installer: the first administrator does not see the Spanish admin"
echo "  ok     Spanish installation: Spanish site, admin and the Claude address"

echo "== Crafts starter without the Forms extension"
install remeslo novinky statistika presmerovani
login "$JAR" admin "$PASSWORD"
public_site remeslo
# 4.2.0: the section of contact details shows once a detail is filled in (without any, its heading would stand alone)
curl -s -o "$WORK/page.html" "$B/contact"; ! grep -q 'Contact details' "$WORK/page.html" || fail "remeslo: the Contact page has a heading of contact details that are not filled in"
sql "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('company_phone', '+44 20 0000 0000') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)"; rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/page.html" "$B/contact"; grep -q 'Contact details' "$WORK/page.html" || fail "remeslo: the Contact page without Forms has no contact details"

echo "== Consulting starter"
install poradenstvi "${ALL[@]}"
login "$JAR" admin "$PASSWORD"
public_site poradenstvi

echo "== Business starter and the admin"
install firemni "${ALL[@]}"
PRIVACY=$(sql "SELECT CONCAT(titulek, '|', zobrazit, '|', text LIKE '%This policy explains%') FROM ka_stranky WHERE seo_link = 'privacy-policy'")
[ "$PRIVACY" = "Privacy policy|0|1" ] && echo "  ok     English install: privacy policy in English, hidden until completed" || fail "privacy policy page after English install: $PRIVACY"
login "$JAR" admin "$PASSWORD"
public_site firemni
# 3.10 (data model §2 step 2): a site in British English – the English texts and admin, lang="en-GB", no Czech anywhere
sql "UPDATE ka_nastaveni SET hodnota = 'en-gb' WHERE promenna = 'site_language'"; rm -rf "$WORK/web/storage/cache/stranky"
page "firemni in en-gb: home page" /
grep -q '<html lang="en-GB"' "$WORK/page.html" && grep -q '<meta property="og:locale" content="en_GB">' "$WORK/page.html" || fail "en-gb: the home page does not declare en-GB"
page "firemni in en-gb: search" "/search?q=contact"
grep -q 'href="/contact"' "$WORK/page.html" || fail "en-gb: search does not find the Contact page"
page "en-gb: admin dashboard" "/admin.php" 200 "$JAR"
grep -q '<html lang="en"' "$WORK/page.html" || fail "en-gb: the admin of a British English site is not English"
sql "UPDATE ka_nastaveni SET hodnota = 'en' WHERE promenna = 'site_language'"; rm -rf "$WORK/web/storage/cache/stranky"
# 3.5 (UXA-06): an English install uses English names and neutral examples – the home page slug, the news address, the
# examples in the forms; it claims no country nobody set
HOMESLUG=$(sql "SELECT seo_link FROM ka_stranky WHERE ids = (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'home_page')")
[ "$HOMESLUG" = home ] && [ "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/home")" = "301 $B/" ] || fail "English install: the home page slug is $HOMESLUG (expected home, and /home → /)"
curl -s -o "$WORK/page.html" "$B/"; grep -q '"addressCountry"' "$WORK/page.html" && fail "English install: the structured data claim a country nobody set"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=pages&action=new"; grep -q 'e.g. about-us' "$WORK/page.html" || fail "English admin: the URL example of a new page is not English"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=extensions"; grep -q 'the /news listing' "$WORK/page.html" && ! grep -q '/novinky' "$WORK/page.html" || fail "English admin: Features do not name the site's news address"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=business"; grep -qE 'CZ12345678|\+420|Mapy\.cz|CZ, SK' "$WORK/page.html" && fail "English admin: Czech-only examples in the company details"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=enquiries"; grep -q 'practice in CZ' "$WORK/page.html" && fail "English admin: the retention hint assumes the Czech Republic"
# 3.23 (C12, C8): the tabs that left General and the console tab under its English name
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=settings&tab=console"; grep -q 'aria-current="page">Reporting to a console<' "$WORK/page.html" || fail "English admin: the console tab is not called Reporting to a console"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=settings&tab=general"; grep -q '>Languages</a>' "$WORK/page.html" && grep -q '>Security</a>' "$WORK/page.html" && grep -q '>Agency</a>' "$WORK/page.html" && grep -q 'Sharing and social networks' "$WORK/page.html" \
  || fail "English admin: Settings has no Languages, Security or Agency tab, or General no Sharing and social networks"
# 3.23.1 (N-C6, N-C7, N-C11, N-C12, N-C15, C4): the swept texts in English – menu paths as links, no stale path, the guide of the signature tab
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=settings&tab=general"
grep -q 'The result is in <a href="/admin.php?module=broken_links">Site care → Addresses → Broken links</a>.' "$WORK/page.html" && grep -q 'News has its own address, set in News URL below.' "$WORK/page.html" \
  && grep -q '<select id="zalozka-vyber" name="tab" data-odeslat-pri-zmene>' "$WORK/page.html" && ! grep -q 'News → Broken links\|News is always at' "$WORK/page.html" \
  || fail "English admin: General still points to News → Broken links, says news is always at one address, or has no tab select for phones"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=settings&tab=cookies"; grep -q '(<a href="/admin.php?module=stats">Statistics → Campaigns</a>)' "$WORK/page.html" || fail "English admin: the lead attribution hint does not link Statistics → Campaigns"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=schedules"; grep -q '<a href="/admin.php?action=account&amp;tab=claude">My account → Claude connection</a>' "$WORK/page.html" || fail "English admin: Scheduled runs do not link My account → Claude connection"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=schedules&action=edit"; grep -q '>Ask Claude requests<' "$WORK/page.html" && ! grep -q 'Requests from staff' "$WORK/page.html" || fail "English admin: the scheduled task is still called Requests from staff"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=claude_settings"; grep -q 'Settings and connections' "$WORK/page.html" && fail "English admin: the Claude hub tab is still Settings and connections"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?action=account&tab=signature"; grep -q 'href="https://kaletacms.com/guide/email#your-e-mail-signature"' "$WORK/page.html" || fail "English admin: How to use this on My e-mail signature does not open the signature guide"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=pages&status=draft"; grep -q 'Try another tab.' "$WORK/page.html" && ! grep -q 'or language' "$WORK/page.html" || fail "English admin: the empty Pages filter of a one-language site mentions languages"
TM=$(sql "INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES (NOW(), 'Contact', 'happy@example.com', '[]', 2); SELECT LAST_INSERT_ID();")
page "a resolved enquiry with the testimonial request" "/admin.php?module=enquiries&action=detail&id=$TM" 200 "$JAR"
grep -q '<summary>Ask the customer for a testimonial</summary>' "$WORK/page.html" && grep -q 'Was the customer happy? Send them a link where they can write a few words about you for your website. Nothing is published until you publish it.' "$WORK/page.html" \
  || fail "English admin: a resolved enquiry does not offer Ask the customer for a testimonial with its sentence"
sql "DELETE FROM ka_poptavky WHERE idp = $TM"
# 3.38: Quotes → Internal prices and Settings in English (the feature switched on for these two screens only)
Q338_EXT=$(sql "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
sql "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '$([ -z "$Q338_EXT" ] && echo 'novinky,poptavky,statistika,presmerovani,claude' || echo "$Q338_EXT"),quotes')"
page "3.38: Quotes – Internal prices" "/admin.php?module=quotes&action=prices" 200 "$JAR"; grep -q 'data-prices-grid' "$WORK/page.html" || fail "English admin: Internal prices has no grid"
page "3.38: Quotes – Settings" "/admin.php?module=quotes&action=settings" 200 "$JAR"
page "3.45: Quotes – the list with its first steps" "/admin.php?module=quotes" 200 "$JAR"
page "3.45: Quotes – Price list set-up" "/admin.php?module=quotes&action=setup" 200 "$JAR"; grep -q 'id="price-collections"' "$WORK/page.html" || fail "English admin: Price list set-up has no collections form"
sql "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '$Q338_EXT'); DELETE FROM ka_nastaveni WHERE promenna = 'extensions' AND hodnota = ''"
# 3.42: Internal files in English – the empty state, a folder with a file, the file's detail and the folder form
page "3.42: Internal files – empty" "/admin.php?module=internal_files" 200 "$JAR"
I342_FOLDER=$(sql "INSERT INTO ka_internal_folders (name, audience, roles, created_at, updated_at) VALUES ('Handbooks I342', 'all', '', NOW(), NOW()); SELECT LAST_INSERT_ID();")
I342_FILE=$(sql "INSERT INTO ka_internal_files (folder_id, name, description, tags, status, extension, size, version, created_at, updated_at) VALUES ($I342_FOLDER, 'Handbook I342.pdf', 'For everyone', 'HR', 'draft', 'pdf', 1024, 1, NOW(), NOW()); SELECT LAST_INSERT_ID();")
sql "INSERT INTO ka_internal_file_versions (file_id, version, path, original_name, extension, size, uploaded_at) VALUES ($I342_FILE, 1, '2026/01/$(printf '0%.0s' $(seq 1 32)).bin', 'Handbook I342.pdf', 'pdf', 1024, NOW())"
page "3.42: Internal files – a folder" "/admin.php?module=internal_files&folder=$I342_FOLDER" 200 "$JAR"
page "3.42: Internal files – a file" "/admin.php?module=internal_files&action=file&id=$I342_FILE" 200 "$JAR"
page "3.42: Internal files – the folder form" "/admin.php?module=internal_files&action=folder&id=$I342_FOLDER" 200 "$JAR"
I347_FILE=$(sql "INSERT INTO ka_internal_files (folder_id, name, description, tags, status, extension, size, version, created_at, updated_at) VALUES ($I342_FOLDER, 'Logo I347.png', '', '', 'ready', 'png', 2048, 1, NOW(), NOW()); SELECT LAST_INSERT_ID();")
page "3.47: Internal files – an image with its preview" "/admin.php?module=internal_files&action=file&id=$I347_FILE" 200 "$JAR"; grep -q 'data-internal-preview' "$WORK/page.html" || fail "English admin: an image file offers no Preview"
page "3.47: Internal files – All folders with the upload of several files" "/admin.php?module=internal_files" 200 "$JAR"; grep -q '<summary class="tl">Upload files</summary>' "$WORK/page.html" || fail "English admin: Internal files has no Upload files"
sql "DELETE FROM ka_internal_files WHERE id = $I347_FILE"
sql "DELETE FROM ka_internal_file_versions WHERE file_id = $I342_FILE; DELETE FROM ka_internal_files WHERE id = $I342_FILE; DELETE FROM ka_internal_folders WHERE id = $I342_FOLDER"
# 3.47 B: Applications in English – the list, the detail on the record template, the board of all positions, the settings with the move link
A347_EXT=$(sql "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
sql "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '$([ -z "$A347_EXT" ] && echo 'novinky,poptavky,statistika,presmerovani,claude' || echo "$A347_EXT"),applications')"
A347_APP=$(sql "INSERT INTO ka_applications (received_at, job_item_id, job_title, form, name, email, data, status, status_at, last_activity_at) VALUES (NOW(), 9347, 'Welder E347', 'Job application', 'Erin E347', 'erin-e347@example.com', '[]', 'rejected', NOW(), NOW()); SELECT LAST_INSERT_ID();")
page "3.47: Applications – the list" "/admin.php?module=applications&status=" 200 "$JAR"
page "3.47: Applications – the detail" "/admin.php?module=applications&action=detail&id=$A347_APP" 200 "$JAR"; grep -q '<h2 id="uchazec-handling">Handling</h2>' "$WORK/page.html" || fail "English admin: the application has no Handling panel"
page "3.47: Applications – the board of all positions" "/admin.php?module=applications&action=board&job=all" 200 "$JAR"; grep -q '>All positions</option>' "$WORK/page.html" || fail "English admin: the board has no All positions"
page "3.47: Applications – settings with the move by form" "/admin.php?module=applications&action=settings" 200 "$JAR"; grep -q 'Move enquiries of a form' "$WORK/page.html" || fail "English admin: the settings do not link the move by form"
page "3.47: Applications – the move by form" "/admin.php?module=applications&action=move" 200 "$JAR"
sql "DELETE FROM ka_applications WHERE id = $A347_APP; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '$A347_EXT'); DELETE FROM ka_nastaveni WHERE promenna = 'extensions' AND hodnota = ''"
for u in "module=newsletters" "module=appearance"; do curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?$u"; grep -q 'design system' "$WORK/page.html" && fail "English admin: $u still says design system"; done
NEWS=$(sql "SELECT idc FROM ka_novinky LIMIT 1")
# 3.26: the Notifications screen with something on it – a mention with a quote, an assignment, a review date, a place that is gone
sql "INSERT INTO ka_notifications (user_id, kind, target, actor_name, excerpt, created_at) SELECT idu, k.kind, k.target, 'Wendy', k.excerpt, '$(date '+%Y-%m-%d %H:%M:%S')' FROM ka_uzivatele
  JOIN (SELECT 'mention' AS kind, 'page:1' AS target, 'Please check the prices' AS excerpt UNION SELECT 'assigned', 'page:1', '' UNION SELECT 'review_due', 'page:1', '' UNION SELECT 'comment', 'enquiry:999999', 'Gone') k WHERE user = 'admin'"
ADMIN_SCREENS=("" "module=pages" "module=pages&action=new" "module=pages&action=builder&id=1" "module=enquiries" "module=parts" "module=parts&action=builder&type=hlavicka&language=" \
  "module=components" "module=collections" "module=collections&action=new" "module=news" "module=news&action=new" "module=news&action=edit&id=$NEWS" "module=categories" "module=categories&action=new" \
  "module=tags" "module=media" "module=stats" "module=appearance" "module=menu" "module=users" "module=users&action=new" "module=roles" "module=roles&action=new" "module=redirects" \
  "module=changelog" "module=transfer" "module=extensions" "module=claude_settings" "module=addons" "module=subscribers" "module=newsletters" "module=newsletters&action=new" "module=parts&action=templates&type=hlavicka" "module=parts&action=templates&type=paticka" "action=account" "action=account&tab=absence" "action=account&tab=security" "action=account&tab=claude" "action=account&tab=colleagues&view=departments" "action=inbox" "module=settings&tab=general" "module=business" "module=settings&tab=seo" \
  "module=settings&tab=analytics" "module=settings&tab=cookies" "module=settings&tab=mail" "module=settings&tab=backups" "module=status" \
  "module=settings&tab=languages" "module=settings&tab=security" "module=settings&tab=firewall" "module=settings&tab=agency" "module=settings&tab=console" \
  "module=popups" "module=popups&action=new" "module=notebook" "module=notebook&action=edit" "module=requests" "module=requests&action=new" "module=schedules" "module=schedules&action=edit" \
  "module=bookings" "module=bookings&action=new" "module=bookings&action=services&new=1" "module=bookings&action=staff" "module=bookings&action=staff_edit" "module=preorders" "module=preorders&action=print" "module=whistleblowing" \
  "module=contacts" "module=contacts&action=companies" "module=contacts&action=new" "module=contacts&action=company_new" "module=contacts&action=import")
for u in "${ADMIN_SCREENS[@]}"; do
  page "admin.php?$u" "/admin.php?$u" 200 "$JAR"
done
# 2.4: the same screens in the German admin – no Czech either; the menu and the guide link are in German
sql "UPDATE ka_uzivatele SET jazyk = 'de' WHERE user = 'admin'"; GERMAN=1
for u in "${ADMIN_SCREENS[@]}"; do
  page "German admin.php?$u" "/admin.php?$u" 200 "$JAR"
done
grep -q 'Einstellungen' "$WORK/page.html" && grep -q 'So funktioniert es' "$WORK/page.html" || fail "German admin: the settings screen is not in German"
# issue #20: the informal German admin (du) shows the same screens, loads the overlay of the scripts and no longer addresses with Sie
sql "UPDATE ka_uzivatele SET register = 'informal' WHERE user = 'admin'"
for u in "${ADMIN_SCREENS[@]}"; do
  page "German informal admin.php?$u" "/admin.php?$u" 200 "$JAR"
done
grep -q 'admin-de-du.js' "$WORK/page.html" || fail "informal German admin: the script overlay admin-de-du.js is not loaded"
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=settings&tab=mail"
grep -qE '(Geben|Wählen|Tragen|Speichern|Verwenden|Prüfen|Klicken) Sie ' "$WORK/page.html" && fail "informal German admin: a formal imperative (Sie) is still in the mail settings"
sql "UPDATE ka_uzivatele SET jazyk = '', register = '' WHERE user = 'admin'"; GERMAN=

# messages after saving: settings, menu, an upload over the server limit and a news item saved by its author
TOKEN=$(token "$WORK/page.html")
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/page.html" -X POST "$B/admin.php?module=settings&action=save" -d "_csrf=$TOKEN" -d tab=company --data-urlencode "company_name=Acme Ltd" -d company_country=GB
check "message after saving settings" "$WORK/page.html"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/page.html" -X POST "$B/admin.php?module=menu&action=save&location=paticka" -d "_csrf=$TOKEN" --data-urlencode 'polozky=[{"typ":"novinky","text":""}]'
check "message after saving a menu" "$WORK/page.html"
head -c $((3 * 1024 * 1024)) /dev/zero > "$WORK/big.jpg"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/page.html" -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$WORK/big.jpg;type=image/jpeg"
check "message after an upload over the server limit" "$WORK/page.html"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=users&action=save" -d "_csrf=$TOKEN" -d idu=0 -d jmeno=Tom -d user=tom --data-urlencode "password=$PASSWORD" -d admin=0
login "$WORK/jar-tom" tom "$PASSWORD"
curl -s -b "$WORK/jar-tom" -o "$WORK/page.html" "$B/admin.php?module=news&action=new"
check "author: new news item" "$WORK/page.html"
curl -s -L -b "$WORK/jar-tom" -c "$WORK/jar-tom" -o "$WORK/page.html" -X POST "$B/admin.php?module=news&action=save" -d "_csrf=$(token "$WORK/page.html")" -d idc=0 -d titulek=Draft -d tema=1 -d 'uvod=<p>Lead</p>'
check "author: message after saving a news item" "$WORK/page.html"

# pop-ups: a new one from a template (content in the site language), its settings, the list and the message after turning it on
curl -s -b "$JAR" -o "$WORK/page.html" "$B/admin.php?module=popups&action=new"; TOKEN=$(token "$WORK/page.html")
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=popups&action=create" -d "_csrf=$TOKEN" -d vzor=magnet -d nazev=
PP=$(sql "SELECT idpp FROM ka_popupy ORDER BY idpp DESC LIMIT 1")
page "pop-up settings" "/admin.php?module=popups&action=edit&id=$PP" 200 "$JAR"
page "pop-up in the builder" "/admin.php?module=popups&action=builder&id=$PP" 200 "$JAR"
page "pop-up template on the builder canvas" "/_popup/$PP?build=koncept&editor=1" 200 "$JAR"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/page.html" -X POST "$B/admin.php?module=popups&action=toggle" -d "_csrf=$TOKEN" -d "idpp=$PP"
check "message: an unpublished pop-up cannot be turned on" "$WORK/page.html"
page "pop-up list" "/admin.php?module=popups" 200 "$JAR"

# a site without news: the empty list
sql "UPDATE ka_novinky SET visible = 0"; rm -rf "$WORK/web/storage/cache/stranky"
page "firemni: news without news items" /news

[ "$FOUND" = 0 ] && echo "  ok     English installer, public site and admin without Czech ($SCREENS screens)" || { echo "NALEZENO CHYB: $FOUND"; exit 1; }
