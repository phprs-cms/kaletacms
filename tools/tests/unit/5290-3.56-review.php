<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Mcp\Translator;

/* ---------- 3.56 review: fixes found before the release ---------- */

// Dropped: a locked recipient of an application form that sanitize() put back is in errors only – not also "cut" or "replaced"
$r5290Previous = ['v' => 1, 'deti' => [['id' => 'frm001', 'typ' => 'formular', 'obsah' => ['ucel' => 'uchazec', 'prijemce' => 'a@b.cz']]]];
Build::$purposeAllowed = false;
[$r5290Clean, $r5290Errors, $r5290Dropped] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'frm001', 'typ' => 'formular', 'obsah' => ['ucel' => 'kontakt', 'prijemce' => 'someone-else@example.com']]]], true, $r5290Previous);
Build::$purposeAllowed = null;
check('3.56 review: a recipient and a Purpose put back by the application-form lock are in errors and nowhere in dropped', [
    $r5290Clean['deti'][0]['obsah']['prijemce'] ?? null, isset($r5290Errors['deti[0].obsah.prijemce'], $r5290Errors['deti[0].obsah.ucel']),
    array_values(array_filter($r5290Dropped, fn (array $d): bool => in_array($d['field'], ['obsah.prijemce', 'obsah.ucel'], true)))], ['a@b.cz', true, []]);

// Vocabulary: a dropped content key is named as the caller sent it – an unknown key equal to a stored name is not renamed, logo
// show_name is not "name"
$r5290Dropped = static function (array $englishBuild): array {
    $czech = Translator::arguments('save_build', ['build' => $englishBuild]);
    [, , $dropped] = Build::sanitize($czech['stavba']);

    return array_column(Translator::result('save_build', ['dropped' => $dropped])['dropped'] ?? [], 'field');
};
check('3.56 review: unknown keys sent as video / faq stay video / faq; sent background_video to a text stays background_video; a cut logo show_name says show_name', [
    $r5290Dropped(['v' => 1, 'children' => [['id' => 't1', 'type' => 'text', 'content' => ['video' => 'x', 'faq' => 1]]]]),
    $r5290Dropped(['v' => 1, 'children' => [['id' => 't1', 'type' => 'text', 'content' => ['background_video' => 'x']]]]),
    (function (): array {
        Translator::arguments('save_build', ['build' => ['v' => 1, 'children' => [['type' => 'logo', 'content' => ['show_name' => true]]]]]);

        return array_column(Translator::result('save_build', ['dropped' => [['id' => 'l1', 'path' => 'deti[0]', 'field' => 'obsah.nazev', 'why' => 'replaced', 'value' => 'x']]])['dropped'], 'field');
    })(),
    (function (): array {
        Translator::arguments('get_build', ['id' => 1]); // a new call forgets what the previous one sent

        return array_column(Translator::result('save_build', ['dropped' => [['id' => 'l1', 'path' => 'deti[0]', 'field' => 'obsah.nazev', 'why' => 'replaced', 'value' => 'x']]])['dropped'], 'field');
    })(),
], [['content.video', 'content.faq'], ['content.background_video'], ['content.show_name'], ['content.name']]);

// ListFilters: a site part is stored by its untranslated type label and a suffix (Health translates it for whoever reads);
// a publish keeps the result but marks it stale (at 0); a result older than two days is not trusted by a reader that does not refresh
$r5290State = Kaleta\Core\Health::listFilterState(Kaleta\Builder\ListFilters::encode(['count' => 2, 'places' => [
    ['kind' => 'part', 'title' => 'Footer', 'link' => 'module=parts&action=builder&type=paticka&language=&variant=v1', 'suffix' => ' – Var'],
    ['kind' => 'page', 'title' => 'P', 'link' => 'module=pages&action=builder&id=4', 'suffix' => ' – not for a page']]], 0));
check('3.56 review: the part keeps its suffix, a page none; at 0 reads as stale; the trusted age is two days', [$r5290State['places'], $r5290State['at'], Kaleta\Core\Health::LIST_FILTERS_TRUSTED], [
    [['kind' => 'part', 'title' => 'Footer', 'link' => 'module=parts&action=builder&type=paticka&language=&variant=v1', 'suffix' => ' – Var'], ['kind' => 'page', 'title' => 'P', 'link' => 'module=pages&action=builder&id=4']],
    0, 172800]);
