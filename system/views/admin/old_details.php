<?php
/**
 * 4.7.0: the old phone, e-mail or address that still stands in the texts of the website – once, after Business details were saved
 * (Core\OldDetails). Nothing is corrected by itself; "Ask Claude to correct it" opens a new request with the text filled in.
 *
 * @var Kaleta\Core\App $app
 * @var string $csrf
 * @var list<array{kind: string, old: string, new: string, places: list<array{label: string, url: string}>, more: bool, hidden: int}> $oldDetails
 * @var bool $askClaude the person may write requests
 */
$said = ['phone' => 'The old phone number %s is still written in the texts of the website.', 'email' => 'The old e-mail %s is still written in the texts of the website.', 'address' => 'The old address (%s) is still written in the texts of the website.'];
$wish = ['phone' => ['In the texts of the website, change the old phone number %s to %s.', 'Remove the old phone number %s from the texts of the website.'],
    'email' => ['In the texts of the website, change the old e-mail %s to %s.', 'Remove the old e-mail %s from the texts of the website.'],
    'address' => ['In the texts of the website, change the old address (%s) to %s.', 'Remove the old address (%s) from the texts of the website.']];
$open = 5; // so many places are in view, the others behind a "Show more"
$request = [];
?>
<section class="hlaska hlaska-varovani stare-udaje" role="status" aria-labelledby="stare-udaje-nadpis">
<h2 id="stare-udaje-nadpis"><?= e(t('Still the old details on the website')) ?></h2>
<?php foreach ($oldDetails as $d):
    $rest = array_filter([$d['more'] ? t('and more') : '', $d['hidden'] > 0 ? t('Places in sections you cannot open: %d', $d['hidden']) : '']);
    $request[] = ($d['new'] !== '' ? t($wish[$d['kind']][0], $d['old'], $d['new']) : t($wish[$d['kind']][1], $d['old'])) . "\n"
        . implode("\n", array_map(fn (string $line): string => '- ' . $line, [...array_column($d['places'], 'label'), ...$rest]));
    $row = fn (array $p): string => '<li><a href="' . e($app->url($p['url'])) . '">' . e($p['label']) . '</a></li>'; ?>
<p data-old-detail="<?= e($d['kind']) ?>"><?= e(t($said[$d['kind']], $d['old'])) ?> <?= e(t('Places: %s', $d['more'] ? count($d['places']) . '+' : (string) (count($d['places']) + $d['hidden']))) ?></p>
<?php if ($d['places'] !== []): ?><ul><?= implode('', array_map($row, array_slice($d['places'], 0, $open))) ?></ul><?php endif ?>
<?php if (count($d['places']) > $open): ?><details><summary><?= e(t('Show %d more', count($d['places']) - $open)) ?></summary><ul><?= implode('', array_map($row, array_slice($d['places'], $open))) ?></ul></details><?php endif ?>
<?php foreach ($rest as $line): ?><p><?= e($line) ?></p><?php endforeach ?>
<?php endforeach ?>
<?php if ($askClaude): ?>
<form method="post" action="<?= e($app->url('admin.php?module=requests&action=new')) ?>"><?= $csrf ?><textarea name="text" hidden><?= e("\n" . implode("\n\n", $request)) ?></textarea>
	<button class="navigace" type="submit"><?= (require __DIR__ . '/icons.php')('komentare') ?><?= e(t('Ask Claude to correct it')) ?></button></form>
<?php endif ?>
</section>
