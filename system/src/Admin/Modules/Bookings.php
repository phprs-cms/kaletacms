<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Admin\TimeField;
use Kaleta\Core\Booking;
use Kaleta\Core\EnquiryVisibility;
use Kaleta\Core\Response;
use Kaleta\Core\Routes;

/**
 * Online booking of appointments (3.0, Core\Booking): the upcoming bookings by day with filters, the detail with done /
 * did not come / cancel, a manual booking (a customer who phoned), and – for administrators – the set-up: services, people
 * with their weekly hours and days off, and the settings (lead time, horizon, cancel deadline, reminder).
 *
 * Bookings hold personal data: a user needs the permission for this section (like Enquiries); they follow the enquiry
 * retention and Core\PersonalData finds and erases them.
 */
final class Bookings extends Module
{
    public const string IDENT = 'bookings';
    public const string NAME = 'Bookings';
    public const string GROUP = 'Workspace'; // 3.25: a daily inbox, moved from the Company group
    public const string ICON = 'rezervace';
    public const string EXTENSION = 'bookings'; // a feature (3.2): off on new installs, switched on by 0073 where a site uses it

    /** 3.15: bookings waiting for a confirmation that can still be accepted, as the Bookings screen counts them. */
    public static function badge(\Kaleta\Core\App $app): int
    {
        return Booking::waitingCount($app->db());
    }

    protected function actionList(): Response
    {
        try {
            Booking::purge($this->app); // opportunistic; the clean-up job does the same and is marked failed when it fails
        } catch (\Throwable $e) {
            \Kaleta\Core\ErrorLog::write(\Kaleta\Core\ErrorLog::exception($e)); // 4.0.11: the list still opens, the error is logged
        }
        $view = in_array($this->request->get('view'), ['dnes', 'minule', 'vse'], true) ? $this->request->get('view') : 'nadchazejici';
        $filter = match ($view) {
            'dnes' => ['from' => date('Y-m-d'), 'to' => date('Y-m-d'), 'status' => ''],
            'minule' => ['from' => date('Y-m-d', strtotime('-30 days')), 'to' => date('Y-m-d', strtotime('-1 day')), 'status' => ''],
            'vse' => ['from' => '', 'to' => '', 'status' => ''],
            default => ['from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+30 days')), 'status' => 'active'],
        };
        $filter['staff'] = $this->request->getInt('staff');
        $filter['service'] = $this->request->getInt('service');
        if (isset(Booking::STATUSES[$this->request->get('status')])) {
            $filter['status'] = $this->request->get('status');
        }
        $this->rememberFilter(['view' => $view === 'nadchazejici' ? '' : $view, 'staff' => $filter['staff'], 'service' => $filter['service'],
            'status' => $filter['status'] === 'active' ? '' : $filter['status']]);
        $byDay = [];
        foreach (Booking::list($this->db, $filter + ['limit' => 500, 'shown' => true]) as $b) {
            $byDay[substr((string) $b['starts_at'], 0, 10)][] = $b;
        }
        if ($view === 'minule' || $view === 'vse') {
            krsort($byDay);
        }
        $s = $this->app->settings();

        return $this->view('list', 'Bookings', ['byDay' => $byDay, 'shown' => $view, 'filter' => $filter, 'services' => Booking::services($this->db, false), 'staff' => Booking::staff($this->db, false),
            'settings' => ['lead' => $s->int('booking_lead_hours'), 'horizon' => $s->int('booking_horizon_days'), 'cancel' => $s->int('booking_cancel_hours'), 'reminder' => $s->int('booking_reminder_hours'), 'hold' => $s->int('booking_hold_hours'),
                'pendingThanks' => $s->get('booking_pending_thanks'), 'pendingMail' => $s->get('booking_pending_mail'), 'declinedMail' => $s->get('booking_declined_mail')],
            'waiting' => Booking::waitingCount($this->db), 'passed' => Booking::passedCount($this->db),
            // the set-up card (3.5): person → service → booking page, and a warning when visitors could book nothing soon
            'setup' => Booking::setup($this->db), 'noFreeTime' => Booking::noFreeTime($this->app),
            'months' => $s->int('enquiries_months'), 'expiry' => $s->get('enquiries_expiry') === 'anonymise' ? 'anonymise' : 'delete', 'isAdmin' => $this->app->auth()->isAdmin()]);
    }

    protected function actionDetail(): Response
    {
        $b = Booking::find($this->db, $this->request->getInt('id'));
        if ($b === null) {
            return $this->error('The booking does not exist.', 404);
        }

        $free = [];
        if ($b['status'] === 'pending' && ($service = Booking::service($this->db, (int) $b['service_id'])) !== null) {
            // the free times of the next days for this person, to propose from (no lead time, the booking's own hold ignored)
            $now = new \DateTimeImmutable();
            for ($i = 0; $i < 21 && count($free) < 30; $i++) {
                $day = $now->modify('+' . $i . ' days')->format('Y-m-d');
                foreach (array_keys(Booking::availability($this->app, $service, (int) $b['staff_id'], $day, $now, true, (int) $b['id'])) as $time) {
                    $free[] = $day . ' ' . $time;
                }
            }
        }

        $proposals = Booking::proposals($this->db, (int) $b['id']);
        // 3.49 B: an absence of the person's linked account over the booking or a proposed time – a label, nothing changes
        $away = in_array($b['status'], ['pending', 'confirmed'], true)
            ? Booking::awayAt($this->db, (int) $b['staff_id'], [[(string) $b['starts_at'], (string) $b['ends_at']], ...array_map(fn (array $p): array => [$p['starts_at'], $p['ends_at']], $proposals)])
            : array_fill(0, count($proposals) + 1, false);

        return $this->view('detail', t('Booking') . ' #' . $b['id'], ['b' => $b, 'deadline' => Booking::cancelDeadline($this->app->settings(), $b),
            'proposals' => $proposals, 'free' => array_slice($free, 0, 60), 'away' => $away,
            // 3.28: the customer of the booking (Customers), or "Link to a contact" for one from before 3.28
            'contactBox' => Contacts::box($this->app, $this->kernel->modules(), 'booking', (int) $b['id'], isset($b['contact_id']) ? (int) $b['contact_id'] : null,
                $b['anonymised_at'] === null && \Kaleta\Core\PersonalData::normalise((string) $b['email']) !== null)]);
    }

    /** Accept a pending booking: it becomes confirmed and the customer gets the confirmation. */
    protected function actionConfirm(): Response
    {
        $id = $this->request->postInt('id');
        $b = $this->request->isPost() ? Booking::find($this->db, $id) : null;
        if ($b === null) {
            return $this->back();
        }
        $error = Booking::confirm($this->app, $b, 'admin');

        return $this->back($error ?? ((string) $b['email'] !== '' ? 'The booking is accepted and the customer got the confirmation.' : 'The booking is accepted.'), 'detail', ['id' => $id], $error === null ? 'ok' : 'chyba');
    }

    /** Decline a pending booking: the time is free again, the customer is told (with the optional message). */
    protected function actionDecline(): Response
    {
        $id = $this->request->postInt('id');
        $b = $this->request->isPost() ? Booking::find($this->db, $id) : null;
        if ($b === null) {
            return $this->back();
        }
        $done = Booking::decline($this->app, $b, $this->request->post('message'), 'admin');

        return $this->back($done ? 'The request is declined and the customer was told by e-mail.' : 'Only a booking waiting for confirmation can be declined.', 'detail', ['id' => $id], $done ? 'ok' : 'chyba');
    }

    /** Propose one to three other times: the customer picks one with the link in the e-mail. */
    protected function actionPropose(): Response
    {
        $id = $this->request->postInt('id');
        $b = $this->request->isPost() ? Booking::find($this->db, $id) : null;
        if ($b === null) {
            return $this->back();
        }
        $error = Booking::propose($this->app, $b, array_map('strval', $this->request->postList('slots')), $this->request->post('message'), 'admin');

        return $this->back($error ?? 'The other times were sent to the customer.', 'detail', ['id' => $id], $error === null ? 'ok' : 'chyba');
    }

    /** Done, did not come, or cancel (the customer gets an e-mail). */
    protected function actionStatus(): Response
    {
        $id = $this->request->postInt('id');
        $b = $this->request->isPost() ? Booking::find($this->db, $id) : null;
        if ($b === null) {
            return $this->back();
        }
        $status = $this->request->post('stav');
        if ($status === 'cancelled') {
            return $this->back(Booking::cancel($this->app, $b, 'admin') ? ((string) $b['email'] !== '' ? 'The booking is cancelled and the customer was told by e-mail.' : 'The booking is cancelled.') : 'Only a confirmed booking can be cancelled.', 'detail', ['id' => $id], 'ok');
        }

        return $this->back(Booking::setStatus($this->app, $b, $status) ? 'Saved.' : 'Only a confirmed booking can be marked.', 'detail', ['id' => $id]);
    }

    /** Blanks the person in one booking and keeps the row (Core\Booking::anonymise). */
    protected function actionAnonymise(): Response
    {
        $id = $this->request->postInt('id');
        if ($this->request->isPost()) {
            Booking::anonymise($this->app, $id);
        }

        return $this->back('The booking was anonymised – the row stays for statistics without the person.', 'detail', ['id' => $id]);
    }

    /**
     * A manual booking: a customer who phoned or walked in. What a refused save left in the session is shown once; without
     * it the form starts from ?contact=<id> or ?enquiry=<id> (4.0.6). Opening the form writes nothing.
     */
    protected function actionNew(): Response
    {
        $refused = $this->app->session->get('booking_form');
        $this->app->session->remove('booking_form'); // never in the next customer's booking

        return $this->view('new', 'New booking', ['services' => Booking::services($this->db), 'staff' => Booking::staff($this->db), 'old' => is_array($refused) ? $refused : $this->customerFromAddress(),
            'customers' => isset($this->kernel->modules()[Contacts::IDENT])]);
    }

    /**
     * 4.0.6: the "Book an appointment" link of a customer or an enquiry for a person who may open Bookings; null otherwise.
     *
     * @param array<string, class-string<Module>> $modules the modules the signed-in person may open (Kernel::modules())
     * @param 'contact'|'enquiry' $from
     */
    public static function newUrl(\Kaleta\Core\App $app, array $modules, string $from, int $id): ?string
    {
        return isset($modules[self::IDENT]) ? $app->url('admin.php?module=' . self::IDENT . '&action=new&' . $from . '=' . $id) : null;
    }

    /**
     * The name, e-mail and phone of the customer or the enquiry in the address – only what the signed-in person may open in
     * its own section, never a spam or an anonymised record. Anything else gives the same empty form, so a number in the
     * address does not even tell whether the record exists.
     *
     * @return array{jmeno?: string, email?: string, telefon?: string}
     */
    private function customerFromAddress(): array
    {
        $modules = $this->kernel->modules();
        $contactId = $this->request->getInt('contact');
        if ($contactId > 0) {
            $c = isset($modules[Contacts::IDENT]) ? \Kaleta\Core\Contacts::find($this->db, $contactId) : null;

            return $c === null || $c['anonymised_at'] !== null ? [] : ['jmeno' => $c['name'], 'email' => $c['email'], 'telefon' => $c['phone']];
        }
        $enquiryId = $this->request->getInt('enquiry');
        if ($enquiryId <= 0 || !isset($modules[Enquiries::IDENT])) {
            return [];
        }
        $p = $this->db->one('SELECT email, data FROM {poptavky} WHERE idp = ? AND anonymizovano IS NULL AND ' . EnquiryVisibility::NOT_SPAM
            . ' AND ' . EnquiryVisibility::visible($this->db, $this->app->settings(), isset($modules[\Kaleta\Core\Applications::SECTION])), [$enquiryId]);
        if ($p === null) {
            return [];
        }
        // the fields of a form are the site's own: the name and the phone are found as for the customer record of an enquiry
        $person = \Kaleta\Core\Contacts::fromFields(json_decode((string) $p['data'], true) ?: [], (string) $p['email']);

        return ['jmeno' => $person['name'], 'email' => (string) $p['email'], 'telefon' => $person['phone']];
    }

    protected function actionCreate(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $r = $this->request;
        $input = ['service_id' => $r->postInt('sluzba'), 'staff_id' => $r->postInt('osoba'), 'slot' => trim($r->post('den')) . ' ' . (TimeField::parse($r->post('cas')) ?? $r->post('cas')), 'name' => $r->post('jmeno'), 'email' => $r->post('email'),
            'phone' => $r->post('telefon'), 'note' => $r->post('poznamka'), 'source' => 'admin', 'language' => '', 'by' => 'admin'];
        [$booking, $error] = Booking::book($this->app, $input);
        if ($booking === null) {
            $this->app->session->set('booking_form', ['sluzba' => $input['service_id'], 'osoba' => $input['staff_id'], 'den' => $r->post('den'), 'cas' => $r->post('cas'), 'jmeno' => $input['name'], 'email' => $input['email'], 'telefon' => $input['phone'], 'poznamka' => $input['note']]);

            return $this->back(match ($error) {
                'taken' => 'This time is not free for the chosen person – pick another time.',
                'service' => 'Choose a service.',
                'slot' => TimeField::parse($r->post('cas')) === null ? t(TimeField::NOT_UNDERSTOOD, mb_strimwidth($r->post('cas'), 0, 20, '…')) : 'Enter the day as YYYY-MM-DD and the time as HH:MM.',
                'email' => 'Enter a valid e-mail address, or leave it empty.',
                'phone' => 'Enter a valid phone number, or leave it empty.',
                default => 'Enter the name of the customer.',
            }, 'new', [], 'chyba');
        }
        $this->app->session->set('booking_form', null);

        return $this->back((string) $booking['email'] !== '' ? 'The booking is saved and the confirmation was sent to the customer.' : 'The booking is saved.', 'detail', ['id' => (int) $booking['id']]);
    }

    /* ---------- the set-up (administrators) ---------- */

    private function adminOnly(): ?Response
    {
        return $this->app->auth()->isAdmin() ? null : $this->error('Only an administrator changes the booking set-up.', 403);
    }

    protected function actionServices(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $id = $this->request->getInt('id');

        return $this->view('services', 'Services', ['services' => Booking::services($this->db, false), 'staff' => Booking::staff($this->db, false), 'edit' => $id > 0 ? Booking::service($this->db, $id) : ($this->request->get('new') !== '' ? [] : null)]);
    }

    protected function actionServiceSave(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        if (!$this->request->isPost()) {
            return $this->back('', 'services');
        }
        $r = $this->request;
        $result = Booking::saveService($this->app, ['name' => $r->post('name'), 'duration_min' => $r->postInt('duration_min'), 'buffer_min' => $r->postInt('buffer_min'), 'price_text' => $r->post('price_text'),
            'description' => $r->post('description'), 'active' => $r->postBool('active'), 'requires_confirmation' => $r->postBool('requires_confirmation'), 'sort_order' => $r->postInt('sort_order'), 'staff' => array_map('intval', $r->postList('staff'))], $r->postInt('id'));

        return is_string($result) ? $this->back($result, 'services', $r->postInt('id') > 0 ? ['id' => $r->postInt('id')] : ['new' => 1], 'chyba') : $this->back('The service is saved.', 'services');
    }

    protected function actionServiceDelete(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $error = $this->request->isPost() ? Booking::deleteService($this->app, $this->request->postInt('id')) : null;

        return $this->back($error ?? 'The service is deleted.', 'services', [], $error === null ? 'ok' : 'chyba');
    }

    protected function actionStaff(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }

        return $this->view('staff', 'People', ['staff' => Booking::staff($this->db, false), 'services' => Booking::services($this->db, false), 'offs' => Booking::offs($this->db, null),
            'unlinked' => Booking::unlinkedCount($this->db)]); // 3.49 B: an absence in an account closes only linked people's times
    }

    /**
     * 3.49 B ("Link by e-mail"): every booking person without an account whose e-mail is the e-mail of exactly one active
     * account is linked to it – so an absence in that account closes their times. An ambiguous address is left.
     */
    protected function actionStaffLink(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $linked = $this->request->isPost() ? Booking::linkByEmail($this->app) : 0;

        return $this->back(t('%d people were linked to their accounts.', $linked), 'staff');
    }

    protected function actionStaffEdit(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $id = $this->request->getInt('id');
        $member = $id > 0 ? Booking::member($this->db, $id) : [];
        if ($member === null) {
            return $this->error('The person does not exist.', 404);
        }
        $hours = $id > 0 ? Booking::hours($this->db, $id) : [];
        if ($id === 0 && array_filter(\Kaleta\Core\Hours::week($this->app->settings())) === []) {
            $hours = Booking::STARTER_HOURS; // no opening hours to fall back on: a new person starts Mon–Fri 9–17, not with an empty calendar (3.5)
        }
        $days = array_combine(array_keys(Booking::WEEKDAYS), array_keys(Booking::WEEKDAYS));
        $text = fn (array $hours): array => array_map(fn (int $d): string => \Kaleta\Core\Hours::rangesText($hours[$d] ?? []), $days);
        $serviceHours = $id > 0 ? Booking::serviceHours($this->db, $id) : [];

        return $this->view('staff_edit', $member === [] ? 'New person' : (string) $member['name'], ['m' => $member, 'services' => Booking::services($this->db, false),
            'hours' => $text($hours),
            'serviceHours' => array_map($text, $serviceHours),
            'offs' => $id > 0 ? Booking::offs($this->db, $id) : [], 'siteWeek' => \Kaleta\Core\Hours::week($this->app->settings()),
            // 3.49 B: the absences of the linked account (days only – never the reason or the deputy); they close this person's times
            'absences' => (int) ($member['user_id'] ?? 0) > 0 ? array_map(fn (array $a): array => ['from' => $a['starts_on'], 'to' => $a['ends_on']], \Kaleta\Core\Absences::upcoming($this->db, (int) $member['user_id'])) : [],
            'users' => $this->db->pairs("SELECT idu, IF(jmeno = '', user, jmeno) FROM {uzivatele} WHERE blokovat = 0 ORDER BY 2")]);
    }

    protected function actionStaffSave(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        if (!$this->request->isPost()) {
            return $this->back('', 'staff');
        }
        $r = $this->request;
        $hours = [];
        foreach (array_keys(Booking::WEEKDAYS) as $d) {
            $hours[$d] = $r->post('hours_' . $d);
        }
        $id = $r->postInt('id');
        $serviceHours = [];
        foreach ($r->postList('services') as $serviceId) {
            foreach (array_keys(Booking::WEEKDAYS) as $d) {
                $serviceHours[(int) $serviceId][$d] = $r->post('hours_' . (int) $serviceId . '_' . $d);
            }
        }
        $result = Booking::saveStaff($this->app, ['name' => $r->post('name'), 'email' => $r->post('email'), 'active' => $r->postBool('active'), 'user_id' => $r->postInt('user_id'), 'sort_order' => $r->postInt('sort_order'),
            'services' => array_map('intval', $r->postList('services')), 'hours' => $hours, 'service_hours' => $serviceHours], $id);
        if (is_string($result)) {
            return $this->back($result, 'staff_edit', $id > 0 ? ['id' => $id] : [], 'chyba');
        }

        return $this->back('The person is saved.', 'staff_edit', ['id' => (int) $result['id']]);
    }

    protected function actionStaffDelete(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $error = $this->request->isPost() ? Booking::deleteStaff($this->app, $this->request->postInt('id')) : null;

        return $this->back($error ?? 'The person is removed.', 'staff', [], $error === null ? 'ok' : 'chyba');
    }

    /** A day off for one person (from their form) or for everyone (from the People list). */
    protected function actionOffSave(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $staffId = $this->request->postInt('staff_id');
        $error = $this->request->isPost() ? Booking::saveOff($this->app, $staffId, $this->request->post('off_from'), $this->request->post('off_to'), $this->request->post('note')) : null;

        return $this->back($error ?? 'The day off is saved.', $staffId > 0 ? 'staff_edit' : 'staff', $staffId > 0 ? ['id' => $staffId] : [], $error === null ? 'ok' : 'chyba');
    }

    protected function actionOffDelete(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        $staffId = $this->request->postInt('staff_id');
        if ($this->request->isPost()) {
            Booking::deleteOff($this->app, $this->request->postInt('id'));
        }

        return $this->back('The day off is removed.', $staffId > 0 ? 'staff_edit' : 'staff', $staffId > 0 ? ['id' => $staffId] : []);
    }

    /**
     * Step 3 of the set-up (3.5): a page with the Booking element, opened in the builder. It stays hidden until it is
     * published there, then it goes on the site and into the navigation (Modules\Pages::visibility).
     */
    protected function actionBookPage(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $settings = $this->app->settings();
        $title = \Kaleta\Core\Language::runWith(\Kaleta\Core\Language::ofContent($settings, ''), fn (): string => t('Booking')); // in the site's language
        // a narrow section with the page heading and the Booking element (0 = the visitor picks the service)
        [$build] = \Kaleta\Builder\Build::sanitize(['deti' => [\Kaleta\Builder\Build::fresh('sekce', ['sirka' => 'uzka'], [
            ['znacka' => 'h1'] + \Kaleta\Builder\Build::fresh('nadpis', ['text' => e($title)]),
            \Kaleta\Builder\Build::fresh(\Kaleta\Builder\Elements\Booking::TYPE),
        ])]]);
        $slug = \Kaleta\Core\Slug::makeUnique(slugify($title, 110), fn (string $a): bool => Routes::slugReserved($a, $this->db)
            || \Kaleta\Core\Slug::taken($this->db, 'stranky', $a, '') || $this->db->value('SELECT 1 FROM {kolekce} WHERE seo_link = ?', [$a]) !== null, 120);
        $id = $this->db->insert('stranky', ['titulek' => $title, 'seo_link' => $slug, 'text' => '', 'zobrazit' => 0, 'show_on_publish' => 1, 'v_menu' => 1,
            'stavba_koncept' => \Kaleta\Builder\Build::toJson($build), 'zmeneno' => date('Y-m-d H:i:s')]);
        \Kaleta\Core\Menu::setPage($this->db, $id, '', true);
        \Kaleta\Core\ChangeLog::write($this->app, 'bookings', 'booking page created', $title);

        return Response::redirect($this->app->url('admin.php?module=pages&action=builder&id=' . $id));
    }

    /** Lead time, horizon, cancel deadline and the reminder. */
    protected function actionSettings(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        if (!$this->request->isPost()) {
            return $this->back(); // 3.48 review: the form is on the list – a GET saves nothing and says nothing
        }
        $s = $this->app->settings();
        // the same limits as update_settings over MCP (Booking::settingValue); a field left out of the form keeps its value
        foreach (['booking_lead_hours' => 'lead', 'booking_horizon_days' => 'horizon', 'booking_cancel_hours' => 'cancel', 'booking_reminder_hours' => 'reminder', 'booking_hold_hours' => 'hold'] as $key => $field) {
            $s->set($key, Booking::settingValue($key, (string) $this->request->postInt($field)) ?? $s->get($key));
        }
        foreach (['booking_pending_thanks' => 'pending_thanks', 'booking_pending_mail' => 'pending_mail', 'booking_declined_mail' => 'declined_mail'] as $key => $field) {
            $s->set($key, Booking::settingValue($key, $this->request->post($field)) ?? '');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'bookings', 'settings', '');

        return $this->back('Booking settings saved.');
    }
}
