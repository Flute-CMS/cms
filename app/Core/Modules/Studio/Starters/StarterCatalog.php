<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

use Flute\Core\Modules\Studio\StudioModule;

/**
 * Ready-made sites, one per game (`Resources/starters/<key>.json`): a theme and pages with copy in Russian and English.
 * Shared pages live in `_base.json`; a game file overrides a page by its `role`. Plain data, see StarterBuilder.
 */
final class StarterCatalog
{
    public const DIRECTORY = 'Resources/starters';

    private const BASE = '_base';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $starters = null;

    /** @var list<string> */
    private array $directories = [];

    public function __construct(
        private readonly ?string $directory = null,
    ) {
    }

    /**
     * A module's starters: a file whose `key` matches a core starter replaces it (between modules: the higher
     * `priority`, then the later directory); the core `_base.json` still merges.
     */
    public function addDirectory(string $directory): void
    {
        $this->directories[] = $directory;
        $this->starters = null;
    }

    /** @return array<string, array<string, mixed>> key => starter, in gallery order */
    public function all(): array
    {
        if ($this->starters !== null) {
            return $this->starters;
        }

        $dir = $this->directory ?? StudioModule::path(self::DIRECTORY);
        $base = self::read($dir . '/' . self::BASE . '.json');
        $out = [];

        foreach ([$dir, ...$this->directories] as $source) {
            foreach (glob($source . '/*.json') ?: [] as $file) {
                $key = basename($file, '.json');
                $starter = $key === self::BASE ? [] : self::read($file);

                if (( $starter['key'] ?? null ) !== $key || !is_array($starter['pages'] ?? null)) {
                    continue;
                }

                // Two modules replacing one starter: the higher `priority` wins, a tie goes to the later one.
                if ((int) ( $starter['priority'] ?? 0 ) < (int) ( $out[$key]['priority'] ?? 0 )) {
                    continue;
                }

                $starter['pages'] = self::merge(
                    is_array($base['pages'] ?? null) ? $base['pages'] : [],
                    $starter['pages'],
                );
                $out[$key] = $starter;
            }
        }

        uasort($out, static fn(array $a, array $b): int => (int) ( $a['order'] ?? 99 ) <=> (int) ( $b['order'] ?? 99 ));

        return $this->starters = $out;
    }

    /** @return array<string, mixed>|null */
    public function get(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * A `{ru, en}` value in one language: the asked one, else English, else the first.
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function pick(mixed $value, string $locale): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (!is_array($value) || $value === []) {
            return '';
        }

        $text = $value[$locale] ?? $value['en'] ?? reset($value);

        return is_string($text) ? $text : '';
    }

    /**
     * True for a `{locale: text}` map (as opposed to a list or a settings object).
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function isLocalized(mixed $value): bool
    {
        if (!is_array($value) || $value === [] || array_is_list($value)) {
            return false;
        }

        foreach ($value as $locale => $text) {
            if (!is_string($text) || preg_match('/^[a-z]{2}$/', (string) $locale) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Game pages first in their own order, then the shared ones they did not override.
     *
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:less-specific-nested-argument-type,less-specific-nested-return-statement — untyped JSON / container data, narrowed where read
     */
    private static function merge(array $base, array $own): array
    {
        $roles = array_column($own, 'role');
        $shared = array_filter(
            $base,
            static fn(mixed $page): bool => is_array($page) && !in_array($page['role'] ?? null, $roles, true),
        );

        return array_values([...$own, ...$shared]);
    }

    /**
     * @return array<string, mixed>
     *
     * @mago-ignore analysis:less-specific-return-statement,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private static function read(string $file): array
    {
        $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($json) ? $json : [];
    }
}
