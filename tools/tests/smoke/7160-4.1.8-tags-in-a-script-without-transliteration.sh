echo "== 4.1.8: tags in Chinese, Greek or Cyrillic stay separate tags"
# an old tag from before 4.1.8 sits on the placeholder address; 服务 must not land on it
sq "INSERT INTO ka_stitky (nazev, seo_link, jazyk) VALUES ('产品', 'n-a', '')" > /dev/null
cat > "$WORK/t7160.php" <<'PHP'
$tag = fn (string $name, string $language = ''): array => Kaleta\Admin\Modules\Tags::findOrCreate($db, $name, $language);
[$old, $oldNew] = $tag('产品');
[$services, $servicesNew] = $tag('服务');
[$again, $againNew] = $tag('服务');
[$greek] = $tag('Ελληνικά');
[$cyrillic] = $tag('Привет');
[$lower] = $tag('привет');
[$year] = $tag('产品 7160');
[$otherYear] = $tag('服务 7160');
[$latin] = $tag('Latin 7160');
[$latinAgain] = $tag('latin-7160');
[$english] = $tag('服务', 'en');
echo json_encode([$oldNew, $servicesNew, $againNew, $services === $again, count(array_unique([$old, $services, $greek, $cyrillic, $year, $otherYear, $latin, $english])), $lower === $cyrillic, $latin === $latinAgain,
    str_replace((string) $services, 'ID', (string) $db->value('SELECT seo_link FROM {stitky} WHERE ids = ?', [$services])), $db->value('SELECT seo_link FROM {stitky} WHERE ids = ?', [$otherYear])]), "\n";
// a shared tag from before 3.14 ('' = every version) that tags an English item stays that item's tag
$idt = (int) $db->value('SELECT idt FROM {kategorie} ORDER BY idt LIMIT 1');
$idc = $db->insert('novinky', ['titulek' => 'T7160', 'seo_link' => 't7160', 'uvod' => '', 'text' => '', 'tema' => $idt, 'jazyk' => 'en', 'autor' => 1, 'datum' => date('Y-m-d H:i:s'), 'visible' => 0]);
$db->insert('novinky_stitky', ['idc' => $idc, 'ids' => $greek]);
echo json_encode([$tag('Ελληνικά', 'en') === [$greek, false], $tag('Привет', 'en')[1]]), "\n";
$db->delete('novinky_stitky', ['idc' => $idc]);
$db->delete('novinky', ['idc' => $idc]);
PHP
expect "4.1.8 findOrCreate: each name its own tag with the address tag-<id>, found again by its name in any case; Latin names by their address as before; a shared tag of an item is kept" \
  "$(app_db_php "$(cat "$WORK/t7160.php")" 2>&1 | tr '\n' ' ')" '[false,true,false,true,8,true,true,"tag-ID","7160-2"] [true,true] '
sq "DELETE FROM ka_stitky WHERE nazev IN ('产品', '服务', 'Ελληνικά', 'Привет', '产品 7160', '服务 7160', 'Latin 7160')" > /dev/null
