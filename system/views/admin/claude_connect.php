<?php
/**
 * "Connect Claude" on the dashboard (3.5): the MCP address with Copy, three short steps and a note when the site is not on
 * HTTPS – until Claude is connected (Core\ClaudeConnection::needsConnecting) or an administrator puts the card away with
 * Not now (4.2); Claude settings explain connecting all the time.
 *
 * @var Kaleta\Core\App $app
 * @var array{url: string, admin: bool} $connect
 */
?>
<?php // 3.32 (U36, U37): one line for whoever did not set the site up (non-administrators) – it opens on a click ?>
<details class="ask-claude pripojit-claude" id="pripojit-claude" aria-labelledby="pripojit-claude-nadpis"<?= $connect['admin'] ? ' open' : '' ?>>
	<summary><h2 id="pripojit-claude-nadpis"><?= e(t('Connect Claude')) ?></h2></summary>
<?php if ($connect['admin']): ?>
	<form class="pruvodce-skryt" method="post" action="<?= e($app->url('admin.php?action=hide_first_steps')) ?>"><?= $app->session->csrfField() ?><input type="hidden" name="list" value="claude"><button class="navigace" type="submit" aria-label="<?= e(t('Not now') . ': ' . t('Connect Claude')) ?>"><?= e(t('Not now')) ?></button></form>
<?php endif ?>
	<p class="smltxt"><?= e(t('Build and edit the site by talking to Claude. Connect it once – it takes a minute – and Claude works on the site in your name and with your permissions.')) ?></p>
	<?= $app->view->render('admin/mcp_address', ['url' => $connect['url'], 'id' => 'mcp-adresa-prehled', 'note' => true]) ?>
	<ol>
		<li><?= e(t('In the Claude app open Settings → Connectors → Add custom connector.')) ?></li>
		<li><?= e(t('Paste the address above as the connector URL and add it.')) ?></li>
		<li><?= e(t('Claude sends you here to sign in. Choose what it may do – then ask it anything about your site.')) ?></li>
	</ol>
	<p class="smltxt"><?= e(t('Claude Code or another tool without sign-in? Create a personal token in')) ?> <a href="<?= e($app->url('admin.php?action=account&tab=claude')) ?>"><?= e(t('My account')) ?></a>.<?php if ($connect['admin']): ?> <a href="<?= e($app->url('admin.php?module=claude_settings#how-to-connect')) ?>"><?= e(t('Claude settings')) ?></a><?php endif ?></p>
</details>
