<?php
/** Kaleta unit tests 7220: 4.2.0 – the conversation of an enquiry is left out only when it repeats what the form's fields show. */
declare(strict_types=1);

use Kaleta\Core\EnquiryThread;

$t7220Fields = [['Name', 'Jane Doe'], ['Message', " Could you quote\r\nfor a  staircase? "]];
$t7220Row = ['datum' => '2026-12-20 10:00:00', 'email' => 'jane@example.com', 'data' => json_encode($t7220Fields)];
$t7220Reply = ['at' => '2026-12-20 11:00:00', 'text' => 'Yes.'];
$t7220 = static fn (array $thread, ?array $fields = null): bool => EnquiryThread::repeatsFields($thread, $fields ?? $t7220Fields);
check('4.2.0: the first message alone repeats its field – line ends and spaces do not matter', $t7220(EnquiryThread::entries($t7220Row, [], [])), true);
check('4.2.0: with a reply or a note the conversation is shown', [$t7220(EnquiryThread::entries($t7220Row, [$t7220Reply], [])), $t7220(EnquiryThread::entries($t7220Row, [], [$t7220Reply]))], [false, false]);
check('4.2.0: a text the fields do not have, a form without a message, an attachment’s name and no field at all do not count', [
    $t7220([['type' => 'customer', 'at' => '', 'entry' => ['text' => 'Something else entirely']]]),
    $t7220(EnquiryThread::entries(['data' => '[["Phone","777 111 222"],["Note",""]]'] + $t7220Row, [], []), [['Phone', '777 111 222'], ['Note', '']]),
    $t7220([['type' => 'customer', 'at' => '', 'entry' => ['text' => 'my plan.pdf']]], [['File', 'my plan.pdf', 'media/x.pdf'], 'broken', [1]]),
    $t7220(EnquiryThread::entries($t7220Row, [], []), []),
], [false, false, false, false]);
