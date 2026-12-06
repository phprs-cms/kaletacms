<?php

declare(strict_types=1);

namespace Kaleta\Mcp\Handlers;

use Kaleta\Core\Backup;
use Kaleta\Core\Events;
use Kaleta\Core\Health;
use Kaleta\Core\Language;
use Kaleta\Core\Scheduler;
use Kaleta\Mcp\Schema;

/**
 * MCP tools for a site that runs itself (2.8): its health and what happened on it. Part of Mcp\Tools.
 *
 * @phpstan-ignore trait.unused
 */
trait HealthTools
{
    /**
     * The MCP definitions of the tools in this trait (3.49 P0): stored name => [description, input schema]. Tools::definitions()
     * lists them in the order of Tools::ORDER; the English names and texts are in Translator, the annotations in Catalog.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function healthToolsDefinitions(): array
    {
        return [
            'get_health' => ['The health of the site in one read (administrators, read-only): the overall status and every check that is not fine (server, database, security, mail, backups, updates, domain…), the background jobs with their last run and failures in a row, when cron last ran, the last backup and the problem events of the last 7 days. Use it before you diagnose anything.', Schema::object([])],
            'list_events' => ['What happened on the site (administrators, read-only): enquiries received, publishing, backups, updates, failed e-mail and webhooks, 404 spikes, background job failures and recoveries. Oldest first after since_id – keep next_since_id to ask only for what is new next time. No personal data.',
                Schema::object(['since_id' => Schema::number('only events after this id (from next_since_id of the previous call); 0 = from the start'), 'days' => Schema::number('without since_id: only the last N days (1–180)'),
                    'types' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'types or prefixes ending with a dot, e.g. ["backup.", "enquiry.received"]'],
                    'min_severity' => Schema::text('info (default) | warning | error'), 'limit' => Schema::number('1–200, default 50')])],
        ];
    }

    /** get_health */
    private function toolGetHealth(string $name, array $a): mixed
    {
        if (!$this->app->auth()->isAdmin()) {
            throw new \DomainException('The health of the site is for administrators.');
        }
        $db = $this->app->db();
        // 3.56 (D3), review: an on-demand admin call – Claude checks a fix with it, so the list filters are at most a minute old
        \Kaleta\Builder\ListFilters::refresh($this->app, 60);
        $checks = Language::runWith('en', fn (): array => Health::checks($this->app), 'admin-'); // as System status in an English administration (the group names are Czech keys of the admin dictionary)
        $backup = Backup::listLocal()[0] ?? null; // 3.31.1: the last backup made here, never an uploaded copy (….enc)
        $cron = $this->app->settings()->int('tasks_last_run');
        $update = (new \Kaleta\Core\Updater($this->app->settings()))->state(); // remembered from the checks above, no new request

        return [
            'status' => ['ok' => 'ok', 'varovani' => 'warning', 'chyba' => 'error'][Health::summary($checks)],
            'kaleta_version' => KALETA_VERSION,
            // 3.8 (D3): the release channel (latest | stable | custom), the version it offers, and the stable version a stable site is already past
            // 3.15: the next major version on its own update source – offered only, the administrator installs it
            'update' => ['channel' => $update['channel'], 'available' => $update['nova']['verze'] ?? $update['vyzaduje_php']['verze'] ?? $update['vyzaduje_rozsireni']['verze'] ?? null, 'ahead_of_stable' => $update['ahead_of'],
                'major_available' => \Kaleta\Core\Updater::nextMajor($this->app->settings())['verze'] ?? null, 'behind_days' => \Kaleta\Core\Updater::behindDays($update)],
            'problems' => array_values(array_map(fn (array $c): array => ['group' => $c['skupina'], 'check' => $c['nazev'], 'status' => $c['stav'] === 'chyba' ? 'error' : 'warning', 'detail' => strip_tags((string) $c['info'])],
                array_filter($checks, fn (array $c): bool => $c['stav'] !== 'ok'))),
            'jobs' => array_map(fn (array $j): array => ['job' => $j['name'], 'last_run' => $j['last_run'], 'failures_in_a_row' => $j['failures'], 'last_error' => $j['last_error'] !== '' ? $j['last_error'] : null], Scheduler::overview($db, $this->app->settings())),
            'cron_last_run_minutes' => $cron > 0 ? (int) floor((time() - $cron) / 60) : null,
            // 3.9: the mail service the site sends through (null = another SMTP server or the host's mail()) – never its credentials
            'mail_service' => \Kaleta\Core\MailServices::name(\Kaleta\Core\MailServices::current($this->app->settings())) ?: null,
            'last_backup' => $backup !== null ? date('Y-m-d H:i', (int) $backup['cas']) : null,
            'events_last_7_days' => Events::problems($db, 168),
            // 3.18: whether Claude is connected (Core\ClaudeConnection): state off | none | idle | active, the last call, how
            // requests are picked up (automatic | manual | stalled), the earliest end of a connection
            'claude_connection' => \Kaleta\Core\ClaudeConnection::summary(\Kaleta\Core\ClaudeConnection::status($db, $this->app->settings())),
            // 3.14–3.38 listed the checks of Ready for 4.0 here; 3.39 dropped them (the rename is not planned). The key stays
            // so an existing connection that reads it is not broken – MCP output is additive only.
            // 3.39 review L5: the 3.14–3.38 shape (status, checks) stays next to planned, so a reader of status or checks keeps working
            'ready_for_4_0' => ['status' => 'ok', 'checks' => [], 'planned' => false, 'note' => 'Always ok from 4.0: this site already runs Kaleta 4, there is nothing to prepare.'],
            'next' => 'Fix what you can (e.g. with update_settings or the site audit) and tell the user what needs them: hosting, DNS or a password are theirs. list_events shows what happened.',
        ];
    }

    /** list_events */
    private function toolListEvents(string $name, array $a): mixed
    {
        if (!$this->app->auth()->isAdmin()) {
            throw new \DomainException('The events of the site are for administrators.');
        }
        $types = array_values(array_filter(array_map(fn ($t): string => trim((string) $t), is_array($a['types'] ?? null) ? $a['types'] : []), fn (string $t): bool => preg_match('/^[a-z_]+(\.[a-z_]*)?$/D', $t) === 1));
        $severity = in_array($a['min_severity'] ?? 'info', Events::SEVERITIES, true) ? (string) ($a['min_severity'] ?? 'info') : 'info';
        $limit = max(1, min(200, (int) ($a['limit'] ?? 50)));
        $since = (int) ($a['since_id'] ?? 0);
        $db = $this->app->db();
        if ($since <= 0 && ($a['days'] ?? null) !== null) {
            $since = (int) $db->value('SELECT COALESCE(MAX(id), 0) FROM {events} WHERE created_at < ?', [\Kaleta\Core\Clock::at('-' . max(1, min(180, (int) $a['days'])) . ' days')]);
        }
        $events = Events::since($db, $since, $types, $limit, $severity);

        return ['events' => $events, 'next_since_id' => $events !== [] ? end($events)['id'] : $since, 'more' => count($events) === $limit,
            'types' => array_keys(Events::TYPES)];
    }
}
