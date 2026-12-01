<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\ProjectFiles;

/**
 * Static module-isolation analyzer (contracts-lint).
 *
 * Scans app/Modules/<Module>; flags PRIVATE_IMPORT (outside the public surface) and UNDECLARED_DEP (not in module.json).
 */
final class ModuleIsolationAnalyzer
{
    public const PRIVATE_IMPORT = 'private_import';

    public const UNDECLARED_DEP = 'undeclared_dependency';

    /**
     * Sub-namespaces other modules may import; a service's signature types are public with it.
     */
    private const PUBLIC_SEGMENTS = ['Contracts', 'Services', 'Values', 'Events', 'Exceptions'];

    public function __construct(
        private readonly string $modulesPath,
    ) {
    }

    /**
     * @return list<array{type:string,module:string,target:string,import:string,file:string}>
     */
    public function analyze(): array
    {
        if (!is_dir($this->modulesPath)) {
            return [];
        }

        $violations = [];

        foreach ($this->moduleDirectories() as $moduleKey => $moduleDir) {
            $declaredDeps = $this->declaredModuleDependencies($moduleDir);

            foreach ($this->phpFiles($moduleDir) as $file) {
                foreach ($this->moduleImports($file) as $import) {
                    [$targetModule, $segment] = $this->splitImport($import);

                    if ($targetModule === null || $targetModule === $moduleKey) {
                        continue;
                    }

                    if (!in_array($segment, self::PUBLIC_SEGMENTS, true)) {
                        $violations[] = $this->violation(
                            self::PRIVATE_IMPORT,
                            $moduleKey,
                            $targetModule,
                            $import,
                            $file,
                        );
                    }

                    if (!in_array($targetModule, $declaredDeps, true)) {
                        $violations[] = $this->violation(
                            self::UNDECLARED_DEP,
                            $moduleKey,
                            $targetModule,
                            $import,
                            $file,
                        );
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Stable signature string for a violation — used for baseline comparison.
     */
    public static function signature(array $violation): string
    {
        return sprintf(
            '%s|%s->%s|%s',
            $violation['type'],
            $violation['module'],
            $violation['target'],
            $violation['import'],
        );
    }

    /**
     * @return array<string, string> module key => absolute module dir
     */
    private function moduleDirectories(): array
    {
        $out = [];

        foreach (scandir($this->modulesPath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }

            $dir = $this->modulesPath . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($dir)) {
                $out[$entry] = $dir;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function declaredModuleDependencies(string $moduleDir): array
    {
        $jsonPath = $moduleDir . DIRECTORY_SEPARATOR . 'module.json';

        if (!is_file($jsonPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($jsonPath), true);

        if (!is_array($decoded)) {
            return [];
        }

        // dependencies.modules: object keyed by module name; dependencies.suggests: soft, object or list.
        $modules = $decoded['dependencies']['modules'] ?? [];
        $suggests = $decoded['dependencies']['suggests'] ?? [];
        $names = [
            ...( is_array($modules) ? array_keys($modules) : [] ),
            ...( is_array($suggests) ? ( array_is_list($suggests) ? $suggests : array_keys($suggests) ) : [] ),
        ];

        return array_values(array_unique(array_filter($names, static fn($k): bool => is_string($k) && $k !== '')));
    }

    /**
     * @return list<string> absolute PHP file paths (Tests/ excluded)
     */
    private function phpFiles(string $moduleDir): array
    {
        $files = [];

        foreach (ProjectFiles::under($moduleDir) as $path) {
            // Relative path: a Tests/ folder is skipped only inside the module, not by an outer tests segment.
            $relative = str_replace('\\', '/', substr($path, strlen($moduleDir)));
            $relative = '/' . ltrim($relative, '/');

            if (str_contains($relative, '/Tests/') || str_contains($relative, '/tests/')) {
                continue;
            }

            $files[] = $path;
        }

        return $files;
    }

    /**
     * Fully-qualified module class references from use statements.
     *
     * @return list<string>
     */
    private function moduleImports(string $file): array
    {
        $source = (string) file_get_contents($file);
        $imports = [];

        if (preg_match_all(
            '/^\s*use\s+(Flute\\\\Modules\\\\[A-Za-z0-9_\\\\]+)\s*(?:as\s+\w+)?\s*;/m',
            $source,
            $matches,
        )) {
            foreach ($matches[1] as $fqcn) {
                $imports[] = ltrim($fqcn, '\\');
            }
        }

        return $imports;
    }

    /**
     * Split `Flute\Modules\<Module>\<Segment>\...` into [module, firstSegment].
     *
     * @return array{0:?string,1:?string}
     */
    private function splitImport(string $fqcn): array
    {
        $parts = explode('\\', $fqcn);

        if (count($parts) < 4 || $parts[0] !== 'Flute' || $parts[1] !== 'Modules') {
            return [null, null];
        }

        return [$parts[2], $parts[3]];
    }

    /**
     * @return array{type:string,module:string,target:string,import:string,file:string}
     */
    private function violation(
        string $type,
        string $module,
        string $target,
        string $import,
        string $file,
    ): array {
        return [
            'type' => $type,
            'module' => $module,
            'target' => $target,
            'import' => $import,
            'file' => $file,
        ];
    }
}
