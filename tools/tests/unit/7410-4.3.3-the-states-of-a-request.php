<?php

declare(strict_types=1);

// 4.3.3: the administration splits "done" by whether a person confirmed it; what is stored and what MCP accepts stays as it was,
// and the marks that decide it fit the column ka_request_messages.sender.
$t7410 = Kaleta\Core\Requests::class;
$t7410Marks = (new ReflectionClassConstant($t7410, 'MARKS'))->getValue();
check('4.3.3 requests: the statuses stored and over MCP are unchanged, the administration has "ready for review" besides them', [
    array_keys($t7410::STATUSES), array_diff_key($t7410::STATES, $t7410::STATUSES)['review'] ?? null, array_diff_key($t7410::STATUSES, $t7410::STATES), $t7410::canMove('new', 'review')],
    [['new', 'in_progress', 'done', 'declined'], 'Ready for review', [], false]);
check('4.3.3 requests: a mark fits the column and is never a sender of a message', [max(array_map(strlen(...), $t7410Marks)) <= 10, array_intersect($t7410Marks, ['claude', 'person'])], [true, []]);
check('4.3.3 requests: the dashboard and the console lead to the tab of the requests that wait', Kaleta\Core\PendingReview::URLS['requests_done'], 'admin.php?module=requests&status=review');
