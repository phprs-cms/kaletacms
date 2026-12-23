<?php
/**
 * The state of a request to Claude as a label (4.3.3) – the same colours in the list, in the request and on the dashboard.
 *
 * @var string $state a key of Core\Requests::STATES
 * @var string|null $words 4.4.0: the state in words (Admin\RequestState) – in the request and in the list
 */
?>
<span class="stitek<?= match ($state) { 'done' => ' stitek-vydano', 'new', 'review' => ' stitek-koncept', 'declined', 'undone' => ' stitek-chyba', default => '' } ?>" data-request-state="<?= e($state) ?>"><?= e($words ?? t(Kaleta\Core\Requests::STATES[$state] ?? $state)) ?></span>
