<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

use Flute\Core\Optimize\CompiledPaths;

/**
 * Community-approved translations, in storage/app/i18n/community/<locale>.php: {locale: {"domain.key": text}}.
 * TranslationService lays them under the admin edits and the module slot; a missing or broken file is an empty layer.
 */
final class CommunityTranslations
{
    private const KEY = '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_.-]+$/';

    /** @var array<string, array<string, string>>|null */
    private ?array $all = null;

    public function __construct(
        private ?string $dir = null,
    ) {
    }

    /** @return array<string, string> `domain.key` => text */
    public function forLocale(string $locale): array
    {
        return $this->all()[$locale] ?? [];
    }

    /** @return array<string, array<string, string>> */
    public function all(): array
    {
        return $this->all ??= $this->load();
    }

    public function directory(): string
    {
        return $this->dir ??= storage_path('app/i18n/community');
    }

    /**
     * Replaces the whole layer with the given texts; each locale is written atomically.
     *
     * @param array<string, array<string, string>> $byLocale locale => ["domain.key" => text]
     */
    public function write(array $byLocale): void
    {
        $dir = $this->directory();

        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Failed to create directory ' . $dir);
        }

        $all = [];

        foreach ($byLocale as $locale => $texts) {
            if (!is_string($locale) || preg_match('/^[a-z]{2,3}(?:[_-][A-Za-z]{2})?$/', $locale) !== 1) {
                continue;
            }

            $clean = self::clean($texts);
            ksort($clean);
            CompiledPaths::writeAtomic(
                $dir . '/' . $locale . '.php',
                '<?php return ' . var_export($clean, true) . ';' . PHP_EOL,
            );
            $all[$locale] = $clean;
        }

        $this->all = $all;
    }

    /** @return array<string, array<string, string>> */
    private function load(): array
    {
        $out = [];

        foreach (glob($this->directory() . '/*.php') ?: [] as $file) {
            $locale = basename($file, '.php');
            $data = @include $file;
            $clean = is_array($data) ? self::clean($data) : [];

            if ($clean !== []) {
                $out[$locale] = $clean;
            }
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, string>
     */
    private static function clean(array $data): array
    {
        $out = [];

        foreach ($data as $key => $text) {
            if (!is_string($key) || preg_match(self::KEY, $key) !== 1 || !is_string($text) || $text === '') {
                continue;
            }

            $out[$key] = $text;
        }

        return $out;
    }
}
