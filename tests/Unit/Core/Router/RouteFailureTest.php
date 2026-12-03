<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use DI\Container;
use Exception;
use Flute\Core\Router\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

final class RouteFailureTest extends FluteTestCase
{
    public function test_closure_string_response_is_normalized_to_http_response(): void
    {
        $route = new Route(['GET'], '/closure', static fn(): string => 'closure body');

        $response = $route->run(new FluteRequest(), [], new Container());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('closure body', $response->getContent());
    }

    public function test_object_array_callable_is_resolved_without_container_lookup(): void
    {
        $controller = new RouteFailureFixtureController();
        $route = new Route(['GET'], '/callable', [$controller, 'text']);

        $response = $route->run(new FluteRequest(), [], new Container());

        self::assertSame('controller text', $response->getContent());
    }

    public function test_static_callable_string_action_is_resolved(): void
    {
        $route = new Route(['GET'], '/static-callable', RouteFailureFixtureController::class . '::staticText');

        $response = $route->run(new FluteRequest(), [], new Container());

        self::assertSame('static controller text', $response->getContent());
    }

    public function test_invokable_controller_class_name_is_resolved(): void
    {
        $route = new Route(['GET'], '/invokable', RouteInvokableFixtureController::class);

        $response = $route->run(new FluteRequest(), [], new Container());

        self::assertSame('invoked', $response->getContent());
    }

    public function test_missing_controller_method_fails_with_clear_message(): void
    {
        $route = new Route(['GET'], '/missing-method', [RouteFailureFixtureController::class, 'missing']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Method missing not found in controller');

        $route->run(new FluteRequest(), [], new Container());
    }

    public function test_missing_controller_class_fails_with_clear_message(): void
    {
        $missing = __NAMESPACE__ . '\\MissingRouteFailureController';
        $route = new Route(['GET'], '/missing-class', [$missing, 'index']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("Controller {$missing} not found.");

        $route->run(new FluteRequest(), [], new Container());
    }
}

final class RouteFailureFixtureController
{
    public function text(): string
    {
        return 'controller text';
    }

    public function response(): Response
    {
        return new Response('ok');
    }

    public static function staticText(): string
    {
        return 'static controller text';
    }
}

final class RouteInvokableFixtureController
{
    public function __invoke(): string
    {
        return 'invoked';
    }
}
