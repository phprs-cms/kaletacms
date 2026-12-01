<?php

declare(strict_types=1);

use Kaleta\Core\ApplicationCounts;
use Kaleta\Core\ApplicationFiles;
use Kaleta\Core\ApplicationMove;
use Kaleta\Core\ApplicationReplies;
use Kaleta\Core\ApplicationRetention;
use Kaleta\Core\Applications;

/* ---------- 3.47 pre-step: Core\Applications split into ApplicationFiles, ApplicationRetention, ApplicationReplies (+ Move, Counts) ---------- */
// 3.60 (CORE-5): the forwards the split left on Core\Applications are gone – every caller names the class that does the work.
// Each moved member lives in its new class only, and no caller may bring the old name back (compared through reflection).

/** @var array<class-string, list<string>> target class => the methods that moved to it */
$p347Methods = [
    ApplicationFiles::class => ['checkUpload', 'contentFits', 'sealFile', 'writeSealed', 'markFilesSince', 'backupMissesFiles', 'headerKey', 'openSealed', 'sealedTarget', 'filePath', 'paths', 'pathFiles', 'attachmentInfo', 'attachment', 'attachments', 'attachmentsLocked', 'encodeAttachments', 'lockedCount', 'lockFiles', 'unlockFiles', 'sealPending', 'sealEntry', 'sweepOrphans', 'resealHeld', 'heldCount', 'unsealedCount', 'rowFiles'],
    ApplicationRetention::class => ['confirmedUpTo', 'confirmRetention', 'unconfirmed', 'startingRetention', 'adoptRetention', 'awaitingConfirmation', 'deletionDate', 'expired', 'dueForWarning', 'purge'],
    ApplicationReplies::class => ['storedTemplates', 'template', 'fill', 'languageOf', 'compose', 'safeName', 'confirmReceipt', 'reply', 'rejectWithTemplate'],
    ApplicationMove::class => ['movingCondition', 'movingLeft'],
    ApplicationCounts::class => ['monthCounts', 'countingChanged', 'movesIn'],
];
/** @var array<class-string, list<string>> target class => the constants that moved to it */
$p347Constants = [
    ApplicationFiles::class => ['CV_EXTENSIONS', 'CONTENT_TYPES', 'MAX_FILES', 'FOLDER', 'OLD_FOLDER', 'SEAL_BATCH', 'FILE_MAGIC', 'ORPHAN_DAYS', 'ORPHAN_SUFFIX', 'FILES_SINCE', 'DB_SEALED'],
    ApplicationRetention::class => ['WARN_DAYS', 'RETENTION_CONFIRMED', 'UNCONFIRMED_DAYS'],
    ApplicationReplies::class => ['TEMPLATES', 'TEMPLATE_LABELS', 'TEMPLATE_MAX', 'SAFE_NAME_MAX', 'BULK_MAX'],
];

$p347Wrong = [];
$p347Count = 0;
foreach ($p347Methods as $p347Class => $p347Names) {
    foreach ($p347Names as $p347Name) {
        $p347Count++;
        if (!method_exists($p347Class, $p347Name) || !(new ReflectionMethod($p347Class, $p347Name))->isPublic()) {
            $p347Wrong[] = $p347Class . '::' . $p347Name . ' missing';
        }
        if (method_exists(Applications::class, $p347Name)) {
            $p347Wrong[] = 'Applications::' . $p347Name . ' came back';
        }
    }
}
foreach ($p347Constants as $p347Class => $p347Names) {
    foreach ($p347Names as $p347Name) {
        $p347Count++;
        if (!defined($p347Class . '::' . $p347Name)) {
            $p347Wrong[] = $p347Class . '::' . $p347Name . ' missing';
        }
        if (defined(Applications::class . '::' . $p347Name)) {
            $p347Wrong[] = 'Applications::' . $p347Name . ' came back';
        }
    }
}
check('3.60 CORE-5: the members that moved out of Core\\Applications in 3.47 live only in their new classes – no forward or alias constant is left', [$p347Wrong, $p347Count], [[], 70]);

check('3.47 pre-step: the moved code answers in its new class (pure methods)', [
    ApplicationFiles::contentFits('pdf', 'application/pdf'), ApplicationFiles::sealedTarget('2026/05/abc.pdf') !== '',
    ApplicationRetention::deletionDate(['decided_at' => '2026-01-10 08:00:00'], 6), ApplicationCounts::movesIn('[{"at":"2026-03-02","to":"hired"}]', '2026-03-01', '2026-04-01')],
    [true, true, '2026-07-10', ['hired']]);
