<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Templates are plain PHP files. Variables from $data are available directly in the template,
 * output is escaped with the function e().
 */
final class View
{
    /** @param list<string> $dirs directories searched in the given order (e.g. the site layout, then the system templates) */
    public function __construct(private readonly array $dirs)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $file = $this->find($template);

        return (static function (string $__file, array $__data, View $view): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;

                return (string) ob_get_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        })($file, $data, $this);
    }

    private function find(string $template): string
    {
        if (!preg_match('#^[a-z0-9_\-/]+$#iD', $template)) {
            throw new \RuntimeException("Neplatný název šablony: {$template}");
        }
        foreach ($this->dirs as $dir) {
            $file = $dir . '/' . $template . '.php';
            if (is_file($file)) {
                return $file;
            }
        }
        throw new \RuntimeException("Šablona nenalezena: {$template}");
    }
}
