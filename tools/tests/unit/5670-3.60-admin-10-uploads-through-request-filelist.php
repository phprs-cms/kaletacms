<?php

declare(strict_types=1);

/* ---------- 3.60 ADMIN-10: the uploads of Media and Internal files come from Request::fileList – one reading of PHP's $_FILES ---------- */

$a10Field = ['name' => ['a.jpg', '', 'b.pdf', 'c.png'], 'type' => ['image/jpeg', '', 'application/pdf', 'image/png'], 'tmp_name' => ['/tmp/a', '', '/tmp/b', '/tmp/c'],
    'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_OK], 'size' => [10, 0, 0, 30], 'full_path' => ['a.jpg', '', 'b.pdf', 'c.png']];
$a10Expected = [['name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK, 'size' => 10],
    ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/b', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0],
    ['name' => 'c.png', 'type' => 'image/png', 'tmp_name' => '/tmp/c', 'error' => UPLOAD_ERR_OK, 'size' => 30]];
$a10Request = new \Kaleta\Core\Request([], [], ['REQUEST_METHOD' => 'POST'], ['soubory' => $a10Field, 'one' => ['name' => 'd.txt', 'type' => 'text/plain', 'tmp_name' => '/tmp/d', 'error' => 0, 'size' => 3]]);
check('3.60 ADMIN-10: Request::fileList – one entry per chosen file with its own error code (a refused one stays, to be reported), empty slots out, a single field is a list of one', [
    $a10Request->fileList('soubory'), $a10Request->fileList('one'), $a10Request->fileList('missing')],
    [$a10Expected, [['name' => 'd.txt', 'type' => 'text/plain', 'tmp_name' => '/tmp/d', 'error' => 0, 'size' => 3]], []]);

// the old helpers forward: InternalFiles::uploadsOf takes the field, Media::uploadedFiles reads $_FILES and keeps its limit
$a10Files = $_FILES;
$_FILES = ['soubory' => $a10Field, 'prilohy' => $a10Field];
$a10Media = [\Kaleta\Admin\Modules\Media::uploadedFiles(), \Kaleta\Admin\Modules\Media::uploadedFiles('prilohy', 2), \Kaleta\Admin\Modules\Media::uploadedFiles('none')];
$_FILES = $a10Files;
check('3.60 ADMIN-10: Media::uploadedFiles and InternalFiles::uploadsOf give what Request::fileList gives (Media at most $max files)', [
    $a10Media, \Kaleta\Admin\Modules\InternalFiles::uploadsOf($a10Field), \Kaleta\Admin\Modules\InternalFiles::uploadsOf(null)],
    [[$a10Expected, array_slice($a10Expected, 0, 2), []], $a10Expected, []]);
