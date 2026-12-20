echo "== 4.1.6: the disk takes only a part of a file – the old image stays and no cut-off variant is left"
S6980_D="$WORK/web/media/2001/01"; mkdir -p "$S6980_D"
php -r '$d = $argv[1]; mt_srand(7); $noise = imagecreatetruecolor(1600, 1000); $rows = imagecreatetruecolor(1600, 1000);
  for ($x = 0; $x < 1600; $x++) { for ($y = 0; $y < 1000; $y++) { imagesetpixel($noise, $x, $y, mt_rand(0, 0xFFFFFF)); imagesetpixel($rows, $x, $y, $y < 4 ? mt_rand(0, 0xFFFFFF) : imagecolorat($rows, $x, $y - 4)); } }
  imagejpeg($noise, "$d/s6980.jpg", 60); imagepng($noise, "$d/s6980.png"); imagewebp($noise, "$d/s6980.webp", 60);
  imagepng($rows, "$d/s6980-rows.png", 9);' "$S6980_D" # rows: small as a PNG, large as its WebP and AVIF twins
s6980_shrink() { # a child whose files may have at most $2 kB; the signal of the limit is ignored, so the write is short
  ( trap '' XFSZ; ulimit -f "$2"; php -r 'chdir($argv[1]); require "system/bootstrap.php"; try { Kaleta\Core\Images::shrinkFile("media/2001/01/" . $argv[2]); echo "saved"; } catch (RuntimeException $e) { echo "refused"; }' "$WORK/web" "$1" 2>&1 )
}
for f in s6980.jpg s6980.png s6980.webp; do
  S6980_BEFORE=$(cksum < "$S6980_D/$f")
  expect "4.1.6: a short write of $f is refused and the old file stays" "$(s6980_shrink "$f" 100) $(cksum < "$S6980_D/$f") $(ls "$S6980_D" | grep -c -- '-tmp')" "refused $S6980_BEFORE 0"
done
expect "4.1.6: a twin that was cut off is not kept, the image is saved" "$(s6980_shrink s6980-rows.png 500) $(ls "$S6980_D" | grep -c '^s6980-rows\.png$') $(find "$S6980_D" -name 's6980-rows.png.*' -size +499k | wc -l | tr -d ' ')" "saved 1 0"
rm -rf "$S6980_D"
