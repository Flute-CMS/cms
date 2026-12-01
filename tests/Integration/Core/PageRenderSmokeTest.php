<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Page\Controllers\PageController;
use Flute\Core\Modules\Page\Controllers\WidgetController;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PageRenderSmokeTest extends IntegrationTestCase
{
    public function test_offline_page_route_renders_real_template_without_page_blocks(): void
    {
        $app = $this->bootApp('/offline');
        $routes = $app->get(RouterInterface::class)->getRoutes();

        $offline = $this->routeFor($routes, '/offline', 'GET');
        self::assertSame([PageController::class, 'offline'], $offline->getDefault('_controller'));

        $request = FluteRequest::create('/offline', 'GET');
        $app->bind(FluteRequest::class, $request);
        $response = $app->get(RouterInterface::class)->dispatch($request);

        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<!DOCTYPE html>', $html);
        self::assertStringContainsString('window.addEventListener', $html);
        self::assertStringNotContainsString('Undefined variable', $html);
    }

    public function test_page_admin_api_routes_keep_csrf_and_permission_middleware(): void
    {
        $routes = $this->bootApp('/api/pages/render-widget')->get(RouterInterface::class)->getRoutes();

        $renderWidget = $this->routeFor($routes, '/api/pages/render-widget', 'POST');
        self::assertSame([WidgetController::class, 'renderWidget'], $renderWidget->getDefault('_controller'));
        self::assertSame(['can:admin.pages', 'csrf'], $renderWidget->getDefault('_middleware'));

        $saveLayout = $this->routeFor($routes, '/api/pages/save-layout', 'POST');
        self::assertSame([WidgetController::class, 'saveLayout'], $saveLayout->getDefault('_controller'));
        self::assertSame(['can:admin.pages', 'csrf'], $saveLayout->getDefault('_middleware'));
    }

    private function routeFor(\Symfony\Component\Routing\RouteCollection $routes, string $path, string $method): Route
    {
        foreach ($routes->all() as $route) {
            if ($route->getPath() === $path && in_array($method, $route->getMethods(), true)) {
                return $route;
            }
        }

        self::fail("{$method} {$path} route is missing.");
    }
}
