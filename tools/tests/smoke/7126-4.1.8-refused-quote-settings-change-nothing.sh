echo "== 4.1.8: refused settings of quotes change nothing"
T7126_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +quotes
t7126_stored() { sq "SELECT IFNULL(GROUP_CONCAT(promenna, '=', hodnota ORDER BY promenna), '-') FROM ka_nastaveni WHERE promenna LIKE 'quote\\_%'"; }
t7126_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=settings"; curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=settings_save" -d "_csrf=$(csrf)" "$@"; grep -c 'hlaska-chyba' "$WORK/response" || true; }
T7126_BEFORE=$(t7126_stored)
expect "4.1.8: a typo in the list of rates or in the discount stores neither the VAT rate nor the discount" \
  "$(t7126_post -d quote_vat_rate=15 -d quote_max_discount=33 -d quote_vat_rates=abc)|$(t7126_post -d quote_vat_rate=15 -d quote_max_discount=xx -d quote_vat_rates=21)|$([ "$(t7126_stored)" = "$T7126_BEFORE" ] && echo same)" "1|1|same"
setting extensions "$T7126_EXT"
