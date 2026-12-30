<?php

use Kaleta\Builder\PageTexts;

/**
 * Texts of this page (4.0.7, Builder\PageTexts): the texts of the builder's draft in one form, by the sections of the page.
 * Made for a phone and works without JavaScript; a formatted text needs the small editor (image/editor.js), without it the
 * field stays hidden (image/admin.css) and goes back unchanged – nobody is shown HTML. 4.7.0: a picture has a file field; the
 * preview of the chosen photo and "Choose from Media" are added by image/editor.js (.texty-foto).
 *
 * @var Kaleta\Admin\Modules\Pages $module
 * @var string $csrf
 * @var int $id
 * @var string $title  the name of the page
 * @var list<array{number: int, name: string, fields: list<array<string, mixed>>}> $sections  PageTexts::sections, each field with its mark
 * @var bool $all  false = the page has more texts than one form takes
 * @var string $version  the version of the draft the form is based on
 * @var array<string, string> $errors  key of the field => what is wrong
 * @var bool $conflict  someone changed the draft meanwhile, nothing was saved
 * @var array<string, string> $now  after a conflict: what the other person wrote into a text edited here too
 * @var list<string> $lost  after a conflict: typed texts whose place is no longer on the page
 * @var bool $lostPhoto  after a conflict: a photo was chosen for a picture that is no longer on the page
 * @var list<array{text: string, field: ?string}> $samples  the sample texts still on the page, with their field in the form (4.7.0)
 * @var bool $published  the page was published from this form a moment ago
 * @var bool $visible  the page is on the site (false = hidden)
 * @var bool $changed  the form holds texts that are not saved
 * @var bool $waiting  the draft has changes that are not on the site
 * @var ?string $author  "Draft by Jana, 21:05"
 * @var bool $canPublish
 * @var string $preview  the saved draft; the page on the site when nothing waits for publishing
 * @var string $dir  dir="rtl" for a right-to-left page
 */
$marks = [];
$tokens = false;
$photos = 0;
foreach ($sections as $section) {
    foreach ($section['fields'] as $f) {
        $photos += (int) ($f['kind'] === 'photo');
        if (!in_array($f['kind'], ['locked', 'photo'], true)) {
            $marks[$f['key']] = $f['mark'];
            $tokens = $tokens || str_contains($f['value'], '{{');
        }
    }
}
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url()) ?>"><?= e(t('Back to overview')) ?></a>
	<a class="navigace" href="<?= e($module->url('edit', ['id' => $id])) ?>"><?= e(t('Page settings')) ?></a>
	<a class="navigace" href="<?= e($preview) ?>" target="_blank" rel="noopener"><?= e(t(str_contains($preview, 'build=koncept') ? 'Preview of the saved draft' : 'View on site')) ?></a></p>
<?php if ($conflict): ?>
<div class="hlaska hlaska-chyba" role="alert"><p><?= e(t('Someone else has edited this page in the meantime (or you opened it in another window).')) ?> <?= e(t('Nothing was saved yet. Your texts are still in the form, the others are up to date – check them and save again.')) ?></p>
<?php if ($lost !== []): ?>
	<p><?= e(t('These texts of yours no longer have a place on the page – copy them if you need them:')) ?></p>
<?php foreach ($lost as $text): ?>
	<blockquote class="texty-nyni"<?= $dir ?>><?= nl2br(e($text), false) ?></blockquote>
<?php endforeach ?>
<?php endif ?>
<?php if ($lostPhoto): ?>
	<p><?= e(t('There is no longer a place on the page for a photo you chose.')) ?></p>
<?php endif ?></div>
<?php elseif ($errors !== []): ?>
<p class="hlaska hlaska-chyba" role="alert"><a href="#text-<?= e(str_replace('.', '-', (string) array_key_first($errors))) ?>-pole"><?= e(t(str_ends_with((string) array_key_first($errors), '.src') ? 'Nothing was saved yet – choose another photo where it is marked.' : 'Nothing was saved yet – correct the marked texts.')) ?></a></p>
<?php endif ?>
<?php if ($samples !== []): ?>
<div class="hlaska hlaska-varovani" role="status"><p><?= $published && $visible ? e(t('Published – changes are live')) . '. ' : '' ?><?= e(t('Sample texts still on the page: %d', count($samples))) ?></p>
<ul class="texty-ukazky">
<?php foreach ($samples as $sample): ?>
	<li<?= $dir ?>><?php if ($sample['field'] !== null): ?><a href="#text-<?= e(str_replace('.', '-', $sample['field'])) ?>-pole"><?= e($sample['text']) ?></a><?php else: ?><?= e($sample['text']) ?><?php endif ?></li>
<?php endforeach ?>
</ul></div>
<?php endif ?>
<?php if ($waiting): ?>
<p class="hlaska hlaska-varovani"><?= e(t('The page has changes that are not on the site yet.')) ?><?= $author !== null ? ' ' . e($author) . '.' : '' ?><?= $canPublish ? ' ' . e(t('Publishing puts all of them on the site, not only the texts you change here.')) : '' ?></p>
<?php endif ?>
<p class="texty-uvod"><strong><?= bdi($title) ?></strong><br><?= e(t('Here you change the texts and the photos. The links of buttons, galleries, forms, components, collection lists and the layout are changed in the builder on a computer.')) ?><?= $tokens ? ' ' . e(t('The site fills in what is in double curly brackets – leave {{…}} as it is.')) : '' ?></p>
<?php if ($sections === []): ?>
<p><?= e(t('This page has no texts or photos to change here.')) ?></p>
<?php else: ?>
<form class="formular texty-stranky" method="post" action="<?= e($module->url('texts', ['id' => $id])) ?>" enctype="multipart/form-data" data-foto-nejvic="<?= (int) ini_get('max_file_uploads') ?>" data-unsaved<?= $changed ? ' data-unsaved-changed' : '' ?>>
<?= $csrf ?><input type="hidden" name="verze" value="<?= e($version) ?>"><input type="hidden" name="puvodni" value="<?= e((string) json_encode($marks)) ?>">
<noscript><p class="hlaska"><?= e(t('Texts with formatting (bold, links, lists) need JavaScript; they stay as they are.')) ?><?= $photos > ($most = (int) ini_get('max_file_uploads')) ? ' ' . e(t('At most %d new photos can be saved at once. Add the others after saving.', $most)) : '' /* image/editor.js stops such a form, PHP alone drops the rest without a word */ ?></p></noscript>
<?php foreach ($sections as $s => $section): ?>
<section aria-labelledby="texty-<?= $s ?>">
<h2 id="texty-<?= $s ?>"><span class="texty-poradi"><?= e(t('Section %d', $section['number'])) ?></span> <?= bdi(mb_strimwidth($section['name'], 0, 80, '…')) ?></h2>
<?php foreach ($section['fields'] as $f):
    $field = 'text-' . str_replace('.', '-', $f['key']);
    [$name, $hint] = PageTexts::label($f['label'] !== '' ? t($f['label']) : '');
    $label = t($f['element']) . ($f['item'] > 0 ? ' ' . $f['item'] : '') . ($name !== '' ? ' – ' . $name : '');
    $hint = $f['optional'] ? t('Saved empty, the caption is no longer offered here; it can be added again in the builder on a computer.') : (str_ends_with($f['key'], '.alt') ? t('What the photo shows, for people who cannot see it.') : $hint);
    $notes = ($hint !== '' ? ' ' . $field . '-rada' : '') . (isset($errors[$f['key']]) ? ' ' . $field . '-chyba' : '') . (isset($now[$f['key']]) ? ' ' . $field . '-nyni' : '');
    $attributes = ' id="' . e($field) . '" name="texty[' . e($f['key']) . ']"' . ($notes !== '' ? ' aria-describedby="' . e(trim($notes)) . '"' : '') . (isset($errors[$f['key']]) ? ' aria-invalid="true"' : '') . $dir;
?>
<?php if ($f['kind'] === 'locked'): ?>
<div class="texty-pole"><p class="texty-popisek"><?= e($label) ?></p>
	<p class="texty-jinde"<?= $dir ?>><?= e($f['value']) ?>…</p><span class="napoveda"><?= e(t('This text has a table, a picture or other content that is changed in the builder on a computer.')) ?></span></div>
<?php elseif ($f['kind'] === 'photo'): // 4.7.0: explicit types – with them an iPhone turns HEIC into JPG
    $element = explode('.', $f['key'])[0];
    $new = $f['chosenPreview'] !== '' ? $f['chosenPreview'] : $f['preview'];
    $problem = $errors[$f['key']] ?? ($f['again'] ? t('Choose the photo again – the browser does not keep a chosen file.') : '');
?>
<div class="texty-pole texty-foto" id="<?= e($field) ?>-pole">
	<img src="<?= e($new) ?>" alt="<?= e(t('Preview of the photo')) ?>" loading="lazy"<?= $new === '' ? ' hidden' : '' ?>>
	<label for="<?= e($field) ?>" id="<?= e($field) ?>-nazev"><?= e($label) ?> – <?= e(t($f['value'] === '' ? 'Choose a photo' : 'Replace the photo')) ?></label>
	<input type="file" id="<?= e($field) ?>" name="foto[<?= e($element) ?>]" accept="image/jpeg,image/png,image/webp,image/gif"<?= $problem !== '' ? ' aria-describedby="' . e($field) . '-chyba" aria-invalid="true"' : '' ?>>
	<input type="hidden" name="z_medii[<?= e($element) ?>]" value="<?= e($f['chosen']) ?>">
	<span class="napoveda" data-foto-stav aria-live="polite" data-nova="<?= e(t($f['decorative'] ? 'The new photo is used after you save.' : 'The new photo is used after you save. Check that its description still fits.')) ?>"><?= e($f['value'] === '' && $new === '' ? t('There is no photo here yet.') : ($f['decorative'] ? t('The photo is only decorative, it needs no description.') : '')) ?></span>
<?php if ($problem !== ''): ?>
	<span class="chyba-pole" id="<?= e($field) ?>-chyba" role="alert"><?= e($problem) ?></span>
<?php endif ?>
</div>
<?php else: ?>
<div class="texty-pole<?= $f['kind'] === 'rich' ? ' texty-formatovany' : '' ?>" id="<?= e($field) ?>-pole"><?php /* links lead here: the field itself is hidden behind its editor */ ?><label for="<?= e($field) ?>"><?= e($label) ?></label>
<?php if ($f['kind'] === 'rich'): ?>
	<textarea class="textbox" data-editor="<?= $f['type'] === 'html' ? 'texty' : 'radek' ?>"<?= $attributes ?>><?= e($f['value']) ?></textarea>
<?php elseif ($f['type'] === 'text'): ?>
	<input class="textpole siroke" type="text"<?= $f['optional'] ? ' placeholder=" "' : '' ?> maxlength="<?= (int) $f['max'] ?>" value="<?= e($f['value']) ?>"<?= $attributes ?>>
<?php else: ?>
	<textarea class="textbox" rows="<?= $f['type'] === 'inline' ? 2 : 4 ?>"<?= $f['type'] === 'html' ? '' : ' maxlength="' . (int) $f['max'] . '"' ?><?= $attributes ?>><?= e($f['value']) ?></textarea>
<?php endif ?>
<?php if ($hint !== ''): ?>
	<span class="napoveda<?= $f['optional'] ? ' texty-prazdny' : '' ?>" id="<?= e($field) ?>-rada"><?= e($hint) ?></span>
<?php endif ?>
<?php if (isset($errors[$f['key']])): ?>
	<span class="chyba-pole" id="<?= e($field) ?>-chyba" role="alert"><?= e($errors[$f['key']]) ?></span>
<?php endif ?>
<?php if (isset($now[$f['key']])): ?>
	<div class="texty-nyni" id="<?= e($field) ?>-nyni"><strong><?= e(t('Someone changed this text too. It now reads:')) ?></strong> <span<?= $dir ?>><?= nl2br(e($now[$f['key']]), false) ?></span></div>
<?php endif ?>
</div>
<?php endif ?>
<?php endforeach ?>
</section>
<?php endforeach ?>
<?php if (!$all): ?>
<p class="hlaska"><?= e(t('The page has more texts than fit here – change the rest in the builder on a computer.')) ?></p>
<?php endif ?>
<div class="texty-ulozit">
	<button class="tl" type="submit"><?= e(t('Save draft')) ?></button>
<?php if ($canPublish): ?>
	<button class="navigace" type="submit" name="publikovat" value="1"><?= e(t('Save and publish')) ?></button>
<?php if ($waiting): ?>
	<span class="napoveda"><?= e(t('Publishes the other unpublished changes too.')) ?></span>
<?php endif ?>
<?php endif ?>
</div>
</form>
<?php endif ?>
