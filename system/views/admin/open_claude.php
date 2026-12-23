<?php
/**
 * "Open Claude with request #N" (4.3.3): a request nobody picks up by itself leads to Claude – in the green message after
 * sending (layout.php) and in a request that is still new. The button copies the sentence (admin.js) and opens Claude; the
 * sentence is always on the screen, so it can be copied by hand when the clipboard is refused or without JavaScript.
 *
 * @var int $id the request
 * @var string $prompt Core\AskClaude::requestPrompt()
 */
?>
<span class="otevrit-claude"><a class="tl" href="https://claude.ai/new" target="_blank" rel="noopener" data-open-claude="#claude-request-<?= $id ?>" data-copied="<?= e(t('Copied – paste it into Claude')) ?>"><?= e(t('Open Claude with request #%d', $id)) ?></a>
<span class="smltxt"><?= e(t('Paste this sentence into Claude:')) ?> <q id="claude-request-<?= $id ?>"><?= e($prompt) ?></q></span>
<span class="smltxt"><?= e(t('Without Claude of your own you need not do anything: the request waits until a colleague asks Claude about it.')) ?></span></span>
