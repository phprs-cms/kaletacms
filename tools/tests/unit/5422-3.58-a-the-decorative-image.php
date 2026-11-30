<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Check;
use Kaleta\Builder\Elements\Image;

/* ---------- 3.58 A5: the decorative image – alt="" on the site, no description needed, a deliberate choice ---------- */

$a5422Props = Image::properties();
check('3.58 A5: Image has the switch "dekorativni" (off by default); alt is shown only while it is off', [
    $a5422Props['dekorativni']['typ'] ?? null, $a5422Props['dekorativni']['vychozi'] ?? null, $a5422Props['alt']['kdyz'] ?? null,
    array_search('dekorativni', array_keys($a5422Props), true) < array_search('alt', array_keys($a5422Props), true),
    Kaleta\Mcp\Vocabulary::CONTENT['dekorativni'] ?? null,
], ['prepinac', false, ['dekorativni' => false], true, 'decorative']);

$a5422Render = function (array $content): string {
    [$build] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'i5422', 'typ' => 'obrazek', 'obsah' => $content + ['src' => 'media/2026/11/a.jpg']]]]);
    $k = new Kaleta\Builder\Context(new Kaleta\Core\App([], new Kaleta\Core\Request([], [], [])));

    return Image::render($build['deti'][0], '', '', $k);
};
check('3.58 A5: a decorative image renders alt="" whatever alt holds; an ordinary one keeps its description', [
    str_contains($a5422Render(['alt' => 'Team photo', 'dekorativni' => true]), ' alt=""'),
    str_contains($a5422Render(['alt' => 'Team photo', 'dekorativni' => true]), 'Team photo'),
    str_contains($a5422Render(['alt' => 'Team photo']), ' alt="Team photo"'),
    str_contains($a5422Render(['alt' => 'A & "B"', 'dekorativni' => false]), ' alt="A &amp; &quot;B&quot;"'),
], [true, false, true, true]);

$a5422Findings = fn (array $content): array => array_column(Check::builds(['v' => 1, 'deti' => [['id' => 'i', 'typ' => 'obrazek', 'obsah' => $content + ['src' => 'media/2026/11/a.jpg']]]], false), 'zprava');
check('3.58 A5: the build check skips the alt finding for a decorative image, but a decorative image with a link is a finding', [
    $a5422Findings(['alt' => '']), $a5422Findings(['alt' => '', 'dekorativni' => true]),
    $a5422Findings(['alt' => '', 'dekorativni' => true, 'odkaz' => '/kontakt']), $a5422Findings(['alt' => 'Kontakt', 'odkaz' => '/kontakt']),
], [[t('The image has no description for blind visitors (alt).')], [],
    [t('A linked image needs a description – the link has no name otherwise. Turn off Decorative image and describe where it leads.')], []]);

// the editor's mirror of the check (stavitel.js) is proved in browser 0450 – no new source pins (3.36 T3)

// owner decision 2: an empty alt in converted or imported HTML never marks an image decorative
$a5422Converted = Kaleta\Builder\HtmlConverter::convert('<section><img src="media/2026/11/a.jpg" alt=""><img src="media/2026/11/b.jpg" alt="Pes"></section>', true);
$a5422Images = [];
array_walk_recursive($a5422Converted, function (mixed $v, string|int $k) use (&$a5422Images): void {
    if ($k === 'dekorativni') {
        $a5422Images[] = $v;
    }
});
[$a5422Clean] = Build::sanitize($a5422Converted['stavba'] ?? ['deti' => []]);
$a5422Walk = function (array $children) use (&$a5422Walk): array {
    $out = [];
    foreach ($children as $p) {
        if (($p['typ'] ?? '') === 'obrazek') {
            $out[] = $p['obsah']['dekorativni'];
        }
        array_push($out, ...$a5422Walk($p['deti'] ?? []));
    }

    return $out;
};
check('3.58 A5: build_from_html leaves every image not decorative, alt="" included', [$a5422Images, $a5422Walk($a5422Clean['deti'] ?? [])], [[false, false], [false, false]]);
