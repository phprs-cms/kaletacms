<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Dom\Element;
use Dom\Node;
use Kaleta\Core\IconLinks;

/**
 * Converting HTML to a build: the language model (or an import) writes ordinary semantic HTML with a <style> block and a clean
 * build results from it – one element per tag, the appearance in shared classes; <form> becomes a Form element. What cannot be
 * converted (scripts, inline styles, complex selectors) is left out and reported, so that the author knows what to add in the builder.
 * 3.33: the widgets of page builders (Builder\HtmlWidgets) become their elements – an accordion an FAQ, tabs Tabs, a video or
 * map frame Video or Map, a booking page or form frame Embed, a number that counts up a Counter.
 *
 * The class is pure (no database): it returns the build, the classes from <style> and the messages. The caller does saving and permission checks.
 */
final class HtmlConverter
{
    /** Tags converted to the content of a Text element (a continuous flow of text is merged into one element). */
    private const array TEXT_TAGS = ['p', 'ul', 'ol', 'table', 'pre', 'dl', 'address'];

    /** Wrapper tags without their own meaning for the build – only their content is converted. */
    private const array UNWRAP = ['html', 'body', 'main'];

    /** Tags that have no counterpart in the build and are always left out. */
    private const array SKIP = ['script', 'noscript', 'style', 'link', 'meta', 'template', 'input', 'select', 'textarea', 'button', 'label', 'canvas', 'object', 'embed'];

    /** Tags a sentence runs through (4.1.3): with bare text beside them they are one paragraph. */
    private const array INLINE_TAGS = ['a', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'mark', 'small', 'sub', 'sup', 'span', 'code', 'kbd', 'abbr', 'cite', 'q', 'time', 'br', 'wbr'];

    /** Standalone inline tags that keep their emphasis in the paragraph they become (with a class the class gives the look). */
    private const array EMPHASIS = ['strong', 'b', 'em', 'i', 'u', 's', 'mark', 'sub', 'sup', 'code'];

    private const string INLINE_STYLE = 'Vložené styly (atribut style) se nepřevádějí – vzhled patří do tříd v <style>.';

    /** @var list<string> */
    private array $messages = [];

    /** @var list<array<string, string>> 3.56 (C1): the class declarations left out, as Builder\Dropped entries (save_classes returns them) */
    private array $dropped = [];

    /** @var array<string, string> class => safe declarations */
    private array $classes = [];

    /** @var array<string, array<string, array<string, string>>> class => state (tablet, mobil, hover…) => style properties */
    private array $classStyles = [];

    /** @var array<string, array<string, list<string>>> class => state => the style properties a transform became (Style::TRANSFORM_KEYS) */
    private array $transforms = [];

    /** @var list<array{html: string, kind: string}> widgets an import took out of the page, in place of <kaleta-widget title="N"> */
    private array $widgets = [];

    /** @var list<string> classes the site already has that lay out their children (4.2.0) */
    private array $siteLayouts = [];

    private function __construct(private readonly bool $admin)
    {
    }

    /**
     * @param bool $admin a Custom HTML element may be created (for SVG and embedded maps)
     * @param list<array{html: string, kind: string}> $widgets the widgets an import took out of the page before it was
     *        sanitized (Core\WebImport): <kaleta-widget title="N"> in $html stands for the N-th; kind unreadable_form = a placeholder
     * @param list<string> $siteLayouts classes of the site that are a flex or grid (layoutClasses) – a page that reuses one is converted like the first
     * @return array{stavba: array<string, mixed>, tridy: array<string, string>, tridy_styl: array<string, array<string, array<string, string>>>, hlaseni: list<string>, vynechano: list<array<string, string>>}
     * @throws \Kaleta\Core\HtmlTooLarge when the HTML is over a limit of Core\HtmlLimits (nothing is converted)
     */
    public static function convert(string $html, bool $admin = false, array $widgets = [], array $siteLayouts = []): array
    {
        $conversion = new self($admin);
        $conversion->widgets = $widgets;
        $conversion->siteLayouts = $siteLayouts;
        $document = \Kaleta\Core\HtmlLimits::fragmentOrFail($html, null);
        foreach ($document->querySelectorAll('style') as $style) {
            $conversion->styles($style->textContent);
        }
        foreach (IconLinks::name($document->body) as $link) {
            if ($link->closest('ul, ol, p') !== null) { // elsewhere it is a button, and the check names a button without a text
                $conversion->messages[] = 'The link ' . mb_substr(trim((string) $link->getAttribute('href')), 0, 100) . ' holds only an icon and has no name, so nothing of it shows – give it a text or an aria-label.';
            }
        }
        $elements = $conversion->children($document->body);

        // sections make up the top level of the build: continuous runs of other elements are wrapped into one section
        $root = [];
        $sequence = [];
        foreach ($elements as $p) {
            if ($p['typ'] === 'sekce') {
                if ($sequence !== []) {
                    $root[] = Build::fresh('sekce', [], $sequence);
                    $sequence = [];
                }
                $root[] = $p;
            } else {
                $sequence[] = $p;
            }
        }
        if ($sequence !== []) {
            $root[] = Build::fresh('sekce', [], $sequence);
        }

        return ['stavba' => ['v' => Build::VERSION, 'deti' => $root], 'tridy' => $conversion->classes, 'tridy_styl' => $conversion->classStyles,
            'hlaseni' => array_values(array_unique($conversion->messages)), 'vynechano' => $conversion->dropped];
    }

    /**
     * HTML from the language model (MCP, the assistant in the builder) into the site: conversion, saving new classes from <style>
     * (an existing class of the site is overwritten only with $overwrite) and removing classes without a style.
     *
     * @return array{stavba: array<string, mixed>, hlaseni: list<string>}
     */
    public static function saveToSite(\Kaleta\Core\Db $db, string $html, bool $admin, bool $overwrite = false, ?\Kaleta\Core\Settings $settings = null): array
    {
        $conversion = self::convert($html, $admin, [], self::layoutClasses(self::siteClasses($db, $settings)));
        $messages = $conversion['hlaseni'];
        $existing = array_column($db->all('SELECT nazev FROM {tridy}'), 'nazev');
        foreach (array_unique(array_merge(array_keys($conversion['tridy']), array_keys($conversion['tridy_styl']))) as $className) {
            if (in_array($className, $existing, true) && !$overwrite) {
                $messages[] = 'Třída .' . $className . ' už na webu je – ponechána beze změny.';
                continue;
            }
            if (in_array($className, $existing, true) && $settings !== null) {
                // a change of a class the site has goes to the draft look (Core\Look)
                \Kaleta\Core\Look::setClass($settings, $className, ['styl' => $conversion['tridy_styl'][$className] ?? [], 'css' => $conversion['tridy'][$className] ?? '']);
                $messages[] = 'Class .' . $className . ' changed in the draft look – the site shows it after publish_look.';
                continue;
            }
            if ($settings !== null && \Kaleta\Core\MediaStaging::classInPublishedBuild($db, $className)) {
                // 3.15 (N315-1): a published page already lists the name, so a new class would change it at once – draft look
                \Kaleta\Core\Look::setClass($settings, $className, ['styl' => $conversion['tridy_styl'][$className] ?? [], 'css' => $conversion['tridy'][$className] ?? ''], true);
                $messages[] = 'Class .' . $className . ' is used by published content, so it waits in the draft look – the site shows it after publish_look.';
                continue;
            }
            $style = (string) json_encode($conversion['tridy_styl'][$className] ?? new \stdClass(), JSON_UNESCAPED_UNICODE);
            $db->run('INSERT INTO {tridy} (nazev, styl, css, zmeneno) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE styl = VALUES(styl), css = VALUES(css), zmeneno = VALUES(zmeneno)',
                [$className, $style, $conversion['tridy'][$className] ?? '', \Kaleta\Core\Clock::now()]);
        }
        $skipped = [];
        $build = self::withoutClasses($conversion['stavba'], array_merge($existing, array_keys($conversion['tridy']), array_keys($conversion['tridy_styl'])), $skipped);
        if ($skipped !== []) {
            $messages[] = 'Třídy bez stylu vynechány: ' . implode(', ', array_unique($skipped)) . '.';
        }
        // 3.58 (C4): a class the site already styles (also in the draft look) gives the layout – an element that carries one keeps no
        // untouched default style of its type (the elements layer would beat the class, as convert() avoids for <style> classes)
        $styled = [];
        foreach (self::siteClasses($db, $settings) as $name => $class) {
            if ($class['styl'] !== [] || trim($class['css']) !== '') {
                $styled[] = (string) $name;
            }
        }
        $left = [];
        $build = self::withoutDefaultStyle($build, $styled, $left);
        if ($left !== []) {
            $messages[] = 'Default layout left to the class ' . implode(', ', array_map(fn (string $c): string => '.' . $c, array_unique($left))) . '.';
        }

        return ['stavba' => $build, 'hlaseni' => $messages];
    }

    /** @return array<string, array<string, mixed>> the site's classes (name => styl, css), with the settings also those of the draft look */
    private static function siteClasses(\Kaleta\Core\Db $db, ?\Kaleta\Core\Settings $settings): array
    {
        return $settings !== null ? \Kaleta\Core\Look::classes($db, $settings, true) : array_map(fn (array $r): array => ['styl' => json_decode((string) $r['styl'], true) ?: [], 'css' => (string) $r['css']],
            array_column($db->all('SELECT nazev, styl, css FROM {tridy}'), null, 'nazev'));
    }

    /** @param array<string, array<string, mixed>> $classes name => styl, css @return list<string> the classes making children items of a flex or grid (4.2.0) */
    public static function layoutClasses(array $classes): array
    {
        return array_map(strval(...), array_keys(array_filter($classes, fn (array $c): bool => in_array($c['styl']['zaklad']['zobrazeni'] ?? '', ['flex', 'grid'], true) || self::isLayout((string) $c['css']))));
    }

    private static function isLayout(string $css): bool
    {
        return preg_match('/\bdisplay\s*:\s*(?:inline-)?(?:flex|grid)\b/i', $css) === 1;
    }

    /**
     * 3.58 (C4): an element carrying one of the $styled classes loses its type's default style when that style is untouched –
     * an element style the HTML set (anything else than the default) stays.
     *
     * @param list<string> $styled the site's classes with a style
     * @param list<string> $left the classes that took over a default layout are written here
     */
    public static function withoutDefaultStyle(array $node, array $styled, array &$left = []): array
    {
        if (isset($node['typ'], $node['tridy']) && is_array($node['tridy']) && ($hit = array_values(array_intersect($node['tridy'], $styled))) !== []) {
            $className = Build::className((string) $node['typ']);
            if ($className !== null && ($node['styl'] ?? []) !== [] && ($node['styl'] ?? []) == $className::defaultStyle()) {
                $node['styl'] = [];
                $left[] = (string) $hit[0];
            }
        }
        foreach (isset($node['deti']) && is_array($node['deti']) ? $node['deti'] : [] as $i => $child) {
            if (is_array($child)) {
                $node['deti'][$i] = self::withoutDefaultStyle($child, $styled, $left);
            }
        }

        return $node;
    }

    /**
     * Removes classes that have no style (from third-party CSS frameworks, WordPress…) – they would only take up space.
     *
     * @param list<string> $known classes that have a style
     * @param list<string> $skipped the removed ones are written here
     */
    public static function withoutClasses(array $node, array $known, array &$skipped = []): array
    {
        foreach ($node['deti'] ?? [] as $i => $p) {
            if (isset($p['tridy'])) {
                $skipped = array_merge($skipped, array_diff($p['tridy'], $known));
                $p['tridy'] = array_values(array_intersect($p['tridy'], $known));
                if ($p['tridy'] === []) {
                    unset($p['tridy']);
                }
            }
            $node['deti'][$i] = self::withoutClasses($p, $known, $skipped);
        }

        return $node;
    }

    /**
     * @param bool $sentences bare text and the inline tags around it are one paragraph (4.1.3); false inside a flex or grid, where each is an item of its own
     * @return list<array<string, mixed>>
     */
    private function children(Node $parent, int $depth = 0, bool $sentences = true): array
    {
        $output = [];
        $sentence = null;
        $flow = '';          // continuous text (paragraphs, lists) waiting to be merged into one Text element
        $questions = [];       // continuous <details> waiting to be merged into an FAQ element
        $flushFlow = function () use (&$output, &$flow, &$questions): void {
            if (trim(strip_tags($flow, '<img>')) !== '') {
                $output[] = Build::fresh('text', ['html' => $flow]);
            }
            $flow = '';
            if ($questions !== []) {
                $output[] = Build::fresh('faq', ['polozky' => $questions]);
                $questions = [];
            }
        };

        $nodes = iterator_to_array($parent->childNodes, false);
        $checked = 0; // the first node behind the last run of inline nodes
        foreach ($nodes as $i => $node) {
            if ($sentences && $i >= $checked) {
                $run = $this->inlineRun($nodes, $i);
                $checked = $i + count($run);
                $sentence = $this->sentence($run);
            }
            if ($sentence !== null && $i < $checked) {
                if ($i + 1 === $checked) {
                    if ($questions !== []) {
                        $flushFlow();
                    }
                    $flow .= '<p>' . $sentence . '</p>';
                }
                continue;
            }
            if ($node->nodeType === XML_TEXT_NODE) {
                if (trim($node->textContent) !== '') {
                    $flow .= '<p>' . e(trim($node->textContent)) . '</p>';
                    if (!$sentences) {
                        $flushFlow();
                    }
                }
                continue;
            }
            if (!$node instanceof Element) {
                continue;
            }
            $htmlTag = strtolower($node->localName);
            if ($htmlTag === 'details' && ($question = $node->querySelector('summary')) !== null) {
                if ($flow !== '') {
                    $output[] = Build::fresh('text', ['html' => $flow]);
                    $flow = '';
                }
                $response = $node->cloneNode(true);
                $response->querySelector('summary')?->remove();
                $questions[] = ['otazka' => trim($question->textContent), 'odpoved' => trim($response->innerHTML)];
                continue;
            }
            // a paragraph without a class joins the continuous text; with a class it is a separate element, so that the class has a place
            // (3.33: a widget too – a paragraph with data-counter is a Counter)
            if (in_array($htmlTag, self::TEXT_TAGS, true) && $this->classesOf($node) === [] && !$this->hasBlocks($node) && HtmlWidgets::kind($node) === null) {
                if ($questions !== []) {
                    $flushFlow();
                }
                $flow .= self::html($node);
                if (!$sentences) {
                    $flushFlow(); // 4.2.0: each paragraph or list is an item of the row or grid, never one merged text
                }
                continue;
            }
            $flushFlow();
            foreach ($this->element($node, $depth) as $p) {
                $output[] = $p;
            }
        }
        $flushFlow();

        return $output;
    }

    /**
     * The bare text and inline tags that follow each other from a place on.
     *
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private function inlineRun(array $nodes, int $from): array
    {
        $run = [];
        for ($i = $from; isset($nodes[$i]) && (!$nodes[$i] instanceof Element || $this->isInline($nodes[$i])); $i++) {
            $run[] = $nodes[$i];
        }

        return $run;
    }

    /**
     * 4.1.3: neighbouring bare text and inline tags without a class as the inside of one paragraph. Null when there is
     * nothing to join: inline tags without any text of their own around them stay separate (a row of links stays buttons,
     * <strong>Title</strong><span>Year</span> two texts), except behind a label that ends with a colon.
     *
     * @param list<Node> $nodes
     */
    private function sentence(array $nodes): ?string
    {
        $bareText = array_filter($nodes, fn (Node $n): bool => $n->nodeType === XML_TEXT_NODE && trim($n->textContent) !== '') !== [];
        $tags = count(array_filter($nodes, fn (Node $n): bool => $n instanceof Element));
        if ($tags === 0 || trim(implode('', array_map(fn (Node $n): string => $n->textContent ?? '', $nodes))) === '') {
            return null;
        }
        if (!$bareText) {
            // a label and what it belongs to: <strong>Phone:</strong> <a href="tel:…">…</a>
            $words = array_values(array_filter($nodes, fn (Node $n): bool => $n instanceof Element && trim($n->textContent) !== ''));
            $label = $words[0] ?? null;
            if (count($words) < 2 || !str_ends_with(rtrim($label->textContent), ':') || strtolower($label->localName) === 'a') {
                return null;
            }
        }
        $html = '';
        foreach ($nodes as $node) {
            if ($node instanceof Element) {
                if ($node->hasAttribute('style')) {
                    $this->messages[] = self::INLINE_STYLE;
                }
                $html .= strtolower($node->localName) === 'span' ? $node->innerHTML : self::html($node);
            } elseif ($node->nodeType === XML_TEXT_NODE) {
                $html .= e($node->textContent);
            }
        }

        return (string) preg_replace('#^(?:\s|<br>)+|(?:\s|<br>)+$#D', '', $html);
    }

    /** A tag a sentence runs through: no class or anchor of its own (they would need an element), nothing but text in it, not a widget. */
    private function isInline(Element $el): bool
    {
        return in_array(strtolower($el->localName), self::INLINE_TAGS, true) && $this->classesOf($el) === [] && (string) $el->getAttribute('id') === ''
            && !$this->hasBlocks($el) && $el->querySelector('picture, audio, p, ul, ol, table') === null && HtmlWidgets::kind($el) === null && !IconLinks::isOne($el);
    }

    /** @return list<array<string, mixed>> one element, several elements (an unwrapped wrapper) or nothing */
    private function element(Element $el, int $depth): array
    {
        $htmlTag = strtolower($el->localName);
        if (in_array($htmlTag, self::UNWRAP, true)) {
            return $this->children($el, $depth);
        }
        if ($htmlTag === 'kaleta-widget') {
            return $this->importedWidget($el, $depth);
        }
        if (in_array($htmlTag, self::SKIP, true)) {
            if ($htmlTag !== 'style') {
                $this->messages[] = 'Značka <' . $htmlTag . '> mimo formulář nemá ve stavbě obdobu – vynechána.';
            }

            return [];
        }
        if ($el->hasAttribute('style')) {
            $this->messages[] = self::INLINE_STYLE;
        }
        if ($depth >= Build::MAX_DEPTH - 1) {
            $this->messages[] = 'Příliš hluboké vnoření – nejhlubší část převedena jako text.';

            return [Build::fresh('text', ['html' => self::html($el)])];
        }

        $kind = HtmlWidgets::kind($el);
        if ($kind === null && in_array($htmlTag, self::TEXT_TAGS, true) && !in_array($htmlTag, ['ul', 'ol'], true) && $el->querySelector('iframe, video, form, kaleta-widget') !== null) {
            return $this->children($el, $depth); // <p><iframe …></p>: the frame is the element, the paragraph only wraps it
        }
        $p = $kind !== null ? $this->widget($kind, $el) : null;
        $p ??= match (true) {
            in_array($htmlTag, ['section', 'header', 'footer', 'aside', 'article', 'nav', 'div', 'li'], true) => $this->wrapper($el, $htmlTag, $depth),
            (bool) preg_match('/^h[1-6]$/', $htmlTag) => ['znacka' => $htmlTag] + Build::fresh('nadpis', ['text' => trim($el->innerHTML)]),
            in_array($htmlTag, self::TEXT_TAGS, true) => $this->textOrWrapper($el, $htmlTag, $depth),
            $htmlTag === 'img' => Build::fresh('obrazek', ['src' => $el->getAttribute('src') ?? '', 'alt' => $el->getAttribute('alt') ?? '']),
            $htmlTag === 'figure' => $this->figure($el, $depth),
            $htmlTag === 'a' => $this->link($el, $depth),
            $htmlTag === 'blockquote' => $this->quote($el),
            $htmlTag === 'hr' => Build::fresh('oddelovac'),
            $htmlTag === 'form' => $this->form($el),
            in_array($htmlTag, ['svg', 'iframe', 'video', 'picture', 'audio'], true) => $this->customHtml($el),
            $htmlTag === 'span' && $el->closest('a') !== null && self::severalTexts($el) => $this->wrapper($el, 'div', $depth), // the inside of a card
            $htmlTag === 'br' => null, // a line break between elements means nothing in a build
            default => Build::fresh('text', ['html' => '<p>' . (in_array($htmlTag, self::EMPHASIS, true) && $this->classesOf($el) === [] ? self::html($el) : trim($el->innerHTML)) . '</p>']),
        };
        if ($p === null) {
            return [];
        }
        if (($classes = $this->classesOf($el)) !== []) {
            $p['tridy'] = $classes;
            if (array_intersect($classes, array_keys($this->classes + $this->classStyles)) !== []) {
                // the appearance comes from the class in <style>: the element's default style (container flex, section padding) would override it – the elements layer comes after the classes in the cascade
                $p['styl'] = [];
            }
        }
        if (($id = $el->getAttribute('id')) !== null && preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $id)) {
            $p['kotva'] = $id;
        }

        return [$p];
    }

    /** section/div/… – at the top level a section (section, header, footer), elsewhere a container or grid. */
    private function wrapper(Element $el, string $htmlTag, int $depth): array
    {
        $children = $this->children($el, $depth + 1, !$this->laysOutItems($el));
        if ($depth === 0 && in_array($htmlTag, ['section', 'header', 'footer', 'aside', 'article'], true)) {
            // 4.2.0: a section that is a grid or flex itself: behind the section's inner wrapper it would have a single item, so it
            // has none; one child (a centring wrapper) is one item either way and keeps the site width
            $content = [];
            if (count($children) > 1 && $this->laysOutItems($el)) {
                $content = ['sirka' => 'plna'];
                $this->messages[] = 'The section .' . implode('.', $this->classesOf($el)) . ' lays out its children itself (grid or flex), so it has no inner wrapper of the site width – give the class its width and side padding, e.g. padding-inline and max-width.';
            }
            // the site's inner wrapper (.container, .wrapper) is needless in a section – the section has its own; it stays only when its class has a style
            if (count($children) === 1 && $children[0]['typ'] === 'kontejner' && array_intersect($children[0]['tridy'] ?? [], array_keys($this->classes)) === []) {
                $children = $children[0]['deti'];
            }

            return ['znacka' => $htmlTag] + Build::fresh('sekce', $content, $children);
        }
        $htmlTag = in_array($htmlTag, Elements\Container::HTML_TAGS, true) ? $htmlTag : 'div';

        return ['znacka' => $htmlTag] + Build::fresh('kontejner', [], $children);
    }

    /** Does a class of the element, from <style> or the site's own, make its children items of a flex or grid (text beside a link is then an item, not a sentence)? */
    private function laysOutItems(Element $el): bool
    {
        return array_filter($this->classesOf($el), fn (string $c): bool => self::isLayout($this->classes[$c] ?? '') || in_array($c, $this->siteLayouts, true)) !== [];
    }

    /** A list with a class or with complex items (cards in <ul>) is a container, a simple list with a class is a List element; with links, formatting or lists inside it is a Text with the whole list (4.1.3). */
    private function textOrWrapper(Element $el, string $htmlTag, int $depth): array
    {
        if (in_array($htmlTag, ['ul', 'ol'], true)) {
            if (!$this->hasBlocks($el)) {
                if ($this->formattedItems($el)) {
                    if (array_intersect($this->classesOf($el), array_keys($this->classes + $this->classStyles)) !== []) {
                        $this->messages[] = 'A list with links or formatting became a Text element – its class is on the wrapper of the list.';
                    }

                    return Build::fresh('text', ['html' => self::html($el)]);
                }
                $items = [];
                // Element::$children exists only from PHP 8.5 (on 8.4 the list came out empty, with warnings)
                for ($li = $el->firstElementChild; $li !== null; $li = $li->nextElementSibling) {
                    $items[] = self::oneLine($li->textContent); // one line of the element = one item
                }

                return ['znacka' => $htmlTag] + Build::fresh('seznam', ['polozky' => implode("\n", $items)]);
            }

            return ['znacka' => 'ul'] + Build::fresh('kontejner', [], array_map(
                fn (array $p): array => $p['typ'] === 'kontejner' ? ['znacka' => 'li'] + $p : ['znacka' => 'li'] + Build::fresh('kontejner', [], [$p]),
                $this->children($el, $depth + 1),
            ));
        }

        return Build::fresh('text', ['html' => self::html($el)]);
    }

    /** One image is an Image (with its link), several with nothing but links and captions around them a Gallery (4.1.3). */
    private function figure(Element $el, int $depth): ?array
    {
        $images = iterator_to_array($el->querySelectorAll('img'), false);
        // a lazy photo stands there twice, its copy in <noscript>: the copy counts only where every one replaces a placeholder
        $copies = count(array_filter($images, fn (Element $i): bool => $i->closest('noscript') !== null));
        $isPlaceholder = fn (Element $i): bool => preg_match('/^\s*(?:data:|$)/Di', (string) $i->getAttribute('src')) === 1;
        $useCopies = $copies > 0 && count(array_filter($images, $isPlaceholder)) === $copies;
        $images = array_values(array_filter($images, fn (Element $i): bool => $useCopies ? !$isPlaceholder($i) : $i->closest('noscript') === null)) ?: $images;
        if ($images === []) {
            return ['znacka' => 'div'] + Build::fresh('kontejner', [], $this->children($el, $depth + 1));
        }
        $image = $images[0];
        if (count($images) > 1) {
            $rest = $el->cloneNode(true);
            foreach ($rest->querySelectorAll('figcaption') as $caption) {
                $caption->remove();
            }
            if (trim($rest->textContent, " \t\n\r\0\x0B\u{00A0}") === '') {
                return $this->gallery($el, $images);
            }
            $this->messages[] = 'A figure with more than images and captions kept only its first image – images left out: ' . (count($images) - 1) . '.';
        }

        return Build::fresh('obrazek', ['src' => $image->getAttribute('src') ?? '', 'alt' => $image->getAttribute('alt') ?? '', 'popisek' => trim($el->querySelector('figcaption')?->textContent ?? ''),
            'odkaz' => count($images) === 1 ? self::imageLink($image) : '']);
    }

    /**
     * Photos as a Gallery element: a photo's own caption becomes its description when it has none, the figure's caption the
     * gallery's. Over the limit of one element the rest goes to further galleries, so no photo is lost.
     *
     * @param list<Element> $images
     */
    private function gallery(Element $el, array $images): array
    {
        $photos = [];
        $links = 0;
        $captions = 0;
        foreach ($images as $image) {
            $alt = trim($image->getAttribute('alt') ?? '');
            $own = $image->closest('figure');
            $caption = $own === null || $own === $el ? '' : self::oneLine($own->querySelector('figcaption')->textContent ?? '');
            $captions += (int) ($caption !== '' && $alt !== '' && $caption !== $alt);
            $links += (int) (self::imageLink($image) !== '');
            $photos[] = ['src' => $image->getAttribute('src') ?? '', 'alt' => $alt !== '' ? $alt : $caption];
        }
        $caption = '';
        foreach ($el->querySelectorAll('figcaption') as $candidate) {
            if ($candidate->closest('figure') === $el) {
                $caption = self::oneLine($candidate->textContent);
            }
        }
        if ($links > 0) {
            $this->messages[] = 'Links of gallery photos were left out (' . $links . ') – a photo in a Gallery opens full screen.';
        }
        if ($captions > 0) {
            $this->messages[] = 'Captions of gallery photos that have their own description were left out (' . $captions . ').';
        }
        $parts = array_chunk($photos, Elements\Gallery::properties()['fotky']['max']);
        $galleries = array_map(fn (array $part, int $i): array => Build::fresh('galerie', ['fotky' => $part, 'popisek' => $i === count($parts) - 1 ? $caption : '']), $parts, array_keys($parts));
        if (count($galleries) === 1) {
            return $galleries[0];
        }
        $this->messages[] = 'A gallery of ' . count($photos) . ' photos became ' . count($galleries) . ' Gallery elements – one holds at most ' . count($parts[0]) . '.';

        return ['znacka' => 'div'] + Build::fresh('kontejner', [], $galleries);
    }

    /** Where the link around an image leads; '' without one, and for a link that only opens the same picture in full size (on the old site). */
    private static function imageLink(Element $image): string
    {
        $url = trim($image->closest('a')?->getAttribute('href') ?? '');
        // photo-300x200.jpg, photo-scaled.jpg and photo.jpg are one picture
        $name = fn (string $address): string => (string) preg_replace('/(?:-\d+x\d+|-scaled)?\.(?:jpe?g|png|gif|webp|avif)$/iD', '.', basename((string) parse_url($address, PHP_URL_PATH)), 1, $count) . ($count > 0 ? '' : '/');

        return $url === '#' || (str_ends_with($name($url), '.') && $name($url) === $name($image->getAttribute('src') ?? '')) ? '' : $url;
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/[ \t\r\n\f]+/', ' ', $text));
    }

    /** Do the items of a list hold more than their plain text (a List element keeps only that)? */
    private function formattedItems(Element $list): bool
    {
        if ($list->querySelector('li ul, li ol, li br, li table, li dl, li p + p') !== null) {
            return true;
        }
        foreach ($list->querySelectorAll('li a[href], li ' . implode(', li ', self::EMPHASIS)) as $tag) {
            if (trim($tag->textContent) !== '') {
                return true; // an empty <i> is an icon
            }
        }

        return false;
    }

    /** A link with block content or several texts (a card) is a link container, a standalone text link is a button. */
    private function link(Element $el, int $depth): array
    {
        $url = $el->getAttribute('href') ?? '';
        $marked = preg_match('/btn|button|tlacitk/i', (string) $el->getAttribute('class')) === 1;
        $lines = preg_match('#\S\s*<br>\s*\S#', strip_tags($el->innerHTML, '<br>')) === 1;
        if ($this->hasBlocks($el) || (!$marked && ($lines || $el->querySelector('p, ul, ol') !== null || self::severalTexts($el)))) {
            return ['znacka' => 'div'] + Build::fresh('kontejner', ['odkaz' => $url], $this->children($el, $depth + 1, !$this->laysOutItems($el)));
        }
        $className = strtolower((string) $el->getAttribute('class'));
        $variant = match (true) {
            (bool) preg_match('/outline|obrys|ghost|secondary|sekundar/', $className) => 'obrys',
            (bool) preg_match('/\blink\b|odkaz/', $className) => 'odkaz',
            default => 'primarni',
        };

        return Build::fresh('tlacitko', ['text' => self::label($el), 'odkaz' => $url, 'varianta' => $variant, 'nove_okno' => $el->getAttribute('target') === '_blank']);
    }

    /**
     * Does the link hold several texts that CSS puts under or beside each other (4.1.3: <a><strong>Title</strong><span>2024</span></a>)? An icon beside one label and a phrase with emphasis in it are one text.
     */
    private static function severalTexts(Element $link): bool
    {
        $texts = [];
        foreach ($link->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE && trim($node->textContent) !== '') {
                return false;
            }
            if ($node instanceof Element && !self::isIcon($node)) {
                $texts[] = $node;
            }
        }

        return count($texts) > 1 || (count($texts) === 1 && self::severalTexts($texts[0]));
    }

    /** An icon, an arrow or a note only for screen readers – no text of a link on its own. */
    private static function isIcon(Element $el): bool
    {
        return strtolower($el->localName) === 'svg' || strtolower((string) $el->getAttribute('aria-hidden')) === 'true' || preg_match('/[\p{L}\p{N}]/u', $el->textContent) !== 1
            || preg_match('/icon|ikon|material-symbols|arrow|sipka|chevron|sr-only|visually-hidden|screen-reader/i', (string) $el->getAttribute('class')) === 1;
    }

    /** The label of a button: its text on one line, with a space where two tags or lines touch. */
    private static function label(Element $link): string
    {
        $label = '';
        foreach ($link->childNodes as $node) {
            $label .= ($node instanceof Element && $node->previousSibling instanceof Element ? ' ' : '') . $node->textContent;
        }

        return self::oneLine($label);
    }

    /** Form → Form element: fields by the form controls and their labels; it always sends to the site's Enquiries. */
    private function form(Element $el): array
    {
        $field = [];
        $radios = []; // groups of <input type="radio"> by name → one choice field
        foreach ($el->querySelectorAll('input, select, textarea') as $input) {
            $type = strtolower((string) ($input->getAttribute('type') ?? 'text'));
            if (in_array($type, ['hidden', 'submit', 'button', 'reset', 'image', 'file', 'password'], true)) {
                if (in_array($type, ['file', 'password'], true)) {
                    $this->messages[] = 'Pole typu ' . $type . ' formulář nepodporuje – vynecháno.';
                }
                continue;
            }
            if (HtmlWidgets::trapField($input, $el)) {
                continue; // 3.33 review L6: a honeypot or a captcha's answer – the Form element has its own protection
            }
            $labelText = $this->fieldLabel($el, $input);
            $required = $input->hasAttribute('required');
            if ($type === 'radio') {
                $displayName = (string) $input->getAttribute('name');
                if (!isset($radios[$displayName])) {
                    $radios[$displayName] = count($field);
                    $group = $input->closest('fieldset')?->querySelector('legend')?->textContent;
                    $field[] = ['popisek' => trim($group ?? $displayName), 'typ' => 'vyber', 'povinne' => $required, 'moznosti' => ''];
                }
                $field[$radios[$displayName]]['moznosti'] = ltrim($field[$radios[$displayName]]['moznosti'] . "\n" . $labelText);
                continue;
            }
            $field[] = match (true) {
                strtolower($input->localName) === 'textarea' => ['popisek' => $labelText, 'typ' => 'textarea', 'povinne' => $required, 'moznosti' => ''],
                strtolower($input->localName) === 'select' => ['popisek' => $labelText, 'typ' => 'vyber', 'povinne' => $required, 'moznosti' => implode("\n", array_filter(array_map(
                    fn (Element $o): string => ($o->getAttribute('value') ?? 'x') === '' ? '' : trim($o->textContent), iterator_to_array($input->querySelectorAll('option')),
                )))],
                $type === 'checkbox' => ['popisek' => $labelText, 'typ' => 'souhlas', 'povinne' => $required, 'moznosti' => ''],
                default => ['popisek' => $labelText, 'typ' => in_array($type, ['email', 'tel'], true) ? $type : 'text', 'povinne' => $required, 'moznosti' => ''],
            };
        }
        $button = $el->querySelector('button:not([type="button"]):not([type="reset"]), input[type="submit"]');
        $text = trim($button === null ? '' : ($button->localName === 'input' ? (string) $button->getAttribute('value') : $button->textContent));
        $this->messages[] = 'Formulář převeden na prvek Formulář: odesílá se do Poptávek webu a e-mailem (adresa v action se nepoužije).';

        return Build::fresh('formular', array_filter(['pole' => array_slice($field, 0, 20), 'tlacitko' => $text], fn (mixed $v): bool => $v !== '' && $v !== []));
    }

    private function fieldLabel(Element $form, Element $input): string
    {
        $id = $input->getAttribute('id');
        $label = $id !== null && $id !== '' ? $form->querySelector('label[for="' . addcslashes($id, '"\\') . '"]') : null;
        $label ??= $input->closest('label');
        if ($label !== null) {
            $copy = $label->cloneNode(true);
            foreach ($copy->querySelectorAll('input, select, textarea') as $v) {
                $v->remove();
            }
            $text = trim((string) preg_replace('/\s+/', ' ', $copy->textContent));
            if ($text !== '') {
                return rtrim($text, ' *:');
            }
        }

        $firstOption = strtolower($input->localName) === 'select' ? $input->querySelector('option[value=""]')?->textContent : null;

        return trim((string) ($input->getAttribute('placeholder') ?? $input->getAttribute('aria-label') ?? $firstOption ?? $input->getAttribute('name') ?? ''));
    }

    private function quote(Element $el): array
    {
        $signature = $el->querySelector('footer, cite, figcaption');
        $author = trim($signature?->textContent ?? '');
        $signature?->remove();
        $text = trim(preg_replace('#</?p[^>]*>#', ' ', $el->innerHTML) ?? '');

        return Build::fresh('citat', ['text' => $text, 'autor' => ltrim($author, "—–- \t")]);
    }

    /**
     * The element of a recognised widget (Builder\HtmlWidgets): FAQ, Tabs, Video, Map, Embed, Counter, Form – or a placeholder
     * for a form whose fields a script draws. null = after a closer look it is not one (the caller converts it as usual).
     */
    private function widget(string $kind, Element $el): ?array
    {
        // 3.33 review L2: a hero or background video (autoplay, loop or muted <video>) plays by itself – the Video element
        // would turn it into a player behind a click, so for an administrator it stays as Custom HTML
        if ($kind === 'video' && $this->admin && strtolower($el->localName) === 'video'
            && ($el->hasAttribute('autoplay') || $el->hasAttribute('loop') || $el->hasAttribute('muted'))) {
            $this->messages[] = 'A background video (autoplay, loop or muted) stayed as Custom HTML, so it keeps playing by itself.';

            return $this->customHtml($el);
        }
        $element = $this->widgetElement($kind, $el);
        if ($element !== null && !in_array($kind, ['form', 'unreadable_form'], true)) {
            // 3.33 (X4): build_from_html says what it recognised, so Claude knows what not to rebuild by hand
            $this->messages[] = match ($kind) {
                'accordion' => 'An accordion became an FAQ element (' . count($element['obsah']['polozky']) . ' questions; switch faq off in its content when they are not questions).',
                'tabs' => 'Tabs became a Tabs element (' . count($element['obsah']['karty']) . ' tabs).',
                'map' => 'A map became a Map element (' . $element['obsah']['adresa'] . ') – it loads Google Maps only after a click.',
                'video' => 'A video became a Video element – the player loads only after a click.',
                'embed' => 'An embedded page became an Embed element.',
                default => 'A counter became a Counter element (' . $element['obsah']['cislo'] . ').',
            };
        }

        return $element;
    }

    /** The element of a widget kind (widget() adds the note). */
    private function widgetElement(string $kind, Element $el): ?array
    {
        return match ($kind) {
            'form' => $this->form($el),
            'unreadable_form' => $this->formPlaceholder(),
            'accordion' => ($items = HtmlWidgets::accordion($el)) !== null
                ? Build::fresh('faq', ['polozky' => array_map(fn (array $i): array => ['otazka' => $i[0], 'odpoved' => $i[1]], $items)]) : null,
            'tabs' => ($tabs = HtmlWidgets::tabs($el)) !== null
                ? Build::fresh('zalozky', ['karty' => array_map(fn (array $t): array => ['nazev' => $t[0], 'obsah' => $t[1]], $tabs)]) : null,
            'video' => ($video = HtmlWidgets::video($el)) !== null ? Build::fresh('video', ['url' => $video[0], 'titulek' => mb_substr($video[1], 0, 200)]) : null,
            'map' => ($map = HtmlWidgets::mapOfUrl(HtmlWidgets::frameSource($el)) ?? HtmlWidgets::mapOfData($el)) !== null
                ? Build::fresh('mapa', ['adresa' => $map[0], 'priblizeni' => $map[1]]) : null,
            'embed' => ($url = strtolower($el->localName) === 'iframe' ? HtmlWidgets::frameSource($el) : HtmlWidgets::embedOfData($el)) !== null && $url !== ''
                ? Build::fresh('vlozeni', ['adresa' => mb_substr($url, 0, 500), 'titulek' => mb_substr(trim((string) $el->getAttribute('title')), 0, 120)]) : null,
            'counter' => ($counter = HtmlWidgets::counter($el)) !== null ? Build::fresh('pocitadlo', $counter) : null,
            default => null,
        };
    }

    /** A form whose fields a script draws in the browser: a visible placeholder and a note, never an invented form. */
    private function formPlaceholder(): array
    {
        $this->messages[] = 'A form whose fields are drawn by a script could not be read – a placeholder marks its place: add a Form element with the same fields there.';

        return Build::fresh('text', ['html' => '<p><strong>' . e(t('Form from the old site')) . '</strong> – ' . e(t('its fields could not be read. Add a Form element with the same fields in its place.')) . '</p>']);
    }

    /** <kaleta-widget title="N">: the N-th widget an import took out of the page, converted in its place. */
    private function importedWidget(Element $el, int $depth): array
    {
        $title = (string) $el->getAttribute('title');
        $widget = ctype_digit($title) ? ($this->widgets[(int) $title] ?? null) : null;
        if ($widget === null) {
            return [];
        }
        if ($widget['kind'] === 'unreadable_form') {
            return [$this->formPlaceholder()];
        }
        $document = \Kaleta\Core\HtmlLimits::fragmentOrFail($widget['html']); // kept in a variable while its nodes are converted
        $widgets = $this->widgets;
        $this->widgets = []; // a widget never stands for another one
        try {
            return $document->body !== null ? $this->children($document->body, $depth) : [];
        } finally {
            $this->widgets = $widgets;
        }
    }

    private function customHtml(Element $el): ?array
    {
        if (strtolower($el->localName) === 'iframe' && HtmlWidgets::isMapFrame(HtmlWidgets::frameSource($el))) {
            // 3.36: a map whose place the address does not carry – a Map element with the address does the same job for everyone
            // 3.36 review L5: only the letters of a host name go into the note – the frame's address is someone else's text
            $host = (string) preg_replace('/[^a-z0-9.-]/', '', strtolower((string) parse_url(HtmlWidgets::frameSource($el), PHP_URL_HOST)));
            $this->messages[] = 'A map frame without a readable place (' . substr($host, 0, 60) . ') – add a Map element with the address instead.';
            if (!$this->admin) {
                return null;
            }
        }
        if (!$this->admin) {
            $this->messages[] = 'Značka <' . strtolower($el->localName) . '> jde vložit jen jako Vlastní HTML, a to smí jen správce webu – vynechána.';

            return null;
        }

        return Build::fresh('html', ['kod' => self::html($el)]);
    }

    /** Does the element contain block tags (then it is not plain text but structure)? */
    private function hasBlocks(Element $el): bool
    {
        return $el->querySelector(IconLinks::BLOCKS) !== null;
    }

    /** @return list<string> classes in a form the build accepts */
    private function classesOf(Element $el): array
    {
        $classes = preg_split('/\s+/', trim((string) $el->getAttribute('class'))) ?: [];

        return array_values(array_filter($classes, fn (string $t): bool => preg_match(Build::CLASS_PATTERN, $t) === 1));
    }

    /**
     * Rules ".class { … }" from <style> become shared classes. ".class:hover" and @media (max-width: …) are converted to class
     * states (hover, tablet up to 1023 px, mobile up to 767 px): style properties, and what has no property as the state's own declarations
     * (4.0.2). What is not allowed is reported.
     */
    private function styles(string $css): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        // @media with max-width = a builder breakpoint; the block is processed and removed from the CSS
        $css = (string) preg_replace_callback('/@media\s*([^{]*)\{((?:[^{}]*\{[^{}]*\})*[^{}]*)\}/i', function (array $m): string {
            $state = $this->stateFromMedia($m[1]);
            if ($state === null) {
                $this->messages[] = 'Pravidlo @media ' . trim(mb_substr($m[1], 0, 60)) . ' se nepřevádí – builder má breakpointy @media (max-width: 1023px) = tablet a (max-width: 767px) = mobil; stylujte od desktopu dolů.';

                return '';
            }
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', $m[2], $rules, PREG_SET_ORDER);
            foreach ($rules as [, $selectors, $declarations]) {
                $done = [];
                foreach (array_map('trim', explode(',', $selectors)) as $selector) {
                    if (preg_match('/^\.([a-z][a-z0-9_-]*)(:hover|:focus-visible)?$/D', $selector, $t) && preg_match(Build::CLASS_PATTERN, $t[1])) {
                        $this->addClassState($t[1], isset($t[2]) ? 'hover_' . $state : $state, $declarations, $done);
                    } elseif ($selector !== '') {
                        $this->messages[] = 'V @media se převádějí jen selektory jedné třídy; vynecháno: ' . mb_substr($selector, 0, 60) . '.';
                    }
                }
            }

            return '';
        }, $css);
        if (preg_match_all('/@(media|supports|container|keyframes|font-face|import|layer)\b/i', $css, $m)) {
            $this->messages[] = 'Pravidla @' . implode(', @', array_unique(array_map('strtolower', $m[1]))) . ' se nepřevádějí – nastavte je ve stylu prvku nebo třídy v builderu.';
            // nested blocks are removed so that their declarations do not end up in the wrong classes
            do {
                $css = (string) preg_replace('/@[a-z-]+[^{;]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}|@[a-z-]+[^{;]*;/i', '', $css, -1, $count);
            } while ($count > 0);
        }
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $other = [];
        foreach ($rules as [, $selectors, $declarations]) {
            $done = [];
            foreach (array_map('trim', explode(',', $selectors)) as $selector) {
                if (preg_match('/^\.([a-z][a-z0-9_-]*)$/D', $selector, $t) && preg_match(Build::CLASS_PATTERN, $t[1])) {
                    $discarded = [];
                    $this->classes[$t[1]] ??= '';
                    $parts = [];
                    foreach (preg_split('/;(?![^(]*\))/', $declarations) ?: [] as $d) {
                        if (($longhands = BackgroundShorthand::longhands($d)) !== null) { // 4.1.7: the shorthand also resets what was set before it
                            $parts = array_filter($parts, fn (string $p): bool => preg_match('/^\s*background(-|\s*:)/i', $p) !== 1);
                            $this->classes[$t[1]] = trim((string) preg_replace('/(?<=^|; )background(?:-[a-z-]+)?: [^;]*;(?: |$)/i', '', $this->classes[$t[1]]));
                        }
                        array_push($parts, ...($longhands ?? [$d]));
                    }
                    foreach ($parts as $d) {
                        if (($image = Style::ownBackgroundImage($d)) !== null && ($css = Style::underBackgroundImage($this->classes[$t[1]])) !== null) {
                            $this->classes[$t[1]] = $css;
                            $this->classStyles[$t[1]]['zaklad'] = ['obrazek_pozadi' => $image];
                            continue;
                        }
                        $this->classes[$t[1]] = trim($this->classes[$t[1]] . ' ' . Style::customCss($d, $discarded));
                    }
                    foreach ($discarded as $d) {
                        $this->messages[] = 'Třída .' . $t[1] . ': nepovolená deklarace „' . mb_substr($d, 0, 60) . '“ vynechána.';
                        $this->dropped[] = Dropped::classDeclaration($t[1], null, $d);
                    }
                } elseif (preg_match('/^\.([a-z][a-z0-9_-]*)(:hover|:focus-visible|:active)$/D', $selector, $t) && preg_match(Build::CLASS_PATTERN, $t[1])) {
                    $this->addClassState($t[1], $t[2] === ':active' ? 'aktivni' : 'hover', $declarations, $done);
                } elseif ($selector !== '') {
                    $other[] = $selector;
                }
            }
        }
        foreach ($this->classStyles as $className => $style) {
            if (isset($style['zaklad']['obrazek_pozadi'])) {
                $this->classStyles[$className]['zaklad'] += Style::cssBackgroundLayout($this->classes[$className] ?? '');
            }
        }
        foreach ($this->transforms as $className => $moved) {
            $this->classStyles[$className] = Style::withTransformResets($this->classStyles[$className], $moved, $this->classStyles[$className], $moved);
        }
        if ($other !== []) {
            $this->messages[] = 'Převádějí se jen selektory jedné třídy (.karta, .karta:hover); vynecháno: ' . mb_substr(implode(', ', array_unique($other)), 0, 200) . '.';
        }
    }

    /** Builder breakpoint by the @media condition: max-width up to 767 px = mobile, up to 1023 px = tablet; another condition = null. */
    private function stateFromMedia(string $condition): ?string
    {
        if (!preg_match('/^\s*(?:screen\s+and\s+)?\(\s*max-width\s*:\s*(\d+(?:\.\d+)?)(px|rem|em)\s*\)\s*$/i', $condition, $m)) {
            return null;
        }
        $px = (float) $m[1] * (strtolower($m[2]) === 'px' ? 1 : 16);

        return match (true) {
            $px >= 600 && $px < 900 => 'mobil',
            $px >= 900 && $px <= 1280 => 'tablet',
            default => null,
        };
    }

    /**
     * Declarations into a class state (hover, tablet…) as style properties; a safe one without a property stays as it is in the
     * state's own declarations (4.0.2, Style::STATE_CSS), what is not allowed is reported.
     *
     * @param array<string, true> $done the states this rule already went to: ".a:hover, .a:focus-visible" is one state of the builder
     */
    private function addClassState(string $className, string $state, string $declarations, array &$done): void
    {
        if (isset($done[$className . ':' . $state])) {
            return;
        }
        $done[$className . ':' . $state] = true;
        if (!isset(Style::STATUSES[$state])) {
            return;
        }
        foreach (preg_split('/;(?![^(]*\))/', $declarations) ?: [] as $d) {
            if (!str_contains($d, ':')) {
                continue;
            }
            [$property, $value] = array_map('trim', explode(':', $d, 2));
            $properties = Style::fromCss($property, $value);
            $isTransform = strtolower($property) === 'transform';
            if (preg_match('/^(.*?)\s*!\s*important$/isD', trim($d), $m) && ($properties !== null || Style::stateCss($d) !== '')) {
                $this->messages[] = 'Třída .' . $className . ' (' . $state . '): u deklarace „' . mb_substr($m[1], 0, 60) . '“ bylo odebráno !important – stav třídy nepřebíjí vlastní styl prvku.';
            }
            $own = $this->classStyles[$className][Style::STATE_CSS][$state] ?? '';
            if ($properties === null || Style::overlaps($property, $own)) {
                $discarded = [];
                // the same declaration again (a rule repeated for :focus-visible) is kept once, in its last place – the result is the same
                $same = Style::stateCss($d);
                $safe = Style::stateCss(implode(' ', array_filter(preg_split('/(?<=;) /', $own) ?: [], fn (string $o): bool => $o !== $same)) . ' ' . $d, $discarded);
                if ($discarded === []) {
                    $this->classStyles[$className][Style::STATE_CSS][$state] = $safe;
                    if ($isTransform) { // it replaces an earlier transform of this state that became properties
                        $this->classStyles[$className][$state] = array_diff_key($this->classStyles[$className][$state] ?? [], array_flip($this->transforms[$className][$state] ?? []));
                        unset($this->transforms[$className][$state]);
                        if ($this->classStyles[$className][$state] === []) {
                            unset($this->classStyles[$className][$state]);
                        }
                    }
                    continue;
                }
            }
            if ($properties === null) {
                $this->messages[] = 'Třída .' . $className . ' (' . $state . '): nepovolená deklarace „' . mb_substr(trim($d), 0, 60) . '“ vynechána.';
                $this->dropped[] = Dropped::classDeclaration($className, $state, trim($d));
                continue;
            }
            $this->classStyles[$className][$state] = array_merge($this->classStyles[$className][$state] ?? [], $properties);
            if ($isTransform) {
                $this->transforms[$className][$state] = array_values(array_unique([...$this->transforms[$className][$state] ?? [], ...array_keys($properties)]));
            }
        }
    }

    /** The element's whole HTML including the tag. Dom\Element has the outerHTML property only from PHP 8.5 – Kaleta runs on 8.3 and 8.4 too. */
    private static function html(\Dom\Element $el): string
    {
        return $el->ownerDocument->saveHtml($el);
    }
}
