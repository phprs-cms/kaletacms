<?php

declare(strict_types=1);

use Kaleta\Builder\Library;

/* ---------- 4.3.0: the installer shows a picture of every starter site; without the pictures it still works ---------- */
$s7320Pictures = [];
foreach (array_keys(Library::SITES) as $s7320Site) {
    foreach (['' => 60, '-full' => 150] as $s7320Kind => $s7320Limit) {
        $s7320File = KALETA_ROOT . "/image/instalace/{$s7320Site}{$s7320Kind}.webp";
        $s7320Size = is_file($s7320File) ? (getimagesize($s7320File) ?: [0, 0, 0]) : [0, 0, 0];
        $s7320Pictures[$s7320Site . $s7320Kind] = [$s7320Size[2] === IMAGETYPE_WEBP, $s7320Size[0], filesize($s7320File) <= $s7320Limit * 1024];
        if ($s7320Kind === '') {
            $s7320Pictures[$s7320Site . $s7320Kind][] = $s7320Size[1];
        }
    }
}
$s7320Expected = [];
foreach (array_keys(Library::SITES) as $s7320Site) {
    $s7320Expected += [$s7320Site => [true, 720, true, 540], $s7320Site . '-full' => [true, 1200, true]];
}
check('4.3.0: every starter site has its two light pictures for the installer (tools/screenshots.sh makes them)', $s7320Pictures, $s7320Expected);
