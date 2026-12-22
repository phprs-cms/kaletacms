<?php
/**
 * Ready-made templates of a site part (Builder\PartTemplates): structure only, the look comes from the design system.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\SiteParts $module
 * @var string $csrf
 * @var string $type
 * @var string $language
 * @var string $variant
 * @var list<array{klic: string, nazev: string, popis: string}> $templates
 */
$params = ['type' => $type, 'language' => $language] + ($variant !== '' ? ['variant' => $variant] : []);
$preview = $app->urlIn($language, '_sekce/');
?>
<p class="napoveda"><?= e(t('A template is a clean skeleton – colours, fonts and spacing come from Site appearance. It goes into the draft of the part: adjust it in the builder and publish it; until then visitors see the published version.')) ?></p>
<div class="karty-nahledu karty-nahledu-siroke<?= ['hlavicka' => ' nahled-hlavicky', 'paticka' => ' nahled-paticky'][$type] ?? '' ?>">
	<div class="karta-volba karta-nahled karta-soucasna">
		<?= $app->view->render('admin/miniature', ['src' => $preview . 'current?template=' . $type . ($variant !== '' ? '&variant=' . rawurlencode($variant) : '')]) ?>
		<strong><?= e(t('Current')) ?></strong>
		<span><?= e(t('What visitors see now.')) ?></span>
	</div>
<?php foreach ($templates as $template): ?>
	<form class="karta-volba karta-nahled" method="post" action="<?= e($module->url('apply_template', $params)) ?>">
		<?= $csrf ?><input type="hidden" name="sablona" value="<?= e($template['klic']) ?>">
		<?= $app->view->render('admin/miniature', ['src' => $preview . $template['klic'] . '?template=' . $type]) ?>
		<strong id="sablona-<?= e($template['klic']) ?>"><?= e(t($template['nazev'])) ?></strong>
		<span><?= e(t($template['popis'])) ?><?php if ($type === 'hlavicka' && $template['klic'] === 's-listou' && $app->settings()->get('company_phone') === '' && $app->settings()->get('company_email') === ''): ?> <?= e(t('The phone and e-mail come from Business details – nothing is filled in there yet.')) ?><?php endif ?></span>
		<button class="navigace" type="submit" aria-describedby="sablona-<?= e($template['klic']) ?>"><?= e(t('Use this template')) ?></button>
	</form>
<?php endforeach ?>
</div>
<p class="navigace-radek akce-dole"><a class="navigace" href="<?= e($module->url()) ?>"><?= e(t('All site parts')) ?></a></p>
