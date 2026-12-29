<?php
/**
 * How and where an interview is held (4.7.0), in one line wherever it is shown: "In person · <the place>", "Online
 * meeting · Video call" (a link to it), or all of it for an interview with a place and a link.
 *
 * @var array<string, mixed> $interview a row with place and video_url
 */
use Kaleta\Core\Interviews;

$place = (string) $interview['place'];
$link = (string) $interview['video_url'];
?>
<span data-interview-type="<?= e(Interviews::type($interview)) ?>"><?= e(t(Interviews::TYPES[$link !== '' && $place === '' ? 'online' : 'in_person'])) ?></span><?= $place !== '' ? ' · ' . bdi($place) : '' ?><?php if ($link !== ''): ?> · <a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('Video call')) ?></a><?php endif ?>