<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\BreadcrumbService;
use Flute\Tests\Support\FluteTestCase;

final class BreadcrumbServiceTest extends FluteTestCase
{
    public function test_breadcrumbs_preserve_order_and_nullable_url(): void
    {
        $breadcrumbs = ( new BreadcrumbService() )->add('Home', '/')->add('Users', '/admin/users')->add('Edit user');

        self::assertSame(
            [
                ['title' => 'Home', 'url' => '/'],
                ['title' => 'Users', 'url' => '/admin/users'],
                ['title' => 'Edit user', 'url' => null],
            ],
            $breadcrumbs->all(),
        );
    }
}
