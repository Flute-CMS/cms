<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Assistant;

use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * The base AI panel: `/admin/ai` stays an address of the panel whether or not an implementation serves it.
 * Initialized last; when nothing claimed `/admin/ai` the workspace opens locked, with the next step from ai()->offer().
 */
final class AssistantPackage extends AbstractAdminPackage
{
    public const PATH = '/admin/ai';

    public function initialize(): void
    {
        parent::initialize();
        app(SurfaceRegistry::class)->add(SurfaceKeys::ADMIN_NAV, AssistantNav::class);

        foreach (router()->getRoutes()->all() as $route) {
            if ($route->getPath() === self::PATH) {
                return;
            }
        }

        $this->loadRoutesFromFile('routes.php');
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.ai'];
    }

    public function getPriority(): int
    {
        return PHP_INT_MAX;
    }
}
