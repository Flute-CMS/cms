<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

use DI\Container;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Registers the `admin-ui::` view namespace. Not in bootstrap/app.php yet, so it stays inert until added there.
 */
final class AdminUIShellServiceProvider extends AbstractServiceProvider
{
    /**
     * @return list<string>
     */
    public function contexts(): array
    {
        return ['admin'];
    }

    public function boot(Container $container): void
    {
        $this->addNamespace('admin-ui', path('app/Core/Modules/Admin/UI/Resources/views'));
    }
}
