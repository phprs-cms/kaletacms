<?php
/**
 * 4.6.0: "Ask Claude" at a row of Pages, News or collection items – a link to a new request about that record. The row prints it
 * twice, beside its first action and in its ⋯ menu; image/admin.css shows only the one there is room for. '' where the person has
 * no requests. Usage: $ask = require …; $ask($app, $modules)('page:12', $title).
 */
use Kaleta\Admin\MenuRequests;
use Kaleta\Core\App;

return function (App $app, array $modules): Closure {
    $icon = MenuRequests::shown($modules) ? (require __DIR__ . '/icons.php')('komentare') : '';

    return fn (string $about, string $title, string $class = 'navigace zeptat-se'): string => $icon === '' ? '' : '<a class="' . $class . '" href="' . e($app->url('admin.php?module=requests&action=new&about=' . $about))
        . '" aria-label="' . e(t('Ask Claude about %s', $title)) . '" title="' . e(t('Ask Claude about %s', $title)) . '">' . $icon . '<span>' . e(t('Ask Claude')) . '</span></a>';
};
