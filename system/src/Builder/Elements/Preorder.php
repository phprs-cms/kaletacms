<?php

declare(strict_types=1);

namespace Kaleta\Builder\Elements;

use Kaleta\Builder\Context;
use Kaleta\Builder\Element;
use Kaleta\Core\Antispam;
use Kaleta\Core\Preorders;

/**
 * A pre-order for pickup (4.1.0, Core\Preorders): the dishes of the menu collection with how many of each, the day and
 * the half hour of pickup with the free places, the contact and how the customer will pay at the counter. Sent to
 * /_preorder (Front\Preorder).
 *
 * The server renders the whole form, so it works without a script: a number field per dish and one radio button per
 * slot ("YYYY-MM-DD HH:MM"), the slots of each day in a <details>. With image/web.js the form adds up the food as the
 * visitor types (the total is hidden without it), waits out the bot protection's few seconds instead of being refused,
 * and after a refused order (data-obnovit) gets back the dishes, the time and the contact the visitor filled in. The page
 * is never cached – the free places change with every order.
 *
 * While pre-orders are paused a visitor sees only the text of the element; whoever manages the site, the builder and a
 * signed draft preview get the whole form with a notice (4.1.1), so it can be set up and tried before opening. No order
 * passes: Core\Preorders::place() refuses every one with "paused".
 */
final class Preorder extends Element
{
    public const string TYPE = 'predobjednavka';
    public const string NAME = 'Pre-order';
    public const string DESCRIPTION = 'Pre-order for pickup: dishes of the menu, a day and a pickup time, payment at the counter – the orders are in Pre-orders. Needs the menu collection chosen in Pre-orders → Settings.';
    public const string ICON = 'formular';
    public const string GROUP = 'Dynamic';
    public const string EXTENSION = 'preorders';
    public const array HTML_TAGS = ['form'];

    public static function properties(): array
    {
        return [
            'tlacitko' => ['typ' => 'text', 'popisek' => 'Button text', 'vychozi' => t('Send the pre-order'), 'max' => 80],
            'dekujeme' => ['typ' => 'text', 'popisek' => 'Thank-you message', 'vychozi' => t('Thank you, we have your pre-order. The confirmation with its number and a cancel link is on its way to your e-mail.'), 'max' => 400],
            'souhlas' => ['typ' => 'text', 'popisek' => 'Consent text (a required checkbox)', 'vychozi' => t('I agree to the processing of my personal data for the purpose of this order.'), 'max' => 300],
            'pozastaveno' => ['typ' => 'text', 'popisek' => 'Text while pre-orders are paused', 'vychozi' => t('We are not taking pre-orders at the moment. Please call us.'), 'max' => 300],
        ];
    }

    public static function baseCss(): string
    {
        return '.ka-predobjednavka { display: grid; gap: var(--ka-mezera-l); }
.ka-predobjednavka, .ka-predobjednavka-hotovo { scroll-margin-top: 6rem; }
.ka-predobjednavka fieldset { display: grid; gap: var(--ka-mezera-xs); margin: 0; padding: 0; border: 0; }
.ka-predobjednavka legend { margin-block-end: var(--ka-mezera-xs); padding: 0; font-weight: 600; font-size: var(--ka-krok-1); }
.ka-predobjednavka-skupina { display: grid; gap: var(--ka-mezera-2xs); }
.ka-predobjednavka-skupina h3 { margin: var(--ka-mezera-s) 0 0; font-size: var(--ka-krok-0); }
.ka-predobjednavka-jidlo { display: grid; grid-template-columns: 1fr auto 5.5em; gap: var(--ka-mezera-xs); align-items: center; padding-block: var(--ka-mezera-2xs); border-block-end: 1px solid var(--ka-barva-linka); }
.ka-predobjednavka-jidlo small { display: block; color: var(--ka-barva-tlumeny); }
.ka-predobjednavka-jidlo input { box-sizing: border-box; width: 100%; padding: 0.5em; border: 1px solid var(--ka-barva-linka); border-radius: var(--ka-zaobleni); background: var(--ka-barva-pozadi); color: var(--ka-barva-text); font: inherit; text-align: center; }
.ka-predobjednavka-cena { white-space: nowrap; font-variant-numeric: tabular-nums; }
.ka-predobjednavka-den { border: 1px solid var(--ka-barva-linka); border-radius: var(--ka-zaobleni); }
.ka-predobjednavka-den summary { padding: 0.6em 0.9em; font-weight: 600; cursor: pointer; }
.ka-predobjednavka-casy { display: grid; grid-template-columns: repeat(auto-fill, minmax(6.5em, 1fr)); gap: var(--ka-mezera-2xs); padding: 0 0.9em 0.9em; }
.ka-predobjednavka-casy label { display: grid; justify-items: center; padding: 0.5em; border: 1px solid var(--ka-barva-linka); border-radius: var(--ka-zaobleni); cursor: pointer; font-variant-numeric: tabular-nums; }
.ka-predobjednavka-casy label:has(:checked) { border-color: var(--ka-barva-primarni); background: var(--ka-barva-primarni-jemna); }
.ka-predobjednavka-casy label:has(:disabled) { color: var(--ka-barva-tlumeny); cursor: default; text-decoration: line-through; }
.ka-predobjednavka-casy input { position: absolute; opacity: 0; pointer-events: none; }
:where(.ka-predobjednavka-casy) label:has(:focus-visible) { outline: 2px solid var(--ka-barva-primarni); outline-offset: 2px; }
.ka-predobjednavka-casy small { font-size: var(--ka-krok--1); color: var(--ka-barva-tlumeny); text-decoration: none; }
.ka-predobjednavka-volby { display: grid; gap: var(--ka-mezera-2xs); }
.ka-predobjednavka-volby label { display: flex; gap: var(--ka-mezera-xs); align-items: center; padding: 0.6em 0.9em; border: 1px solid var(--ka-barva-linka); border-radius: var(--ka-zaobleni); cursor: pointer; }
.ka-predobjednavka-volby label:has(:checked) { border-color: var(--ka-barva-primarni); background: var(--ka-barva-primarni-jemna); }
.ka-predobjednavka-volby input { accent-color: var(--ka-barva-primarni); }
.ka-predobjednavka .ka-pole { display: grid; gap: var(--ka-mezera-2xs); margin: 0; }
.ka-predobjednavka .ka-pole > label { font-weight: 600; }
.ka-predobjednavka .ka-pole input:not([type="checkbox"]), .ka-predobjednavka .ka-pole textarea { box-sizing: border-box; width: 100%; padding: 0.7em 0.9em; border: 1px solid var(--ka-barva-linka); border-radius: var(--ka-zaobleni); background: var(--ka-barva-pozadi); color: var(--ka-barva-text); font: inherit; }
.ka-predobjednavka .ka-pole-souhlas label { display: flex; gap: var(--ka-mezera-xs); align-items: flex-start; font-weight: 400; }
.ka-predobjednavka .ka-pole-souhlas input { margin-block-start: 0.3em; accent-color: var(--ka-barva-primarni); }
.ka-predobjednavka .ka-povinne { color: var(--ka-barva-primarni); }
.ka-predobjednavka .ka-pole-zasady { display: inline-block; margin-inline-start: 1.6em; font-size: var(--ka-krok--1); }
.ka-predobjednavka-souhrn { display: flex; flex-wrap: wrap; gap: var(--ka-mezera-xs); justify-content: space-between; align-items: baseline; margin: 0; font-weight: 600; }
.ka-predobjednavka-souhrn small { flex-basis: 100%; font-weight: 400; color: var(--ka-barva-tlumeny); }
.ka-predobjednavka-chyba, .ka-predobjednavka-hotovo, .ka-predobjednavka-prazdne { margin: 0; padding: var(--ka-mezera-m); border-radius: var(--ka-zaobleni); }
.ka-predobjednavka-hotovo { background: var(--ka-barva-primarni-jemna); color: var(--ka-barva-text); }
.ka-predobjednavka-hotovo strong { display: block; font-size: var(--ka-krok-2); }
.ka-predobjednavka-chyba { background: color-mix(in oklch, #c4281c 12%, var(--ka-barva-pozadi)); color: color-mix(in oklch, #c4281c 80%, var(--ka-barva-text)); }
.ka-predobjednavka-prazdne { background: var(--ka-barva-plocha); }';
    }

    /** The anchor the page returns to after sending: the same as the id the form gets when rendered. */
    public static function anchor(array $p): string
    {
        $anchor = is_string($p['kotva'] ?? null) && \Kaleta\Builder\Build::isFreeAnchor($p['kotva']) ? $p['kotva'] : null;

        return $anchor ?? (!empty($p['styl']) ? 's-' . $p['id'] : 'predobjednavka-' . $p['id']);
    }

    /** The message after sending by the code in the url (?preorder=<id>&result=<code>) – the text never comes from the url. */
    public static function messages(string $code): string
    {
        return match ($code) {
            'full' => t('Sorry, this pickup time has just filled up. Please choose another one.'),
            'day' => t('Orders for this day are closed. Please choose a later day.'),
            'time' => t('Please choose a day and a pickup time.'),
            'items' => t('Please choose at least one dish.'),
            'name' => t('Please fill in your name.'),
            'email' => t('Enter a valid e-mail address.'),
            'phone' => t('Phone number, for example +44 20 7946 0958.'),
            'payment' => t('Please choose how you will pay at pickup.'),
            'paused' => t('We are not taking pre-orders at the moment.'),
            'preview' => t('This is a draft preview: the form is not published yet, so no order was saved.'),
            'many' => t('This is more than we can take in a pre-order online. Please call us.'),
            'retry' => t('We are busy right now. Please send the order again.'), // two deadlocks or lock waits in a row
            'souhlas' => t('Please tick the consent.'),
            'limit' => t('Too many orders have come from your address in a short time. Please try again later.'),
            'rychle' => t('The form was sent before we could check that a person is sending it. Please wait a moment and send it again.'),
            'captcha' => t('Please confirm that you are not a robot and send the form again.'),
            default => t('The form could not be verified. Reload the page and try again.'),
        };
    }

    /** Who sees the form while it is paused: a signed-in user with Pre-orders, Pages or the appearance of the site. */
    private static function managesSite(\Kaleta\Core\Auth $auth): bool
    {
        return $auth->hasModule('preorders') || $auth->hasModule('pages') || $auth->hasAppearanceArea();
    }

    /** In a draft preview: where the answer returns to – the published page may not exist or not have this form (Front\Preorder::process). */
    private static function previewFields(Context $k, array $p): string
    {
        $r = $k->app->request;
        if ($k->editor || (!$k->signedPreview && $r->get('build') !== 'koncept')) {
            return '';
        }
        $query = \Kaleta\Front\Preorder::previewQuery(http_build_query(['build' => 'koncept', 'preview_key' => $r->get('preview_key'), 'part' => $r->get('part'), 'variant' => $r->get('variant'), 'popup' => $r->get('popup')]));

        return '<input type="hidden" name="nahled" value="' . e($query) . '"><input type="hidden" name="kotva" value="' . e(self::anchor($p)) . '">';
    }

    public static function render(array $p, string $a, string $children, Context $k): string
    {
        $o = $p['obsah'];
        $app = $k->app;
        $r = $app->request;
        $s = $app->settings();
        $result = $r->get('preorder') === $p['id'] ? $r->get('result') : '';
        $id = str_contains($a, ' id="') ? '' : ' id="' . e(self::anchor($p)) . '"';
        if (!$k->editor) {
            $k->withoutCache = true; // the free places change with every order
        }
        if ($result === 'ok') {
            $number = preg_match('/^\d{1,9}$/D', $r->get('number')) ? $r->get('number') : '';

            return '<div' . Text::withClass($a, 'ka-predobjednavka-hotovo') . $id . ' role="status" data-odeslano="' . e(t('Pre-order')) . '">'
                . ($number !== '' ? '<strong>' . e(t('Order no. %s', $number)) . '</strong>' : '') . '<p>' . e($o['dekujeme']) . '</p></div>';
        }
        $paused = $s->bool('preorder_paused');
        $pausedText = '<div' . Text::withClass($a, 'ka-predobjednavka-prazdne') . $id . '><p>' . e($o['pozastaveno']) . '</p></div>';
        if ($paused && !$k->editor && !$k->signedPreview && !self::managesSite($app->auth())) {
            return $pausedText;
        }
        $language = \Kaleta\Core\Language::siteColumn();
        $menu = Preorders::menu($app, $language);
        if ($menu === []) {
            return $k->editor ? '<div' . Text::withClass($a, 'ka-predobjednavka-prazdne') . '><p>' . e(t('Choose the collection with the menu and its price field in Workspace → Pre-orders → Settings; the order form appears here.')) . '</p></div>' : ($paused ? $pausedText : '');
        }
        $days = Preorders::days($app);
        $name = 'p-' . $p['id'];
        $currency = $s->get('preorder_currency');
        $html = $paused ? '<p class="ka-predobjednavka-prazdne">' . e(t('Pre-orders are paused and no order is accepted. Only people who manage the site and draft previews see this form. Visitors see: “%s”', $o['pozastaveno'])) . '</p>' : '';
        $html .= $result !== '' ? '<p class="ka-predobjednavka-chyba" role="alert">' . e(self::messages($result)) . '</p>' : '';

        // 1. the dishes
        $html .= '<fieldset><legend>' . e(t('What you would like')) . '</legend>';
        foreach ($menu as $group) {
            $html .= '<div class="ka-predobjednavka-skupina">' . ($group['group'] !== '' ? '<h3>' . e($group['group']) . '</h3>' : '');
            foreach ($group['items'] as $item) {
                $field = $name . '-j' . $item['id'];
                $about = implode(' · ', array_filter([$item['description'], $item['allergens']]));
                $html .= '<div class="ka-predobjednavka-jidlo"><label for="' . $field . '">' . e($item['name']) . ($about !== '' ? '<small>' . e($about) . '</small>' : '') . '</label>'
                    . '<span class="ka-predobjednavka-cena">' . e(Preorders::money($item['price'], $s)) . '</span>'
                    . '<input id="' . $field . '" name="items[' . $item['id'] . ']" type="number" inputmode="numeric" min="0" max="' . Preorders::MAX_QUANTITY . '" step="1" value="0" data-cena="' . $item['price'] . '" aria-label="' . e(t('Portions of %s', $item['name'])) . '"></div>';
            }
            $html .= '</div>';
        }
        $html .= '</fieldset>';

        // 2. the day and the pickup time
        $html .= '<fieldset><legend>' . e(t('Day and pickup time')) . '</legend>'
            . '<p class="ka-predobjednavka-souhrn"><small>' . e(t('Order by %s on the day before pickup.', $s->get('preorder_cutoff_time'))) . '</small></p>';
        $firstOpen = true;
        $any = false;
        foreach ($days as $day) {
            $label = format_date_long($day['day']);
            if (!$day['open']) {
                continue; // a closed day is simply not offered
            }
            $free = array_sum($day['slots']);
            $html .= '<details class="ka-predobjednavka-den"' . ($firstOpen && $free > 0 ? ' open' : '') . '><summary>' . e($label) . ($free === 0 ? ' – ' . e(t('full')) : '') . '</summary><div class="ka-predobjednavka-casy">';
            foreach ($day['slots'] as $time => $left) {
                $any = $any || $left > 0;
                $html .= '<label><input type="radio" name="slot" value="' . e($day['day'] . ' ' . $time) . '" required' . ($left === 0 ? ' disabled' : '') . '>' . e($time)
                    . '<small>' . e($left === 0 ? t('full') : t('%d left', $left)) . '</small></label>';
            }
            $html .= '</div></details>';
            $firstOpen = $firstOpen && $free === 0;
        }
        if (!$any) {
            $html .= '<p class="ka-predobjednavka-prazdne">' . e(t('There are no free pickup times at the moment. Please call us.')) . '</p>';
        }
        $html .= '</fieldset>';

        // 3. the contact
        $html .= '<fieldset><legend>' . e(t('Your details')) . '</legend>'
            . '<p class="ka-pole"><label for="' . $name . '-jmeno">' . e(t('Your name')) . ' <span class="ka-povinne" aria-hidden="true">*</span></label><input id="' . $name . '-jmeno" name="jmeno" type="text" autocomplete="name" maxlength="150" required></p>'
            . '<p class="ka-pole"><label for="' . $name . '-telefon">' . e(t('Phone')) . ' <span class="ka-povinne" aria-hidden="true">*</span></label><input id="' . $name . '-telefon" name="telefon" type="tel" autocomplete="tel" maxlength="30" required pattern="' . Form::PHONE_PATTERN . '" title="' . e(t('Phone number, for example +44 20 7946 0958.')) . '"></p>'
            . '<p class="ka-pole"><label for="' . $name . '-email">' . e(t('Your e-mail')) . ' <span class="ka-povinne" aria-hidden="true">*</span></label><input id="' . $name . '-email" name="email" type="email" autocomplete="email" maxlength="190" required></p>'
            . '<p class="ka-pole"><label for="' . $name . '-poznamka">' . e(t('Note for the kitchen')) . '</label><textarea id="' . $name . '-poznamka" name="poznamka" rows="3" maxlength="1000" placeholder="' . e(t('Allergies, chopsticks…')) . '"></textarea></p>'
            . '</fieldset>';

        // 4. the payment at the counter
        $payments = Preorders::payments($s);
        $html .= '<fieldset><legend>' . e(t('Payment at pickup')) . '</legend><div class="ka-predobjednavka-volby">';
        foreach ($payments as $i => $method) {
            $html .= '<label><input type="radio" name="platba" value="' . $method . '" required' . ($i === 0 ? ' checked' : '') . '> ' . e(t(Preorders::PAYMENTS[$method])) . '</label>';
        }
        $html .= '</div></fieldset>';

        // 5. the total and the consent
        $html .= '<p class="ka-predobjednavka-souhrn" data-predobjednavka-souhrn data-mena="' . e($currency) . '"><span hidden>' . e(t('Food')) . '</span> <output aria-live="polite" hidden>' . e(Preorders::money(0, $s)) . '</output>'
            . '<small>' . e(t('Packaging is added at pickup by the size of the order. You pay everything at the counter.')) . '</small></p>'
            . '<p class="ka-pole ka-pole-souhlas"><label><input type="checkbox" name="souhlas" value="1" required> <span>' . e($o['souhlas']) . ' <span class="ka-povinne" aria-hidden="true">*</span></span></label>'
            . (($policy = \Kaleta\Core\Privacy::policyUrl($s)) !== '' ? ' <a class="ka-pole-zasady" href="' . e($policy) . '" target="_blank" rel="noopener">' . e(t('Privacy policy')) . '</a>' : '') . '</p>';

        $antispam = new Antispam($app->db(), $s);
        $k->types['tlacitko'] = true; // the button looks like the Button element

        return '<form' . Text::withClass($a, 'ka-predobjednavka') . $id . ' method="post" action="' . e($k->url('_preorder')) . '" data-predobjednavka="' . e($p['id']) . '"' . ($result !== '' ? ' data-obnovit' : '') . '>'
            . '<input type="hidden" name="zdroj" value="' . e($k->source) . '"><input type="hidden" name="prvek" value="' . e($p['id']) . '">'
            . '<input type="hidden" name="zpet" value="' . e($app->url($r->path())) . '">'
            . self::previewFields($k, $p)
            . $antispam->fields('predobjednavka|' . $k->source . '|' . $p['id'])
            . $html
            . Form::captcha($k)
            . '<p class="ka-pole"><button class="ka-tlacitko ka-tlacitko--primarni" type="submit"' . ($any ? '' : ' disabled') . '>' . e($o['tlacitko']) . '</button></p></form>';
    }
}
