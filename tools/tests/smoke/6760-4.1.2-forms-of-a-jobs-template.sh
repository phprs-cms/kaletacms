echo "== 4.1.2 (N172): a component placed in the item template of a jobs collection – its form takes applications, so its recipients and its removal need Applications"
R6760_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +applications
R6760_NOW=$(site_time); R6760_TOKEN="kaleta_$(openssl rand -hex 24)"; R6760_ADMIN_TOKEN="kaleta_$(openssl rand -hex 24)"
R6760_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('r6760-editor', 'x', 'Editor R6760', 'editor-r6760@example.com', 'en', 1, '$R6760_NOW', '$R6760_NOW', 0, 'off')" > /dev/null
R6760_ED=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'r6760-editor'")
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($R6760_ED, 'appearance_area'), ($R6760_ED, 'collections');
  INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) VALUES ($R6760_ED, 'r6760 editor', 'full', 'all', SHA2('$R6760_TOKEN', 256), '$R6760_NOW'), ($R6760_ADMIN, 'r6760 admin', 'full', 'all', SHA2('$R6760_ADMIN_TOKEN', 256), '$R6760_NOW')" > /dev/null
r6760_form() { printf '{"v":1,"deti":[{"id":"%s","typ":"formular","obsah":{"nazev":"Apply","prijemce":"%s","pole":[{"typ":"email","popisek":"E-mail"},{"typ":"soubor","popisek":"CV"}]}}]}' "$1" "$2"; }
r6760_component() { sq "INSERT INTO ka_komponenty (nazev, vlastnosti, stavba) VALUES ('r6760-$1', '[]', '$2'); SELECT LAST_INSERT_ID();"; }
r6760_to() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba, '\$.deti[0].obsah.prijemce')) FROM ka_komponenty WHERE idm = $1"; }
R6760_INNER=$(r6760_component inner "$(r6760_form f6760 hr@example.com)")
R6760_OUTER=$(r6760_component outer "{\"v\":1,\"deti\":[{\"id\":\"k6760\",\"typ\":\"komponenta\",\"obsah\":{\"komponenta\":\"$R6760_INNER\"}}]}")
R6760_OTHER=$(r6760_component other "$(r6760_form f6761 office@example.com)")
R6760_JOBS=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, detail, pole, preset, stavba) VALUES ('R6760 jobs', 'r6760-jobs', 1, '[]', 'jobs', '{\"v\":1,\"deti\":[{\"id\":\"p6760\",\"typ\":\"komponenta\",\"obsah\":{\"komponenta\":\"$R6760_OUTER\"}}]}'); SELECT LAST_INSERT_ID();")

# the editor's connection: the draft keeps the recipients, also through the outer component; elsewhere a form changes freely
R6760_SAVED=$(mcp_result "$R6760_TOKEN" save_build "{\"component\":$R6760_INNER,\"publish\":true,\"build\":$(r6760_form f6760 someone@example.org)}")
expect "4.1.2 N172: an editor without Applications cannot give the form other recipients (said why) – it is nested in what the jobs template places" \
  "$(printf '%s' "$R6760_SAVED" | grep -c 'change the recipients of a job application form')|$(r6760_to "$R6760_INNER")" "1|hr@example.com"
mcp_result "$R6760_TOKEN" save_build "{\"component\":$R6760_OTHER,\"publish\":true,\"build\":$(r6760_form f6761 sales@example.com)}" > /dev/null
expect "4.1.2 N172: a form in a component the template does not place changes freely" "$(r6760_to "$R6760_OTHER")" "sales@example.com"
# a draft that got the recipients another way (written before the component was placed) is refused at the publish
sq "UPDATE ka_komponenty SET stavba_koncept = '$(r6760_form f6760 someone@example.org)' WHERE idm = $R6760_INNER" > /dev/null
expect "4.1.2 N172: nor publish a draft with other recipients" \
  "$(mcp_result "$R6760_TOKEN" publish_build "{\"component\":$R6760_INNER}" | grep -c 'change the recipients of a job application form')|$(r6760_to "$R6760_INNER")" "1|hr@example.com"
sq "UPDATE ka_komponenty SET stavba_koncept = NULL WHERE idm = $R6760_INNER" > /dev/null
R6760_SWAP=$(mcp_result "$R6760_TOKEN" save_build "{\"component\":$R6760_OUTER,\"publish\":true,\"build\":{\"v\":1,\"deti\":[{\"id\":\"k6760\",\"typ\":\"komponenta\",\"obsah\":{\"komponenta\":\"$R6760_OTHER\"}}]}}")
expect "4.1.2 N172: nor swap the component with the form for another one" \
  "$(printf '%s' "$R6760_SWAP" | grep -c 'change the recipients of a job application form')|$(sq "SELECT stavba LIKE '%\"$R6760_INNER\"%' FROM ka_komponenty WHERE idm = $R6760_OUTER")" "1|1"
expect "4.1.2 N172: nor delete it – the inner and the outer component stay; the one placed nowhere is deleted" \
  "$(mcp_result "$R6760_TOKEN" delete_component "{\"id\":$R6760_INNER}" | grep -c 'can remove a job application form')|$(mcp_result "$R6760_TOKEN" delete_component "{\"id\":$R6760_OUTER}" | grep -c 'can remove a job application form')|$(mcp_result "$R6760_TOKEN" delete_component "{\"id\":$R6760_OTHER}" | grep -c '"deleted"')|$(sq "SELECT COUNT(*) FROM ka_komponenty WHERE nazev LIKE 'r6760-%'")" "1|1|1|2"

# a component nobody has published yet: the site shows its draft, so the draft holds the live application form
R6760_FRESH=$(sq "INSERT INTO ka_komponenty (nazev, vlastnosti, stavba, stavba_koncept) VALUES ('r6760-fresh', '[]', NULL, '$(r6760_form f6762 hr@example.com)'); SELECT LAST_INSERT_ID();")
sq "UPDATE ka_kolekce SET stavba = JSON_ARRAY_APPEND(stavba, '\$.deti', JSON_OBJECT('id', 'p6762', 'typ', 'komponenta', 'obsah', JSON_OBJECT('komponenta', '$R6760_FRESH'))) WHERE idk = $R6760_JOBS" > /dev/null
R6760_GONE=$(mcp_result "$R6760_TOKEN" delete_component "{\"id\":$R6760_FRESH}" | grep -c 'can remove a job application form' || true)
mcp_result "$R6760_TOKEN" publish_build "{\"component\":$R6760_FRESH}" > /dev/null
expect "4.1.2 N172: a never published component cannot be deleted either; publishing it unchanged passes" "$R6760_GONE|$(r6760_to "$R6760_FRESH")" "1|hr@example.com"
sq "DELETE FROM ka_stavba_revize WHERE cast = 'komponenta:${R6760_FRESH:-0}'; DELETE FROM ka_komponenty WHERE idm = ${R6760_FRESH:-0}" > /dev/null

# with the feature off the form sends an ordinary enquiry; with the section (an administrator) nothing is locked
features -applications
mcp_result "$R6760_TOKEN" save_build "{\"component\":$R6760_INNER,\"publish\":true,\"build\":$(r6760_form f6760 office@example.com)}" > /dev/null
expect "4.1.2 N172: with Job applications off the form sends enquiries and the editor changes it" "$(r6760_to "$R6760_INNER")" "office@example.com"
features +applications
mcp_result "$R6760_ADMIN_TOKEN" save_build "{\"component\":$R6760_INNER,\"publish\":true,\"build\":$(r6760_form f6760 people@example.com)}" > /dev/null
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($R6760_ED, 'applications')" > /dev/null
R6760_BY_ADMIN=$(r6760_to "$R6760_INNER")
mcp_result "$R6760_TOKEN" save_build "{\"component\":$R6760_INNER,\"publish\":true,\"build\":$(r6760_form f6760 jobs@example.com)}" > /dev/null
expect "4.1.2 N172: an administrator and an editor with Applications change the recipients" "$R6760_BY_ADMIN|$(r6760_to "$R6760_INNER")" "people@example.com|jobs@example.com"

sq "DELETE FROM ka_kolekce WHERE idk = ${R6760_JOBS:-0}; DELETE FROM ka_komponenty WHERE nazev LIKE 'r6760-%'; DELETE FROM ka_stavba_revize WHERE cast IN ('komponenta:${R6760_INNER:-0}', 'komponenta:${R6760_OUTER:-0}', 'komponenta:${R6760_OTHER:-0}');
  DELETE FROM ka_api_tokeny WHERE nazev LIKE 'r6760 %'; DELETE FROM ka_uzivatele_prava WHERE fk_id_user = ${R6760_ED:-0}; DELETE FROM ka_uzivatele WHERE user = 'r6760-editor'" > /dev/null
features --exact "$R6760_EXT"
