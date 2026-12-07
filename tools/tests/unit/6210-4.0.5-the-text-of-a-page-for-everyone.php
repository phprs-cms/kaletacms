<?php

// 4.0.5: BuildText::onPage – what the .md version of a page leaves out before its text is made

declare(strict_types=1);

use Kaleta\Core\BuildText;

$u6210 = fn (string $text, array $conditions = []): array => ['typ' => 'nadpis', 'obsah' => ['text' => $text]] + ($conditions !== [] ? ['podminky' => $conditions] : []);
$u6210Build = [
    $u6210('Everyone'),
    ['typ' => 'sekce', 'deti' => [$u6210('Filled', ['vyplneno' => 'cena']), $u6210('English', ['jazyky' => ['en']]), $u6210('Default', ['jazyky' => ['']])]],
    ['typ' => 'sekce', 'podminky' => ['jazyky' => ['en']], 'deti' => [$u6210('Inside English')]],
    'not an element',
];
$u6210Texts = function (array $elements) use (&$u6210Texts): array {
    $texts = [];
    foreach ($elements as $p) {
        $texts = [...$texts, ...(isset($p['obsah']['text']) ? [$p['obsah']['text']] : []), ...$u6210Texts($p['deti'] ?? [])];
    }

    return $texts;
};
check('4.0.5: the default version keeps its own elements, never one for a filled field of an item or for English', $u6210Texts(BuildText::onPage($u6210Build, '')), ['Everyone', 'Default']);
check('4.0.5: the English version keeps the English ones, nested too', $u6210Texts(BuildText::onPage($u6210Build, 'en')), ['Everyone', 'English', 'Inside English']);
