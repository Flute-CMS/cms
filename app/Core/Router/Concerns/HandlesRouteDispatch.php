<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

use Clickfwd\Yoyo\Exceptions\HttpException;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Events\OnRouteFoundEvent;
use Flute\Core\Events\RoutingFinishedEvent;
use Flute\Core\Router\CompiledRouteDumper;
use Flute\Core\Router\Contracts\RouteInterface;
use Flute\Core\Router\ForceHttps;
use Flute\Core\Router\MiddlewareRunner;
use Flute\Core\Router\Route;
use Flute\Core\Router\SectionAddress;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\Template;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

trait HandlesRouteDispatch
{
    public function dispatch(FluteRequest $request): Response
    {
        $secureUrl = is_installed()
            ? ForceHttps::target(
                $request,
                (string) config('app.url', ''),
                filter_var(config('app.force_https', false), FILTER_VALIDATE_BOOLEAN),
            )
            : null;
        if ($secureUrl !== null) {
            // 308 keeps a form's method and body; a browser asking for a page gets the permanent 301.
            return new RedirectResponse(
                $secureUrl,
                $request->isMethod('GET') || $request->isMethod('HEAD') ? 301 : 308,
            );
        }

        $this->container->get(Template::class);

        $context = new RequestContext();
        $context->fromRequest($request);

        $isAdmin = is_admin_path();
        $compiles = !is_debug() && !$isAdmin && !( defined('FLUTE_WORKER') && FLUTE_WORKER );
        $fingerprint = $compiles ? $this->routesFingerprint() : null;
        $tables = $fingerprint === null ? $this->matchTables($isAdmin) : null;

        $urlMatcher = null;
        $usedCompiledMatcher = false;

        $cacheFile = '';
        if ($compiles) {
            try {
                $cacheFile = $fingerprint !== null
                    ? CompiledRouteDumper::named('front', $fingerprint)
                    : CompiledRouteDumper::file('front', $tables[0] ?? new RouteCollection());
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — a table that cannot be named is matched as it stands.
            }
        }

        if ($cacheFile !== '') {
            try {
                $urlMatcher = CompiledRouteDumper::matcher($cacheFile, $context);
                $usedCompiledMatcher = $urlMatcher !== null;
            } catch (\Throwable $e) {
                // Corrupt/truncated compiled-routes cache: discard it and fall
                // through to the uncompiled matcher below — a fresh dump is queued.
                @unlink($cacheFile);
                logs()->warning('Corrupt compiled routes cache dropped: ' . $cacheFile . ' (' . $e->getMessage() . ')');
            }

            if (!$usedCompiledMatcher) {
                $tables ??= $this->matchTables($isAdmin);
                $this->queueCompiledMatcher($tables[0], $fingerprint);
                if ($fingerprint !== null) {
                    $this->queueCompiledUrls($fingerprint);
                }
            }
        }

        $urlMatcher ??= new UrlMatcher(( $tables ??= $this->matchTables($isAdmin) )[0], $context);

        $t0 = microtime(true);

        $runMatched = function (array $parameters) use ($request, $t0): Response {
            \Flute\Core\Router\RoutingTiming::add('Route Matching', microtime(true) - $t0);

            $this->container->get(FluteRequest::class)->attributes->add($parameters);

            $this->currentRoute = $this->resolveRoute($parameters);

            $onRouteEvent = events()->dispatch(
                new OnRouteFoundEvent($request, $this->currentRoute),
                OnRouteFoundEvent::NAME,
            );

            if ($onRouteEvent->isPropagationStopped()) {
                throw new HttpException($onRouteEvent->getErrorCode(), $onRouteEvent->getErrorMessage());
            }

            $middleware = $this->gatherMiddleware();
            $pipeline = new MiddlewareRunner($middleware, $request, fn($request) => $this->runRoute(
                $request,
                $parameters,
            ));

            $tPipe = microtime(true);
            $response = $pipeline->run();
            \Flute\Core\Router\RoutingTiming::add('Middleware+Controller', microtime(true) - $tPipe);

            return $response;
        };

        // The outer catch wraps the not-found fallback too: a throw in one catch block is not caught by its sibling.
        // Without this an htmx swap got a bare 500 and failed silently.
        try {
            try {
                /** @var array<array-key, mixed> $parameters */
                $parameters = $urlMatcher->match($request->getPathInfo());
                $response = $runMatched($parameters);
            } catch (ResourceNotFoundException|MethodNotAllowedException $e) {
                $handled = false;

                $tables ??= $this->matchTables($isAdmin);

                if ($usedCompiledMatcher) {
                    try {
                        $fallbackMatcher = new UrlMatcher($tables[0], $context);

                        /** @var array<array-key, mixed> $parameters */
                        $parameters = $fallbackMatcher->match($request->getPathInfo());

                        $this->queueCompiledMatcher($tables[0], $fingerprint);

                        $response = $runMatched($parameters);
                        $handled = true;
                    } catch (ResourceNotFoundException|MethodNotAllowedException) {
                        // @mago-expect lint:no-empty-catch-clause — not in the compiled table: the full router below decides.
                    }
                }

                if (!$handled) {
                    $dynamicMatcher = new UrlMatcher($tables[1], $context);
                    $parameters = null;

                    try {
                        /** @var array<array-key, mixed> $parameters */
                        $parameters = $dynamicMatcher->match($request->getPathInfo());
                    } catch (ResourceNotFoundException|MethodNotAllowedException $dynamicE) {
                        // An API client gets the API envelope, not the site's HTML 404 page.
                        $response = str_starts_with($request->getPathInfo(), '/api/')
                            ? ( new \Flute\Core\Http\ContentNegotiator($request) )->error([
                                'code' => 'not_found',
                                'message' => 'No such API endpoint.',
                                'details' => null,
                            ], 404)
                            : $this->notFoundPage($isAdmin);
                    }

                    if ($parameters !== null) {
                        $response = $runMatched($parameters);
                    }
                }
            }
        } catch (\Throwable $exception) {
            $response = $this->container->get(\Flute\Core\Http\ExceptionHandler::class)->render($exception);
        }

        if ($response->getStatusCode() === 404) {
            $response = SectionAddress::forward($request, $this->sectionAddresses()) ?? $response;
        }

        $event = new RoutingFinishedEvent($response);

        try {
            $event = events()->dispatch($event, RoutingFinishedEvent::NAME);
        } catch (\Throwable $e) {
            if (is_debug()) {
                throw $e;
            }

            if (function_exists('logs')) {
                logs()->error('RoutingFinishedEvent listener failed: ' . $e->getMessage(), ['exception' => $e]);
            }
        }

        if ($event->isPropagationStopped()) {
            $content = $event->getResponse()->getContent();

            throw new HttpException($event->getResponse()->getStatusCode(), $content === false ? null : $content);
        }

        return $event->getResponse();
    }

    /** A guest never gets the admin table: an admin address asks to sign in, and signing in reloads it. */
    private function notFoundPage(bool $isAdmin): Response
    {
        $status = $isAdmin && !user()->isLoggedIn() ? 401 : 404;
        $response = response()->error($status, __($status === 401 ? 'def.auth_required' : 'def.page_not_found'));
        $response->setStatusCode($status);

        return $response;
    }

    /** Compiles the front table ahead of the first request; the admin table is never compiled. */
    public function warmupCompiledRoutes(bool $admin = false): void
    {
        if (is_debug() || $admin) {
            return;
        }

        $fingerprint = $this->routesFingerprint();
        $this->materializeRoutes();
        $dumper = new CompiledRouteDumper();

        $cacheFile = $fingerprint !== null
            ? CompiledRouteDumper::named('front', $fingerprint)
            : CompiledRouteDumper::file('front', $this->frontCompilableRoutes);
        if (!is_file($cacheFile)) {
            $dumper->dump($this->frontCompilableRoutes, $cacheFile);
        }

        if ($fingerprint !== null && !is_file(CompiledRouteDumper::named('urls', $fingerprint))) {
            $dumper->dumpUrls($this->routes, CompiledRouteDumper::named('urls', $fingerprint));
        }
    }

    /** @return array{0: RouteCollection, 1: RouteCollection} what the request is matched against: compilable, closures */
    private function matchTables(bool $isAdmin): array
    {
        $this->materializeRoutes();

        $compilable = new RouteCollection();
        $dynamic = new RouteCollection();
        $compilable->addCollection($this->frontCompilableRoutes);
        $dynamic->addCollection($this->frontDynamicRoutes);
        if ($isAdmin) {
            $compilable->addCollection($this->adminCompilableRoutes);
            $dynamic->addCollection($this->adminDynamicRoutes);
        }

        return [$compilable, $dynamic];
    }

    private function queueCompiledMatcher(RouteCollection $compilable, ?string $fingerprint): void
    {
        if ($fingerprint === null) {
            // Named when it runs: the table may have moved to another address since.
            SWRQueue::queue('router.routes_compiled.front', static function () use ($compilable): void {
                ( new CompiledRouteDumper() )->dump($compilable, CompiledRouteDumper::file('front', $compilable));
            });

            return;
        }

        // The record is gone once the tables are built: a copy of them as they were when the name was taken.
        $copy = clone $compilable;
        SWRQueue::queue('router.routes_compiled.front', static function () use ($copy, $fingerprint): void {
            ( new CompiledRouteDumper() )->dump($copy, CompiledRouteDumper::named('front', $fingerprint));
        });
    }

    protected function resolveRoute(array $parameters): RouteInterface
    {
        $action = $parameters['_controller'] ?? null;
        $routeName = $parameters['_route'] ?? null;
        $middleware = $parameters['_middleware'] ?? [];
        $excludedMiddleware = $parameters['_excluded_middleware'] ?? [];
        unset(
            $parameters['_controller'],
            $parameters['_route'],
            $parameters['_middleware'],
            $parameters['_excluded_middleware'],
        );

        $symfonyRoute = $this->deferred !== null ? $this->deferredRoute((string) $routeName) : null;
        if (!$symfonyRoute instanceof \Symfony\Component\Routing\Route) {
            $this->materializeRoutes();
            $symfonyRoute = $this->routes->get($routeName);
        }

        $route = new Route([], '', $action);
        $route->setSymfonyRoute($symfonyRoute);
        $route->setParameters($parameters);
        $route->name($routeName);

        if (!empty($middleware)) {
            $route->middleware($middleware);
        }

        if (!empty($excludedMiddleware)) {
            $route->withoutMiddleware($excludedMiddleware);
        }

        return $route;
    }

    protected function runRoute(FluteRequest $request, array $parameters): Response
    {
        $start = microtime(true);
        $response = $this->currentRoute->run($request, $parameters, $this->container);
        \Flute\Core\Router\RoutingTiming::add('Controller', microtime(true) - $start);

        return $response;
    }

    protected function buildRoutePathIndex(): void
    {
        if ($this->deferred !== null) {
            $this->indexDeferredPaths();

            return;
        }

        $this->routePathIndex = [];

        foreach ($this->routes->all() as $route) {
            $path = $route->getPath();
            $this->routePathIndex[$path][] = $route->getMethods();
        }
    }
}
