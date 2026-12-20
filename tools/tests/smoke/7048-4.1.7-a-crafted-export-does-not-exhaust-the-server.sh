echo "== 4.1.7: a small archive that unpacks into hundreds of megabytes is refused within the memory of an ordinary hosting"
mkdir -p "$WORK/web/storage/import"
s7048_zip() { php -d memory_limit=1G -r '$z = new ZipArchive(); $z->open($argv[1], ZipArchive::CREATE | ZipArchive::OVERWRITE);
  $z->addFromString("obsah.json", $argv[2] === "line" ? str_repeat(" ", 300 << 20) : "{\"format\":\"kaleta-export\",\"verze_formatu\":2,\"kaleta\":\"3.0.0\",\n\"stranky\":[\n]}\n");
  if ($argv[2] === "svg") { $z->addFromString("media/big.svg", "<svg xmlns=\"http://www.w3.org/2000/svg\">" . str_repeat(" ", 300 << 20) . "</svg>"); $z->addFromString("media/s7048.svg", "<svg xmlns=\"http://www.w3.org/2000/svg\"><path d=\"M0 0h1v1z\"/></svg>"); }
  $z->close();' -- "$WORK/web/storage/import/$1" "$2"; }
s7048_php() { (cd "$WORK/web" && php -d memory_limit=128M -d display_errors=0 -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); use Kaleta\Core\SiteImport; $s = SiteImport::newState($argv[1]); '"$2" -- "$1" 2>/dev/null) || echo "died"; }
s7048_zip s7048-line.zip line; s7048_zip s7048-svg.zip svg
expect "4.1.7: one line of 300 MB in obsah.json – refused with a message" "$(s7048_php s7048-line.zip 'try { SiteImport::prepare($s); } catch (RuntimeException $e) { echo $e->getMessage(); }')" "The file is not a Kaleta export."
expect "4.1.7: an SVG of 300 MB is skipped by name, the next file arrives" \
  "$(s7048_php s7048-svg.zip 'SiteImport::prepare($s); $s["media_celkem"] = 2; $s["faze"] = "media"; $i = (new ReflectionClass(SiteImport::class))->newInstanceWithoutConstructor(); try { $i->importMedia($s); } catch (Error) {} echo json_encode([$s["media"], $s["chyby"]]);')|$(ls "$WORK/web/media" | grep -c '^s7048.svg$')" \
  '[{"ulozeno":1,"preskoceno":1},["media\/big.svg"]]|1'
rm -rf "$WORK/web/media/s7048.svg" "$WORK"/web/storage/import/s7048-* "$WORK"/web/storage/import/kaleta-*
