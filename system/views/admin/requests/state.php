<?php
/**
 * The state of a request to Claude as a label (4.3.3) – the same words and colours in the list, in the request and on the dashboard.
 *
 * @var string $state a key of Core\Requests::STATES
 */
?>
<span class="stitek<?= match ($state) { 'done' => ' stitek-vydano', 'new', 'review' => ' stitek-koncept', 'declined', 'undone' => ' stitek-chyba', default => '' } ?>" data-request-state="<?= e($state) ?>"><?= e(t(Kaleta\Core\Requests::STATES[$state] ?? $state)) ?></span>
