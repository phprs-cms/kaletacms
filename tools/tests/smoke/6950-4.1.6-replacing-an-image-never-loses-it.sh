echo "== 4.1.6: an image replaced by a palette PNG, a transparent PNG or a file that cannot be written"
S6950_D="$WORK/s6950"; mkdir -p "$S6950_D"
php -r '$d = $argv[1]; $size = fn (int $w, int $h) => imagecreatetruecolor($w, $h);
  $photo = $size(1600, 1000); imagefill($photo, 0, 0, imagecolorallocate($photo, 200, 30, 30)); imagewebp($photo, "$d/s6950.webp"); imagejpeg($photo, "$d/s6950.jpg");
  $palette = imagecreate(800, 600); imagecolorallocate($palette, 20, 160, 60); imagepng($palette, "$d/palette.png"); imagegif($palette, "$d/palette.gif");
  $wide = imagecreate(17000, 10); imagecolorallocate($wide, 1, 2, 3); imagegif($wide, "$d/wide.gif"); // wider than a WebP can be
  $logo = $size(800, 600); imagealphablending($logo, false); imagesavealpha($logo, true); imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
  imagefilledellipse($logo, 400, 300, 300, 300, imagecolorallocate($logo, 20, 20, 20)); imagepng($logo, "$d/logo.png");' "$S6950_D"
for f in s6950.webp s6950.jpg; do
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$S6950_D/$f"
done
s6950_path() { sq "SELECT obr_poloha FROM ka_media WHERE obr_poloha LIKE 'media/%/s6950-%.$1' ORDER BY ido DESC LIMIT 1"; }
s6950_replace() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=media&action=replace" -F "_csrf=$TOKEN" -F "ido=$(sq "SELECT ido FROM ka_media WHERE obr_poloha = '$1'")" -F "soubor=@$S6950_D/$2"; }
s6950_files() { php -r '$f = glob($argv[1] . "*"); sort($f); echo count($f), " files, ", count(array_filter($f, fn ($x) => filesize($x) === 0)), " empty, ", count(preg_grep("/-tmp/", $f)), " temporary";' "$WORK/web/${1%.*}"; }
s6950_pixel() { php -r '$i = imagecreatefromstring(file_get_contents($argv[1])); $p = fn ($x, $y) => array_sum(array_map(fn ($c) => $c > 235 ? 1 : ($c < 45 ? 0 : 9), array_slice(array_values(imagecolorsforindex($i, imagecolorat($i, $x, $y))), 0, 3))); echo imagesx($i), "x", imagesy($i), " ", $p(2, 2), $p(intdiv(imagesx($i), 2), intdiv(imagesy($i), 2));' "$WORK/web/$1"; }
S6950_WEBP=$(s6950_path webp); S6950_JPG=$(s6950_path jpg)
S6950_BEFORE="$(s6950_files "$S6950_WEBP") $(cksum < "$WORK/web/$S6950_WEBP")"
expect "4.1.6: a replacement that cannot be written leaves the old image and its variants as they were" "$(s6950_replace "$S6950_WEBP" wide.gif) $(s6950_files "$S6950_WEBP") $(cksum < "$WORK/web/$S6950_WEBP")" "302 $S6950_BEFORE"
for f in palette.png palette.gif; do
  expect "4.1.6: $f in place of a WebP" "$(s6950_replace "$S6950_WEBP" "$f") $(s6950_pixel "$S6950_WEBP" | cut -d' ' -f1) $(sq "SELECT CONCAT(obr_width, 'x', obr_height, ' ', obr_vel > 0) FROM ka_media WHERE obr_poloha = '$S6950_WEBP'") $(s6950_files "$S6950_WEBP" | cut -d, -f2-)" "302 800x600 800x600 1  0 empty, 0 temporary"
done
expect "4.1.6: the 1200 px variant of the old, larger image is gone" "$(ls "$WORK/web/${S6950_WEBP%.webp}"-1200* 2>/dev/null | wc -l | tr -d ' ')" "0"
expect "4.1.6: a transparent PNG in place of a JPG gets a white background, its WebP twin too" "$(s6950_replace "$S6950_JPG" logo.png) $(s6950_pixel "$S6950_JPG") $(s6950_pixel "$S6950_JPG.webp")" "302 800x600 30 800x600 30"
