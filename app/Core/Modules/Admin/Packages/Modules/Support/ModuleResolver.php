<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Support;

use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Resolves a ModuleInformation from the trusted string key, so the IDOR gate and the mutation see the same record.
 */
final class ModuleResolver
{
    /**
     * @return callable(PageContext): ?object
     */
    public static function guard(): callable
    {
        return static fn(PageContext $c): ?object => self::resolve((string) $c->input('id'));
    }

    public static function resolve(string $key): ?ModuleInformation
    {
        $key = trim($key);
        if ($key === '') {
            return null;
        }

        $manager = app(ModuleManager::class);

        if (!$manager->issetModule($key)) {
            return null;
        }

        $module = $manager->getModule($key);
        ManifestTexts::load([$module]);

        return $module;
    }
}
