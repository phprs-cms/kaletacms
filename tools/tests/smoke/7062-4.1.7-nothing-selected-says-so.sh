echo "== 4.1.7: an action on the selected rows with nothing ticked says so"
S7062_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
s7062() { # s7062 <module> <action> <fields…>: posts it with no row ticked → where it leads|the red message
  local module="$1" action="$2" to; shift 2
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=$module"
  to=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=$module&action=$action" -d "_csrf=$(csrf)" "$@")
  echo "${to#"$B"/admin.php?}|$(curl -s -b "$JAR" -c "$JAR" "$to" | grep -o 'hlaska-chyba[^>]*>[^<]*' | sed 's/.*>//')"
}
S7062_TEXT=$(php -r 'echo (require $argv[1])["Nothing is selected. Tick the box of at least one item first."] ?? "Nothing is selected. Tick the box of at least one item first.";' "$ROOT/system/jazyky/admin-cs.php")
S7062_IDK=$(sq "SELECT MIN(idk) FROM ka_kolekce")
if [ -z "$S7062_IDK" ] || [ "$S7062_IDK" = NULL ]; then sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7062', 's7062', '[]', 1)" > /dev/null; S7062_IDK=$(sq "SELECT MIN(idk) FROM ka_kolekce"); fi
expect "4.1.7: News – Apply" "$(s7062 news bulk -d provest=vydat)" "module=news|$S7062_TEXT"
expect "4.1.7: News – Move to trash without a row" "$(s7062 news delete)" "module=news|$S7062_TEXT"
expect "4.1.7: News – the trash: Restore and Delete permanently" "$(s7062 news restore)|$(s7062 news delete_permanently)" "module=news&status=kos|$S7062_TEXT|module=news&status=kos|$S7062_TEXT"
expect "4.1.7: Pages" "$(s7062 pages bulk -d provest=zobrazit)" "module=pages|$S7062_TEXT"
expect "4.1.7: Enquiries" "$(s7062 enquiries bulk -d provest=vyrizeno)" "module=enquiries|$S7062_TEXT"
expect "4.1.7: Media and its clean-up" "$(s7062 media bulk -d provest=smaz)|$(s7062 media bulk -d provest=smaz -d zpet=cleanup)" "module=media|$S7062_TEXT|module=media&action=cleanup|$S7062_TEXT"
expect "4.1.7: collection items" "$(s7062 collections bulk_items -d "idk=$S7062_IDK" -d provest=zobrazit)" "module=collections&action=items&id=$S7062_IDK|$S7062_TEXT"
expect "4.1.7: … and the change log has no row" "$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $S7062_LOG")" "0"
sq "DELETE FROM ka_kolekce WHERE seo_link = 's7062'" > /dev/null
