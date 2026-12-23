<?php
/**
 * The preview beside a request (4.4.0): the real page in a frame – the draft, and for a visible page also what is on the website
 * now. The links work without JavaScript too; admin.js only changes the frame instead of the page.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Requests $module
 * @var array{frames: array<string, array{title: string, draft: string, now: string, edit: string}>, chosen: string, view: 'draft'|'now', look: bool} $preview
 * @var int $id the request
 */
$frame = $preview['frames'][$preview['chosen']];
$address = fn (string $view): string => $module->url('detail', ['id' => $id, 'change' => $preview['chosen'], 'view' => $view]) . '#request-preview';
$titles = ['draft' => t('Draft: %s', $frame['title']), 'now' => t('On the website now: %s', $frame['title'])];
?>
<section class="zadost-nahled" id="request-preview" aria-label="<?= e(t('Preview')) ?>">
	<div class="zadost-nahled-lista">
		<strong data-preview-title aria-live="polite"><?= e($frame['title']) ?></strong>
		<span class="zadost-pohledy" role="group" aria-label="<?= e(t('What the preview shows')) ?>" data-preview-views<?= $frame['now'] === '' ? ' hidden' : '' ?>>
			<a href="<?= e($address('draft')) ?>" data-preview-view="draft"<?= $preview['view'] === 'draft' ? ' aria-current="true"' : '' ?>><?= e(t('Draft')) ?></a>
			<a href="<?= e($address('now')) ?>" data-preview-view="now"<?= $preview['view'] === 'now' ? ' aria-current="true"' : '' ?>><?= e(t('On the website now')) ?></a>
		</span>
		<a class="navigace" href="<?= e($frame['edit']) ?>" data-preview-edit><?= e(t('Edit')) ?></a>
	</div>
<?php if ($preview['look']): ?>
	<p class="smltxt"><?= e(t('The site also has an unpublished look, so the colours and the menu may differ from the website after publishing.')) ?></p>
<?php endif ?>
	<iframe src="<?= e($frame[$preview['view']]) ?>" title="<?= e($titles[$preview['view']]) ?>" sandbox="allow-same-origin allow-scripts" data-preview-frame data-title-draft="<?= e(t('Draft: %s', '%s')) ?>" data-title-now="<?= e(t('On the website now: %s', '%s')) ?>"></iframe>
</section>
