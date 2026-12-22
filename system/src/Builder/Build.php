<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\App;
use Kaleta\Core\Db;
use Kaleta\Core\WpContent;

/**
 * Page build: a tree of elements {"v": 1, "deti": [{"id", "typ", "znacka", "obsah", "styl", "tridy", "kotva", "deti"}]}.
 *
 * The single validator for the editor, MCP and API (sanitize) and the single renderer in PHP (render) – what the editor shows is exactly the site.
 * An invalid part of the tree is fixed or discarded and reported during sanitizing; the public site never throws an exception.
 */
final class Build
{
    /** 3.54 review: consent wordings an item template or a component never fills ({{…}} is left out instead, Build::render). */
    private const array CONSENT_TEXTS = ['formular' => ['souhlas_novinky'], 'newsletter' => ['souhlas']];

    public const int VERSION = 1;
    public const int MAX_ELEMENTS = 800;
    public const int MAX_DEPTH = 12;

    /**
     * A class name an element or a shared class may take. Names starting with "ka-" are Kaleta's own (3.31.2, N99): the
     * site's scripts and styles hang on them (image/web.js follows the links inside .ka-kolekce-strany, the store locator
     * reads .ka-pobocky-seznam…), so a class from the editor, MCP or an import never starts with it – the same rule as
     * data-ka-… attributes and ka-… anchors. The renderer checks a stored build again (userClasses).
     */
    public const string CLASS_PATTERN = '/^(?!ka-)[a-z][a-z0-9-]{0,40}(__[a-z0-9-]{1,30})?(--[a-z0-9-]{1,30})?$/D';

    /**
     * Custom attributes of an element: only harmless ones – no on…, style, href or src, and none of the hooks the site's scripts read
     * (image/web.js, image/vitals.js, the cookie bar and accessibility toolbar scripts, image/editor.js on the page): a hook such as
     * data-leaflet, data-atribuce or data-kosik makes a script load a file or build a link from the value (3.3.2, N25). The list is
     * checked by tools/unit-tests.php against every data-* attribute those scripts mention; the renderer checks a stored build again.
     */
    public const string ATTRIBUTE_PATTERN = '/^(data-(?!ka-|(?:admin-url|adresa|atribuce|bez-skriptu|cast|casy|cekat|cena|cena-za|cetnost|cookies|den|dni|dny|editor|file-too-large|files-too-large|formular|gtm|hledat|hit|hit-key|hit-news|hit-page|hodnota|hotovo|kalendar|karusel|kategorie|kdyz|kdyz-hodnota|kolekce|koncept|koncept-url|konec|konverze|kopirovat|kosik|kosik-odeslan|kosik-pole|kosik-seznam|krok|kroky|lat|leaflet|lng|mapa|mapa-hned|max-bytes|max-post|mena|nahravani|nejblizsi|obnovit|obrazek|odeslano|odhad|odkud|odpocet|otevrit|pobocky|pocitadlo|popup|porovnani|porovnat|potvrzeni|predobjednavka|predobjednavka-souhrn|prazdne|pred-po|pristupnost|pristupnost-volba|produkt|recaptcha|rezervace|rezervovat|samo|sdilet|sloty|sluzby|soubor|souhlas|spoustec|tema|tema-barvy|tema-volba|tema-vychozi|text|text-chyba|text-na-mape|text-odmitnuto|text-serazeno|texty|titulek|utm|vitals|vlozit|volba|vybrano|vzdalenost|zadost|zaklad|zalozky|zapnuto|zarizeni|zavrit|znovu|zprava)$)[a-z0-9-]{1,30}|aria-[a-z]{2,20}|title|lang|role|rel)$/iD';

    /** Stands for the page content in a site-part wrapper until the build's own tokens are filled (html()). */
    private const string CONTENT_MARK = "\u{E000}ka-page-content\u{E000}";

    /** Ids used by the site layout (skip to content, navigation, cookie bar) – an element's anchor must not repeat them. */
    public const array RESERVED_ANCHORS = ['obsah', 'navigace', 'cookies-lista', 'cookies-nadpis', 'cookies-znovu'];

    /**
     * May an element take this anchor (id)? Not one of the layout's ids, not the style ids (s-…) or Kaleta's own namespace
     * (ka-…), and – 3.19.1 (N78) – none of the ids the site's scripts look up (Core\Html::isSafeId, the list texts have had
     * since 3.15, N21: gtag, grecaptcha, poptavka, l, datalayer…): an element with such an id would take over the hook.
     */
    public static function isFreeAnchor(string $anchor): bool
    {
        return !in_array($anchor, self::RESERVED_ANCHORS, true) && preg_match('/^(s|ka)-/', $anchor) !== 1 && \Kaleta\Core\Html::isSafeId($anchor);
    }

    /** Registry of element types (order = the order in the Add panel). @var list<class-string<Element>> */
    public const array ELEMENTS = [
        Elements\Section::class, Elements\Container::class, Elements\Grid::class,
        Elements\Heading::class, Elements\Text::class, Elements\Image::class, Elements\Button::class, Elements\BulletList::class,
        Elements\Quote::class, Elements\Faq::class, Elements\Video::class, Elements\Divider::class,
        Elements\Icon::class, Elements\Gallery::class, Elements\Tabs::class, Elements\Carousel::class, Elements\PricingTable::class, Elements\BeforeAfter::class, Elements\Hotspots::class, Elements\Timeline::class,
        Elements\Map::class, Elements\Embed::class, Elements\Breadcrumbs::class,
        Elements\Counter::class, Elements\Progress::class, Elements\Rating::class, Elements\Countdown::class, Elements\SocialLinks::class, Elements\Search::class,
        Elements\News::class, Elements\GoogleReviews::class, Elements\CollectionList::class, Elements\ItemNavigation::class, Elements\EnquiryButton::class, Elements\StoreLocator::class, Elements\Form::class, Elements\Booking::class, Elements\Preorder::class, Elements\Newsletter::class, Elements\Component::class, Elements\Html::class, Elements\BackToTop::class,
        Elements\Logo::class, Elements\Navigation::class, Elements\LanguageSwitcher::class, Elements\CompanyDetails::class, Elements\PageContent::class,
    ];

    /** @return class-string<Element>|null */
    public static function className(string $type): ?string
    {
        foreach (self::ELEMENTS as $className) {
            if ($className::TYPE === $type) {
                return $className;
            }
        }

        return null;
    }

    public static function newId(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 7);
    }

    /** A new element of the given type with the default content and style (for the editor, the library and the HTML conversion). */
    public static function fresh(string $type, array $content = [], array $children = []): array
    {
        $className = self::className($type) ?? throw new \InvalidArgumentException('Neznámý typ prvku ' . $type);
        $defaults = array_map(fn (array $field): mixed => $field['vychozi'] ?? '', $className::properties());

        return ['id' => self::newId(), 'typ' => $type, 'znacka' => $className::HTML_TAGS[0], 'obsah' => $content + $defaults, 'styl' => $className::defaultStyle(), 'tridy' => [], 'deti' => $children];
    }

    /**
     * Sanitizes a tree from anyone (editor, AI, import). Unknown types, properties and values are discarded, missing ones filled
     * with defaults, duplicate or missing ids created anew.
     *
     * @param bool $admin can change ADMIN_ONLY elements (custom HTML); for others their content is taken over from $previous
     * @param array<string, mixed>|null $previous the existing build (because of ADMIN_ONLY elements)
     * @param bool $everyForm 4.1.2 (N172): every Form of the build takes job applications (Publisher::everyFormIsApplication) –
     *   their recipients are locked whatever the Purpose, and a new Form gets none
     * @return array{0: array<string, mixed>, 1: array<string, string>} [build, errors path => text]
     */
    /**
     * 3.34 review low (f): may the person who saves change a Form's Purpose (job application or enquiry)? Only someone who
     * may open Applications – set per request by Admin\Kernel and Mcp\Server; null = no person (imports, the CLI). When
     * false, sanitize() keeps the Purpose a form had in $previous (a new form gets none) and the schema shows it read-only.
     */
    public static ?bool $purposeAllowed = null;

    /** @var array<string, string> the Purpose of each form of the previous build while sanitize() runs (purposeAllowed false) */
    private static array $previousPurposes = [];

    /** 3.50 N132: why a publish is refused (Builder\Publisher::guard) – Czech like the other builder notes, English in Mcp\Translator::MESSAGES. */
    public const string APPLICATION_FORM_REFUSED = 'Formulář žádostí o místo smí odebrat nebo nahradit jen uživatel se sekcí Žádosti o místo – nepublikováno, koncept zůstává uložený.';

    /** 3.50 review: a publish that would change the recipients of a published application form (e.g. a restored older version) – English in Mcp\Translator::MESSAGES. */
    public const string APPLICATION_RECIPIENTS_REFUSED = 'Příjemce formuláře žádostí o místo smí změnit jen uživatel se sekcí Žádosti o místo – nepublikováno, koncept zůstává uložený.';

    /**
     * 3.50.1 (SEC-l1): a publish that would hide a published application form (its style or an ancestor's, in any state) or
     * put another form with a file field beside it – English in Mcp\Translator::MESSAGES.
     */
    public const string APPLICATION_FORM_SHADOWED = 'Formulář žádostí o místo smí skrýt nebo k němu přidat jiný formulář se souborem jen uživatel se sekcí Žádosti o místo – nepublikováno, koncept zůstává uložený.';

    /** 3.50.1: the refusal of deleting a pop-up or component that holds an application form – English in Mcp\Translator::MESSAGES. */
    public const string APPLICATION_FORM_REMOVAL_REFUSED = 'Formulář žádostí o místo smí odebrat jen uživatel se sekcí Žádosti o místo – nic se nesmazalo.';

    /** 3.50.1 review: the refusal of switching off a pop-up, changing its rules or hiding a page that holds an application form – English in Mcp\Translator::MESSAGES. */
    public const string APPLICATION_FORM_OFF_SITE_REFUSED = 'Formulář žádostí o místo smí stáhnout z webu jen uživatel se sekcí Žádosti o místo – nic se nezměnilo.';


    /** @var array<string, array<string, string>> the recipients (LOCKED_RECIPIENTS) of each application form of the previous build while sanitize() runs (purposeAllowed false, 3.50 N132) */
    private static array $previousRecipients = [];

    /** @var array<string, string> the recipients a Form without previous ones gets while sanitize() runs with $everyForm (4.1.2) */
    private static array $newRecipients = [];

    public static function sanitize(mixed $input, bool $admin = true, ?array $previous = null, bool $everyForm = false): array
    {
        $previousForms = self::$purposeAllowed === false && $previous !== null ? ApplicationForms::elementsOfType($previous, fn (string $className): bool => $className::TYPE === 'formular') : [];
        self::$previousPurposes = array_map(fn (array $p): string => (string) ($p['obsah']['ucel'] ?? ''), $previousForms);
        self::$previousRecipients = array_map(fn (array $p): array => array_map(fn (string $field): string => (string) ($p['obsah'][$field] ?? ''), array_combine(ApplicationForms::LOCKED_RECIPIENTS, ApplicationForms::LOCKED_RECIPIENTS)),
            array_filter($previousForms, fn (array $p): bool => $everyForm || ($p['obsah']['ucel'] ?? '') === \Kaleta\Core\Applications::PURPOSE));
        self::$newRecipients = $everyForm ? array_fill_keys(ApplicationForms::LOCKED_RECIPIENTS, '') : [];
        $errors = [];
        $used = [];
        $count = 0;
        $protected = $admin || $previous === null ? [] : ApplicationForms::elementsOfType($previous, fn (string $className): bool => $className::ADMIN_ONLY);
        $children = is_array($input) && is_array($input['deti'] ?? null) ? $input['deti'] : (is_array($input) && array_is_list($input) ? $input : []);
        if (!is_array($input)) {
            $errors['stavba'] = 'Stavba musí být objekt {"v": 1, "deti": [...]}.';
        }
        $dropped = []; // 3.56 (C1): what was removed without an error – Builder\Dropped
        $build = ['v' => self::VERSION, 'deti' => self::sanitizeChildren($children, 'deti', 1, $errors, $used, $count, $admin, $protected, $dropped)];

        return [$build, $errors, $dropped];
    }

    /** @param array<string, array<string, mixed>> $protected */
    private static function sanitizeChildren(array $children, string $path, int $depth, array &$errors, array &$used, int &$count, bool $admin, array $protected, array &$dropped): array
    {
        $output = [];
        foreach (array_values($children) as $i => $p) {
            $place = $path . '[' . $i . ']';
            if (!is_array($p) || ($className = self::className((string) ($p['typ'] ?? ''))) === null) {
                $errors[$place] = 'Neznámý typ prvku „' . mb_substr((string) (is_array($p) ? ($p['typ'] ?? '') : ''), 0, 30) . '“ – vynechán. Typy: ' . implode(', ', array_map(fn (string $t): string => $t::TYPE, self::ELEMENTS)) . '.';
                continue;
            }
            if (++$count > self::MAX_ELEMENTS) {
                $errors[$place] = 'Stavba má víc než ' . self::MAX_ELEMENTS . ' prvků – zbytek vynechán.';
                break;
            }
            $id = is_string($p['id'] ?? null) && preg_match('/^[a-z0-9]{3,16}$/D', $p['id']) && !isset($used[$p['id']]) ? $p['id'] : self::newId();
            $used[$id] = true;
            if ($className::ADMIN_ONLY && !$admin) {
                if (!isset($protected[$id])) {
                    $errors[$place] = 'Prvek „' . $className::NAME . '“ smí vložit jen správce webu – vynechán.';
                    continue;
                }
                $output[] = $protected[$id]; // the custom HTML content does not change, it can only stay in place
                continue;
            }
            $htmlTag = in_array($p['znacka'] ?? null, $className::HTML_TAGS, true) ? $p['znacka'] : $className::HTML_TAGS[0];
            $clean = ['id' => $id, 'typ' => $className::TYPE, 'znacka' => $htmlTag, 'obsah' => self::sanitizeContent($className::properties(), is_array($p['obsah'] ?? null) ? $p['obsah'] : [], $place . '.obsah', $errors)];
            if ($className::TYPE === 'formular' && self::$purposeAllowed === false && ($clean['obsah']['ucel'] ?? '') !== (self::$previousPurposes[$id] ?? '')) {
                $clean['obsah']['ucel'] = self::$previousPurposes[$id] ?? ''; // review low (f): the Purpose needs the section Applications
                if ($clean['obsah']['ucel'] === '') {
                    unset($clean['obsah']['ucel']);
                }
                $errors[$place . '.obsah.ucel'] = 'Účel formuláře (žádost o místo) smí měnit jen uživatel se sekcí Žádosti o místo – ponechán.';
            }
            // 3.50 N132: the recipients of an application form are locked the same way – they receive the applicants' CVs; the
            // hidden copy (Bcc) gets the same notification, so it is locked too (3.50 review)
            foreach ($className::TYPE === 'formular' && self::$purposeAllowed === false ? self::$previousRecipients[$id] ?? self::$newRecipients : [] as $field => $kept) {
                if ((string) ($clean['obsah'][$field] ?? '') === $kept) {
                    continue;
                }
                $clean['obsah'][$field] = $kept;
                if ($kept === '') {
                    unset($clean['obsah'][$field]);
                }
                $errors[$place . '.obsah.' . $field] = 'Příjemce formuláře žádostí o místo smí měnit jen uživatel se sekcí Žádosti o místo – ponecháni.';
            }
            if ($className === Elements\CollectionList::class) {
                $clean['obsah'] = Elements\CollectionList::cleanClassLines($clean['obsah'], $place . '.obsah', $errors); // 3.58 (C1)
                [$clean['obsah'], $refused] = Elements\CollectionList::cleanGroupClasses($clean['obsah']); // 4.0.13
                foreach ($refused as $field => $names) {
                    $errors[$place . '.obsah.' . $field] = 'Třída skupiny: malá písmena, číslice a pomlčky, nikdy „ka-“, nejvýš tři – vynecháno: ' . $names;
                }
            }
            $style = Style::sanitize($p['styl'] ?? [], $place . '.styl', $errors);
            if ($style !== []) {
                $clean['styl'] = $style;
            }
            $classes = self::userClasses($p['tridy'] ?? null);
            if (is_array($p['tridy'] ?? null) && array_filter($p['tridy'], fn (mixed $t): bool => is_string($t) && str_starts_with($t, 'ka-')) !== []) {
                $errors[$place . '.tridy'] = 'Třídy začínající „ka-“ jsou vyhrazené pro Kaletu – vynechány.';
            }
            if ($classes !== []) {
                $clean['tridy'] = array_slice($classes, 0, 8);
            }
            if (is_string($p['kotva'] ?? null) && preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $p['kotva'])) {
                // anchor = id on the page: it must be unique and must not clash with a layout id or with another element's style (s-…)
                if (isset($used['kotva:' . $p['kotva']]) || !self::isFreeAnchor($p['kotva'])) {
                    $errors[$place . '.kotva'] = 'Kotvu „' . $p['kotva'] . '“ už na stránce používá jiný prvek nebo šablona – vynechána.';
                } else {
                    $clean['kotva'] = $p['kotva'];
                    $used['kotva:' . $p['kotva']] = true;
                }
            }
            if (is_string($p['popis'] ?? null) && trim($p['popis']) !== '') {
                $clean['popis'] = mb_substr(trim(strip_tags($p['popis'])), 0, 60); // element name in the editor's tree
            }
            // the element's custom CSS: only safe declarations (as with classes)
            if (is_string($p['css'] ?? null) && trim($p['css']) !== '') {
                $discarded = [];
                $css = Style::customCss(mb_substr($p['css'], 0, 2000), $discarded);
                if ($css !== '') {
                    $clean['css'] = $css;
                }
                foreach ($discarded as $d) {
                    $errors[$place . '.css'] = 'Nepovolená deklarace: ' . mb_substr($d, 0, 60);
                }
                Dropped::declarations($discarded, $id, $place, $dropped);
            }
            // custom attributes: data-*, aria-*, title, lang, role, rel – the values are escaped when rendering
            if (is_array($p['atributy'] ?? null)) {
                $attributes = [];
                foreach (array_slice($p['atributy'], 0, 10, true) as $name => $value) {
                    if (is_string($name) && is_scalar($value) && preg_match(self::ATTRIBUTE_PATTERN, $name)) {
                        $attributes[strtolower($name)] = mb_substr((string) $value, 0, 200); // Build::customAttributes() repeats the check when rendering
                    } else {
                        $errors[$place . '.atributy'] = 'Atribut může být jen data-…, aria-…, title, lang, role nebo rel.';
                    }
                }
                if ($attributes !== []) {
                    $clean['atributy'] = $attributes;
                }
            }
            // display conditions: signed-in / signed-out visitors, from and to a date (inclusive), language versions, a URL parameter
            if (is_array($p['podminky'] ?? null)) {
                $conditions = self::sanitizeConditions($p['podminky'], $place . '.podminky', $errors);
                if ($conditions !== []) {
                    $clean['podminky'] = $conditions;
                }
            }
            if (($p['zamek'] ?? false) === true) {
                $clean['zamek'] = true; // in the editor it cannot be selected or dragged on the canvas
            }
            Dropped::element($p, $clean, $className, $place, $dropped, $errors); // before the children: the list follows the build
            if ($className::CONTAINER) {
                if ($depth >= self::MAX_DEPTH) {
                    $errors[$place . '.deti'] = 'Příliš hluboké vnoření – vnořené prvky vynechány.';
                    $clean['deti'] = [];
                } else {
                    $clean['deti'] = self::sanitizeChildren(is_array($p['deti'] ?? null) ? $p['deti'] : [], $place . '.deti', $depth + 1, $errors, $used, $count, $admin, $protected, $dropped);
                }
            } elseif (!empty($p['deti'])) {
                $errors[$place . '.deti'] = 'Prvek „' . $className::NAME . '“ nemůže obsahovat další prvky – vynechány.';
            }
            $output[] = $clean;
        }

        return $output;
    }

    /** Name of a URL parameter a display condition may look at (short, letters, digits, _ and -). */
    public const string PARAMETER_NAME_PATTERN = '/^[a-z][a-z0-9_-]{0,39}$/iD';

    /** Its expected value: short and without characters that would need escaping anywhere. */
    public const string PARAMETER_VALUE_PATTERN = '/^[a-z0-9_.-]{1,80}$/iD';

    /**
     * Display conditions of an element: prihlaseni (ano|ne), od/do (YYYY-MM-DD, inclusive), jazyky (language versions, '' = the
     * default language), parametr {nazev, hodnota?} (the page address has a query parameter, optionally with an exact value)
     * and vyplneno (3.56, Collections::filledKeys: 1–5 field keys of the item, met when at least one of them is filled).
     *
     * @param array<string, mixed> $input
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    public static function sanitizeConditions(array $input, string $place, array &$errors): array
    {
        $conditions = [];
        if (in_array($input['prihlaseni'] ?? '', ['ano', 'ne'], true)) {
            $conditions['prihlaseni'] = $input['prihlaseni'];
        }
        foreach (['od', 'do'] as $bound) {
            $date = (string) ($input[$bound] ?? '');
            if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) && strtotime($date) !== false) {
                $conditions[$bound] = $date;
            } elseif ($date !== '') {
                $errors[$place] = 'Datum podmínky zobrazení musí být ve tvaru RRRR-MM-DD.';
            }
        }
        if (is_array($input['jazyky'] ?? null)) {
            $languages = [];
            foreach ($input['jazyky'] as $code) {
                if (is_string($code) && ($code === '' || isset(\Kaleta\Core\Language::AVAILABLE[$code]))) {
                    $languages[$code] = true;
                } else {
                    $errors[$place] = 'Jazyk podmínky zobrazení musí být kód jazykové verze webu („“ = výchozí jazyk).';
                }
            }
            if ($languages !== []) {
                $conditions['jazyky'] = array_keys($languages);
            }
        }
        if (is_array($input['parametr'] ?? null) || is_string($input['parametr'] ?? null)) {
            // a bare string is the parameter name (shorthand for {nazev})
            $parameter = is_array($input['parametr']) ? $input['parametr'] : ['nazev' => $input['parametr']];
            $name = is_string($parameter['nazev'] ?? null) ? trim($parameter['nazev']) : '';
            $value = is_scalar($parameter['hodnota'] ?? null) ? trim((string) $parameter['hodnota']) : '';
            if ($name === '' || !preg_match(self::PARAMETER_NAME_PATTERN, $name)) {
                if ($name !== '' || $value !== '') {
                    $errors[$place] = 'Název parametru adresy: 1–40 znaků, písmena bez diakritiky, číslice, _ a -.';
                }
            } elseif ($value !== '' && !preg_match(self::PARAMETER_VALUE_PATTERN, $value)) {
                $errors[$place] = 'Hodnota parametru adresy: 1–80 znaků, písmena bez diakritiky, číslice, _ . a -.';
            } else {
                $conditions['parametr'] = ['nazev' => $name] + ($value !== '' ? ['hodnota' => $value] : []);
            }
        }
        if (($keys = Collections::filledKeys($input['vyplneno'] ?? null, $valid)) !== []) {
            $conditions['vyplneno'] = $keys;
        }
        if (!$valid) {
            $errors[$place] = 'Podmínka „vyplněno“ je seznam 1–5 klíčů polí položky (malá písmena bez diakritiky, číslice a _).';
        }

        return $conditions;
    }

    /**
     * Whether a page with these conditions must be assembled anew for every visit: a language version has its own address
     * (and its own entry in the page cache), everything else (date, sign-in, URL parameter) can differ between two visits
     * of the same address. "vyplneno" (3.56) reads the item of the page or row: each has its own address, every save clears.
     *
     * @param array<string, mixed> $conditions
     */
    public static function conditionsBypassCache(array $conditions): bool
    {
        return array_diff(array_keys($conditions), ['jazyky', 'vyplneno']) !== [];
    }

    /** @param array<string, array<string, mixed>> $field */
    private static function sanitizeContent(array $field, array $content, string $path, array &$errors): array
    {
        $clean = [];
        foreach ($field as $key => $def) {
            $value = $content[$key] ?? $def['vychozi'] ?? '';
            $max = (int) ($def['max'] ?? 5000);
            $clean[$key] = match ($def['typ']) {
                'text' => self::shortText(is_scalar($value) ? (string) $value : '', $max),
                'radky' => mb_substr(strip_tags(is_scalar($value) ? (string) $value : ''), 0, $max),
                'inline' => self::withinLimits(fn (): string => self::inline(is_scalar($value) ? (string) $value : '', $max), $path . '.' . $key, $errors),
                'html' => self::withinLimits(fn (): string => WpContent::safeHtml(is_scalar($value) ? mb_substr((string) $value, 0, 200000) : ''), $path . '.' . $key, $errors),
                'kod' => self::withinLimits(fn (): string => self::code(is_scalar($value) ? mb_substr((string) $value, 0, $max) : ''), $path . '.' . $key, $errors),
                'odkaz' => self::link(is_scalar($value) ? (string) $value : '', $path . '.' . $key, $errors),
                'obrazek' => is_string($value) && preg_match('#^(https://[^\s"\'<>]{1,500}|/?([A-Za-z0-9_.-]+/){0,3}media/[A-Za-z0-9/_.-]{1,300}|\{\{[a-z][a-z0-9_]{0,30}\}\})$#D', $value) ? $value : '',
                'vyber' => is_scalar($value) && isset($def['moznosti'][(string) $value]) ? (string) $value : (string) $def['vychozi'],
                'cislo' => is_numeric($value) ? max((int) ($def['min'] ?? 0), min((int) ($def['max'] ?? 100), (int) $value)) : (int) $def['vychozi'],
                'prepinac' => (bool) $value,
                'termin' => self::dateTime(is_scalar($value) ? (string) $value : ''),
                // component property values: only key => text; they are checked by the property type when rendering
                'hodnoty' => array_slice(array_filter(
                    array_map(fn (mixed $v): ?string => is_scalar($v) ? mb_substr((string) $v, 0, 20000) : null, is_array($value) ? $value : []),
                    fn (?string $v, int|string $k): bool => $v !== null && is_string($k) && preg_match('/^[a-z][a-z0-9_]{0,30}$/D', $k) === 1,
                    ARRAY_FILTER_USE_BOTH,
                ), 0, 30, true),
                // a closure, not an arrow function: an arrow function copies $errors, so a rejected link or image inside an item would go unreported
                'polozky' => array_slice(array_values(array_map(
                    function (mixed $item) use ($def, $path, $key, &$errors): array { return self::sanitizeContent($def['pole'], is_array($item) ? $item : [], $path . '.' . $key, $errors); },
                    is_array($value) ? $value : [],
                )), 0, (int) ($def['max'] ?? 30)),
                default => '',
            };
            if ($def['typ'] === 'obrazek' && $value !== '' && $clean[$key] === '') {
                $errors[$path . '.' . $key] = 'Obrázek musí být z Médií (media/…) nebo na adrese https://.';
            }
            if ($def['typ'] === 'termin' && is_scalar($value) && trim((string) $value) !== '' && $clean[$key] === '') {
                $errors[$path . '.' . $key] = 'Datum a čas musí být ve tvaru RRRR-MM-DD HH:MM – pole zůstalo prázdné.'; // MCP learns why, not an empty field in silence
            }
        }

        return $clean;
    }

    /**
     * A date-and-time field (typ termin, 3.21 U24): stored as "YYYY-MM-DD HH:MM" or a whole day "YYYY-MM-DD" – the format pages
     * held before the picker. The picker's "YYYY-MM-DDTHH:MM" is taken too, and seconds are dropped ("…T07:08:00" from a language
     * model; the text field before 3.21 cut the value to 16 characters, so such a value worked); an impossible date or anything
     * else leaves the field empty.
     */
    public static function dateTime(string $value): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2}(?:\.\d{1,6})?)?)?$/D', trim($value), $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59))) {
            return '';
        }

        return $m[1] . '-' . $m[2] . '-' . $m[3] . (isset($m[4]) ? ' ' . $m[4] . ':' . $m[5] : '');
    }

    /**
     * A sanitized field; HTML over a limit of Core\HtmlLimits leaves the field empty with a note (never the input as it was).
     *
     * @param callable(): string $sanitize
     * @param array<string, string> $errors
     */
    private static function withinLimits(callable $sanitize, string $place, array &$errors): string
    {
        try {
            return \Kaleta\Core\HtmlLimits::guard($sanitize);
        } catch (\Kaleta\Core\HtmlTooLarge $e) {
            $errors[$place] = self::limitNote($e->violation);

            return '';
        }
    }

    /**
     * The note for a field over a limit of Core\HtmlLimits (a Czech source text like every builder note; Mcp\Translator::NOTICES
     * has the English).
     *
     * @param array{limit: string, value: int, max: int} $v
     */
    public static function limitNote(array $v): string
    {
        return sprintf(match ($v['limit']) {
            'bytes' => 'Kód má %d bajtů, nejvýš smí mít %d – obsah pole vynechán.',
            'depth' => 'Kód je vnořený do %d úrovní, nejvýš smí do %d – obsah pole vynechán.',
            'attributes' => 'Prvek v kódu má %d atributů, nejvýš smí mít %d – obsah pole vynechán.',
            default => 'Kód má %d prvků, nejvýš smí mít %d – obsah pole vynechán.',
        }, $v['value'], $v['max']);
    }

    /** A note of limitNote(). */
    public static function isLimitNote(string $note): bool
    {
        return str_ends_with($note, ' – obsah pole vynechán.');
    }

    /** Short text with bold, italic, highlight (mark = the accent color, e.g. a dot after a title), line break and link – nothing else. */
    private static function inline(string $html, int $max): string
    {
        $clean = WpContent::safeHtml('<p>' . mb_substr($html, 0, $max * 2) . '</p>');
        $clean = (string) preg_replace('#^<p>|</p>$#', '', trim($clean));
        $stripped = strip_tags($clean, self::INLINE_TAGS);
        if ($stripped !== $clean && str_contains($stripped, '&nbsp;')) {
            // 3.56 review 2: the field held blocks, which the Word guard of safeHtml counted one by one; the stored text is one
            // run, so the guard counts it again as the next save will (two saves give the same text)
            $stripped = strip_tags((string) preg_replace('#^<p>|</p>$#', '', trim(WpContent::safeHtml('<p>' . $stripped . '</p>'))), self::INLINE_TAGS);
        }

        return trim($stripped);
    }

    /** The tags an inline field keeps (inline()). */
    private const string INLINE_TAGS = '<strong><b><em><i><mark><br><a><s><sub><sup>';

    /** Elements the administrator's custom HTML never keeps: they run code, change the page's base or reload it, or hide markup from the parser. */
    private const array CODE_DISCARD = ['script', 'object', 'embed', 'applet', 'base', 'meta', 'link', 'frame', 'frameset', 'portal', 'template', 'noscript',
        'noembed', 'noframes', 'xmp', 'plaintext', 'math', 'animate', 'animatemotion', 'animatetransform', 'set', 'handler', 'foreignobject',
        // parsers disagree on what a <select> may hold (the relaxed content model of newer ones): markup the filter saw as inert
        // could be read as live elsewhere, so none of it is kept
        'select', 'option', 'optgroup', 'datalist', 'selectedcontent'];

    /** Elements whose text the parser does not read as markup: a < inside them is never kept (another parser or context could). */
    private const array CODE_RAWTEXT = ['style', 'iframe', 'script', 'xmp', 'noembed', 'noframes', 'plaintext', 'noscript'];

    /** Attributes holding an address: only http(s), mailto, tel or a relative one (checked after the parser decoded entities). */
    private const array CODE_URLS = ['href', 'src', 'action', 'formaction', 'poster', 'cite', 'data', 'background', 'lowsrc', 'ping', 'longdesc', 'codebase', 'manifest', 'xlink:href', 'dynsrc'];

    /**
     * The administrator's custom HTML (an administrator-only element). Embedded maps and service forms are <iframe>s and <form>s, those
     * stay; scripts, event handlers, srcdoc, script-like URLs (also entity-encoded or unquoted) and SVG animation of attributes are removed.
     * A DOM pass, not a regular expression – regular expressions over HTML can be bypassed. It repeats until the output parses back to
     * itself, so markup that a browser would read differently after serialization (mutation XSS) is cleaned in the form the browser sees.
     * Runs on save and again when rendering.
     */
    public static function code(string $html): string
    {
        for ($i = 0; $i < 4; $i++) {
            $clean = self::codePass($html);
            if ($clean === $html) {
                return $clean;
            }
            $html = $clean;
        }

        return ''; // never settles – such markup is not an embed code
    }

    private static function codePass(string $html): string
    {
        if (trim($html) === '' || !preg_match('/<|&/', $html)) {
            return \Kaleta\Core\HtmlLimits::refuse(\Kaleta\Core\HtmlLimits::check($html)) ? '' : $html;
        }
        $doc = \Kaleta\Core\HtmlLimits::fragment($html); // over a limit: '' (an error when saving, nothing when rendering)
        $body = $doc?->body;
        if ($body === null) {
            return '';
        }
        self::codeNode($body);

        return \Kaleta\Core\Html::inner($body); // attribute values without a raw < or >
    }

    /**
     * CSS as the browser reads it, for the checks of codeNode() (3.15, N48): escapes decoded (@\69mport is @import,
     * java\script is javascript) and comments dropped. Only checked, never written – the code stays as typed.
     */
    private static function cssPlain(string $css): string
    {
        $css = (string) preg_replace('#/\*.*?(\*/|$)#s', '', $css);
        $css = (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})[ \t\r\n\f]?/', fn (array $m): string => mb_chr(max(1, min(0x10FFFF, (int) hexdec($m[1])))) ?: '', $css);

        return (string) preg_replace('/\\\\(.)/su', '$1', $css);
    }

    private static function codeNode(\Dom\Node $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $n) {
            if ($n instanceof \Dom\Comment || ($n instanceof \Dom\Element && (in_array(strtolower($n->localName), self::CODE_DISCARD, true)
                || !preg_match('/^[a-z][a-z0-9-]*$/iD', $n->localName)))) {
                $n->remove();
                continue;
            }
            if (!$n instanceof \Dom\Element) {
                continue;
            }
            if (strtolower($n->localName) === 'style' && preg_match('/javascript:|expression\s*\(|@import|behavior\s*:|-moz-binding/i', self::cssPlain((string) $n->textContent))) {
                $n->remove();
                continue;
            }
            foreach (iterator_to_array($n->attributes, false) as $a) { // a list: the keys are local names, and xlink:href would hide href (or onload x:onload)
                $name = strtolower($a->nodeName); // the qualified name: xlink:href, xml:onerror
                $ok = !str_starts_with($name, 'on') && $name !== 'srcdoc' && $name !== 'http-equiv'
                    && (!in_array($name, self::CODE_URLS, true) && !str_ends_with($name, ':href') || WpContent::isSafeUrl($a->value) || trim($a->value) === '')
                    && ($name !== 'srcset' || !preg_match('/(javascript|data|vbscript):/i', $a->value))
                    && ($name !== 'style' || !preg_match('/javascript:|expression\s*\(|behavior\s*:|-moz-binding|url\s*\(\s*["\']?\s*(javascript|data|vbscript):/i', self::cssPlain($a->value)))
                    && ($name !== 'attributename' && $name !== 'formtarget');
                if (!$ok) {
                    $n->removeAttributeNode($a);
                }
            }
            // only HTML's own elements are raw text – an SVG <style> holds parsed markup and is cleaned like any other element
            if ($n->namespaceURI === 'http://www.w3.org/1999/xhtml' && in_array(strtolower($n->localName), self::CODE_RAWTEXT, true) && str_contains((string) $n->textContent, '<')) {
                // CSS keeps its meaning with the escape \3c; the text of a frame is never shown, so it goes
                $n->textContent = strtolower($n->localName) === 'style' ? str_replace('<', '\3c ', (string) $n->textContent) : '';
            }
            self::codeNode($n);
        }
    }

    /** 4.1.3: the limit is for what people read – a field holding only {{key}} keeps it whole (a Rating allows 4 characters, so "{{stars}}" was cut to "{{st" and read as 0). */
    private static function shortText(string $value, int $max): string
    {
        $text = trim(strip_tags($value));

        return preg_match('/^\{\{[a-z][a-z0-9_]{0,30}\}\}$/D', $text) === 1 ? $text : mb_substr($text, 0, $max);
    }

    private static function link(string $url, string $path, array &$errors): string
    {
        $url = trim($url);
        if ($url === '' || $url === '#' || preg_match('/^\{\{[a-z][a-z0-9_]{0,30}\}\}$/D', $url)) {
            return $url; // {{url}} and other collection fields: filled in and checked when rendering
        }
        if (preg_match('/^(tel:|mailto:)?\{\{\s*fact\.[a-z][a-z0-9_]{1,39}\s*\}\}$/D', $url)) {
            return $url; // a business fact (2.10): tel:{{fact.company_phone}}, mailto:{{fact.company_email}}, {{fact.booking_url}}
        }
        if (WpContent::isSafeUrl($url) && !preg_match('/[\s"<>]/', $url)) {
            return mb_substr($url, 0, 500);
        }
        $errors[$path] = 'Odkaz může být jen https://…, mailto:, tel:, #kotva nebo adresa na webu (/…).';

        return '';
    }

    /**
     * Renders a build: HTML and CSS of only what the page uses (type bases, used classes, element styles) in cascade layers.
     * In editor mode every element gets data-ka-id so that it can be selected on the canvas.
     *
     * @return array{html:string, css:string, faq:list<array{0:string, 1:string}>}
     */
    public static function render(App $app, array $build, bool $editor = false): array
    {
        $k = new Context($app, $editor);
        $html = self::html($build, $k);

        return ['html' => $html, 'css' => self::css($app->db(), $k), 'faq' => $k->faq];
    }

    /** HTML of a build in the page's shared context (this is how the site assembles the page, header and footer and outputs the CSS once via css()). */
    public static function html(array $build, Context $k): string
    {
        // the first image of a page's (or a collection item page's) first section loads at once – usually the hero, the LCP (3.5)
        $isPage = preg_match('/^(stranka|kolekce):/', $k->source) === 1;
        $k->leadImage = $isPage ? (string) self::leadImage($build['deti'][0] ?? null)
            : ($k->newsItem !== null ? NewsWrapper::leadImage($build) : ''); // 4.0.7: the cover the wrapper of a news item places
        try {
            $html = self::buildHtml($build, $k);
            if ($isPage && !$k->editor && !$k->priorityImage) {
                self::preloadBackground($build['deti'][0] ?? null, $k);
            }

            return $html;
        } finally {
            $k->leadImage = '';
            $k->priorityImage = false;
        }
    }

    /**
     * 4.0.7: the background image of a page's first section starts loading with the stylesheets instead of after them. Only
     * from the section's own style and only a section every visitor gets – a preloaded file the page does not show is wasted.
     */
    private static function preloadBackground(mixed $section, Context $k): void
    {
        if (is_array($section) && ($section['typ'] ?? '') === Elements\Section::TYPE && ($section['podminky'] ?? []) === [] && is_array($section['styl'] ?? null)) {
            $k->preload = Style::backgroundPreload($section['styl'], is_string($section['css'] ?? null) ? $section['css'] : '', $k->app->request->basePath(), $k->phoneImage(...));
            $k->preloadClasses = self::userClasses($section['tridy'] ?? null);
        }
    }

    /**
     * Id of the first image in an element's subtree when its loading is left automatic; '' when that first image has its own
     * setting (or none is found); null while no image has been found yet. Collection lists and components are skipped: what
     * is inside them repeats or comes from elsewhere.
     */
    private static function leadImage(mixed $element, bool $root = true): ?string
    {
        if (!is_array($element)) {
            return $root ? '' : null;
        }
        if (($element['typ'] ?? '') === 'obrazek') {
            $content = is_array($element['obsah'] ?? null) ? $element['obsah'] : [];
            $id = $element['id'] ?? null;

            return in_array($content['priorita'] ?? '', ['', false], true) && ($content['src'] ?? '') !== '' && is_string($id) ? $id : '';
        }
        if (!in_array($element['typ'] ?? '', ['kolekce', 'komponenta'], true)) {
            foreach (is_array($element['deti'] ?? null) ? $element['deti'] : [] as $child) {
                $id = self::leadImage($child, false);
                if ($id !== null) {
                    return $id; // the first image decides, even when its editor chose lazy loading
                }
            }
        }

        return $root ? '' : null;
    }

    private static function buildHtml(array $build, Context $k): string
    {
        if ($k->editor) {
            return self::renderChildren($build['deti'] ?? [], $k); // the builder keeps every token, so it stays in the build
        }
        // the content of a site-part wrapper (a news item, a list with the visitor's search query) was filled by Front\Kernel
        // already: it goes in only after the tokens of the build, so nothing a visitor sent is read as a token (3.3.2, N38)
        $content = $k->content;
        $k->content = $content === '' ? '' : self::CONTENT_MARK;
        try {
            $html = self::renderChildren($build['deti'] ?? [], $k);
        } finally {
            $k->content = $content;
        }
        // business facts (2.10) and add-on tokens (3.0) filled for visitors
        $html = \Kaleta\Extension\Registry::fillTokens(\Kaleta\Core\Facts::fill($html, $k->app));

        return $content === '' ? $html : str_replace(self::CONTENT_MARK, $content, $html);
    }

    /** @param list<string>|null $rendered gets the types of the children that rendered something (Elements\Grid::leftWithOne) */
    private static function renderChildren(array $children, Context $k, ?array &$rendered = null): string
    {
        $html = '';
        $rendered = [];
        foreach ($children as $p) {
            try {
                $element = self::renderElement($p, $k);
                $html .= $element;
                if ($element !== '' && $element !== Elements\CompanyDetails::EMPTY_HOURS) {
                    $rendered[] = (string) $p['typ'];
                }
            } catch (\Throwable $e) {
                // "doctor": a broken element is left out on the site, the editor shows a message
                \Kaleta\Core\ErrorLog::write('Builder: element ' . ($p['id'] ?? '?') . ' – ' . \Kaleta\Core\ErrorLog::exception($e));
                // 4.1.3: a lost query is over in a moment, so the page without the element is not kept; an element broken for good must not slow the page down
                $k->withoutCache = $k->withoutCache || $e instanceof \PDOException;
                $html .= $k->editor ? '<div data-ka-id="' . e((string) ($p['id'] ?? '')) . '" style="padding:1rem;border:2px dashed #b3261e;color:#b3261e">' . e(t('Prvek se nepodařilo vykreslit.')) . '</div>' : '';
            }
        }

        return $html;
    }

    /**
     * Whether an element with the (sanitized) display conditions is shown to this visitor: every condition must hold.
     *
     * @param array{prihlaseni?: string, od?: string, do?: string, jazyky?: list<string>, parametr?: array{nazev: string, hodnota?: string}, vyplneno?: list<string>} $conditions
     */
    public static function meetsConditions(array $conditions, Context $k): bool
    {
        $today = date('Y-m-d');
        if (isset($conditions['od']) && $today < $conditions['od'] || isset($conditions['do']) && $today > $conditions['do']) {
            return false;
        }
        // the language version being displayed, as the "jazyk" column has it: '' = the site's default language
        if (isset($conditions['jazyky']) && !in_array($k->app->languagePrefix, $conditions['jazyky'], true)) {
            return false;
        }
        if (isset($conditions['parametr']['nazev'])) {
            $r = $k->app->request;
            if (!$r->has($conditions['parametr']['nazev']) || (isset($conditions['parametr']['hodnota']) && $r->get($conditions['parametr']['nazev']) !== $conditions['parametr']['hodnota'])) {
                return false;
            }
        }
        if (isset($conditions['vyplneno']) && !Collections::anyFilled($conditions['vyplneno'], $k->item ?? $k->newsItem)) { // before the sign-in rule, which answers itself
            return false;
        }
        if (isset($conditions['prihlaseni'])) {
            $signedIn = $k->app->auth()->user() !== null;

            return $conditions['prihlaseni'] === 'ano' ? $signedIn : !$signedIn;
        }

        return true;
    }

    /** 4.1.3: the element types that say nothing (or something false) without one field: type => the field. */
    private const array KEY_FIELDS = [Elements\Heading::TYPE => 'text', Elements\BulletList::TYPE => 'polozky', Elements\Quote::TYPE => 'text', Elements\Rating::TYPE => 'hodnota', Elements\Counter::TYPE => 'cislo'];

    /**
     * 4.1.3: whether an element is to be left out of the site because the item (a component's properties, a news item) has
     * nothing for its key field: the field was written with a {{key}} and is blank once filled – no empty <h2> or list, no
     * "Rated 0 out of 5". A field left empty by hand, the value 0 and a fact token (never filled here) are not it. Pure.
     *
     * @param array<string, mixed> $stored the content as the build has it
     * @param array<string, mixed> $filled the same with the values filled in
     */
    public static function leftEmpty(string $type, array $stored, array $filled): bool
    {
        $key = self::KEY_FIELDS[$type] ?? null;
        if ($key === null || !is_string($stored[$key] ?? null) || !is_string($filled[$key] ?? null)) {
            return false;
        }
        if ($type === Elements\Rating::TYPE && str_contains($stored[$key], '{{')) {
            return preg_match('/\d/', $filled[$key]) !== 1; // anything without a number is read as 0 – also "{{st", a {{key}} cut to four characters by a save before 4.1.3
        }
        if (preg_match(Collections::PLACEHOLDER_PATTERN, $stored[$key]) !== 1) {
            return false;
        }
        // the text of a heading and a quote is HTML (<strong>{{key}}</strong> leaves empty tags), the other fields are plain text
        $text = $key === 'text' ? html_entity_decode(strip_tags($filled[$key]), ENT_QUOTES | ENT_HTML5) : $filled[$key];

        return trim(str_replace("\u{00A0}", ' ', $text)) === '';
    }

    private static function renderElement(array $p, Context $k): string
    {
        $className = self::className((string) $p['typ']);
        if ($className === null) {
            return '';
        }
        if (($p['podminky'] ?? []) !== [] && !$k->editor) {
            // a page whose content depends on the visit (date, sign-in, URL parameter) is not cached – the page cache
            // ignores tracking parameters such as utm_campaign, so a cached copy could not tell the visits apart
            $k->withoutCache = $k->withoutCache || self::conditionsBypassCache($p['podminky']);
            if (!self::meetsConditions($p['podminky'], $k)) {
                return '';
            }
        }
        if ($className::EXTENSION !== '' && !\Kaleta\Core\Extensions::isEnabled($k->app->settings(), $className::EXTENSION)) {
            // an element of a disabled extension (news, form): nothing on the site, a notice in the editor – the build stays, it comes back once enabled
            return $k->editor ? '<div data-ka-id="' . e((string) ($p['id'] ?? '')) . '" data-ka-typ="' . e($className::TYPE) . '" style="padding:1rem;border:2px dashed currentColor;opacity:.6">'
                . e(t('%s – the feature is switched off and will not appear on the website.', t($className::NAME))) . '</div>' : '';
        }
        // a build saved by an older version may lack properties the element got later – they are filled with the default value
        $p['obsah'] = (is_array($p['obsah'] ?? null) ? $p['obsah'] : []) + array_map(fn (array $field): mixed => $field['vychozi'] ?? '', $className::properties());
        // 3.56: a Collection list needs its filter as written ({{skupina}}) – once filled, an empty field looks like no filter
        $filterTemplate = (string) ($p['obsah']['filtr_hodnota'] ?? '');
        if ($k->item !== null || $k->newsItem !== null) {
            // 3.54 review: a consent wording is never filled – the server stores it from the published build as the proof,
            // so the page shows it as stored (Collections::withoutPlaceholders), not with an item's or a component's values
            $fillable = array_diff_key($className::properties(), array_flip(self::CONSENT_TEXTS[$className::TYPE] ?? []));
            $stored = $p['obsah'] ?? [];
            if ($k->item !== null) {
                $p['obsah'] = self::fillItem($fillable, $stored, $k->item);
            } else {
                $p = NewsWrapper::fill($fillable, $p, $k->newsItem); // 4.0.7
            }
            if (!$k->editor && !$k->canvas && self::leftEmpty($className::TYPE, $stored, $p['obsah'])) {
                return ''; // 4.1.3: before the type and the style are noted – what is not on the page has no CSS either
            }
        }
        $k->types[$className::TYPE] = true;
        $rendered = [];
        $children = match (true) {
            $className === Elements\CollectionList::class => Elements\CollectionList::repeat($p, $k, fn (?string $rowClass = null): string => self::renderChildren($rowClass === null ? ($p['deti'] ?? [])
                : array_map(fn (mixed $c): mixed => is_array($c) ? ['tridy' => [...(is_array($c['tridy'] ?? null) ? $c['tridy'] : []), $rowClass]] + $c : $c, $p['deti'] ?? []), $k), $filterTemplate),
            $className === Elements\Component::class => Elements\Component::inner($p, $k, fn (array $build): string => self::renderChildren($build['deti'] ?? [], $k)),
            $className::CONTAINER => self::renderChildren($p['deti'] ?? [], $k, $rendered),
            default => '',
        };
        $style = $p['styl'] ?? [];
        // behaviour of a content property (a header transparent at the top): after the element's own style, so that the style cannot undo it
        // 4.0.2: the element's own CSS is cleaned again, as css() does with a class – a build stored before a check existed keeps no open bracket
        $customCss = trim((is_string($p['css'] ?? null) ? Style::customCss($p['css']) : '') . ' ' . $className::behaviourCss($p, $k));
        $hasStyle = $style !== [] || $customCss !== '';
        // inside a Collection list the element repeats: style through the class s-<id>, not through the id (an id must be on the page only once);
        // 4.0.13: so does a grouped list's own container, once per group (repeat() has already run)
        $isRepeated = $k->inLoop > 0 || isset($k->surroundings[$p['id'] ?? '']['skupiny']);
        // 3.19.1 (N78): an anchor stored before the check (gtag, poptavka…) is not written – the element keeps its style id
        $anchor = is_string($p['kotva'] ?? null) && self::isFreeAnchor($p['kotva']) ? $p['kotva'] : null;
        $id = $isRepeated ? null : ($anchor ?? ($hasStyle ? 's-' . $p['id'] : null));
        // 3.31.2 (N99): a build saved before "ka-" names were reserved loses them here – the element renders without the hook
        $own = self::userClasses($p['tridy'] ?? null);
        $classes = array_merge($isRepeated && $hasStyle ? ['s-' . $p['id']] : [], $own);
        if ($hasStyle && !isset($k->styles[$p['id']])) {
            $k->styles[$p['id']] = true;
            $k->css .= Style::css($isRepeated ? '.s-' . $p['id'] : '#' . $id, $style, $customCss, $k->app->request->basePath(), $k->focalPoint(...), $k->phoneImage(...));
        }
        foreach ($own as $t) {
            $k->classes[$t] = true;
        }
        if ($className === Elements\Grid::class && !$k->editor && Elements\Grid::leftWithOne($p, $rendered)) {
            $classes[] = 'ka-mrizka-jedna';
        }
        $custom = self::customAttributes($p['atributy'] ?? null);
        $a = ($id !== null ? ' id="' . e($id) . '"' : '')
            . ($classes !== [] ? ' class="' . e(implode(' ', $classes)) . '"' : '')
            . $custom
            . ($k->editor || $k->markIds ? ' data-ka-id="' . e((string) $p['id']) . '"' : '')
            . ($k->editor ? ' data-ka-typ="' . e($className::TYPE) . '"' . (!empty($p['zamek']) ? ' data-ka-zamek' : '') : '');

        $html = $className::render($p, $a, $children, $k);

        return $custom === '' ? $html : self::customAttributesLast($html, $custom);
    }

    /**
     * The classes of an element that may be written to the page: valid names only, never one of Kaleta's own ("ka-…",
     * CLASS_PATTERN). Used when a build is saved and again when it is rendered.
     *
     * @return list<string>
     */
    public static function userClasses(mixed $classes): array
    {
        return array_values(array_unique(array_filter(is_array($classes) ? $classes : [], fn (mixed $t): bool => is_string($t) && preg_match(self::CLASS_PATTERN, $t) === 1)));
    }

    /**
     * 4.0.13: the class names a stored build (JSON) uses – every element's "tridy" and the classes a Collection list names in
     * its content (Elements\CollectionList::contentClasses). For "where is a class used"; tolerant of any JSON.
     *
     * @return list<string>
     */
    public static function usedClasses(string $json): array
    {
        $names = [];
        $walk = function (mixed $children) use (&$walk, &$names): void {
            foreach (is_array($children) ? $children : [] as $element) {
                if (is_array($element)) {
                    foreach ([...(array) ($element['tridy'] ?? []), ...Elements\CollectionList::contentClasses($element)] as $class) {
                        if (is_string($class)) {
                            $names[$class] = true;
                        }
                    }
                    $walk($element['deti'] ?? null);
                }
            }
        };
        $build = json_decode($json, true);
        $walk(is_array($build) ? ($build['deti'] ?? null) : null);

        return array_map(strval(...), array_keys($names));
    }

    /**
     * The custom attributes of an element as HTML. A stored build is checked again: a build saved before a hook was reserved
     * (data-leaflet, data-kosik… – 3.3.2) loses that attribute quietly, the rest of the element renders as before.
     */
    public static function customAttributes(mixed $attributes): string
    {
        $html = '';
        foreach (is_array($attributes) ? array_slice($attributes, 0, 10, true) : [] as $name => $value) {
            if (is_string($name) && is_scalar($value) && preg_match(self::ATTRIBUTE_PATTERN, $name)) {
                $html .= ' ' . strtolower($name) . '="' . e(mb_substr((string) $value, 0, 200)) . '"';
            }
        }

        return $html;
    }

    /**
     * Moves the custom attributes to the end of the tag they are in: the element's own attributes come first, and HTML keeps
     * the first of two equal attributes – so a custom attribute can never override what the element itself sets (3.3.2, N25).
     * Values are escaped, so the only ">" outside quotes ends the tag.
     */
    private static function customAttributesLast(string $html, string $custom): string
    {
        $inside = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*?';

        return (string) (preg_replace_callback('/(<[a-zA-Z][^\s\/>]*' . $inside . ')' . preg_quote($custom, '/') . '(' . $inside . ')(\s*\/?>)/',
            fn (array $m): string => $m[1] . $m[2] . $custom . $m[3], $html, 1) ?? $html);
    }

    /**
     * Collection item values into content fields by their type ({{nazev}} in a heading, {{foto}} in an image, {{url}} in a link…).
     *
     * @param array<string, array<string, mixed>> $properties
     * @param array<string, array{0: string, 1: string}> $values
     * @param bool $knownOnly a {{key}} without a value stays as it is (Collections::fill)
     */
    public static function fillItem(array $properties, array $content, array $values, bool $knownOnly = false): array
    {
        foreach ($properties as $key => $def) {
            if (is_string($content[$key] ?? null)) {
                $content[$key] = Collections::fill($content[$key], $def['typ'], $values, $knownOnly);
            } elseif ($def['typ'] === 'hodnoty' && is_array($content[$key] ?? null)) {
                // a component in a collection list: the item's {{field}} in property values (checked only later by the property type)
                $content[$key] = array_map(fn (mixed $v): mixed => is_string($v) ? Collections::fill($v, 'text', $values, $knownOnly) : $v, $content[$key]);
            } elseif ($def['typ'] === 'polozky' && is_array($content[$key] ?? null)) {
                $content[$key] = array_map(fn (array $item): array => self::fillItem($def['pole'], $item, $values, $knownOnly), $content[$key]);
            }
        }

        return $content;
    }

    /** The covers on the page of a news item with this wrapper, for Core\MigrationReport (NewsWrapper::covers). @param array<string, mixed> $build @return array{0: int, 1: int} */
    public static function newsCovers(array $build): array
    {
        return NewsWrapper::covers($build);
    }

    /** Page CSS: the base of the used types, the used classes (from ka_tridy) and the style of individual elements – each in its own layer. */
    public static function css(Db $db, Context $k): string
    {
        // in a build, spacing is controlled by the containers' gap, not by the layout's margins of headings and paragraphs; text inside a Text element keeps them
        // and so does the system content inside the Page content element of a wrapper (.obsah: a news item's text looks the same as without the wrapper)
        $base = ':where(.stavba) :where(h1, h2, h3, h4, h5, h6, p, ul, ol, blockquote, figure, hr):not(:where(.obsah *)) { margin-block: 0; }' . "\n"
            . ':where(.stavba) :where(.ka-text) > * + * { margin-block-start: 1em; }' . "\n";
        $rtl = \Kaleta\Core\Language::isRtl(\Kaleta\Core\Language::code());
        foreach (self::ELEMENTS as $className) {
            if (isset($k->types[$className::TYPE]) && $className::baseCss() !== '') {
                $base .= $className::baseCss() . "\n" . ($rtl && $className::rtlCss() !== '' ? $className::rtlCss() . "\n" : '');
            }
        }
        $base .= implode('', array_map(fn (string $r): string => $r . "\n", $k->baseCss)); // 3.58 (C3): what an element's choice needs, only where used
        $classes = '';
        if ($k->classes !== []) {
            $names = array_keys($k->classes);
            foreach (\Kaleta\Core\Look::classesForCss($db, $names) as $r) { // the draft classes in a preview of the draft look
                $rules = Style::css('.' . $r['nazev'], json_decode((string) $r['styl'], true) ?: [], Style::customCss((string) $r['css']), $k->app->request->basePath(), $k->focalPoint(...));
                $classes .= $rules;
                // a class has no say in the section's own background, unless it hides the section or forces its declarations
                if ($k->preload !== '' && in_array($r['nazev'], $k->preloadClasses, true) && preg_match('/display:\s*none|visibility:|!\s*important/i', $rules) === 1) {
                    $k->preload = '';
                }
            }
        }
        $used = array_filter(Style::KEYFRAMES, fn (string $name): bool => str_contains($k->css . $classes, $name . ' linear both'), ARRAY_FILTER_USE_KEY);
        if ($used !== []) {
            // the scroll animations (reveal and motion while scrolling) the page uses; whoever does not want motion (system setting) sees the elements right away
            foreach ($used as $name => [$frames]) {
                $base .= '@keyframes ' . $name . ' { ' . $frames . " }\n";
            }
            $base .= '@media (prefers-reduced-motion: reduce) { :where(.stavba) * { animation: none !important; } }' . "\n";
        }
        if (str_contains($k->css, 'animation: ka-hlavicka-')) {
            $base .= Elements\Section::scrollCss() . "\n"; // the header that is transparent at the top or shrinks after scrolling – only when a header uses it
        }
        $css = DesignSystem::LAYERS . "\n";
        foreach (['stavitel' => $base, 'tridy' => $classes, 'prvky' => $k->css] as $layer => $content) {
            if (trim($content) !== '') {
                $css .= '@layer ' . $layer . " {\n" . $content . "}\n";
            }
        }

        return $css;
    }

    /** A build from a page: the published one, or the draft (editor, preview). Invalid JSON = null. */
    public static function fromJson(?string $json): ?array
    {
        $data = $json === null ? null : json_decode($json, true);

        return is_array($data) && isset($data['deti']) ? $data : null;
    }

    public static function toJson(array $build): string
    {
        return (string) json_encode($build, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Build content as plain semantic HTML without layout and style (headings, paragraphs, lists, links, images).
     * On publish it is saved into the text column – search, API, MCP and export draw on it (the .md version: Front\PageText), and it is
     * also the page content if the page went back to text. 3.53 (A3): the walk lives in Core\BuildText, so the search index
     * (Core\SearchIndex) makes it without reaching up into Builder. 3.57.1: without what the display conditions hide from an
     * anonymous visitor (BuildText::hides); $hidden = true keeps it (the editor's own views).
     */
    public static function asText(array $build, bool $hidden = false): string
    {
        return \Kaleta\Core\BuildText::of($build, $hidden);
    }

    /** A text page converted to a build: one narrow section with a heading and text (going back works through versions). */
    public static function fromText(string $title, string $html): array
    {
        return ['v' => self::VERSION, 'deti' => [self::fresh('sekce', ['sirka' => 'uzka'], [
            ['znacka' => 'h1'] + self::fresh('nadpis', ['text' => e($title)]),
            self::fresh('text', ['html' => $html !== '' ? $html : '<p></p>']),
        ])]];
    }

    /**
     * Schema description for the editor and for language models (MCP builder_schema): element types with fields, style properties and tokens.
     *
     * @return array<string, mixed>
     */
    /** @param list<string>|null $extensions enabled extensions (null = all) – elements of disabled ones are not offered */
    public static function schema(bool $admin = true, string $language = 'cs', bool $parts = false, ?array $extensions = null): array
    {
        // the default content of new elements is in the page language, the editor translates field labels into the admin language
        return \Kaleta\Core\Language::runWith($language, fn (): array => self::buildSchema($admin, $parts, $extensions));
    }

    /**
     * The schema in brief for the language model (MCP): each element and style property on one line. Enumerations have the default
     * value marked with an asterisk, items (polozky) list their fields in square brackets. Full definitions of chosen elements
     * (labels, default children) are returned by the schema with the elements (prvky) parameter.
     *
     * @param array<string, mixed> $schema output of schema()
     * @return array<string, mixed>
     */
    public static function overview(array $schema): array
    {
        $field = function (array $properties) use (&$field): string {
            $parts = [];
            foreach ($properties as $key => $v) {
                $description = $key . ':' . $v['typ'];
                if (isset($v['moznosti']) && is_array($v['moznosti'])) {
                    $description .= '(' . implode('|', array_map(fn (string|int $m): string => (string) $m . ((string) $m === (string) ($v['vychozi'] ?? '') ? '*' : ''), array_keys($v['moznosti']))) . ')';
                } elseif (isset($v['pole']) && is_array($v['pole'])) {
                    $description .= '[' . $field($v['pole']) . ']';
                } elseif (in_array($v['typ'], ['prepinac', 'cislo'], true) && isset($v['vychozi'])) {
                    $description .= '=' . var_export($v['vychozi'], true);
                } elseif ($v['typ'] === 'termin') {
                    $description .= '(YYYY-MM-DD HH:MM)'; // the label no longer carries the format (the editor has a picker)
                }
                $parts[] = $description;
            }

            return implode('; ', $parts);
        };
        $elements = [];
        foreach ($schema['prvky'] as $p) {
            $style = [];
            foreach ((array) $p['vychozi_styl'] as $state => $properties) {
                foreach ((array) $properties as $k => $h) {
                    $style[] = ($state === 'zaklad' ? '' : $state . '.') . $k . '=' . $h;
                }
            }
            $elements[$p['typ']] = $p['nazev'] . ' – ' . $p['popis'] . ($p['kontejner'] ? ' [KONTEJNER]' : '') . ' | značky: ' . implode(',', $p['znacky'])
                . (is_array($p['vlastnosti']) && $p['vlastnosti'] !== [] ? ' | obsah: ' . $field($p['vlastnosti']) : '')
                . ($style !== [] ? ' | styl nového prvku v builderu: ' . implode(', ', $style) . ' (v JSON ho uveď sám, jinak ho prvek nemá)' : '');
        }
        $style = [];
        foreach ($schema['styl'] as $key => $v) {
            $style[$key] = $v['css'] . ': ' . (isset($v['moznosti']) ? implode('|', array_keys($v['moznosti'])) : $v['typ']);
        }

        return ['verze' => $schema['verze'], 'prvky' => $elements, 'styl' => $style, 'stavy' => $schema['stavy'], 'tokeny' => $schema['tokeny'],
            'typy_hodnot' => [
                'mezera' => 'token ' . implode('|', $schema['tokeny']['mezery']) . ' nebo délka (1.5rem)', 'krok' => 'velikost písma: token ' . implode('|', $schema['tokeny']['kroky']) . ' nebo délka',
                'barva' => 'token (' . implode('|', array_keys($schema['tokeny']['barvy'])) . ') nebo #hex', 'zaobleni' => 'token ' . implode('|', array_map('strval', $schema['tokeny']['zaobleni'])) . ' nebo délka',
                'stin' => 'token s|m|l, none nebo „x y rozostření barva“', 'ramecek' => 'výčet nebo „2px solid barva“', 'delka' => 'px, rem, %, vw, fr, auto, min()/max()/clamp()/calc()',
                'sloupce' => 'číslo 1–12, „auto:16rem“ (kolik se vejde) nebo „2fr 1fr“', 'radky' => 'číslo nebo „auto 1fr“', 'oblasti' => 'řádky oddělené /, např. „a a / b c“',
            ],
            'uzel' => '{"id":"(nepovinné, zachovej při úpravách)","typ":"…","znacka":"(jedna ze značek; výchozí první)","obsah":{…},"styl":{"zaklad":{…},"tablet":{…},"mobil":{…},"hover":{…}},"tridy":["…"],"kotva":"id-pro-odkaz","deti":[…]}; prázdná pole a výchozí hodnoty vynech',
            'podminky' => 'nepovinné "podminky" prvku: {"prihlaseni":"ano|ne","od":"RRRR-MM-DD","do":"RRRR-MM-DD","jazyky":["","de"] ("" = výchozí jazyk),"parametr":{"nazev":"utm_campaign","hodnota":"jaro"},"vyplneno":["telefon","email"] (zobrazí se, když je vyplněné aspoň jedno z těchto polí položky)} – prvek se na webu vykreslí, jen když platí všechny',
            'pravidla' => $schema['pravidla']];
    }

    /**
     * A build without what sanitize() fills in: default content, default tag, empty style, classes and children. The style stays whole –
     * only a new element from the builder gets the type's default style (container flex), a saved element without a style would lose it. For output to MCP –
     * the model reads and sends only what is set (the same build is roughly a third of the length).
     *
     * @param array<string, mixed> $build
     * @return array<string, mixed>
     */
    public static function compact(array $build): array
    {
        $node = function (array $p) use (&$node): array {
            $className = self::className((string) ($p['typ'] ?? ''));
            if ($className !== null) {
                foreach ($className::properties() as $key => $v) {
                    if (array_key_exists($key, $p['obsah'] ?? []) && $p['obsah'][$key] === ($v['vychozi'] ?? null)) {
                        unset($p['obsah'][$key]);
                    }
                }
                if (($p['znacka'] ?? null) === $className::HTML_TAGS[0]) {
                    unset($p['znacka']);
                }
            }
            foreach (['obsah', 'styl', 'tridy', 'deti', 'podminky', 'atributy'] as $key) {
                if (array_key_exists($key, $p) && ($p[$key] === [] || $p[$key] === null || $p[$key] === '')) {
                    unset($p[$key]);
                }
            }
            if (isset($p['deti'])) {
                $p['deti'] = array_map($node, $p['deti']);
            }

            return $p;
        };

        return ['v' => $build['v'] ?? self::VERSION, 'deti' => array_map($node, $build['deti'] ?? [])];
    }

    /** Element property types that carry text for the visitor or a link (build translation). */
    private const array TEXT_PROPERTIES = ['text', 'odkaz', 'radky', 'html', 'inline', 'textarea', 'polozky', 'souhlas'];

    /** Text properties that are settings, not text for the visitor (collection and field keys, e-mail, date, rating number). */
    private const array TECHNICAL_PROPERTIES = ['kolekce', 'razeni_pole', 'filtr_pole', 'pole_poloha', 'komponenta', 'kategorie', 'prijemce', 'skryta_kopie', 'cil', 'hodnota',
        'trida_pole', 'skupina_pole', 'skupina_trida', 'skupina_trida_nadpisu', 'skupina_trida_stitku']; // 4.0.13: field keys and class names are never translated

    /**
     * Build texts for translation: elements with an id and only those content properties that carry text or a link (without styles
     * and structure), plus labels for screen readers in the attributes. Changes come back through the „uprav“ operation by id (Edits).
     *
     * @param array<string, mixed> $build
     * @return list<array{id: string, typ: string, obsah?: array<string, mixed>, atributy?: array<string, string>}>
     */
    public static function texts(array $build): array
    {
        $result = [];
        $walk = function (array $elements) use (&$walk, &$result): void {
            foreach ($elements as $p) {
                $className = self::className((string) ($p['typ'] ?? ''));
                $content = [];
                foreach ($className !== null ? $className::properties() : [] as $key => $v) {
                    $value = $p['obsah'][$key] ?? null;
                    if (in_array($v['typ'] ?? '', self::TEXT_PROPERTIES, true) && !in_array($key, self::TECHNICAL_PROPERTIES, true) && $value !== null && $value !== '' && $value !== []) {
                        $content[$key] = $value;
                    }
                }
                $attributes = array_intersect_key(is_array($p['atributy'] ?? null) ? $p['atributy'] : [], ['aria-label' => 1, 'title' => 1]);
                if (($content !== [] || $attributes !== []) && isset($p['id'])) {
                    $result[] = ['id' => (string) $p['id'], 'typ' => (string) $p['typ']] + ($content !== [] ? ['obsah' => $content] : []) + ($attributes !== [] ? ['atributy' => $attributes] : []);
                }
                $walk(is_array($p['deti'] ?? null) ? $p['deti'] : []);
            }
        };
        $walk($build['deti'] ?? []);

        return $result;
    }

    /** @param list<string>|null $extensions */
    public static function disabledTypes(?array $extensions): array
    {
        $types = [];
        foreach (self::ELEMENTS as $className) {
            if ($extensions !== null && $className::EXTENSION !== '' && !in_array($className::EXTENSION, $extensions, true)) {
                $types[] = $className::TYPE;
            }
        }

        return $types;
    }

    /** @return array<string, mixed> */
    private static function buildSchema(bool $admin, bool $parts, ?array $extensions): array
    {
        $elements = [];
        $disabled = self::disabledTypes($extensions);
        foreach (self::ELEMENTS as $className) {
            if (($className::ADMIN_ONLY && !$admin) || ($className::PARTS_ONLY && !$parts) || in_array($className::TYPE, $disabled, true)) {
                continue;
            }
            $properties = $className::properties();
            if ($className::TYPE === 'formular' && $extensions !== null && !in_array(\Kaleta\Core\Applications::EXTENSION, $extensions, true)) {
                unset($properties['ucel'], $properties['souhlas_uchovani']); // 3.34 B: Purpose and the pool consent only while job applications are on
            }
            if ($className::TYPE === 'formular' && $extensions !== null && !in_array('newsletter', $extensions, true)) {
                unset($properties['souhlas_novinky']); // 3.54: the news consent only while the Newsletter feature is on
            }
            if ($className::TYPE === 'formular' && isset($properties['ucel']) && self::$purposeAllowed === false) {
                $properties['ucel']['jen_cteni'] = true; // review low (f): shown, not changed, without the section Applications
            }
            $elements[] = [
                'typ' => $className::TYPE, 'nazev' => $className::NAME, 'popis' => $className::DESCRIPTION, 'ikona' => $className::ICON, 'skupina' => $className::GROUP,
                'kontejner' => $className::CONTAINER, 'znacky' => $className::HTML_TAGS, 'vlastnosti' => $properties, 'vychozi_styl' => $className::defaultStyle() ?: new \stdClass(),
                'vychozi_deti' => $className::defaultChildren(),
            ];
        }
        $style = [];
        foreach (Style::PROPERTIES as $key => [$css, $type, $group, $labelText, $options]) {
            $style[$key] = ['css' => $css, 'typ' => $type, 'skupina' => $group, 'popisek' => $labelText] + ($options !== null ? ['moznosti' => $options] : []);
        }

        return [
            'verze' => self::VERSION, 'prvky' => $elements, 'styl' => $style, 'skupiny_stylu' => Style::GROUPS, 'stavy' => array_keys(Style::STATUSES),
            'tokeny' => ['barvy' => DesignSystem::COLOR_TOKENS, 'mezery' => array_keys(DesignSystem::SPACES), 'kroky' => DesignSystem::STEPS,
                'zaobleni' => array_keys(DesignSystem::RADII), 'stiny' => array_keys(DesignSystem::SHADOWS)],
            'pravidla' => [
                'Jeden prvek = jedna HTML značka; sekce má nejvýš jeden vnitřní obal. Obsah stránky skládej ze sekcí.',
                'Styl ber z tokenů (mezera „l“, barva „primarni“, krok „2“); volnou hodnotu jen když token nestačí.',
                'Styl má stavy zaklad, tablet (do 1023 px), mobil (do 767 px), hover; úprava jednoho stavu nemění ostatní.',
                'Opakovaný vzhled (karty, štítky) dej do třídy, ne do stylu každého prvku.',
                'Sloupce mřížky: číslo („3“), „auto:16rem“ (kolik se vejde) nebo poměr („2fr 1fr“).',
            ],
        ];
    }
}
