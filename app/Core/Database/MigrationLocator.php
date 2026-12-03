<?php

declare(strict_types = 1);

namespace Flute\Core\Database;

use Flute\Core\Database\Entities\Module;
use Throwable;

final class MigrationLocator
{
    public const CORE_LABEL = 'core';

    /**
     * @return array<string,string> label (core|module key) => absolute directory
     */
    public static function directories(): array
    {
        $directories = [self::CORE_LABEL => path(CoreMigrations::DIR)];

        foreach (self::installedModuleKeys() as $key) {
            $dir = path("app/Modules/{$key}/database/migrations");

            if (is_dir($dir)) {
                $directories[$key] = $dir;
            }
        }

        return $directories;
    }

    /**
     * @return array<int,string>
     */
    private static function installedModuleKeys(): array
    {
        try {
            $keys = [];

            foreach (Module::findAll() as $module) {
                if ($module->status !== 'notinstalled') {
                    $keys[] = $module->key;
                }
            }

            return $keys;
        } catch (Throwable) {
            return [];
        }
    }
}
