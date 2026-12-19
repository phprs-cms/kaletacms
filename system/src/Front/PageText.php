<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Builder\Build;
use Kaleta\Builder\Collections;
use Kaleta\Builder\Context;
use Kaleta\Builder\Elements;
use Kaleta\Core\App;
use Kaleta\Core\BuildText;
use Kaleta\Core\SearchText;

/**
 * 4.0.5: the text of a builder page for its Markdown version (/<slug>.md, Seo::hasPageMarkdown) – everything of substance an
 * anonymous visitor reads on the page, or null: a page that shows something this text cannot hold has no Markdown version
 * and llms.txt sends the reader to the page itself.
 *
 * It is made when it is asked for, from the published build, with what the page takes from elsewhere (business details,
 * components). The text column (BuildText::of on publish) is a different text: the search, the export and MCP draw on it.
 * No {{token}} of a fact or an add-on is filled here.
 */
final class PageText
{
    /**
     * What the text does with each element type; a type that is not here counts as "missing" (unit 6210 compares the list
     * with Build::ELEMENTS):
     * - text: the text holds all its visible text (element());
     * - inside: no text of its own, only what is in it;
     * - nothing: no text of substance – a decoration, a way around the site, or an element that shows nothing on a page (it
     *   belongs to an item or a site part). A form and a newsletter sign-up are an invitation to act, not something to read:
     *   whoever wants to act needs the page, and its address is in the text as the source. A form with a price estimate shows
     *   a price, so it counts as missing (elementHtml());
     * - missing: it shows content from elsewhere or content that changes with time – such a page has no text version.
     */
    public const array ELEMENTS = [
        'nadpis' => 'text', 'text' => 'text', 'obrazek' => 'text', 'tlacitko' => 'text', 'seznam' => 'text', 'citat' => 'text', 'faq' => 'text', 'video' => 'text',
        'oddelovac' => 'text', 'galerie' => 'text', 'zalozky' => 'text', 'cenik' => 'text', 'pred_po' => 'text', 'hotspoty' => 'text', 'casova_osa' => 'text',
        'mapa' => 'text', 'pocitadlo' => 'text', 'prubeh' => 'text', 'hodnoceni' => 'text', 'udaje' => 'text',
        'sekce' => 'inside', 'kontejner' => 'inside', 'mrizka' => 'inside', 'karusel' => 'inside', 'komponenta' => 'inside',
        'ikona' => 'nothing', 'drobecky' => 'nothing', 'socialni' => 'nothing', 'hledani' => 'nothing', 'nahoru' => 'nothing', 'formular' => 'nothing', 'newsletter' => 'nothing',
        'predchozi_dalsi' => 'nothing', 'do_poptavky' => 'nothing', 'logo' => 'nothing', 'navigace' => 'nothing', 'jazyky' => 'nothing', 'obsah' => 'nothing',
        'vlozeni' => 'missing', 'odpocet' => 'missing', 'novinky' => 'missing', 'recenze_google' => 'missing', 'kolekce' => 'missing', 'pobocky' => 'missing',
        'rezervace' => 'missing', 'predobjednavka' => 'missing', 'html' => 'missing',
    ];

    /** Holds the components read so far and, inside one, its values (Elements\Component::inner). */
    private readonly Context $k;

    private string $language = '';

    /** Whether the text holds everything so far. */
    private bool $complete = true;

    public function __construct(App $app)
    {
        $this->k = new Context($app);
    }

    /**
     * The text of a published build as simple HTML, null = the page shows more than it can hold.
     *
     * @param array<string, mixed> $build
     * @param string $language the language version of the page ('' = the default one)
     */
    public function html(array $build, string $language): ?string
    {
        [$this->language, $this->complete] = [$language, true];
        try {
            $html = $this->walk((array) $build['deti']);
        } catch (\Throwable) {
            return null; // a damaged element: the page leaves it out (Build::renderChildren), its text must not bring the page down
        }

        return $this->complete ? trim($html) : null;
    }

    /**
     * Sets $this->complete to false at the first element the text cannot hold.
     *
     * @phpstan-impure
     * @param array<mixed> $elements
     */
    private function walk(array $elements): string
    {
        $html = '';
        foreach ($elements as $p) {
            if (!$this->complete) {
                return '';
            }
            if (is_array($p) && $this->isShown($p)) {
                $html .= $this->elementHtml($p);
            }
        }

        return $html;
    }

    /**
     * Whether an anonymous visitor of this language version always sees the element. One for signed-in people, for a URL
     * parameter or for a period is left out, as in the text column (BuildText::hides); "only with a filled field" holds
     * inside a component, never on the page itself – a page is no item.
     *
     * @param array<string, mixed> $p
     */
    private function isShown(array $p): bool
    {
        $c = is_array($p['podminky'] ?? null) ? $p['podminky'] : [];

        return !BuildText::hides($p) && (!isset($c['jazyky']) || in_array($this->language, (array) $c['jazyky'], true))
            && (!isset($c['vyplneno']) || Collections::anyFilled((array) $c['vyplneno'], $this->k->item));
    }

    /** @param array<string, mixed> $p */
    private function elementHtml(array $p): string
    {
        $type = (string) ($p['typ'] ?? '');
        $className = Build::className($type);
        if ($className !== null && $className::EXTENSION !== '' && !\Kaleta\Core\Extensions::isEnabled($this->k->app->settings(), $className::EXTENSION)) {
            return ''; // a switched-off feature shows nothing on the page
        }
        $group = self::ELEMENTS[$type] ?? 'missing';
        if ($type === 'formular' && in_array('odhad', array_column((array) ($p['obsah']['pole'] ?? []), 'typ'), true)) {
            $group = 'missing'; // a price calculator: the price and what it depends on are something to read
        }
        if ($className === null || $group === 'missing') {
            $this->complete = false;

            return '';
        }
        if ($group === 'nothing') {
            return '';
        }
        // the content as the page has it (Build::renderElement): defaults of properties added later, the values of the component
        $properties = $className::properties();
        $p['obsah'] = (is_array($p['obsah'] ?? null) ? $p['obsah'] : []) + array_map(fn (array $field): mixed => $field['vychozi'] ?? '', $properties);
        if ($this->k->item !== null) {
            $stored = $p['obsah'];
            $p['obsah'] = Build::fillItem($properties, $stored, $this->k->item);
            if (Build::leftEmpty($type, $stored, $p['obsah'])) {
                return ''; // 4.1.3: the page leaves it out too
            }
        }

        return match (true) {
            $group === 'text' => $this->element($type, $p) . "\n",
            $type === 'komponenta' => $this->component($p),
            $type === 'kontejner' => self::linked((string) Elements\Container::withoutEmptyHours($this->walk($p['deti'] ?? [])), (string) $p['obsah']['odkaz']),
            default => $this->walk($p['deti'] ?? []),
        };
    }

    /**
     * A card that is a link as a whole (Elements\Container): the links inside it do not work on the page, so only the address of
     * the card stays – on its first heading, without one on its first paragraph, else on all of it (an image).
     */
    private static function linked(string $html, string $link): string
    {
        if ($link === '' || trim($html) === '') {
            return $html;
        }
        $html = (string) preg_replace('#</?a\b[^>]*>#i', '', $html);
        foreach (['h[1-6]', 'p'] as $tag) {
            $done = preg_replace_callback('#(<(' . $tag . ')\b[^>]*>)((?:(?!</\2>).)+)#is', fn (array $m): string => $m[1] . '<a href="' . e($link) . '">' . $m[3] . '</a>', $html, 1, $count);
            if ($done !== null && $count === 1) {
                return $done;
            }
        }

        return '<a href="' . e($link) . '">' . trim($html) . "</a>\n";
    }

    /** @param array<string, mixed> $p */
    private function component(array $p): string
    {
        $html = Elements\Component::inner($p, $this->k, fn (array $build): string => $this->walk($build['deti'] ?? []));
        $component = $this->k->components[(int) $p['obsah']['komponenta']] ?? null;
        if ($component !== null && $component['stavba'] === null) {
            $this->complete = false; // never published: the page shows its draft, the text never holds one
        }

        return $html;
    }

    /**
     * An element of the group "text". Mostly the text the column has (BuildText); where that leaves out a part a visitor sees,
     * what the element itself prints or what the search reads (SearchText). What the page does not show (a question or a tab
     * without a name, a button of a component without a link, the labels of missing photos) is left out here too.
     *
     * @param array<string, mixed> $p
     */
    private function element(string $type, array $p): string
    {
        $p['deti'] = []; // only containers show what is in them
        $o = &$p['obsah'];
        $named = fn (string $key): \Closure => fn (array $row): bool => ($row[$key] ?? '') !== '';
        switch ($type) {
            case 'udaje': // as a paragraph or a list; the imprint is a <dl>
                return strtr(Elements\CompanyDetails::render(['znacka' => 'p'] + $p, '', '', $this->k), ['<dt>' => '<li>', '</dt><dd>' => ': ', '</dd>' => '</li>', '</dl>' => '</ul>']);
            case 'mapa':
                return '<p>' . e(Elements\Map::address($o, $this->k->app->settings())) . '</p>';
            case 'seznam':
                return Elements\BulletList::render($p, '', '', $this->k);
            case 'citat':
                return Elements\Quote::render($p, '', '', $this->k);
            case 'cenik': // with the label of the highlighted plan and the buttons
                return str_replace('</article>', '</div>', Elements\PricingTable::render($p, '', '', $this->k));
            case 'obrazek':
                $o['alt'] = ($o['dekorativni'] ?? false) === true ? '' : $o['alt'];

                return self::linked(BuildText::of(['deti' => [$p]]), (string) $o['odkaz']);
            case 'galerie':
                $o['fotky'] = array_filter($o['fotky'], $named('src'));

                return $o['fotky'] === [] ? '' : SearchText::of(['deti' => [$p]]);
            case 'pred_po':
                return $o['obrazek_pred'] === '' || $o['obrazek_po'] === '' ? '' : SearchText::of(['deti' => [$p]]);
            case 'prubeh':
            case 'hodnoceni':
                return SearchText::of(['deti' => [$p]]);
            case 'faq':
                $o['polozky'] = array_filter($o['polozky'], $named('otazka'));
                break;
            case 'zalozky':
                $o['karty'] = array_filter($o['karty'], $named('nazev'));
                break;
            case 'pocitadlo': // a counter without a number still shows its label
                $o['cislo'] = (string) $o['cislo'] !== '' ? $o['cislo'] : ' ';
                break;
            case 'tlacitko':
                if ($o['odkaz'] === '' && $this->k->item !== null) {
                    return '';
                }
                break;
            case 'hotspoty':
                if ($o['src'] === '') {
                    return '';
                }
        }

        return BuildText::of(['deti' => [$p]]);
    }
}
