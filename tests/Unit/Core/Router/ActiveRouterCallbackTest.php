<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\ActiveRouter\ActiveRouter;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;

final class ActiveRouterCallbackTest extends FluteTestCase
{
    public function test_array_action_from_an_attribute_route(): void
    {
        self::assertSame(['App\\PostController', 'show'], $this->callbackOf(['App\\PostController', 'show']));
    }

    public function test_string_action_with_method(): void
    {
        self::assertSame(['App\\PostController', 'show'], $this->callbackOf('App\\PostController@show'));
    }

    public function test_closure_action_has_no_callback(): void
    {
        self::assertNull($this->callbackOf(static fn() => null));
    }

    public function test_no_current_route_has_no_callback(): void
    {
        $router = $this->createMock(RouterInterface::class);
        $router->method('getCurrentRoute')->willReturn(null);

        self::assertNull(( new ActiveRouter(new FluteRequest(), $router) )->currentCallback());
    }

    /**
     * @return array{0: string, 1: ?string}|null
     */
    private function callbackOf(mixed $action): ?array
    {
        $router = $this->createMock(RouterInterface::class);
        $router->method('getCurrentRoute')->willReturn(new Route(['GET'], '/posts', $action));

        return ( new ActiveRouter(new FluteRequest(), $router) )->currentCallback();
    }
}
