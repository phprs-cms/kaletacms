echo "== 4.0.5 web-01, web-10: the toolbar colour of a page follows the dark mode, its tags stand before the head script; the photo label reaches the script in the language of the site"
R6220_KEYS="'dark_mode', 'theme_switcher'"
sq "DROP TABLE IF EXISTS ka_r6220; CREATE TABLE ka_r6220 AS SELECT * FROM ka_nastaveni WHERE promenna IN ($R6220_KEYS)" > /dev/null
# r6220_page <dark_mode> <switcher>: the tags of the home page in order (light|dark|- = media, + = carries both colours), S = the head script
r6220_page() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('dark_mode', '$1'), ('theme_switcher', '$2')" > /dev/null; rm -f "$WORK"/web/storage/cache/stranky/*.html
  curl -s -o "$WORK/r6220" "$B/"
  php -r '$html = (string) file_get_contents($argv[1]); preg_match_all("/<meta name=\"theme-color\" content=\"(#[0-9a-f]{6})\"(?: media=\"\(prefers-color-scheme: (light|dark)\)\")?( data-tema-barvy=\"[^\"]+\")?>|<script[^>]*>try\{var t=localStorage/", $html, $m, PREG_SET_ORDER);
    preg_match("/:root \{.*?--ka-barva-pozadi: (#[0-9a-f]{6})/s", $html, $light); preg_match("/:root\[data-tmavy\]\[data-tema=\"tmavy\"\] \{.*?--ka-barva-pozadi: (#[0-9a-f]{6})/s", $html, $dark);
    echo implode(" ", array_map(fn (array $t): string => !isset($t[1]) ? "S" : (($t[2] ?? "") ?: "-") . "=" . ($t[1] === $light[1] ? "L" : ($t[1] === $dark[1] ? "D" : "?")) . (isset($t[3]) ? "+" : ""), $m));' "$WORK/r6220"; }
r6220_is() { [ "$2" = "$3" ] && echo "  ok     4.0.5: $1" || { echo "  CHYBA  4.0.5: $1: $2 (expected $3)"; ERRORS=$((ERRORS+1)); }; }
r6220_is "without a dark mode one light tag" "$(r6220_page vypnuto 1)" "-=L"
r6220_is "by the device a tag for each scheme" "$(r6220_page auto 0)" "light=L dark=D"
r6220_is "always dark: one dark tag" "$(r6220_page tmavy 0)" "-=D"
R6220_DARK="$(awk '/^:root\[data-tmavy\]\[data-tema="tmavy"\] \{/{on=1} on && /--ka-barva-pozadi:/{print $2; exit}' "$WORK/r6220" | tr -d ';')"
R6220_MANIFEST="$(curl -s "$B/manifest.webmanifest" | php -r '$m = json_decode((string) stream_get_contents(STDIN), true); echo $m["theme_color"] . " " . $m["background_color"];')"
r6220_is "the manifest of a site that is always dark has the dark colour" "$R6220_MANIFEST" "$R6220_DARK $R6220_DARK"
r6220_is "with the switcher both tags stand before the head script, once" "$(r6220_page auto 1)" "light=L+ dark=D+ S"
r6220_is "with the switcher on a site that is always dark both start dark" "$(r6220_page tmavy 1)" "light=D+ dark=D+ S"
grep -o 'data-texty="[^"]*"' "$WORK/r6220" | grep -q 'Enlarge photo: %s&quot;:&quot;Zvětšit fotku: %s' && echo "  ok     4.0.5: the photo label is in the texts of the script in Czech" || { echo "  CHYBA  4.0.5: no Czech photo label in data-texty"; ERRORS=$((ERRORS+1)); }
sq "DELETE FROM ka_nastaveni WHERE promenna IN ($R6220_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_r6220; DROP TABLE ka_r6220" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html "$WORK/r6220"
