<?php
/**
 * 3.57: bringing back the missing media and private files from the off-site copy (Core\OffsiteRestore::restoreFiles) – the
 * progress while it runs (the form submits itself: data-auto-odeslat in image/admin.js, each submission one batch) and the
 * counts at the end. A file that is on the site is never overwritten, nothing is deleted.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Module $module
 * @var string $csrf
 * @var array<string, mixed> $state
 */
$done = $state['faze'] === 'done';
$counts = [
    'media' => 'Media files brought back', 'private' => 'Private files brought back', 'present' => 'Already on the site (left as they are)',
    'skipped' => 'Skipped (not a file the site takes)', 'unused' => 'Left out (the restored site no longer uses them, or they were deleted on purpose)', 'failed' => 'Could not be brought back', 'needs_key' => 'Private files waiting for the recovery key',
    'other_key' => 'Private files encrypted with another recovery key',
];
?>
<?php if ($state['faze'] === 'list'): // 3.57.1: the listing of the copy goes on over several batches ?>
<p class="hlaska" role="status"><?= e(t('Listing the off-site copy: %d folders read, %d files found so far. Keep this page open, it continues by itself.', (int) ($state['folders'] ?? 0), (int) ($state['found'] ?? 0))) ?></p>
<?php elseif (!$done): ?>
<p class="hlaska" role="status"><?= e(t('Bringing back the files: %d of %d still to download. Keep this page open, it continues by itself.', (int) $state['waiting'], (int) $state['waiting'] + (int) $state['media'] + (int) $state['private'] + (int) $state['failed'] + (int) $state['needs_key'] + (int) $state['other_key'])) ?></p>
<?php endif ?>
<?php if (!$done): ?>
<form method="post" action="<?= e($module->url('remote_files_next')) ?>" data-auto-odeslat="400"><?= $csrf ?>
	<p><button class="tl" type="submit"><?= e(t('Continue')) ?></button></p></form>
<?php else: ?>
<p class="hlaska<?= (int) $state['failed'] > 0 || (int) $state['needs_key'] > 0 || (int) $state['other_key'] > 0 || !empty($state['incomplete']) ? ' hlaska-varovani' : ' hlaska-ok' ?>" role="status"><?= e(t('Done. Files the site had were left as they are; nothing was deleted.')) ?></p>
<?php if (!empty($state['incomplete'])): // 3.57 review (7): the listing stopped at its limit ?>
<p class="hlaska hlaska-varovani" data-offsite-incomplete><?= e(t('The off-site copy holds more files than a run lists, so not all of them were checked. Copy the rest of media/ from the storage by hand (FTP or the storage\'s own tool).')) ?></p>
<?php endif ?>
<?php endif ?>
<div class="dlazdice" data-offsite-files>
<?php foreach ($counts as $key => $label): if (!$done && !in_array($key, ['media', 'private', 'failed'], true)) { continue; } ?>
	<div class="dlazdice-polozka"><strong><?= (int) ($state[$key] ?? 0) ?></strong><span><?= e(t($label)) ?></span></div>
<?php endforeach ?>
</div>
<?php if ($done && (int) $state['needs_key'] > 0): ?>
<p class="napoveda"><?= e(t('The private files need this site\'s recovery key. Put it back in Settings → Backups and updates (Recovery key), then run Bring back missing files again – the files already here stay.')) ?></p>
<?php endif ?>
<?php if ($done && (int) ($state['unused'] ?? 0) > 0): ?>
<p class="napoveda"><?= e(t('Only files the restored database still uses come back: a medium or a private file removed from the site before the backup – an erased person\'s CV among them – stays out.')) ?></p>
<?php endif ?>
<?php if ($done && (int) $state['private'] > 0): ?>
<p class="napoveda"><?= e(t('Private files that were sealed on the old server open only with its line vault_key in config.php.')) ?></p>
<?php endif ?>
<?php if ((array) $state['errors'] !== []): ?>
<details class="pokrocile"<?= $done ? ' open' : '' ?>><summary><?= e(t('Details')) ?></summary><ul>
<?php foreach ((array) $state['errors'] as $row): ?><li><?= e((string) $row) ?></li><?php endforeach ?>
</ul></details>
<?php endif ?>
<p><a class="navigace" href="<?= e($module->url('', ['tab' => 'backups'])) ?>"><?= e(t('Back to Backups and updates')) ?></a></p>
