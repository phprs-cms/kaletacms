<?php

declare(strict_types=1);

use Kaleta\Admin\Modules\Media;
use Kaleta\Core\MediaStaging;

/* ---------- 4.1.6: Media → Clean-up offers for deletion what usageSources() does not read – it must read all that is published ---------- */
$u6952Tables = static function (array $parts): array {
    preg_match_all('/\{([a-z_]+)\}/', implode(' ', $parts), $m);

    return array_unique($m[1]);
};
$u6952Sources = array_column(Media::usageSources(), 1);
check('4.1.6: every table of MediaStaging::PUBLISHED is a source of Media::usageSources', array_values(array_diff($u6952Tables(array_column(MediaStaging::PUBLISHED, 0)), $u6952Tables($u6952Sources))), []);

// and every column of it: the SQL of the table's sources names each column PUBLISHED looks into
$u6952Missing = [];
foreach (MediaStaging::PUBLISHED as [$from, $content]) {
    $table = $u6952Tables([$from])[0];
    $sql = implode(' ', array_filter($u6952Sources, static fn (string $s): bool => str_contains($s, '{' . $table . '}')));
    preg_match_all('/[a-z_]+(?!\()\b/', str_replace(['CONCAT_WS', 'v.', 't.'], '', $content), $m);
    foreach ($m[0] as $column) {
        if (preg_match('/\b' . $column . '\b/', $sql) !== 1) {
            $u6952Missing[] = $table . '.' . $column;
        }
    }
}
check('4.1.6: … with every column PUBLISHED looks into', $u6952Missing, []);

check('4.1.6: a news item found in its text and in the usage table counts once', [
    Media::usedCount([], 0), Media::usedCount([], 2), Media::usedCount([t('news item') . ' A'], 1), Media::usedCount([t('news item') . ' A', t('page') . ' B'], 0), Media::usedCount([t('news item') . ' A', t('page') . ' B'], 3),
], [0, 2, 1, 2, 4]);
