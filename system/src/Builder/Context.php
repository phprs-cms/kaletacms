<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\App;
use Kaleta\Core\Files;
use Kaleta\Core\Images;

/**
 * Render state of one page of the site: what was used (so that the CSS covers only what is needed) across the page build and
 * the site parts (header, footer, wrapper), so that the page gets a single CSS block. Editor mode switches with the build being rendered.
 */
final class Context
{
    /** The page has an element with a display condition – it must not go into the page cache. */
    public bool $withoutCache = false;

    /** @var array<string, true> element types on the page */
    public array $types = [];

    /** @var array<string, true> classes on the page */
    public array $classes = [];

    /** CSS of elements with their own style (layer „prvky“). */
    public string $css = '';

    /** @var list<array{0:string, 1:string}> questions and answers from FAQ elements – for the page's structured data */
    public array $faq = [];

    /** @var array<string, list<array<string, mixed>>> the menus by location (hlavni, paticka) as Core\Menu::items() gives them (supplied by the site) */
    public array $menu = [];

    /** Path of the displayed page (for aria-current in the navigation). */
    public string $path = '';

    /** Finished switcher of the site's language versions (empty on a single-language site). */
    public string $languages = '';

    /** @var array<string, array{nazev:string, url:string, aktivni:bool, preklad:bool, hreflang:bool}> language versions for the Language switcher element */
    public array $languageList = [];

    /** Light and dark color scheme switcher for visitors (empty when disabled); the Navigation element adds it after the menu. */
    public string $colorScheme = '';

    /** @var array<string, array{0: string, 1: string}>|null values of the collection item for {{tags}} (inside a Collection list and on the item page) */
    public ?array $item = null;

    /** @var array<string, array{0: string, 1: string}>|null 4.0.7: values of the news item while its wrapper renders, when the wrapper places them (NewsWrapper) */
    public ?array $newsItem = null;

    /** @var array{idk: int, id: int, ids: list<int>}|null the category page being shown (3.7): the category and it with its subcategories */
    public ?array $category = null;

    /** @var array{kolekce: array<string, mixed>, polozka: array<string, mixed>}|null the item whose page is shown (3.7, Previous / next item) */
    public ?array $itemPage = null;

    /** The item list of the category page shown asked for a page past its last one (3.7) – the site answers 404. */
    public bool $pastEnd = false;

    /** 4.1.7: the item list of the category page shown has pages and reads ?page=. */
    public bool $paged = false;

    /**
     * 4.1.7: registrations of events by collection (Core\Calendar::registrations), read once for all cards of the page.
     *
     * @var array<int, array<string, list<string>>|null>
     */
    public array $registrations = [];

    /** Collection list depth: the elements inside repeat, so they get their style through a class, not through the id. */
    public int $inLoop = 0;

    /** @var array<int, array<string, mixed>|null> loaded components (one component is often on a page several times) */
    public array $components = [];

    /** @var list<int> components being rendered right now (protection against a component inside itself) */
    public array $nesting = [];

    /**
     * @var array<string, array{pred: string, za: string, skupiny?: list<array{label: string, html: string}>}> controls around an
     *     element (filters and pagination of a collection list) by id; 4.0.13: the groups of a grouped list (heading, cards)
     */
    public array $surroundings = [];

    /** @var array<string, true> elements whose CSS is already on the page */
    public array $styles = [];

    /** Where the build being rendered comes from: „stranka:<id>“ or „cast:<typ>:<jazyk>“ (the form finds its fields by it). */
    public string $source = '';

    /** @var list<array{0: string, 1: string}> breadcrumbs of the displayed page: [text, url]; the last one is the page itself (url '') */
    public array $breadcrumbs = [];

    /** Content the system inserts into the wrapper (the „Obsah stránky“ (page content) element): news item, list, 404 page. */
    public string $content = '';

    /** Heading anchors from texts on the page (Elements\Text) – so that they do not repeat on one page. @var array<string, true> */
    public array $anchors = [];

    /** Id of the image that loads at once without its editor asking (the first image of a page's first section, 3.5); '' = none. */
    public string $leadImage = '';

    /** 4.0.7: any image of the build being rendered loads with priority, the lead image or one an editor chose further down – the background of the first section is then not preloaded. */
    public bool $priorityImage = false;

    /** 4.0.7: <link rel="preload"> of the first section's background image (Build::html, dropped by Build::css when a class could hide it); '' = none. */
    public string $preload = '';

    /** @var list<string> 4.0.7: the shared classes of the section $preload belongs to */
    public array $preloadClasses = [];

    /** Comment mode of a shared preview (2.15, Core\DraftComments): elements carry data-ka-id so a comment can point at one, nothing else of the editor. */
    public bool $markIds = false;

    /** 4.1.1: the request came with a valid signed preview link (one draft or the whole site) – the Pre-order element shows its form there even while paused. */
    public bool $signedPreview = false;

    /** 4.1.3: the inside of a component on the builder's canvas: $editor is off there, but an element an empty property leaves blank is still shown. */
    public bool $canvas = false;

    public function __construct(public readonly App $app, public bool $editor = false)
    {
    }

    public function url(string $path): string
    {
        return $this->app->url($path);
    }

    /** @var array<string, string> 3.58 (C3): base CSS an element's choice needs on this page (key => rules), in the builder layer after the types' own */
    public array $baseCss = [];

    /** @var array<string, ?string> 3.58: focal points of background images already looked up in this request (path => "x% y%" | null) */
    private array $focalPoints = [];

    /**
     * 3.58 (A3): the focal point Media holds for a background image of the site ("30% 40%"), null for the centre. Only the site's
     * own media (a -1200 or -nahled variant counts as its original), one query per distinct image and request; an https image
     * has none.
     */
    public function focalPoint(string $src): ?string
    {
        if (!preg_match('#^/?(?:[A-Za-z0-9_.-]+/){0,3}?(media/\d{4}/\d{2}/[a-z0-9-]+?)(?:-1200|-nahled)?\.(jpg|png|webp)$#iD', $src, $m)) {
            return null;
        }
        $path = $m[1] . '.' . strtolower($m[2]);
        if (!array_key_exists($path, $this->focalPoints)) {
            $this->focalPoints[$path] = Style::focalValue($this->app->db()->value('SELECT ohnisko FROM {media} WHERE obr_poloha = ? LIMIT 1', [$path]));
        }

        return $this->focalPoints[$path];
    }

    /** @var array<string, ?string> 4.0.9: phone files of background images already looked up in this request (stored address => variant | null) */
    private array $phoneImages = [];

    /**
     * 4.0.9: the 1200 px variant of a background image from Media (Style::mediumVariant) when its file exists and is 1200 px
     * wide, else null – an original no wider than that has none. Images::save() measures the longer side, so the variant of a
     * portrait photo is narrower (800 × 1200 of 1333 × 2000) and would be upscaled across a phone: that one keeps the original.
     * For Style::css() and Style::backgroundPreload() of an element's own style; one look at the file per image and request.
     */
    public function phoneImage(string $src): ?string
    {
        if (!array_key_exists($src, $this->phoneImages)) {
            $variant = Style::mediumVariant($src);
            $file = $variant !== null ? KALETA_ROOT . '/' . $this->mediaPath($variant) : '';
            $size = $file !== '' && Files::isFile($file) ? @getimagesize($file) : false;
            $this->phoneImages[$src] = is_array($size) && $size[0] >= Images::MEDIUM_SIDE ? $variant : null;
        }

        return $this->phoneImages[$src];
    }

    /** Image url from media/ completed with the installation path; a foreign url stays. */
    public function image(string $src): string
    {
        return preg_match('#^(https?:)?//|^/#', $src) ? $src : $this->app->request->basePath() . '/' . $src;
    }

    /** The srcset of an image address that image() gave: the variants made on upload; '' for a foreign, small or unknown image. */
    public function srcset(string $url): string
    {
        if (!preg_match('#media/\d{4}/\d{2}/#', $url)) {
            return '';
        }

        return Images::srcset($this->mediaPath($url), $this->app->request->basePath());
    }

    /**
     * 4.0.2: src, srcset and sizes of a lazy image inside an element. An image without variants gets only its src. "auto" (the
     * browser takes the laid-out width) goes with width and height: the browser then leaves the natural size of the image out of
     * the layout, so height: auto needs the proportions from the attributes.
     *
     * @param string $sizes the sizes for browsers that do not know "auto"
     */
    public function lazySource(string $src, string $sizes): string
    {
        $url = $this->image($src);
        $html = ' src="' . e($url) . '"';
        if (($srcset = $this->srcset($url)) === '') {
            return $html;
        }
        $file = KALETA_ROOT . '/' . $this->mediaPath($url);
        $size = Files::isFile($file) ? @getimagesize($file) : false;

        return $html . ' srcset="' . e($srcset) . '" sizes="' . ($size !== false ? 'auto, ' : '') . $sizes . '"'
            . ($size !== false ? ' width="' . $size[0] . '" height="' . $size[1] . '"' : '');
    }

    /** An address of the site without the installation path and the leading slash (media/2026/09/photo.jpg). */
    private function mediaPath(string $url): string
    {
        $base = $this->app->request->basePath();

        return ltrim(str_starts_with($url, $base . '/') ? substr($url, strlen($base)) : $url, '/');
    }
}
