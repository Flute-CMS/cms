<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

use Throwable;

/**
 * Standalone dictionary for the exception page: the page must render even when
 * the container (and with it the translator) is half-booted.
 */
final class FluteExceptionLang
{
    private const FALLBACK = 'en';

    /** @var array<string, string> */
    private array $lines;

    private string $locale;

    public function __construct(?string $locale = null)
    {
        $this->locale = $locale ?? self::detectLocale();
        $this->lines = self::load(self::FALLBACK) + [];

        if ($this->locale !== self::FALLBACK) {
            $this->lines = self::load($this->locale) + $this->lines;
        }
    }

    public function locale(): string
    {
        return $this->locale;
    }

    /**
     * @param array<string, string|int> $replacements
     */
    public function get(string $key, array $replacements = []): string
    {
        $line = $this->lines[$key] ?? $key;

        foreach ($replacements as $name => $value) {
            $line = str_replace(':' . $name, (string) $value, $line);
        }

        return $line;
    }

    /**
     * Localized "5 min ago" without touching the shared profiler formatter.
     */
    public function relativeTime(int $timestamp): string
    {
        if ($timestamp <= 0) {
            return '—';
        }

        $diff = time() - $timestamp;
        if ($diff < 0) {
            return date('Y-m-d H:i', $timestamp);
        }
        if ($diff < 10) {
            return $this->get('time.now');
        }
        if ($diff < 60) {
            return $this->get('time.seconds', ['count' => $diff]);
        }
        if ($diff < 3600) {
            return $this->get('time.minutes', ['count' => (int) floor($diff / 60)]);
        }
        if ($diff < 86400) {
            return $this->get('time.hours', ['count' => (int) floor($diff / 3600)]);
        }
        if ($diff < ( 86400 * 7 )) {
            return $this->get('time.days', ['count' => (int) floor($diff / 86400)]);
        }

        return date('Y-m-d H:i', $timestamp);
    }

    /**
     * @return array<string, string>
     */
    public function forScript(): array
    {
        $keys = [
            'action.copied',
            'action.copy_failed',
            'action.copy',
            'action.copy_path',
            'action.open_editor',
            'code.empty',
            'args.title',
            'topbar.copy_ai',
            'topbar.copy_md',
        ];

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->get($key);
        }

        return $out;
    }

    private static function detectLocale(): string
    {
        try {
            if (function_exists('translation')) {
                $locale = translation()->getLocale();
                if ($locale !== '') {
                    return self::normalize($locale);
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the error page falls back to the configured locale.
        }

        try {
            if (function_exists('config')) {
                $locale = config('lang.locale');
                if ($locale !== '') {
                    return self::normalize($locale);
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the error page falls back to the default locale.
        }

        $header = (string) ( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' );

        return $header !== '' ? self::normalize($header) : self::FALLBACK;
    }

    private static function normalize(string $locale): string
    {
        $locale = strtolower(substr(trim($locale), 0, 2));

        return preg_match('/^[a-z]{2}$/', $locale) === 1 ? $locale : self::FALLBACK;
    }

    /**
     * @return array<string, string>
     */
    private static function load(string $locale): array
    {
        $file = __DIR__ . '/Resources/lang/' . $locale . '.php';
        if (!is_file($file)) {
            return [];
        }

        $lines = require $file;

        return is_array($lines) ? $lines : [];
    }
}
