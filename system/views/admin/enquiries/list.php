<?php
/**
 * Enquiries from the site's forms.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Enquiries $module
 * @var string $csrf
 * @var list<array<string, mixed>> $enquiries
 * @var int $total
 * @var string $filter
 * @var int $pageNumber
 * @var int $perPage
 * @var int $months
 * @var string $expiry delete | anonymise – what happens after the retention period (2.14)
 * @var int $applicationMonths retention of applications to job openings (2.11)
 * @var array{0: string, 1: int}|null $suggestion [country, months] usually kept there
 * @var string $kind the triage kind shown ('' = all but spam, '-' = not sorted yet)
 * @var int $spam enquiries marked as spam
 * @var int $waiting open enquiries waiting for the customer (3.55, Core\EnquiryWaiting::OPEN; spam left out)
 * @var int $unanswered read enquiries without an answer (4.3.3, Enquiries::unansweredCondition)
 * @var string $search
 * @var array<int, string> $users
 * @var array<int, array{id: int, stage: string, closed: bool}> $deals the deal each enquiry became (3.31, Core\Deals::forEnquiries; empty without the Pipeline)
 * @var list<array{key: string, label: string, kind: string, custom: bool}> $stages
 */
use Kaleta\Admin\Modules\Enquiries;

$stageLabels = array_column($stages, 'label', 'key');

$pageCount = (int) ceil($total / $perPage);
// a ticked consent is stored as "yes" in the site language – the preview says what it is (3.11, UX310-25)
$yes = Kaleta\Core\Language::runWith(Kaleta\Core\Language::defaults($app->settings()), fn (): string => t('yes'));
// 4.1.7: $shown = the name and the e-mail, which the row shows in its other columns
$preview = function (string $data, array $shown) use ($yes): string {
    $items = json_decode($data, true) ?: [];

    // the whole text: the list shows 140 characters of it around the searched word (mark_snippet, 3.52 A8)
    return implode(' · ', array_filter(array_map(fn (array $d): string => (string) $d[1] === $yes ? t('Consent: yes') : (string) $d[1], $items), fn (string $v): bool => mb_strlen($v) > 1 && !in_array(trim($v), $shown, true)));
};
?>
<nav class="zalozky" aria-label="<?= e(t('Enquiry status')) ?>">
<?php // 4.3.3: the tab the Dashboard leads to is there only when it has rows or is open
$counted = ['waiting' => $waiting, 'unanswered' => $unanswered];
foreach (['' => 'Všechny', 'otevrene' => 'To do'] + ($unanswered > 0 || $filter === 'unanswered' ? ['unanswered' => 'Waiting for your answer'] : []) + ['waiting' => 'Waiting for the customer', 'moje' => 'Mine', 'vyrizene' => 'Resolved'] as $key => $name): ?>
	<a href="<?= e($module->url('', array_filter(['status' => $key, 'category' => $kind, 'search' => $search]))) ?>"<?= $filter === $key ? ' class="aktivni" aria-current="true"' : '' ?><?= $key === 'waiting' ? ' data-tab-waiting' : '' ?>><?= e(t($name)) ?><?= ($counted[$key] ?? 0) > 0 ? ' (' . $counted[$key] . ')' : '' ?></a>
<?php endforeach ?>
</nav>
<form method="get" action="<?= e($app->url('admin.php')) ?>" class="stred smltxt">
	<input type="hidden" name="module" value="enquiries"><input type="hidden" name="status" value="<?= e($filter) ?>">
	<label><?= e(t('Kind')) ?>: <select name="category" data-odeslat-pri-zmene>
<?php foreach (['' => t('All kinds'), '-' => t('Not sorted')] + array_map('t', Kaleta\Core\Triage::CATEGORIES) as $key => $name): ?>
		<option value="<?= e($key) ?>"<?= $kind === $key ? ' selected' : '' ?>><?= e($name) ?><?= $key === 'spam' && $spam > 0 ? ' (' . $spam . ')' : '' ?></option>
<?php endforeach ?>
	</select></label>
	<label><?= e(t('Search (name, e-mail, text):')) ?> <input class="textpole" type="search" name="search" value="<?= e($search) ?>" size="24"></label>
	<input class="tl" type="submit" value="<?= e(t('Filter')) ?>">
<?php if ($search !== ''): ?>
	<span data-found><?= e(t('Found: %s', format_count($total))) ?></span>
<?php endif ?>
</form>
<br>
<?php if ($filter === 'unanswered' && $enquiries !== []): ?>
<p class="smltxt"><?= e(t('Read enquiries that have waited for your answer for up to 30 days: nobody has replied, the customer has answered again, or your e-mail was not delivered. Kaleta does not see replies from your own mail program – tick the enquiries you have answered there and mark them as resolved.')) ?></p>
<?php endif ?>
<?php if ($enquiries === [] && ($search !== '' || $filter !== '' || $kind !== '')): ?>
<?= $app->view->render('admin/empty', ['icon' => 'poptavky', 'heading' => t('No enquiry matches the filter.'), 'text' => t('Try another word or status.'), 'action' => [$module->url(), t('Clear filter')]]) ?>
<?php elseif ($enquiries === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'poptavky', 'heading' => t('No enquiries yet.'), 'text' => t('Add a Form element in the page builder (or the ready-made Enquiry form section) – submitted messages will appear here and arrive by e-mail.'), 'action' => [$app->url('admin.php?module=pages'), t('Open pages')]]) ?>
<?php else: ?>
<?php foreach ([1, 2] as $state): // Reopen and Mark as resolved in the row menus, outside the form of the selected ones ?>
<form method="post" id="poptavka-stav-<?= $state ?>" action="<?= e($module->url('status')) ?>"><?= $csrf ?><input type="hidden" name="stav" value="<?= $state ?>"></form>
<?php endforeach ?>
<form method="post" id="hromadne" action="<?= e($module->url('bulk')) ?>">
<?= $csrf ?>
<div class="tab-obal">
<table class="vypis vypis-strucny vypis-poptavky"<?= $search !== '' ? ' data-hledani' : '' ?>>
<thead><tr><th scope="col"><input type="checkbox" data-vybrat-vse="hromadne" aria-label="<?= e(t('Select all')) ?>"></th><th scope="col"><?= e(t('Who')) ?></th><th scope="col"><?= e(t('Content')) ?></th><th scope="col" class="vypis-navic"><?= e(t('Responsible person')) ?></th><th scope="col"><?= e(t('Status')) ?></th><th scope="col" class="cislo"><?= e(t('Date')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($enquiries as $p):
    $id = (int) $p['idp']; $state = (int) $p['stav']; $url = $module->url('detail', ['id' => $id]);
    $who = Kaleta\Core\RecordTitle::enquiryWho($p); $email = trim((string) $p['email']);
    $text = Kaleta\Core\RecordTitle::enquiryParts($p)['message'];
    $all = $preview((string) $p['data'], [$who, $email]);
    if ($text === '' || count(search_marks($all, $search)) > count(search_marks($text, $search))) { $text = $all; } // no message, or the searched word is in another field of the form
    $name = $who !== '' ? '<bdi>' . mark_words($who, $search) . '</bdi>' : '<span class="napoveda">' . e(t('(no name)')) . '</span>';
    $name = $state === 0 ? '<strong>' . $name . '</strong>' : $name; // 4.3.1: a new enquiry stands out, a resolved one carries no warning stripe
    $topic = (string) ($p['tema'] ?? ''); $topicLink = $topic !== '' && Kaleta\Front\Forms::isSafePage((string) $p['stranka']);
    // what the row has no room for: the form, the e-mail, the kind, the topic of a page that has no link, and who handles it (a narrow screen has no such column)
    $note = array_filter([bdi($p['formular']), $email !== '' ? bdi($email) : '', $p['kategorie'] !== '' ? e(t(Kaleta\Core\Triage::CATEGORIES[$p['kategorie']] ?? $p['kategorie'])) : '',
        $topic !== '' && !$topicLink ? e(t('Topic')) . ': ' . bdi($topic) : '', isset($users[(int) $p['prirazeno']]) ? e(t('Responsible person')) . ': ' . bdi($users[(int) $p['prirazeno']]) : '']); ?>
<tr>
	<td><input type="checkbox" name="oznacene[]" form="hromadne" value="<?= $id ?>" aria-label="<?= e(t('Select')) ?>: #<?= $id ?>"></td>
	<td class="vypis-nazev" data-enquiry-name><a href="<?= e($url) ?>"><?= $name ?></a><?= $search !== '' && $email !== $who && search_marks($email, $search) !== [] ? '<br><small><bdi>' . mark_words($email, $search) . '</bdi></small>' : '' ?></td>
	<td class="vypis-zprava" data-enquiry-text><?= $text !== '' ? '<a href="' . e($url) . '"><bdi>' . mark_snippet($text, $search, $search !== '' ? 60 : 200) . '</bdi></a>' : '<span class="napoveda">—</span>' ?></td>
	<td class="vypis-navic"><?= e($users[(int) $p['prirazeno']] ?? '') ?></td>
	<td class="vypis-stav"><?= Kaleta\Core\EnquiryWaiting::waits($p) ? '<span class="stitek" data-enquiry-waiting>' . e(Kaleta\Core\EnquiryWaiting::label((string) $p['waiting_since'])) . '</span>' : '<span class="stitek' . ($state === 0 ? ' stitek-koncept' : ($state === 2 ? ' stitek-vydano' : '')) . '">' . e(t(Enquiries::STATUSES[$state])) . '</span>' ?><?= (int) $p['priorita'] === 3 && $state < 2 ? ' <span class="stitek stitek-chyba">' . e(t('urgent')) . '</span>' : '' ?></td>
	<td class="cislo vypis-kdy"><?= e(format_date($p['datum'], true)) ?></td>
	<td class="akce"><button class="radek-vice" type="button" popovertarget="vice-poptavka-<?= $id ?>" aria-label="<?= e(t('More actions for %s', $who !== '' ? $who : '#' . $id)) ?>">⋯</button>
		<div class="radek-vice-menu" id="vice-poptavka-<?= $id ?>" popover>
			<span class="napoveda"><span><?= implode(' · ', $note) ?></span></span>
			<button type="submit" form="poptavka-stav-<?= $state === 2 ? 1 : 2 ?>" name="idp" value="<?= $id ?>"><?= e(t($state === 2 ? 'Reopen' : 'Mark as resolved')) ?></button>
<?php if (isset($deals[$id])): $deal = $deals[$id]; ?>
			<a href="<?= e($app->url(Kaleta\Core\Deals::adminPath($deal['id']))) ?>" data-enquiry-deal="<?= (int) $deal['id'] ?>"><?= e(t('Deal: %s', $stageLabels[$deal['stage']] ?? $deal['stage'])) ?></a>
<?php endif ?>
<?php if ($topicLink): ?>
			<a href="<?= e($p['stranka']) ?>" target="_blank" rel="noopener"><span><?= e(t('Topic')) ?>: <?= bdi($topic) ?></span></a>
<?php endif ?>
		</div></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<p class="media-hromadne"><?= e(t('With selected:')) ?>
	<button class="tl" type="submit" name="provest" value="vyridit"><?= e(t('Mark as resolved')) ?></button>
	<button class="navigace nebezpecne" type="submit" name="provest" value="smazat" data-potvrdit="<?= e(t('Delete the selected enquiries including attachments? This cannot be undone.')) ?>" data-needs-selection><?= e(t('Delete')) ?></button></p>
</form>
<?= $app->view->render('admin/paging', ['module' => $module, 'query' => ['status' => $filter, 'category' => $kind, 'search' => $search], 'page' => $pageNumber, 'pages' => $pageCount]) ?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url('csv')) ?>"><?= e(t('Download all enquiries (CSV)')) ?></a></p>
<?php endif ?>
<?php if ($app->auth()->isAdmin()): ?>
<form class="formular" method="post" action="<?= e($module->url('settings')) ?>">
<?= $csrf ?>
<?php // 3.48 B (U40): the periods of enquiries, job applications and customers are set in Settings → Privacy and cookies ?>
<div class="radek"><span class="popisek"><?= e(t('Enquiries')) ?></span><div><?= $app->view->render('admin/retention_line', ['app' => $app, 'key' => 'enquiries']) ?>
<span class="napoveda"><?= e(t('Enquiries contain personal data – they should not be kept longer than necessary.')) ?><?= $suggestion !== null ? ' ' . e(t('Job applications: usual practice in %s: %d months – check with your lawyer.', $suggestion[0], $suggestion[1])) : '' ?></span></div></div>
<div class="radek"><span></span><div><label><input type="checkbox" id="triage_assistant" name="triage_assistant" value="1"<?= $app->settings()->bool('triage_assistant') ? ' checked' : '' ?>> <?= e(t('Sort new enquiries with the writing assistant')) ?></label>
<span class="napoveda"><?= $module->hint(t('The assistant suggests the kind, the priority and a reply; the text of each enquiry is then sent to the AI provider chosen in Features – mention it in your privacy policy. Claude can sort enquiries over its connection without this.')) ?></span></div></div>
<?php // 3.12 (UX310-25): one Save for the whole form, below it – beside the job-applications field it looked as if it saved only that ?>
<p class="tlacitka"><input class="tl" type="submit" value="<?= e(t('Save settings')) ?>"></p>
</form>
<p><a class="navigace" href="<?= e($module->url('personal')) ?>"><?= e(t('Personal data request')) ?></a> – <?= e(t('find, export or erase everything about one e-mail address')) ?></p>
<?php endif ?>
