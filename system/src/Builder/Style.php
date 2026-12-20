<?php

declare(strict_types=1);

namespace Kaleta\Builder;

/**
 * Style of an element or class: {"zaklad": {...}, "tablet": {...}, "mobil": {...}, "hover": {...}}.
 * The properties are curated (PROPERTIES) and prefer design system tokens (spacing „l“, color „primarni“, step „2“);
 * a free value works too, but only in a safe form. Editing one breakpoint never touches another.
 * A shared class can also carry declarations without a property, per state: "css": {"hover": "filter: …;", "mobil": …} (STATE_CSS).
 */
final class Style
{
    /** Breakpoints and states: key => media query or pseudo-class (empty = base). */
    public const array STATUSES = [
        'zaklad' => '',
        'tablet' => '@media (max-width: 1023px)',
        'mobil' => '@media (max-width: 767px)',
        'hover' => ':hover',     // also applies to keyboard focus (:focus-visible) – whoever does not use a mouse sees the same
        'aktivni' => ':active',  // press (button, card link)
        // state on a smaller screen: hover and press can be fine-tuned separately for tablet and mobile
        'hover_tablet' => '@media (max-width: 1023px)',
        'hover_mobil' => '@media (max-width: 767px)',
        'aktivni_tablet' => '@media (max-width: 1023px)',
        'aktivni_mobil' => '@media (max-width: 767px)',
    ];

    /**
     * 4.0.2: the key of a class style that holds the state's own declarations: {"css": {"mobil": "float: none;"}} – the base state's
     * are in the column css. It stands beside the states, not inside them: 4.0.1 (after a rollback) skips a key it does not know
     * there, while an unknown property inside a state would fail the page.
     */
    public const string STATE_CSS = 'css';
    /** The most bytes of own declarations one state keeps – the whole style has to fit the column (TEXT). */
    private const int STATE_CSS_LENGTH = 2000;
    /** The properties fromCss() makes of a transform: translate and scale. */
    public const array TRANSFORM_KEYS = ['posun', 'meritko'];

    /**
     * key => [CSS property, type, group, label, enumeration options]
     * Types: mezera | delka | barva | krok | zaobleni | stin | ramecek | vyber | cislo | obrazek | sloupce | radky | oblasti | oblast | text
     */
    public const array PROPERTIES = [
        // layout
        // revert-layer (3.21): shown with the element's own display from its base CSS (a button stays inline-flex) – what the builder
        // writes where an element hidden on a larger screen must show again on a smaller one
        'zobrazeni' => ['display', 'vyber', 'rozlozeni', 'Display', ['block' => 'blok', 'flex' => 'flex (row / column)', 'grid' => 'mřížka', 'none' => 'skrýt', 'revert-layer' => 'as the element is by default']],
        'smer' => ['flex-direction', 'vyber', 'rozlozeni', 'Direction', ['row' => 'side by side', 'column' => 'stacked', 'row-reverse' => 'side by side, reversed', 'column-reverse' => 'stacked, reversed']],
        'zalamovani' => ['flex-wrap', 'vyber', 'rozlozeni', 'Wrapping', ['wrap' => 'zalamovat', 'nowrap' => 'nezalamovat']],
        'sloupce' => ['grid-template-columns', 'sloupce', 'rozlozeni', 'Grid columns', null],
        'radky' => ['grid-template-rows', 'radky', 'rozlozeni', 'Grid rows', null],
        'oblasti' => ['grid-template-areas', 'oblasti', 'rozlozeni', 'Grid areas', null],
        'oblast' => ['grid-area', 'oblast', 'rozlozeni', 'Grid area (name)', null],
        'rozpeti_sloupcu' => ['grid-column', 'vyber', 'rozlozeni', 'Span columns (in grid)', ['span 2' => '2 columns', 'span 3' => '3 columns', 'span 4' => '4 columns', '1 / -1' => 'full width']],
        'rozpeti_radku' => ['grid-row', 'vyber', 'rozlozeni', 'Span rows (in grid)', ['span 2' => '2 rows', 'span 3' => '3 rows', 'span 4' => '4 rows']],
        'mezera' => ['gap', 'mezera', 'rozlozeni', 'Gap between elements', null],
        'zarovnani' => ['align-items', 'vyber', 'rozlozeni', 'Alignment (cross axis)', ['start' => 'začátek', 'center' => 'střed', 'end' => 'konec', 'stretch' => 'roztáhnout', 'baseline' => 'účaří']],
        'rozmisteni' => ['justify-content', 'vyber', 'rozlozeni', 'Distribution (main axis)', ['start' => 'začátek', 'center' => 'střed', 'end' => 'konec', 'space-between' => 'space between', 'space-around' => 'rovnoměrně']],
        'vlastni_zarovnani' => ['align-self', 'vyber', 'rozlozeni', 'Self alignment', ['start' => 'začátek', 'center' => 'střed', 'end' => 'konec', 'stretch' => 'roztáhnout']],
        'poradi' => ['order', 'cislo', 'rozlozeni', 'Pořadí', null],
        'rust' => ['flex', 'vyber', 'rozlozeni', 'Flex growth', ['1 1 0%' => 'fill the space', '0 0 auto' => 'by content']],
        // dimensions
        'sirka' => ['width', 'delka', 'rozmery', 'Width', null],
        'max_sirka' => ['max-width', 'delka', 'rozmery', 'Max width', null],
        'vyska' => ['height', 'delka', 'rozmery', 'Height', null],
        'min_vyska' => ['min-height', 'delka', 'rozmery', 'Min height', null],
        'pomer_stran' => ['aspect-ratio', 'vyber', 'rozmery', 'Aspect ratio', ['1' => '1 : 1', '4/3' => '4 : 3', '3/2' => '3 : 2', '16/9' => '16 : 9', '21/9' => '21 : 9', '3/4' => '3 : 4']],
        'prizpusobeni' => ['object-fit', 'vyber', 'rozmery', 'Image fit', ['cover' => 'cover (crop)', 'contain' => 'whole image']],
        'na_stred' => ['margin-inline', 'vyber', 'rozmery', 'Centre', ['auto' => 'ano']],
        // spacing
        'odsazeni_y' => ['padding-block', 'mezera', 'mezery', 'Padding top and bottom', null],
        'odsazeni_x' => ['padding-inline', 'mezera', 'mezery', 'Padding left and right', null],
        'okraj_nahore' => ['margin-block-start', 'mezera', 'mezery', 'Margin top', null],
        'okraj_dole' => ['margin-block-end', 'mezera', 'mezery', 'Margin bottom', null],
        'okraj_vlevo' => ['margin-inline-start', 'mezera', 'mezery', 'Outer margin left', null],
        'okraj_vpravo' => ['margin-inline-end', 'mezera', 'mezery', 'Outer margin right', null],
        // typography: first the named style from Appearance, the individual properties below it fine-tune it
        'typ_styl' => ['font', 'vyber', 'typografie', 'Typography style', [
            'titulek' => 'Main title', 'nadpis-sekce' => 'Section heading', 'podnadpis' => 'Podnadpis', 'perex' => 'Lead',
            'text' => 'Body text', 'drobny' => 'Small text', 'nadtitulek' => 'Eyebrow',
        ]],
        'velikost_pisma' => ['font-size', 'krok', 'typografie', 'Font size', null],
        'tloustka_pisma' => ['font-weight', 'vyber', 'typografie', 'Font weight', ['300' => 'tenké', '400' => 'normální', '500' => 'střední', '600' => 'polotučné', '700' => 'tučné', '800' => 'extra bold']],
        'pismo' => ['font-family', 'vyber', 'typografie', 'Font', ['var(--ka-pismo-text)' => 'textové', 'var(--ka-pismo-titulky)' => 'titulkové']],
        'zarovnani_textu' => ['text-align', 'vyber', 'typografie', 'Text alignment', ['start' => 'vlevo', 'center' => 'na střed', 'end' => 'vpravo']],
        'radkovani' => ['line-height', 'vyber', 'typografie', 'Line height', ['1.1' => 'těsné', '1.3' => 'menší', '1.6' => 'běžné', '1.8' => 'volné']],
        // 3.58 (C2): a link's underline (a class's hover state can take it away or bring it back)
        'podtrzeni' => ['text-decoration', 'vyber', 'typografie', 'Underline', ['none' => 'none', 'underline' => 'underlined']],
        'velka_pismena' => ['text-transform', 'vyber', 'typografie', 'Capitals', ['uppercase' => 'UPPERCASE', 'none' => 'normální']],
        'proklad' => ['letter-spacing', 'vyber', 'typografie', 'Letter spacing', ['-0.02em' => 'užší', '0' => 'normální', '0.06em' => 'širší', '0.12em' => 'široký']],
        'max_radek' => ['max-width', 'vyber', 'typografie', 'Line length', ['var(--ka-sirka-textu)' => 'comfortable for reading', '20ch' => 'short (headline)', '60ch' => '60 characters']],
        'barva' => ['color', 'barva', 'typografie', 'Text colour', null],
        // background and border
        'pozadi' => ['background-color', 'barva', 'pozadi', 'Background colour', null],
        'obrazek_pozadi' => ['background-image', 'obrazek', 'pozadi', 'Background image', null],
        // 3.58 (A1): how the background image fills the area and where it sits; unset = cover and the image's focal point (Media), else the centre
        'velikost_pozadi' => ['background-size', 'vyber', 'pozadi', 'Background size', ['cover' => 'fill the area (crop)', 'contain' => 'whole image', 'auto' => 'original size', 'vzor' => 'repeat as a pattern']],
        'poloha_pozadi' => ['background-position', 'vyber', 'pozadi', 'Background position', ['ohnisko' => 'focal point (from Media)', 'center' => 'centre', 'top' => 'top', 'bottom' => 'bottom',
            'left' => 'left', 'right' => 'right', 'top left' => 'top left', 'top right' => 'top right', 'bottom left' => 'bottom left', 'bottom right' => 'bottom right']],
        'prechod' => ['background-image', 'vyber', 'pozadi', 'Gradient', [
            'linear-gradient(135deg, var(--ka-barva-primarni), var(--ka-barva-sekundarni))' => 'primary → secondary',
            'linear-gradient(180deg, var(--ka-barva-primarni-jemna), var(--ka-barva-pozadi))' => 'soft from the top',
            'linear-gradient(180deg, var(--ka-barva-pozadi), var(--ka-barva-plocha))' => 'background → surface',
            'radial-gradient(circle at 25% 15%, var(--ka-barva-primarni-jemna), transparent 60%)' => 'glow in the corner',
            'linear-gradient(180deg, transparent, rgb(0 0 0 / 0.55))' => 'darken at the bottom (over a photo)',
        ]],
        'paralaxa' => ['background-attachment', 'vyber', 'pozadi', 'Background image on scroll', ['fixed' => 'stays fixed (parallax)', 'scroll' => 'scrolls with content']],
        'prekryv' => ['--ka-prekryv', 'barva', 'pozadi', 'Image overlay (colour)', null],
        'ramecek' => ['border', 'ramecek', 'pozadi', 'Border', ['none' => 'žádný', '1px solid var(--ka-barva-linka)' => 'tenký', '2px solid currentColor' => 'výrazný', '2px solid var(--ka-barva-primarni)' => 'in the primary colour']],
        'barva_ramecku' => ['border-color', 'barva', 'pozadi', 'Border colour', null],
        'linka_nahore' => ['border-block-start', 'vyber', 'pozadi', 'Top line', ['none' => 'žádná', '1px solid var(--ka-barva-linka)' => 'tenká', '2px solid var(--ka-barva-primarni)' => 'in the primary colour']],
        'linka_dole' => ['border-block-end', 'vyber', 'pozadi', 'Bottom line', ['none' => 'žádná', '1px solid var(--ka-barva-linka)' => 'tenká', '2px solid var(--ka-barva-primarni)' => 'in the primary colour']],
        'zaobleni' => ['border-radius', 'zaobleni', 'pozadi', 'Corner radius', null],
        'stin' => ['box-shadow', 'stin', 'pozadi', 'Shadow', null],
        'pruhlednost' => ['opacity', 'vyber', 'pozadi', 'Opacity', ['1' => 'žádná', '0.8' => '80 %', '0.6' => '60 %', '0.4' => '40 %']],
        'orez' => ['overflow', 'vyber', 'pozadi', 'Overflow', ['hidden' => 'oříznout', 'visible' => 'nechat']],
        'pozice' => ['position', 'vyber', 'pokrocile', 'Placement', ['static' => 'in the flow (no anchor)', 'relative' => 'normal (anchor for nested)', 'sticky' => 'sticky on scroll', 'absolute' => 'free within parent', 'fixed' => 'fixed in window']],
        'odshora' => ['top', 'mezera', 'pokrocile', 'From top', null],
        'zdola' => ['bottom', 'mezera', 'pokrocile', 'From bottom', null],
        // the start and end sides (left and right in a left-to-right language, mirrored in Arabic); the stored keys keep their names
        'zleva' => ['inset-inline-start', 'mezera', 'pokrocile', 'From left', null],
        'zprava' => ['inset-inline-end', 'mezera', 'pokrocile', 'From right', null],
        'posun' => ['translate', 'vyber', 'pokrocile', 'Offset', ['0 -4px' => 'nadzvednout', '0 -0.5rem' => 'lift more', '0 4px' => 'snížit', '-50% -50%' => 'centre (with free positioning)']],
        'meritko' => ['scale', 'vyber', 'pokrocile', 'Scale', ['0.95' => '95 %', '1' => '100 %', '1.03' => '103 %', '1.05' => '105 %', '1.1' => '110 %']],
        'otoceni' => ['rotate', 'vyber', 'pokrocile', 'Rotation', ['-3deg' => '−3°', '3deg' => '3°', '-90deg' => '−90°', '90deg' => '90°', '180deg' => '180°']],
        'plynule' => ['transition', 'vyber', 'pokrocile', 'Smooth change (on hover)', ['all 0.2s ease' => 'rychlá', 'all 0.4s ease' => 'pomalejší', 'none' => 'žádná']],
        'vrstva' => ['z-index', 'cislo', 'pokrocile', 'Layer (above other content)', null],
        // reveal on scroll: an animation driven by page scrolling (CSS scroll-driven), without JavaScript; where the browser cannot do it, the element is visible right away
        'animace' => ['animation', 'vyber', 'pokrocile', 'Reveal on scroll', ['ka-objevit' => 'prolnutí', 'ka-vyjet' => 'slide up', 'ka-priblizit' => 'přiblížení',
            'ka-zleva' => 'slide in from the left', 'ka-zprava' => 'slide in from the right', 'ka-rozostreni' => 'from a blur', 'none' => 'žádné']],
        // motion while the element crosses the window (2.7): parallax, a slight rotation or growing into view – scroll-driven CSS as well
        'pohyb' => ['animation', 'vyber', 'pokrocile', 'Motion while scrolling', ['ka-paralaxa' => 'parallax (slower than the page)', 'ka-paralaxa-silna' => 'stronger parallax',
            'ka-natoceni' => 'slight rotation', 'ka-rust' => 'grows into view', 'none' => 'žádný']],
        // a ready-made hover effect (2.7): the change and its smooth transition in one choice; the hover state still fine-tunes it
        'najeti' => ['transition', 'vyber', 'pokrocile', 'Effect on hover', ['zvednout' => 'lift with a shadow', 'zvetsit' => 'grow slightly', 'posunout' => 'nudge to the side',
            'zesvetlit' => 'fade a little', 'none' => 'žádný']],
    ];

    /**
     * Keyframes of the scroll animations: name => [keyframes, animation-range]. Build::css adds only those a page uses.
     */
    public const array KEYFRAMES = [
        'ka-objevit' => ['from { opacity: 0; }', 'entry 0% cover 28%'],
        'ka-vyjet' => ['from { opacity: 0; translate: 0 2.5rem; }', 'entry 0% cover 28%'],
        'ka-priblizit' => ['from { opacity: 0; scale: 0.92; }', 'entry 0% cover 28%'],
        'ka-zleva' => ['from { opacity: 0; translate: -3rem 0; }', 'entry 0% cover 28%'],
        'ka-zprava' => ['from { opacity: 0; translate: 3rem 0; }', 'entry 0% cover 28%'],
        'ka-rozostreni' => ['from { opacity: 0; filter: blur(12px); }', 'entry 0% cover 28%'],
        'ka-paralaxa' => ['from { translate: 0 3rem; } to { translate: 0 -3rem; }', 'cover 0% cover 100%'],
        'ka-paralaxa-silna' => ['from { translate: 0 7rem; } to { translate: 0 -7rem; }', 'cover 0% cover 100%'],
        'ka-natoceni' => ['from { rotate: -4deg; } to { rotate: 4deg; }', 'cover 0% cover 100%'],
        'ka-rust' => ['from { scale: 0.85; } to { scale: 1; }', 'entry 0% cover 45%'],
    ];

    /** Hover effects: name => declarations on hover (and on keyboard focus). */
    private const array HOVER_EFFECTS = [
        'zvednout' => 'translate: 0 -4px; box-shadow: var(--ka-stin-l, 0 12px 28px rgb(0 0 0 / 0.14));',
        'zvetsit' => 'scale: 1.03;',
        'posunout' => 'translate: 4px 0;',
        'zesvetlit' => 'opacity: 0.82;',
    ];

    public const array GROUPS = ['rozlozeni' => 'Rozložení', 'rozmery' => 'Rozměry', 'mezery' => 'Spacing', 'typografie' => 'Typography', 'pozadi' => 'Background and border', 'pokrocile' => 'Pokročilé'];

    /** Safe form of a free value: numbers with units, keywords, calc/min/max/clamp, var(--ka-…). Never ; { } < > \ or url(). */
    private const string FREE_VALUE_PATTERN = '/^(?!.*(?:url|expression|javascript|@import))[-a-z0-9 .,%()#+*\/]{1,80}$/iD';
    /** A custom colour (3.26: a constant, so image/stavitel.js can mirror it – the builder checks the field before saving). */
    private const string COLOR_PATTERN = '/^(#[0-9a-f]{3,8}|transparent|currentColor|(rgba?|hsla?|oklch|oklab|lab|lch|hwb)\([0-9., %\/+-]{3,60}\)|var\(--ka-barva-[a-z-]{1,30}\))$/iD';
    private const string LENGTH_PATTERN = '/^(auto|0|-?\d{1,5}(\.\d{1,4})?(px|rem|em|%|vw|vh|svh|dvh|ch|fr)|(min|max|clamp|calc)\([-a-z0-9 .,%+*\/()]{1,70}\)|var\(--ka-[a-z0-9-]{1,40}\)|fit-content|min-content|max-content)$/iD';

    /**
     * Sanitizes a style: it knows only the states from STATUSES and the properties from PROPERTIES; an invalid value is discarded and written to $errors.
     *
     * @param array<string, string> $errors path => error text (for the editor's and MCP's message)
     * @param bool $ofClass the style of a shared class: the own declarations of its states (STATE_CSS) are kept too, cleaned
     * @return array<string, array<string, string>>
     */
    public static function sanitize(mixed $style, string $path = '', array &$errors = [], bool $ofClass = false): array
    {
        $clean = [];
        foreach (is_array($style) ? $style : [] as $state => $properties) {
            if ($ofClass && $state === self::STATE_CSS) {
                if (($css = self::sanitizeStateCss($properties, $path . '.' . $state, $errors)) !== []) {
                    $clean[$state] = $css;
                }
                continue;
            }
            if (!isset(self::STATUSES[$state]) || !is_array($properties)) {
                $errors[$path . '.' . $state] = 'Neznámý breakpoint nebo stav (povolené: ' . implode(', ', array_keys(self::STATUSES)) . ').';
                continue;
            }
            foreach ($properties as $key => $value) {
                if (!isset(self::PROPERTIES[$key])) {
                    $errors[$path . '.' . $state . '.' . $key] = 'Neznámá vlastnost stylu.';
                    continue;
                }
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($value === '') {
                    continue;
                }
                if (self::value($key, $value) === null) {
                    $errors[$path . '.' . $state . '.' . $key] = 'Neplatná hodnota „' . mb_substr($value, 0, 40) . '“.';
                    continue;
                }
                $clean[$state][$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * 4.0.2: the own declarations of a class's states (STATE_CSS), cleaned; the base state has the column css for them.
     *
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    private static function sanitizeStateCss(mixed $states, string $path, array &$errors): array
    {
        $clean = [];
        $allowed = array_diff(array_keys(self::STATUSES), ['zaklad']);
        foreach (is_array($states) ? $states : [] as $state => $css) {
            if (!in_array($state, $allowed, true) || !is_string($css)) {
                $errors[$path . '.' . $state] = 'Neznámý breakpoint nebo stav (povolené: ' . implode(', ', $allowed) . ').';
                continue;
            }
            $discarded = [];
            $unforced = [];
            if (($safe = self::stateCss($css, $discarded, $unforced)) !== '') {
                $clean[$state] = $safe;
            }
            if ($unforced !== []) {
                $errors[$path . '.' . $state] = 'Odebráno !important – stav třídy nepřebíjí vlastní styl prvku: ' . mb_substr(implode('; ', $unforced), 0, 60);
            }
            foreach ($discarded as $d) {
                $errors[$path . '.' . $state] = 'Nepovolená deklarace: ' . mb_substr($d, 0, 60);
            }
        }

        return $clean;
    }

    /**
     * 4.0.2: a class style from CSS over the stored one (save_classes): a state the new style says anything about – a property or
     * an own declaration – is taken anew as a whole, the other states stay.
     *
     * @param array<string, mixed> $new
     * @param array<string, mixed> $previous
     * @return array<string, mixed>
     */
    public static function mergeStates(array $new, array $previous): array
    {
        $own = fn (array $style): array => is_array($style[self::STATE_CSS] ?? null) ? $style[self::STATE_CSS] : [];
        $keptCss = array_diff_key($own($previous), $new, $own($new));
        $kept = array_diff_key($previous, $new, $own($new), [self::STATE_CSS => true]);
        // a stored state no longer says whether its scale and offset came from a transform – the rule that changes it is taken at its word
        $moved = fn (array $style): array => array_map(fn (mixed $p): array => array_values(array_intersect(self::TRANSFORM_KEYS, array_keys((array) $p))), array_diff_key($style, ['zaklad' => true, self::STATE_CSS => true]));
        $new = self::withTransformResets($new, $moved($new), $kept + [self::STATE_CSS => $keptCss], $moved($kept));
        $css = $own($new) + $keptCss;
        unset($new[self::STATE_CSS]);
        if (isset($new['zaklad']) && is_array($previous['zaklad'] ?? null)) {
            // 4.1.4: the base rule brings only a background image – the base properties chosen in the builder stay beside it
            $new['zaklad'] += array_diff_key($previous['zaklad'], ['velikost_pozadi' => true, 'poloha_pozadi' => true, 'prechod' => true]);
        }

        return $new + $kept + ($css !== [] ? [self::STATE_CSS => $css] : []);
    }

    /**
     * 4.0.2: fromCss() turns "transform: scale(…)" and "translate(…)" into the CSS properties scale and translate, which a transform
     * in another state (none, rotate(…)) does not undo, and the other way round. In CSS the winning transform replaces the whole
     * one before it, so a state with its own transform also resets what the states under it set, and a state with a mapped one
     * resets their own transform.
     *
     * @param array<string, mixed> $style the class style whose states are completed
     * @param array<string, list<string>> $moved state => the TRANSFORM_KEYS a transform set in $style
     * @param array<string, mixed> $under the style the states can lie over (the same one, or what the class has stored)
     * @param array<string, list<string>> $movedUnder the same as $moved for $under
     * @return array<string, mixed>
     */
    public static function withTransformResets(array $style, array $moved, array $under, array $movedUnder): array
    {
        $hasOwn = fn (array $s, string $state): bool => preg_match('/(^|; )transform:/', (string) ($s[self::STATE_CSS][$state] ?? '')) === 1;
        // whether the rule of $state wins over the one of $lower where both apply (Style::css: a pseudo-class first, then the order)
        $order = array_flip(['hover', 'aktivni', 'tablet', 'hover_tablet', 'aktivni_tablet', 'mobil', 'hover_mobil', 'aktivni_mobil']);
        $rank = fn (string $state): int => (in_array($state, ['tablet', 'mobil'], true) ? 0 : 100) + ($order[$state] ?? 0);
        $completed = $style;
        foreach (array_keys($order) as $state) {
            $resets = [];
            foreach (array_keys($order) as $lower) {
                if ($rank($lower) >= $rank($state)) {
                    continue;
                }
                if ($hasOwn($style, $state)) {
                    foreach (array_diff($movedUnder[$lower] ?? [], array_keys((array) ($style[$state] ?? []))) as $key) {
                        $resets[self::PROPERTIES[$key][0]] = self::value($key, (string) ($under['zaklad'][$key] ?? '')) ?? 'none';
                    }
                } elseif (($moved[$state] ?? []) !== [] && $hasOwn($under, $lower)) {
                    $resets['transform'] = 'none';
                }
            }
            $css = (string) ($style[self::STATE_CSS][$state] ?? '');
            foreach ($resets as $property => $value) {
                if (!preg_match('/(^|; )' . $property . ':/', $css)) {
                    $css = trim($property . ': ' . $value . '; ' . $css);
                }
            }
            $discarded = [];
            if ($css !== '' && ($css = self::stateCss($css, $discarded)) !== '' && $discarded === []) {
                $completed[self::STATE_CSS][$state] = $css;
            }
        }

        return $completed;
    }

    /** CSS value for a stored property value; null = invalid. */
    public static function value(string $key, string $value): ?string
    {
        [, $type, , , $options] = self::PROPERTIES[$key];

        return match ($type) {
            'vyber' => isset($options[$value]) ? $value : null,
            'mezera' => isset(DesignSystem::SPACES[$value]) ? 'var(--ka-mezera-' . $value . ')' : (preg_match(self::LENGTH_PATTERN, $value) ? $value : null),
            'delka' => preg_match(self::LENGTH_PATTERN, $value) ? $value : null,
            'krok' => in_array($value, DesignSystem::STEPS, true) ? 'var(--ka-krok-' . $value . ')' : (preg_match(self::LENGTH_PATTERN, $value) ? $value : null),
            'barva' => self::color($value),
            'zaobleni' => isset(DesignSystem::RADII[$value]) ? 'var(--ka-zaobleni-' . $value . ')' : (preg_match(self::LENGTH_PATTERN, $value) ? $value : null),
            'stin' => isset(DesignSystem::SHADOWS[$value]) ? 'var(--ka-stin-' . $value . ')' : ($value === 'none' ? 'none' : self::shadow($value)),
            'ramecek' => isset($options[$value]) ? $value : self::border($value),
            'radky' => preg_match('/^([1-9]|1[0-2])$/', $value) ? 'repeat(' . $value . ', auto)' : (preg_match('/^((\d{1,2}(\.\d)?fr|auto|min-content|max-content|\d{1,4}(px|rem))\s?){1,8}$/', $value) ? trim($value) : null),
            'oblasti' => self::areas($value),
            'oblast' => preg_match('/^[a-z][a-z0-9-]{0,20}$/D', $value) ? $value : null,
            'cislo' => preg_match('/^-?\d{1,3}$/', $value) ? $value : null,
            'sloupce' => self::columns($value),
            'obrazek' => preg_match('#^(https://[^\s"\'()<>\\\\]{1,500}|/?([A-Za-z0-9_.-]+/){0,3}media/[A-Za-z0-9/_.-]{1,300})$#D', $value) ? $value : null,
            default => preg_match(self::FREE_VALUE_PATTERN, $value) ? $value : null,
        };
    }

    /**
     * A CSS declaration as style properties (converting <style> from HTML to class states – breakpoints and hover). Tokens are returned
     * as keys ("var(--ka-mezera-l)" → "l"), the padding/margin shorthands are expanded. What has no counterpart in the style returns null.
     *
     * @return array<string, string>|null style key => value
     */
    public static function fromCss(string $property, string $value): ?array
    {
        $property = strtolower(trim($property));
        $value = trim((string) preg_replace('/\s*!important$/i', '', trim($value)));
        // common notations the builder knows under a logical name: margin-top → margin-block-start, flex-start → start
        $property = ['margin-top' => 'margin-block-start', 'margin-bottom' => 'margin-block-end', 'margin-left' => 'margin-inline-start', 'margin-right' => 'margin-inline-end',
            'left' => 'inset-inline-start', 'right' => 'inset-inline-end'][$property] ?? $property;
        // the background shorthand with only a color (background: #EFECE5) is the background color
        if ($property === 'background' && preg_match('/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([^()]*\)|var\(--ka-barva-[a-z0-9-]+\)|[a-z]+)$/iD', $value)) {
            $property = 'background-color';
        }
        if (in_array($property, ['align-items', 'align-self', 'justify-content'], true)) {
            $value = ['flex-start' => 'start', 'flex-end' => 'end'][$value] ?? $value;
        }
        if ($property === 'text-align') {
            $value = ['left' => 'start', 'right' => 'end'][$value] ?? $value;
        }
        // 3.58 (C2): a token only where the whole value (or a whole whitespace-separated part of a shorthand, outside any parentheses)
        // is that var – inside calc(), min(), max() or clamp() the var stays as it is, spaces or not ("calc(100% - var(--ka-mezera-l) - 2rem)",
        // never the bare and broken "calc(100% - l - 2rem)")
        $token = static function (string $h): string {
            $one = static fn (string $part): string => preg_match('/^var\(--ka-(mezera|krok|zaobleni|stin|barva)-([a-z0-9-]{1,20})\)$/D', $part, $m) ? match ($m[1]) {
                'mezera' => isset(DesignSystem::SPACES[$m[2]]) ? $m[2] : $part,
                'krok' => in_array($m[2], DesignSystem::STEPS, true) ? $m[2] : $part,
                'zaobleni' => isset(DesignSystem::RADII[$m[2]]) ? (string) $m[2] : $part,
                'stin' => isset(DesignSystem::SHADOWS[$m[2]]) ? $m[2] : $part,
                default => isset(DesignSystem::COLOR_TOKENS[$m[2]]) ? $m[2] : $part,
            } : $part;
            // split at whitespace on paren depth 0 only, keeping the separators as they are
            $out = '';
            $part = '';
            $depth = 0;
            foreach (str_split($h) as $ch) {
                $depth += $ch === '(' ? 1 : ($ch === ')' ? -1 : 0);
                if ($depth === 0 && ctype_space($ch)) {
                    $out .= $one($part) . $ch;
                    $part = '';
                    continue;
                }
                $part .= $ch;
            }

            return $out . $one($part);
        };
        $pairs = static function (string $h): ?array {
            $parts = preg_split('/\s+/', trim($h)) ?: [];

            return match (count($parts)) {
                1 => [$parts[0], $parts[0]],
                2 => [$parts[0], $parts[1]],
                3 => $parts[0] === $parts[2] ? [$parts[0], $parts[1]] : null,
                4 => $parts[0] === $parts[2] && $parts[1] === $parts[3] ? [$parts[0], $parts[1]] : null,
                default => null,
            };
        };
        if (in_array($property, ['padding', 'margin'], true)) {
            $args = $pairs($token($value));
            if ($args === null) {
                return null;
            }
            $keys = $property === 'padding' ? ['odsazeni_y', 'odsazeni_x'] : null;
            if ($keys === null) {
                $result = [];
                foreach (['okraj_nahore' => $args[0], 'okraj_dole' => $args[0], 'okraj_vlevo' => $args[1], 'okraj_vpravo' => $args[1]] as $k => $h) {
                    if ($h === 'auto' && str_starts_with($k, 'okraj_v')) {
                        $result['na_stred'] = 'auto';
                        continue;
                    }
                    if (self::value($k, $h) === null) {
                        return null;
                    }
                    $result[$k] = $h;
                }

                return $result;
            }

            return self::value($keys[0], $args[0]) !== null && self::value($keys[1], $args[1]) !== null ? [$keys[0] => $args[0], $keys[1] => $args[1]] : null;
        }
        $value = $token($value);
        if ($property === 'transform') {
            // shift and enlargement (hover effect) have their own properties translate and scale in the style
            $value = match (true) {
                (bool) preg_match('/^translateY\(([^()]+)\)$/', $value, $m) => '0 ' . trim($m[1]),
                (bool) preg_match('/^translate\(([^(),]+),\s*([^(),]+)\)$/', $value, $m) => trim($m[1]) . ' ' . trim($m[2]),
                (bool) preg_match('/^scale\(([\d.]+)\)$/', $value, $m) => $m[1],
                default => '',
            };
            $property = str_contains($value, ' ') ? 'translate' : 'scale';
        }
        if ($property === 'grid-template-columns') {
            if (preg_match('/^repeat\(\s*([1-9]|1[0-2])\s*,\s*(minmax\(0,\s*1fr\)|1fr)\s*\)$/', $value, $m)) {
                $value = $m[1];
            } elseif (preg_match('/^repeat\(\s*auto-(fit|fill)\s*,\s*minmax\(\s*(?:min\(100%,\s*)?(\d{1,3}(?:\.\d{1,2})?(?:rem|px|ch))\)?\s*,\s*1fr\s*\)\s*\)$/', $value, $m)) {
                $value = 'auto:' . $m[2];
            } elseif (preg_match('/^1fr$/', $value)) {
                $value = '1';
            }
        }
        if (in_array($value, ['vzor', 'ohnisko'], true)) {
            return null; // 3.58: the builder's own words for a pattern and the focal point are no CSS – never taken from a stylesheet
        }
        foreach (self::PROPERTIES as $key => [$css]) {
            if ($css === $property && self::value($key, $value) !== null) {
                return [$key => $value];
            }
        }

        return null;
    }

    /**
     * 4.1.4: the image of a "background-image: url(…)" declaration in a class's base rule, as a value of the style property
     * obrazek_pozadi – only a file of the site's own media, never an outside address (custom CSS still takes no url()).
     */
    public static function ownBackgroundImage(string $declaration): ?string
    {
        if (preg_match('/^\s*background-image\s*:\s*url\(\s*(["\']?)([^"\'()\s]+)\1\s*\)\s*(?:!\s*important\s*)?$/iD', $declaration, $m) !== 1
            || preg_match('#^/?media/#', $m[2]) !== 1 || str_contains($m[2], '..')) {
            return null;
        }

        return self::value('obrazek_pozadi', $m[2]);
    }

    /**
     * 4.1.4: a class's own CSS written before its background image, so that it stays under the image: the style properties come first
     * in the rule and a later "background: …" would take the image away. A plain colour is only the colour; null = a shorthand with
     * more in it, which cannot stand beside the image.
     */
    public static function underBackgroundImage(string $css): ?string
    {
        $kept = [];
        foreach (preg_split('/(?<=;) /', $css, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $declaration) {
            if (preg_match('/^background-image:/i', $declaration) === 1) {
                continue; // replaced by the image
            }
            if (preg_match('/^background:\s*(.+?);$/iD', $declaration, $m) === 1) {
                if (!isset((self::fromCss('background', $m[1]) ?? [])['pozadi'])) {
                    return null;
                }
                $declaration = 'background-color: ' . $m[1] . ';';
            }
            $kept[] = $declaration;
        }

        return implode(' ', $kept);
    }

    /**
     * 4.1.4: the style properties that keep a background image from CSS as CSS draws it. The builder's default is "fill the area",
     * a stylesheet without background-size means the original size, repeated; without background-position it starts in the top left
     * corner (an image that covers the area keeps the builder's default, the focal point or the centre).
     *
     * @return array<string, string>
     */
    public static function cssBackgroundLayout(string $css): array
    {
        $says = fn (string $property): bool => preg_match('/(^|; )' . $property . ':/i', $css) === 1;

        $covers = preg_match('/.*(?:^|; )background-size:\s*([^;]+)/is', $css, $m) === 1 && strtolower(trim($m[1])) === 'cover'; // the last one wins

        return ($says('background-size') ? [] : ['velikost_pozadi' => 'vzor']) + ($covers || $says('background-position(-[xy])?') ? [] : ['poloha_pozadi' => 'top left']);
    }

    /**
     * 4.1.4: a new base rule without an image over a class that has one (save_classes). The class's own CSS is replaced as a whole, the
     * image is a style property and stays – so the background-* declarations that lay it out stay with it unless the rule sets them
     * (a logo must not become a tile). A rule with its own background replaces the image, as the cascade would.
     *
     * @param array<string, mixed> $style the stored style
     * @return array{0: array<string, mixed>, 1: string, 2: bool} the style, the new own CSS, whether the image stays
     */
    public static function baseRuleOverImage(array $style, string $css, string $previousCss): array
    {
        if (!isset($style['zaklad']['obrazek_pozadi'])) {
            return [$style, $css, false];
        }
        if (preg_match('/(^|; )background(-image)?:/i', $css) === 1) {
            $style['zaklad'] = array_diff_key($style['zaklad'], ['obrazek_pozadi' => true, 'velikost_pozadi' => true, 'poloha_pozadi' => true]);

            return [array_filter($style, fn (mixed $state): bool => $state !== []), $css, false];
        }
        // before the new ones, so that the rule wins also where a shorthand meets a longhand (background-position and -x)
        $layout = array_filter(preg_split('/(?<=;) /', $previousCss, -1, PREG_SPLIT_NO_EMPTY) ?: [], fn (string $d): bool =>
            preg_match('/^(background-(?:repeat|size|position|attachment|origin|clip)(?:-[xy])?):/i', $d, $m) === 1 && preg_match('/(^|; )' . $m[1] . ':/i', $css) !== 1);

        return [$style, trim(implode(' ', $layout) . ' ' . $css), true];
    }

    /** Color: a design system token, or a safely written custom color. */
    public static function color(string $value): ?string
    {
        if (isset(DesignSystem::COLOR_TOKENS[$value])) {
            return 'var(--ka-barva-' . $value . ')';
        }

        return preg_match(self::COLOR_PATTERN, $value) ? $value : null;
    }

    /**
     * Custom shadow from the shadow editor: up to three layers "[inset] x y [blur] [spread] color" (the color also as a token, e.g. "0 8px 24px primarni").
     */
    private static function shadow(string $value): ?string
    {
        $layers = preg_split('/,(?![^(]*\))/', $value) ?: [];
        if (count($layers) > 3) {
            return null;
        }
        $css = [];
        foreach ($layers as $layer) {
            if (!preg_match('/^\s*(inset\s+)?((?:-?\d{1,3}(?:\.\d{1,2})?(?:px|rem|em)?\s+){2,4})(\S.*?)\s*$/i', $layer, $m) || ($color = self::color($m[3])) === null) {
                return null;
            }
            $css[] = $m[1] . trim($m[2]) . ' ' . $color;
        }

        return $css === [] ? null : implode(', ', $css);
    }

    /** Custom border: "2px dashed primarni" – width, line style and color (token or custom). */
    private static function border(string $value): ?string
    {
        if (!preg_match('/^(\d{1,2}(?:\.\d)?px)\s+(solid|dashed|dotted|double)\s+(\S+)$/', $value, $m) || ($color = self::color($m[3])) === null) {
            return null;
        }

        return $m[1] . ' ' . $m[2] . ' ' . $color;
    }

    /** Grid areas: rows separated by "/", area names in a row (a dot = an empty cell); all rows of the same length. */
    private static function areas(string $value): ?string
    {
        $rows = array_map(fn (string $r): array => preg_split('/\s+/', trim($r)) ?: [], explode('/', $value));
        if (count($rows) > 8 || count(array_unique(array_map('count', $rows))) !== 1 || count($rows[0]) > 12) {
            return null;
        }
        foreach ($rows as $row) {
            foreach ($row as $name) {
                if (!preg_match('/^([a-z][a-z0-9-]{0,20}|\.)$/D', $name)) {
                    return null;
                }
            }
        }

        return implode(' ', array_map(fn (array $r): string => '"' . implode(' ', $r) . '"', $rows));
    }

    /** Grid columns: "3" = three equal ones, "auto:16rem" = as many as fit at min. 16rem, "2fr 1fr" = a custom ratio. */
    private static function columns(string $value): ?string
    {
        if (preg_match('/^([1-9]|1[0-2])$/', $value)) {
            return 'repeat(' . $value . ', minmax(0, 1fr))';
        }
        if (preg_match('/^auto:(\d{1,3}(\.\d{1,2})?)(rem|px|ch)$/', $value, $m)) {
            return 'repeat(auto-fit, minmax(min(100%, ' . $m[1] . $m[3] . '), 1fr))';
        }

        return preg_match('/^((\d{1,2}(\.\d)?fr|auto|\d{1,4}(px|rem))\s?){1,6}$/', $value) ? trim($value) : null;
    }

    /**
     * CSS for a selector from the style: base, :hover, then breakpoints (from larger to smaller, so that the smaller wins).
     * The own declarations of a state (STATE_CSS) follow its properties in the same rule, as $customCss does in the base.
     * $phone (4.0.9, element styles only) gives the smaller file of a background image a phone gets instead (phoneImage()).
     *
     * @param array<string, array<string, string>> $style
     * @param (callable(string): ?string)|null $phone
     */
    public static function css(string $selector, array $style, string $customCss = '', string $base = '', ?callable $focal = null, ?callable $phone = null): string
    {
        $css = '';
        // the phone's file as a whole url() now: $base names the base state's declarations further down
        $phoneUrl = ($phoneImage = self::phoneImage($style, $customCss, $phone)) !== null ? self::imageUrl($phoneImage, $base) : null;
        // 3.58 (A2): the base state's background image – a smaller screen that sets only the position "focal point" uses its focal point
        $baseImage = isset($style['zaklad']['obrazek_pozadi']) ? self::value('obrazek_pozadi', (string) $style['zaklad']['obrazek_pozadi']) : null;
        $declarations = function (array $properties, bool $isBase = false) use ($base, $focal, $baseImage): string {
            $rows = [];
            $image = null;
            $size = null;
            $position = null;
            $animations = [];
            if (isset($properties['typ_styl'])) {
                // the typography style first: a size or weight set separately fine-tunes it (the later declaration wins)
                $properties = ['typ_styl' => $properties['typ_styl']] + $properties;
            }
            foreach ($properties as $key => $value) {
                $css = self::value($key, (string) $value);
                if ($css === null) {
                    continue;
                }
                [$property, $type] = self::PROPERTIES[$key];
                if ($key === 'typ_styl') {
                    $rows[] = 'font: var(--ka-typ-' . $css . ')';
                    if ($css === 'nadtitulek') {
                        array_push($rows, 'text-transform: uppercase', 'letter-spacing: 0.08em');
                    }
                    continue;
                }
                if ($key === 'animace' || $key === 'pohyb') {
                    if (isset(self::KEYFRAMES[$css])) {
                        $animations[] = $css; // a reveal and a motion run together: one animation list
                    }
                    continue;
                }
                if ($key === 'najeti') {
                    continue; // added by css() with its own hover rule
                }
                if ($type === 'obrazek') {
                    $image = $css;
                    continue;
                }
                if ($key === 'velikost_pozadi') {
                    $size = $css;
                    continue;
                }
                if ($key === 'poloha_pozadi') {
                    $position = $css;
                    continue;
                }
                if ($key === 'max_sirka' && preg_match('/^([\d.]+(px|rem|em|ch)|var\(--[\w-]+\))$/', $css)) {
                    // never wider than the space (3.9.2): a max width replaces the img { max-width: 100% } of the template, and
                    // an 800px photo with width="2000" then ran off a phone screen
                    $css = 'min(' . $css . ', 100%)';
                }
                $rows[] = $property . ': ' . $css;
                if ($key === 'pozadi' && ($value === 'bila' || $value === 'cerna') && !isset($properties['barva'])) {
                    // white and black do not change in dark mode: the text and derived shades inside adapt to them (otherwise light text on white)
                    $text = $value === 'bila' ? 'var(--ka-barva-text-svetle)' : 'var(--ka-barva-text-tmave)';
                    $surface = $value === 'bila' ? '#ffffff' : '#000000';
                    array_push($rows, '--ka-barva-text: ' . $text, 'color: ' . $text,
                        '--ka-barva-tlumeny: color-mix(in oklch, ' . $text . ' 64%, ' . $surface . ')', '--ka-barva-linka: color-mix(in oklch, ' . $text . ' 14%, ' . $surface . ')',
                        '--ka-barva-pole: color-mix(in oklch, ' . $text . ' ' . DesignSystem::FIELD_BORDER . '%, ' . $surface . ')');
                }
            }
            if ($image !== null) {
                $image = self::imageUrl($image, $base);
                // the background image covers the area unless the state says otherwise; an optional overlay (--ka-prekryv) goes over it for text legibility
                $rows[] = 'background-image: linear-gradient(var(--ka-prekryv, transparent), var(--ka-prekryv, transparent)), url("' . $image . '")';
            }
            $source = $properties['obrazek_pozadi'] ?? null;
            if ($image !== null || $size !== null) {
                array_push($rows, ...self::backgroundSize($size ?? 'cover'));
            }
            if ($image !== null || $position !== null) {
                // unset or "focal point": the focal point of the image (this state's, else the base state's) when Media has one, else the centre
                $resolve = $image !== null ? (string) $source : ($isBase ? null : $baseImage);
                $rows[] = 'background-position: ' . ($position === null || $position === 'ohnisko'
                    ? (($resolve !== null && $focal !== null ? self::focalValue($focal($resolve)) : null) ?? 'center')
                    : $position);
            }

            if ($animations !== []) {
                $rows[] = 'animation: ' . implode(', ', array_map(fn (string $a): string => $a . ' linear both', $animations));
                $rows[] = 'animation-timeline: ' . implode(', ', array_fill(0, count($animations), 'view()'));
                $rows[] = 'animation-range: ' . implode(', ', array_map(fn (string $a): string => self::KEYFRAMES[$a][1], $animations));
            }

            return $rows === [] ? '' : implode('; ', $rows) . ';';
        };
        $base = $declarations($style['zaklad'] ?? [], true) . ($customCss !== '' ? ' ' . $customCss : '');
        if (trim($base) !== '') {
            $css .= $selector . ' { ' . trim($base) . " }\n";
        }
        $effect = self::HOVER_EFFECTS[$style['zaklad']['najeti'] ?? ''] ?? null;
        if ($effect !== null) {
            // the effect first, so that the element's own hover state wins; motion only for those who did not turn it off
            $css .= '@media (prefers-reduced-motion: no-preference) { ' . $selector . ' { transition: translate 0.2s ease, scale 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease; } }' . "\n"
                . $selector . ':is(:hover, :focus-visible) { ' . $effect . " }\n";
        }
        // 4.0.2: cleaned again here, as Build::css() does with the class's base declarations
        $inState = fn (string $state): string => trim($declarations($style[$state] ?? []) . ' '
            . (is_string($style[self::STATE_CSS][$state] ?? null) ? self::stateCss($style[self::STATE_CSS][$state]) : ''));
        if (($hover = $inState('hover')) !== '') {
            $css .= $selector . ':is(:hover, :focus-visible) { ' . $hover . " }\n";
        }
        if (($active = $inState('aktivni')) !== '') {
            $css .= $selector . ':active { ' . $active . " }\n";
        }
        foreach (['tablet', 'mobil'] as $state) {
            $block = '';
            $d = $inState($state);
            if ($state === 'mobil' && $phoneUrl !== null) {
                // 4.0.9: the same picture in its smaller file – the size, position and overlay stay those of the wider screens
                $d = trim($d . ' background-image: linear-gradient(var(--ka-prekryv, transparent), var(--ka-prekryv, transparent)), url("' . $phoneUrl . '");');
            }
            if ($d !== '') {
                $block .= $selector . ' { ' . $d . ' } ';
            }
            if (($d = $inState('hover_' . $state)) !== '') {
                $block .= $selector . ':is(:hover, :focus-visible) { ' . $d . ' } ';
            }
            if (($d = $inState('aktivni_' . $state)) !== '') {
                $block .= $selector . ':active { ' . $d . ' } ';
            }
            if ($block !== '') {
                $css .= self::STATUSES[$state] . ' { ' . trim($block) . " }\n";
            }
        }

        return $css;
    }

    /**
     * 4.0.7: the background image css() of this style shows on each width, as <link rel="preload"> – for the first section of a
     * page, whose image is found only once the stylesheets are in. One link when every width has the same image; a tablet or
     * phone with its own gets links whose media exclude each other, so a browser downloads just the file it shows. Nothing for
     * a width that hides the section or puts a gradient over the image, for a pattern, for an image outside Media, or when
     * the element's own CSS decides about the background or the display.
     *
     * @param array<string, array<string, string>> $style
     */
    public static function backgroundPreload(array $style, string $customCss = '', string $base = '', ?callable $phone = null): string
    {
        if (preg_match('/\b(background|display|visibility|all)\b[a-z-]*\s*:/i', $customCss) === 1 || !empty($style[self::STATE_CSS])) {
            return '';
        }
        $phoneImage = self::phoneImage($style, $customCss, $phone);
        $images = [];
        [$image, $hidden] = ['', false];
        foreach (['zaklad' => '(min-width: 1024px)', 'tablet' => '(min-width: 768px) and (max-width: 1023px)', 'mobil' => '(max-width: 767px)'] as $state => $media) {
            $properties = $style[$state] ?? [];
            if (($properties['velikost_pozadi'] ?? '') === 'vzor') {
                return '';
            }
            $own = isset($properties['obrazek_pozadi']) ? self::value('obrazek_pozadi', (string) $properties['obrazek_pozadi']) : null;
            if ($state === 'mobil' && $phoneImage !== null && $image !== '') {
                $image = self::imageUrl($phoneImage, $base); // 4.0.9: the file css() gives a phone – the very same address
            } elseif ($own !== null) {
                $image = str_starts_with($own, 'https://') ? '' : self::imageUrl($own, $base);
            } elseif (isset($properties['prechod'])) {
                $image = '';
            }
            $hidden = isset($properties['zobrazeni']) ? $properties['zobrazeni'] === 'none' : $hidden;
            $images[$media] = $hidden ? '' : $image;
        }
        $link = fn (string $image, string $media): string => $image === '' ? ''
            : '<link rel="preload" as="image" href="' . e($image) . '"' . ($media !== '' ? ' media="' . $media . '"' : '') . ' fetchpriority="high">';

        return count(array_unique($images)) === 1 ? $link(end($images), '')
            : implode("\n", array_filter(array_map($link, $images, array_keys($images))));
    }

    /**
     * 4.0.9: the smaller file of the base state's background image that a phone (STATUSES['mobil']) gets instead of the
     * original of up to 2000 px – what $phone says for the stored address (Context::phoneImage: the 1200 px variant of a Media
     * image, when its file exists). Only when the tablet and the phone show the base image unchanged: no image or gradient of
     * their own, no pattern or original size, and no own CSS that decides about the background. css() and backgroundPreload() both ask here,
     * so a preloaded phone file is the file the phone's CSS shows.
     *
     * @param array<string, mixed> $style
     * @param (callable(string): ?string)|null $phone
     */
    public static function phoneImage(array $style, string $customCss, ?callable $phone): ?string
    {
        if ($phone === null || !empty($style[self::STATE_CSS]) || preg_match('/\b(background|all)\b[a-z-]*\s*:/i', $customCss) === 1) {
            return null;
        }
        $image = isset($style['zaklad']['obrazek_pozadi']) ? self::value('obrazek_pozadi', (string) $style['zaklad']['obrazek_pozadi']) : null;
        if ($image === null || str_starts_with($image, 'https://')) {
            return null;
        }
        foreach (['zaklad', 'tablet', 'mobil'] as $state) {
            // a pattern or the original size draws the file at its own pixels: the smaller file would be a smaller picture
            if (in_array($style[$state]['velikost_pozadi'] ?? '', ['vzor', 'auto'], true) || ($state !== 'zaklad' && (isset($style[$state]['obrazek_pozadi']) || isset($style[$state]['prechod'])))) {
                return null;
            }
        }
        $variant = $phone($image);

        return is_string($variant) && $variant !== '' && $variant !== $image && self::value('obrazek_pozadi', $variant) === $variant ? $variant : null;
    }

    /**
     * 4.0.9: the name of the 1200 px variant Images::save() makes of a Media image (media/2026/12/hero.jpg → media/2026/12/hero-1200.jpg),
     * with the stored address's own prefix; null for anything else, a variant itself and an address with ./ or ../ included
     * (4.1.4: nothing above the site is looked up; the stored address itself stays as it is). Pure: whether the file exists is the caller's.
     */
    public static function mediumVariant(string $image): ?string
    {
        if (preg_match('#^(/?(?:(?!\.{1,2}/)[A-Za-z0-9_.-]+/){0,3}?media/\d{4}/\d{2}/[a-z0-9-]+)\.(jpg|png|webp)$#D', $image, $m) !== 1 || preg_match('/-(1200|nahled)$/D', $m[1]) === 1) {
            return null;
        }

        return $m[1] . '-' . \Kaleta\Core\Images::MEDIUM_SIDE . '.' . $m[2];
    }

    /** The site's media always from the installation root – a relative url() would be looked up elsewhere on /en/… or /kolekce/polozka. */
    private static function imageUrl(string $image, string $base): string
    {
        return str_starts_with($image, 'https://') || str_starts_with($image, '/') ? $image : $base . '/' . $image;
    }

    /** 3.58 (A2): the declarations of a background size choice. @return list<string> */
    private static function backgroundSize(string $size): array
    {
        return match ($size) {
            'contain', 'auto' => ['background-size: ' . $size, 'background-repeat: no-repeat'],
            'vzor' => ['background-size: auto', 'background-repeat: repeat'],
            default => ['background-size: cover'],
        };
    }

    /** 3.58 (A2): a focal point as Media stores it ("30% 40%"), re-checked before it reaches CSS; anything else is null. */
    public static function focalValue(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{1,3})% (\d{1,3})%$/D', $value, $m) && (int) $m[1] <= 100 && (int) $m[2] <= 100 ? $value : null;
    }

    /**
     * Custom CSS of a class (entered by the administrator, or created by converting HTML from AI): only "property: value;" declarations
     * without blocks, url(), imports and script constructs. Disallowed lines are discarded.
     *
     * @param list<string> $discarded
     */
    public static function customCss(string $css, array &$discarded = []): string
    {
        return implode(' ', self::safeDeclarations($css, $discarded));
    }

    /**
     * 4.0.2: the own declarations of one state (hover, tablet…) of a shared class – what customCss() allows, without !important
     * (fromCss() leaves it out of the states too; it would turn the order of the layers around and beat the elements' own style)
     * and at most STATE_CSS_LENGTH bytes, cut between declarations.
     *
     * @param list<string> $discarded
     * @param list<string> $unforced the kept declarations that lost their !important
     */
    public static function stateCss(string $css, array &$discarded = [], array &$unforced = []): string
    {
        $kept = '';
        foreach (self::safeDeclarations($css, $discarded) as $declaration) {
            $plain = (string) preg_replace('/(\s*!\s*important)+\s*;$/iD', ';', $declaration);
            if (str_ends_with($plain, ':;') || strlen($kept) + strlen($plain) >= self::STATE_CSS_LENGTH) {
                $discarded[] = rtrim($declaration, ';');
                continue;
            }
            if ($plain !== $declaration) {
                $unforced[] = rtrim($plain, ';');
            }
            $kept .= ($kept === '' ? '' : ' ') . $plain;
        }

        return $kept;
    }

    /**
     * 4.0.2: whether the declarations already set something $property sets too (background and background-color, inset and left):
     * then the later one has to follow them, or the shorthand written after the state's properties would win.
     */
    public static function overlaps(string $property, string $declarations): bool
    {
        $family = static function (string $p): string {
            $p = strtolower(trim($p));
            if (str_starts_with($p, '--')) {
                return $p; // a token overlaps only with itself
            }
            $first = explode('-', (string) preg_replace('/^-(webkit|moz|ms|o)-/', '', $p))[0];

            return ['top' => 'inset', 'right' => 'inset', 'bottom' => 'inset', 'left' => 'inset', 'line' => 'font', 'place' => 'align', 'justify' => 'align',
                'row' => 'grid', 'column' => 'grid', 'gap' => 'grid'][$first] ?? $first;
        };
        foreach (explode('; ', $declarations) as $declaration) {
            $set = strstr($declaration, ':', true);
            if ($set !== false && in_array($family($set), [$family($property), 'all'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $discarded
     * @return list<string> the safe declarations, each as "property: value;"
     */
    private static function safeDeclarations(string $css, array &$discarded): array
    {
        $output = [];
        foreach (preg_split('/;(?![^(]*\))/', str_replace(["\r", "\n"], ' ', $css)) ?: [] as $declarations) {
            $declarations = trim($declarations);
            if ($declarations === '') {
                continue;
            }
            // forbidden: loading external resources (url, image-set, image, src), comments and unclosed quotes or brackets – they would break the CSS of the rest of the page
            if (preg_match('/^(--ka-[a-z0-9-]{1,40}|-?[a-z][a-z-]{1,40})\s*:\s*([^;{}<>\\\\@]{1,200})$/iD', $declarations, $m)
                && !preg_match('/url\s*\(|image-set|image\s*\(|src\s*\(|cross-fade|element\s*\(|expression|javascript|behavior|-moz-binding|\/\*|\*\//i', $m[2])
                && self::isClosed($m[2])) {
                $output[] = strtolower($m[1]) . ': ' . trim($m[2]) . ';';
            } else {
                $discarded[] = $declarations;
            }
        }

        return $output;
    }

    /**
     * 4.0.2: every quote and bracket of the value is closed in it, in order. An open "calc(" or a quote hidden in the other kind
     * of quotes ("a'" 'b) takes in the end of the rule and the rules after it; a form feed ends a string like a line break does.
     */
    private static function isClosed(string $value): bool
    {
        if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value)) {
            return false;
        }
        $quote = '';
        $open = [];
        foreach (str_split($value) as $ch) {
            if ($quote !== '') {
                $quote = $ch === $quote ? '' : $quote;
            } elseif ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(' || $ch === '[') {
                $open[] = $ch === '(' ? ')' : ']';
            } elseif (($ch === ')' || $ch === ']') && array_pop($open) !== $ch) {
                return false;
            }
        }

        return $quote === '' && $open === [];
    }
}
