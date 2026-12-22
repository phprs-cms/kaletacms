echo "== 4.3.0: the installer shows the starter sites, and works without their pictures"
# a third copy of the files, not installed: only the form is opened
T7320="$WORK/web7320"; T7320_PORT=$((PORT + 35)); T7320_B="http://127.0.0.1:$T7320_PORT"
mkdir "$T7320" && cp -R "$ROOT/system" "$ROOT/image" "$ROOT/install.php" "$T7320/" && mkdir -p "$T7320/storage/log" "$T7320/storage/cache" "$T7320/media"
(cd "$T7320" && exec php -S "127.0.0.1:$T7320_PORT" system/dev-router.php > "$WORK/server7320.log" 2>&1) & T7320_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$T7320_B/install.php" && break; sleep 0.2; done
# the starters | those with a picture | the popovers | the starts without sample pages | the colour strips
t7320_form() { curl -s -o "$WORK/response" "$T7320_B/install.php?language=en"
  php -r '$x = new DOMXPath((function () { $d = new DOMDocument(); @$d->loadHTML((string) file_get_contents($GLOBALS["argv"][1])); return $d; })());
    $n = fn (string $q): int => $x->query($q)->length;
    echo implode("|", [$n("//input[@name=\"web\"]"), $n("//label[input[@name=\"web\"]]/img"), $n("//*[@popover]//img"), $n("//button[@popovertarget = //*[@popover]/@id and not(@popovertargetaction)]"), $n("//*[@class=\"vzorky\"]")]);' -- "$WORK/response"; }
expect "4.3.0: three starters with a picture and the whole page in a popover, two starts without sample pages" "$(t7320_form)" "5|3|3|3|0"
expect "4.3.0: every picture of the installer is served" \
  "$(grep -oE '/image/instalace/[a-z-]+\.webp\?v=[^"]+' "$WORK/response" | while IFS= read -r u; do curl -s -o /dev/null -w '%{http_code} %{content_type}\n' "$T7320_B$u"; done | sort | uniq -c | sed 's/^ *//')" "6 200 image/webp"
rm -rf "$T7320/image/instalace"
expect "4.3.0: without the pictures the installer offers the same five starts, with the colours of the style" "$(t7320_form)" "5|0|0|0|3"
kill "$T7320_PID" 2>/dev/null || true; wait "$T7320_PID" 2>/dev/null || true; rm -rf "$T7320"
