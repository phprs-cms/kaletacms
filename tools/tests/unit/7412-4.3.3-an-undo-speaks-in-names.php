<?php

declare(strict_types=1);

// 4.3.3: the result of an undo names the content (Admin\JournalNames) – no table, no key, and nothing the journal does not keep.
$t7412 = Kaleta\Admin\JournalNames::class;
check('4.3.3 undo: every named table is a journaled one', array_values(array_diff(array_keys((new ReflectionClassConstant($t7412, 'KINDS'))->getValue()), Kaleta\Core\AgentJournal::TABLES)), []);
check('4.3.3 undo: a file without a name goes by its file name, the look is not a setting, a version is a detail', [
    str_contains($t7412::name('media', ['ido' => 1], ['nazev' => '', 'obr_poloha' => 'media/2026/plan.pdf']), '“plan.pdf”'),
    $t7412::name('nastaveni', ['promenna' => 'look_draft'], []) === t('Site appearance'), $t7412::name('stavba_revize', ['idr' => 5], []) === t($t7412::OTHER)], [true, true, true]);
check('4.3.3 undo: a change the journal could not follow is told without its table', [
    str_contains($t7412::untracked('media: ' . Kaleta\Core\AgentJournal::FILE_GONE . ' (delete_media)'), 'delete_media'), str_contains($t7412::untracked('kolekce: 2 items were deleted for good (x)'), 'kolekce')], [false, false]);
