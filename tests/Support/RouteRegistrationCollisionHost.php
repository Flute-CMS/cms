<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Flute\Core\Router\Concerns\HandlesRouteRegistration;
use Symfony\Component\Routing\RouteCollection;

/**
 * Host for HandlesRouteRegistration without booting the real Router (container + events).
 */
final class RouteRegistrationCollisionHost
{
    use HandlesRouteRegistration;

    public RouteCollection $routes;
    public RouteCollection $frontCompilableRoutes;
    public RouteCollection $adminCompilableRoutes;
    public RouteCollection $frontDynamicRoutes;
    public RouteCollection $adminDynamicRoutes;

    protected array $groupStack = [];
    protected array $registeredDynamicRoutes = [];
    protected ?array $routePathIndex = null;

    public function __construct()
    {
        $this->routes = new RouteCollection();
        $this->frontCompilableRoutes = new RouteCollection();
        $this->adminCompilableRoutes = new RouteCollection();
        $this->frontDynamicRoutes = new RouteCollection();
        $this->adminDynamicRoutes = new RouteCollection();
    }
}
