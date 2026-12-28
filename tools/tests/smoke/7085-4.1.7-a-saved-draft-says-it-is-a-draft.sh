echo "== 4.1.7: the message after saving says whether visitors see it"
admin_page "module=news&action=new" > /dev/null; TOKEN=$(csrf)
# the message in the language of the administration – the dictionary may not know the English text yet
S7085_LANG=$(grep -o '<html lang="[a-z-]*"' "$WORK/response" | cut -d'"' -f2)
s7085_text() { boot_php 'Kaleta\Core\Language::set("'"$S7085_LANG"'", "admin-"); echo e(t("'"$1"'"));'; }
s7085_save() { curl -s -L -b "$JAR" -c "$JAR" -X POST "$B/admin.php?module=$1&action=save" -d "_csrf=$TOKEN" --data-urlencode "titulek=S7085 $2" --data-urlencode "text=<p>S7085</p>" "${@:3}" \
  | { grep 'class="hlaska hlaska-ok"' || true; } | sed 's/<[^>]*>//g;s/ [0-9]\{1,2\}\. [0-9 .:]*$/ DATE/'; }
S7085_CATEGORY=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7085', 's7085', ''); SELECT LAST_INSERT_ID();")
s7085_news() { s7085_save news "$1" -d idc=0 -d autor=1 -d "tema=$S7085_CATEGORY" "${@:2}"; }
S7085_LATER=$(site_time "+3 days" Y-m-d)T10:00
s7085_is() { case "$2" in "$3"*) echo "  ok     4.1.7: $1";; *) echo "  CHYBA  4.1.7: $1: „$2“, not „$3“"; ERRORS=$((ERRORS+1));; esac; }
S7085_ON=$(s7085_text 'Saved. It will appear on the site on %s.'); S7085_ON=${S7085_ON%%%s*}
s7085_is "a news item saved as a draft" "$(s7085_news draft -d stav=koncept)" "$(s7085_text 'Saved as a draft – visitors do not see it yet.')"
s7085_is "a news item scheduled for later" "$(s7085_news later -d stav=vydany -d "datum=$S7085_LATER")" "$S7085_ON"
s7085_is "a published news item" "$(s7085_news now -d stav=vydany)" "$(s7085_text 'Saved. The news item is on the site.')"
s7085_is "a hidden page" "$(s7085_save pages hidden -d ids=0 -d seo_link=s7085-hidden)" "$(s7085_text 'Page saved as hidden – visitors do not see it yet.')"
s7085_is "a page that appears later" "$(s7085_save pages later -d ids=0 -d seo_link=s7085-later -d "zverejnit_od=$S7085_LATER")" "$S7085_ON"
s7085_is "a visible page" "$(s7085_save pages shown -d ids=0 -d seo_link=s7085-shown -d zobrazit=1)" "$(s7085_text 'Page saved.')"
sq "DELETE FROM ka_novinky WHERE titulek LIKE 'S7085 %'; DELETE FROM ka_kategorie WHERE nazev = 'S7085'; DELETE FROM ka_stranky WHERE titulek LIKE 'S7085 %'" > /dev/null
