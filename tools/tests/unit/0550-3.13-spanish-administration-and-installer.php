<?php

declare(strict_types=1);

/* ---------- 3.13: Spanish administration and installer ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$jsDictionary = unit_js_dictionary(...);
// 3.60 (TESTS-15): the completeness of the Spanish admin, its scripts and installer (and the tú register) is checked in 5650
check('3.13: Spanish is an admin and installation language; its dictionaries load, English fills nothing in', [
    Kaleta\Core\Language::ADMIN_LANGUAGES['es'] ?? null, count($jsDictionary(KALETA_ROOT . '/image/jazyky/admin-es.js')) > 2500,
    Kaleta\Core\Language::runWith('es', fn (): string => t('Settings') . '|' . t('Sign out') . '|' . t('Draft'), 'admin-'),
    Kaleta\Core\Language::runWith('es', fn (): string => t('Database') . '|' . t('Kaleta installation'), 'install-'),
    Kaleta\Core\Language::runWith('es', fn (): string => t('datum_format'), 'admin-'),
], ['Español', true, 'Ajustes|Cerrar sesión|Borrador', 'Base de datos|Instalación de Kaleta', 'd/m/Y']);

check('2.10: alert e-mails – errors and the warnings that need the owner, not every warning', array_column(Kaleta\Core\Alerts::worth([
    ['id' => 1, 'created_at' => '', 'type' => 'backup.failed', 'severity' => 'error', 'message' => '', 'data' => []],
    ['id' => 2, 'created_at' => '', 'type' => 'firewall.blocked', 'severity' => 'warning', 'message' => '', 'data' => []],
    ['id' => 3, 'created_at' => '', 'type' => 'content.review', 'severity' => 'warning', 'message' => '', 'data' => []],
    ['id' => 4, 'created_at' => '', 'type' => 'notfound.spike', 'severity' => 'warning', 'message' => '', 'data' => []]]), 'id'), [1, 3, 4]);
