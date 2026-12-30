echo "== 4.7.1: the preview of a pop-up says that reading it failed, not that the pop-up does not exist"
mcp save_popup '{"name":"S7810 window"}' > "$WORK/response"; S7810_ID=$(mcp_value id)
S7810_LOG="$WORK/web/storage/log/chyby.log"; cp "$S7810_LOG" "$WORK/s7810-log" 2>/dev/null || : > "$WORK/s7810-log"
# <jar> <pop-up>: the code of its canvas in the builder
s7810_canvas() { curl -s -o "$WORK/response" -w '%{http_code}' -b "$1" "$B/_popup/$2?build=koncept&editor=1"; }
: > "$WORK/jar-s7810"
expect "4.7.1: the canvas of a pop-up opens for the administrator, not for a visitor; one that is gone is not found" \
  "$(s7810_canvas "$JAR" "${S7810_ID:-0}")|$(s7810_canvas "$WORK/jar-s7810" "${S7810_ID:-0}")|$(s7810_canvas "$JAR" 999999)" "200|404|404"
S7810_LINES=$(wc -l < "$S7810_LOG" 2>/dev/null || echo 0)
sq "RENAME TABLE ka_popupy TO ka_s7810_kept" > /dev/null; S7810_CODE=$(s7810_canvas "$JAR" "${S7810_ID:-0}"); sq "RENAME TABLE ka_s7810_kept TO ka_popupy" > /dev/null
expect "4.7.1: while the table cannot be read it is an error with a line in the log, and afterwards it opens again" \
  "$S7810_CODE|$(tail -n +$((S7810_LINES + 1)) "$S7810_LOG" | grep -c 'ka_popupy' | sed 's/^[1-9][0-9]*$/logged/')|$(s7810_canvas "$JAR" "${S7810_ID:-0}")" "500|logged|200"
sq "DELETE FROM ka_popupy WHERE idpp = ${S7810_ID:-0}" > /dev/null; cp "$WORK/s7810-log" "$S7810_LOG" # the error was on purpose
