<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\HoursActions;
use Kaleta\Admin\MenuRequests;
use Kaleta\Admin\SettingsForm;
use Kaleta\Core\OldDetails;
use Kaleta\Core\Response;

/**
 * Business details (3.2): the hub for what is true about the business – the company and its opening hours (formerly
 * Business details, the same settings keys), the facts, the claims and the blueprints (Admin\Hubs).
 *
 * Editors may change it (owner decision of 4 October 2026); the legal identifiers – the company ID, VAT ID, register entry
 * and who represents the company – stay with administrators: an editor neither sees nor saves them.
 */
final class Business extends SettingsForm
{
    use HoursActions;

    public const string IDENT = 'business';
    public const string NAME = 'Business details';
    public const string GROUP = 'Content'; // 3.25: Business details moved from the Company group (gone) to Content
    public const string ICON = 'fakta';
    public const bool ADMIN_ONLY = false;
    public const string HUB = 'business';

    /** The fields only an administrator sees and saves (3.50 N135: the signature template goes into every colleague's replies). */
    public const array LEGAL = ['company_id', 'company_vat_id', 'company_register', 'company_representative', 'email_signature_template'];

    /**
     * The actions this screen answers – editors share it: the form and the opening hours, not the test e-mail or the
     * domain check of the shared form (3.61: the backups, updates and firewall of Settings are not even inherited any more).
     */
    public const array ACTIONS = ['list', 'save', 'hours_add', 'hours_delete', 'hours_sign', 'hours_apply', 'hours_discard'];

    public function handle(string $action): Response
    {
        return in_array($action, self::ACTIONS, true) ? parent::handle($action) : $this->error('Unknown action.', 404);
    }

    /** 4.2.0: "Save settings" is always in reach – a closed day filled in but not added yet is added with it, never dropped. */
    protected function actionSave(): Response
    {
        $typed = implode('', array_map(fn (string $name): string => trim($this->request->post($name)), ['exception_from', 'exception_to', 'exception_hours', 'exception_note']));
        if ($this->request->isPost() && $typed !== '') {
            $error = $this->addException();
            $this->app->session->flash($error === null ? 'ok' : 'chyba', $error ?? 'The exception is saved.');
        }

        return $this->saveDetails();
    }

    /** 4.3.1: "Add closed day" is a button of the same form – the hours and the details typed beside it are saved with the closed day. */
    protected function actionHoursAdd(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $error = $this->addException();
        $this->app->session->flash($error === null ? 'ok' : 'chyba', $error ?? 'The exception is saved.');

        return $this->saveDetails();
    }

    /** 4.7.0: saves the details; when the phone, e-mail or address changed, the next screen says once where the old one still stands. */
    private function saveDetails(): Response
    {
        $keys = array_keys(parent::fields('company')); // all of them – a value moved to another field is not an old one
        $now = fn (): array => array_combine($keys, array_map($this->app->settings()->get(...), $keys));
        $before = $now();
        $response = parent::actionSave();
        $changes = $this->request->isPost() ? OldDetails::changes($before, $now()) : [];
        if ($changes !== []) {
            $this->app->session->set('old_details', OldDetails::find($this->db, $changes, $this->place()) ?: null);
        }

        return $response;
    }

    /** How a place with an old detail is named and opened – null when this person may not open it. */
    private function place(): \Closure
    {
        $modules = $this->kernel->modules();
        $scope = $this->app->auth()->articleScope();
        $news = $scope === '' ? null : array_column($this->db->all('SELECT idc FROM {novinky} WHERE 1 = 1' . $scope), 'idc', 'idc');
        $kinds = ['page' => ['pages', 'Page'], 'news' => ['news', 'News item'], 'item' => ['collections', 'Item'], 'part' => ['parts', 'Site part'], 'popup' => ['popups', 'Pop-up'], 'component' => ['components', 'Component']];

        return function (array $text) use ($modules, $news, $kinds): ?array {
            [$module, $kind] = $kinds[$text['kind']];
            if (!isset($modules[$module]) || ($text['kind'] === 'news' && $news !== null && !isset($news[$text['target']['news']]))) {
                return null;
            }
            $name = $text['where'];
            $url = $text['edit'];
            if ($text['kind'] === 'part') {
                $type = $text['target']['part'];
                $name = t(\Kaleta\Builder\SiteParts::TYPES[$type][0] ?? $type) . ($text['variant'] !== '' ? ' – ' . $text['where'] : '') . ($text['language'] !== '' ? ' (' . strtoupper($text['language']) . ')' : '');
                $url .= '&' . http_build_query(['action' => 'builder', 'type' => $type, 'language' => $text['language'], 'variant' => $text['variant']]);
            }

            return ['label' => t($kind) . ': ' . $name . (isset($text['state']) ? ' – ' . t($text['state']) : ''), 'url' => $url];
        };
    }

    protected function view(string $template, string $heading, array $data = [], string $record = ''): Response
    {
        $found = $this->app->session->get('old_details');
        if ($template === 'list' && is_array($found)) {
            $this->app->session->set('old_details', null);
            $data['oldDetails'] = $found;
            $data['askClaude'] = MenuRequests::shown($this->kernel->modules());
        }

        return parent::view($template, $heading, $data, $record);
    }

    protected function tab(string $tab): string
    {
        return 'company';
    }

    protected function fields(string $tab): array
    {
        $fields = parent::fields($tab);

        return $this->app->auth()->isAdmin() ? $fields : array_diff_key($fields, array_flip(self::LEGAL));
    }
}
