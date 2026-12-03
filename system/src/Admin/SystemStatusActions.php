<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Response;

/**
 * The fixes System status offers for the server (config.php permissions, a .user.ini, clearing the error log) – on System
 * status and on Settings, whose old addresses keep working (3.61, ADMIN-3).
 */
trait SystemStatusActions
{
    /** 3.19.1 (N83): config.php readable only by the site (0600, or 0640 – Core\Vault::configMode), from System status. */
    protected function actionConfigPermissions(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'health']);
        }
        if (!\Kaleta\Core\Vault::protectConfig()) {
            return $this->back(t('The server did not allow Kaleta to change the mode of config.php. Set it to 0600 (or 0640) in your FTP client or the hosting\'s file manager.'), '', ['tab' => 'health'], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'config.php permissions', sprintf('%04o', \Kaleta\Core\Vault::configMode()));

        return $this->back(t('config.php can now be read only by the site.'), '', ['tab' => 'health']);
    }

    /** 3.22 (C14): a .user.ini with larger upload limits in the site's folder (Core\UploadLimit), from System status. */
    protected function actionUserIni(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'health']);
        }
        $result = \Kaleta\Core\UploadLimit::write();
        if ($result !== 'written') {
            return $this->back(t('Kaleta could not write %s (%s). Raise the limits as System status describes.', \Kaleta\Core\UploadLimit::fileName(), match ($result) {
                'exists' => t('the file exists already'), 'not_writable' => t('the site\'s folder is not writable'), 'not_needed' => t('the limits are large enough'),
                'unsupported' => t('this server does not read the file'), default => t('the server refused to write it'),
            }), '', ['tab' => 'health'], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', \Kaleta\Core\UploadLimit::fileName(), implode(', ', array_map(fn (string $k, string $v): string => $k . ' = ' . $v, array_keys(\Kaleta\Core\UploadLimit::WANTED), \Kaleta\Core\UploadLimit::WANTED)));

        return $this->back(t('%s has been written. The host reads it within a few minutes – then the new limit appears in System status.', \Kaleta\Core\UploadLimit::fileName()), '', ['tab' => 'health']);
    }

    protected function actionDeleteLog(): Response
    {
        if ($this->request->isPost()) {
            foreach (\Kaleta\Core\ErrorLog::files() as $i => $log) {
                $i === 0 ? file_put_contents($log, '') : @unlink($log); // T1 (Q13): the rotated part goes too
            }
        }

        return $this->back('The error log is empty.', '', ['tab' => 'health']);
    }
}
