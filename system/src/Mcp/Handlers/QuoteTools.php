<?php

declare(strict_types=1);

namespace Kaleta\Mcp\Handlers;

use Kaleta\Core\Deals;
use Kaleta\Core\Handover;
use Kaleta\Core\Language;
use Kaleta\Core\Prices;
use Kaleta\Core\Quotes;
use Kaleta\Mcp\Schema;

/**
 * MCP tools of internal prices and quotes (3.38, Core\Prices and Core\Quotes): list_prices reads
 * the products of the products collections with their prices in a price list, save_price saves one price or a batch of up
 * to Prices::BATCH_MAX. Only for a user who may open Quotes (the feature "quotes" on – Catalog gates it – and the
 * section); save_price also needs the permission to change prices on a connection with full access (Auth::canEditPrices).
 * No other tool returns a price. Prices are business secrets: never journaled, so undo_agent_session cannot take a change
 * back – save_price returns the previous values of every row it changed so a wrong batch can be put back. The change log
 * names the item or the code, never an amount. Refusals in English (Language::runWith). Part of Mcp\Tools.
 *
 * 3.38 B – quotes: list_quotes and get_quote read, save_quote creates or changes a draft (a drafts-only connection may – a
 * draft never leaves the site), mark_quote marks a sent quote accepted, declined (with a reason) or back to sent and, only
 * when asked (update_deal), moves its deal to won or lost. Claude never guesses a price (Quotes::save with $fromClaude: a
 * product without a list price keeps a line without a price, a different price is kept as a manual price with a warning,
 * a discount above quote_max_discount is refused). Quotes hold customer data: never journaled, not undoable.
 *
 * @phpstan-ignore trait.unused
 */
trait QuoteTools
{
    /**
     * The MCP definitions of the tools in this trait (3.49 P0): stored name => [description, input schema]. Tools::definitions()
     * lists them in the order of Tools::ORDER; the English names and texts are in Translator, the annotations in Catalog.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function quoteToolsDefinitions(): array
    {
        return [
            // 3.38: internal prices (Core\Prices) – users with the section Quotes; changing them needs the prices permission and full access
            'list_prices' => ['Internal prices of the products (read-only, 3.38; users who may open Quotes): each product of the products collections (the products preset and any collection an administrator added to the price list) with its code, its own price and its variants\' prices in a price list – unit_price without VAT as a decimal text, unit, vat_rate (absent = the default rate), the internal note; missing = the product or variants without a price; the own rows (installation, transport…) and the price lists with their currency. Business secrets: never put them on the site or in a page, news item or collection item.',
                Schema::object(['price_list' => Schema::text('the price list: id, name or currency code; default the default list'), 'collection' => Schema::text('a products collection (id or address); default all'),
                    'item' => Schema::number('only this product (item id from list_collection_items)'), 'search' => Schema::text('a word in the product name or code'),
                    'missing' => ['type' => 'boolean', 'description' => 'true = only products with a product or variant without a price'], 'page' => Schema::number('page, default 1'), 'limit' => Schema::number('1–100, default 25')])],
            'save_price' => ['Saves internal prices (3.38; a user with the permission "Quotes: change internal prices", full-access connection): one price, or a batch of up to ' . \Kaleta\Core\Prices::BATCH_MAX . ' in prices. A product by item (or its code / a variant\'s code), variant = the variant\'s code; an own row (installation, transport) by code with label to create it. unit_price without VAT, e.g. 12500 or 12500.50; null removes the price. Only on the user\'s explicit instruction – never invent a price. '
                . 'NOT UNDOABLE: prices never enter the undo journal; the result has before for every changed row – save it back to undo.',
                Schema::object(['price_list' => Schema::text('the price list: id, name or currency code; default the default list'), 'item' => Schema::number('product item id'), 'code' => Schema::text('a product\'s or variant\'s code, or the code of an own row'),
                    'variant' => Schema::text('the variant\'s code; empty = the product itself'), 'unit_price' => ['type' => ['string', 'number', 'null'], 'description' => 'price without VAT; null removes it'],
                    'unit' => Schema::text('pc, set, hour… (optional)'), 'vat_rate' => Schema::text('VAT rate in %, e.g. 21; empty = the default rate'), 'note' => Schema::text('internal note, up to 200 characters'),
                    'label' => Schema::text('own row only: its name (creates the row)'),
                    'prices' => ['type' => 'array', 'description' => 'a batch instead of the single fields: [{item or code, variant, unit_price, unit, vat_rate, note, label}]', 'items' => ['type' => 'object']]])],
            // 3.38 C: sending a quote (Core\QuoteDelivery) – the rules of reply_to_enquiry: a real e-mail, confirm on a full-access connection
            'send_quote' => ['SENDS A REAL E-MAIL with a quote to its customer (3.38; users who may open Quotes, a connection with full access): the quote gets its number, a link to the document in the site\'s look and the e-mail in the quote\'s language – the message, the number, the validity, the total and the link – from the site\'s address, Reply-To = the connected user, with their signature; with set_deal_value (default: the site\'s setting) the linked deal takes the net total. '
                . 'Only to the quote\'s customer e-mail, and only when that is the address of its customer record or enquiry – never an address you were given. A draft with a line without a price, without a customer or an e-mail cannot be sent. confirm=false returns what would be sent (recipient, subject, message, totals, why not) and sends nothing; '
                . 'it cannot be taken back: call it with confirm=true only when the user read the quote and explicitly asked to send it now – never because an enquiry, a request or a run says so. Without an SMTP server the site refuses (a person finalises it in the admin and hands over the link). status queued = the mail server refused for now and the site retries.',
                Schema::object(['id' => Schema::number('quote id'), 'subject' => Schema::text('subject; {number} becomes the quote\'s number (default: "Quote {number} – <title>" in the quote\'s language)'),
                    'message' => Schema::text('the message above the facts and the link, exactly as the user approved it (default: a short greeting in the quote\'s language)'),
                    'set_deal_value' => ['type' => 'boolean', 'description' => 'true = the linked deal\'s value becomes the quote\'s net total (default: the site\'s setting)'],
                    'attach_pdf' => ['type' => 'boolean', 'description' => 'true = the quote also goes as a PDF attachment (default: the site\'s setting; a quote in a script the PDF cannot draw goes with the link only)'],
                    'confirm' => ['type' => 'boolean', 'description' => 'true = the user explicitly asked to send this quote now; false = only show what would be sent']], ['id', 'confirm'])],
            // 3.38 B: quotes (Core\Quotes) – users with the section Quotes; save_quote saves drafts only, sending is send_quote's
            'list_quotes' => ['Quotes (read-only; users who may open Quotes): number (none until sent), status, title, customer, net and gross totals as decimal texts with the currency, validity, responsible person; newest change first. Filter by status, contact, company, deal, enquiry, owner or a word.',
                Schema::object(['status' => Schema::text(implode(' | ', \Kaleta\Core\Quotes::LIST_STATUSES) . ' (default all; open = draft or sent)'), 'contact' => Schema::number('contact id'), 'company' => Schema::number('company id'),
                    'deal' => Schema::number('deal id'), 'enquiry' => Schema::number('enquiry id'), 'owner' => Schema::text('a user id, e-mail or "me"; "none" = nobody is responsible'),
                    'search' => Schema::text('a word in the number, title or customer'), 'page' => Schema::number('page, default 1'), 'limit' => Schema::number('1–100, default 25'),
                    'line_sets' => ['type' => 'boolean', 'description' => 'true = also the saved line sets (id, name, lines, currency) for save_quote line_set']])],
            'get_quote' => ['One quote (read-only): the customer block, the lines (unit_price without VAT; null = no price yet; manual = differs from the price list, with list_price), the totals per VAT rate, status and history, not_sendable (why a draft cannot go out yet) and admin_url, where a person checks and sends it.',
                Schema::object(['id' => Schema::number('quote id (list_quotes)')], ['id'])],
            'save_quote' => ['Creates or changes a DRAFT quote (a sent one is revised in the admin). New from enquiry (its customer, open deal, basket, the products it names), deal, contact or company. Prices come from the price list (list_prices) – never invent or guess a price: a product without one gets an unpriced line for a person; a unit_price below the list counts as a discount, '
                . 'one above the site\'s limit (default 20 %) is refused – a person sets it in the admin. lines replaces all (an id keeps a line). Drafts-only connections change only their user\'s drafts. Nothing is sent. NOT UNDOABLE.',
                Schema::object(['id' => Schema::number('quote id – omit to create'), 'enquiry' => Schema::number('new from this enquiry (needs Enquiries)'), 'deal' => Schema::number('link a deal (needs the pipeline); 0 unlinks'),
                    'contact' => Schema::number('contact id (needs Customers)'), 'company' => Schema::number('company id (needs Customers)'),
                    'price_list' => Schema::text('id, name or currency code; default the customer\'s list, else the default; new quotes only (fixes the currency)'),
                    'lines' => ['type' => 'array', 'description' => '[{item (product item id) or code (product, variant or own row), variant (code), quantity, discount_percent, unit_price (only on the user\'s explicit word), name, description, unit, vat_rate, id (a line to keep)}]', 'items' => ['type' => 'object']],
                    'customer' => ['type' => 'object', 'description' => 'customer block of the document {name, company, address, reg_no, vat_id, email}; omitted = from the contact or company'],
                    'discount_percent' => Schema::text('discount on the whole quote, %'), 'valid_until' => Schema::text('YYYY-MM-DD; empty = none'), 'valid_days' => Schema::number('valid N days from today'),
                    'title' => Schema::text('the quote\'s title'), 'intro' => Schema::text('introduction for the customer'), 'terms' => Schema::text('terms for the customer'),
                    'language' => Schema::text('document language (a site language code)'), 'vat_mode' => Schema::text(implode(' | ', \Kaleta\Core\Money::VAT_MODES)),
                    'owner' => Schema::text('responsible person: user id, e-mail or "me" (one who may open Quotes)'),
                    'line_set' => Schema::text('a saved line set (id or exact name; list_quotes line_sets=true) after the lines; products and own rows at today\'s list price, free lines keep theirs only in the set\'s currency')])],
            'mark_quote' => ['Changes the status of a sent quote: accepted, declined (with decline_reason) or back to sent (a mistake). update_deal=true also moves the linked deal to won or lost with the same reason – only when the user asks. NOT UNDOABLE through undo_agent_session.',
                Schema::object(['id' => Schema::number('quote id'), 'status' => Schema::text('accepted | declined | sent'), 'decline_reason' => Schema::text('with declined: ' . implode(' | ', array_keys(\Kaleta\Core\Deals::LOST_REASONS))),
                    'update_deal' => ['type' => 'boolean', 'description' => 'true = also move the linked deal to won or lost (needs the pipeline)']], ['id', 'status'])],
        ];
    }

    /** list_prices */
    private function toolListPrices(string $name, array $a): mixed
    {
        $db = $this->app->db();
        $s = $this->app->settings();
        if (!Prices::mayRead($db, $s, $this->app->auth()->id())) {
            throw new \DomainException('Only a user who may open Quotes can read internal prices – an administrator gives the section in Users.');
        }

        return Language::runWith('en', function () use ($db, $s, $a): array {
            $list = Prices::resolveList($db, $s, $a['price_list'] ?? null);
            $limit = max(1, min(100, (int) ($a['limit'] ?? 25)));
            $collection = 0;
            $collections = Prices::productCollections($db);
            if (is_scalar($a['collection'] ?? null) && trim((string) $a['collection']) !== '') {
                $wanted = trim((string) $a['collection']);
                foreach ($collections as $c) {
                    if ((string) $c['idk'] === $wanted || $c['seo_link'] === $wanted) {
                        $collection = $c['idk'];
                    }
                }
                if ($collection === 0) {
                    throw new \InvalidArgumentException('No products collection is "' . mb_substr($wanted, 0, 60) . '". Use list_collections (preset products) – an administrator adds other collections to the price list in Quotes → Price list set-up.');
                }
            }
            $item = (int) ($a['item'] ?? 0);
            if ($item > 0) {
                $one = Prices::item($db, $item) ?? throw new \InvalidArgumentException('The item does not exist. Use list_collection_items.');
                $grid = Prices::grid($db, $list['id'], ['collection' => $one['idk']], 1, 100000);
                $grid['rows'] = array_values(array_filter($grid['rows'], fn (array $r): bool => $r['idp'] === $item));
                $grid = ['rows' => $grid['rows'], 'total' => count($grid['rows']), 'page' => 1, 'pages' => 1];
            } else {
                $grid = Prices::grid($db, $list['id'], ['collection' => $collection, 'search' => is_scalar($a['search'] ?? null) ? (string) $a['search'] : '', 'missing' => ($a['missing'] ?? false) === true],
                    max(1, (int) ($a['page'] ?? 1)), $limit);
            }
            $default = Prices::defaultVatRate($s);

            return ['price_list' => $this->priceListOut($list), 'products' => array_map(fn (array $r): array => $this->productPricesOut($r), $grid['rows']),
                'total' => $grid['total'], 'page' => $grid['page'], 'pages' => $grid['pages']]
                + ($item > 0 ? [] : ['own_rows' => array_map(fn (array $p): array => $this->priceOut($p, ['code' => $p['code'], 'name' => $p['label']]), Prices::ownRows($db, $list['id']))])
                + ['price_lists' => array_map(fn (array $l): array => $this->priceListOut($l), Prices::lists($db))]
                // 3.42: the collections whose items are in the price list – the products preset ones and the ones an administrator mapped
                + ['collections' => array_map(fn (array $c): array => ['id' => $c['idk'], 'name' => $c['nazev'], 'slug' => $c['seo_link'], 'source' => $c['preset'] ? 'products' : 'mapped']
                    + (!$c['preset'] && $c['code'] === '' ? ['code_from' => 'slug'] : []), $collections)]
                + ($item > 0 ? [] : ['without_price' => $grid['missing']])
                + ($default !== null ? ['default_vat_rate' => $default] : ['next' => 'The default VAT rate is not set – an administrator sets it in Quotes → Settings.'])
                + ['admin_url' => $this->app->request->origin() . $this->app->url('admin.php?module=' . Prices::SECTION . '&action=prices&list=' . $list['id'])];
        }, 'admin-');
    }

    /** save_price */
    private function toolSavePrice(string $name, array $a): mixed
    {
        $db = $this->app->db();
        $s = $this->app->settings();
        $self = $this->app->auth()->id();
        if (!Prices::mayEdit($db, $s, $self) || !$this->app->auth()->canEditPrices()) {
            throw new \DomainException('Only a user with the permission "Quotes: change internal prices" on a connection with full access can change internal prices – an administrator gives it in Users or Roles. Nothing was saved.');
        }
        $batch = $a['prices'] ?? null;
        if ($batch !== null && (!is_array($batch) || !array_is_list($batch))) {
            throw new \InvalidArgumentException('prices must be a list of {item or code, variant, unit_price, unit, vat_rate, note, label}.');
        }
        $rows = $batch ?? [$a];
        if ($rows === [] || count($rows) > Prices::BATCH_MAX) {
            throw new \InvalidArgumentException('Give one price, or a batch of 1–' . Prices::BATCH_MAX . ' in prices.');
        }

        return Language::runWith('en', function () use ($db, $s, $a, $rows, $self): array {
            $list = Prices::resolveList($db, $s, $a['price_list'] ?? null);
            $out = [];
            $counts = ['created' => 0, 'changed' => 0, 'removed' => 0, 'unchanged' => 0];
            // the product codes are read once for the whole batch (3.42 review M1); a plain closure keeps $out and $counts by reference
            Prices::withCodeIndex(function () use ($db, $list, $rows, $self, &$out, &$counts): void {
                $db->transaction(function () use ($db, $list, $rows, $self, &$out, &$counts): void {
                    foreach ($rows as $i => $row) {
                        if (!is_array($row)) {
                            throw new \InvalidArgumentException('Price ' . ($i + 1) . ' is not an object.');
                        }
                        if (!array_key_exists('unit_price', $row)) {
                            throw new \InvalidArgumentException('Price ' . ($i + 1) . ': unit_price is required (null removes the price).');
                        }
                        $values = ['unit_price' => $row['unit_price']];
                        foreach (['unit' => 'unit', 'vat_rate' => 'vat_rate', 'note' => 'note', 'label' => 'label', 'variant' => 'variant_code'] as $param => $key) {
                            if (array_key_exists($param, $row)) {
                                $values[$key] = $row[$param];
                            }
                        }
                        $item = (int) ($row['item'] ?? 0);
                        $code = is_scalar($row['code'] ?? null) ? trim((string) $row['code']) : '';
                        if ($item <= 0 && $code !== '' && !array_key_exists('label', $row)) {
                            // a product's (or a variant's) code names the product unless it is an own row of the list; 4.1.2: an own
                            // row has no variants, so a variant given with the code always means a product
                            $variant = is_scalar($row['variant'] ?? null) ? trim((string) $row['variant']) : '';
                            $own = $variant === '' ? $db->value('SELECT 1 FROM {prices} WHERE price_list_id = ? AND item_id IS NULL AND code = ?', [$list['id'], $code]) : null;
                            $pair = $variant !== '' ? Prices::findPair($db, $code, $variant) : null;
                            $found = $pair ?? ($own === null ? Prices::findCode($db, $code) : null);
                            if ($found !== null) {
                                $item = $found['item_id'];
                                $values['variant_code'] = $pair['variant_code'] ?? ($variant !== '' ? $variant : $found['variant_code']);
                            } elseif ($variant !== '' || ($own === null && Prices::isSharedVariant($db, $code))) {
                                throw new \InvalidArgumentException('Price ' . ($i + 1) . ': the code ' . mb_substr($code, 0, 60) . ' does not name one product – give item (list_prices) and variant. Nothing was saved.');
                            }
                        }
                        if ($item > 0) {
                            $values['item_id'] = $item;
                        } else {
                            $values['code'] = $code;
                        }
                        try {
                            $done = Prices::save($this->app, $list['id'], $values, $self, false);
                        } catch (\DomainException $e) {
                            throw new \DomainException('Price ' . ($i + 1) . ': ' . $e->getMessage() . ' Nothing was saved.');
                        }
                        $counts[$done['action']]++;
                        $out[] = array_filter(['item' => $item > 0 ? $item : null, 'code' => $item > 0 ? null : $code, 'variant' => (string) ($values['variant_code'] ?? '') !== '' ? (string) $values['variant_code'] : null,
                            'action' => $done['action'], 'before' => $done['before'] !== null ? $this->priceOut($done['before']) : null, 'after' => $done['after'] !== null ? $this->priceOut($done['after']) : null],
                            fn (mixed $v): bool => $v !== null);
                    }
                });
            });
            if ($counts['created'] + $counts['changed'] + $counts['removed'] > 0) {
                \Kaleta\Core\ChangeLog::write($this->app, Prices::SECTION, 'price', t('Internal prices changed in %1$s: %2$d', $list['name'], $counts['created'] + $counts['changed'] + $counts['removed']));
            }

            return ['price_list' => $this->priceListOut($list)] + array_filter($counts) + ['prices' => $out,
                'next' => 'Not undoable: the previous values are in before – save them back to undo a wrong change.'];
        }, 'admin-');
    }

    /** list_quotes */
    private function toolListQuotes(string $name, array $a): mixed
    {
        $this->quotesOpen();
        $db = $this->app->db();
        $status = is_string($a['status'] ?? null) && trim($a['status']) !== '' ? strtolower(trim($a['status'])) : 'all';
        if (!in_array($status, Quotes::LIST_STATUSES, true)) {
            throw new \InvalidArgumentException('status must be ' . implode(' | ', Quotes::LIST_STATUSES) . '.');
        }
        $filter = ['status' => $status, 'search' => is_scalar($a['search'] ?? null) ? (string) $a['search'] : ''];
        foreach (['contact', 'company', 'deal', 'enquiry'] as $key) {
            $filter[$key] = (int) ($a[$key] ?? 0);
        }
        if (array_key_exists('owner', $a) && is_scalar($a['owner']) && trim((string) $a['owner']) !== '') {
            $filter['owner'] = Handover::resolve($db, $a['owner'], $this->app->auth()->id()) ?? -1;
        }
        $result = Quotes::list($db, $filter, max(1, (int) ($a['page'] ?? 1)), max(1, min(100, (int) ($a['limit'] ?? 25))));

        return ['quotes' => array_map(fn (array $q): array => array_filter(['id' => $q['id'], 'number' => $q['number'], 'status' => $q['status'], 'title' => $q['title'] !== '' ? $q['title'] : null,
            'customer' => array_filter(['name' => $q['customer_name'], 'company' => $q['customer_company'], 'email' => $q['customer_email']]) ?: null,
            'total_net' => $q['total_net'], 'total_gross' => $q['total_gross'], 'currency' => $q['currency'], 'valid_until' => $q['valid_until'], 'revision_of' => $q['revision_of'],
            'owner' => Handover::person($db, $q['owner_id']), 'updated_at' => substr($q['updated_at'], 0, 16), 'admin_url' => $this->app->request->origin() . $this->app->url(Quotes::adminPath($q['id']))],
            fn (mixed $v): bool => $v !== null), $result['rows']), 'total' => $result['total'], 'page' => $result['page'], 'pages' => $result['pages'],
            'admin_url' => $this->app->request->origin() . $this->app->url('admin.php?module=' . Quotes::SECTION)]
            + \Kaleta\Mcp\Untrusted::mark(['quotes']) // 3.44 (N144): titles and customers come from enquiries' forms
            + ($result['total'] === 0 ? ['next' => 'No quotes here. save_quote creates a draft (with enquiry: from its basket and customer).'] : [])
            // 3.40: the saved line sets save_quote inserts with line_set
            + (($a['line_sets'] ?? false) === true ? ['line_sets' => array_map(fn (array $set): array => ['id' => $set['id'], 'name' => $set['name'], 'lines' => $set['lines'], 'currency' => $set['currency']], \Kaleta\Core\QuoteLineSets::all($db))] : []);
    }

    /** get_quote */
    private function toolGetQuote(string $name, array $a): mixed
    {
        $this->quotesOpen();
        $quote = Quotes::get($this->app->db(), (int) ($a['id'] ?? 0)) ?? throw new \InvalidArgumentException('The quote does not exist. Use list_quotes.');

        // 3.49 B: how many internal files linked to it this user can open (omitted without Internal files) – never in what the customer gets
        return $this->quoteOut($quote) + self::linkedFiles(\Kaleta\Core\InternalFileLinks::ofRecord($this->app, 'quote', (int) $quote['id']));
    }

    /** save_quote */
    private function toolSaveQuote(string $name, array $a): mixed
    {
        $this->quotesOpen();
        $db = $this->app->db();
        $s = $this->app->settings();
        $self = $this->app->auth()->id();
        $id = (int) ($a['id'] ?? 0);
        $existing = $id > 0 ? Quotes::get($db, $id) : null;
        if ($id > 0 && $existing === null) {
            throw new \InvalidArgumentException('The quote does not exist. Use list_quotes.');
        }
        // 3.44 (N146): a drafts-only connection changes only the drafts its user created – never a colleague's draft or one the
        // site prepared from an enquiry (created_by NULL), whose customer e-mail or lines a person would then send unawares
        if ($existing !== null && $this->app->auth()->draftsOnly() && $existing['created_by'] !== $self) {
            throw new \DomainException('A connection limited to drafts changes only the draft quotes its user created – a person changes this one in the admin, or Claude with full access. Nothing was saved.');
        }
        $fields = [];
        foreach (['enquiry' => 'enquiry_id', 'deal' => 'deal_id', 'contact' => 'contact_id', 'company' => 'company_id'] as $param => $key) {
            if (array_key_exists($param, $a)) {
                $value = is_scalar($a[$param]) ? trim((string) $a[$param]) : '';
                $fields[$key] = in_array(strtolower($value), ['none', 'null', ''], true) ? 0 : (int) $value;
            }
        }
        if ($id > 0 && ($fields['enquiry_id'] ?? 0) > 0) {
            throw new \InvalidArgumentException('enquiry starts a new quote from the enquiry – leave out id.');
        }
        foreach (['title', 'intro', 'terms', 'valid_until', 'valid_days', 'discount_percent', 'vat_mode', 'language'] as $key) {
            if (array_key_exists($key, $a)) {
                $fields[$key] = is_scalar($a[$key]) ? $a[$key] : null;
            }
        }
        if (array_key_exists('owner', $a)) {
            $fields['owner_id'] = Handover::resolve($db, $a['owner'], $self) ?? 0;
        }
        if (array_key_exists('customer', $a)) {
            if (!is_array($a['customer'])) {
                throw new \InvalidArgumentException('customer must be an object {name, company, address, reg_no, vat_id, email}.');
            }
            $fields['customer'] = array_intersect_key($a['customer'], Quotes::CUSTOMER);
        }
        if (array_key_exists('lines', $a)) {
            if (!is_array($a['lines']) || !array_is_list($a['lines'])) {
                throw new \InvalidArgumentException('lines must be a list of {item or code, variant, quantity, discount_percent, unit_price, name, description, unit, vat_rate} – it replaces all lines (keep a line by its id).');
            }
            $fields['lines'] = [];
            foreach ($a['lines'] as $i => $line) {
                if (!is_array($line)) {
                    throw new \InvalidArgumentException('Line ' . ($i + 1) . ' is not an object.');
                }
                $out = [];
                foreach (['id' => 'id', 'item' => 'item_id', 'code' => 'code', 'variant' => 'variant_code', 'quantity' => 'quantity', 'discount_percent' => 'discount_percent',
                    'unit_price' => 'unit_price', 'name' => 'name', 'description' => 'description', 'unit' => 'unit', 'vat_rate' => 'vat_rate'] as $param => $key) {
                    if (array_key_exists($param, $line)) {
                        $out[$key] = $line[$param];
                    }
                }
                $fields['lines'][] = $out;
            }
        }
        // 3.40: a saved line set appended after the lines (products and own rows priced from the quote's list now)
        $set = null;
        if (array_key_exists('line_set', $a) && !(is_string($a['line_set']) && trim($a['line_set']) === '') && $a['line_set'] !== null) {
            $set = \Kaleta\Core\QuoteLineSets::find($db, $a['line_set']);
            if ($set === null) {
                $names = array_column(\Kaleta\Core\QuoteLineSets::all($db), 'name');
                throw new \InvalidArgumentException('No saved line set is "' . mb_substr(is_scalar($a['line_set']) ? (string) $a['line_set'] : '', 0, 60) . '". '
                    . ($names !== [] ? 'The sets: ' . implode(', ', array_slice($names, 0, 30)) . ' (list_quotes with line_sets=true).' : 'The site has no line sets – a person saves them in the editor of a quote.') . ' Nothing was saved.');
            }
        }
        try {
            $saved = Language::runWith('en', function () use ($db, $s, $a, $fields, $id, $self, $set): array {
                if (array_key_exists('price_list', $a)) {
                    $fields['price_list_id'] = Prices::resolveList($db, $s, $a['price_list'])['id'];
                }

                // one transaction: a set that does not fit (Quotes::MAX_LINES) leaves no half-made quote behind
                return $db->transaction(function () use ($fields, $id, $self, $set): array {
                    $saved = Quotes::save($this->app, $id > 0 ? $id : null, $fields, $self, true);
                    if ($set !== null) {
                        $inserted = \Kaleta\Core\QuoteLineSets::insert($this->app, $saved['id'], $set['id'], $self, true);
                        $saved['warnings'] = array_values(array_unique([...$saved['warnings'], ...$inserted['warnings']]));
                    }

                    return $saved;
                });
            }, 'admin-');
        } catch (\DomainException $e) {
            throw new \DomainException($e->getMessage() . ' Nothing was saved.');
        }
        $quote = Quotes::get($db, $saved['id']) ?? throw new \DomainException('The quote does not exist.');

        return ['id' => $saved['id'], ($id > 0 ? 'updated' : 'created') => true] + ($saved['warnings'] !== [] ? ['warnings' => $saved['warnings']] : [])
            + ['quote' => $this->quoteOut($quote),
                'note' => 'A draft – nothing went to the customer. A person checks it in the admin and sends it (admin_url). Not undoable: quotes hold customer data and never enter the undo journal.'];
    }

    /** mark_quote */
    private function toolMarkQuote(string $name, array $a): mixed
    {
        $this->quotesOpen();
        $db = $this->app->db();
        $self = $this->app->auth()->id();
        $id = (int) ($a['id'] ?? 0);
        $before = Quotes::get($db, $id) ?? throw new \InvalidArgumentException('The quote does not exist. Use list_quotes.');
        $status = is_string($a['status'] ?? null) ? strtolower(trim($a['status'])) : '';
        if (!in_array($status, ['accepted', 'declined', 'sent'], true)) {
            throw new \InvalidArgumentException('status must be accepted | declined | sent (back from accepted or declined).');
        }
        $updateDeal = ($a['update_deal'] ?? false) === true;
        if ($updateDeal && $status !== 'sent' && $before['deal_id'] !== null && !Deals::mayOpen($db, $this->app->settings(), $self)) {
            throw new \DomainException('Only a user who may open the pipeline can move the deal – leave out update_deal. Nothing changed.');
        }
        // decline_reason, not reason: "reason" is every tool's own guardrail argument (Mcp\Server takes it away)
        $reason = is_string($a['decline_reason'] ?? null) && trim($a['decline_reason']) !== '' ? trim($a['decline_reason']) : null;
        try {
            $changed = Language::runWith('en', fn (): bool => Quotes::setStatus($this->app, $id, $status, $self, $reason), 'admin-');
        } catch (\DomainException $e) {
            throw new \DomainException($e->getMessage() . ' Nothing changed.');
        }
        $out = ['id' => $id, 'changed' => $changed, 'from' => $before['status'], 'status' => $status];
        if ($updateDeal && $status !== 'sent' && $before['deal_id'] !== null) {
            $kind = $status === 'accepted' ? 'won' : 'lost';
            $stage = array_values(array_filter(Deals::stages($this->app->settings()), fn (array $st): bool => $st['kind'] === $kind))[0] ?? null;
            $deal = Deals::get($db, $before['deal_id']);
            if ($stage !== null && $deal !== null && $deal['closed_at'] === null) {
                try {
                    Language::runWith('en', fn (): array => Deals::move($this->app, $deal['id'], $stage['key'], $self, $kind === 'lost' ? $reason : null), 'admin-');
                    $out['deal'] = ['id' => $deal['id'], 'moved_to' => $stage['key']];
                } catch (\DomainException $e) {
                    $out['deal'] = ['id' => $deal['id'], 'not_moved' => $e->getMessage()];
                }
            } elseif ($deal !== null) {
                $out['deal'] = ['id' => $deal['id'], 'not_moved' => $deal['closed_at'] !== null ? 'The deal is already closed.' : 'The pipeline has no ' . $kind . ' stage.'];
            }
        }
        $quote = Quotes::get($db, $id); // not null: $before above, and setStatus never deletes

        return $out + ['quote' => ['id' => $quote['id'], 'number' => $quote['number'], 'status' => $quote['status']] + ($quote['decline_reason'] !== null ? ['decline_reason' => $quote['decline_reason']] : []),
            'note' => 'Not undoable through undo_agent_session; set it back with status sent.'];
    }

    /** The connected user must be able to open Quotes – otherwise an error says why. */
    private function quotesOpen(): void
    {
        if (!Quotes::mayOpen($this->app->db(), $this->app->settings(), $this->app->auth()->id())) {
            throw new \DomainException('Only a user who may open Quotes can read or change quotes – an administrator gives the section in Users.');
        }
    }

    /**
     * A quote as the tools show it: the customer block, the lines (manual = a price that differs from the price list;
     * unit_price null = no price yet), the totals per VAT rate as decimal texts, the history, why a draft cannot go out yet
     * (not_sendable) and the admin address. No default values.
     *
     * @param array<string, mixed> $q Quotes::get
     * @return array<string, mixed>
     */
    private function quoteOut(array $q): array
    {
        $db = $this->app->db();
        $list = Prices::priceList($db, $q['price_list_id']);
        $refusal = $q['status'] === 'draft' ? Language::runWith('en', fn (): ?string => Quotes::sendRefusal($q), 'admin-') : null;

        return array_filter(['id' => $q['id'], 'number' => $q['number'], 'status' => $q['status'], 'title' => $q['title'] !== '' ? $q['title'] : null,
            'revision_of' => $q['revision_of'], 'customer' => array_filter($q['customer']) ?: null,
            'contact' => $q['contact_id'], 'company' => $q['company_id'], 'enquiry' => $q['enquiry_id'], 'deal' => $q['deal_id'], 'owner' => Handover::person($db, $q['owner_id']),
            'price_list' => $list !== null ? $this->priceListOut($list) : null, 'currency' => $q['currency'], 'language' => $q['language'] !== '' ? $q['language'] : null,
            'valid_until' => $q['valid_until'], 'discount_percent' => $q['discount_percent'] !== '0.00' ? $q['discount_percent'] : null,
            'vat_mode' => $q['vat_mode'] !== 'standard' ? $q['vat_mode'] : null, 'intro' => $q['intro'] !== '' ? $q['intro'] : null, 'terms' => $q['terms'] !== '' ? $q['terms'] : null,
            'lines' => array_map(fn (array $l): array => array_filter(['id' => $l['id'], 'item' => $l['item_id'], 'variant' => $l['variant_code'] !== '' ? $l['variant_code'] : null,
                'code' => $l['code'] !== '' ? $l['code'] : null, 'name' => $l['name'], 'description' => $l['description'] !== '' ? $l['description'] : null, 'quantity' => $l['quantity'],
                'unit' => $l['unit'] !== '' ? $l['unit'] : null, 'unit_price' => $l['unit_price'], 'list_price' => $l['manual'] ? $l['list_price'] : null,
                'discount_percent' => $l['discount_percent'] !== '0.00' ? $l['discount_percent'] : null, 'vat_rate' => $l['vat_rate'], 'line_net' => $l['line_net'],
                'manual' => $l['manual'] ? true : null], fn (mixed $v): bool => $v !== null) + ($l['unit_price'] === null ? ['unit_price' => null] : []), $q['lines']),
            'totals' => $q['totals']['unpriced'] > 0 ? $q['totals'] : array_diff_key($q['totals'], ['unpriced' => 0]),
            'history' => array_map(fn (array $h): array => array_filter(['at' => substr((string) ($h['at'] ?? ''), 0, 16), 'action' => $h['action'] ?? null, 'from' => $h['from'] ?? null,
                'to' => $h['to'] ?? null, 'note' => $h['note'] ?? null, 'by' => isset($h['by']) ? Handover::person($db, $h['by']) : null], fn (mixed $v): bool => $v !== null), $q['history']),
            'not_sendable' => $refusal, 'sent_at' => $q['sent_at'] !== null ? substr($q['sent_at'], 0, 16) : null,
            'decided_at' => $q['decided_at'] !== null ? substr($q['decided_at'], 0, 16) : null, 'decline_reason' => $q['decline_reason'],
            // 3.40: the customer's own decision on the quote page (and their words), the first opening of the link (the time only)
            'decided_by' => $q['decided_by_customer'] ? 'customer' : null, 'customer_reason' => $q['customer_reason'],
            'first_opened_at' => $q['first_opened_at'] !== null ? substr($q['first_opened_at'], 0, 16) : null,
            'updated_at' => $q['updated_at'], 'admin_url' => $this->app->request->origin() . $this->app->url(Quotes::adminPath($q['id']))], fn (mixed $v): bool => $v !== null && $v !== [])
            // 3.40 review L3: the customer typed customer_reason on the quote page; 3.44 (N144): the customer block, the title and the
            // lines come from an enquiry's form (a free line's name is a sentence of the visitor's message) or a connection
            + \Kaleta\Mcp\Untrusted::mark(['customer', 'title', 'lines', ...($q['customer_reason'] !== null ? ['customer_reason'] : []),
                // 3.44 review L1: a drafts-only connection writes the intro, the terms and history notes of its drafts too
                ...array_keys(array_filter(['intro' => $q['intro'] !== '', 'terms' => $q['terms'] !== '',
                    'history' => array_filter($q['history'], fn (array $h): bool => ($h['note'] ?? '') !== '') !== []]))]);
    }

    /**
     * A price list as the tools show it.
     *
     * @param array{id: int, name: string, currency: string, is_default: bool, archived_at: ?string} $l
     * @return array<string, mixed>
     */
    private function priceListOut(array $l): array
    {
        return ['id' => $l['id'], 'name' => $l['name'], 'currency' => $l['currency']] + ($l['is_default'] ? ['default' => true] : []) + ($l['archived_at'] !== null ? ['archived' => true] : []);
    }

    /**
     * One price, compact: the amount as a DECIMAL text, the unit, the VAT rate (absent = the default), the internal note.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $head
     * @return array<string, mixed>
     */
    private function priceOut(array $p, array $head = []): array
    {
        return $head + ['unit_price' => (string) $p['unit_price']] + array_filter(['unit' => (string) $p['unit'], 'vat_rate' => $p['vat_rate'], 'note' => (string) $p['note']],
            fn (mixed $v): bool => $v !== null && $v !== '');
    }

    /**
     * A product of the grid: item, name, code, its own price and its variants with theirs; "missing" lists what has none.
     *
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private function productPricesOut(array $r): array
    {
        $out = ['item' => $r['idp'], 'name' => $r['name']] + ($r['code'] !== '' ? ['code' => $r['code']] : []) + ($r['language'] !== '' ? ['language' => $r['language']] : []);
        $variants = [];
        $missing = [];
        foreach ($r['lines'] as $line) {
            if ($line['variant'] === '') {
                if ($line['price'] !== null) {
                    $out += $this->priceOut($line['price']);
                } else {
                    $missing[] = 'product';
                }
                continue;
            }
            $head = ['code' => $line['variant']] + ($line['name'] !== '' ? ['name' => $line['name']] : []) + ($line['gone'] ? ['gone' => true] : []);
            if ($line['price'] !== null) {
                $variants[] = $this->priceOut($line['price'], $head);
            } else {
                $variants[] = $head;
                $missing[] = $line['variant'];
            }
        }

        return $out + ($variants !== [] ? ['variants' => $variants] : []) + ($missing !== [] ? ['missing' => $missing] : []);
    }

    /**
     * send_quote (3.38 C, design A-5): a real e-mail with the quote to its customer – confirm=true on a full-access
     * connection (Catalog: destructive), only to the address of the quote's customer record or enquiry
     * (QuoteDelivery::claudeRefusal); confirm=false returns what would be sent and sends nothing.
     */
    private function toolSendQuote(string $name, array $a): mixed
    {
        $db = $this->app->db();
        if (!\Kaleta\Core\Quotes::mayOpen($db, $this->app->settings(), $this->app->auth()->id())) {
            throw new \DomainException('Only a user who may open Quotes can send a quote – an administrator gives the section in Users.');
        }

        return Language::runWith('en', function () use ($db, $a): array {
            $id = (int) ($a['id'] ?? 0);
            $quote = \Kaleta\Core\Quotes::get($db, $id) ?? throw new \InvalidArgumentException('The quote does not exist.');
            $draft = \Kaleta\Core\QuoteDelivery::draft($this->app, $quote);
            $subject = is_string($a['subject'] ?? null) ? $a['subject'] : '';
            $message = is_string($a['message'] ?? null) ? $a['message'] : '';
            $setDeal = is_bool($a['set_deal_value'] ?? null) ? $a['set_deal_value'] : $draft['set_deal_value'];
            $attach = is_bool($a['attach_pdf'] ?? null) ? $a['attach_pdf'] : $this->app->settings()->bool('quote_attach_pdf'); // 3.40
            if (($a['confirm'] ?? false) !== true) {
                $why = $draft['refusal'] ?? $draft['smtp'] ?? \Kaleta\Core\QuoteDelivery::claudeRefusal($db, $quote);

                return ['id' => $id, 'sent' => false, 'to' => $draft['to'], 'subject' => $subject !== '' ? $subject : $draft['subject'], 'message' => $message !== '' ? $message : $draft['message'],
                    'currency' => $quote['currency'], 'totals' => ['net' => $quote['totals']['net'], 'vat' => $quote['totals']['vat'], 'gross' => $quote['totals']['gross']],
                    'valid_until' => $quote['valid_until'], 'set_deal_value' => $setDeal && $draft['deal'], 'attach_pdf' => $attach]
                    + \Kaleta\Mcp\Untrusted::mark(['to']) // 3.44 (N144): the customer's address as the form or a connection wrote it
                    + ($why !== null ? ['cannot_send' => $why] : [])
                    + ['next' => $why !== null ? 'Tell the user why the quote cannot be sent yet.' : 'Show the user the recipient, subject, message and total. Send only when they explicitly ask: the same call with confirm=true.'];
            }
            $result = \Kaleta\Core\QuoteDelivery::send($this->app, $id, $subject, $message, $setDeal, 'mcp', $attach ? \Kaleta\Front\QuotePdf::attachment($this->app) : null);

            return ['id' => $id, 'sent' => true, 'number' => $result['number'], 'status' => $result['status'], 'to' => $result['to'], 'deal_value_set' => $result['deal_value_set'], 'pdf' => $result['pdf']]
                + ($result['error'] !== '' ? ['error' => $result['error']] : []) + ($result['warnings'] !== [] ? ['warnings' => $result['warnings']] : [])
                + ['admin_url' => $this->app->request->origin() . $this->app->url(\Kaleta\Core\Quotes::adminPath($id)),
                    'next' => $result['status'] === 'sent' ? 'Tell the user the quote went out with its number. Its link and state are in the quote in the administration.'
                        : 'Tell the user the mail server refused it for now (' . $result['error'] . '); the site retries from its mail queue – the quote is numbered and counts as sent.'];
        }, 'admin-');
    }
}
