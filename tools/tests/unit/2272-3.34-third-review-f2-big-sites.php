<?php

declare(strict_types=1);

/* ---------- 3.34 third review F2: a big site – the sweep and the index of source_contact_id ---------- */
$f2Root = KALETA_ROOT . '/system';
$f2Apps = (string) file_get_contents($f2Root . '/src/Core/ApplicationFiles.php');
check('3.34 third review F2: the sweep runs from the clean-up once a day and reads enquiries only for a file the applications leave unlisted',
    [str_contains($f2Apps, "if (\$s->get('applications_swept_on') !== Clock::today()) {"), str_contains($f2Apps, 'while ($candidates !== [] && ($enquiries = ')],
    [true, true]);
check('3.34 third review F2: source_contact_id has its key in the schema',
    str_contains((string) file_get_contents($f2Root . '/sql/schema.sql'), 'KEY ix_applications_contact (source_contact_id)'), true);
check('4.0 SCHEMA-3: a visitor\'s request no longer sets a budget for data migrations (the resumable runs of 3.x are gone)',
    str_contains((string) file_get_contents($f2Root . '/src/Front/Kernel.php'), 'VISITOR_SECONDS'), false);
