<?php
/**
 * A new request to Claude (2.15): the title, what should change, what it is about (a page, a news item, a collection
 * item, or a pasted address) and up to five files, private until Claude places one on the site.
 * 4.6.0: it can start filled in, and comes back with what was typed when it was refused (Modules\Requests::form).
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Requests $module
 * @var string $csrf
 * @var array{title: string, text: string, about: string, about_url: string} $typed
 * @var array<string, string> $errors text or prilohy => why the request was not saved
 * @var string|null $aboutTitle the name of the record in $typed['about'], null = none this person may open
 * @var array<int, string> $pages ids => title
 * @var array<int, string> $news idc => title
 * @var array<int, string> $items idp => "collection – item"
 * @var int $maxAttachments
 * @var string $limit the upload limit of the server
 * @var array{state: string, last_call: ?string, pickup: ?string, stalled_since: ?string} $claude whether requests reach Claude now (3.18)
 */
$reachable = Kaleta\Core\ClaudeConnection::reachable($claude);
$error = fn (string $field): string => isset($errors[$field]) ? '<span class="chyba-pole" role="alert" id="req-' . $field . '-error">' . e(t($errors[$field])) . '</span>' : '';
// 4.6.0: the groups of "It is about"; the record the form was opened for is among them even when it is not one of the newest
$groups = ['page' => ['Pages', $pages], 'news' => ['News', $news], 'item' => ['Collection items', $items]];
[$aboutType, $aboutId] = explode(':', $typed['about'], 2) + ['', ''];
if ($aboutTitle !== null) {
    $groups[$aboutType][1] += [(int) $aboutId => $aboutTitle];
}
$aboutName = $typed['about_url'] ?: ($groups[$aboutType][1][(int) $aboutId] ?? '');
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url()) ?>">← <?= e(t('All requests')) ?></a></p>
<?= $app->view->render('admin/claude_notice', ['app' => $app, 'claude' => $claude]) ?>
<form class="formular" method="post" action="<?= e($module->url('save')) ?>" enctype="multipart/form-data" data-check-sign-in<?= $typed['text'] !== '' || $errors !== [] ? ' data-unsaved-changed' : '' /* leaving it asks first */ ?>>
<?= $csrf ?>
<fieldset>
<legend><?= e(t('What should change')) ?></legend>
<p class="req-about-name" id="req-about-name"<?= $aboutName === '' ? ' hidden' : '' ?>><?= e(t('It is about')) ?>: <strong><?= bdi($aboutName) ?></strong></p>
<div class="radek"><label for="req-text"><?= e(t('Request')) ?></label><div><textarea class="textbox" id="req-text" name="text" rows="8" required maxlength="<?= Kaleta\Core\Requests::MAX_TEXT ?>" placeholder="<?= e(t('Write it as you would to a colleague: what, where on the site, and by when it matters.')) ?>" aria-describedby="<?= isset($errors['text']) ? 'req-text-error ' : '' ?>req-about-name"<?= isset($errors['text']) ? ' aria-invalid="true"' : '' ?><?= isset($errors['prilohy']) ? '' : ' autofocus' ?>><?= e($typed['text']) ?></textarea>
	<?= $error('text') ?>

	<span class="napoveda"><?= e(t('Claude reads it as a job to do as drafts – it never publishes anything by itself; you or an administrator review and publish the drafts.')) ?></span></div></div>
<div class="radek"><label for="req-title"><?= e(t('Title (optional)')) ?></label><div><input class="textpole siroke" id="req-title" name="title" maxlength="190" value="<?= e($typed['title']) ?>" placeholder="<?= e(t('e.g. Opening hours on Monday')) ?>" aria-describedby="req-title-help">
	<span class="napoveda" id="req-title-help"><?= e(t('Without a title, the first sentence of the request is used.')) ?></span></div></div>
<div class="radek"><label for="req-about"><?= e(t('It is about')) ?></label><div><select id="req-about" name="about">
	<option value=""><?= e(t('— the site in general —')) ?></option>
<?php foreach ($groups as $type => [$heading, $records]): if ($records !== []): ?>
	<optgroup label="<?= e(t($heading)) ?>"><?php foreach ($records as $id => $title): ?><option value="<?= $type ?>:<?= (int) $id ?>"<?= $typed['about'] === $type . ':' . $id ? ' selected' : '' ?>><?= e($title) ?></option><?php endforeach ?></optgroup>
<?php endif; endforeach ?>
</select>
	<input class="textpole siroke" type="text" name="about_url" maxlength="500" value="<?= e($typed['about_url']) ?>" placeholder="<?= e(t('or paste the address, e.g. /price-list')) ?>" aria-label="<?= e(t('Address of the page it is about')) ?>"></div></div>
<div class="radek"><label for="req-files"><?= e(t('Attachments')) ?></label><div><input type="file" id="req-files" name="prilohy[]" multiple<?= isset($errors['prilohy']) ? ' aria-invalid="true" aria-describedby="req-prilohy-error" autofocus' : '' ?>>
	<?= $error('prilohy') ?>

<?php if ($errors !== []): ?>
	<span class="napoveda"><strong><?= e(t('Nothing was saved. If the request has attachments, choose them again.')) ?></strong></span>
<?php endif ?>
	<span class="napoveda"><?= e(t('Up to %d files – a PDF, a photo, a document (%s each at most). They stay private and encrypted; Claude puts one into Media only when it places it on the site.', $maxAttachments, $limit)) ?></span></div></div>
</fieldset>
<p class="tlacitka"><button class="<?= $reachable ? 'tl' : 'navigace' ?>" type="submit"><?= e($reachable ? t('Save the request') : t('Save for later')) ?></button></p>
</form>
