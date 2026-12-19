echo "== 4.1.2 (N174): a download or a preview of an internal file opened from another site asks first"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=internal_files"; F6772_TOKEN=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=internal_files&action=folder_save" -d "_csrf=$F6772_TOKEN" -d "name=F6772" -d audience=all
F6772_FOLDER=$(sq "SELECT id FROM ka_internal_folders WHERE name = 'F6772'")
for F6772_V in one two; do printf 'Text 6772 version %s\n' "$F6772_V" > "$WORK/f6772-$F6772_V.txt"; done
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=internal_files&action=upload" -F "_csrf=$F6772_TOKEN" -F "folder_id=$F6772_FOLDER" -F "file=@$WORK/f6772-one.txt"
F6772_ID=$(sq "SELECT id FROM ka_internal_files WHERE folder_id = '$F6772_FOLDER'")
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=internal_files&action=replace" -F "_csrf=$F6772_TOKEN" -F "id=$F6772_ID" -F "file=@$WORK/f6772-two.txt"
F6772_LOG=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
f6772_get() { curl -s -b "$JAR" -H "Sec-Fetch-Site: $1" -o "$WORK/response" "$B/admin.php?module=internal_files&id=$F6772_ID&$2"; echo "$(grep -c 'Text 6772' "$WORK/response"):$(grep -o '<form method="post" action="[^"]*module=internal_files[^"]*"' "$WORK/response" | grep -c 'action=download')"; }
f6772_log() { sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $F6772_LOG AND modul = 'internal_files'"; }
expect "4.1.2 N174: from another site a download and a preview answer with a Download button – no content, nothing in the change log" \
  "$(f6772_get cross-site action=download)|$(f6772_get same-site action=download)|$(f6772_get cross-site action=preview)|$(f6772_get same-site action=preview)|$(f6772_log)" "0:1|0:1|0:1|0:1|0"
f6772_get cross-site 'action=download&version=1' > /dev/null
F6772_URL=$({ grep -o '<form method="post" action="[^"]*module=internal_files[^"]*"' "$WORK/response" || true; } | sed 's/.*action="//;s/"$//;s/&amp;/\&/g')
curl -s -b "$JAR" -o "$WORK/response" -X POST "$B$F6772_URL" -d "_csrf=$F6772_TOKEN"
expect "4.1.2 N174: the button gives the version the link asked for and logs it" "$(cat "$WORK/response")|$(f6772_log)" "Text 6772 version one|1"
expect "4.1.2 N174: from the administration itself the download and the preview (also as an image of the file's page) work at once" \
  "$(f6772_get same-origin action=download)|$(f6772_get same-origin action=preview)|$(f6772_log)" "1:0|1:0|3"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=internal_files&action=delete" -d "_csrf=$F6772_TOKEN" -d "id=$F6772_ID"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=internal_files&action=folder_delete" -d "_csrf=$F6772_TOKEN" -d "id=$F6772_FOLDER"
