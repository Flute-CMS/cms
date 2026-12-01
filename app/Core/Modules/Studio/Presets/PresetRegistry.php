<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Presets;

use Flute\Core\Modules\Sections\Recipe\BlockPresetSource;
use Flute\Core\Modules\Sections\Recipe\RecipeSchema;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Theme\ThemeManager;
use Illuminate\Support\Str;

final class PresetRegistry implements BlockPresetSource
{
    public const THEME_DIRECTORY = 'presets/skin';

    public const THEME_BLOCK_DIRECTORY = 'presets/blocks';

    public const USER_DIRECTORY = 'studio/presets';

    public const USER_BLOCK_DIRECTORY = 'blocks';

    public const FALLBACK = 'flute.neutral';

    public const USER_VERSION = '1.0.0';

    private ?array $presets = null;

    private ?array $blocks = null;

    private readonly RequestMark $request;

    public function __construct(
        private readonly ?array $themeRoots = null,
        private readonly ?string $userRoot = null,
    ) {
        $this->request = new RequestMark();
    }

    public function all(): array
    {
        $this->forgetOnNewRequest();

        if ($this->presets !== null) {
            return $this->presets;
        }

        $presets = [];

        foreach ($this->themeDirectories() as $directory) {
            foreach ($this->collect((string) $directory, Preset::SOURCE_THEME) as $preset) {
                $presets[$preset->key] = $preset;
            }
        }

        foreach ($this->collect($this->userDirectory(), Preset::SOURCE_USER) as $preset) {
            $presets[$preset->key] = $preset;
        }

        return $this->presets = $presets;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function get(string $key): ?Preset
    {
        return $this->all()[$key] ?? null;
    }

    public function resolve(?string $key): ?Preset
    {
        if ($key !== null && $key !== '' && $this->has($key)) {
            return $this->get($key);
        }

        return $this->fallback();
    }

    public function fallback(): ?Preset
    {
        $presets = $this->all();

        if (isset($presets[self::FALLBACK])) {
            return $presets[self::FALLBACK];
        }

        return $presets === [] ? null : reset($presets);
    }

    public function blocks(?string $type = null): array
    {
        $this->forgetOnNewRequest();

        if ($this->blocks === null) {
            $blocks = [];

            foreach ($this->blockDirectories() as $directory) {
                foreach ($this->collectBlocks((string) $directory, BlockPreset::SOURCE_THEME) as $preset) {
                    $blocks[$preset->key] = $preset;
                }
            }

            foreach ($this->collectBlocks($this->blockUserDirectory(), BlockPreset::SOURCE_USER) as $preset) {
                $blocks[$preset->key] = $preset;
            }

            $this->blocks = $blocks;
        }

        if ($type === null) {
            return $this->blocks;
        }

        return array_filter($this->blocks, static fn(BlockPreset $preset): bool => $preset->type === $type);
    }

    public function block(string $key): ?BlockPreset
    {
        return $this->blocks()[$key] ?? null;
    }

    public function presetValues(array $entry): array
    {
        $stamp = RecipeSchema::preset($entry['preset'] ?? null);

        if ($stamp === null) {
            return [];
        }

        $preset = $this->block($stamp['key']);

        return $preset !== null && $preset->type === (string) ( $entry['type'] ?? '' ) ? $preset->values : [];
    }

    public function saveBlock(string $type, string $label, array $style, array $settings = []): BlockPreset
    {
        if (preg_match(BlockPreset::TYPE_PATTERN, $type) !== 1) {
            throw new \InvalidArgumentException("Block presets cannot be saved for the type '{$type}'.");
        }

        $folder = self::slug($type);
        $slug = $this->freeSlug($folder, self::slug($label));

        $preset = BlockPreset::fromArray(
            [
                'key' => $folder . '.' . $slug,
                'version' => self::USER_VERSION,
                'type' => $type,
                'label' => trim($label) === '' ? $slug : trim($label),
                'settings' => $settings,
            ] + RecipeSchema::overrides($style),
            ['source' => BlockPreset::SOURCE_USER],
        );

        $directory = $this->blockUserDirectory() . '/' . $folder;

        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException("Cannot create the block preset directory '{$directory}'.");
        }

        $written = @file_put_contents(
            $directory . '/' . $slug . '.json',
            (string) json_encode(
                $preset->toArray(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ),
        );

        if ($written === false) {
            throw new \RuntimeException("Cannot write the block preset '{$preset->key}'.");
        }

        $this->blocks = null;

        return $preset;
    }

    public function themeDirectories(): array
    {
        return $this->suffixed(self::THEME_DIRECTORY);
    }

    public function blockDirectories(): array
    {
        return $this->suffixed(self::THEME_BLOCK_DIRECTORY);
    }

    public function userDirectory(): string
    {
        return $this->userRoot ?? storage_path(self::USER_DIRECTORY);
    }

    public function blockUserDirectory(): string
    {
        return rtrim($this->userDirectory(), '/\\') . '/' . self::USER_BLOCK_DIRECTORY;
    }

    public function themeRoots(): array
    {
        if ($this->themeRoots !== null) {
            return $this->themeRoots;
        }

        $manager = app(ThemeManager::class);
        $theme = $manager->getCurrentTheme();
        $roots = [];
        $seen = [];

        while (is_string($theme) && $theme !== '' && !isset($seen[$theme])) {
            $seen[$theme] = true;
            $roots[] = path('app/Themes/' . $theme);
            $parent = $manager->getThemeData($theme)['extends'] ?? null;
            $theme = is_string($parent) ? $parent : null;
        }

        return array_reverse($roots);
    }

    public static function slug(string $value): string
    {
        $slug = trim(mb_substr(Str::slug($value), 0, 48), '-');

        return $slug === '' ? 'preset-' . bin2hex(random_bytes(3)) : $slug;
    }

    private function freeSlug(string $folder, string $slug): string
    {
        $directory = $this->blockUserDirectory() . '/' . $folder;
        $candidate = $slug;
        $suffix = 2;

        while (is_file($directory . '/' . $candidate . '.json') && $suffix < 100) {
            $candidate = $slug . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /** A worker keeps this object: another worker's saved preset or a theme switch must show on the next request. */
    private function forgetOnNewRequest(): void
    {
        if ($this->request->changed()) {
            $this->presets = null;
            $this->blocks = null;
        }
    }

    private function suffixed(string $suffix): array
    {
        return array_map(
            static fn(mixed $root): string => rtrim((string) $root, '/\\') . '/' . $suffix,
            $this->themeRoots(),
        );
    }

    private function collect(string $directory, string $source): array
    {
        $presets = [];

        foreach (glob(rtrim($directory, '/') . '/*.json') ?: [] as $file) {
            $preset = $this->read((string) $file, $source);

            if ($preset !== null) {
                $presets[] = $preset;
            }
        }

        return $presets;
    }

    private function collectBlocks(string $directory, string $source): array
    {
        $presets = [];

        foreach (glob(rtrim($directory, '/\\') . '/*/*.json') ?: [] as $file) {
            $preset = $this->readBlock((string) $file, $source);

            if ($preset !== null) {
                $presets[] = $preset;
            }
        }

        return $presets;
    }

    private function read(string $file, string $source): ?Preset
    {
        $data = self::decode($file);

        if ($data === null) {
            return null;
        }

        try {
            return Preset::fromArray($data, ['source' => $source, 'file' => basename($file)]);
        } catch (\InvalidArgumentException $e) {
            self::reject($file, $e->getMessage());

            return null;
        }
    }

    private function readBlock(string $file, string $source): ?BlockPreset
    {
        $data = self::decode($file);

        if ($data === null) {
            return null;
        }

        $data['type'] ??= basename(dirname($file));

        try {
            return BlockPreset::fromArray($data, ['source' => $source, 'file' => basename($file)]);
        } catch (\InvalidArgumentException $e) {
            self::reject($file, $e->getMessage());

            return null;
        }
    }

    private static function decode(string $file): ?array
    {
        $raw = @file_get_contents($file);

        if ($raw === false) {
            return null;
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            self::reject($file, 'not a JSON object');

            return null;
        }

        return $data;
    }

    private static function reject(string $file, string $reason): void
    {
        if (function_exists('logs')) {
            logs()->warning("Studio preset '{$file}' rejected: " . $reason);
        }
    }
}
