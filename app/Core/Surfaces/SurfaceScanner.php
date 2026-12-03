<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces;

use Flute\Core\Router\ControllerScanner;
use Flute\Core\Surfaces\Attributes\Surface;
use ReflectionClass;

/**
 * Attribute discovery for surfaces — same idiom as #[Route] controllers:
 * Shares ControllerScanner's walk and class-name derivation, so surfaces and routes never disagree about a directory.
 */
final class SurfaceScanner
{
    public function __construct(
        private readonly ControllerScanner $scanner = new ControllerScanner(),
    ) {
    }

    /**
     * Registers every class carrying a {@see Surface} attribute; returns the provider count (a class may carry several).
     *
     * @param list<string> $directories
     */
    public function scanInto(SurfaceRegistry $registry, array $directories, string $namespace): int
    {
        $definitions = $this->extractDefinitions($directories, $namespace);
        $this->register($registry, $definitions);

        return count($definitions);
    }

    /**
     * Cached variant for boot wiring: debug fingerprints the tree for hot-reload; production trusts a token until cache:clear or deploy.
     *
     * @param list<string> $directories
     */
    public function scanCached(SurfaceRegistry $registry, array $directories, string $namespace): int
    {
        $fingerprint = is_debug() ? $this->scanner->directoriesFingerprint($directories) : 'stable';
        $cacheKey = 'surface_defs_v1_' . md5(implode('|', $directories) . '_' . $namespace . '_' . $fingerprint);
        $ttl = is_debug() ? 30 : 86400;

        try {
            $definitions = cache()->callback(
                $cacheKey,
                fn(): array => $this->extractDefinitions($directories, $namespace),
                $ttl,
            );
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs()->error('Surface scan failed: ' . $e->getMessage(), ['exception' => $e]);
            }

            if (function_exists('is_debug') && is_debug()) {
                throw $e;
            }

            return 0;
        }

        $this->register($registry, $definitions);

        return count($definitions);
    }

    /**
     * @param list<string> $directories
     * @return list<array{key: string, class: class-string, order: int, permission: ?string}>
     */
    private function extractDefinitions(array $directories, string $namespace): array
    {
        $definitions = [];

        foreach ($this->scanner->scan($directories, $namespace) as $className) {
            if (!class_exists($className)) {
                continue;
            }

            $reflection = new ReflectionClass($className);
            if ($reflection->isAbstract()) {
                continue;
            }

            foreach ($reflection->getAttributes(Surface::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $surface = $attribute->newInstance();
                $definitions[] = [
                    'key' => $surface->key(),
                    'class' => $className,
                    'order' => $surface->order,
                    'permission' => $surface->permission,
                ];
            }
        }

        return $definitions;
    }

    /**
     * @param list<array{key: string, class: class-string, order: int, permission: ?string}> $definitions
     */
    private function register(SurfaceRegistry $registry, array $definitions): void
    {
        foreach ($definitions as $definition) {
            $registry->add($definition['key'], $definition['class'], $definition['order'], $definition['permission']);
        }
    }
}
