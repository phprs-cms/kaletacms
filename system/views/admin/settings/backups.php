<?php
/** The "Zálohy a aktualizace" (Backups and updates) tab. */
// 3.11 (UX310-3, UX310-10): old or refused update information is said in the owner's words, the same as in System status,
// with the technical detail folded away; resetting the update history is offered only then
$staleDays = Kaleta\Core\Updater::staleDays($update);
$developer = fn (string $detail): string => '<details><summary>' . e(t('Details for your developer')) . '</summary><p>' . e($detail) . '</p></details>';
?>
<fieldset>
<legend><?= e(t('System update')) ?></legend>
<?php if (($rollbackLeft = Kaleta\Core\Updater::restoreFailed()) !== null): // 3.19.1 (N3191-4): an earlier rollback left files of two versions ?>
<div class="hlaska hlaska-chyba"><p><?= e(t('An earlier update could not put every file back, so visitors see the maintenance page. An update that installs completely clears it; a failed one leaves it as it is.')) ?></p><p><?= e($rollbackLeft) ?></p></div>
<?php endif ?>
<?php if (($cutOff = Kaleta\Core\InterruptedUpdate::message($app->settings())) !== null): // 4.0.4 (REL-2): the server ended an update before it finished ?>
<p class="hlaska hlaska-chyba"><?= e($cutOff) ?></p>
<?php endif ?>
<p><?= e(t('Installed version:')) ?> <strong><?= e($update['aktualni']) ?></strong><?php if ($update['nastaveno']): ?> · <?= e(t(['latest' => 'Latest channel', 'stable' => 'Stable channel', 'custom' => 'custom update source'][$update['channel']] ?? 'Latest channel')) ?><?php endif ?></p>
<?php if (!$update['nastaveno']): ?>
<p class="hlaska"><?= e(t('No update source is set yet. Upload a new version via FTP (overwrite all files except config.php, media/ and storage/); the database will be adjusted automatically.')) ?></p>
<?php elseif ($update['refused']): ?>
<div class="hlaska hlaska-chyba"><p><?= e(t('Kaleta refused the update information it received, so nothing is offered or installed. Usually this clears itself within a day; if it is still here after a week, write to info@kaletacms.com (include this message).')) ?></p><?= $developer((string) $update['chyba']) ?></div>
<?php elseif ($update['no_stable']): // 4.0 (REL-7): the source answers, its Stable channel has no release of this major yet ?>
<p class="hlaska hlaska-varovani"><?= e($update['chyba']) ?></p>
<?php elseif ($update['chyba'] !== null): ?>
<p class="hlaska hlaska-chyba"><?= e($update['chyba']) ?></p>
<?php elseif ($update['vyzaduje_php'] !== null): ?>
<p class="hlaska"><?= e(t('Version %s needs PHP %s or newer; the server runs PHP %s. Ask your hosting to switch the site to a newer PHP, then the update will be offered here.', $update['vyzaduje_php']['verze'], $update['vyzaduje_php']['min_php'], PHP_VERSION)) ?></p>
<?php elseif ($update['vyzaduje_rozsireni'] !== null): // 3.57: the release needs a PHP extension this server lacks ?>
<p class="hlaska"><?= e(Kaleta\Core\Updater::missingExtensionsText($update['vyzaduje_rozsireni']['verze'], $update['vyzaduje_rozsireni']['rozsireni'])) ?></p>
<?php elseif ($update['nova'] !== null): ?>
<div class="hlaska hlaska-ok">
	<p><strong><?= e(t(!empty($update['nova']['bezpecnostni']) ? 'Security update: version %s' : 'Version %s is available', (string) $update['nova']['verze'])) ?></strong><?= !empty($update['nova']['vydano']) ? ' (' . e(format_date((string) $update['nova']['vydano'])) . ')' : '' ?></p>
<?php if ($update['nova']['zmeny'] !== []): ?>
	<ul><?php foreach ($update['nova']['zmeny'] as $change): ?><li><?= e($change) ?></li><?php endforeach ?></ul>
<?php endif ?>
	<p><button class="tl" type="submit" name="verze" value="<?= e((string) $update['nova']['verze']) ?>" formaction="<?= e($module->url('update')) ?>" data-potvrdit="<?= e(t('Update the system? A database backup will be created first. The site will be unavailable for a few seconds.')) ?>"><?= e(t('Update to %s', $update['nova']['verze'])) ?></button></p>
</div>
<p class="napoveda"><?= e(t('The database is backed up before the update. The package is accepted only with a valid publisher signature. config.php, uploaded media and a custom PHP theme are not overwritten.')) ?></p>
<?php elseif ($update['ahead_of'] !== null): ?>
<p class="hlaska"><?= e(t('This site runs version %s, which is newer than the stable channel (%s). Nothing is offered until the stable channel moves past this version – a site never goes back to an older one. Until then, security fixes reach this site only on the Latest channel.', $update['aktualni'], $update['ahead_of'])) ?></p>
<?php elseif ($staleDays !== null): // the box below says it – never "You have the latest version" next to it ?>
<?php else: ?>
<p><?= e(t($update['channel'] === 'stable' ? 'You have the newest version of the stable channel.' : 'You have the latest version.')) ?><?= $update['overeno'] ? ' <small>' . e(t('Checked %s.', format_date((new DateTimeImmutable())->setTimestamp((int) $update['overeno']), true))) . '</small>' : '' ?></p>
<?php endif ?>
<?php if ($staleDays !== null && $update['newest'] !== null && $update['chyba'] === null): ?>
<div class="hlaska hlaska-varovani"><p><?= e(Kaleta\Core\Health::staleText($staleDays)) ?></p><?= $developer(t('The newest update information this site has received (version %s) was published on %s. The publisher refreshes it at least every %d days, so the update source may be stuck or serving an old copy.',
    $update['newest']['verze'], format_date($update['newest']['vydano']), Kaleta\Core\Updater::FRESHNESS_DAYS)) ?></div>
<?php endif ?>
<?php if ($update['nastaveno']): ?>
<p><button class="navigace" type="submit" formaction="<?= e($module->url('check')) ?>"><?= e(t('Check now')) ?></button></p>
<?php if ($update['refused'] || $staleDays !== null): ?>
<details class="pokrocile">
<summary><?= e(t('Troubleshooting')) ?></summary>
<p class="napoveda"><?= e(t('Only when Kaleta support or a refusal message above tells you to. After a reset, the next check also accepts older signed update information.')) ?></p>
<p><button class="navigace nebezpecne" type="submit" formaction="<?= e($module->url('forget_updates')) ?>" data-potvrdit="<?= e(t('Reset the update history? Use it only when you know the update source is right: the next check accepts any update information signed by the publisher, even an older one.')) ?>"><?= e(t('Reset update history')) ?></button></p>
</details>
<?php endif ?>
<?php endif ?>
<div class="radek"><span class="popisek" id="update_channel_popisek"><?= e(t('Update channel')) ?></span><div role="radiogroup" aria-labelledby="update_channel_popisek">
<div class="karty-volby karty-volby-text">
<?php foreach ([
    'latest' => ['Latest', 'A new minor version every week, with new features and fixes. Recommended for most sites.'],
    'stable' => ['Stable', 'Security fixes only, and a new minor version about once a month, after it has run on Latest. For sites that should change as little as possible.'],
] as $key => [$name, $description]): ?>
	<label class="karta-volba"><input type="radio" name="update_channel" value="<?= e($key) ?>"<?= ($values['update_channel'] === 'stable' ? 'stable' : 'latest') === $key ? ' checked' : '' ?>><strong><?= e(t($name)) ?></strong><span><?= e(t($description)) ?></span></label>
<?php endforeach ?>
</div>
<span class="napoveda"><?= e($update['channel'] === 'custom' ? t('The custom update source below is not a file named aktualizace.json, so it has no stable twin: the site follows it whatever channel you choose.') : t('A site on Stable never goes back to an older version: after switching from Latest it waits until the stable channel passes the version it runs.')) ?></span>
</div></div>
<?php $field('auto_updates', 'Install security updates automatically', 'ano', 'Recommended. Applies only to releases marked as security releases; you install regular versions yourself. The system checks for updates twice a day, backs up the database before installing and e-mails the result to the site e-mail.'); ?>
<?php $field('update_url', 'Custom update source', 'url', 'Leave empty. Enter a different address of the update list (the aktualizace.json file) only if you manage versions yourself.', 'placeholder="https://"'); ?>
</fieldset>
<?php if (($major ?? null) !== null): $majorVersion = (string) $major['verze']; $majorLabel = Kaleta\Core\Updater::versionLabel($majorVersion); // 3.15: the next major version, from its own update source; 4.0 (REL-8): a pre-release says so ?>
<fieldset id="major-update">
<legend><?= e(t('New major version')) ?></legend>
<div class="hlaska">
	<p><strong><?= e(t('Kaleta %s is available – read what changes, back up, then update.', $majorLabel)) ?></strong><?= !empty($major['vydano']) ? ' (' . e(format_date((string) $major['vydano'])) . ')' : '' ?></p>
<?php if (($major['zmeny'] ?? []) !== []): ?>
	<ul><?php foreach ($major['zmeny'] as $change): ?><li><?= e($change) ?></li><?php endforeach ?></ul>
<?php endif ?>
	<p><?= e(t('A new major version is never installed automatically, not even as a security update. Download a database backup off the server first.')) ?></p>
<?php if ($update !== null && ($majorBlocker = Kaleta\Core\Updater::majorBlocker($update, KALETA_VERSION, $app->settings(), $app->db())) !== null): // N315-3: the action checks it again, fresh; 3.60: unfinished work hides the button too ?>
	<p class="napoveda"><?= e($majorBlocker) ?></p>
<?php elseif (Kaleta\Core\Updater::phpTooOld($major)): ?>
	<p class="napoveda"><?= e(t('Version %s needs PHP %s or newer; the server runs PHP %s. Ask your hosting to switch the site to a newer PHP, then the update will be offered here.', $majorVersion, Kaleta\Core\Updater::minPhp($major), PHP_VERSION)) ?></p>
<?php elseif (($majorMissing = Kaleta\Core\PhpExtensions::missing(Kaleta\Core\PhpExtensions::fromManifest($major)['required'])) !== []): // 3.57 ?>
	<p class="napoveda"><?= e(Kaleta\Core\Updater::missingExtensionsText($majorVersion, $majorMissing)) ?></p>
<?php else: ?>
	<p><label><input type="checkbox" name="precteno" value="1"> <?= e(t('I have read what changes')) ?></label></p>
	<p><button class="navigace" type="submit" name="verze" value="<?= e($majorVersion) ?>" formaction="<?= e($module->url('update_major')) ?>" data-potvrdit="<?= e(t('Update to Kaleta %s? A database backup is created first; the update cannot be undone by a click – going back means restoring that backup and the files of this version.', $majorLabel)) ?>"><?= e(t('Back up and update to %s', $majorVersion)) ?></button></p>
<?php endif ?>
</div>
</fieldset>
<?php endif ?>

<fieldset class="sekce-vysoka">
<legend><?= e(t('Database backups')) ?></legend>
<details class="pokrocile"<?= $values['remote_backup'] !== 'vypnuto' ? ' open' : '' ?>>
<summary><?= e(t('Off-site backup copies')) ?><?= $values['remote_backup'] !== 'vypnuto' ? ' – ' . e(t('on')) : '' ?></summary>
<p class="napoveda"><?= e(t('A backup on the same server as the site does not help if you lose the hosting. Each new database backup therefore uploads itself elsewhere, and the media/ folder is copied to the same place – only new and changed files, in the background.')) ?></p>
<?php // 3.28 (D-W12, Core\RecoveryKey): the database leaves the server only encrypted – the copies wait until the recovery key is saved
$remoteOn = $values['remote_backup'] !== 'vypnuto' && $values['remote_backup'] !== '';
$keyConfirmedAt = Kaleta\Core\RecoveryKey::confirmedAt($app->settings());
$keyOnRecord = Kaleta\Core\RecoveryKey::confirmedId($app->settings()) !== '' && $recoveryState !== 'confirmed'; ?>
<div id="recovery-key-state" class="hlaska<?= $recoveryState === 'confirmed' ? ' hlaska-ok' : ($remoteOn ? ' hlaska-chyba' : '') ?>">
	<p><?= e(Kaleta\Core\RecoveryKey::describe($recoveryState, $remoteOn)) ?><?= $recoveryState === 'confirmed' && $keyConfirmedAt !== '' ? ' ' . e(t('Recovery key saved %s.', $keyConfirmedAt)) : '' ?></p>
	<p class="napoveda"><?= e(t('The database (pages, enquiries, contacts, accounts) is encrypted. The media are copied as they are – they are the site\'s public files, which any visitor can open by their address.')) ?></p>
	<p class="napoveda"><?= e(t('Private files – CVs, internal files, whistleblowing attachments and the attachments of requests and enquiries – are copied to the folder private/, each one encrypted with the recovery key.')) ?></p>
	<p class="napoveda"><?= e(t('To open the private files of the copy after losing this server, keep both the recovery key and the line vault_key of config.php: the sealed files open only with that key too.')) ?></p>
<?php if ($recoveryState !== 'confirmed'): ?>
	<p><button class="tl" type="submit" formaction="<?= e($module->url('backup_key')) ?>"><?= e(t('Show and save the recovery key')) ?></button></p>
<?php else: ?>
	<p><button class="navigace nebezpecne" type="submit" formaction="<?= e($module->url('backup_key_new')) ?>" data-potvrdit="<?= e(t('Make a new recovery key? Off-site copies wait until you have saved the new one, and copies already uploaded can still be opened only with the old key – keep it as long as you keep them.')) ?>"><?= e(t('Make a new recovery key')) ?></button></p>
<?php endif ?>
<?php if ($keyOnRecord): // the database confirmed a key this server does not have (another server, a restored database) ?>
	<p class="napoveda"><?= e(t('This site already had a recovery key, but its file is not on this server. If you kept the key, enter it under “Recovery key” below and put it back; otherwise make a new one.')) ?></p>
	<p><button class="navigace" type="submit" formaction="<?= e($module->url('backup_key_use')) ?>"><?= e(t('Put back the recovery key')) ?></button></p>
<?php endif ?>
</div>
<div class="radek"><label for="remote_backup"><?= e(t('Copy to')) ?></label><select id="remote_backup" name="remote_backup">
	<option value="vypnuto"><?= e(t('nowhere')) ?></option>
	<option value="ftp"<?= $values['remote_backup'] === 'ftp' ? ' selected' : '' ?>><?= e(t('to an FTP server with FTPS encryption (another host, home NAS)')) ?></option>
	<option value="s3"<?= $values['remote_backup'] === 's3' ? ' selected' : '' ?>><?= e(t('S3 storage (Amazon S3, Backblaze B2, Wasabi, Cloudflare R2)')) ?></option>
</select></div>
<?php // 3.19.1 (N80): FTPS checks the server's certificate through cURL; where PHP cannot, the tab says so ?>
<?php if (Kaleta\Core\RemoteBackup::ftpsVerified()): ?>
<p class="napoveda"><?= e(t('FTPS: Kaleta checks the FTP server\'s certificate, as a browser does. A server with a self-signed certificate (common on a home NAS) is refused – give it a certificate from a recognised authority, for example Let\'s Encrypt, or use S3 storage.')) ?></p>
<?php else: ?>
<p class="hlaska<?= $values['remote_backup'] === 'ftp' ? ' hlaska-varovani' : '' ?>"><?= e(t('FTPS on this server does not check the FTP server\'s certificate – PHP here lacks cURL with FTPS. The copy is encrypted, but someone on the network path could pose as the FTP server and get the password and the backups. Prefer S3 storage, or ask the hosting for the PHP cURL extension.')) ?></p>
<?php endif ?>
<?php
$field('backup_host', 'Server', 'text', 'FTP: ftp.example.com. S3: the storage endpoint, e.g. s3.eu-central-1.amazonaws.com or s3.eu-central-003.backblazeb2.com.', 'maxlength="150" autocomplete="off"');
$field('backup_user', 'User name / access key', 'text', '', 'maxlength="190" autocomplete="off"');
?>
<div class="radek"><label for="backup_password"><?= e(t('Password / secret key')) ?></label><div><input class="textpole siroke" type="password" id="backup_password" name="backup_password" value="" autocomplete="new-password" placeholder="<?= $values['backup_password'] !== '' ? e(t('saved – enter a new one only to change it')) : '' ?>">
<?php if ($values['backup_password'] !== ''): ?>
	<label><input type="checkbox" name="backup_password_smazat" value="1"> <?= e(t('Remove saved password')) ?></label>
<?php endif ?>
</div></div>
<?php
$field('backup_folder', 'Folder / bucket', 'text', 'FTP: folder for backups (created if missing). S3: bucket name, optionally bucket/folder.', 'maxlength="150"');
$field('backup_region', 'Region (S3 only)', 'text', 'For example eu-central-1. For Cloudflare R2 enter auto.', 'maxlength="40" style="width:180px"');
?>
<?php $field('backup_media', 'Copy the media too', 'ano', 'Uploaded images and files go to the folder media/ of the same target. A file deleted on the site stays in the copy.'); ?>
<?php $field('backup_remote_days', 'Keep off-site copies (days)', 'cislo', 'Database copies of this site older than this, and private files removed from the site that long ago, are deleted from the target, so erased personal data does not stay there. Only the copies this site uploaded since 3.46 are deleted – never another site\'s in the same folder (give each site its own) and never older ones. 0 = Kaleta deletes none – then set a lifecycle rule on the bucket.', 'min="0" max="3650"'); ?>
<?php if ($remoteStatus !== ''): [$when, $how] = explode('|', $remoteStatus, 2) + [1 => '']; ?>
<p class="hlaska<?= $how === 'ok' ? ' hlaska-ok' : ' hlaska-chyba' ?>"><?= e(match ($how) {
    'ok' => t('The last copy was uploaded %s.', $when),
    Kaleta\Core\RemoteBackup::PAUSED => t('The backup of %s was not copied off the server: off-site copies are paused until the recovery key is saved.', $when),
    default => t('The last attempt %s failed: %s', $when, t($how)),
}) ?></p>
<?php endif ?>
<?php if ($mediaStatus !== '' && $values['backup_media'] === '1'): $copy = Kaleta\Core\RemoteBackup::copyState($mediaStatus); ?>
<p class="hlaska<?= $copy['result'] === 'ok' ? ($copy['waiting'] === 0 ? ' hlaska-ok' : '') : ' hlaska-chyba' ?>"><?= e(match (true) {
    $copy['result'] === 'skipped' => t('Media: %d file(s) could not be copied, the first is %s (checked %s). Check the name and the permissions of the file and what the storage accepts, then click “Create backup now” to try again.', $copy['skipped'], Kaleta\Core\RemoteBackup::firstSkipped(Kaleta\Core\RemoteBackup::MEDIA_MANIFEST) ?: '–', $copy['at']),
    $copy['result'] !== 'ok' => t('Media: the last attempt %s failed: %s', $copy['at'], t($copy['text'])),
    $copy['waiting'] === 0 => t('Media: the copy is complete (checked %s).', $copy['at']),
    default => t('Media: %d files are still waiting – the copy continues in the background.', $copy['waiting']),
}) ?></p>
<?php endif ?>
<?php $privateStatus = $app->settings()->get('remote_private_status'); // 3.46 (N165): the private folders, encrypted
if ($privateStatus !== '' && $remoteOn): $copy = Kaleta\Core\RemoteBackup::copyState($privateStatus); ?>
<p class="hlaska<?= $copy['result'] === 'ok' ? ($copy['waiting'] === 0 ? ' hlaska-ok' : '') : ($copy['result'] === Kaleta\Core\RemoteBackup::PAUSED ? '' : ' hlaska-chyba') ?>"><?= e(match (true) {
    $copy['result'] === Kaleta\Core\RemoteBackup::PAUSED => t('Private files: waiting for the recovery key – nothing private leaves the server unencrypted.'),
    $copy['result'] === 'skipped' => t('Private files: %d file(s) could not be copied, the first is %s (checked %s). Check the name and the permissions of the file and what the storage accepts, then click “Create backup now” to try again.', $copy['skipped'], Kaleta\Core\RemoteBackup::firstSkipped(Kaleta\Core\RemoteBackup::PRIVATE_MANIFEST) ?: '–', $copy['at']),
    $copy['result'] !== 'ok' => t('Private files: the last attempt %s failed: %s', $copy['at'], t($copy['text'])),
    $copy['waiting'] === 0 => t('Private files: the encrypted copy is complete (checked %s).', $copy['at']),
    default => t('Private files: %d files are still waiting – the copy continues in the background.', $copy['waiting']),
}) ?></p>
<?php endif ?>
<?php if ($remoteOn && Kaleta\Core\RemoteBackup::waitsForCron($app->settings())): // 4.0.4: this server leaves the copy of files to cron ?>
<p class="hlaska hlaska-chyba"><?= e(t('New media and private files are not being copied: this server copies them only from cron, and no cron is running. Set it up with the address in System status.')) ?></p>
<?php endif ?>
<?php if ($remoteOn && ($undeleted = Kaleta\Core\RemoteBackup::undeletedPrivate()) > 0): // 3.46.1 (re-audit M4) ?>
<p class="hlaska hlaska-chyba"><?= e(t('Private files: %d files removed from the site could not be deleted from the off-site copy – the target refuses deletion. Allow deleting in the folder private/, or delete them there by hand; Kaleta keeps trying.', $undeleted)) ?></p>
<?php endif ?>
<p class="napoveda"><?= e(t('Save the settings, then click “Create backup now” – the copy uploads right away and you will see whether the connection works.')) ?></p>
<?php if (Kaleta\Core\RemoteBackup::isOn($app->settings())): // 3.57: the copy comes back – the database through the guarded restore below, then the missing files ?>
<div id="offsite-restore" class="hlaska">
	<p><strong><?= e(t('Restore from the off-site copy')) ?></strong></p>
	<p class="napoveda"><?= e(t('List the encrypted database copies in the off-site folder and download one – it appears in the list of backups below, where you enter the recovery key and click Restore. Afterwards bring back the media and private files the site lacks: files that are here are never overwritten and nothing is deleted.')) ?></p>
	<p><button class="navigace" type="submit" formaction="<?= e($module->url('remote_list')) ?>"><?= e(t('Show the off-site database copies')) ?></button>
	<button class="navigace" type="submit" formaction="<?= e($module->url('remote_files')) ?>" data-potvrdit="<?= e(t('Bring back the media and private files the site lacks from the off-site copy? Files that are on the site stay as they are; nothing is deleted.')) ?>"><?= e(t('Bring back missing files')) ?></button></p>
</div>
<?php endif ?>
</details>
<?php $field('auto_backups', 'Automatic backups', 'ano', 'Every day something changed on the site, otherwise once a week – while an administrator works in the administration or cron runs. The last 10 backups are kept, none older than 30 days.'); ?>
<p><button class="tl" type="submit" formaction="<?= e($module->url('backup')) ?>"><?= e(t('Create backup now')) ?></button></p>
<?php if ($keyOnRecord || array_filter($backups, fn (array $b): bool => Kaleta\Core\Backup::encrypted($b['soubor'])) !== []): // 3.28: an off-site copy uploaded back (….enc) ?>
<div class="radek"><label for="recovery_key"><?= e(t('Recovery key')) ?></label><div><input class="textpole siroke" type="password" id="recovery_key" name="recovery_key" value="" autocomplete="off" spellcheck="false" placeholder="KBK1-…">
	<span class="napoveda"><?= e(t('Only for an encrypted backup (….enc): enter the recovery key of the site it comes from, then click Restore at that backup. This site\'s own key is used when you leave it empty.')) ?></span></div></div>
<?php endif ?>
<?php if ($backups !== []): ?>
<div class="tab-obal">
<table class="vypis vypis-karty">
<thead><tr><th scope="col"><?= e(t('File')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php $filesSince = $app->settings()->get(Kaleta\Core\ApplicationFiles::FILES_SINCE);
// 3.46 (N156): before the restore, what it loses since the backup and what it keeps from today – review L9: seven queries for
// the whole list; review L8: the time from the backup's first line, the promise of today's sign-in only for this site's backup
$backupTimes = array_map(fn (array $b): ?string => Kaleta\Core\RestoreLedger::backupTime($b['soubor']), $backups);
$previews = Kaleta\Core\RestoreLedger::previewMany($app->db(), array_values($backupTimes)); ?>
<?php foreach (array_values($backups) as $backupIndex => $z):
	// 3.34 second review N9: a database backup older than the first encrypted CV or the move of applications misses what only the disk holds
	$missesCvs = Kaleta\Core\ApplicationFiles::backupMissesFiles((int) $z['cas'], $filesSince);
	$undoes = Kaleta\Core\RestoreLedger::previewText($previews[$backupIndex], Kaleta\Core\RestoreLedger::backupOrigin($app->db(), $z['soubor'])); ?>
<tr>
	<td class="vypis-adresa"><?= e($z['soubor']) ?><?php if ($missesCvs): ?> <span class="stitek" data-backup-misses-cvs title="<?= e(t('Older than the first encrypted CV of a job application on this site.')) ?>"><?= e(t('before the CVs')) ?></span><?php endif ?><?php if (Kaleta\Core\Backup::encrypted($z['soubor'])): // 3.31.1: uploaded back for a restore – it does not count as a backup made here ?> <span class="stitek" title="<?= e(t('An encrypted off-site copy uploaded back for a restore. It does not count as a backup made on this server.')) ?>"><?= e(t('uploaded copy')) ?></span><?php endif ?><br><?php /* 4.0.5: under the name – with columns of their own the long name and the three buttons never fit beside each other */ ?><span class="smltxt"><?= e(t('Vytvořena')) ?> <?= e(format_date((new DateTimeImmutable())->setTimestamp((int) $z['cas']), true)) ?> · <?= format_count($z['velikost'] / 1024) ?> kB</span></td>
	<td class="akce akce-radek"><button class="navigace" type="submit" formaction="<?= e($module->url('download_backup')) ?>" name="soubor" value="<?= e($z['soubor']) ?>"><?= e(t('Download')) ?></button> <button class="navigace" type="submit" formaction="<?= e($module->url('restore_backup')) ?>" name="soubor" value="<?= e($z['soubor']) ?>" data-restore-undoes data-potvrdit="<?= e(t('Restore the database from this backup? Everything added to the site since it was created (pages, news, enquiries, settings) will be lost. The current state is saved to a new backup first.') . ' ' . $undoes . ($missesCvs ? ' ' . t('This backup is older than the first encrypted CV of a job application here: applications received after it are not in it and their CVs cannot be opened after the restore (the files are removed after %d days); applications moved from Enquiries after it come back as enquiries, and their CVs open from the encrypted copies while the encryption key stays the same.', Kaleta\Core\ApplicationFiles::ORPHAN_DAYS) : '')) ?>"><?= e(t('Restore')) ?></button> <button class="navigace nebezpecne" type="submit" formaction="<?= e($module->url('delete_backup')) ?>" name="soubor" value="<?= e($z['soubor']) ?>" data-potvrdit="<?= e(t('Delete backup?')) ?>"><?= e(t('Delete')) ?></button></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php endif ?>
<p><button class="navigace" type="submit" formaction="<?= e($module->url('media_backup')) ?>"><?= e(t('Download media backup (ZIP)')) ?></button></p>
<p class="napoveda"><?= e(t('The database backup contains pages, news, settings and users; uploaded images are in the media backup. Backups are stored in the backups folder storage/zalohy/, which is not accessible from the web – download copies off the server too.')) ?></p>
<details class="pokrocile">
<summary><?= e(t('How to restore the site after losing the hosting')) ?></summary>
<ol>
	<li><?= e(t('Install Kaleta on the new hosting with the same table prefix (ka_ unless you changed it) and any starter site.')) ?></li>
	<li><?= e(t('Copy the line with vault_key from the old site\'s config.php into the new config.php, in place of the one the installer wrote – without it the connector secrets, whistleblowing reports and sealed private files in the backup cannot be read.')) ?></li>
	<li><?= e(t('Here in Backups, under Off-site backup copies, fill in the same storage as the old site (Copy to, Server, user, password, folder or bucket) and save.')) ?></li>
	<li><?= e(t('Click “Show the off-site database copies” and download the newest copy of the old site.')) ?></li>
	<li><?= e(t('Enter the recovery key you saved, then click Restore at that copy. Without the recovery key an encrypted backup cannot be restored. Then sign in with the accounts from the backup.')) ?></li>
	<li><?= e(t('Click “Bring back missing files” – the media and the private files (CVs, internal files, attachments) come back from the copy.')) ?></li>
</ol>
<p class="napoveda"><?= e(t('Without a connection to the storage: upload kaleta-….sql.gz.enc from your copy over FTP into the backups folder storage/zalohy/ and the media/ folder into the root of the site, then restore it here with the recovery key.')) ?></p>
<p class="napoveda"><?= e(t('Moving a site to another Kaleta installation without accounts and secrets is simpler with Export of the whole site and Import from Kaleta (Import and export).')) ?></p>
</details>
</fieldset>

<fieldset id="sifrovaci-klic">
<legend><?= e(t('Encryption key')) ?></legend>
<?php // 3.15 (N42, Core\Vault): where the key of the encrypted secrets is – never the key itself ?>
<p class="hlaska<?= ['config' => ' hlaska-ok', 'missing' => ' hlaska-chyba', 'pending' => ' hlaska-varovani'][$vaultState] ?? '' ?>"><?= e(Kaleta\Core\Vault::describe($vaultState)) ?></p>
<?php if ($vaultState === 'config'): // N315-6: the move cannot change what older backups hold ?>
<p class="napoveda"><?= e(t('Backups made before the move still hold the old key with the data – delete them, or keep them as safe as config.php.')) ?></p>
<?php endif ?>
<?php if (in_array($vaultState, ['database', 'pending'], true)): ?>
<p><button class="navigace" type="submit" formaction="<?= e($module->url('vault_move')) ?>" data-potvrdit="<?= e(t('Move the encryption key to config.php and encrypt the stored secrets and reports again?')) ?>"><?= e(t('Move the encryption key out of the database')) ?></button></p>
<?php endif ?>
<p class="napoveda"><?= e(t('Once the key is in config.php, restoring the database on another server also needs this site\'s config.php – keep a copy of it with your backups, somewhere safe.')) ?></p>
</fieldset>
<fieldset id="podpisovy-klic">
<legend><?= e(t('Signing key')) ?></legend>
<?php // 3.19.1 (N84, Core\SigningKey): withdraws every link the site signed – the only way to call back a shared preview link early ?>
<p><?= e(t('The site signs the links it hands out with its own key – shared previews of drafts, downloads of gated documents, unlocked password-protected pages. A new key withdraws all of them at once, for example when a preview link went to the wrong person.')) ?></p>
<?php $signingConsequences = implode('; ', array_map(fn (string $c): string => t($c), Kaleta\Core\SigningKey::CONSEQUENCES)); ?>
<p class="napoveda"><?= e(t(Kaleta\Core\SigningKey::NOTE)) ?></p>
<?php if (in_array($vaultState, ['pending', 'missing'], true)): ?>
<p class="napoveda"><?= e(t('A new signing key can be made once the encryption key above is sorted out.')) ?></p>
<?php else: ?>
<p><button class="navigace nebezpecne" type="submit" formaction="<?= e($module->url('new_signing_key')) ?>" data-potvrdit="<?= e(t('Make a new signing key? This stops working at once: %s.', $signingConsequences) . ' ' . t(Kaleta\Core\SigningKey::NOTE)) ?>"><?= e(t('Make a new signing key')) ?></button></p>
<?php endif ?>
</fieldset>
