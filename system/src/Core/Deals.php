<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * The lean pipeline (3.31, stage 6 of the staged CRM path; tables ka_deals and ka_deal_stage_history, migration 0117):
 * enquiries and customers become deals that move New → Qualified → Proposal → Won / Lost. One pipeline only; its stages
 * are the setting pipeline_stages (stages(): key, label, kind open | won | lost – the default labels are translated in the
 * UI language, a custom label is shown as it was typed). The CRM is core – no extension, no switch; the admin section is
 * SECTION (Admin\Modules\Pipeline, in the Workspace group). The public site never reads deals.
 *
 *  - A deal names its contact, company, responsible person (owner_id – responsibility only, never an access limit), the
 *    enquiry it came from (source_enquiry_id; one OPEN deal per enquiry, createFromEnquiry()), an expected close day and a
 *    value: a number with a currency from CURRENCIES (no products, price maths, probabilities or forecasts).
 *  - move() records every move in ka_deal_stage_history; won and lost close the deal (closed_at), lost needs a reason from
 *    LOST_REASONS and takes an optional note; moving a closed deal to an open stage reopens it (closed_at and the reason
 *    are cleared).
 *  - summary(): counts per stage, the open count, won and lost this month; values only as sums per currency – for the
 *    pipeline screen and MCP pipeline_summary, never for a report (monthCounts() feeds the monthly report: counts only).
 *  - Activity: a created or moved deal is activity of its contact (last_activity_at, so contacts_months counts it) and an
 *    entry of the contact's and company's timeline (timeline()).
 *  - Retention (D-W6): an enquiry that is the source of a deal, or of a customer with a deal, is kept while the deal is
 *    open and for the enquiries' retention after it closed (heldEnquiries(), called by Enquiries::deleteExpired through
 *    Contacts::heldByDeals); a contact with an open deal is never anonymised (Contacts::hasOpenDeal). Erasing or
 *    anonymising a contact keeps its deals without the person (unlinkContacts()); the team's comments on them follow the
 *    rule of the comments on the contact – erased: they go; anonymised: who and when stay, the text goes.
 *  - Notifications: a new responsible person gets the bell (kind "assigned", target "deal:<id>") and the e-mail of
 *    Core\Assignment – the deal named by its number only. My work lists a person's open deals (forOwner()).
 *  - The change log gets a row for create, save, move and delete (module SECTION). Deals are never journaled for undo
 *    (AgentJournal::PERSONAL_TABLES): they point to people.
 *
 * Messages of \DomainException are translated (t()); MCP calls them inside Language::runWith('en').
 */
final class Deals
{
    /** The admin section (Module::IDENT of Admin\Modules\Pipeline) and the permission row in ka_uzivatele_prava. */
    public const string SECTION = 'pipeline';

    /** The kinds of a stage: open, or one that closes a deal. */
    public const array KINDS = ['open', 'won', 'lost'];

    /** The stages of a new site (pipeline_stages = ''): key => [English label (t() when shown), kind]. */
    public const array DEFAULT_STAGES = ['new' => ['New', 'open'], 'qualified' => ['Qualified', 'open'], 'proposal' => ['Proposal', 'open'],
        'won' => ['Won', 'won'], 'lost' => ['Lost', 'lost']];

    /** Why a deal was lost (ka_deals.lost_reason) => the English label (t() in the admin). */
    public const array LOST_REASONS = ['price' => 'Price too high', 'competitor' => 'Chose a competitor', 'timing' => 'Bad timing', 'no_response' => 'No response',
        'not_a_fit' => 'Not a fit', 'other' => 'Other reason'];

    /** The currencies a value may have (ISO 4217): the EU and its neighbours first, then the common world ones. */
    public const array CURRENCIES = ['EUR', 'CZK', 'PLN', 'HUF', 'RON', 'BGN', 'SEK', 'DKK', 'NOK', 'ISK', 'CHF', 'GBP', 'UAH', 'RSD', 'TRY', 'USD', 'CAD', 'AUD',
        'NZD', 'JPY', 'CNY', 'INR', 'SGD', 'HKD', 'KRW', 'BRL', 'MXN', 'ZAR', 'ILS', 'AED', 'SAR'];

    /** The fewest and most stages; the longest stage key and label. */
    public const int MIN_STAGES = 3;
    public const int MAX_STAGES = 12;
    public const int KEY_MAX = 20;
    public const int LABEL_MAX = 40;

    /** The longest title and lost note. */
    public const int TITLE_MAX = 200;
    public const int NOTE_MAX = 500;

    /** The highest value DECIMAL(12,2) holds. */
    public const float VALUE_MAX = 9999999999.99;

    /** Deals per page of a list. */
    public const int PAGE = 50;

    /** The statuses list() filters by: open (not closed), closed (won or lost), won, lost, all. */
    public const array STATUSES = ['open', 'closed', 'won', 'lost', 'all'];

    /* ---------- stages ---------- */

    /**
     * The stages of the pipeline in their order: key, label (a default one translated in the current language, a custom
     * one as typed), kind (open | won | lost) and custom (whether the label was typed by someone). A damaged setting falls
     * back to the default stages.
     *
     * @return list<array{key: string, label: string, kind: string, custom: bool}>
     */
    public static function stages(Settings $s): array
    {
        return self::parseStages($s->get('pipeline_stages'));
    }

    /**
     * The stages from the stored JSON ('' or damaged = the defaults). Pure apart from the dictionaries.
     *
     * @return list<array{key: string, label: string, kind: string, custom: bool}>
     */
    public static function parseStages(string $json): array
    {
        $stored = $json !== '' ? json_decode($json, true) : null;
        $out = [];
        if (is_array($stored)) {
            try {
                foreach (self::cleanStages($stored) as $stage) {
                    $out[] = $stage + ['custom' => $stage['label'] !== ''];
                }
            } catch (\DomainException) {
                $out = [];
            }
        }
        if ($out === []) {
            foreach (self::DEFAULT_STAGES as $key => [, $kind]) {
                $out[] = ['key' => $key, 'label' => '', 'kind' => $kind, 'custom' => false];
            }
        }

        return array_map(fn (array $st): array => ['key' => $st['key'], 'label' => $st['label'] !== '' ? $st['label'] : t(self::DEFAULT_STAGES[$st['key']][0] ?? $st['key']),
            'kind' => $st['kind'], 'custom' => $st['custom']], $out);
    }

    /**
     * The stage of this key, or null.
     *
     * @return array{key: string, label: string, kind: string, custom: bool}|null
     */
    public static function stage(Settings $s, string $key): ?array
    {
        foreach (self::stages($s) as $stage) {
            if ($stage['key'] === $key) {
                return $stage;
            }
        }

        return null;
    }

    /** The key of the first open stage – where a new deal starts. */
    public static function firstStage(Settings $s): string
    {
        foreach (self::stages($s) as $stage) {
            if ($stage['kind'] === 'open') {
                return $stage['key'];
            }
        }

        return 'new';
    }

    /**
     * Saves the stages of the pipeline (the admin's stage editor): a list of {key, label, kind} in their order. A key is
     * kept as it is (lower case a–z, 0–9, _); a new stage without a key gets one from its label. At least MIN_STAGES and at
     * most MAX_STAGES, at least one open stage, exactly one won and at least one lost. A default stage whose label is left
     * empty (or is its translated default) keeps the translated label; any other label is stored as typed. A stage that
     * still has deals cannot be removed, nor can its kind change (3.31.1: open, closed or not – a won deal must not become
     * open or lost by an edit of the stages; its label and its place may change) – unless every deal in it already fits the
     * new kind (dealsFitKind), which repairs a stage whose kind was changed under 3.31.0. Writes the change log.
     *
     * @param list<array<string, mixed>> $stages
     * @throws \DomainException with a translated reason; nothing is saved
     */
    public static function saveStages(App $app, array $stages): void
    {
        $clean = self::cleanStages($stages, true);
        $current = self::stages($app->settings());
        $removed = array_diff(array_column($current, 'key'), array_column($clean, 'key'));
        if ($removed !== []) {
            try {
                $used = $app->db()->value('SELECT stage FROM {deals} WHERE stage IN (' . implode(',', array_fill(0, count($removed), '?')) . ') LIMIT 1', array_values($removed));
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e);
                $used = null;
            }
            if ($used !== null) {
                throw new \DomainException(t('The stage “%s” still has deals – move them to another stage first.', (string) $used));
            }
        }
        $rekinded = self::kindChanges($current, $clean);
        if ($rekinded !== []) {
            $counts = [];
            try {
                foreach ($app->db()->all('SELECT stage, COUNT(*) AS n, SUM(closed_at IS NULL) AS open_n, SUM(closed_at IS NOT NULL AND lost_reason IS NULL) AS won_n,'
                    . ' SUM(closed_at IS NOT NULL AND lost_reason IS NOT NULL) AS lost_n FROM {deals} WHERE stage IN (' . implode(',', array_fill(0, count($rekinded), '?')) . ') GROUP BY stage', $rekinded) as $row) {
                    $counts[(string) $row['stage']] = ['n' => (int) $row['n'], 'open' => (int) $row['open_n'], 'won' => (int) $row['won_n'], 'lost' => (int) $row['lost_n']];
                }
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e);
                $counts = [];
            }
            $labels = array_column($current, 'label', 'key');
            $kinds = array_column($clean, 'kind', 'key');
            foreach ($rekinded as $key) {
                if (isset($counts[$key]) && !self::dealsFitKind($counts[$key], $kinds[$key])) {
                    throw new \DomainException(t('The kind of the stage “%s” cannot change while deals are in it (%s) – move them to another stage first. It can change only when all its deals already fit the new kind (all open, all won or all lost).',
                        $labels[$key] ?? $key, format_count($counts[$key]['n'])));
                }
            }
        }
        $isDefault = array_keys(self::DEFAULT_STAGES) === array_column($clean, 'key') && array_column(self::DEFAULT_STAGES, 1) === array_column($clean, 'kind')
            && array_filter(array_column($clean, 'label')) === [];
        $app->settings()->set('pipeline_stages', $isDefault ? '' : (string) json_encode($clean, JSON_UNESCAPED_UNICODE));
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'stages', implode(', ', array_column($clean, 'key')));
    }

    /**
     * Whether every deal of a stage already fits a kind (review of 3.31.1), from the counts of the stage's deals: open = not
     * closed (closed_at NULL), won = closed without a lost reason, lost = closed with a lost reason. A stage whose kind was
     * changed under 3.31.0 (a won deal in a stage that became lost or open…) can so get its right kind back. Pure.
     *
     * @param array{n: int, open: int, won: int, lost: int} $counts
     */
    public static function dealsFitKind(array $counts, string $kind): bool
    {
        return match ($kind) {
            'open' => $counts['open'] === $counts['n'],
            'won' => $counts['won'] === $counts['n'],
            'lost' => $counts['lost'] === $counts['n'],
            default => false,
        };
    }

    /**
     * The keys of the stages that stay but get another kind (3.31.1), in the order of $current. Pure.
     *
     * @param list<array{key: string, kind: string}> $current
     * @param list<array{key: string, kind: string}> $new
     * @return list<string>
     */
    public static function kindChanges(array $current, array $new): array
    {
        $kinds = array_column($new, 'kind', 'key');
        $out = [];
        foreach ($current as $st) {
            if (isset($kinds[$st['key']]) && $kinds[$st['key']] !== $st['kind']) {
                $out[] = $st['key'];
            }
        }

        return $out;
    }

    /**
     * The checked stages: key, label ('' = the translated default of a default key), kind. $fromForm: a missing key is made
     * from the label and a label equal to the translated default is stored empty.
     *
     * @param array<mixed> $stages
     * @return list<array{key: string, label: string, kind: string}>
     * @throws \DomainException
     */
    private static function cleanStages(array $stages, bool $fromForm = false): array
    {
        $out = [];
        $keys = [];
        foreach (array_values($stages) as $stage) {
            if (!is_array($stage)) {
                continue;
            }
            $label = self::line($stage['label'] ?? '', self::LABEL_MAX);
            $key = is_scalar($stage['key'] ?? null) ? strtolower(trim((string) $stage['key'])) : '';
            if ($key === '' && $fromForm) {
                $key = substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', slugify($label)), '_'), 0, self::KEY_MAX);
            }
            if ($key === '' && $label === '') {
                continue; // an empty row of the form
            }
            if (preg_match('/^[a-z0-9_]{1,' . self::KEY_MAX . '}$/D', $key) !== 1) {
                throw new \DomainException(t('A stage needs a name.'));
            }
            if (isset($keys[$key])) {
                $key = substr($key, 0, self::KEY_MAX - 3) . '_' . count($out);
            }
            $kind = is_string($stage['kind'] ?? null) && in_array($stage['kind'], self::KINDS, true) ? $stage['kind'] : 'open';
            if (isset(self::DEFAULT_STAGES[$key]) && ($label === t(self::DEFAULT_STAGES[$key][0]) || $label === self::DEFAULT_STAGES[$key][0])) {
                $label = '';
            }
            if ($label === '' && !isset(self::DEFAULT_STAGES[$key])) {
                throw new \DomainException(t('A stage needs a name.'));
            }
            $keys[$key] = true;
            $out[] = ['key' => $key, 'label' => $label, 'kind' => $kind];
        }
        $kinds = array_count_values(array_column($out, 'kind'));
        if (count($out) < self::MIN_STAGES || count($out) > self::MAX_STAGES) {
            throw new \DomainException(t('The pipeline needs %d to %d stages.', self::MIN_STAGES, self::MAX_STAGES));
        }
        if (($kinds['open'] ?? 0) < 1 || ($kinds['won'] ?? 0) !== 1 || ($kinds['lost'] ?? 0) < 1) {
            throw new \DomainException(t('The pipeline needs at least one open stage, exactly one won stage and at least one lost stage.'));
        }

        return $out;
    }

    /* ---------- money ---------- */

    /**
     * 3.32 (U29): the currency of a country (ISO 3166 alpha-2 => a code of CURRENCIES) – for the automatic default currency.
     * Bulgaria pays in euro since 2026.
     */
    public const array COUNTRY_CURRENCIES = ['AT' => 'EUR', 'BE' => 'EUR', 'BG' => 'EUR', 'HR' => 'EUR', 'CY' => 'EUR', 'EE' => 'EUR', 'FI' => 'EUR', 'FR' => 'EUR',
        'DE' => 'EUR', 'GR' => 'EUR', 'IE' => 'EUR', 'IT' => 'EUR', 'LV' => 'EUR', 'LT' => 'EUR', 'LU' => 'EUR', 'MT' => 'EUR', 'NL' => 'EUR', 'PT' => 'EUR',
        'SK' => 'EUR', 'SI' => 'EUR', 'ES' => 'EUR', 'AD' => 'EUR', 'MC' => 'EUR', 'SM' => 'EUR', 'VA' => 'EUR', 'ME' => 'EUR', 'XK' => 'EUR',
        'CZ' => 'CZK', 'PL' => 'PLN', 'HU' => 'HUF', 'RO' => 'RON', 'SE' => 'SEK', 'DK' => 'DKK', 'NO' => 'NOK', 'IS' => 'ISK', 'CH' => 'CHF', 'LI' => 'CHF',
        'GB' => 'GBP', 'UA' => 'UAH', 'RS' => 'RSD', 'TR' => 'TRY', 'US' => 'USD', 'CA' => 'CAD', 'AU' => 'AUD', 'NZ' => 'NZD', 'JP' => 'JPY', 'CN' => 'CNY',
        'IN' => 'INR', 'SG' => 'SGD', 'HK' => 'HKD', 'KR' => 'KRW', 'BR' => 'BRL', 'MX' => 'MXN', 'ZA' => 'ZAR', 'IL' => 'ILS', 'AE' => 'AED', 'SA' => 'SAR'];

    /** 3.32 (U29): currencies shown by their sign in every admin language; other currencies by their code (CZK as "Kč" in Czech). */
    public const array CURRENCY_SIGNS = ['EUR' => '€', 'GBP' => '£', 'USD' => '$', 'JPY' => '¥', 'INR' => '₹'];

    /**
     * The currency a new deal takes when none is given (3.32, U29): the setting default_currency when it names one of
     * CURRENCIES; otherwise ('' = automatic) derived – the currency of the company's country (company_country), else the
     * currency most of the site's deals use (an existing site keeps what it has been using), else CZK on a Czech site and
     * EUR on any other (the rule of 3.31). The time zone is no evidence: the installer sets it from its language.
     */
    public static function defaultCurrency(Settings $s): string
    {
        $chosen = $s->get('default_currency');
        if (in_array($chosen, self::CURRENCIES, true)) {
            return $chosen;
        }

        return self::derivedCurrency($s);
    }

    /** The automatic default currency (default_currency = ''): company country → the deals' most used currency → site language. */
    public static function derivedCurrency(Settings $s): string
    {
        $country = strtoupper(trim($s->get('company_country')));
        if (isset(self::COUNTRY_CURRENCIES[$country])) {
            return self::COUNTRY_CURRENCIES[$country];
        }
        $used = self::mostUsedCurrency($s);
        if ($used !== '') {
            return $used;
        }

        return Language::defaults($s) === 'cs' ? 'CZK' : 'EUR';
    }

    /** The currency most of the site's deals carry (a tie goes to the latest deal's), '' when no deal has one. */
    public static function mostUsedCurrency(Settings $s): string
    {
        try {
            $code = $s->db()->value('SELECT currency FROM {deals} WHERE currency IN (' . implode(',', array_fill(0, count(self::CURRENCIES), '?')) . ')'
                . ' GROUP BY currency ORDER BY COUNT(*) DESC, MAX(id) DESC LIMIT 1', self::CURRENCIES);
        } catch (\Throwable) {
            return ''; // before migration 0117, or settings without a database (the unit tests)
        }

        return is_string($code) ? $code : '';
    }

    /**
     * How money reads in the current (admin) language (3.32, U29) – the one rule of formatValue() and of the board's totals
     * in image/admin.js (data-money): the decimal and thousands separators and, per currency, the text before and after
     * the number. English puts a sign or the code first ("£18,000", "CZK 18,000"); the other languages put it after the
     * number with a non-breaking space ("18 000 Kč", "18.000 €").
     *
     * @return array{decimal: string, thousands: string, affixes: array<string, array{0: string, 1: string}>}
     */
    public static function moneyFormat(): array
    {
        $language = Language::base(Language::code());
        [$decimal, $thousands] = match ($language) {
            'en', 'ar', 'he', 'ja', 'zh', 'ko' => ['.', ','],
            'de', 'es', 'it', 'nl', 'pt', 'da', 'id', 'tr', 'ro', 'hr', 'sl', 'el' => [',', '.'],
            default => [',', "\u{00A0}"],
        };
        $affixes = [];
        foreach (self::CURRENCIES as $code) {
            $sign = self::CURRENCY_SIGNS[$code] ?? ($code === 'CZK' && $language === 'cs' ? 'Kč' : $code);
            $affixes[$code] = $language === 'en'
                ? [isset(self::CURRENCY_SIGNS[$code]) ? $sign : $sign . "\u{00A0}", '']
                : ['', "\u{00A0}" . $sign];
        }

        return ['decimal' => $decimal, 'thousands' => $thousands, 'affixes' => $affixes];
    }

    /**
     * "18 000 Kč", "£18,000", "€1,250.50" – a value with its currency in the current language (3.32, U29): thousands
     * separated, ".00" left out, the sign or code placed as moneyFormat() says. MCP never uses it (values stay raw numbers).
     */
    public static function formatValue(float|string|null $value, ?string $currency): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $number = (float) $value;
        $format = self::moneyFormat();
        $whole = abs($number - round($number)) < 0.005;
        $text = number_format($number, $whole ? 0 : 2, $format['decimal'], $format['thousands']);
        $currency = (string) $currency;
        if ($currency === '') {
            return $text;
        }
        [$before, $after] = $format['affixes'][$currency] ?? ['', "\u{00A0}" . $currency];

        return $before . $text . $after;
    }

    /* ---------- deals ---------- */

    /**
     * One deal with the names of its contact and company, or null.
     *
     * @return array{id: int, title: string, contact_id: ?int, contact_name: ?string, contact_email: ?string, company_id: ?int, company_name: ?string, owner_id: ?int, stage: string, value: ?string, currency: ?string, source_enquiry_id: ?int, expected_close: ?string, closed_at: ?string, lost_reason: ?string, lost_note: string, created_by: ?int, created_at: string, updated_at: string}|null
     */
    public static function get(Db $db, int $id): ?array
    {
        try {
            $row = $id > 0 ? $db->one('SELECT d.*, c.name AS contact_name, c.email AS contact_email, co.name AS company_name FROM {deals} d LEFT JOIN {contacts} c ON c.id = d.contact_id'
                . ' LEFT JOIN {companies} co ON co.id = d.company_id WHERE d.id = ?', [$id]) : null;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null; // before migration 0117
        }

        return $row === null ? null : self::row($row);
    }

    /**
     * A page of deals. Filter keys: stage (a stage key), status (STATUSES; default open), owner (a user id; 'mine' with
     * $userId; 'none' or -1 = nobody; 0 / '' = anyone), contact (a contact id), company (a company id), search (a word in the
     * title, the contact's name or e-mail or the company's name), next ('none' = no open task about the deal, 3.44). Sorted: open ones by expected close (none last), then the
     * newest; closed ones by when they closed.
     *
     * @param array<string, mixed> $filter
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function list(App $app, array $filter = [], int $page = 1, int $perPage = self::PAGE, int $userId = 0): array
    {
        $db = $app->db();
        $perPage = max(1, min(500, $perPage));
        $where = [];
        $params = [];
        $status = is_string($filter['status'] ?? null) && in_array($filter['status'], self::STATUSES, true) ? $filter['status'] : 'open';
        if ($status === 'open') {
            $where[] = 'd.closed_at IS NULL';
        } elseif ($status === 'closed') {
            $where[] = 'd.closed_at IS NOT NULL';
        } elseif ($status === 'won' || $status === 'lost') {
            $keys = array_column(array_filter(self::stages($app->settings()), fn (array $st): bool => $st['kind'] === $status), 'key');
            $where[] = 'd.closed_at IS NOT NULL AND d.stage IN (' . implode(',', array_fill(0, count($keys), '?')) . ')';
            array_push($params, ...$keys);
        }
        if (is_string($filter['stage'] ?? null) && $filter['stage'] !== '') {
            $where[] = 'd.stage = ?';
            $params[] = $filter['stage'];
        }
        $owner = self::ownerFilter($filter['owner'] ?? 0, $userId);
        if ($owner > 0) {
            $where[] = 'd.owner_id = ?';
            $params[] = $owner;
        } elseif ($owner < 0) {
            $where[] = 'd.owner_id IS NULL';
        }
        foreach (['contact' => 'd.contact_id', 'company' => 'd.company_id'] as $key => $column) {
            if ((int) ($filter[$key] ?? 0) > 0) {
                $where[] = $column . ' = ?';
                $params[] = (int) $filter[$key];
            }
        }
        if (($filter['next'] ?? '') === 'none') {
            // 3.44: no next step – no open task about the deal (the key ix_tasks_target)
            $where[] = "NOT EXISTS (SELECT 1 FROM {tasks} t WHERE t.target = CONCAT('deal:', d.id) AND t.done_at IS NULL)";
        }
        $search = trim(is_scalar($filter['search'] ?? null) ? (string) $filter['search'] : '');
        if ($search !== '') {
            [$sql, $words] = Db::likeWords(['d.title', 'c.name', 'c.email', 'co.name'], $search);
            $where[] = $sql;
            array_push($params, ...$words);
        }
        $sql = ' FROM {deals} d LEFT JOIN {contacts} c ON c.id = d.contact_id LEFT JOIN {companies} co ON co.id = d.company_id' . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '');
        $order = $status === 'open' ? 'd.expected_close IS NULL, d.expected_close, d.id DESC' : ($status === 'all' ? 'd.closed_at IS NOT NULL, d.closed_at DESC, d.id DESC' : 'd.closed_at DESC, d.id DESC');
        try {
            $total = (int) $db->value('SELECT COUNT(*)' . $sql, $params);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = max(1, min($page, $pages));
            $rows = $db->all('SELECT d.*, c.name AS contact_name, c.email AS contact_email, co.name AS company_name' . $sql . ' ORDER BY ' . $order
                . ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1]; // before migration 0117
        }

        return ['rows' => array_map(self::row(...), $rows), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Creates a deal ($id null) or changes the given fields of one, and returns its id. Fields: title (required for a new
     * one), contact_id, company_id (a new deal with a contact and no company takes the contact's), owner_id (3.32: left out
     * of a new deal = its creator when they may open the pipeline; 0 = nobody), value (>= 0;
     * '' or null = none), currency (CURRENCIES; a value without one takes defaultCurrency()), expected_close (YYYY-MM-DD;
     * '' = none), source_enquiry_id (a new deal only), stage (a new deal only – an open stage; the first one by default; a
     * stage of an existing deal changes only through move()). The responsible person must be able to open the pipeline and
     * is notified. Writes the history (created), the change log, and the contact's activity.
     *
     * @param array<string, mixed> $fields
     * @throws \DomainException with a translated reason; nothing is saved
     */
    public static function save(App $app, ?int $id, array $fields, int $byUserId): int
    {
        $db = $app->db();
        $s = $app->settings();
        $deal = $id !== null ? (self::get($db, $id) ?? throw new \DomainException(t('The deal does not exist.'))) : null;
        $data = [];
        if ($deal === null || array_key_exists('title', $fields)) {
            $data['title'] = self::line($fields['title'] ?? '', self::TITLE_MAX);
            if ($data['title'] === '') {
                throw new \DomainException(t('Give the deal a title.'));
            }
        }
        if ($deal === null || array_key_exists('contact_id', $fields)) {
            $contactId = (int) (is_scalar($fields['contact_id'] ?? null) ? $fields['contact_id'] : 0);
            $contact = $contactId > 0 ? Contacts::find($db, $contactId) : null;
            if ($contactId > 0 && ($contact === null || $contact['anonymised_at'] !== null)) {
                throw new \DomainException(t('The contact does not exist.'));
            }
            $data['contact_id'] = $contact['id'] ?? null;
            if ($deal === null && !array_key_exists('company_id', $fields) && $contact !== null) {
                $data['company_id'] = $contact['company_id'];
            }
        }
        if (array_key_exists('company_id', $fields) || ($deal === null && !array_key_exists('company_id', $data))) {
            $companyId = (int) (is_scalar($fields['company_id'] ?? null) ? $fields['company_id'] : 0);
            if ($companyId > 0 && Contacts::findCompany($db, $companyId) === null) {
                throw new \DomainException(t('The company does not exist.'));
            }
            $data['company_id'] = $companyId > 0 ? $companyId : null;
        }
        if ($deal === null && !array_key_exists('owner_id', $fields)) {
            // 3.32 (R4): a new deal without a word about who is responsible gets its creator, when they may open the pipeline
            // (an explicit 0 / "none" still means nobody)
            $data['owner_id'] = $byUserId > 0 && self::mayOpen($db, $s, $byUserId) ? $byUserId : null;
        } elseif ($deal === null || array_key_exists('owner_id', $fields)) {
            $data['owner_id'] = self::owner($db, $s, $fields['owner_id'] ?? null, $deal['owner_id'] ?? null);
        }
        if ($deal === null || array_key_exists('value', $fields) || array_key_exists('currency', $fields)) {
            $value = array_key_exists('value', $fields) ? self::value($fields['value']) : ($deal['value'] ?? null);
            $currency = array_key_exists('currency', $fields) ? self::currency($fields['currency']) : ($deal['currency'] ?? null);
            $data['value'] = $value;
            $data['currency'] = $value === null ? ($currency !== '' ? $currency : null) : ($currency !== null && $currency !== '' ? $currency : self::defaultCurrency($s));
        }
        if ($deal === null || array_key_exists('expected_close', $fields)) {
            $data['expected_close'] = self::day($fields['expected_close'] ?? null);
        }
        if ($deal !== null && array_key_exists('stage', $fields) && is_scalar($fields['stage']) && (string) $fields['stage'] !== '' && (string) $fields['stage'] !== $deal['stage']) {
            throw new \DomainException(t('Move a deal to another stage with Move – it keeps the history.'));
        }
        $now = Clock::now();
        if ($deal === null) {
            $stage = is_scalar($fields['stage'] ?? null) && (string) $fields['stage'] !== '' ? (string) $fields['stage'] : self::firstStage($s);
            if ((self::stage($s, $stage)['kind'] ?? null) !== 'open') {
                throw new \DomainException(t('A new deal starts in an open stage.'));
            }
            $source = (int) (is_scalar($fields['source_enquiry_id'] ?? null) ? $fields['source_enquiry_id'] : 0);
            $id = $db->transaction(function (Db $db) use ($data, $stage, $source, $byUserId, $now): int {
                if ($source > 0) {
                    // 4.1.2: the second of two people creating it at once waits here for the first, then sees that deal
                    if ($db->value('SELECT 1 FROM {poptavky} WHERE idp = ? FOR UPDATE', [$source]) === null) {
                        throw new \DomainException(t('The enquiry does not exist.'));
                    }
                    self::refuseSecondOpen($db, $source);
                }
                $id = $db->insert('deals', $data + ['assigned_by' => $byUserId > 0 ? $byUserId : null, 'stage' => $stage, 'source_enquiry_id' => $source > 0 ? $source : null, 'closed_at' => null, 'lost_reason' => null, 'lost_note' => null,
                    'created_by' => $byUserId > 0 ? $byUserId : null, 'created_at' => $now, 'updated_at' => $now]);
                $db->insert('deal_stage_history', ['deal_id' => $id, 'from_stage' => null, 'to_stage' => $stage, 'at' => $now, 'user_id' => $byUserId > 0 ? $byUserId : null]);

                return $id;
            });
            \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'create', '#' . $id);
            Contacts::touch($db, (int) ($data['contact_id'] ?? 0), $now);
        } else {
            $data = array_filter($data, fn (mixed $v, string $k): bool => $v !== ($deal[$k] ?? null), ARRAY_FILTER_USE_BOTH);
            if ($data === []) {
                return $deal['id'];
            }
            if (array_key_exists('owner_id', $data)) {
                $data['assigned_by'] = $byUserId > 0 ? $byUserId : null; // 3.51 (N148): who changed the person, only when it changes
            }
            $db->update('deals', $data + ['updated_at' => $now], ['id' => $deal['id']]);
            \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'save', '#' . $deal['id']);
            if (array_key_exists('contact_id', $data)) {
                Contacts::touch($db, (int) $data['contact_id'], $now);
            }
            $id = $deal['id'];
        }
        if (($data['owner_id'] ?? null) !== null && $data['owner_id'] !== ($deal['owner_id'] ?? null)) {
            self::notifyOwner($app, $id, (int) $data['owner_id'], $byUserId);
        }

        return $id;
    }

    /**
     * Moves a deal to another stage and returns it: the move is recorded in the history; a won or lost stage closes the
     * deal (closed_at = now), a lost one needs a reason (LOST_REASONS) and takes an optional note; moving a closed deal to an
     * open stage reopens it (closed_at, the reason and the note are cleared) – 4.1.4: not while another deal of the same enquiry
     * is open, one enquiry has one open deal (save). The same stage changes nothing. The contact's
     * last activity moves; the change log names the stages.
     *
     * @return array<string, mixed> the deal as get() returns it
     * @throws \DomainException with a translated reason; nothing changes
     */
    public static function move(App $app, int $id, string $toStage, int $byUserId, ?string $lostReason = null, string $lostNote = ''): array
    {
        $db = $app->db();
        $deal = self::get($db, $id) ?? throw new \DomainException(t('The deal does not exist.'));
        $to = self::stage($app->settings(), $toStage) ?? throw new \DomainException(t('The pipeline has no stage “%s”.', mb_substr($toStage, 0, 40)));
        if ($to['key'] === $deal['stage']) {
            return $deal;
        }
        $reason = null;
        $note = null;
        if ($to['kind'] === 'lost') {
            $reason = is_string($lostReason) ? strtolower(trim($lostReason)) : '';
            if (!isset(self::LOST_REASONS[$reason])) {
                throw new \DomainException(t('Say why the deal was lost: %s.', implode(', ', array_keys(self::LOST_REASONS))));
            }
            $note = self::line($lostNote, self::NOTE_MAX);
            $note = $note !== '' ? $note : null;
        }
        $now = Clock::now();
        $from = $db->transaction(function (Db $db) use ($app, $deal, $to, $reason, $note, $now, $byUserId): ?string {
            $source = (int) ($deal['source_enquiry_id'] ?? 0);
            if ($to['kind'] === 'open' && $source > 0) {
                $db->value('SELECT 1 FROM {poptavky} WHERE idp = ? FOR UPDATE', [$source]); // in turn with save() and another reopening
            }
            // what the deal is now: somebody else may have moved it since it was read above
            $current = $db->one('SELECT stage, closed_at FROM {deals} WHERE id = ? FOR UPDATE', [$deal['id']]) ?? throw new \DomainException(t('The deal does not exist.'));
            if ($current['stage'] === $to['key']) {
                return null;
            }
            if ($to['kind'] === 'open' && $current['closed_at'] !== null && $source > 0) {
                self::refuseSecondOpen($db, $source);
            }
            $closedAt = $to['kind'] === 'open' ? null : ($current['closed_at'] !== null && (self::stage($app->settings(), $current['stage'])['kind'] ?? 'open') === $to['kind'] ? $current['closed_at'] : $now);
            $db->update('deals', ['stage' => $to['key'], 'closed_at' => $closedAt, 'lost_reason' => $reason, 'lost_note' => $note, 'updated_at' => $now], ['id' => $deal['id']]);
            $db->insert('deal_stage_history', ['deal_id' => $deal['id'], 'from_stage' => $current['stage'], 'to_stage' => $to['key'], 'at' => $now, 'user_id' => $byUserId > 0 ? $byUserId : null]);

            return $current['stage'];
        });
        if ($from !== null) { // null = a colleague made the same move a moment ago
            \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'move', '#' . $deal['id'] . ' ' . $from . ' → ' . $to['key']);
            Contacts::touch($db, (int) $deal['contact_id'], $now);
        }

        return self::get($db, $id) ?? $deal;
    }

    /**
     * What a deal from an enquiry starts with (3.32, U25/R4 – the prefilled "Create deal" form and createFromEnquiry): the
     * title from who and what (RecordTitle::enquiry – "Olivia Hart – We need 40 custom brackets…", never just the form's
     * topic), the enquiry's contact (null when it is not linked yet) and the contact's company, the responsible person – the
     * person handling the enquiry, else (R4) $byUserId, each only when they may open the pipeline – and the first open stage. No
     * value or close date: the person adds them. Null when the enquiry does not exist.
     *
     * @return array{title: string, contact_id: ?int, company_id: ?int, owner_id: ?int, stage: string}|null
     */
    public static function enquiryDefaults(App $app, int $idp, int $byUserId): ?array
    {
        $db = $app->db();
        $enquiry = $db->one('SELECT idp, formular, tema, zdroj, email, data, prirazeno, contact_id, anonymizovano FROM {poptavky} WHERE idp = ? AND '
            . EnquiryVisibility::visible($db, $app->settings(), $app->auth()->hasModule(Applications::SECTION)), [$idp]); // 3.34 second review N6
        if ($enquiry === null) {
            return null;
        }
        $contactId = $enquiry['contact_id'] !== null ? (int) $enquiry['contact_id'] : null;
        $contact = $contactId !== null ? Contacts::find($db, $contactId) : null;
        $owner = null;
        foreach ([(int) ($enquiry['prirazeno'] ?? 0), $byUserId] as $candidate) { // 3.32 (R4): the handler, else the creator
            if ($candidate > 0 && self::mayOpen($db, $app->settings(), $candidate)) {
                $owner = $candidate;
                break;
            }
        }

        return ['title' => self::line(RecordTitle::enquiry($enquiry), self::TITLE_MAX), 'contact_id' => $contact !== null && $contact['anonymised_at'] === null ? $contactId : null,
            'company_id' => isset($contact['company_id']) ? (int) $contact['company_id'] : null, 'owner_id' => $owner, 'stage' => self::firstStage($app->settings())];
    }

    /**
     * A deal from an enquiry ("Create deal" on an enquiry, MCP save_deal with enquiry): the title from who and what (3.32,
     * enquiryDefaults – before 3.32 the topic, which was often only the page's name "Contact"), its contact (linked now when
     * the after-response link has not run yet) and the contact's company, the person who handles the enquiry as responsible
     * – 3.32 (R4): otherwise the creator; either only when they may open the pipeline, otherwise nobody –,
     * source_enquiry_id. One open deal per enquiry: a second one is refused. $fields may override title, owner_id, value,
     * currency, expected_close, (3.31.1) stage – an open stage, checked by save() as for any new deal; the first open stage
     * by default – and (3.32, the prefilled form) contact_id and company_id. An explicit title always wins. Returns the new
     * deal's id.
     *
     * @param array<string, mixed> $fields
     * @throws \DomainException with a translated reason; nothing is saved
     */
    public static function createFromEnquiry(App $app, int $idp, int $byUserId, array $fields = []): int
    {
        $db = $app->db();
        $enquiry = $db->one('SELECT idp, contact_id, anonymizovano FROM {poptavky} WHERE idp = ? AND ' . EnquiryVisibility::visible($db, $app->settings(), $app->auth()->hasModule(Applications::SECTION)), [$idp])
            ?? throw new \DomainException(t('The enquiry does not exist.')); // 3.34 second review N6
        $open = self::openForEnquiry($db, $idp);
        if ($open !== null) {
            throw new \DomainException(t('The enquiry already has an open deal (#%d).', $open));
        }
        $stage = is_scalar($fields['stage'] ?? null) ? (string) $fields['stage'] : '';
        if ($stage !== '' && (self::stage($app->settings(), $stage)['kind'] ?? null) !== 'open') {
            throw new \DomainException(t('A new deal starts in an open stage.')); // as save() – before the contact is linked
        }
        $contactId = $enquiry['contact_id'] !== null ? (int) $enquiry['contact_id'] : null;
        if ($contactId === null && $enquiry['anonymizovano'] === null) {
            try {
                $contactId = Contacts::link($app, 'enquiry', $idp);
            } catch (\Throwable) {
                $contactId = null; // the linking job tries again; the deal stands without a contact
            }
        }
        $defaults = self::enquiryDefaults($app, $idp, $byUserId) ?? throw new \DomainException(t('The enquiry does not exist.'));
        $given = array_intersect_key($fields, array_flip(['title', 'owner_id', 'value', 'currency', 'expected_close', 'stage', 'contact_id', 'company_id']));
        if (trim(is_scalar($given['title'] ?? null) ? (string) $given['title'] : '') === '') {
            unset($given['title']); // an empty title takes the default (an explicit one wins)
        }

        return self::save($app, null, $given + ['title' => $defaults['title'], 'contact_id' => $contactId ?? 0, 'owner_id' => $defaults['owner_id'], 'source_enquiry_id' => $idp], $byUserId);
    }

    /** One open deal per enquiry, asked under the lock of the enquiry (save, move). @throws \DomainException naming the open deal */
    private static function refuseSecondOpen(Db $db, int $idp): void
    {
        $open = self::openForEnquiry($db, $idp);
        if ($open !== null) {
            throw new \DomainException(t('The enquiry already has an open deal (#%d).', $open));
        }
    }

    /** The open deal that came from this enquiry, or null. */
    public static function openForEnquiry(Db $db, int $idp): ?int
    {
        try {
            $id = $db->value('SELECT id FROM {deals} WHERE source_enquiry_id = ? AND closed_at IS NULL ORDER BY id LIMIT 1', [$idp]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null;
        }

        return $id !== null ? (int) $id : null;
    }

    /**
     * The deals that came from these enquiries (the enquiry list and detail): idp => [id, stage, closed] of the latest.
     *
     * @param list<int> $idps
     * @return array<int, array{id: int, stage: string, closed: bool}>
     */
    public static function forEnquiries(Db $db, array $idps): array
    {
        $idps = array_values(array_filter(array_map('intval', $idps), fn (int $id): bool => $id > 0));
        if ($idps === []) {
            return [];
        }
        $out = [];
        try {
            foreach ($db->all('SELECT id, stage, closed_at, source_enquiry_id FROM {deals} WHERE source_enquiry_id IN (' . implode(',', array_unique($idps)) . ') ORDER BY id') as $r) {
                $out[(int) $r['source_enquiry_id']] = ['id' => (int) $r['id'], 'stage' => (string) $r['stage'], 'closed' => $r['closed_at'] !== null];
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return [];
        }

        return $out;
    }

    /**
     * Deletes a deal for good with its history (administrators only – the admin's Delete, MCP has none). There is no trash
     * for deals, as for contacts. Returns whether it existed.
     *
     * @throws \DomainException when the signed-in person is not an administrator
     */
    public static function delete(App $app, int $id): bool
    {
        if (!$app->auth()->isAdmin()) {
            throw new \DomainException(t('Only an administrator can delete a deal.'));
        }
        $db = $app->db();
        if (self::get($db, $id) === null) {
            return false;
        }
        $db->transaction(function (Db $db) use ($id): void {
            $db->delete('deal_stage_history', ['deal_id' => $id]);
            InternalFileLinks::forget($db, 'deal', [$id]); // 3.49 B: its linked files stay, the links go
            $db->delete('deals', ['id' => $id]);
        });
        Inbox::forgetTargets($db, ['deal:' . $id]);
        \Kaleta\Core\ChangeLog::write($app, self::SECTION, 'delete', '#' . $id);

        return true;
    }

    /**
     * The pipeline at a glance (the pipeline screen, MCP pipeline_summary): per stage in order the count and the sums of
     * the values per currency (open stages: the open deals; won and lost stages: closed this month), the open count and its
     * sums, and how many deals were won and lost this month. $owner: 0 = everyone, a user id, -1 = nobody responsible.
     * Values only as sums per currency – never converted or added across currencies, and never in a report.
     *
     * @return array{stages: list<array{key: string, label: string, kind: string, count: int, sums: array<string, string>}>, open: int, open_sums: array<string, string>, won_month: int, lost_month: int, month: string}
     */
    public static function summary(App $app, int $owner = 0): array
    {
        $db = $app->db();
        $stages = self::stages($app->settings());
        $kinds = array_column($stages, 'kind', 'key');
        $monthStart = substr(Clock::today(), 0, 8) . '01 00:00:00';
        $where = $owner > 0 ? ' AND owner_id = ' . $owner : ($owner < 0 ? ' AND owner_id IS NULL' : '');
        $counts = [];
        $sums = [];
        try {
            $rows = $db->all('SELECT stage, closed_at IS NULL AS open, currency, COUNT(*) AS n, SUM(value) AS total FROM {deals} WHERE (closed_at IS NULL OR closed_at >= ?)' . $where
                . ' GROUP BY stage, closed_at IS NULL, currency', [$monthStart]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            $rows = []; // before migration 0117
        }
        $openCount = 0;
        $openSums = [];
        $won = 0;
        $lost = 0;
        foreach ($rows as $r) {
            $stage = (string) $r['stage'];
            $isOpen = (int) $r['open'] === 1;
            $kind = $kinds[$stage] ?? ($isOpen ? 'open' : 'lost');
            if ($isOpen !== ($kind === 'open')) {
                continue; // a deal left in a stage whose kind was changed (before 3.31.1 – saveStages refuses it now) – counted where it belongs only
            }
            $n = (int) $r['n'];
            $counts[$stage] = ($counts[$stage] ?? 0) + $n;
            if ($r['total'] !== null && $r['currency'] !== null) {
                $sums[$stage][(string) $r['currency']] = self::add($sums[$stage][(string) $r['currency']] ?? '0', (string) $r['total']);
                if ($isOpen) {
                    $openSums[(string) $r['currency']] = self::add($openSums[(string) $r['currency']] ?? '0', (string) $r['total']);
                }
            }
            if ($isOpen) {
                $openCount += $n;
            } elseif ($kind === 'won') {
                $won += $n;
            } else {
                $lost += $n;
            }
        }
        ksort($openSums);

        return ['stages' => array_map(function (array $st) use ($counts, $sums): array {
            $own = $sums[$st['key']] ?? [];
            ksort($own);

            return ['key' => $st['key'], 'label' => $st['label'], 'kind' => $st['kind'], 'count' => $counts[$st['key']] ?? 0, 'sums' => $own];
        }, $stages), 'open' => $openCount, 'open_sums' => $openSums, 'won_month' => $won, 'lost_month' => $lost, 'month' => substr($monthStart, 0, 7)];
    }

    /**
     * The deals of a contact or a company (the contact's and company's page), open ones first.
     *
     * @return list<array<string, mixed>>
     */
    public static function forContact(Db $db, int $contactId, int $limit = 50): array
    {
        return self::of($db, 'contact_id', $contactId, $limit);
    }

    /**
     * 3.51: has this contact a won deal – closed in a stage of the kind "won" (the customer rule of testimonial requests,
     * decision 5 of 3.51; 3.54: the same predicate as the set of wonContactsSql() that narrows a newsletter to customers)?
     */
    public static function hasWon(Db $db, int $contactId, ?Settings $settings = null): bool
    {
        [$where, $params] = self::wonPredicate($settings ?? new Settings($db));
        if ($contactId <= 0) {
            return false;
        }
        try {
            return $db->value('SELECT 1 FROM {deals} WHERE contact_id = ? AND ' . $where . ' LIMIT 1', [$contactId, ...$params]) !== null;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e); // a site before the pipeline

            return false;
        }
    }

    /**
     * 3.54 (A1): the contacts with a won deal as an SQL subquery ("SELECT contact_id FROM {deals} WHERE …") – the predicate of
     * hasWon(), for the customers audience of a newsletter (Core\Audience::where). No stage of the kind won = nobody.
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function wonContactsSql(Settings $settings): array
    {
        [$where, $params] = self::wonPredicate($settings);

        return ['SELECT contact_id FROM {deals} WHERE contact_id IS NOT NULL AND ' . $where, $params];
    }

    /** @return array{0: string, 1: list<string>} the WHERE part over {deals} of a won deal (closed in a stage of the kind won) */
    private static function wonPredicate(Settings $settings): array
    {
        $won = array_map('strval', array_column(array_filter(self::stages($settings), fn (array $st): bool => $st['kind'] === 'won'), 'key'));

        return $won === [] ? ['0 = 1', []] : ['closed_at IS NOT NULL AND stage IN (' . implode(',', array_fill(0, count($won), '?')) . ')', $won];
    }

    /** @return list<array<string, mixed>> */
    public static function forCompany(Db $db, int $companyId, int $limit = 50): array
    {
        return self::of($db, 'company_id', $companyId, $limit);
    }

    /**
     * The open deals a person is responsible for (My work, MCP my_work): by expected close (overdue first, none last).
     * Each row: kind deal, id, title, stage (key), stage_label, expected_close, overdue, contact (display name or null),
     * url (relative admin address).
     *
     * @return list<array<string, mixed>>
     */
    public static function forOwner(App $app, int $userId, int $limit = 50): array
    {
        $db = $app->db();
        try {
            $rows = $db->all('SELECT d.id, d.title, d.stage, d.expected_close, d.contact_id, c.name AS contact_name, c.email AS contact_email FROM {deals} d LEFT JOIN {contacts} c ON c.id = d.contact_id'
                . ' WHERE d.owner_id = ? AND d.closed_at IS NULL ORDER BY d.expected_close IS NULL, d.expected_close, d.id DESC LIMIT ' . max(1, min(500, $limit)), [$userId]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return [];
        }
        $labels = array_column(self::stages($app->settings()), 'label', 'key');
        $today = Clock::today();

        return array_map(fn (array $r): array => ['kind' => 'deal', 'id' => (int) $r['id'], 'title' => (string) $r['title'], 'stage' => (string) $r['stage'],
            'stage_label' => $labels[(string) $r['stage']] ?? (string) $r['stage'], 'expected_close' => $r['expected_close'] !== null ? (string) $r['expected_close'] : null,
            'overdue' => $r['expected_close'] !== null && (string) $r['expected_close'] < $today,
            'contact' => $r['contact_id'] !== null ? Contacts::displayName(['id' => $r['contact_id'], 'name' => $r['contact_name'], 'email' => $r['contact_email']]) : null,
            'url' => self::adminPath((int) $r['id'])], $rows);
    }

    /**
     * Since when each deal is in its current stage (3.41, the deal card): the moment of its latest move – or its creation –
     * from the stage history; a deal without history (data from before 3.31) since it was created.
     *
     * @param list<array<string, mixed>> $deals rows of list() or get()
     * @return array<int, string> deal id => moment
     */
    public static function stageSince(Db $db, array $deals): array
    {
        $out = array_column(array_map(fn (array $d): array => ['id' => (int) $d['id'], 'at' => (string) $d['created_at']], $deals), 'at', 'id');
        foreach (array_chunk(array_keys($out), 500) as $chunk) {
            try {
                $latest = $db->pairs('SELECT deal_id, MAX(at) FROM {deal_stage_history} WHERE deal_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ') GROUP BY deal_id', $chunk);
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e);
                return $out;
            }
            foreach ($latest as $id => $at) {
                $out[(int) $id] = (string) $at;
            }
        }

        return $out;
    }

    /** Whole days from a moment to today on the site's clock (0 = today, never below 0). Pure with $today. */
    public static function daysSince(string $moment, string $today): int
    {
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($moment, 0, 10));
        $to = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($today, 0, 10));

        return $from === false || $to === false ? 0 : max(0, (int) $from->diff($to)->format('%r%a'));
    }

    /**
     * The deals' entries of a contact's or company's timeline (Contacts::timeline, the company page), newest first: one per
     * move – kind deal, title (the deal's title, data), status created | moved | won | lost | reopened, text (the label of
     * the stage it moved to), by (who moved it), ref deal:<id>, path.
     *
     * @param 'contact'|'company' $of
     * @return list<array<string, mixed>>
     */
    public static function timeline(Db $db, string $of, int $id, int $limit = 100): array
    {
        $column = $of === 'company' ? 'company_id' : 'contact_id';
        try {
            $rows = $db->all('SELECT h.deal_id, h.from_stage, h.to_stage, h.at, h.user_id, d.title FROM {deal_stage_history} h JOIN {deals} d ON d.id = h.deal_id WHERE d.' . $column . ' = ?'
                . ' ORDER BY h.at DESC, h.id DESC LIMIT ' . max(1, min(500, $limit)), [$id]);
            $stored = (string) ($db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'pipeline_stages'") ?? '');
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before migration 0117
        }
        $stages = self::parseStages($stored);
        $labels = array_column($stages, 'label', 'key');
        $kinds = array_column($stages, 'kind', 'key');
        $users = Assignment::labels($db, array_values(array_filter(array_map(fn (array $r): int => (int) $r['user_id'], $rows))));

        return array_map(fn (array $r): array => ['at' => (string) $r['at'], 'kind' => 'deal', 'title' => (string) $r['title'],
            'status' => self::event($r['from_stage'] !== null ? (string) $r['from_stage'] : null, (string) $r['to_stage'], $kinds), 'text' => $labels[(string) $r['to_stage']] ?? (string) $r['to_stage'],
            'by' => $r['user_id'] !== null ? ($users[(int) $r['user_id']] ?? '') : '', 'ref' => 'deal:' . (int) $r['deal_id'], 'path' => self::adminPath((int) $r['deal_id'])], $rows);
    }

    /**
     * The timeline for someone who may not open the pipeline (3.31.1: the customer's and company's page, MCP get_contact):
     * each deal entry becomes a neutral "a deal" – when and the deal's number (ref) only, without its title, stage, status,
     * who moved it or a link; the other entries are left as they are. Pure.
     *
     * @param list<array<string, mixed>> $entries Contacts::timeline (and the company's merged one)
     * @return list<array<string, mixed>>
     */
    public static function neutralTimeline(array $entries): array
    {
        return array_map(fn (array $e): array => ($e['kind'] ?? '') === 'deal'
            ? array_intersect_key($e, array_flip(['at', 'kind', 'ref', 'contact', 'contact_id'])) + ['title' => ''] : $e, $entries);
    }

    /**
     * What a move was: created (no previous stage), won, lost, reopened (from a closing stage to an open one) or moved. Pure.
     *
     * @param array<string, string> $kinds stage key => kind
     */
    public static function event(?string $from, string $to, array $kinds): string
    {
        if ($from === null) {
            return 'created';
        }
        $toKind = $kinds[$to] ?? 'open';
        if ($toKind !== 'open') {
            return $toKind;
        }

        return ($kinds[$from] ?? 'open') !== 'open' ? 'reopened' : 'moved';
    }

    /* ---------- the monthly report ---------- */

    /**
     * Counts of a month for the monthly report (MonthlyReport::build): new deals, won and lost ones, and how many deals
     * entered each stage – never values (D-W7, the reports are never money). Null when the site has no deals at all, so a
     * site that does not use the pipeline gets no empty section.
     *
     * @return array{new: int, won: int, lost: int, stages: array<string, int>}|null
     */
    public static function monthCounts(App $app, string $from, string $to): ?array
    {
        $db = $app->db();
        try {
            if ($db->value('SELECT 1 FROM {deals} LIMIT 1') === null) {
                return null;
            }
            $entered = array_map('intval', $db->pairs('SELECT to_stage, COUNT(*) FROM {deal_stage_history} WHERE at >= ? AND at < ? GROUP BY to_stage', [$from, $to]));
            $new = (int) $db->value('SELECT COUNT(*) FROM {deal_stage_history} WHERE from_stage IS NULL AND at >= ? AND at < ?', [$from, $to]);
            $closed = $db->all('SELECT stage, COUNT(*) AS n FROM {deals} WHERE closed_at >= ? AND closed_at < ? GROUP BY stage', [$from, $to]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null;
        }
        $kinds = array_column(self::stages($app->settings()), 'kind', 'key');
        $won = 0;
        $lost = 0;
        foreach ($closed as $r) {
            // N331-3: a closed deal left in a stage whose kind was changed to open since is neither won nor lost (as summary())
            $kind = $kinds[(string) $r['stage']] ?? '';
            if ($kind === 'won') {
                $won += (int) $r['n'];
            } elseif ($kind === 'lost') {
                $lost += (int) $r['n'];
            }
        }
        $stages = [];
        foreach (array_keys($kinds) as $key) {
            $stages[$key] = $entered[$key] ?? 0;
        }

        return ['new' => $new, 'won' => $won, 'lost' => $lost, 'stages' => $stages];
    }

    /* ---------- retention and personal data ---------- */

    /** Does the contact have an open deal (Contacts::hasOpenDeal – never anonymised by the retention)? */
    public static function hasOpenDeal(Db $db, int $contactId): bool
    {
        if ($contactId <= 0) {
            return false;
        }
        try {
            return $db->value('SELECT 1 FROM {deals} WHERE contact_id = ? AND closed_at IS NULL LIMIT 1', [$contactId]) !== null;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return false; // before migration 0117
        }
    }

    /**
     * The enquiries of the given ones that a deal keeps although their retention has passed (D-W6): the source enquiry of a
     * deal, and every enquiry of a customer with a deal, while the deal is open or closed less than $months ago (the
     * enquiries' retention; 0 = only open deals hold).
     *
     * @param list<int> $idps
     * @return list<int>
     */
    public static function heldEnquiries(Db $db, array $idps, int $months): array
    {
        $idps = array_values(array_unique(array_filter(array_map('intval', $idps), fn (int $id): bool => $id > 0)));
        if ($idps === []) {
            return [];
        }
        $live = '(d.closed_at IS NULL' . ($months > 0 ? ' OR d.closed_at >= ?' : '') . ')';
        $params = $months > 0 ? [Clock::monthsAgo($months)] : [];
        $held = [];
        try {
            foreach (array_chunk($idps, 500) as $chunk) {
                $in = implode(',', $chunk);
                $held = [...$held, ...array_map('intval', array_column($db->all('SELECT DISTINCT d.source_enquiry_id AS idp FROM {deals} d WHERE d.source_enquiry_id IN (' . $in . ') AND ' . $live, $params), 'idp'))];
                $held = [...$held, ...array_map('intval', array_column($db->all('SELECT DISTINCT p.idp FROM {poptavky} p JOIN {deals} d ON d.contact_id = p.contact_id WHERE p.idp IN (' . $in . ') AND ' . $live, $params), 'idp'))];
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before migration 0117
        }
        $held = array_values(array_unique($held));
        sort($held);

        return $held;
    }

    /**
     * A contact is erased or anonymised (Contacts::delete, Contacts::anonymise): its deals stay for the pipeline, without
     * the person – no contact, no lost note (free text about them), and a title that names the person (their name or
     * address) becomes "#<id>" (3.32: also one that holds the words of the enquiry it came from – neutralTitle()). The team's comments on those deals follow the rule of the comments on the contact itself
     * (3.31): erased ($erase, Contacts::delete) – the comments go; anonymised – who wrote them and when stay, the text and
     * the mentions go. Either way the notifications of the deals lose their quotes and the tasks about them keep who and
     * when without the title (the deal and its work stay; a title may name the person). Returns how many deals changed.
     *
     * @param list<int> $contactIds
     */
    public static function unlinkContacts(Db $db, array $contactIds, bool $erase = false): int
    {
        $contactIds = array_values(array_unique(array_filter(array_map('intval', $contactIds), fn (int $id): bool => $id > 0)));
        if ($contactIds === []) {
            return 0;
        }
        $changed = 0;
        try {
            foreach (array_chunk($contactIds, 500) as $chunk) {
                $rows = $db->all('SELECT d.id, d.title, d.source_enquiry_id, c.name, c.email FROM {deals} d LEFT JOIN {contacts} c ON c.id = d.contact_id WHERE d.contact_id IN (' . implode(',', $chunk) . ')');
                self::forgetComments($db, array_map(fn (array $r): string => Comments::deal((int) $r['id']), $rows), $erase);
                $sources = array_values(array_filter(array_map('intval', array_column($rows, 'source_enquiry_id'))));
                $enquiries = [];
                foreach ($sources === [] ? [] : $db->all('SELECT idp, formular, tema, zdroj, email, data FROM {poptavky} WHERE idp IN (' . implode(',', array_unique($sources)) . ')') as $e) {
                    $enquiries[(int) $e['idp']] = $e;
                }
                foreach ($rows as $r) {
                    $title = (string) $r['title'];
                    // 3.32: the words of the enquiry the deal came from (its message, a company or address the contact lacks)
                    // leave "#<id> – <topic>"; otherwise a title naming the contact becomes "#<id>"
                    $title = self::neutralTitle((int) $r['id'], $title, $enquiries[(int) $r['source_enquiry_id']] ?? [])
                        ?? (self::names($title, (string) ($r['name'] ?? ''), (string) ($r['email'] ?? '')) ? '#' . (int) $r['id'] : $title);
                    $changed += $db->update('deals', ['contact_id' => null, 'title' => $title, 'lost_note' => null, 'updated_at' => Clock::now()], ['id' => (int) $r['id']]);
                }
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return $changed; // before migration 0117
        }

        return $changed;
    }

    /**
     * unlinkContacts(): the comments on deals of an erased contact go ($erase), of an anonymised one lose their text and
     * mentions (Comments::anonymiseTargets – the notifications lose their quotes, the tasks their titles).
     *
     * @param list<string> $targets 'deal:<id>'
     */
    private static function forgetComments(Db $db, array $targets, bool $erase): void
    {
        if ($targets === []) {
            return;
        }
        if (!$erase) {
            Comments::anonymiseTargets($db, $targets);

            return;
        }
        Inbox::forgetTargets($db, $targets, true); // the deal stays: its notifications too, without the quotes
        Tasks::anonymiseTargets($db, $targets);
        try {
            $db->run('DELETE FROM {comments} WHERE target IN (' . implode(',', array_fill(0, count($targets), '?')) . ')', $targets);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            // before the 3.25 migration
        }
    }

    /**
     * Enquiries are being deleted (the retention, an erasure on request, Delete in the admin or over MCP): the deals that
     * came from them keep everything else, lose the person's words in their title (forgetEnquiryWords – so call this BEFORE
     * the enquiry rows go) and forget the enquiry (source_enquiry_id = NULL). Returns how many deals forgot their enquiry.
     *
     * @param list<int> $idps
     */
    public static function forgetEnquiries(Db $db, array $idps): int
    {
        $idps = array_values(array_unique(array_filter(array_map('intval', $idps), fn (int $id): bool => $id > 0)));
        self::forgetEnquiryWords($db, $idps);
        QuoteDelivery::forgetEnquiries($db, $idps); // 3.38: a quote of a deleted enquiry keeps its customer block, without the link
        $changed = 0;
        try {
            foreach (array_chunk($idps, 500) as $chunk) {
                $changed += $db->run('UPDATE {deals} SET source_enquiry_id = NULL WHERE source_enquiry_id IN (' . implode(',', $chunk) . ')')->rowCount();
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return $changed; // before migration 0117
        }

        return $changed;
    }

    /**
     * 3.32: the deals that came from these enquiries lose what of the person their title carries – called while the
     * enquiry rows still hold the person (before they are deleted or anonymised, and when the enquiry's customer is
     * erased): a title that is still the generated one ("Olivia Hart – We need 40 custom brackets…") or names who wrote
     * (name, company, e-mail) or quotes the message becomes "#<id>", with the enquiry's topic when it has one (a product,
     * a page – not personal). Nothing of the old title is logged. Returns how many deals were retitled.
     *
     * @param list<int> $idps
     */
    public static function forgetEnquiryWords(Db $db, array $idps): int
    {
        $idps = array_values(array_unique(array_filter(array_map('intval', $idps), fn (int $id): bool => $id > 0)));
        $changed = 0;
        try {
            foreach (array_chunk($idps, 500) as $chunk) {
                $enquiries = [];
                foreach ($db->all('SELECT idp, formular, tema, zdroj, email, data FROM {poptavky} WHERE idp IN (' . implode(',', $chunk) . ')') as $e) {
                    $enquiries[(int) $e['idp']] = $e; // anonymizovano left out: the words count even on a row being anonymised now
                }
                foreach ($db->all('SELECT id, title, source_enquiry_id FROM {deals} WHERE source_enquiry_id IN (' . implode(',', $chunk) . ')') as $d) {
                    $title = self::neutralTitle((int) $d['id'], (string) $d['title'], $enquiries[(int) $d['source_enquiry_id']] ?? []);
                    if ($title !== null) {
                        $changed += $db->update('deals', ['title' => $title, 'updated_at' => Clock::now()], ['id' => (int) $d['id']]);
                    }
                }
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return $changed; // before migration 0117
        }

        return $changed;
    }

    /**
     * The title a deal takes when the enquiry it came from goes (forgetEnquiryWords), or null when its title keeps nothing
     * of the person: "#<id> – <topic>" ("#<id>" without a topic) when the title equals the generated one
     * (RecordTitle::enquiry, as enquiryDefaults() made it), names who wrote (names() for the name, the company or e-mail
     * as written) or holds the excerpt of their message. Pure apart from the dictionaries.
     *
     * @param array<string, mixed> $enquiry a row of ka_poptavky (formular, tema, zdroj, email, data); [] when gone
     */
    public static function neutralTitle(int $id, string $title, array $enquiry): ?string
    {
        if ($enquiry === []) {
            return null;
        }
        unset($enquiry['anonymizovano']);
        $topic = RecordTitle::enquiryTopic($enquiry);
        $neutral = '#' . $id . ($topic !== '' ? ' – ' . $topic : '');
        if ($title === $neutral || ($topic !== '' && $title === $topic)) {
            return null;
        }
        if ($title === self::line(RecordTitle::enquiry($enquiry), self::TITLE_MAX)) {
            return self::line($neutral, self::TITLE_MAX);
        }
        $lower = mb_strtolower($title);
        $people = RecordTitle::enquiryPeople($enquiry);
        $excerpt = rtrim(RecordTitle::enquiryExcerpt($enquiry), '…');
        $words = [$people['company'], $people['name'], $people['email'], $excerpt];
        $named = self::names($title, $people['name'], $people['email']);
        foreach ($words as $word) {
            $named = $named || (mb_strlen($word) >= 3 && str_contains($lower, mb_strtolower($word)));
        }

        return $named ? self::line($neutral, self::TITLE_MAX) : null;
    }

    /** Does a text name the person – their name (a word of at least 3 letters of it, all of them) or their address? Pure. */
    public static function names(string $text, string $name, string $email): bool
    {
        $text = mb_strtolower($text);
        $email = mb_strtolower(trim($email));
        if ($email !== '' && str_contains($text, $email)) {
            return true;
        }
        $words = array_values(array_filter(preg_split('/[\s,.;]+/u', mb_strtolower(trim($name))) ?: [], fn (string $w): bool => mb_strlen($w) >= 3));
        if ($words === []) {
            return false;
        }
        foreach ($words as $word) {
            if (!str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The deals of contacts for the personal data file (Core\PersonalData): title, stage, value, currency, when created and
     * closed, the lost reason and note.
     *
     * @param list<int> $contactIds
     * @return array<int, list<array<string, mixed>>> contact id => deals
     */
    public static function ofContacts(Db $db, array $contactIds): array
    {
        $contactIds = array_values(array_filter(array_map('intval', $contactIds), fn (int $id): bool => $id > 0));
        if ($contactIds === []) {
            return [];
        }
        $out = [];
        try {
            foreach ($db->all('SELECT * FROM {deals} WHERE contact_id IN (' . implode(',', $contactIds) . ') ORDER BY id') as $r) {
                $out[(int) $r['contact_id']][] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'stage' => (string) $r['stage'], 'value' => $r['value'] !== null ? (string) $r['value'] : null,
                    'currency' => $r['currency'] !== null ? (string) $r['currency'] : null, 'expected_close' => $r['expected_close'], 'created_at' => (string) $r['created_at'],
                    'closed_at' => $r['closed_at'], 'lost_reason' => $r['lost_reason'], 'lost_note' => $r['lost_note']];
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return [];
        }

        return $out;
    }

    /* ---------- permissions, labels, handover ---------- */

    /** May this account open the pipeline (the section SECTION: an active administrator or a row in ka_uzivatele_prava)? */
    public static function mayOpen(Db $db, Settings $siteSettings, int $userId): bool
    {
        return Handover::mayOpen($db, $siteSettings, $userId, self::SECTION);
    }

    /** The admin address of a deal (relative) – Admin\Modules\Pipeline, action detail. */
    public static function adminPath(int $id): string
    {
        return 'admin.php?module=' . self::SECTION . '&action=detail&id=' . $id;
    }

    /**
     * Labels of deals by target (Core\Inbox::places): 'deal:<id>' => kind, id, title ("#<id>" – a notification and its
     * e-mail never carry the title, which may name a customer), name (3.32: the title, for RecordTitle::place – screens of
     * people with the Pipeline only), path. Missing ones are left out.
     *
     * @param list<int> $ids
     * @return array<string, array{kind: string, id: int, title: string, name: string, path: string}>
     */
    public static function places(Db $db, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id): bool => $id > 0)));
        $out = [];
        try {
            foreach ($ids === [] ? [] : $db->all('SELECT id, title FROM {deals} WHERE id IN (' . implode(',', $ids) . ')') as $r) {
                $out['deal:' . (int) $r['id']] = ['kind' => 'deal', 'id' => (int) $r['id'], 'title' => '#' . (int) $r['id'], 'name' => (string) $r['title'], 'path' => self::adminPath((int) $r['id'])];
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            // before migration 0117
        }

        return $out;
    }

    /** How many open deals a person is responsible for (Core\Handover). */
    public static function owned(Db $db, int $userId): int
    {
        try {
            return (int) $db->value('SELECT COUNT(*) FROM {deals} WHERE owner_id = ? AND closed_at IS NULL', [$userId]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0;
        }
    }

    /** Is the person responsible for any deal, open or closed (what handOver() moves)? */
    public static function ownsAny(Db $db, int $userId): bool
    {
        try {
            return $db->value('SELECT 1 FROM {deals} WHERE owner_id = ? LIMIT 1', [$userId]) !== null;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return false;
        }
    }

    /** @return array<int, int> idu => open deals, only those who own some */
    public static function ownedByAll(Db $db): array
    {
        try {
            return array_map('intval', $db->pairs('SELECT owner_id, COUNT(*) FROM {deals} WHERE owner_id IS NOT NULL AND closed_at IS NULL GROUP BY owner_id'));
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return [];
        }
    }

    /** Hands a leaver's deals – open and closed, so no leaver's id is left behind – to another person (null = nobody), stamped with who handed them over (3.51; 0 = nobody). */
    public static function handOver(Db $db, int $from, ?int $to, int $byUserId = 0): int
    {
        try {
            return $db->run('UPDATE {deals} SET owner_id = ?, assigned_by = ? WHERE owner_id = ?', [$to, $byUserId > 0 ? $byUserId : null, $from])->rowCount();
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0;
        }
    }

    /* ---------- internals ---------- */

    /** The owner filter of list(): a user id, -1 = nobody, 0 = anyone. 'mine' = $userId, 'none' = nobody. Pure. */
    public static function ownerFilter(mixed $value, int $userId): int
    {
        if ($value === 'mine' || $value === 'me') {
            return $userId > 0 ? $userId : -1;
        }
        if ($value === 'none') {
            return -1;
        }

        return is_scalar($value) ? (int) $value : 0;
    }

    /**
     * A value as stored: null for none ('' or null), otherwise a non-negative amount with at most two decimals ("12 500,5"
     * and "12500.50" are the same). Refused when it is not a number, negative or too large.
     *
     * @throws \DomainException
     */
    public static function value(mixed $raw): ?string
    {
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }
        if (!is_scalar($raw) || is_bool($raw)) {
            throw new \DomainException(t('The value must be a number.'));
        }
        $text = str_replace([' ', "\u{00A0}", "\u{202F}", "'"], '', trim((string) $raw));
        if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/D', $text) === 1) {
            $text = str_replace(['.', ','], ['', '.'], $text); // 12.500,50
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/D', $text) === 1) {
            $text = str_replace(',', '', $text); // 12,500.50
        } else {
            $text = str_replace(',', '.', $text);
        }
        if (preg_match('/^-/', $text) === 1) {
            throw new \DomainException(t('The value cannot be negative.'));
        }
        if (preg_match('/^\d+(\.\d{1,2})?$/D', $text) !== 1) {
            throw new \DomainException(t('The value must be a number.'));
        }
        if ((float) $text > self::VALUE_MAX) {
            throw new \DomainException(t('The value is too large.'));
        }

        return number_format((float) $text, 2, '.', '');
    }

    /**
     * A currency as stored: '' for none, an upper-case code of CURRENCIES; anything else is refused.
     *
     * @throws \DomainException
     */
    public static function currency(mixed $raw): string
    {
        $code = is_scalar($raw) ? strtoupper(trim((string) $raw)) : '';
        if ($code === '') {
            return '';
        }
        if (!in_array($code, self::CURRENCIES, true)) {
            throw new \DomainException(t('“%s” is not a currency Kaleta offers.', mb_substr($code, 0, 10)));
        }

        return $code;
    }

    /**
     * An expected close day as stored: null for none, YYYY-MM-DD; anything else is refused.
     *
     * @throws \DomainException
     */
    private static function day(mixed $raw): ?string
    {
        $text = is_scalar($raw) ? trim((string) $raw) : '';
        if ($text === '' || $text === 'none') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $text);
        if ($date === false || $date->format('Y-m-d') !== $text) {
            throw new \DomainException(t('Write the expected close as a date, e.g. %s.', Clock::day('+30 days')));
        }

        return $text;
    }

    /** A responsible person as stored: null for nobody, the id of someone who may open the pipeline, or the refusal. */
    private static function owner(Db $db, Settings $s, mixed $value, ?int $stored): ?int
    {
        $id = (int) (is_scalar($value) ? $value : 0);
        if ($id <= 0) {
            return null;
        }
        if ($id !== $stored && !self::mayOpen($db, $s, $id)) {
            throw new \DomainException(t('This person cannot open the pipeline (or the account is blocked) – choose someone who can.'));
        }

        return $id;
    }

    /** Tells the new responsible person of a deal (Assignment::notify – never oneself). Never fails the save. */
    private static function notifyOwner(App $app, int $id, int $toUserId, int $byUserId): void
    {
        try {
            Assignment::notify($app, 'deal', $id, $toUserId, $byUserId);
        } catch (\Throwable) {
            // the e-mail is a courtesy; the save stands
        }
    }

    /** @return list<array<string, mixed>> */
    private static function of(Db $db, string $column, int $id, int $limit): array
    {
        if ($id <= 0) {
            return [];
        }
        try {
            $rows = $db->all('SELECT d.*, c.name AS contact_name, c.email AS contact_email, co.name AS company_name FROM {deals} d LEFT JOIN {contacts} c ON c.id = d.contact_id'
                . ' LEFT JOIN {companies} co ON co.id = d.company_id WHERE d.' . $column . ' = ? ORDER BY d.closed_at IS NOT NULL, d.closed_at DESC, d.id DESC LIMIT ' . max(1, min(500, $limit)), [$id]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return [];
        }

        return array_map(self::row(...), $rows);
    }

    /** Two decimal amounts added exactly (as strings – no float rounding over many deals). Pure. */
    private static function add(string $a, string $b): string
    {
        if (function_exists('bcadd')) {
            return bcadd($a, $b, 2);
        }
        [$ai, $af] = explode('.', number_format((float) $a, 2, '.', '')) + [1 => '00'];
        [$bi, $bf] = explode('.', number_format((float) $b, 2, '.', '')) + [1 => '00'];
        $cents = ((int) $ai * 100 + (int) $af) + ((int) $bi * 100 + (int) $bf);

        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** One line of text: whitespace folded, control characters and tags removed, at most $max characters. Pure. */
    private static function line(mixed $value, int $max): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', (string) preg_replace('/\s+/u', ' ', strip_tags($value)))), 0, $max);
    }

    /**
     * A row of ka_deals with its numbers as numbers.
     *
     * @param array<string, mixed> $r
     * @return array{id: int, title: string, contact_id: ?int, contact_name: ?string, contact_email: ?string, company_id: ?int, company_name: ?string, owner_id: ?int, stage: string, value: ?string, currency: ?string, source_enquiry_id: ?int, expected_close: ?string, closed_at: ?string, lost_reason: ?string, lost_note: string, created_by: ?int, created_at: string, updated_at: string}
     */
    private static function row(array $r): array
    {
        $int = fn (mixed $v): ?int => $v !== null ? (int) $v : null;
        $str = fn (mixed $v): ?string => $v !== null ? (string) $v : null;

        return ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'contact_id' => $int($r['contact_id']), 'contact_name' => $str($r['contact_name'] ?? null),
            'contact_email' => $str($r['contact_email'] ?? null), 'company_id' => $int($r['company_id']), 'company_name' => $str($r['company_name'] ?? null), 'owner_id' => $int($r['owner_id']),
            'stage' => (string) $r['stage'], 'value' => $str($r['value']), 'currency' => $str($r['currency']), 'source_enquiry_id' => $int($r['source_enquiry_id']),
            'expected_close' => $str($r['expected_close']), 'closed_at' => $str($r['closed_at']), 'lost_reason' => $str($r['lost_reason']), 'lost_note' => (string) ($r['lost_note'] ?? ''),
            'created_by' => $int($r['created_by']), 'created_at' => (string) $r['created_at'], 'updated_at' => (string) $r['updated_at']];
    }
}
