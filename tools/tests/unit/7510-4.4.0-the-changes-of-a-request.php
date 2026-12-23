<?php

declare(strict_types=1);

// 4.4.0: the changes of a request (Admin\RequestChanges) – which journal rows belong to it, and values a person can read.
$t7510 = Kaleta\Admin\RequestChanges::class;
$t7510call = fn (string $method, mixed ...$a): mixed => (new ReflectionMethod($t7510, $method))->invoke(null, ...$a);
// a status row of the journal: [journal id, session, call, request, before, after, connection]
$t7510turns = fn (array $rows, int $id): array => $t7510call('turns', array_map(fn (array $r): array => array_combine(['id', 'session_id', 'call_no', 'request', 'was', 'now', 'connection'], $r + [6 => 'Claude · jana']), $rows), $id);
$t7510turn = function (array $rows, int $id) use ($t7510turns): array { $turns = $t7510turns($rows, $id); return $turns[count($turns) - 1] ?? ['scope' => 'none']; }; // the last one
$t7510short = fn (array $t): string => $t['scope'] . ' ' . $t['from'] . '-' . $t['to'] . ' ' . implode(',', $t['sessions']);
check('4.4.0 changes: from the start to the finish', $t7510short($t7510turn([[10, 1, 1, 7, 'new', 'in_progress'], [20, 1, 5, 7, 'in_progress', 'done']], 7)), 'request 10-20 1');
check('4.4.0 changes: a request finished before and one after do not matter', $t7510short($t7510turn([[1, 1, 1, 6, 'new', 'in_progress'], [9, 1, 2, 6, 'in_progress', 'done'], [10, 1, 3, 7, 'new', 'in_progress'],
    [20, 1, 5, 7, 'in_progress', 'done'], [30, 1, 6, 8, 'new', 'in_progress']], 7)), 'request 10-20 1');
check('4.4.0 changes: another one open in the same session, or touched meanwhile – the session', [
    $t7510turn([[1, 1, 1, 6, 'new', 'in_progress'], [10, 1, 3, 7, 'new', 'in_progress'], [20, 1, 5, 7, 'in_progress', 'done']], 7)['scope'],
    $t7510turn([[10, 1, 3, 7, 'new', 'in_progress'], [15, 1, 4, 8, 'new', 'done'], [20, 1, 5, 7, 'in_progress', 'done']], 7)['scope']], ['session', 'session']);
check('4.4.0 changes: a question left open in an earlier session, and the work of another connection, change nothing', [
    $t7510turn([[1, 1, 1, 6, 'new', 'in_progress'], [10, 2, 3, 7, 'new', 'in_progress'], [20, 2, 5, 7, 'in_progress', 'done']], 7)['scope'],
    $t7510turn([[10, 1, 3, 7, 'new', 'in_progress'], [15, 2, 1, 8, 'new', 'in_progress', 'Claude · petr'], [20, 1, 5, 7, 'in_progress', 'done']], 7)['scope']], ['request', 'request']);
check('4.4.0 changes: started by one connection and finished by another; straight to done; never finished; unknown', [
    $t7510short($t7510turn([[10, 1, 3, 7, 'new', 'in_progress'], [20, 2, 5, 7, 'in_progress', 'done', 'Claude · petr']], 7)), $t7510turn([[20, 1, 5, 7, 'new', 'new'], [21, 1, 5, 7, 'new', 'done']], 7)['scope'],
    $t7510turn([[10, 1, 3, 7, 'new', 'in_progress']], 7)['scope'], $t7510turn([[10, 1, 3, 7, 'new', 'in_progress']], 8)['scope']], ['session 0-0 1,2', 'session', 'session', 'none']);
check('4.4.0 changes: finished again – from the first word after the reply; the finishing call alone is no start', [
    $t7510short($t7510turn([[10, 1, 1, 7, 'new', 'in_progress'], [20, 1, 5, 7, 'in_progress', 'done'], [30, 2, 1, 7, 'in_progress', 'in_progress'], [40, 2, 9, 7, 'in_progress', 'done']], 7)),
    $t7510turn([[10, 1, 1, 7, 'new', 'in_progress'], [20, 1, 5, 7, 'in_progress', 'done'], [39, 2, 9, 7, 'in_progress', 'in_progress'], [40, 2, 9, 7, 'in_progress', 'done']], 7)['scope']], ['request 30-40 2', 'session']);
check('4.4.0 changes: every finished turn is there, oldest first; work after the last finish is not yet', array_map($t7510short, $t7510turns([[10, 1, 1, 7, 'new', 'in_progress'], [20, 1, 5, 7, 'in_progress', 'done'],
    [30, 2, 1, 7, 'in_progress', 'in_progress'], [40, 2, 9, 7, 'in_progress', 'done'], [50, 3, 1, 7, 'in_progress', 'in_progress']], 7)), ['request 10-20 1', 'request 30-40 2']);
// only the changed passages, as plain text, and a change late in a long paragraph is seen
check('4.4.0 changes: only the passages that differ, without tags', $t7510call('passages', '<h2>Prices</h2><p>Same</p><p>Old &amp; gone</p>', '<h2>Prices</h2><p>Same</p><p>New</p>'), ['Old & gone', 'New']);
$t7510long = str_repeat('word ', 150);
[$t7510a, $t7510b] = $t7510call('passages', '<p>' . $t7510long . 'costs 100 a day</p>', '<p>' . $t7510long . 'costs 200 a day</p>');
check('4.4.0 changes: a change late in a long text is shown, at most 300 characters', [str_contains($t7510a, '100 a day'), str_contains($t7510b, '200 a day'), mb_strlen($t7510b) <= 300], [true, true, true]);
check('4.4.0 changes: the same text in another layout is said in words', $t7510call('passages', '<p>Same</p>', '<div>Same</div>'), ['', t('The texts are the same – the layout, pictures or links changed.')]);
$t7510const = fn (string $name): array => (new ReflectionClassConstant($t7510, $name))->getValue();
$t7510tables = [...array_keys($t7510const('RECORDS')), ...array_keys($t7510const('BELONGS_TO')), ...$t7510const('ASIDE'), ...$t7510const('SILENT')];
check('4.4.0 changes: no journaled table is forgotten – it has a row, goes with one, or is named under the list', array_values(array_diff(Kaleta\Core\AgentJournal::TABLES, $t7510tables)), []);
check('4.4.0 changes: no table with personal data', array_values(array_intersect(Kaleta\Core\AgentJournal::PERSONAL_TABLES, $t7510tables)), []);
