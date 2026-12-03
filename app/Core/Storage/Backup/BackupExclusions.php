<?php

declare(strict_types = 1);

namespace Flute\Core\Storage\Backup;

use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/** Tables left out of a database dump: logs and derived data a module declares in `module.json` `backup.exclude`. */
final class BackupExclusions
{
    /** @param list<string> $tables full table names, prefix included */
    public function __construct(
        private readonly array $tables = [],
    ) {
    }

    public static function fromModules(ModuleManager $modules, string $prefix = ''): self
    {
        $tables = [];
        foreach ($modules->getModules() as $module) {
            if ($module->status === ModuleManager::NOTINSTALLED) {
                continue;
            }

            try {
                $json = json_decode((string) @file_get_contents($modules->getModuleJson($module->key)), true);
            } catch (Throwable) {
                continue;
            }

            foreach ((array) ( $json['backup']['exclude'] ?? [] ) as $table) {
                if (is_string($table) && preg_match('/^[A-Za-z0-9_]+$/', $table) === 1) {
                    $tables[] = $prefix . $table;
                }
            }
        }

        return new self(array_values(array_unique($tables)));
    }

    public function excludes(string $table): bool
    {
        return in_array($table, $this->tables, true);
    }
}
