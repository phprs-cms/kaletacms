<?php

declare(strict_types=1);

/* ---------- 3.61 ADMIN-3: the screens built on the settings form answer only their own actions; SCOPE-5: the Claude hub follows the switch ---------- */
use Kaleta\Admin\Module as A361Module;

// the actions a module answers: every actionXxx it has, by its canonical name (Module::methodFor)
$a361Actions = function (string $class): array {
    $module = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $actions = [];
    foreach ((new ReflectionClass($class))->getMethods() as $method) {
        if (preg_match('/^action[A-Z]/', $method->name)) {
            $action = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', substr($method->name, 6)));
            if (A361Module::methodFor($module, $action) !== null) {
                $actions[] = $action;
            }
        }
    }
    sort($actions);

    return $actions;
};
check('3.61 ADMIN-3: Features, Claude settings, System status and Business details answer the shared form and their own actions – never the backups, updates or console of Settings', [
    $a361Actions(Kaleta\Admin\Modules\Extensions::class),
    $a361Actions(Kaleta\Admin\Modules\ClaudeSettings::class),
    $a361Actions(Kaleta\Admin\Modules\Status::class),
    $a361Actions(Kaleta\Admin\Modules\Business::class),
], [
    ['domain_check', 'list', 'save', 'test_mail'],
    ['domain_check', 'instructions_seen', 'list', 'save', 'test_mail'],
    ['config_permissions', 'delete_log', 'domain_check', 'list', 'save', 'test_mail', 'user_ini'],
    ['domain_check', 'hours_add', 'hours_apply', 'hours_delete', 'hours_discard', 'hours_sign', 'list', 'save', 'test_mail'],
]);
$a361Settings = $a361Actions(Kaleta\Admin\Modules\Settings::class);
check('3.61 ADMIN-3: Settings keeps every action, its old addresses of the hours and the server fixes included; the screens stay admin-only but Business details', [
    array_values(array_diff(['backup', 'restore_backup', 'update', 'fleet_pair', 'firewall_unblock', 'time_zone', 'retention', 'hours_sign', 'hours_delete', 'config_permissions', 'user_ini', 'delete_log', 'test_mail', 'domain_check', 'save'], $a361Settings)),
    array_map(fn (string $c): bool => $c::ADMIN_ONLY, [Kaleta\Admin\Modules\Settings::class, Kaleta\Admin\Modules\Extensions::class, Kaleta\Admin\Modules\ClaudeSettings::class, Kaleta\Admin\Modules\Status::class, Kaleta\Admin\Modules\Business::class]),
    Kaleta\Admin\Modules\Business::ACTIONS,
], [[], [true, true, true, true, false], ['list', 'save', 'hours_add', 'hours_delete', 'hours_sign', 'hours_apply', 'hours_discard']]);
check('3.61 ADMIN-3: the public demo still recognises every settings screen and locks what none of them offers', [
    array_map(fn (string $ident): bool => Kaleta\Core\Demo::blocksAdmin($ident, 'fleet_pair', '', true), ['settings', 'status', 'extensions', 'claude_settings', 'business']),
    array_map(fn (string $ident): bool => Kaleta\Core\Demo::blocksAdmin($ident, 'list', '', false), ['settings', 'status', 'extensions', 'claude_settings', 'business']),
], [[true, true, true, true, true], [false, false, false, false, false]]);

// SCOPE-5: Ask Claude, the scheduled runs and the notebook leave the menu and the Claude hub while the connection is off –
// as every module of a switched-off feature (Kernel::modules); Claude settings and the sessions stay
$a361Hub = fn (array $idents): string => Kaleta\Admin\Hubs::tabs('claude', array_fill_keys($idents, A361Module::class), 'claude_settings', '', fn (string $u): string => $u);
check('3.61 SCOPE-5: Requests, Schedules and Notebook belong to the claude feature; with it off the hub shows only Claude settings and the sessions', [
    array_map(fn (string $c): string => $c::EXTENSION, [Kaleta\Admin\Modules\Requests::class, Kaleta\Admin\Modules\Schedules::class, Kaleta\Admin\Modules\Notebook::class, Kaleta\Admin\Modules\ClaudeSettings::class]),
    substr_count($a361Hub(['claude_settings', 'changelog']), '<a '),
    substr_count($a361Hub(['claude_settings', 'changelog', 'requests', 'schedules', 'notebook']), '<a '),
], [['claude', 'claude', 'claude', ''], 2, 5]);
