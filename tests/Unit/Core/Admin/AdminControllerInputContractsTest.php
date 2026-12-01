<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Cycle\ORM\ORMInterface;
use Flute\Admin\Packages\Search\Controllers\AdminSelectController;
use Flute\Admin\Packages\Search\SelectRegistry;
use Flute\Tests\Support\FluteTestCase;

final class AdminControllerInputContractsTest extends FluteTestCase
{
    public function test_admin_select_view_guard_allows_only_safe_admin_view_names(): void
    {
        $controller = new class(
            $this->createStub(SelectRegistry::class),
            $this->createStub(ORMInterface::class),
        ) extends AdminSelectController {
            public function viewAllowed(string $view): bool
            {
                return $this->isAllowedView($view);
            }
        };

        self::assertTrue($controller->viewAllowed('admin::users.cells.name'));
        self::assertTrue($controller->viewAllowed('admin::layouts/sidebar-item'));
        self::assertFalse($controller->viewAllowed('theme::users.cells.name'));
        self::assertFalse($controller->viewAllowed('admin::'));
        self::assertFalse($controller->viewAllowed('admin::../secrets'));
        self::assertFalse($controller->viewAllowed('admin::layouts\\sidebar'));
        self::assertFalse($controller->viewAllowed('admin::layouts//sidebar'));
        self::assertFalse($controller->viewAllowed('admin::<script>'));
    }
}
