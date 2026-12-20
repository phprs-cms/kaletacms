<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Images replaced in Media (4.1.7). The file keeps its address, so a browser that has the old one does not ask again for a
 * month (.htaccess). Replace notes the image in the setting media_replaced and the pages of the site print its addresses with
 * ?v=<time>. One step over the finished HTML (Front\Kernel::page): saved builds and texts, feeds, exports, e-mails and the
 * builder canvas, whose HTML goes back into the content, keep the plain address. Without a replaced image it does nothing.
 */
final class ReplacedImages
{
    /** After these days no browser holds the old file (a month in .htaccess) and the image needs no version any more. */
    private const int DAYS = 40;

    /** The most images kept, the newest win. */
    private const int LIMIT = 500;

    public static function record(Settings $s, string $path): void
    {
        $s->set('media_replaced', self::with($s->get('media_replaced'), $path, time()));
    }

    /** The record with one more image: {"2026/12/photo-ab12cd": time} – without "media/", so that it is no use of the file (MediaHygiene::paths). */
    public static function with(string $record, string $path, int $now): string
    {
        $base = (string) preg_replace('#^media/|\.[a-z]+$#D', '', $path);
        $images = array_filter((array) json_decode($record, true), fn (mixed $time): bool => is_int($time) && $time > $now - self::DAYS * 86400);
        unset($images[$base]);

        return (string) json_encode(array_slice($images + [$base => $now], -self::LIMIT, null, true), JSON_UNESCAPED_SLASHES);
    }

    /** The page with the versions – in src, srcset, CSS and structured data alike; an address that has a query stays. */
    public static function mark(Settings $s, string $html): string
    {
        $images = $s->get('media_replaced') === '' ? [] : (array) json_decode($s->get('media_replaced'), true);
        if ($images === []) {
            return $html;
        }

        return preg_replace_callback('~media/(\d{4}/\d{2}/[a-z0-9-]+)\.(?:jpg|png|webp)(?=["\'\s),&])~', function (array $m) use ($images): string {
            $time = $images[$m[1]] ?? $images[(string) preg_replace('/-(?:1200|nahled)$/D', '', $m[1])] ?? 0;

            return $m[0] . (is_int($time) && $time > 0 ? '?v=' . $time : '');
        }, $html) ?? $html;
    }
}
