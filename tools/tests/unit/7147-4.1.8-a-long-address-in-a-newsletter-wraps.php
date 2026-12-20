<?php

declare(strict_types=1);

/* ---------- 4.1.8: a long web address in a newsletter breaks to the width of the phone ---------- */
// inherited from the cell, in the style attribute – some mail clients drop the <style> of the head
$m7147Html = (static function (): string {
    [$language, $subject, $preheader, $paragraphs, $button, $siteName, $siteUrl, $logo] = ['en', 'News', '', ['T7147-intro https://example.com/' . str_repeat('a', 120)], null, 'Site', 'https://example.com/', ''];
    $items = [['id' => 1, 'title' => 'Item', 'url' => 'https://example.com/i', 'intro' => 'T7147-item', 'image' => '', 'date' => '']];
    [$identity, $reason, $privacy, $headingFont, $textFont, $radius, $unsubscribe] = ['Company', 'T7147-reason', '', 'Arial', 'Arial', '6px', '{{unsubscribe}}'];
    $colors = ['primarni' => '#0044cc', 'sekundarni' => '#0044cc', 'text' => '#111111', 'pozadi' => '#ffffff', 'plocha' => '#f4f4f4', 'tlumeny' => '#555555', 'na-primarni' => '#ffffff'];
    ob_start();
    require KALETA_SYSTEM . '/views/email/newsletter.php';

    return (string) ob_get_clean();
})();
$m7147Document = new DOMDocument();
@$m7147Document->loadHTML($m7147Html);
$m7147Path = new DOMXPath($m7147Document);
$m7147Wraps = static fn (string $text): bool => $m7147Path->query('//body//text()[contains(., "' . $text . '")]/ancestor::td[1][contains(@style, "overflow-wrap:anywhere") and contains(@style, "word-break:break-word")]')->length === 1;
check('4.1.8: the introduction, an item and the footer of a newsletter wrap a word longer than the screen', array_map($m7147Wraps, ['T7147-intro', 'T7147-item', 'T7147-reason']), [true, true, true]);
