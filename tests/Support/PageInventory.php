<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Flute\Admin\UI\Page;
use ReflectionClass;

/**
 * Every concrete admin Page has a registered route, and every registered route points at a real Page.
 */
final class PageInventory
{
    /**
     * @return list<array{path:string, route:string, class:string}>
     */
    public static function registeredPages(): array
    {
        $pages = [];

        foreach (self::phpFiles(['app/Core', 'app/Modules']) as $file) {
            $source = (string) file_get_contents($file);

            if (!str_contains($source, 'page(')) {
                continue;
            }

            $uses = self::uses($source);
            $namespace = self::namespace($source);

            // Route is a string literal or a class constant, optionally with a literal tail (`XNav::BASE . '/{id}'`).
            preg_match_all(
                '/(?:Router::|router\(\)->)page\s*\(\s*(?:([\'"])(?<route>.+?)\1|(?<const>\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*::[A-Z_][A-Z0-9_]*)(?:\s*\.\s*([\'"])(?<suffix>.*?)\4)?)\s*,\s*(?<class>\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*?)::class/s',
                $source,
                $matches,
                PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
            );

            foreach ($matches as $match) {
                $route = $match['route'];
                if ($route === null) {
                    [$owner, $constant] = explode('::', (string) $match['const'], 2);
                    $route =
                        (string) constant(self::resolveClass($owner, $namespace, $uses) . '::' . $constant)
                        . ( $match['suffix'] ?? '' );
                }

                $pages[] = [
                    'path' => self::relativePath($file),
                    'route' => $route,
                    'class' => self::resolveClass((string) $match['class'], $namespace, $uses),
                ];
            }
        }

        usort($pages, static fn(array $a, array $b): int => [$a['class'], $a['route']] <=> [$b['class'], $b['route']]);

        return array_values($pages);
    }

    /**
     * @return list<class-string<Page>>
     */
    public static function concretePageClasses(): array
    {
        $classes = [];

        foreach (self::phpFiles(['app/Core', 'app/Modules']) as $file) {
            $source = (string) file_get_contents($file);

            if (!str_contains($source, 'extends Page')) {
                continue;
            }

            $namespace = self::namespace($source);
            $class = self::className($source);

            if ($namespace === null || $class === null) {
                continue;
            }

            $fqcn = $namespace . '\\' . $class;

            if (!class_exists($fqcn) || !is_subclass_of($fqcn, Page::class)) {
                continue;
            }

            $reflection = new ReflectionClass($fqcn);
            if (!$reflection->isAbstract()) {
                $classes[] = $fqcn;
            }
        }

        sort($classes);

        return array_values(array_unique($classes));
    }

    /**
     * @param list<string> $roots
     * @return list<string>
     */
    private static function phpFiles(array $roots): array
    {
        $files = [];
        $projectRoot = dirname(__DIR__, 2);

        foreach ($roots as $root) {
            $rootPath = $projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root);
            $files = [...$files, ...ProjectFiles::under($rootPath)];
        }

        return $files;
    }

    private static function namespace(string $source): ?string
    {
        preg_match('/^namespace\s+([^;]+);/m', $source, $match);

        return $match[1] ?? null;
    }

    private static function className(string $source): ?string
    {
        preg_match('/\bclass\s+([A-Za-z_][A-Za-z0-9_]*)\s+extends\s+Page\b/', $source, $match);

        return $match[1] ?? null;
    }

    /**
     * @return array<string,string>
     */
    private static function uses(string $source): array
    {
        preg_match_all('/^use\s+([^;]+);/m', $source, $matches);

        $uses = [];

        foreach ($matches[1] ?? [] as $use) {
            if (str_starts_with($use, 'function ') || str_starts_with($use, 'const ')) {
                continue;
            }

            if (str_contains($use, ',')) {
                continue;
            }

            $parts = preg_split('/\s+as\s+/i', trim($use));
            $fqcn = ltrim($parts[0], '\\');
            $alias = $parts[1] ?? basename(str_replace('\\', '/', $fqcn));
            $uses[$alias] = $fqcn;
        }

        return $uses;
    }

    /**
     * @param array<string,string> $uses
     */
    private static function resolveClass(string $class, ?string $namespace, array $uses): string
    {
        $class = ltrim($class, '\\');
        $head = strtok($class, '\\') ?: $class;

        if (isset($uses[$head])) {
            return $uses[$head] . substr($class, strlen($head));
        }

        if (str_contains($class, '\\')) {
            return $class;
        }

        return $namespace ? $namespace . '\\' . $class : $class;
    }

    private static function relativePath(string $path): string
    {
        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;

        return str_replace('\\', '/', str_replace($root, '', $path));
    }
}
