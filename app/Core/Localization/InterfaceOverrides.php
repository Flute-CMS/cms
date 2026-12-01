<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

/**
 * Admin edits of interface phrases, in storage/app/i18n-overrides.json: {locale: {"domain.key": text}}.
 * TranslationService lays them over the loaded catalogues in memory.
 * The shipped files are never written, so a module update cannot wipe an edit.
 */
final class InterfaceOverrides
{
    private const KEY = '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_.-]+$/';

    /** @var array<string, array<string, string>>|null */
    private ?array $all = null;

    public function __construct(
        private ?string $file = null,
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
        return $this->all ??= self::clean(self::decode((string) @file_get_contents($this->path())));
    }

    /**
     * Set or remove texts under an exclusive lock (read-modify-write, so two
     * admins saving at once do not drop each other's edits).
     *
     * @param array<string, array<string, ?string>> $changes locale => [`domain.key` => text, null or '' removes]
     */
    public function put(array $changes): void
    {
        $path = $this->path();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }

        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open ' . $path);
        }

        try {
            flock($handle, LOCK_EX);
            $all = self::clean(self::decode((string) stream_get_contents($handle)));

            foreach ($changes as $locale => $texts) {
                foreach ($texts as $key => $text) {
                    $locale = (string) $locale;
                    $key = (string) $key;
                    if (preg_match(self::KEY, $key) !== 1) {
                        continue;
                    }

                    if ($text === null || trim($text) === '') {
                        unset($all[$locale][$key]);
                    } else {
                        $all[$locale][$key] = $text;
                    }
                }
            }

            $all = array_filter($all, static fn(array $texts): bool => $texts !== []);
            ksort($all);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite(
                $handle,
                (string) json_encode(
                    $all === [] ? new \stdClass() : $all,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
                ),
            );
            fflush($handle);
            $this->all = $all;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function path(): string
    {
        return $this->file ??= storage_path('app/i18n-overrides.json');
    }

    /** @return array<array-key, mixed> */
    private static function decode(string $json): array
    {
        $data = $json === '' ? [] : json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, array<string, string>>
     */
    private static function clean(array $data): array
    {
        $out = [];

        foreach ($data as $locale => $texts) {
            if (!is_string($locale) || !is_array($texts)) {
                continue;
            }

            foreach ($texts as $key => $text) {
                if (is_string($key) && is_string($text) && $text !== '') {
                    $out[$locale][$key] = $text;
                }
            }
        }

        return $out;
    }
}
