<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\RouteRegistrationCollisionHost;

final class ClosureRouteDefaultsTest extends FluteTestCase
{
    public function test_a_default_set_after_registration_reaches_the_main_table_copy_of_a_closure_route(): void
    {
        $host = new RouteRegistrationCollisionHost();

        $route = $host
            ->addRoute('POST', '/admin/example', static fn() => null)
            ->where('id', '\d+')
            ->defaults('_named_actions', true);

        $listed = $host->routes->get((string) $route->getName());

        self::assertNotSame($route->getSymfonyRoute(), $listed);
        self::assertTrue($listed->getDefault('_named_actions'));
        self::assertSame('dynamic', $listed->getDefault('_controller'));
        self::assertSame('\d+', $listed->getRequirement('id'));
    }
}
