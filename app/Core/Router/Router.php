<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use DI\Container;
use Flute\Core\Events\RoutingStartedEvent;
use Flute\Core\Modules\Auth\Middlewares\IsAuthenticatedMiddleware;
use Flute\Core\Modules\Auth\Middlewares\IsGuestMiddleware;
use Flute\Core\Modules\Page\Middlewares\PagePermissionsMiddleware;
use Flute\Core\Router\Concerns\HandlesAttributeRoutes;
use Flute\Core\Router\Concerns\HandlesMiddlewareResolution;
use Flute\Core\Router\Concerns\HandlesRouteDispatch;
use Flute\Core\Router\Concerns\HandlesRouteGroups;
use Flute\Core\Router\Concerns\HandlesRouteLookup;
use Flute\Core\Router\Concerns\HandlesRouteRegistration;
use Flute\Core\Router\Contracts\RouteInterface;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Router\Middlewares\CanAnyMiddleware;
use Flute\Core\Router\Middlewares\CanMiddleware;
use Flute\Core\Router\Middlewares\CsrfMiddleware;
use Flute\Core\Router\Middlewares\HtmxMiddleware;
use Flute\Core\Router\Middlewares\MaintenanceMiddleware;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Router\Middlewares\RequestIdMiddleware;
use Flute\Core\Router\Middlewares\SiteModeMiddleware;
use Flute\Core\Router\Middlewares\TokenMiddleware;
use Flute\Core\Traits\MacroableTrait;
use Symfony\Component\Routing\RouteCollection;

/**
 * Macros registered by the admin runtime (`AdminPanel`), declared for static analysis.
 *
 * @method static \Flute\Core\Router\Contracts\RouteInterface page(string $url, string $pageClass)
 * @method static void screen(string $url, string $screen)
 */
class Router implements RouterInterface
{
    use HandlesAttributeRoutes;
    use HandlesMiddlewareResolution;
    use HandlesRouteDispatch;
    use HandlesRouteGroups;
    use HandlesRouteLookup;
    use HandlesRouteRegistration;
    use MacroableTrait;

    protected RouteCollection $routes;
    protected RouteCollection $compilableRoutes;
    protected RouteCollection $dynamicRoutes;
    protected RouteCollection $frontCompilableRoutes;
    protected RouteCollection $adminCompilableRoutes;
    protected RouteCollection $frontDynamicRoutes;
    protected RouteCollection $adminDynamicRoutes;

    protected Container $container;

    protected array $middlewareGroups = [
        'web' => ['csrf', 'throttle'],
        'api' => ['throttle', 'ban.check'],
        'default' => ['request.id', 'htmx.shell', 'prefetch.readonly', 'maintenance', 'throttle', 'ban.check'],
    ];

    protected array $groupStack = [];

    protected array $middlewareAliases = [
        'can' => CanMiddleware::class,
        'can.any' => CanAnyMiddleware::class,
        'csrf' => CsrfMiddleware::class,
        'auth' => IsAuthenticatedMiddleware::class,
        // Sudo mode (ElevationService) for controller routes; admin UI actions
        // use ActionDescriptor::requiresElevation() instead.
        'elevated' => \Flute\Core\Auth\Middleware\ElevatedMiddleware::class,
        'htmx' => HtmxMiddleware::class,
        'htmx.shell' => \Flute\Core\Router\Middlewares\HtmxShellMiddleware::class,
        'prefetch.readonly' => \Flute\Core\Router\Middlewares\PrefetchReadOnlyMiddleware::class,
        'guest' => IsGuestMiddleware::class,
        'request.id' => RequestIdMiddleware::class,
        'throttle' => RateLimiterMiddleware::class,
        'token' => TokenMiddleware::class,
        'scope' => \Flute\Core\Api\Http\Middleware\ScopeMiddleware::class,
        // Canonical entry so `/api/v1` write routes carry it regardless of
        // provider boot order (IdempotencyServiceProvider re-registers it too).
        'idempotency' => \Flute\Core\Router\Middlewares\IdempotencyMiddleware::class,
        'api.auth' => \Flute\Core\Api\Http\Middleware\AuthTokenMiddleware::class,
        'link' => \Flute\Core\Api\Http\Middleware\LinkServerMiddleware::class,
        'link.sign' => \Flute\Core\Api\Http\Middleware\LinkSignedResponseMiddleware::class,
        'ban.check' => BanCheckMiddleware::class,
        'maintenance' => MaintenanceMiddleware::class,
        'page.permissions' => PagePermissionsMiddleware::class,
        'site_mode' => SiteModeMiddleware::class,
    ];

    protected ?RouteInterface $currentRoute = null;
    protected array $registeredDynamicRoutes = [];
    protected ?array $routePathIndex = null;

    public function __construct(Container $container)
    {
        $this->routes = new RouteCollection();
        $this->compilableRoutes = new RouteCollection();
        $this->dynamicRoutes = new RouteCollection();
        $this->frontCompilableRoutes = new RouteCollection();
        $this->adminCompilableRoutes = new RouteCollection();
        $this->frontDynamicRoutes = new RouteCollection();
        $this->adminDynamicRoutes = new RouteCollection();
        $this->container = $container;
        $this->deferred = self::deferringByDefault() ? [] : null;

        events()->dispatch(new RoutingStartedEvent($this), RoutingStartedEvent::NAME);
    }

    public function getCurrentRoute(): ?RouteInterface
    {
        return $this->currentRoute;
    }

    public function getRoutes(): RouteCollection
    {
        $this->materializeRoutes();

        return $this->routes;
    }
}
