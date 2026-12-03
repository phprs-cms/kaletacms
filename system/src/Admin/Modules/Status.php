<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\SettingsForm;
use Kaleta\Admin\SystemStatusActions;

/**
 * System status (3.2: its own item under Site care, formerly a Settings tab – the same screen, checks and actions; 3.61:
 * only the actions of its own screen – the alerts and tokens, the server fixes, the test e-mail and the domain check).
 */
final class Status extends SettingsForm
{
    use SystemStatusActions;

    public const string IDENT = 'status';
    public const string NAME = 'System status';
    public const string GROUP = 'Site care';
    public const string ICON = 'puls';

    protected function tab(string $tab): string
    {
        return 'health';
    }
}
