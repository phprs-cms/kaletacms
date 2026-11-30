<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Core\BuildText;
use Kaleta\Core\OffsiteRestore;
use Kaleta\Core\SearchText;

/* ---------- 3.57.1: what display conditions hide stays out of the page text and the search; a listing of the copy resumes ---------- */

// L1: an element shown only to signed-in people, with a URL parameter or in a date window is left out with its inside;
// "only for visitors who are not signed in", a language and "filled" stay (an anonymous visitor of the version sees them)
$p5400Build = ['v' => 1, 'deti' => [
    ['id' => 'a', 'typ' => 'text', 'obsah' => ['html' => '<p>seen5400</p>']],
    ['id' => 'b', 'typ' => 'sekce', 'podminky' => ['prihlaseni' => 'ano'], 'deti' => [
        ['id' => 'c', 'typ' => 'text', 'obsah' => ['html' => '<p>staff5400</p>']],
        ['id' => 'd', 'typ' => 'html', 'obsah' => ['kod' => '<b>code5400</b>']],
        ['id' => 'e', 'typ' => 'obrazek', 'obsah' => ['src' => '/media/x.jpg', 'alt' => 'alt5400']],
    ]],
    ['id' => 'f', 'typ' => 'text', 'podminky' => ['parametr' => ['nazev' => 'utm_campaign', 'hodnota' => 'jaro']], 'obsah' => ['html' => '<p>campaign5400</p>']],
    ['id' => 'g', 'typ' => 'nadpis', 'znacka' => 'h2', 'podminky' => ['od' => '2099-01-01'], 'obsah' => ['text' => 'later5400']],
    ['id' => 'h', 'typ' => 'text', 'podminky' => ['do' => '2000-01-01'], 'obsah' => ['html' => '<p>gone5400</p>']],
    ['id' => 'i', 'typ' => 'text', 'podminky' => ['prihlaseni' => 'ne'], 'obsah' => ['html' => '<p>guests5400</p>']],
    ['id' => 'j', 'typ' => 'text', 'podminky' => ['jazyky' => ['']], 'obsah' => ['html' => '<p>lang5400</p>']],
    ['id' => 'k', 'typ' => 'text', 'podminky' => ['vyplneno' => ['telefon']], 'obsah' => ['html' => '<p>filled5400</p>']],
    ['id' => 'l', 'typ' => 'komponenta', 'obsah' => ['komponenta' => '7']],
]];
$p5400Words = fn (string $html): array => array_values(array_filter(preg_split('/\W+/u', strip_tags($html)) ?: [], fn (string $w): bool => str_ends_with($w, '5400')));
// a component whose own build holds a hidden element: its text stays out of the pages that use it
$p5400Component = fn (int $idm): ?array => $idm === 7 ? ['stavba' => ['deti' => [
    ['id' => 'm', 'typ' => 'text', 'obsah' => ['html' => '<p>part5400</p>']],
    ['id' => 'n', 'typ' => 'text', 'podminky' => ['prihlaseni' => 'ano'], 'obsah' => ['html' => '<p>secret5400</p>']],
]], 'vlastnosti' => []] : null;
check('3.57.1 L1: the page text (text column, llms.txt, .md) leaves out what sign-in, a URL parameter or a date hides – with its inside; the rest stays', $p5400Words(Build::asText($p5400Build)),
    ['seen5400', 'guests5400', 'lang5400', 'filled5400']);
check('3.57.1 L1: the search text leaves it out too – custom HTML, alt texts and the hidden part of a component included', $p5400Words(SearchText::of($p5400Build, $p5400Component)),
    ['seen5400', 'guests5400', 'lang5400', 'filled5400', 'part5400']);
check('3.57.1 L1: the editor\'s own views keep it (draft history, the check before publishing, facts – asText with $hidden)', $p5400Words(Build::asText($p5400Build, true)),
    ['seen5400', 'staff5400', 'campaign5400', 'later5400', 'gone5400', 'guests5400', 'lang5400', 'filled5400']);
check('3.57.1 L1: BuildText::hides – signed-in, a URL parameter, from, until; never signed-out, languages, filled or no conditions', array_map(fn (array $c): bool => BuildText::hides(['podminky' => $c]),
    [['prihlaseni' => 'ano'], ['parametr' => ['nazev' => 'x']], ['od' => '2026-01-01'], ['do' => '2026-01-01'], ['prihlaseni' => 'ne'], ['jazyky' => ['', 'en']], ['vyplneno' => ['a']], [], ['prihlaseni' => 'ne', 'od' => '2026-01-01']]),
    [true, true, true, true, false, false, false, false, true]);

// L2: a listing of the copy split over many requests (one folder each, a killed request in between) gives the same files as
// one listing in a go; no folder is read twice except the one a killed request was reading, a folder that fails is noted once
$p5400Tree = ['media' => ['2024' => ['dir', 0], '2025' => ['dir', 0], 'top.png' => ['file', 2]], 'private' => ['storage' => ['dir', 0]], 'private/storage' => ['applications' => ['dir', 0], 'broken' => ['dir', 0]],
    'private/storage/applications' => ['2026' => ['dir', 0]], 'private/storage/applications/2026' => [str_repeat('a', 32) . '.bin.enc' => ['file', 30]]];
foreach (['2024', '2025'] as $p5400Year) {
    foreach (range(1, 12) as $p5400Month) {
        $p5400Dir = 'media/' . $p5400Year . '/' . sprintf('%02d', $p5400Month);
        $p5400Tree['media/' . $p5400Year][sprintf('%02d', $p5400Month)] = ['dir', 0];
        $p5400Tree[$p5400Dir] = ['a.jpg' => ['file', $p5400Month], 'b.jpg' => ['file', 100 + $p5400Month]];
    }
}
$p5400Reads = [];
$p5400Read = function (string $dir) use (&$p5400Reads, $p5400Tree): array {
    $p5400Reads[] = $dir;
    if ($dir === 'private/storage/broken') {
        throw new RuntimeException('550 not allowed');
    }

    return $p5400Tree[$dir] ?? [];
};
$p5400Whole = OffsiteRestore::walkFolder('media', fn (string $d): array => $d === 'private/storage/broken' ? [] : ($p5400Tree[$d] ?? [])) + OffsiteRestore::walkFolder('private', fn (string $d): array => $d === 'private/storage/broken' ? [] : ($p5400Tree[$d] ?? []));
ksort($p5400Whole);
$p5400Log = tempnam(sys_get_temp_dir(), 'ka5400');
@unlink($p5400Log);
$p5400Batches = 0;
$p5400Killed = false;
do {
    $p5400Batch = OffsiteRestore::listBatch($p5400Log, ['media', 'private'], OffsiteRestore::folderStep($p5400Read), 0.0); // a spent budget: one folder a request
    $p5400Batches++;
    if (!$p5400Killed && $p5400Batches === 10) {
        // a request the time limit killed while writing its line: the line is cut off, that folder is read again
        $p5400Text = (string) file_get_contents($p5400Log);
        file_put_contents($p5400Log, substr($p5400Text, 0, strlen($p5400Text) - 7));
        $p5400Killed = true;
    }
} while (!$p5400Batch['done'] && $p5400Batches < 200);
$p5400Files = $p5400Batch['files'];
ksort($p5400Files);
$p5400Counts = array_count_values($p5400Reads);
check('3.57.1 L2: a listing in many requests (one folder each, a killed request in between) = one listing in a go; only the cut-off folder is read twice', [
    $p5400Files === $p5400Whole, count($p5400Files), $p5400Batch['done'], $p5400Batch['cut'], $p5400Batches, count(array_filter($p5400Counts, fn (int $n): bool => $n > 1)), $p5400Batch['folders'],
], [true, 50, true, false, count($p5400Counts) + 1, 1, count($p5400Counts)]);
check('3.57.1 L2: a folder below the roots that cannot be read is noted once (not a root – the run says it is incomplete) and never read again', [
    $p5400Batch['errors'], $p5400Counts['private/storage/broken'],
], [[['dir' => 'private/storage/broken', 'root' => false, 'message' => '550 not allowed']], 1]);
// the batch reads until its budget is spent – with time left, the rest in one request; nothing more to read after that
$p5400Again = OffsiteRestore::listBatch($p5400Log, ['media', 'private'], OffsiteRestore::folderStep(fn (string $d): array => throw new LogicException('read again')), microtime(true) + 60);
@unlink($p5400Log);
$p5400Fresh = OffsiteRestore::listBatch($p5400Log, ['media', 'private'], OffsiteRestore::folderStep(fn (string $d): array => $d === 'private/storage/broken' ? [] : ($p5400Tree[$d] ?? [])), microtime(true) + 60);
@unlink($p5400Log);
check('3.57.1 L2: a finished listing replays from its lines without reading; with time left one request lists everything', [
    $p5400Again['done'], count($p5400Again['files']), $p5400Fresh['done'], count($p5400Fresh['files']),
], [true, 50, true, 50]);

// L2: pages of a storage (S3: the next page is the next step, depth counts the pages) resume the same way
$p5400Pages = [['media/1.jpg' => 1, 'media/2.jpg' => 2], ['media/3.jpg' => 3], ['media/4.jpg' => 4]];
$p5400Page = fn (array $u): array => [$p5400Pages[$u['depth']], $u['depth'] < 2 ? [['dir' => $u['dir'], 'depth' => $u['depth'] + 1, 'token' => 't' . ($u['depth'] + 1)]] : [], false];
$p5400Paged = [];
do {
    $p5400Paged[] = OffsiteRestore::listBatch($p5400Log, ['media'], $p5400Page, 0.0);
} while (!end($p5400Paged)['done'] && count($p5400Paged) < 10);
@unlink($p5400Log);
check('3.57.1 L2: storage pages one a request – three requests, the four files, the same as walk() in one go', [
    count($p5400Paged), end($p5400Paged)['files'], OffsiteRestore::walk('media', $p5400Page),
], [3, ['media/1.jpg' => 1, 'media/2.jpg' => 2, 'media/3.jpg' => 3, 'media/4.jpg' => 4], ['media/1.jpg' => 1, 'media/2.jpg' => 2, 'media/3.jpg' => 3, 'media/4.jpg' => 4]]);
unset($p5400Tree, $p5400Reads, $p5400Paged);
