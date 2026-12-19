<?php

declare(strict_types=1);

/* ---------- 4.1.2 (N175): only a pure stop of a newsletter goes past the guardrails ---------- */
check('4.1.2 N175: pause or unschedule alone is a stop; a send, a time, both together, or the same words for another tool are not', array_map(
    fn (array $call): bool => Kaleta\Mcp\Confirmation::isStop(...$call), [
        ['send_newsletter', ['id' => 3, 'pause' => true]], ['send_newsletter', ['id' => 3, 'unschedule' => true]], ['send_newsletter', ['id' => 3]], ['send_newsletter', ['id' => 3, 'pause' => false]],
        ['send_newsletter', ['id' => 3, 'pause' => true, 'at' => '2099-01-01 08:00']], ['send_newsletter', ['id' => 3, 'pause' => true, 'unschedule' => true]],
        ['delete_newsletter', ['id' => 3, 'pause' => true]], ['trash_page', ['id' => 3, 'unschedule' => true]]]), [true, true, false, false, false, false, false, false]);
