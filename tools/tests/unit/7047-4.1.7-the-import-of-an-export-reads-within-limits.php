<?php

declare(strict_types=1);

// 4.1.7: the import of a Kaleta export reads a crafted or damaged archive within limits – no line and no entry decides how
// much memory or disk it takes

$u7047Work = sys_get_temp_dir() . '/kaleta-u7047-' . bin2hex(random_bytes(4));
mkdir($u7047Work);
$u7047Split = function (string $json) use ($u7047Work): array {
    file_put_contents($u7047Work . '/obsah.json', $json);

    return (new ReflectionMethod(Kaleta\Core\SiteImport::class, 'split'))->invoke(null, $u7047Work . '/obsah.json', $u7047Work);
};
$u7047Header = ['format' => 'kaleta-export', 'verze_formatu' => 2, 'kaleta' => '3.0.0'];
[$u7047Read, $u7047Counts] = $u7047Split((string) json_encode($u7047Header + ['stranky' => [['ids' => 1], ['ids' => 2]]]));
check('4.1.7 SiteImport: obsah.json on one line (reformatted by hand) is still read', [$u7047Read['format'], $u7047Counts], ['kaleta-export', ['stranky' => 2]]);

$u7047Rows = rtrim((string) json_encode($u7047Header), '}') . ",\n\"stranky\":[\n{\"ids\":1},\n" . json_encode(['ids' => 2, 'text' => str_repeat('a', 17 * 1024 * 1024)]) . "\n]}\n";
check('4.1.7 SiteImport: a row longer than a line may be is read from the whole file, not lost', $u7047Split($u7047Rows)[1], ['stranky' => 2]);
unset($u7047Rows);

// entries of the archive: the real size, the size the archive claims, the limit
$u7047Zip = function (array $files, ?int $claimed = null) use ($u7047Work): ZipArchive {
    $path = $u7047Work . '/' . bin2hex(random_bytes(4)) . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    if ($claimed !== null) { // the uncompressed size in the central directory and in the header of the entry
        $bytes = (string) file_get_contents($path);
        $central = (int) strrpos($bytes, "PK\x01\x02");
        file_put_contents($path, substr_replace(substr_replace($bytes, pack('V', $claimed), $central + 24, 4), pack('V', $claimed), 22, 4));
    }
    $zip->open($path, ZipArchive::RDONLY);

    return $zip;
};
$u7047Extract = function (ZipArchive $zip, string $name, int $limit = 1000) use ($u7047Work): array {
    $target = $u7047Work . '/copy';
    @unlink($target);
    $refusal = (new ReflectionMethod(Kaleta\Core\SiteImport::class, 'extract'))->invoke(null, $zip, $name, $target, $limit);
    clearstatcache();

    return [$refusal, is_file($target) ? filesize($target) : null];
};
check('4.1.7 SiteImport: an entry up to the limit is copied, one over it, a missing one and one that unpacks into more than it claims leave no file', [
    $u7047Extract($u7047Zip(['a.txt' => str_repeat('a', 1000)]), 'a.txt'),
    $u7047Extract($u7047Zip(['a.txt' => '']), 'a.txt'),
    $u7047Extract($u7047Zip(['a.txt' => str_repeat('a', 1001)]), 'a.txt'),
    $u7047Extract($u7047Zip(['a.txt' => 'a']), 'b.txt'),
    $u7047Extract($u7047Zip(['a.txt' => str_repeat('a', 5_000_000)], 10), 'a.txt'),
], [[null, 1000], [null, 0], ['', null], ['', null], ['', null]]);
array_map(unlink(...), glob($u7047Work . '/*') ?: []);
rmdir($u7047Work);
