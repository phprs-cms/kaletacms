echo "== 4.1.7: save_classes takes the background shorthand and the site's own full media address"
S7004_SITE=$(setting_stored site_url); S7004_SITE=${S7004_SITE:-$B}
s7004_class() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(styl, '\$.zaklad.obrazek_pozadi')), css FROM ka_tridy WHERE nazev = '$1'" | tr '\t' '|'; }
mcp save_classes "{\"css\":\".band7004 { color: red; background: #123456 url($S7004_SITE/media/2026/12/a.webp) no-repeat center / cover }\"}" > "$WORK/response"; mcp_text
expect "4.1.7: the class holds the image of the site, its colour and layout; nothing is dropped" "$(grep -c dropped "$WORK/text" || true)|$(s7004_class band7004)" \
  "0|/media/2026/12/a.webp|color: red; background-color: #123456; background-repeat: no-repeat; background-position: center; background-size: cover;"
mcp create_page '{"title":"S7004","slug":"s7004"}' > "$WORK/response"; S7004_PAGE=$(mcp_value id)
mcp build_from_html "{\"id\":${S7004_PAGE:-0},\"html\":\"<style>.band7004b { background: url($S7004_SITE/media/2026/12/b.webp) center / cover }</style><section class=\\\"band7004b\\\"><h2>x</h2></section>\"}" > /dev/null
expect "4.1.7: … and so does a <style> in build_from_html" "$(s7004_class band7004b)" "/media/2026/12/b.webp|background-position: center; background-size: cover;"
mcp save_classes '{"css":".band7004c { background: url(https://cdn.example.test/media/a.webp) center }"}' > "$WORK/response"; mcp_text
expect "4.1.7: an image of another site is still left out and reported" "$(grep -c dropped "$WORK/text" || true)|$(s7004_class band7004c)" "1|NULL|"
sq "DELETE FROM ka_tridy WHERE nazev LIKE 'band7004%'; DELETE FROM ka_stranky WHERE ids = ${S7004_PAGE:-0}" > /dev/null
