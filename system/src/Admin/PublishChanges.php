<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Build;
use Kaleta\Builder\SampleContent;
use Kaleta\Core\ChangeLog;
use Kaleta\Core\Response;
use Kaleta\Core\UntouchedDrafts;

/**
 * The bulk actions of Modules\Pages that put something on the site (4.3.3): "Publish the changes" does what the builder's
 * Publish does (BuilderActions), "Show on the site" only makes hidden pages visible.
 */
trait PublishChanges
{
    /**
     * "Publish the changes": publishes the draft of each selected page exactly as the builder does (publishBuild – the
     * guards, versions, change log and cache). A page is left out and named when there is nothing to publish, when somebody
     * changed the draft after the list was opened, or when a guard refuses it.
     *
     * @param list<string> $selected "id:version" of the draft as the list showed it
     */
    private function publishChanges(array $selected): Response
    {
        $draftTab = ['status' => 'draft'];
        if ($selected === []) {
            return $this->nothingSelected('', $draftTab);
        }
        if (!$this->app->auth()->canPublish()) {
            return $this->back('Only an editor or administrator can publish. Your changes stay saved as a draft.', '', $draftTab, 'chyba');
        }
        $live = $hidden = $samples = $nothing = $changed = $refused = [];
        foreach ($selected as $value) {
            [$id, $version] = explode(':', $value, 2) + [1 => ''];
            $id = (int) $id;
            $page = $this->loadPage($id);
            if ($page === null || $page['stavba_koncept'] === null || UntouchedDrafts::pages($this->db, [$id]) !== []) {
                $title = $page['titulek'] ?? $this->db->value('SELECT titulek FROM {stranky} WHERE ids = ?', [$id]);
                if ($title !== null) {
                    $nothing[] = (string) $title;
                }
                continue;
            }
            if (!hash_equals(substr(hash('sha256', $page['stavba_koncept']), 0, 16), $version)) {
                $changed[] = $page['titulek'];
                continue;
            }
            if ($this->publishBuild($this->buildTarget($page)) !== null) {
                $refused[] = $page['titulek'];
                continue;
            }
            if ($this->loadPage($id)['zobrazit'] ?? false) {
                $live[] = $page['titulek'];
            } else {
                $hidden[] = $page['titulek'];
            }
            if (SampleContent::find(Build::fromJson($page['stavba_koncept']) ?? []) !== []) {
                $samples[] = $page['titulek'];
            }
        }
        $message = implode(' ', array_filter([
            $live !== [] ? t('The changes are on the site: %s.', self::names($live)) : '',
            $hidden !== [] ? t('Published, but the page itself is still hidden: %s.', self::names($hidden)) : '',
            $live !== [] && $this->showsDraftLook() ? t($this->app->auth()->isAdmin() ? 'The changed look is still a draft – publish it in Site appearance.' : 'The changed look is still a draft – an administrator publishes it.') : '', // as the builder's Publish says
            $samples !== [] ? t('Sample texts or [placeholders] are still in: %s.', self::names($samples)) : '',
            $changed !== [] ? t('Left out, somebody has changed it since you opened the list: %s.', self::names($changed)) : '',
            $nothing !== [] ? t('Left out, there is nothing to publish: %s.', self::names($nothing)) : '',
            $refused !== [] ? t('Left out, the change concerns a job application form and only a user who may open Applications can publish it: %s.', self::names($refused)) : '',
        ]));
        $waiting = (bool) $this->db->value('SELECT 1 FROM {stranky} WHERE ' . self::statusCondition('draft', UntouchedDrafts::without(UntouchedDrafts::pages($this->db))) . ' LIMIT 1');

        return $this->back($message, '', $waiting ? $draftTab : [], $live !== [] || $hidden !== [] ? 'ok' : 'chyba');
    }

    /**
     * The answer to "Show on the site": the pages that are visible now, and whose changes still wait for publishing.
     *
     * @param list<string> $shown titles of the pages made visible
     * @param list<string> $drafts titles of the selected pages with unpublished changes
     */
    private function shownAnswer(array $shown, int $visible, int $skipped, array $drafts): Response
    {
        if ($shown === []) {
            ChangeLog::nothingChanged();
        }

        return $this->back(implode(' ', array_filter([
            $shown !== [] ? t('Now visible on the site: %s.', self::names($shown)) : '',
            $visible > 0 ? t('Already visible, left as they were: %d.', $visible) : '',
            $skipped > 0 ? t('Skipped: %d (no permission, or the home page).', $skipped) : '',
            $drafts !== [] ? t('Unpublished changes still wait on: %s. Publish them in Pages → Unpublished changes.', self::names($drafts)) : '',
        ])), '', [], $shown !== [] ? 'ok' : ($visible > 0 ? 'info' : 'chyba'));
    }

    /** Titles for a message, the first five of a long list. @param list<string> $titles */
    private static function names(array $titles): string
    {
        return implode(', ', array_slice($titles, 0, 5)) . (count($titles) > 5 ? ' ' . t('and %d more', count($titles) - 5) : '');
    }
}
