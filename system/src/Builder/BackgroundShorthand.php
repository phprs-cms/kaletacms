<?php

declare(strict_types=1);

namespace Kaleta\Builder;

/** The background of a class from a stylesheet (save_classes, build_from_html) in the form Builder\Style reads (4.1.7). */
final class BackgroundShorthand
{
    /**
     * 4.1.7: "background: … url(own media) …" of a class's base rule as its longhands, the image first – Style::ownBackgroundImage() and
     * Style::customCss() take them from there. One image only; a layer, an overlay or a word that is not a colour, position, size, repeat
     * or attachment = null, and the declaration is left out and reported like any other url().
     *
     * @return list<string>|null
     */
    public static function longhands(string $declaration): ?array
    {
        // before the image: commas only inside balanced parentheses (rgba(0,0,0,.5)), a top-level one means another layer (4.2.0)
        if (preg_match('/^\s*background\s*:\s*((?:[^;,()]|\((?:[^;()]|\([^;()]*\))*\))*?)(url\(\s*(["\']?)[^"\'()\s]+\3\s*\))(.*?)(?:!\s*important\s*)?$/isD', str_replace(["\r", "\n"], ' ', $declaration), $m) !== 1
            || Style::ownBackgroundImage('background-image: ' . $m[2]) === null) {
            return null;
        }
        $found = ['background-color' => [], 'background-repeat' => [], 'background-position' => [], 'background-size' => [], 'background-attachment' => []];
        $afterSlash = false;
        preg_match_all('~/|[^\s/(]+(?:\((?:[^()]|\([^()]*\))*\))?~', $m[1] . ' ' . $m[4], $words);
        foreach ($words[0] as $word) {
            if ($word === '/') {
                if ($afterSlash || $found['background-position'] === []) {
                    return null;
                }
                $afterSlash = true;
                continue;
            }
            $length = preg_match('/^(-?(\d+|\d*\.\d+)([a-z]{2,4}|%)?|(calc|min|max|clamp)\(.+\))$/iD', $word) === 1;
            $property = match (true) {
                $afterSlash && count($found['background-size']) < 2 && ($length || preg_match('/^(auto|cover|contain)$/iD', $word) === 1) => 'background-size',
                preg_match('/^(no-repeat|repeat|repeat-x|repeat-y|space|round)$/iD', $word) === 1 => 'background-repeat',
                preg_match('/^(scroll|fixed|local)$/iD', $word) === 1 => 'background-attachment',
                !$afterSlash && ($length || preg_match('/^(left|right|top|bottom|center)$/iD', $word) === 1) => 'background-position',
                $found['background-color'] === [] && isset((Style::fromCss('background', $word) ?? [])['pozadi']) => 'background-color',
                default => null,
            };
            if ($property === null) {
                return null;
            }
            $found[$property][] = $word;
        }
        if (($afterSlash && $found['background-size'] === []) || count($found['background-position']) > 4) {
            return null;
        }

        return ['background-image: ' . $m[2], ...array_map(fn (string $property, array $words): string => $property . ': ' . implode(' ', $words), array_keys($kept = array_filter($found)), $kept)];
    }

    /**
     * 4.1.7: the site's own full media addresses in url() as paths – people copy them from the site. An http and https address and one
     * with and without www are the same site, also in a subfolder; every other address stays as it is.
     *
     * @param string $site the address of the site with its folder, e.g. https://www.example.com/sub
     */
    public static function ownMediaAddresses(string $css, string $site): string
    {
        $host = (string) preg_replace('#^(?:https?:)?//(?:www\.)?#i', '', rtrim($site, '/'));
        [$host, $folder] = explode('/', $host, 2) + [1 => ''];

        return $host === '' ? $css : (string) preg_replace('#(url\(\s*["\']?)(?:(?:https?:)?//(?:www\.)?' . preg_quote($host, '#') . ')?/' . ($folder !== '' ? preg_quote($folder, '#') . '/' : '') . '(?=media/)#i', '$1/', $css);
    }
}
