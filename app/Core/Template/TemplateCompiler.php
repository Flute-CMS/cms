<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\Services\FileLockService;
use Illuminate\Support\Str;
use Illuminate\View\Compilers\BladeCompiler;

/**
 * The engine's Blade compiler. A `<x-*>` tag compiles to whatever its alias names at that moment, and the admin and a
 * theme check change the aliases at runtime: so the compiled file of a view is named after its path and the component
 * table it was compiled with, and two tables never share one.
 *
 * @phpstan-type Table array{0: array<string, string>, 1: array<string, string>, 2: array<int, array<string, string>>, 3: array<string, string>}
 */
final class TemplateCompiler extends BladeCompiler
{
    /** Subdirectory of the compiled views for a draft theme's table; maintenance removes what nobody touched for a day. */
    public const PREVIEWS = 'previews';

    private ?string $tableHash = null;

    /** @var array<string, string> compiled paths for the current table and view directory */
    private array $compiledPaths = [];

    /** @var null|Table */
    private ?array $bootTable = null;

    /** @var null|Table */
    private ?array $publicTable = null;

    /** @var null|Table */
    private ?array $adminTable = null;

    private bool $apart = false;

    public function getCompiledPath($path)
    {
        $tableHash = $this->tableHash();
        if (isset($this->compiledPaths[$path])) {
            return $this->compiledPaths[$path];
        }

        if (count($this->compiledPaths) >= 512) {
            $this->compiledPaths = [];
        }

        return $this->compiledPaths[$path] =
            $this->cachePath
            . ( $this->apart ? '/' . self::PREVIEWS : '' )
            . '/'
            . sha1('v3' . Str::after($path, $this->basePath) . "\0" . $tableHash)
            . '.'
            . $this->compiledExtension;
    }

    /**
     * Stock Blade leaves a compiled file whose text did not change as it was: older than its source, the view would be
     * compiled again by every request.
     */
    public function compile($path = null)
    {
        if ($path) {
            $this->setPath($path);
        }

        $source = (string) $this->getPath();
        if ($source === '' || $this->cachePath === null) {
            parent::compile();

            return;
        }

        // On a cold site every worker compiles the same views at once, and a page rendered between two publications
        // of one file failed half-way. One worker compiles; the others wait and take its file.
        $compiled = $this->getCompiledPath($source);
        clearstatcache(true, $compiled);
        $before = @filemtime($compiled);
        FileLockService::withLock(
            FileLockService::directory() . '/blade-' . basename($compiled) . '.lock',
            function () use ($source, $compiled, $before): void {
                // Skipped only when another worker wrote the file while this one waited; a direct call still compiles.
                clearstatcache(true, $compiled);
                if (@filemtime($compiled) !== $before && !$this->isExpired($source)) {
                    return;
                }

                $this->setPath($source);
                parent::compile();

                clearstatcache(true, $compiled);
                if ($this->isExpired($source)) {
                    @touch($compiled, max(time(), (int) @filemtime($source) + 1));
                    clearstatcache(true, $compiled);
                }
            },
        );
    }

    /** A compiled file another worker removed in between still looks present to this one's stat cache. */
    public function isExpired($path)
    {
        try {
            return parent::isExpired($path);
        } catch (\ErrorException) {
            clearstatcache(true, $this->getCompiledPath($path));

            return true;
        }
    }

    public function warmView(string $path): bool
    {
        if (!$this->isExpired($path)) {
            return false;
        }

        $stack = self::$componentHashStack;
        try {
            $this->compile($path);
        } finally {
            self::$componentHashStack = $stack;
        }

        return true;
    }

    /** Changes whenever anything that decides what a component tag compiles to changes. */
    public function tableHash(): string
    {
        if ($this->tableHash === null) {
            $this->compiledPaths = [];
            [$aliases, $namespaces, $paths, $anonymous] = $this->table();
            ksort($aliases);
            ksort($namespaces);
            ksort($anonymous);
            $this->tableHash = sha1(serialize([$aliases, $namespaces, $paths, $anonymous]));
        }

        return $this->tableHash;
    }

    /** @return Table */
    public function table(): array
    {
        return [
            $this->classComponentAliases,
            $this->classComponentNamespaces,
            $this->anonymousComponentPaths,
            $this->anonymousComponentNamespaces,
        ];
    }

    /** @param Table $table */
    public function setTable(array $table): void
    {
        [
            $this->classComponentAliases,
            $this->classComponentNamespaces,
            $this->anonymousComponentPaths,
            $this->anonymousComponentNamespaces,
        ] = $table;
        $this->tableHash = null;
    }

    /** What the boot registered, before a request (the admin, a theme check) changes it. */
    public function rememberBootTable(): void
    {
        $this->bootTable = $this->table();
    }

    /** The admin calls it before it registers its own components over the site's. */
    public function rememberPublicTable(): void
    {
        $this->publicTable ??= $this->table();
    }

    /** ...and this one after: what changes later is a request hook's, public. */
    public function rememberAdminTable(): void
    {
        $this->adminTable = $this->table();
    }

    /**
     * What a public page compiles with in this request: the boot's table plus what request hooks registered, before
     * or after the admin, without the admin's.
     *
     * @return Table
     */
    public function publicTable(): array
    {
        $now = $this->table();

        if ($this->publicTable === null || $this->adminTable === null) {
            return $this->publicTable ?? $now;
        }

        $public = $this->publicTable;
        foreach ([0, 1, 3] as $map) {
            $public[$map] = array_diff_assoc($now[$map], $this->adminTable[$map]) + $public[$map];
        }
        $public[2] = [...$public[2], ...array_slice($now[2], count($this->adminTable[2]))];

        return $public;
    }

    public function restoreBootTable(): void
    {
        $this->publicTable = null;
        $this->adminTable = null;

        if ($this->bootTable !== null && $this->bootTable !== $this->table()) {
            $this->setTable($this->bootTable);
        }
    }

    /** This process renders a draft theme: its compiled files are short-lived and kept apart from the site's. */
    public function compileApart(): void
    {
        $this->apart = true;
        $this->compiledPaths = [];
    }

    /** Stock Blade also hands a class component the attributes of the component around it, so every `<x-icon>` in a kit view took its caller's id and class. */
    public static function compileClassComponentOpening(string $component, string $alias, string $data, string $hash)
    {
        return str_replace(
            ' + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])',
            '',
            parent::compileClassComponentOpening($component, $alias, $data, $hash),
        );
    }

    public function component($class, $alias = null, $prefix = '')
    {
        parent::component($class, $alias, $prefix);
        $this->tableHash = null;
    }

    public function componentNamespace($namespace, $prefix)
    {
        parent::componentNamespace($namespace, $prefix);
        $this->tableHash = null;
    }

    public function anonymousComponentPath(string $path, ?string $prefix = null)
    {
        parent::anonymousComponentPath($path, $prefix);
        $this->tableHash = null;
    }

    public function anonymousComponentNamespace(string $directory, ?string $prefix = null)
    {
        parent::anonymousComponentNamespace($directory, $prefix);
        $this->tableHash = null;
    }
}
