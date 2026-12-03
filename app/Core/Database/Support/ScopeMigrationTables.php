<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Schema\Generator\SyncTables;
use Cycle\Schema\GeneratorInterface;
use Cycle\Schema\Registry;
use ReflectionClass;

/**
 * Limits a migration diff to the tables of entities under $dirs; other entities are READONLY_SCHEMA, so their drift is logged, never applied.
 * Must run right before GenerateMigrations.
 */
final class ScopeMigrationTables implements GeneratorInterface // @mago-expect analysis:non-existent-class-like — mago does not index vendor/cycle
{
    /** @var array<int,string> */
    private array $dirs;

    /**
     * @param array<int,string> $dirs entity directories whose tables may change
     */
    public function __construct(array $dirs)
    {
        $this->dirs = array_map(
            static fn(string $dir): string => rtrim((string) ( realpath($dir) ?: $dir ), '/') . '/',
            $dirs,
        );
    }

    public function run(Registry $registry): Registry
    {
        $drift = [];

        foreach ($registry as $entity) {
            if (!$registry->hasTable($entity) || $this->inScope($entity->getClass())) {
                continue;
            }

            if ($registry->getTableSchema($entity)->getComparator()->hasChanges()) {
                $drift[] = $registry->getTable($entity);
            }

            $entity->getOptions()->set(SyncTables::READONLY_SCHEMA, true);
        }

        if ($drift !== [] && function_exists('logs')) {
            logs('database')->warning(
                'Schema drift outside the migration scope was left untouched. '
                    . 'Review it with `php flute generate:migration` (global): '
                    . implode(', ', array_unique($drift)),
            );
        }

        return $registry;
    }

    private function inScope(?string $class): bool
    {
        if ($class === null || !class_exists($class)) {
            return false;
        }

        $file = ( new ReflectionClass($class) )->getFileName();
        if ($file === false) {
            return false;
        }

        $file = (string) ( realpath($file) ?: $file );
        foreach ($this->dirs as $dir) {
            if (str_starts_with($file, $dir)) {
                return true;
            }
        }

        return false;
    }
}
