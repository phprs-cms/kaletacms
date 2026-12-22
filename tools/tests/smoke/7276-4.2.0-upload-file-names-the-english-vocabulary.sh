echo "== 4.2.0: upload_file says in English how to use the file, and an applied Czech parameter is not called unknown"
S7276_PNG=$(command php -r '$i = imagecreatetruecolor(40, 30); imagefill($i, 0, 0, imagecolorallocate($i, 20, 120, 90)); ob_start(); imagepng($i); echo base64_encode(ob_get_clean());')
mcp upload_file "{\"nazev\":\"s7276-photo.png\",\"data\":\"$S7276_PNG\"}" > "$WORK/response"
S7276_FILE=$(response_value path)
expect "4.2.0: an image names the image element and background_image; the Czech hint stays beside it" "$(response_value usage)|$(response_value pouziti | grep -c "$S7276_FILE")|$(response_value unknown_parameters)" \
  "the image element with content {\"src\":\"$S7276_FILE\"}, or the background_image style|1|null"
mcp upload_file "{\"filename\":\"s7276-list.txt\",\"data\":\"$(printf 'S7276' | base64)\",\"nmae\":\"x\"}" > "$WORK/response"
expect "4.2.0: an attachment gets its link, a typo is still reported" "$(response_value usage)|$(response_value unknown_parameters 0)" "a link to the file: /$(response_value path)|nmae"
mcp upload_file "{\"filename\":\"s7276-font.woff2\",\"data\":\"$(base64 < image/pisma/google-sans-latin.woff2 | tr -d '\n')\"}" > "$WORK/response"
expect "4.2.0: a font names update_design_system" "$(response_value usage | cut -d'[' -f1)" 'update_design_system {"design":{"vlastni_pisma":'
sq "DELETE FROM ka_media WHERE obr_poloha LIKE '%s7276%'" > /dev/null
