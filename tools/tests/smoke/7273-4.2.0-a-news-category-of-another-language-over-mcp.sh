echo "== 4.2.0: a news category of another language version over MCP, and news that never land in the wrong language"
S7273_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7273_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky +novinky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'en')" > /dev/null
S7273_NEWS=$(sq "SELECT COALESCE(MAX(idc), 0) FROM ka_novinky")
s7273() { mcp "$1" "$2" > "$WORK/response"; response_value "${@:3}"; }
S7273_CS=$(s7273 create_category '{"name":"S7273 same"}' id)
S7273_EN=$(s7273 create_category "{\"name\":\"S7273 same\",\"language\":\"en\",\"translation_of\":$S7273_CS}" id)
expect "4.2.0: create_category takes language and translation_of and reports neither as unknown" "$(response_value language)|$(response_value unknown_parameters)|$(sq "SELECT CONCAT_WS('|', jazyk, preklad_z = $S7273_CS, seo_link) FROM ka_kategorie WHERE idt = ${S7273_EN:-0}")" "en|null|en|1|s7273-same"
expect "4.2.0: a language that is not switched on is an error, nothing is saved" "$(s7273 create_category '{"name":"S7273 xx","language":"xx"}' id | grep -c 'is not switched on')|$(sq "SELECT COUNT(*) FROM ka_kategorie WHERE nazev = 'S7273 xx'")" "1|0"
expect "4.2.0: translation_of must be a category of the default language" "$(s7273 create_category "{\"name\":\"S7273 bad\",\"language\":\"en\",\"translation_of\":$S7273_EN}" id | grep -c 'in the default language')|$(sq "SELECT COUNT(*) FROM ka_kategorie WHERE nazev = 'S7273 bad'")" "1|0"
S7273_A=$(s7273 create_news '{"title":"S7273 in English","category":"s7273-same","language":"en","publish":true}' id)
expect "4.2.0: create_news with the language finds the category of that language behind a shared address; it is on /en/ only" \
  "$(sq "SELECT CONCAT_WS('|', jazyk, tema = $S7273_EN) FROM ka_novinky WHERE idc = ${S7273_A:-0}")|$(curl -s "$B/en/news" | grep -c 'S7273 in English' | sed 's/^[1-9].*/yes/')|$(curl -s "$B/novinky" | grep -c 'S7273 in English' || true)" "en|1|yes|0"
S7273_ONLY=$(s7273 create_category '{"name":"S7273 only"}' id)
expect "4.2.0: a language the category does not have is refused and says what to do; nothing is saved" "$(s7273 create_news '{"title":"S7273 wrong","category":"s7273-only","language":"en","publish":true}' id | grep -c 'create_category with language')|$(sq "SELECT COUNT(*) FROM ka_novinky WHERE titulek = 'S7273 wrong'")" "1|0"
S7273_B=$(s7273 create_news '{"title":"S7273 moves","category":"s7273-only"}' id)
expect "4.2.0: without a language, or with the one it has, news are saved as before" "$(sq "SELECT CONCAT('[', jazyk, ']') FROM ka_novinky WHERE idc = ${S7273_B:-0}")|$(s7273 update_news "{\"id\":${S7273_B:-0},\"language\":\"$(sq "SELECT COALESCE(MAX(hodnota), 'cs') FROM ka_nastaveni WHERE promenna = 'site_language'")\"}" id)" "[]|$S7273_B"
s7273 create_news '{"title":"S7273 spelled","category":"s7273-same","language":"EN-us"}' id > /dev/null
S7273_UP=$(sq "SELECT UPPER(COALESCE(MAX(hodnota), 'cs')) FROM ka_nastaveni WHERE promenna = 'site_language'")
S7273_ID=$(s7273 update_news "{\"id\":${S7273_B:-0},\"language\":\"$S7273_UP\"}" id)
expect "4.2.0 review: another spelling of a language the site has is that language" "$(sq "SELECT jazyk FROM ka_novinky WHERE titulek = 'S7273 spelled'")|$S7273_ID" "en|$S7273_B"
s7273 update_category "{\"id\":$S7273_ONLY,\"language\":\"en\",\"translation_of\":$S7273_CS}" id > /dev/null
expect "4.2.0: update_category moves the category with its news to the language version" "$(response_value language)|$(response_value translation_of)|$(sq "SELECT jazyk FROM ka_novinky WHERE idc = ${S7273_B:-0}")" "en|$S7273_CS|en"
s7273 update_category "{\"id\":$S7273_ONLY,\"name\":\"S7273 renamed\"}" id > /dev/null
expect "4.2.0: a change without a language keeps it" "$(response_value language)|$(response_value translation_of)|$(response_value slug)" "en|$S7273_CS|s7273-only"
S7273_C=$(s7273 create_news '{"title":"S7273 moves","category":"s7273 same"}' id)
sq "UPDATE ka_novinky SET seo_link = 's7273-moves' WHERE idc IN (${S7273_B:-0}, ${S7273_C:-0})"
expect "4.2.0: a move that would give two news items one address is refused like in the administration" "$(s7273 update_category "{\"id\":$S7273_ONLY,\"language\":\"\"}" id | grep -c 'same address as a news item')|$(sq "SELECT jazyk FROM ka_kategorie WHERE idt = $S7273_ONLY")" "1|en"
sq "DELETE FROM ka_novinky WHERE idc > $S7273_NEWS; DELETE FROM ka_kategorie WHERE nazev LIKE 'S7273%'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7273_LANGS')" > /dev/null
features --exact "$S7273_FEATURES"
