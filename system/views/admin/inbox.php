<?php
/**
 * Notifications (3.26, Admin\InboxPage): who did what where and when, newest first. An unread one is marked; opening it
 * (the link goes through action=inbox&open=<id>) marks it read and leads to its place. Plain text only, escaped.
 *
 * @var Kaleta\Core\App $app
 * @var list<array<string, mixed>> $rows  Core\Inbox::list rows
 * @var bool $more  an older page exists
 * @var int $page
 * @var int $unread
 * @var string $email  the person's e-mail choice (instant | daily | off)
 * @var string $csrf
 * @var array<string, string> $modules the sections the person may open (3.32: Core\RecordTitle::place names a record only for them)
 */
$icon = require __DIR__ . '/icons.php';
$kindIcon = ['mention' => 'komentare', 'comment' => 'komentare', 'assigned' => 'moje', 'review_due' => 'audit', 'task_due' => 'moje', 'fleet_expiry' => 'web', 'escalated' => 'moje', 'deputy_named' => 'uzivatele', 'absence_added' => 'uzivatele', 'reply_failed' => 'rozesilka'];
$emailNote = match ($email) {
    'daily' => t('You get one e-mail summary a day, in the morning.'),
    'off' => t('You get no e-mail about them – they are only here.'),
    default => t('You get an e-mail about each one right away.'),
};
?>
<div class="upozorneni-lista">
<p class="napoveda"><?= e(t('Mentions, comments on what you are responsible for, things assigned to you and review dates. Kept for 90 days.')) ?>
	<?= e($emailNote) ?> <a href="<?= e($app->url('admin.php?action=account#notifications')) ?>"><?= e(t('Change it in My account')) ?></a></p>
<?php if ($unread > 0): ?>
<form method="post" action="<?= e($app->url('admin.php?action=inbox')) ?>"><?= $csrf ?><button class="navigace" type="submit" name="read_all" value="1"><?= e(t('Mark all as read')) ?></button></form>
<?php endif ?>
</div>
<?php if ($rows === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'zvonek', 'heading' => $page > 1 ? t('No older notifications.') : t('No notifications yet.'),
    'text' => t('When a colleague mentions you, comments on what you are responsible for or assigns you something, and when a review date comes, you will see it here.'),
    'action' => $page > 1 ? [$app->url('admin.php?action=inbox'), t('Back to the newest')] : null]) ?>
<?php else: ?>
<ul class="upozorneni" data-inbox>
<?php foreach ($rows as $row):
    $place = $row['place'];
    $unreadRow = $row['read_at'] === null;
    $what = Kaleta\Core\Inbox::what($row['kind'], $row['actor_name']);
    $where = Kaleta\Core\RecordTitle::place($place, $modules); // 3.32 (U41): "Deal “Maintenance contract”" for whoever has the Pipeline, "Deal #6" otherwise
    ?>
	<li class="upozorneni-polozka<?= $unreadRow ? ' upozorneni-neprectene' : '' ?>" data-kind="<?= e($row['kind']) ?>">
		<span class="upozorneni-ikona" aria-hidden="true"><?= $icon($kindIcon[$row['kind']] ?? 'zvonek') ?></span>
		<div class="upozorneni-text">
			<p class="upozorneni-co"><?php if ($unreadRow): ?><span class="navod-skryte"><?= e(t('Unread:')) ?> </span><?php endif ?><strong><?= e($what) ?></strong>
				<span class="upozorneni-kde"><?php if ($place !== null && Kaleta\Core\Inbox::switchedOff($app->settings(), (string) $place['kind'])): ?><?= e($where) ?> <?= e(t('(section switched off)')) ?><?php elseif ($place !== null): ?><a href="<?= e($app->url('admin.php?action=inbox&open=' . (int) $row['id'])) ?>"><?= e($where) ?></a><?php else: ?><?= e($where) ?><?php endif ?></span></p>
<?php if (($row['standing_in_for'] ?? '') !== ''): ?>
			<p class="smltxt"><?= e(Kaleta\Core\Inbox::standingIn((string) $row['standing_in_for'])) ?></p>
<?php endif ?>
<?php if ($row['excerpt'] !== '' && Kaleta\Core\Inbox::quotes($row['kind'])): ?>
			<p class="upozorneni-vynatek"><?= e($row['excerpt']) ?></p>
<?php endif ?>
		</div>
		<time class="upozorneni-cas" datetime="<?= e(str_replace(' ', 'T', $row['created_at'])) ?>"><?= e(format_date($row['created_at'], true)) ?></time>
	</li>
<?php endforeach ?>
</ul>
<?php if ($more || $page > 1): ?>
<nav class="strankovani" aria-label="<?= e(t('Pages')) ?>">
<?php if ($page > 1): ?><a href="<?= e($app->url('admin.php?action=inbox' . ($page > 2 ? '&page=' . ($page - 1) : ''))) ?>"><?= e(t('Newer')) ?></a><?php endif ?>
<?php if ($more): ?><a href="<?= e($app->url('admin.php?action=inbox&page=' . ($page + 1))) ?>"><?= e(t('Older')) ?></a><?php endif ?>
</nav>
<?php endif ?>
<?php endif ?>
