<?php
/**
 * A deal (3.31, Core\Deals): its stage, value, expected close, customer, company, the enquiry it came from and the
 * responsible person; Move (won, lost with a reason and a note, reopen – a lost stage reveals the reason with :has(), or is
 * chosen already when the board sent the person here, ?lose=); the stage history; the team's comments and tasks (deal:N);
 * Edit; Delete for administrators. 3.37: the record template (image/admin.css .zaznam-*) – the stage and Move in the bar (the
 * stage said once), More with Delete; the history and the comments in the main column, the facts, the responsible person,
 * Edit and the tasks in the side column.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Pipeline $module
 * @var string $csrf
 * @var array<string, mixed> $d Core\Deals::get
 * @var array{key: string, label: string, kind: string, custom: bool}|null $stage the deal's stage
 * @var list<array{key: string, label: string, kind: string, custom: bool}> $stages
 * @var string $lose a lost stage to choose in Move ('' = the deal's own)
 * @var list<array{from: ?string, to: string, at: string, user_id: ?int}> $history
 * @var array<string, string> $labels stage key => label
 * @var array<int, string> $names people by id
 * @var array<int, string> $people who may be responsible
 * @var array<int, string> $contacts
 * @var array<int, string> $companies
 * @var array<string, mixed>|null $enquiry the enquiry it came from (idp, datum, formular) – for whoever may open Enquiries
 * @var bool $canResolveEnquiry 4.0.6: the deal is closed and that enquiry still open
 * @var array<string, string> $draft a refused edit
 * @var string $currency the currency the edit form offers first
 * @var string $today
 * @var bool $canContacts
 * @var array<string, mixed> $thread Admin\CommentActions::commentThread
 * @var array<string, mixed> $tasks Admin\TaskActions::taskPanel
 * @var array<string, mixed>|null $fileBox its internal files and "Link a file" (3.49 B, Admin\Modules\InternalFiles::box); null without Internal files
 * @var array<string, mixed>|null $quoteBox its quotes and "New quote" (3.38 B, Admin\Modules\Quotes::box); null without Quotes
 * @var string|null $since 3.41: since when the open deal is in its stage (Core\Deals::stageSince); null when closed
 * @var array<string, mixed>|null $next 3.41: its next step – the open task due first (Core\Tasks::nextFor)
 * @var bool $admin
 * @var int $me
 */
use Kaleta\Admin\Modules\Pipeline;
use Kaleta\Core\Contacts;
use Kaleta\Core\Deals;

$id = (int) $d['id'];
$kind = $stage['kind'] ?? 'open';
$customer = Pipeline::contactLabel($d);
$overdue = $d['closed_at'] === null && $d['expected_close'] !== null && $d['expected_close'] < $today;
$chosen = $lose !== '' ? $lose : $d['stage'];
?>
<div class="zaznam-lista" data-record-bar>
<a class="navigace" href="<?= e($module->url() . '#deal-' . $id) ?>">← <?= e(t('The pipeline')) ?></a>
<div class="zaznam-akce">
<?php if ($kind === 'won' || $kind === 'lost'): /* 3.50 (U72): the stage is said once – by Move's select; a closed deal keeps its coloured mark */ ?>
	<span class="stitek<?= $kind === 'won' ? ' stitek-vydano' : ' stitek-chyba' ?>" data-deal-closed><?= e($labels[$d['stage']] ?? $d['stage']) ?></span>
<?php endif ?>
	<form class="obchod-presun obchod-presun-detail" id="move" method="post" action="<?= e($module->url('move')) ?>" data-deal-move>
		<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="return" value="detail">
		<label class="navod-skryte" for="obchod-etapa"><?= e(t('Stage')) ?> – <?= e(t('Move to the stage')) ?></label>
		<select id="obchod-etapa" name="stage" data-deal-stage="<?= e($d['stage']) ?>">
<?php foreach ($stages as $st): ?>
			<option value="<?= e($st['key']) ?>" data-kind="<?= e($st['kind']) ?>"<?= $st['key'] === $d['stage'] ? ' data-current' : '' ?><?= $st['key'] === $chosen ? ' selected' : '' ?>><?= e($st['label']) ?></option>
<?php endforeach ?>
		</select>
		<span class="obchod-duvod">
			<label for="obchod-duvod"><?= e(t('Why it was lost')) ?></label>
			<select id="obchod-duvod" name="lost_reason">
				<option value=""><?= e(t('Why it was lost…')) ?></option>
<?php foreach (Deals::LOST_REASONS as $key => $label): ?>
				<option value="<?= e($key) ?>"><?= e(t($label)) ?></option>
<?php endforeach ?>
			</select>
			<label for="obchod-poznamka"><?= e(t('Note (optional)')) ?></label>
			<input class="textpole siroke" type="text" id="obchod-poznamka" name="lost_note" maxlength="<?= Deals::NOTE_MAX ?>">
		</span>
		<button class="tl" type="submit"><?= e(t('Move')) ?></button>
	</form>
<?php if ($admin): ?>
	<details class="zaznam-vice" data-zavrit-mimo data-record-more><summary><?= e(t('More')) ?></summary><div class="zaznam-vice-menu">
		<form method="post" action="<?= e($module->url('delete')) ?>" data-deal-delete data-potvrdit="<?= e(t('Delete this deal for good? Its history, comments and tasks go too; the customer and the enquiry stay. This cannot be undone.')) ?>">
			<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>"><button class="navigace nebezpecne" type="submit"><?= e(t('Delete')) ?></button></form>
	</div></details>
<?php endif ?>
</div>
</div>
<div class="zaznam-obal"><div class="zaznam zaznam-fakta-prvni">
<div class="zaznam-hlavni">
<section class="obchod-historie-obal" id="history" data-deal-history>
<h2><?= e(t('History')) ?></h2>
<p class="napoveda"><?= e(t('Won and lost close the deal; moving a closed deal to an open stage opens it again.')) ?></p>
<ol class="obchod-historie">
<?php foreach ($history as $h): ?>
	<li data-history-to="<?= e($h['to']) ?>"><span class="obchod-historie-co"><?= $h['from'] === null ? e(t('Created in %s', $labels[$h['to']] ?? $h['to'])) : e(($labels[$h['from']] ?? $h['from']) . ' → ' . ($labels[$h['to']] ?? $h['to'])) ?></span>
		<span class="napoveda"><?= e(format_date($h['at'], true)) ?><?= $h['user_id'] !== null && ($names[$h['user_id']] ?? '') !== '' ? ' · ' . e($names[$h['user_id']]) : '' ?></span></li>
<?php endforeach ?>
</ol>
</section>
<?= $app->view->render('admin/comments', $thread + ['app' => $app, 'csrf' => $csrf]) ?>
</div>

<div class="zaznam-bok">
<section class="zaznam-panel" aria-labelledby="obchod-udaje-nadpis" data-deal-card>
<h2 id="obchod-udaje-nadpis"><?= e(t('Details')) ?></h2>
<dl class="poptavka">
<?php if ($d['closed_at'] !== null): ?>
	<dt><?= e(t('Closed')) ?></dt><dd><?= e(format_date($d['closed_at'])) ?></dd>
<?php endif ?>
<?php if ($d['lost_reason'] !== null): ?>
	<dt><?= e(t('Why it was lost')) ?></dt><dd data-deal-lost><?= e(t(Deals::LOST_REASONS[$d['lost_reason']] ?? $d['lost_reason'])) ?><?= $d['lost_note'] !== '' ? ' – ' . bdi($d['lost_note']) : '' ?></dd>
<?php endif ?>
	<dt><?= e(t('Value')) ?></dt><dd><?= $d['value'] !== null ? '<strong>' . e(Deals::formatValue($d['value'], $d['currency'])) . '</strong>' : '<span class="napoveda">—</span>' ?></dd>
	<dt><?= e(t('Expected close')) ?></dt><dd><?= $d['expected_close'] !== null ? e(format_date($d['expected_close'])) . ($overdue ? ' <span class="stitek stitek-chyba">' . e(t('overdue')) . '</span>' : '') : '<span class="napoveda">—</span>' ?></dd>
<?php if ($since !== null): $days = Deals::daysSince($since, $today); /* 3.41 (R5): how long in the stage, and the next step */ ?>
	<dt><?= e(t('In this stage')) ?></dt><dd data-deal-age><?= e(match ($days) { 0 => t('since today'), 1 => t('1 day (since %s)', format_date(substr($since, 0, 10))), default => t('%d days (since %s)', $days, format_date(substr($since, 0, 10))) }) ?></dd>
	<dt><?= e(t('Next step')) ?></dt><dd data-deal-next><?php if ($next !== null): ?><a href="#tasks"><?= e($next['title'] !== '' ? $next['title'] : t('(no title)')) ?></a><?= $next['due_at'] !== null ? ' · ' . e(format_date((string) $next['due_at'], substr((string) $next['due_at'], 11, 5) !== Kaleta\Core\Tasks::DEFAULT_TIME)) : '' ?><?= $next['due_at'] !== null && substr((string) $next['due_at'], 0, 10) < $today ? ' <span class="stitek stitek-chyba">' . e(t('overdue')) . '</span>' : '' ?><?php else: ?><span class="napoveda"><?= e(t('No next step')) ?> – <a href="#tasks"><?= e(t('add a task')) ?></a></span><?php endif ?></dd>
<?php endif ?>
	<dt><?= e(t('Customer')) ?></dt><dd><?= $customer !== '' ? ($canContacts ? '<a href="' . e($app->url(Contacts::adminPath((int) $d['contact_id']))) . '">' . bdi($customer) . '</a>' : bdi($customer)) : '<span class="napoveda">—</span>' ?><?= $canContacts && $d['contact_email'] !== null && $d['contact_email'] !== '' && $d['contact_email'] !== $customer ? ' · <a href="mailto:' . e($d['contact_email']) . '">' . bdi($d['contact_email']) . '</a>' : '' ?></dd>
<?php if ($d['company_id'] !== null): ?>
	<dt><?= e(t('Company')) ?></dt><dd><?= $canContacts ? '<a href="' . e($app->url(Contacts::companyAdminPath($d['company_id']))) . '">' . bdi((string) $d['company_name']) . '</a>' : bdi((string) $d['company_name']) ?></dd>
<?php endif ?>
<?php if ($d['source_enquiry_id'] !== null): ?>
	<dt><?= e(t('Came from')) ?></dt><dd data-deal-enquiry><?= $enquiry !== null ? '<a href="' . e($app->url('admin.php?module=enquiries&action=detail&id=' . (int) $enquiry['idp'])) . '">' . bdi(Kaleta\Core\RecordTitle::enquiry($enquiry)) . '</a> · ' . e(t('Enquiry #%s', (string) $enquiry['idp'])) . ' · ' . bdi((string) $enquiry['formular']) . ' · ' . e(format_date((string) $enquiry['datum'])) : e(t('Enquiry #%s', (string) $d['source_enquiry_id'])) ?>
<?php if ($canResolveEnquiry && $enquiry !== null): ?>
		<form method="post" action="<?= e($module->url('resolve_enquiry')) ?>" data-deal-resolve-enquiry><?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>"><button class="navigace" type="submit"><?= e(t('Resolve enquiry #%d too', (int) $enquiry['idp'])) ?></button></form>
<?php endif ?></dd>
<?php endif ?>
	<dt><?= e(t('Created')) ?></dt><dd><?= e(format_date($d['created_at'], true)) ?><?= $d['created_by'] !== null && ($names[$d['created_by']] ?? '') !== '' ? ' · ' . e($names[$d['created_by']]) : '' ?></dd>
</dl>
<form class="zakaznik-odpovedny" method="post" action="<?= e($module->url('save')) ?>" data-deal-owner>
	<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
	<label for="obchod-odpovedny"><?= e(t('Responsible person')) ?></label>
	<select id="obchod-odpovedny" name="owner_id"><option value="0">—</option>
<?php foreach ($people as $userId => $name): ?>
		<option value="<?= (int) $userId ?>"<?= (int) $d['owner_id'] === (int) $userId ? ' selected' : '' ?>><?= e((int) $userId === $me ? t('Me (%s)', $name) : $name) ?></option>
<?php endforeach ?>
	</select>
	<button class="navigace" type="submit"><?= e(t('Save')) ?></button>
</form>
<div class="tlacitka zakaznik-tlacitka">
	<details class="zakaznik-upravit"<?= $draft !== [] ? ' open' : '' ?>><summary><?= e(t('Edit')) ?></summary>
	<?= $app->view->render('admin/pipeline/form', ['app' => $app, 'module' => $module, 'csrf' => $csrf, 'd' => $d, 'draft' => $draft + ['currency' => $currency], 'contacts' => $contacts, 'companies' => $companies,
        'people' => $people, 'stages' => [], 'canContacts' => $canContacts, 'me' => $me]) ?>
	</details>
</div>
</section>
<?php if ($quoteBox !== null): /* 3.38 B: its quotes and New quote */ ?>
<?= $app->view->render('admin/quotes/box', ['csrf' => $csrf, 'box' => $quoteBox]) ?>
<?php endif ?>
<?php if ($fileBox !== null): /* 3.49 B: its internal files */ ?>
<?= $app->view->render('admin/internal_files/box', ['app' => $app, 'csrf' => $csrf, 'box' => $fileBox]) ?>
<?php endif ?>
<?= $app->view->render('admin/tasks_panel', $tasks + ['app' => $app, 'csrf' => $csrf]) ?>
</div>
</div></div>
