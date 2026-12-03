<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics;

use Flute\Admin\Packages\Diagnostics\Surfaces\ErrorDetailSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Database\Entities\CrashGroup;
use Throwable;

/**
 * Diagnostics package: the built-in crash report viewer, over the local {@see CrashGroup} store.
 */
class DiagnosticsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadTranslations('Resources/lang');

        $this->loadViews('Resources/views', 'admin-diagnostics');

        $this->loadRoutesFromFile('routes.php');

        app(AdminSurfaceRegistry::class)->register(new ErrorDetailSurface());
    }

    public function getPermissions(): array
    {
        return ['admin.boss'];
    }

    public function getPriority(): int
    {
        return 500;
    }

    private const UNRESOLVED_KEY = 'diagnostics.unresolved';

    /**
     * Nav badge count, read on every admin render: cached for a minute, never throws (the table may not exist before migrations).
     */
    public static function unresolvedCount(): int
    {
        try {
            return (int) cache()->callback(
                self::UNRESOLVED_KEY,
                static fn(): int => (int) CrashGroup::query()->where('resolvedAt', null)->count(),
                60,
            );
        } catch (Throwable) {
            return 0;
        }
    }

    public static function forgetUnresolvedCount(): void
    {
        cache()->delete(self::UNRESOLVED_KEY);
    }
}
