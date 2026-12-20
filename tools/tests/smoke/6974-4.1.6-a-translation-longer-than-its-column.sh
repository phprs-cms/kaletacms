echo "== 4.1.6: a translation longer than the original fits its fields"
S6974_AI=$((PORT + 14)); mkdir -p "$WORK/ai6974" # a fake model: every piece comes back 20 % longer
cat > "$WORK/ai6974/index.php" <<'PHP'
<?php
$sent = json_decode(file_get_contents('php://input'), true)['messages'][0]['content'] ?? '';
$pieces = preg_match('#<useky>\s*(.*?)\s*</useky>#s', $sent, $m) ? json_decode($m[1], true) : [];
header('Content-Type: application/json');
echo json_encode(['content' => [['type' => 'text', 'text' => json_encode(['preklady' => array_map(fn ($p) => $p . str_repeat('x', (int) ceil(mb_strlen($p) / 5)), $pieces)])]]]);
PHP
(cd "$WORK/ai6974" && exec php -S "127.0.0.1:$S6974_AI" > /dev/null 2>&1) & S6974_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$S6974_AI/" && break; sleep 0.2; done
cp "$WORK/web/config.php" "$WORK/config6974.bak"; sed -i.tmp "1s|<?php|<?php define('KALETA_AI_URL', 'http://127.0.0.1:$S6974_AI/');|" "$WORK/web/config.php"; rm -f "$WORK/web/config.php.tmp"; sleep 3 # OPcache revalidates after 2 s
S6974_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); S6974_LANGS=$(setting_stored additional_languages)
setting ai_key test-key-for-the-fake-provider; setting ai_provider anthropic; setting additional_languages en; features +asistent +jazyky
sq "INSERT INTO ka_kategorie (nazev, seo_link, jazyk, popis) VALUES ('S6974 cs', 's6974-cs', '', ''), ('S6974 en', 's6974-en', 'en', '')" > /dev/null
S6974_ID=$(sq "INSERT INTO ka_novinky (titulek, seo_link, tema, autor, datum, visible, jazyk, uvod, text, seo_titulek, seo_popis, t_slova) SELECT 'S6974 news', 's6974-news', idt, 1, NOW(), 0, '', '<p>Intro</p>', '<p>Body</p>', REPEAT('t', 250), REPEAT('p', 290), REPEAT('k', 480) FROM ka_kategorie WHERE seo_link = 's6974-cs'; SELECT LAST_INSERT_ID()")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=news&action=edit&id=$S6974_ID"
S6974_HTTP=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=news&action=translate" -d "_csrf=$(csrf)" -d "idc=$S6974_ID" -d prelozit_do=en)
expect "4.1.6: the draft is created, the search title, the search description and the keywords cut to what their fields hold" \
  "$S6974_HTTP|$(sq "SELECT CONCAT_WS('|', CHAR_LENGTH(seo_titulek), CHAR_LENGTH(seo_popis), CHAR_LENGTH(t_slova), visible) FROM ka_novinky WHERE preklad_z = $S6974_ID")" "302|255|320|500|0"
cp "$WORK/config6974.bak" "$WORK/web/config.php"; kill "$S6974_PID" 2>/dev/null || true
sq "DELETE FROM ka_novinky WHERE idc = $S6974_ID OR preklad_z = $S6974_ID; DELETE FROM ka_kategorie WHERE seo_link LIKE 's6974-%'; DELETE FROM ka_nastaveni WHERE promenna = 'ai_key'" > /dev/null
setting additional_languages "$S6974_LANGS"; features --exact "$S6974_EXT"; sleep 3
