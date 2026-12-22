<?php
/**
 * A miniature in a card (.karta-nahled): a page of the site drawn 1280 px wide and scaled down by CSS. The frame loads only when
 * it is shown (loading="lazy" in a hidden part of the form loads nothing), runs no script and takes neither focus nor clicks.
 *
 * @var string $src  address of the preview (Front\Kernel::previewTemplate), '' = a text page: lines of text instead
 */
?>
<span class="nahled-okno" aria-hidden="true"><?php if ($src !== ''): ?><iframe src="<?= e($src) ?>" loading="lazy" tabindex="-1" inert sandbox="allow-same-origin"></iframe><?php else: ?>
<svg viewBox="0 0 40 30" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"><path d="M11 8h10M11 13h18M11 16.5h18M11 20h18M11 23.5h11"/></svg><?php endif ?></span>
