<?php

declare(strict_types=1);

namespace Kaleta\Builder;

/**
 * The job-application-form analysis of builds (3.50 N132, 3.50.1 SEC-l1): which published application forms a new build
 * drops, re-addresses, hides or shadows (Builder\Publisher::guard) and whether a published build still shows one
 * (Builder\ApplicationFormWatch). Pure functions over build JSON; moved out of Build in 3.61 without a change of logic –
 * Build keeps the APPLICATION_* refusal texts; elementsOfType() and LOCKED_RECIPIENTS moved here with it, because
 * the 3.60 Build had them private and an update from 3.60 runs this class next to the old, already loaded Build.
 */
final class ApplicationForms
{
    /** The content fields of an application form that receive the applicants' data – locked with its Purpose (3.50 N132; the hidden copy since the 3.50 review). */
    public const array LOCKED_RECIPIENTS = ['prijemce', 'skryta_kopie'];

    /**
     * Also read by Builder\Build::sanitize(). Lives here, not in Build, since 3.61: during an update from 3.60 the old Build
     * (where it was private) is already loaded while the new ApplicationFormWatch runs this class (3.61 review).
     *
     * @return array<string, array<string, mixed>> id => element for all elements whose class meets the condition
     */
    public static function elementsOfType(array $build, callable $condition): array
    {
        $found = [];
        $walk = function (array $children) use (&$walk, &$found, $condition): void {
            foreach ($children as $p) {
                $className = is_array($p) ? Build::className((string) ($p['typ'] ?? '')) : null;
                if ($className !== null && $condition($className) && isset($p['id'])) {
                    $found[(string) $p['id']] = $p;
                }
                if (is_array($p['deti'] ?? null)) {
                    $walk($p['deti']);
                }
            }
        };
        $walk($build['deti'] ?? []);

        return $found;
    }

    /**
     * 4.1.2 (N172): the build as the locks have to read it where every Form takes applications – in the item template of a
     * jobs collection and in a component placed there (Publisher::everyFormIsApplication, the rule of Front\Forms): each Form
     * gets the Purpose, and an element placing a component that holds a Form ($components) is read as such a form whose
     * recipients are the component, so swapping the component is a change of the recipients. Only to compare with, never
     * stored. Pure.
     *
     * @param list<int> $components
     */
    public static function asApplicationForms(?string $json, array $components = []): ?string
    {
        $build = $json === null ? null : Build::fromJson($json);
        if ($build === null) {
            return $json;
        }
        $walk = function (array $children) use (&$walk, $components): array {
            foreach ($children as &$p) {
                if (!is_array($p)) {
                    continue;
                }
                $component = ($p['typ'] ?? '') === 'komponenta' ? (int) ($p['obsah']['komponenta'] ?? 0) : 0;
                if (($p['typ'] ?? '') === 'formular') {
                    $p['obsah'] = ['ucel' => \Kaleta\Core\Applications::PURPOSE] + (is_array($p['obsah'] ?? null) ? $p['obsah'] : []);
                } elseif (in_array($component, $components, true)) {
                    $p['typ'] = 'formular';
                    $p['obsah'] = ['ucel' => \Kaleta\Core\Applications::PURPOSE, 'prijemce' => 'component:' . $component];
                }
                if (is_array($p['deti'] ?? null)) {
                    $p['deti'] = $walk($p['deti']);
                }
            }

            return $children;
        };
        $build['deti'] = $walk(is_array($build['deti'] ?? null) ? $build['deti'] : []);

        return Build::toJson($build);
    }

    /**
     * 3.50 review: the ids of the application forms of $published that $new still has but with other recipients
     * (LOCKED_RECIPIENTS) – e.g. an older version restored into the draft. A dropped form is droppedApplicationForms(). Pure.
     * 4.1.2 (N172): with $added also a form $published did not have that brings recipients of its own – where every Form
     * takes applications (asApplicationForms) it is one the moment it is published.
     *
     * @return list<string>
     */
    public static function changedApplicationRecipients(?string $published, ?string $new, bool $added = false): array
    {
        $forms = function (?string $json): array {
            $build = $json === null ? null : Build::fromJson($json);

            return $build === null ? [] : self::elementsOfType($build, fn (string $className): bool => $className::TYPE === 'formular');
        };
        $recipients = fn (array $p): array => array_map(fn (string $field): string => (string) ($p['obsah'][$field] ?? ''), self::LOCKED_RECIPIENTS);
        $newForms = $forms($new);
        $oldForms = $forms($published);
        $changed = [];
        foreach ($added ? array_diff_key($newForms, $oldForms) : [] as $id => $p) {
            if (implode('', $recipients($p)) !== '') {
                $changed[] = (string) $id;
            }
        }
        foreach ($oldForms as $id => $p) {
            if (($p['obsah']['ucel'] ?? '') === \Kaleta\Core\Applications::PURPOSE && isset($newForms[$id]) && $recipients($p) !== $recipients($newForms[$id])) {
                $changed[] = (string) $id;
            }
        }

        return $changed;
    }

    /**
     * 3.50 N132: the ids of the application forms (Purpose = job application) of $published that $new no longer has as an
     * application form – removed, or replaced by a form without the Purpose. Pure; a build that does not decode has none.
     *
     * @return list<string>
     */
    public static function droppedApplicationForms(?string $published, ?string $new): array
    {
        $forms = function (?string $json): array {
            $build = $json === null ? null : Build::fromJson($json);

            return $build === null ? [] : array_keys(array_filter(self::elementsOfType($build, fn (string $className): bool => $className::TYPE === 'formular'),
                fn (array $p): bool => ($p['obsah']['ucel'] ?? '') === \Kaleta\Core\Applications::PURPOSE));
        };

        return array_values(array_map('strval', array_diff($forms($published), $forms($new))));
    }

    /**
     * 3.50.1 (SEC-l1, CODE-l3): the ids of forms in $new that would take the applications of a published application form
     * away from it without removing it: (a) an application form of $published that $new hides – its own style or an
     * ancestor's has display none in some state where $published did not, or (3.50.1 review) it or an ancestor has display
     * conditions (podminky) it did not have in $published, or carries a class it did not carry there; (b) a form in $new that is not an application
     * form, has a file field and whose id had no such form in $published (also an id swapped with the application form).
     * Only when $published has an application form. Pure; a build that does not decode has none.
     * 3.50.1 release review: display conditions of an element that had conditions in $published count only when they are
     * narrower (conditionsNarrower – a later "do" date or one more language passes); with $hidingClasses (the shared classes
     * whose style hides, Publisher::guard) a new class counts only when it is one of them – null keeps every new class (no
     * database at hand). A class restyled to hide later is refused by Publisher::guardClasses.
     *
     * @param list<string>|null $hidingClasses
     * @return list<string>
     */
    public static function shadowedApplicationForms(?string $published, ?string $new, ?array $hidingClasses = null): array
    {
        $old = $published === null ? null : Build::fromJson($published);
        $next = $new === null ? null : Build::fromJson($new);
        if ($old === null || $next === null) {
            return [];
        }
        $isForm = fn (string $className): bool => $className::TYPE === 'formular';
        $isApplication = fn (array $p): bool => ($p['obsah']['ucel'] ?? '') === \Kaleta\Core\Applications::PURPOSE;
        $hasFile = fn (array $p): bool => in_array('soubor', array_map(fn (mixed $f): string => is_array($f) ? (string) ($f['typ'] ?? '') : '', is_array($p['obsah']['pole'] ?? null) ? $p['obsah']['pole'] : []), true);
        $oldForms = self::elementsOfType($old, $isForm);
        $applications = array_keys(array_filter($oldForms, $isApplication));
        if ($applications === []) {
            return [];
        }
        $oldHidden = self::hiddenElements($old);
        $newHidden = self::hiddenElements($next);
        $out = [];
        foreach ($applications as $id) {
            $before = $oldHidden[(string) $id] ?? [];
            foreach ($newHidden[(string) $id] ?? [] as $marker) {
                if (in_array($marker, $before, true)) {
                    continue;
                }
                if (preg_match('/^[a-z0-9]+\.(.+)$/Ds', $marker, $m) === 1 && $hidingClasses !== null && !in_array($m[1], $hidingClasses, true)) {
                    continue; // a class whose style does not hide
                }
                // conditions of an element that had conditions hiding it at least as often
                if (preg_match('/^([a-z0-9]+)\?(.*)$/Ds', $marker, $m) === 1 && array_filter($before, fn (string $old): bool => str_starts_with($old, $m[1] . '?')
                    && !self::conditionsNarrower((array) json_decode(substr($old, strlen($m[1]) + 1), true), (array) json_decode($m[2], true))) !== []) {
                    continue;
                }
                $out[] = (string) $id; // (a) the form or an ancestor of it is hidden now
                break;
            }
        }
        foreach (self::elementsOfType($next, $isForm) as $id => $p) {
            $before = $oldForms[$id] ?? null;
            if (!$isApplication($p) && $hasFile($p) && !($before !== null && !$isApplication($before) && $hasFile($before))) {
                $out[] = (string) $id; // (b) a new form with a file field beside a published application form
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * 3.50.1 release review: whether the display conditions $new hide an element anywhere the conditions $old did not – a
     * condition $old did not have, a later "od", an earlier "do", a language fewer, another login rule or another address
     * parameter (the same parameter without its value is wider). Unknown keys must stay equal. Pure.
     *
     * @param array<mixed> $old
     * @param array<mixed> $new
     */
    public static function conditionsNarrower(array $old, array $new): bool
    {
        foreach ($new as $key => $value) {
            if (!array_key_exists($key, $old)) {
                return true;
            }
            $was = $old[$key];
            if (!match ($key) {
                'od' => is_string($value) && is_string($was) && $value <= $was,
                'do' => is_string($value) && is_string($was) && $value >= $was,
                'jazyky', 'vyplneno' => is_array($value) && is_array($was) && array_diff($was, $value) === [], // 3.56: more fields = any of more
                // the same address parameter, with the value dropped or kept: shown at least as often
                'parametr' => is_array($value) && is_array($was) && ($value['nazev'] ?? null) === ($was['nazev'] ?? null)
                    && (!array_key_exists('hodnota', $value) || ($value['hodnota'] ?? null) === ($was['hodnota'] ?? null)),
                default => $value === $was,
            }) {
                return true;
            }
        }

        return false;
    }

    /**
     * 3.50.1 review: the components a "komponenta" element of $new points to where that element did not point to the same
     * component in $published – only when $published has an application form (Publisher::guard then checks whether such a
     * component holds a form with a file field, rule (b)). Pure; a build that does not decode has none.
     *
     * @return list<int>
     */
    public static function newComponentReferences(?string $published, ?string $new): array
    {
        $old = $published === null ? null : Build::fromJson($published);
        $next = $new === null ? null : Build::fromJson($new);
        if ($old === null || $next === null || self::droppedApplicationForms($published, null) === []) {
            return [];
        }
        $isComponent = fn (string $className): bool => $className::TYPE === 'komponenta';
        $before = array_map(fn (array $p): int => (int) ($p['obsah']['komponenta'] ?? 0), self::elementsOfType($old, $isComponent));
        $out = [];
        foreach (self::elementsOfType($next, $isComponent) as $id => $p) {
            $idm = (int) ($p['obsah']['komponenta'] ?? 0);
            if ($idm > 0 && ($before[$id] ?? null) !== $idm) {
                $out[] = $idm;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * 3.50.1 review: whether a build has a form with a file field that is not an application form (rule (b) of
     * shadowedApplicationForms), and the components its "komponenta" elements point to. Pure.
     *
     * @return array{0: bool, 1: list<int>}
     */
    public static function fileFormsAndComponents(?string $json): array
    {
        $build = $json === null ? null : Build::fromJson($json);
        if ($build === null) {
            return [false, []];
        }
        $file = false;
        foreach (self::elementsOfType($build, fn (string $className): bool => $className::TYPE === 'formular') as $p) {
            $fields = is_array($p['obsah']['pole'] ?? null) ? $p['obsah']['pole'] : [];
            if (($p['obsah']['ucel'] ?? '') !== \Kaleta\Core\Applications::PURPOSE && in_array('soubor', array_map(fn (mixed $f): string => is_array($f) ? (string) ($f['typ'] ?? '') : '', $fields), true)) {
                $file = true;
                break;
            }
        }
        $components = array_map(fn (array $p): int => (int) ($p['obsah']['komponenta'] ?? 0), self::elementsOfType($build, fn (string $className): bool => $className::TYPE === 'komponenta'));

        return [$file, array_values(array_unique(array_filter($components, fn (int $idm): bool => $idm > 0)))];
    }

    /**
     * 3.50.1 review: the shared classes a build puts on an application form or on one of its ancestors – a class restyled to
     * display none would hide the form on the site (Publisher::guardClasses). A "komponenta" element pointing to one of
     * $formComponents (components holding an application form) counts as an application form too. Pure.
     *
     * @param list<int> $formComponents
     * @return list<string>
     */
    public static function applicationFormClasses(?string $json, array $formComponents = []): array
    {
        $build = $json === null ? null : Build::fromJson($json);
        if ($build === null) {
            return [];
        }
        $out = [];
        $walk = function (array $children, array $carried) use (&$walk, &$out, $formComponents): void {
            foreach ($children as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $own = $carried;
                foreach (is_array($p['tridy'] ?? null) ? $p['tridy'] : [] as $class) {
                    if (is_string($class) && $class !== '') {
                        $own[] = $class;
                    }
                }
                $type = (string) ($p['typ'] ?? '');
                if (($type === 'formular' && ($p['obsah']['ucel'] ?? '') === \Kaleta\Core\Applications::PURPOSE)
                    || ($type === 'komponenta' && in_array((int) ($p['obsah']['komponenta'] ?? 0), $formComponents, true))) {
                    array_push($out, ...$own);
                }
                if (is_array($p['deti'] ?? null)) {
                    $walk($p['deti'], $own);
                }
            }
        };
        $walk($build['deti'] ?? [], []);

        return array_values(array_unique($out));
    }

    /**
     * 3.50.1 review: whether a shared class hides what carries it – display none in some state of its style, or in its own
     * CSS declarations. Pure.
     *
     * @param array<string, mixed>|null $class ['styl' => states, 'css' => declarations]
     */
    public static function classHides(?array $class): bool
    {
        if ($class === null) {
            return false;
        }
        foreach (is_array($class['styl'] ?? null) ? $class['styl'] : [] as $state) {
            if (is_array($state) && ($state['zobrazeni'] ?? null) === 'none') {
                return true;
            }
        }

        // 4.0.2: the own declarations of a state (Style::STATE_CSS) hide as well as the base ones
        $inStates = $class['styl'][Style::STATE_CSS] ?? null;
        $css = implode('; ', [(string) ($class['css'] ?? ''), ...array_filter(is_array($inStates) ? $inStates : [], is_string(...))]);

        return preg_match('/(^|[\s;])display\s*:\s*none\b/i', $css) === 1;
    }

    /**
     * 3.50.1 (the hourly application form watch, Builder\ApplicationFormWatch): whether a published build shows an application
     * form – a "formular" with the Purpose job application, or a "komponenta" element pointing to one of $formComponents – that
     * neither itself nor an ancestor hides: display none in some state of its style, display conditions (podminky), or a class
     * in $hidingClasses (classes whose published style hides, classHides()). Pure; a build that does not decode shows none.
     *
     * @param list<string> $hidingClasses
     * @param list<int> $formComponents
     */
    public static function showsApplicationForm(?string $json, array $hidingClasses, array $formComponents): bool
    {
        $build = $json === null ? null : Build::fromJson($json);

        return $build !== null && self::showsIn($build, $hidingClasses, $formComponents);
    }

    /**
     * 3.50.1 release review: the hourly watch decodes each build once – whether it holds an application form (directly or
     * through one of $holdingComponents) and whether it shows one (showsApplicationForm with $showingComponents). Pure. 3.51:
     * with $everyForm any Form counts (a jobs item template, as in Front\Forms) and the components are those holding any Form.
     *
     * @param list<string> $hidingClasses
     * @param list<int> $holdingComponents
     * @param list<int> $showingComponents
     * @return array{0: bool, 1: bool}
     */
    public static function applicationFormPresence(?string $json, array $hidingClasses, array $holdingComponents, array $showingComponents, bool $everyForm = false): array
    {
        $build = $json === null ? null : Build::fromJson($json);
        if ($build === null) {
            return [false, false];
        }
        $forms = self::elementsOfType($build, fn (string $className): bool => in_array($className::TYPE, ['formular', 'komponenta'], true));
        $holds = array_filter($forms, fn (array $p): bool => self::isWatchedForm($p, $holdingComponents, $everyForm)) !== [];

        return [$holds, $holds && self::showsIn($build, $hidingClasses, $showingComponents, $everyForm)];
    }

    /** The watched form: a Form with the Purpose job application (any Form with $everyForm) or a component of $formComponents. */
    private static function isWatchedForm(array $p, array $formComponents, bool $everyForm): bool
    {
        return (($p['typ'] ?? '') === 'formular' && ($everyForm || ($p['obsah']['ucel'] ?? '') === \Kaleta\Core\Applications::PURPOSE))
            || (($p['typ'] ?? '') === 'komponenta' && in_array((int) ($p['obsah']['komponenta'] ?? 0), $formComponents, true));
    }

    /**
     * @param list<string> $hidingClasses
     * @param list<int> $formComponents
     */
    private static function showsIn(array $build, array $hidingClasses, array $formComponents, bool $everyForm = false): bool
    {
        $hidden = self::hiddenElements($build);
        foreach (self::elementsOfType($build, fn (string $className): bool => in_array($className::TYPE, ['formular', 'komponenta'], true)) as $id => $p) {
            if (!self::isWatchedForm($p, $formComponents, $everyForm)) {
                continue;
            }
            $shown = true;
            foreach ($hidden[(string) $id] ?? [] as $marker) {
                // "<id>" display none, "<id>?<json>" display conditions, "<id>.<class>" a class (ids are [a-z0-9])
                if (preg_match('/^[a-z0-9]+\.(.+)$/Ds', $marker, $m) !== 1 || in_array($m[1], $hidingClasses, true)) {
                    $shown = false;
                    break;
                }
            }
            if ($shown) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every element of a build => what on its path (itself and its ancestors) can hide it on the site: "<id>" when the
     * element's style has display none in any state, "<id>?<conditions as JSON>" for its display conditions (podminky) and
     * "<id>.<class>" for each class it carries (3.50.1 review – a class's own style can hide it too). A marker in $new that was not
     * in $published means a new way to hide the element. Pure.
     *
     * @return array<string, list<string>>
     */
    private static function hiddenElements(array $build): array
    {
        $out = [];
        $walk = function (array $children, array $hidden) use (&$walk, &$out): void {
            foreach ($children as $p) {
                if (!is_array($p) || !isset($p['id'])) {
                    continue;
                }
                $id = (string) $p['id'];
                $own = $hidden;
                foreach (is_array($p['styl'] ?? null) ? $p['styl'] : [] as $state) {
                    if (is_array($state) && ($state['zobrazeni'] ?? null) === 'none') {
                        $own[] = $id;
                        break;
                    }
                }
                if (is_array($p['podminky'] ?? null) && $p['podminky'] !== []) {
                    $own[] = $id . '?' . json_encode($p['podminky']);
                }
                foreach (is_array($p['tridy'] ?? null) ? $p['tridy'] : [] as $class) {
                    if (is_string($class) && $class !== '') {
                        $own[] = $id . '.' . $class;
                    }
                }
                $out[$id] = $own;
                if (is_array($p['deti'] ?? null)) {
                    $walk($p['deti'], $own);
                }
            }
        };
        $walk($build['deti'] ?? [], []);

        return $out;
    }
}
