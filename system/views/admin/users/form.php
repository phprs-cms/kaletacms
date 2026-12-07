<?php
/**
 * User: name, sign-in and role. Permissions follow from the role; manual settings are hidden in "Podrobné nastavení" (Advanced settings).
 *
 * @var Kaleta\Admin\Modules\Users $module
 * @var string $csrf
 * @var array<string, mixed> $author
 * @var array<string, string> $errors
 * @var bool $isSelf  the admin is editing their own account
 * @var array<string, string> $modules  ident => name (sections to which access is set)
 * @var list<string> $hasModules
 * @var bool $manual  access to sections is set manually (differs from the default for the role)
 * @var list<array<string, mixed>> $customRoles  roles from Uživatelé → Role (Users → Roles)
 * @var list<array<string, mixed>> $connections  the user's Claude connections (Core\SecurityHygiene::connections)
 * @var list<array{collection: string, items: list<array{id: int, name: string, language: string, email: string, visible: bool}>}> $teamChoices  records of people collections (3.14)
 * @var array{collection: array<string, mixed>, item: array<string, mixed>, chosen: bool}|null $teamRecord  the record the account is linked to now
 * @var array{page: int, item: int, enquiry: int, task: int} $owned  3.24: what the user is responsible for (Core\Handover::owned)
 * @var array<int, string> $recipients  3.24: who may take that work over
 * @var list<array<string, mixed>> $departments  3.42: Core\Departments::tree
 * @var array<int, string> $people  3.42: active accounts without this one (reports to, deputy)
 * @var list<array<string, mixed>> $absences  3.42: Core\Absences::upcoming of this account
 */
$error = fn (string $field): string => isset($errors[$field]) ? '<span class="chyba-pole" role="alert">' . e(t($errors[$field])) . '</span>' : '';
$role = [
    // 3.45 (CPO 6, R7): a neutral name – the base level is also the office worker who writes no news
    0 => ['Team member', 'Works in the sections given to them (Detailed settings, or a role); writes and edits only their own news, which an editor publishes.'],
    1 => ['Editor', 'Manages all site content – pages, news, media – and publishes.'],
    2 => ['Administrator', 'Everything, including users, appearance and site settings.'],
];
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url()) ?>"><?= e(t('Back to overview')) ?></a></p>
<?php if (($summary ?? '') !== ''): ?>
<p class="hlaska"><strong><?= e(t('What this user may do now:')) ?></strong> <?= e($summary) ?></p>
<?php endif ?>
<?php $proofPasskey = !$isSelf && ($passkeyOnly ?? false) && !($fresh ?? false); // 3.35 review L7: "Confirm with your passkey" posts to My account ?>
<form class="formular" method="post" action="<?= e($module->url('save')) ?>" autocomplete="off"<?= $proofPasskey ? ' data-klice="' . e($app->url('admin.php?action=account')) . '"' : '' ?>>
<?= $csrf ?>
<input type="hidden" name="idu" value="<?= (int) $author['idu'] ?>">
<div class="formular-hlavni">
<div class="radek">
	<label for="jmeno"><?= e(t('First and last name')) ?></label>
	<div><input class="textpole siroke" type="text" id="jmeno" name="jmeno" value="<?= e($author['jmeno']) ?>" maxlength="100"><span class="napoveda"><?= e(t('Shown with news items.')) ?></span></div>
</div>
<div class="radek">
	<label for="user"><?= e(t('User name')) ?></label>
	<div><input class="textpole" type="text" id="user" name="user" value="<?= e($author['user']) ?>" maxlength="40" size="30" required><?= $error('user') ?></div>
</div>
<div class="radek">
	<label for="email"><?= e(t('Email')) ?></label>
<?php if ($isSelf): // 3.31.2: one's own e-mail, password and second factor change in My account, which asks for the current password ?>
	<div><input class="textpole siroke" type="email" id="email" value="<?= e($author['email']) ?>" disabled>
	<span class="napoveda"><?= e(t('Change your own e-mail address, password and two-factor sign-in in My account – it asks for your current password.')) ?> <a href="<?= e($app->url('admin.php?action=account')) ?>"><?= e(t('My account')) ?></a></span></div>
<?php else: ?>
	<div><input class="textpole siroke" type="email" id="email" name="email" value="<?= e($author['email']) ?>" maxlength="190"><?= $error('email') ?></div>
<?php endif ?>
</div>
<div class="radek">
	<label for="pozice"><?= e(t('Position in the company')) ?></label>
	<div><input class="textpole siroke" type="text" id="pozice" name="pozice" value="<?= e((string) ($author['pozice'] ?? '')) ?>" maxlength="100"><span class="napoveda"><?= e(t('Shown to colleagues and in the e-mail signature.')) ?></span></div>
</div>
<div class="radek">
	<label for="phone"><?= e(t('Work phone')) ?></label>
	<div><input class="textpole" type="tel" id="phone" name="phone" value="<?= e((string) ($author['phone'] ?? '')) ?>" maxlength="30"><?= $error('phone') ?></div>
</div>
<div class="radek">
	<label for="department_id"><?= e(t('Department')) ?></label>
	<div><select id="department_id" name="department_id">
		<option value=""><?= e(t('none')) ?></option>
<?php foreach ($departments ?? [] as $d): ?>
		<option value="<?= $d['id'] ?>"<?= (int) ($author['department_id'] ?? 0) === $d['id'] ? ' selected' : '' ?>><?= e(str_repeat('– ', $d['depth']) . $d['name']) ?></option>
<?php endforeach ?>
	</select> <a href="<?= e($module->url('departments')) ?>"><?= e(t('Departments')) ?></a></div>
</div>
<div class="radek">
	<label for="reports_to"><?= e(t('Reports to')) ?></label>
	<div><select id="reports_to" name="reports_to">
		<option value=""><?= e(t('nobody')) ?></option>
<?php foreach ($people ?? [] as $uid => $name): ?>
		<option value="<?= $uid ?>"<?= (int) ($author['reports_to'] ?? 0) === $uid ? ' selected' : '' ?>><?= e($name) ?></option>
<?php endforeach ?>
	</select><?= $error('reports_to') ?><span class="napoveda"><?= e(t('Shown in the org chart. Stands in while the user is away without a deputy, and hears about their tasks %d days overdue.', Kaleta\Core\Tasks::ESCALATE_DAYS)) ?></span></div>
</div>
<?php if (($teamChoices ?? []) !== []): ?>
<div class="radek">
	<label for="team_item_id"><?= e(t('Team record')) ?></label>
	<div><select id="team_item_id" name="team_item_id">
		<option value=""><?= e(t('automatic by e-mail')) ?></option>
<?php foreach ($teamChoices as $group): ?>
		<optgroup label="<?= e($group['collection']) ?>">
<?php foreach ($group['items'] as $choice): ?>
			<option value="<?= $choice['id'] ?>"<?= (int) ($author['team_item_id'] ?? 0) === $choice['id'] ? ' selected' : '' ?>><?= e($choice['name'] . ($choice['language'] !== '' ? ' (' . strtoupper($choice['language']) . ')' : '') . ($choice['email'] !== '' ? ' – ' . $choice['email'] : '') . ($choice['visible'] ? '' : ' – ' . t('hidden'))) ?></option>
<?php endforeach ?>
		</optgroup>
<?php endforeach ?>
	</select>
	<span class="napoveda"><?= e(t('The person\'s record the user copies their own e-mail signature from in My account. Automatically, it is the record with the same e-mail as the account.')) ?>
<?php if ($author['idu'] && empty($author['team_item_id'])): ?>
		<?= e(($teamRecord ?? null) !== null ? t('Now linked by e-mail to %s.', (string) $teamRecord['item']['nazev']) : t('No record has this e-mail now.')) ?>
<?php endif ?></span></div>
</div>
<?php endif ?>
<?php if (!$isSelf): ?>
<div class="radek">
	<label for="password"><?= e(t($author['idu'] ? 'New password' : 'Password')) ?></label>
	<div><input class="textpole" type="password" id="password" name="password" size="30" minlength="10" autocomplete="new-password">
	<label style="font-weight:normal"><input type="checkbox" data-ukaz-heslo="password"> <?= e(t('show')) ?></label><?= $error('password') ?>
	<span class="napoveda"><?= e(t('At least 10 characters.')) ?> <?= e(t($author['idu'] ? 'Leave empty if you are not changing the password.' : 'The user can change it later under My account.')) ?></span>
<?php if ($author['idu'] && array_filter($connections ?? [], fn (array $c): bool => $c['kind'] === 'token') !== []): ?>
	<input type="hidden" name="zrusit_tokeny" value="0"><label style="font-weight:normal"><input type="checkbox" name="zrusit_tokeny" value="1" checked> <?= e(t('also revoke connection tokens (Claude, API)')) ?></label>
	<span class="napoveda"><?= e(t('A token works without the password and without two-factor sign-in. If you are changing the password because you suspect misuse, leave this ticked and create the connection again afterwards.')) ?></span>
<?php endif ?>
<?php if (!$author['idu']): ?>
	<label style="font-weight:normal"><input type="checkbox" name="pozvat" value="1"> <?= e(t('Instead of a password, send an e-mail invitation – the user sets their own password')) ?></label>
<?php endif ?>
	</div>
</div>
<?php endif ?>
<?php if (!$isSelf && ($passkeyOnly ?? false)): // 3.35 review L7, M2: an administrator who signs in with a passkey only confirms with it ?>
<div class="radek">
	<span class="popisek"><?= e(t('Your passkey')) ?></span>
	<div><?php if ($fresh ?? false): ?><span class="napoveda"><?= e(t('You confirmed it with your passkey a moment ago – no password is needed for the next few minutes.')) ?></span><?php else: ?><button class="navigace" type="button" data-klic-potvrdit><?= e(t('Confirm with your passkey')) ?></button><?= $error('soucasne') ?>
	<span class="napoveda"><?= e(t('Needed only to change this user\'s e-mail, set a new password for them, turn off their two-factor sign-in or make them an administrator.')) ?> <?= e(t('Confirm first – the page reloads – then make the change and save within 10 minutes.')) ?></span>
	<p class="hlaska hlaska-chyba" data-klic-chyba hidden role="alert"></p>
	<p class="napoveda" data-klic-nepodporuje hidden><?= e(t('This browser does not support passkeys, or the site is not running on HTTPS.')) ?></p><?php endif ?></div>
</div>
<?php elseif (!$isSelf): // 3.31.2: a new password or a turned-off second factor of someone else needs the administrator's own password; 3.35: a changed e-mail too; 3.35 review L7: a new administrator too ?>
<div class="radek">
	<label for="soucasne"><?= e(t('Your current password')) ?></label>
	<div><input class="textpole" type="password" id="soucasne" name="soucasne" size="30" autocomplete="current-password"><?= $error('soucasne') ?>
	<span class="napoveda"><?= e(t('Needed only to change this user\'s e-mail, set a new password for them, turn off their two-factor sign-in or make them an administrator.')) ?></span></div>
</div>
<?php endif ?>

</div>
<div class="formular-bok">
<fieldset>
<legend><?= e(t('Roles')) ?></legend>
<div class="karty-volby karty-volby-text">
<?php foreach ($role as $value => [$name, $description]): ?>
	<label class="karta-volba">
		<input type="radio" name="admin" value="<?= $value ?>"<?= (int) $author['admin'] === $value && empty($author['role']) ? ' checked' : '' ?><?= $isSelf ? ' disabled' : '' ?>>
		<strong><?= e(t($name)) ?></strong>
		<span><?= e(t($description)) ?></span>
	</label>
<?php endforeach ?>
<?php foreach ($customRoles as $customRole): ?>
	<label class="karta-volba">
		<input type="radio" name="admin" value="r<?= (int) $customRole['idr'] ?>"<?= (int) ($author['role'] ?? 0) === (int) $customRole['idr'] ? ' checked' : '' ?><?= $isSelf ? ' disabled' : '' ?>>
		<strong><?= e($customRole['nazev']) ?></strong>
		<span><?= e($customRole['popis'] !== '' ? $customRole['popis'] : t('Custom role')) ?></span>
	</label>
<?php endforeach ?>
</div>
<p class="napoveda"><a href="<?= e($app->url('admin.php?module=roles')) ?>"><?= e(t('Custom role')) ?></a> – <?= e(t('a named set of sections, for example only Enquiries for a salesperson.')) ?></p>
<?php if ($isSelf): ?>
<p class="napoveda"><?= e(t('You cannot remove administrator rights from your own account.')) ?></p>
<?php endif ?>
</fieldset>

<details class="pokrocile"<?= $manual || $author['blokovat'] || !empty($author['url']) ? ' open' : '' ?>>
<summary><?= e(t('Detailed settings')) ?></summary>
<div class="radek">
	<label for="url"><?= e(t('User\'s website')) ?></label>
	<input class="textpole siroke" type="url" id="url" name="url" value="<?= e($author['url']) ?>" maxlength="255" placeholder="https://">
</div>
<div class="radek">
	<span class="popisek"><?= e(t('Access to areas')) ?></span>
	<div class="volby">
		<label><input type="checkbox" name="rucne" value="1"<?= $manual ? ' checked' : '' ?>> <?= e(t('set manually (otherwise by role)')) ?></label><br>
<?php foreach ($modules as $ident => $name): ?>
		<label style="margin-left:22px"><input type="checkbox" name="moduly[]" value="<?= e($ident) ?>"<?= in_array($ident, $hasModules, true) ? ' checked' : '' ?>> <?= e(t($name)) ?></label><br>
<?php endforeach ?>
		<span class="napoveda"><?= e(t('An author usually has only News, an editor all content sections, an administrator everything. With a custom role, the role\'s sections apply.')) ?> <?= e(t('Appearance is never given by default – tick it for someone who keeps the menu, the header and footer, the pop-ups and the components up to date.')) ?></span>
	</div>
</div>
<?php if ((!empty($author['totp_tajemstvi']) || !empty($passkeys)) && !$isSelf): ?>
<div class="radek">
	<span class="popisek"><?= e(t('Two-factor sign-in')) ?></span>
	<div class="volby"><span class="stitek stitek-vydano"><?= e(t('on')) ?></span><?= !empty($passkeys) ? ' <span class="stitek">' . e(t('passkeys: %d', (int) $passkeys)) . '</span>' : '' ?> <label><input type="checkbox" name="totp_reset" value="1"> <?= e(t(!empty($passkeys) ? 'reset the second factor and the passkeys (the user lost their devices and backup codes)' : 'turn off (the user lost both their phone and backup codes)')) ?></label></div>
</div>
<?php endif ?>
<?php if (!$isSelf): ?>
<div class="radek">
	<span class="popisek"><?= e(t('Block account')) ?></span>
	<div class="volby"><label><input type="checkbox" name="blokovat" value="1"<?= $author['blokovat'] ? ' checked' : '' ?>> <?= e(t('user cannot sign in')) ?></label>
<?php if ($author['blokovat'] && ($connections ?? []) !== []): // 3.39 (N112): unblocking would revive them ?>
	<input type="hidden" name="zrusit_pripojeni" value="0"><label style="font-weight:normal"><input type="checkbox" name="zrusit_pripojeni" value="1" checked> <?= e(t('when unblocking, revoke its Claude connections and personal tokens (%d) – otherwise they work again', count($connections))) ?></label>
<?php endif ?>
<?php if ($author['blokovat'] && !empty($author['blokovano_automaticky'])): ?>
	<span class="napoveda"><?= e(t('Blocked automatically on %s – nobody had used the account for %d days. Untick the box and save to reactivate the account.', format_date($author['blokovano_automaticky']), Kaleta\Core\SecurityHygiene::ACCOUNT_DAYS)) ?></span>
<?php endif ?>
<?php if (array_sum($owned ?? []) > 0): // 3.24: before the account is blocked, its work goes to someone else in the same save ?>
	<span class="napoveda"><label for="hand_over_to"><?= e(t('Responsible for %s – hand over to', Kaleta\Core\Handover::describe($owned))) ?></label>
	<select id="hand_over_to" name="hand_over_to">
		<option value=""><?= e(t('keep it with them')) ?></option>
		<option value="0"><?= e(t('nobody (unassigned)')) ?></option>
<?php foreach ($recipients as $idu => $name): ?>
		<option value="<?= (int) $idu ?>"<?= $app->request->post('hand_over_to') === (string) $idu ? ' selected' : '' ?>><?= e($name) ?></option>
<?php endforeach ?>
	</select><?= $error('hand_over_to') ?>
	<?= e(t('The list has the people who may open those sections.')) ?> <a href="<?= e($module->url('handover', ['id' => (int) $author['idu']])) ?>"><?= e(t('Hand over work')) ?></a></span>
<?php endif ?>
	</div>
</div>
<?php endif ?>
</details>
</div>
<p class="tlacitka"><input class="tl" type="submit" value="<?= e(t($author['idu'] ? 'Uložit' : 'Add user')) ?>"></p>
</form>
<?php if ($proofPasskey): ?>
<script src="<?= e($app->url('image/klice.js')) ?>?v=<?= e(KALETA_VERSION) ?>" defer></script>
<?php endif ?>
<?php if ($author['idu'] && !$author['blokovat']): // 3.42: absences with a deputy (Core\Absences) ?>
<?= $app->view->render('admin/absences', ['app' => $app, 'csrf' => $csrf, 'absences' => $absences ?? [], 'people' => $people ?? [],
    'addUrl' => $module->url('absence_add'), 'deleteUrl' => $module->url('absence_delete'), 'own' => false,
    'hidden' => '<input type="hidden" name="idu" value="' . (int) $author['idu'] . '">', 'deleteHidden' => '<input type="hidden" name="idu" value="' . (int) $author['idu'] . '">']) ?>
<?php endif ?>
<?php if ($author['idu'] && ($connections ?? []) !== []): ?>
<fieldset id="napojeni">
<legend><?= e(t('Claude connections')) ?></legend>
<p class="napoveda"><?= e(t('Personal tokens and connected applications of this account. A connection nobody has used for %d days is reported in System status; revoke what is not needed any more.', Kaleta\Core\SecurityHygiene::CONNECTION_DAYS)) ?></p>
<?php $accessLabel = array_map(fn (string $label): string => t($label), Kaleta\Front\OAuth::ACCESS_LABELS); ?>
<?php foreach ($connections as $c): ?>
<form class="vradku" method="post" action="<?= e($module->url('revoke_connection')) ?>" data-potvrdit="<?= e(t('Revoke the connection? Claude will no longer be able to sign in with it.')) ?>"><?= $csrf ?><input type="hidden" name="idu" value="<?= (int) $author['idu'] ?>"><input type="hidden" name="user" value="<?= e($author['user']) ?>">
<p><span class="stitek"><?= e($c['name']) ?></span> <span class="stitek"><?= e(t($c['kind'] === 'token' ? 'personal token' : 'connected application')) ?></span> <span class="stitek"><?= e($accessLabel[$c['access']] ?? $accessLabel['read']) ?></span>
	<?= e(t('created %s', format_date($c['created']))) ?>, <?= e($c['used'] ? t('last used %s', format_date($c['last'], true)) : t('never used')) ?>, <?= e($c['expiry'] !== null ? t('valid until %s', format_date($c['expiry'])) : t('no expiry')) ?>
	<?php if ($c['kind'] === 'token'): ?><input type="hidden" name="idt" value="<?= (int) $c['id'] ?>"><?php else: ?><input type="hidden" name="klient" value="<?= e($c['id']) ?>"><?php endif ?>
	<button class="navigace nebezpecne" type="submit"><?= e(t('Revoke')) ?></button></p>
</form>
<?php endforeach ?>
</fieldset>
<?php endif ?>
<?php if ($author['idu'] && $author['email'] !== '' && !$author['blokovat']): ?>
<div class="navigace-radek akce-dole"><form class="vradku" method="post" action="<?= e($module->url('password_link')) ?>" data-potvrdit="<?= e(t('Send the user an e-mail link to set a new password?')) ?>"><?= $csrf ?><input type="hidden" name="idu" value="<?= (int) $author['idu'] ?>"><input type="hidden" name="user" value="<?= e($author['user']) ?>"><button class="navigace" type="submit"><?= e(t('Send a new password link')) ?></button></form></div>
<?php endif ?>
