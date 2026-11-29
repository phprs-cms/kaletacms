<?php
/**
 * 3.57: the encrypted database copies of the off-site folder (Core\OffsiteRestore::listBackups) – this site's and other sites',
 * newest first, each with a button that downloads it into storage/zalohy/ for the restore of the Backups tab. Nothing is
 * restored on this page.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Module $module
 * @var string $csrf
 * @var list<array{name: string, size: int, made: ?string, mark: string, own: bool}> $copies
 * @var list<string> $local the backups in storage/zalohy/ already
 */
?>
<p><?= e(t('These are the encrypted database copies in the off-site folder. Download the one you want back – it then waits in the list of backups, where you enter the recovery key and click Restore. Restoring saves the current state to a new backup first.')) ?></p>
<?php if ($copies === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'nastaveni', 'heading' => t('No off-site database copy yet'), 'text' => t('The off-site folder holds no encrypted database copy. Check the folder or bucket in the settings – it must be the one the old site sent its copies to.')]) ?>
<?php else: ?>
<form method="post" action="<?= e($module->url('remote_fetch')) ?>"><?= $csrf ?>
<div class="tab-obal">
<table class="vypis" data-offsite-copies>
<thead><tr><th scope="col"><?= e(t('File')) ?></th><th scope="col"><?= e(t('Made')) ?></th><th scope="col"><?= e(t('Size')) ?></th><th scope="col"><?= e(t('Site')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($copies as $copy): ?>
<tr>
	<td><?= e($copy['name']) ?></td>
	<td class="cislo"><?php $made = $copy['made'] !== null ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $copy['made']) : false; // 3.57 review: never an exception from a name ?><?= $made !== false ? e(format_date($made, true)) : '–' ?></td>
	<td class="cislo"><?= format_count($copy['size'] / 1024) ?> kB</td>
	<td><?= e($copy['own'] ? t('this site') : ($copy['mark'] !== '' ? t('another site (%s)', $copy['mark']) : t('a copy from before 3.46'))) ?></td>
	<td class="akce"><?php if (in_array($copy['name'], $local, true)): ?><?= e(t('downloaded')) ?><?php else: ?><button class="navigace" type="submit" name="soubor" value="<?= e($copy['name']) ?>"><?= e(t('Download for restore')) ?></button><?php endif ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
</form>
<p class="napoveda"><?= e(t('A copy of another site is the one to pick on a new server that replaces it. The recovery key of that site opens it; this site\'s accounts and settings are replaced by the ones in the copy – only the storage settings entered here stay.')) ?></p>
<?php endif ?>
<p><a class="navigace" href="<?= e($module->url('', ['tab' => 'backups'])) ?>"><?= e(t('Back to Backups and updates')) ?></a></p>
