<?php

declare(strict_types=1);

// 4.3.1: the pages of people and branches call and write; the address of the link is built from an untrusted value.
use Kaleta\Builder\Collections;
use Kaleta\Builder\Presets;

$t7363 = [];
foreach (['people', 'branches'] as $t7363Key) {
    $t7363Preset = (array) Presets::get($t7363Key);
    $t7363Json = (string) json_encode(Presets::itemTemplate($t7363Preset, Collections::sanitizeFields(array_map(fn (array $f): array => ['klic' => $f[0], 'popisek' => $f[1], 'typ' => $f[2]], $t7363Preset['fields']))), JSON_UNESCAPED_SLASHES);
    $t7363[$t7363Key] = [str_contains($t7363Json, '<a href=\\"tel:{{phone}}\\">{{phone}}</a>'), str_contains($t7363Json, '<a href=\\"mailto:{{email}}\\">{{email}}</a>')];
}
check('4.3.1: new collections of people and branches start with links to call and to write', $t7363, ['people' => [true, true], 'branches' => [true, true]]);
$t7363Fill = fn (string $scheme, string $value): string => Collections::fill('<p>P: <a href="' . $scheme . ':{{p}}">{{p}}</a></p>', 'html', ['p' => [$value, 'text'], 'n' => ['NAME', 'text']]);
check('4.3.1: a phone goes into the link without spaces; what cannot be dialled is only text', array_map(fn (string $v): string => $t7363Fill('tel', $v),
    ['+420 777 123 456', '(0571) 123-456', '', 'ask Jana', '571 123 456, 571 123 457', '571 123 456 / 777 123 456', '1" onclick="x 777']), [
    '<p>P: <a href="tel:+420777123456">+420 777 123 456</a></p>', '<p>P: <a href="tel:0571123456">(0571) 123-456</a></p>', '<p>P: </p>', '<p>P: ask Jana</p>',
    '<p>P: 571 123 456, 571 123 457</p>', '<p>P: 571 123 456 / 777 123 456</p>', '<p>P: <a href="tel:1777">1&quot; onclick=&quot;x 777</a></p>']);
check('4.3.1: an e-mail link only for an e-mail; the value stays escaped and brings no tag into the address', array_map(fn (string $v): string => $t7363Fill('mailto', $v),
    ['jana@example.com', '', 'on request', 'a@b.example" onclick="x', '{{n}}@b.example']), [
    '<p>P: <a href="mailto:jana@example.com">jana@example.com</a></p>', '<p>P: </p>', '<p>P: on request</p>',
    '<p>P: <a href="mailto:a@b.example&quot; onclick=&quot;x">a@b.example&quot; onclick=&quot;x</a></p>', '<p>P: <a href="mailto:%7B%7Bn%7D%7D@b.example">{{n}}@b.example</a></p>']);
check('4.3.1: on an Arabic page the direction mark is around the text, never in the address', Kaleta\Core\Language::runWith('ar', fn (): string => $t7363Fill('mailto', 'jana@example.com')),
    '<p>P: <a href="mailto:jana@example.com"><bdi>jana@example.com</bdi></a></p>');
check('4.3.1: a tag that belongs to somebody else keeps its link', Collections::fill('{{a}}<a href="tel:{{other}}">{{other}}</a>', 'html', ['a' => ['1', 'text']], true), '1<a href="tel:{{other}}">{{other}}</a>');
