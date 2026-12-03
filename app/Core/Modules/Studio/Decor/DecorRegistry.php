<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Decor;

use Flute\Core\Theme\ThemeManager;

final class DecorRegistry
{
    public const THEME_DIRECTORY = 'decor';

    public const USER_DIRECTORY = 'studio/decor';

    private ?array $packs = null;

    public function all(): array
    {
        return array_filter($this->parsed(), static fn(DecorPack $pack): bool => $pack->isSupported());
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function get(string $key): ?DecorPack
    {
        $pack = $this->all()[$key] ?? null;

        return $pack ?? $this->byName($this->all(), $key);
    }

    public function resolve(?string $key): ?DecorPack
    {
        return $key === null || $key === '' ? null : $this->get($key);
    }

    public function inspect(string $key): ?DecorPack
    {
        $parsed = $this->parsed();

        return $parsed[$key] ?? $this->byName($parsed, $key);
    }

    public function names(): array
    {
        return array_map(static fn(DecorPack $pack): string => $pack->name(), array_values($this->parsed()));
    }

    public function forget(): void
    {
        $this->packs = null;
    }

    public function directories(): array
    {
        $manager = app(ThemeManager::class);
        $theme = $manager->getCurrentTheme();
        $directories = [];
        $seen = [];

        while (is_string($theme) && $theme !== '' && !isset($seen[$theme])) {
            $seen[$theme] = true;
            $directories[] = path('app/Themes/' . $theme . '/' . self::THEME_DIRECTORY);
            $parent = $manager->getThemeData($theme)['extends'] ?? null;
            $theme = is_string($parent) ? $parent : null;
        }

        return array_reverse($directories);
    }

    public function userDirectory(): string
    {
        return storage_path(self::USER_DIRECTORY);
    }

    private function parsed(): array
    {
        if ($this->packs !== null) {
            return $this->packs;
        }

        $packs = [];

        foreach ($this->directories() as $directory) {
            foreach ($this->collect((string) $directory, DecorPack::SOURCE_THEME) as $pack) {
                $packs[$pack->key] = $pack;
            }
        }

        foreach ($this->collect($this->userDirectory(), DecorPack::SOURCE_USER) as $pack) {
            $packs[$pack->key] = $pack;
        }

        return $this->packs = $packs;
    }

    private function collect(string $directory, string $source): array
    {
        $packs = [];

        foreach (glob(rtrim(str_replace('\\', '/', $directory), '/') . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $pack = $this->read((string) $folder, $source);

            if ($pack !== null) {
                $packs[] = $pack;
            }
        }

        return $packs;
    }

    public function read(string $folder, string $source): ?DecorPack
    {
        $folder = rtrim(str_replace('\\', '/', $folder), '/');
        $manifest = $folder . '/' . DecorPack::MANIFEST;

        if (!is_file($manifest)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($manifest), true);

        if (!is_array($data)) {
            logs()->warning("Studio decor pack '{$manifest}' is not a JSON object.");

            return null;
        }

        try {
            return DecorPack::fromArray($data, [
                'source' => $source,
                'directory' => $folder,
                'name' => basename($folder),
            ]);
        } catch (\InvalidArgumentException $e) {
            logs()->warning("Studio decor pack '{$manifest}' rejected: " . $e->getMessage());

            return null;
        }
    }

    private function byName(array $packs, string $name): ?DecorPack
    {
        foreach ($packs as $pack) {
            if ($pack->name() === $name || $pack->slug() === $name) {
                return $pack;
            }
        }

        return null;
    }
}
