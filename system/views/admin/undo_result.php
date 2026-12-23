<?php
/**
 * What an undo of a Claude session left as it is, by name – in the list of the sessions and in a request (4.4.0).
 *
 * @var array{changed: list<string>, blocked: list<string>, untracked: list<string>}|null $result changed (by a person since), blocked, untracked
 * @var string|null $sessionsUrl in a request: the list of the sessions, where the rest can be undone
 */
$sessionsUrl ??= null;
?>
<?php if ($result !== null && array_filter($result) !== []): // 4.3.3: names of the content, never tables and keys
$list = fn (array $names): string => '<ul><li>' . implode('</li><li>', array_map(e(...), array_slice($names, 0, 20))) . '</li>' . (count($names) > 20 ? '<li>' . e(t('and %d more', count($names) - 20)) . '</li>' : '') . '</ul>'; ?>
<div class="hlaska chyba" role="alert">
<?php if ($result['changed'] !== []): ?><p data-undo="changed"><?= e($sessionsUrl === null ? t('Left as they are, because a person or another session changed them later. Undo again with “Also overwrite later changes” to put them back too:') : t('Left as they are, because a person or another session changed them later:')) ?></p>
<?= $list($result['changed']) ?><?php endif ?>
<?php if ($sessionsUrl !== null && $result['changed'] !== []): ?><p data-undo-sessions><?= sprintf(e(t('To put them back too, open %s and undo the session with “Also overwrite later changes”.')), '<a href="' . e($sessionsUrl) . '">' . e(t('Claude sessions')) . '</a>') ?></p><?php endif ?>
<?php if ($result['blocked'] !== []): ?><p data-undo="blocked"><?= e(t('Could not be put back, because something newer uses their address or other content depends on them. They stay as they are – check them by hand:')) ?></p>
<?= $list($result['blocked']) ?><?php endif ?>
<?php if ($result['untracked'] !== []): ?><p data-undo="untracked"><?= e(t('Not taken back – check them by hand:')) ?></p>
<?= $list($result['untracked']) ?><?php endif ?>
</div>
<?php endif ?>
