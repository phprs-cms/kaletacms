<?php

declare(strict_types=1);

// 4.5.0: the section Ask Claude of the left menu – which requests it names, in which words, and what it counts as waiting.
$t7600 = Kaleta\Admin\MenuRequests::class;
$t7600Row = fn (int $id, string $state, string $last = ''): array => ['id' => $id, 'title' => 'Request ' . $id, 'state' => $state, 'last' => $last];
$t7600Waiting = [$t7600Row(9, 'review'), $t7600Row(7, 'in_progress', 'claude'), $t7600Row(4, 'undone', 'undo')];
$t7600Open = [$t7600Row(12, 'new'), $t7600Row(11, 'new', 'claude'), $t7600Row(10, 'in_progress', 'person'), $t7600Row(8, 'in_progress')];
check('4.5.0 menu: never more than five requests, those that wait for a person counted even when they are not among them', [
    array_column($t7600::pick([...$t7600Waiting, ...$t7600Open])['items'], 'id'), $t7600::pick([...$t7600Waiting, ...$t7600Open])['waiting'],
    count($t7600::pick(array_map(fn (int $i): array => $t7600Row($i, 'review'), range(1, 9)))['items']), $t7600::pick(array_map(fn (int $i): array => $t7600Row($i, 'review'), range(1, 9)))['waiting'],
    $t7600::pick([])], [[9, 7, 4, 12, 11], 3, 5, 9, ['items' => [], 'waiting' => 0]]);
check('4.5.0 menu: the state in words says who is on the move, never that Claude is working right now', array_map(
    fn (array $i): array => [$i['words'], $i['waiting']], [...$t7600::pick($t7600Waiting)['items'], ...$t7600::pick($t7600Open)['items'], ...$t7600::pick([$t7600Row(1, 'done')])['items']]),
    [[t('Ready for review'), true], [t('Claude wrote to you'), true], [t('Changes taken back'), true], [t('Waiting for Claude'), false], [t('Waiting for Claude'), false],
        [t('Waiting for Claude'), false], [t('Waiting for Claude'), false], [t('Done'), false]]);
check('4.5.0 menu: no section without the right to the requests', [$t7600::shown(['pages' => Kaleta\Admin\Modules\Pages::class]), $t7600::shown(['requests' => Kaleta\Admin\Modules\Requests::class])], [false, true]);
