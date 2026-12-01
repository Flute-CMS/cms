<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

use Flute\Core\Debug\DebugFormat;

/**
 * Include-based renderer for the exception page templates: no Blade, no container, so it works while the app is broken.
 */
final class FluteExceptionView
{
    public function __construct(
        private readonly FluteExceptionLang $lang,
    ) {
    }

    public function lang(): FluteExceptionLang
    {
        return $this->lang;
    }

    /**
     * @param array<string, string|int> $replacements
     */
    public function t(string $key, array $replacements = []): string
    {
        return $this->lang->get($key, $replacements);
    }

    /**
     * Escaped translation, ready for markup.
     *
     * @param array<string, string|int> $replacements
     */
    public function te(string $key, array $replacements = []): string
    {
        return $this->e($this->lang->get($key, $replacements));
    }

    public function icon(string $name, int $size = 15): string
    {
        return FluteExceptionIcons::svg($name, $size);
    }

    /**
     * A copy button with its own "copied" state; the click is handled by exception.js.
     */
    public function copyButton(string $text, string $labelKey): string
    {
        return (
            '<button type="button" class="fx-copy" data-fx-copy-text="'
            . $this->e($text)
            . '" title="'
            . $this->te($labelKey)
            . '" aria-label="'
            . $this->te($labelKey)
            . '">'
            . $this->icon('copy', 14)
            . $this->icon('check', 14)
            . '</button>'
        );
    }

    public function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function shortPath(string $file, int $line = 0): string
    {
        return DebugFormat::shortPath($file, $line);
    }

    public function shortClass(string $class): string
    {
        return DebugFormat::shortClass($class);
    }

    public function location(string $file, int $line = 0): string
    {
        if ($file === '') {
            return 'internal';
        }

        return $line > 0 ? $file . ':' . $line : $file;
    }

    public function editorHref(string $absFile, int $line): ?string
    {
        if ($absFile === '') {
            return null;
        }

        return 'vscode://file/' . str_replace('\\', '/', $absFile) . ( $line > 0 ? ':' . $line : '' );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $file = __DIR__ . '/Resources/views/' . $template . '.php';
        if (!is_file($file)) {
            return '';
        }

        $view = $this;
        extract($data, EXTR_SKIP);

        ob_start();
        include $file;

        return (string) ob_get_clean();
    }

    /**
     * Key/value table used by the context tabs.
     *
     * @param array<string, mixed> $rows
     * @param list<string> $htmlKeys keys whose values are already-rendered markup
     */
    public function kv(array $rows, string $emptyText = '', array $htmlKeys = []): string
    {
        $visible = [];

        foreach ($rows as $label => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $visible[$label] = $value;
        }

        if ($visible === []) {
            return $emptyText !== '' ? '<div class="fx-empty">' . $this->e($emptyText) . '</div>' : '';
        }

        return $this->render('partials/kv', ['rows' => $visible, 'htmlKeys' => $htmlKeys]);
    }

    public function pretty(mixed $value): string
    {
        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $encoded !== false ? $encoded : '[unserializable]';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
