<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    private static string $viewsDir = '';

    /** @var array<int, array{layout: ?string, sections: array<string, string>, currentSection: ?string, data: array<string, mixed>}> */
    private static array $stack = [];

    public static function setViewsDirectory(string $dir): void
    {
        self::$viewsDir = rtrim($dir, '/\\');
    }

    public static function render(string $template, array $data = []): Response
    {
        return Response::html(self::make($template, $data));
    }

    public static function make(string $template, array $data = []): string
    {
        $file = self::resolvePath($template);
        if (! is_file($file)) {
            throw new RuntimeException("View [{$template}] tidak ditemukan.");
        }

        self::$stack[] = [
            'layout' => null,
            'sections' => [],
            'currentSection' => null,
            'data' => $data,
        ];

        $body = self::evaluateFile($file, $data);
        $frame = array_pop(self::$stack);

        if ($frame !== null && $frame['layout'] !== null) {
            $layoutFile = self::resolvePath($frame['layout']);
            if (! is_file($layoutFile)) {
                throw new RuntimeException("Layout [{$frame['layout']}] tidak ditemukan.");
            }

            $sections = $frame['sections'];
            if (! isset($sections['content']) && trim($body) !== '') {
                $sections['content'] = $body;
            }

            self::$stack[] = [
                'layout' => null,
                'sections' => $sections,
                'currentSection' => null,
                'data' => $data,
            ];
            $renderedLayout = self::evaluateFile($layoutFile, $data);
            array_pop(self::$stack);

            return $renderedLayout;
        }

        return $body;
    }

    public static function extend(string $layout): void
    {
        $idx = count(self::$stack) - 1;
        if ($idx >= 0) {
            self::$stack[$idx]['layout'] = $layout;
        }
    }

    public static function section(string $name, ?string $inlineValue = null): void
    {
        $idx = count(self::$stack) - 1;
        if ($idx < 0) {
            return;
        }

        if ($inlineValue !== null) {
            self::$stack[$idx]['sections'][$name] = $inlineValue;

            return;
        }

        self::$stack[$idx]['currentSection'] = $name;
        ob_start();
    }

    public static function endSection(): void
    {
        $idx = count(self::$stack) - 1;
        if ($idx < 0 || self::$stack[$idx]['currentSection'] === null) {
            return;
        }

        $sectionName = self::$stack[$idx]['currentSection'];
        self::$stack[$idx]['currentSection'] = null;
        self::$stack[$idx]['sections'][$sectionName] = (string) ob_get_clean();
    }

    public static function yieldSection(string $name, string $default = ''): string
    {
        for ($i = count(self::$stack) - 1; $i >= 0; $i--) {
            if (array_key_exists($name, self::$stack[$i]['sections'])) {
                return self::$stack[$i]['sections'][$name];
            }
        }

        return $default;
    }

    public static function partial(string $template, array $data = []): string
    {
        $idx = count(self::$stack) - 1;
        $merged = $idx >= 0 ? array_merge(self::$stack[$idx]['data'], $data) : $data;
        $file = self::resolvePath($template);
        if (! is_file($file)) {
            throw new RuntimeException("Partial view [{$template}] tidak ditemukan.");
        }

        return self::evaluateFile($file, $merged);
    }

    private static function resolvePath(string $template): string
    {
        $relative = str_replace('.', DIRECTORY_SEPARATOR, $template) . '.php';

        return self::$viewsDir . DIRECTORY_SEPARATOR . $relative;
    }

    private static function evaluateFile(string $__file, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
}
