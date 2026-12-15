<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Cache\CacheKeys;
use Symfony\Component\Finder\Finder;

/**
 * Outside debug a change on disk shows only after a new module version, `optimize`, `cache:clear` or the TTL.
 * The cache holds this object itself: a change to its fields bumps VERSION.
 */
final class ModuleLayout
{
    private const VERSION = 2;

    private const DIRS = [
        'database/Entities',
        'Resources/config',
        'Resources/lang',
        'Resources/pages',
        'Resources/views',
        'Http/Controllers',
        'Controllers',
        'Components',
        'Widgets',
        'Surfaces',
        'Submodules',
    ];

    /**
     * @param ?array{root: string|false, dirs: array<string, bool>, entities: list<string>, configs: list<array{relative: string, name: string}>, submodules: list<string>, sheets: array<string, string>} $facts
     */
    private function __construct(
        private readonly string $root,
        private readonly ?array $facts,
    ) {
    }

    public static function of(string $module, string $version, string $root, int $ttl): self
    {
        if (is_debug()) {
            return new self($root, null);
        }

        $layout = cache()->callback(
            "module.{$module}.layout.v" . self::VERSION . '.' . $version,
            static fn(): self => new self($root, self::scan($root)),
            $ttl,
            [CacheKeys::moduleTag($module)],
        );

        return $layout instanceof self ? $layout : new self($root, null);
    }

    public function exists(): bool
    {
        return $this->facts !== null ? $this->facts['root'] !== false : is_dir($this->root);
    }

    public function hasDir(string $relative): bool
    {
        return $this->facts['dirs'][$relative] ?? is_dir($this->root . '/' . $relative);
    }

    public function hasEntities(): bool
    {
        return $this->facts !== null
            ? $this->facts['entities'] !== []
            : self::hasPhpFiles($this->root . '/database/Entities');
    }

    /** @return ?list<string> entity class names under `database/Entities`; null = ask the disk */
    public function entities(): ?array
    {
        return $this->facts['entities'] ?? null;
    }

    /** @return list<array{relative: string, name: string}> */
    public function configs(): array
    {
        return $this->facts['configs'] ?? self::configFiles($this->root . '/Resources/config');
    }

    /** @return list<string> names of `Submodules/<name>` that have a `Controllers` directory */
    public function submodules(): array
    {
        return $this->facts['submodules'] ?? self::controllerSubmodules($this->root . '/Submodules');
    }

    public function realRoot(): string
    {
        $real = $this->facts['root'] ?? realpath($this->root);

        return str_replace('\\', '/', is_string($real) ? $real : $this->root);
    }

    /** Path under `Resources/assets`; null when the file is missing. */
    public function sheet(string $relative): ?string
    {
        if (isset($this->facts['sheets'][$relative])) {
            return $this->facts['sheets'][$relative];
        }

        $real = realpath($this->root . '/' . $relative);

        return $real !== false && is_file($real) ? str_replace('\\', '/', $real) : null;
    }

    /** @return array{root: string|false, dirs: array<string, bool>, entities: list<string>, configs: list<array{relative: string, name: string}>, submodules: list<string>, sheets: array<string, string>} */
    private static function scan(string $root): array
    {
        $dirs = [];
        foreach (self::DIRS as $dir) {
            $dirs[$dir] = is_dir($root . '/' . $dir);
        }

        return [
            'root' => realpath($root),
            'dirs' => $dirs,
            'entities' => $dirs['database/Entities'] ? self::phpNames($root . '/database/Entities') : [],
            'configs' => $dirs['Resources/config'] ? self::configFiles($root . '/Resources/config') : [],
            'submodules' => $dirs['Submodules'] ? self::controllerSubmodules($root . '/Submodules') : [],
            'sheets' => self::sheets($root),
        ];
    }

    private static function hasPhpFiles(string $dir): bool
    {
        return is_dir($dir) && (new Finder())
            ->files()
            ->in($dir)
            ->name('*.php')
            ->hasResults();
    }

    /** @return list<string> */
    private static function phpNames(string $dir): array
    {
        $names = [];
        foreach ((new Finder())
            ->files()
            ->in($dir)
            ->name('*.php') as $file) {
            $names[] = $file->getBasename('.php');
        }

        return $names;
    }

    /** @return list<array{relative: string, name: string}> */
    private static function configFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach ((new Finder())
            ->files()
            ->in($dir)
            ->name('*.php')
            ->sortByName() as $file) {
            $files[] = [
                'relative' => $file->getRelativePathname(),
                'name' => basename($file->getFilename(), '.php'),
            ];
        }

        return $files;
    }

    /** @return list<string> */
    private static function controllerSubmodules(string $dir): array
    {
        $names = [];
        foreach (is_dir($dir)
            ? (new Finder())
                ->directories()
                ->in($dir)
                ->depth(0)
                ->sortByName()
            : [] as $submodule) {
            if (is_dir($submodule->getPathname() . '/Controllers')) {
                $names[] = $submodule->getBasename();
            }
        }

        return $names;
    }

    /** @return array<string, string> */
    private static function sheets(string $root): array
    {
        $assets = $root . '/Resources/assets';
        $sheets = [];

        foreach (is_dir($assets)
            ? (new Finder())
                ->files()
                ->in($assets)
                ->exclude('node_modules')
                ->name(['*.scss', '*.css'])
            : [] as $file) {
            $real = $file->getRealPath();
            if ($real !== false) {
                $sheets['Resources/assets/' . str_replace('\\', '/', $file->getRelativePathname())] = str_replace(
                    '\\',
                    '/',
                    $real,
                );
            }
        }

        return $sheets;
    }
}
