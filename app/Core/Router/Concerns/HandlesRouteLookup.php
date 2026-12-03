<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

use Exception;
use Symfony\Component\Routing\Generator\CompiledUrlGenerator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Symfony\Component\Routing\RouteCollection;

trait HandlesRouteLookup
{
    /** @var UrlGenerator|null */
    private ?UrlGenerator $urlGenerator = null;

    private ?CompiledUrlGenerator $compiledGenerator = null;

    private ?RouteCollection $addresses = null;

    private ?UrlGenerator $addressGenerator = null;

    private ?RequestContext $context = null;

    /** @var \WeakReference<object>|null */
    private ?\WeakReference $contextOf = null;

    /**
     * Names an address whose route this request may not register: an admin screen
     * linked from a public page, a page behind a feature switch. A registered route
     * of the same name wins.
     */
    public function address(string $name, string $uri): void
    {
        ( $this->addresses ??= new RouteCollection() )->add($name, new SymfonyRoute($uri));
        $this->addressGenerator = null;
    }

    public function url(string $name, array $parameters = []): string
    {
        // A page links dozens of times: the context is read from the request once, again only for another request.
        $request = request();
        if ($this->contextOf?->get() !== $request || $this->context === null) {
            $this->context = ( new RequestContext() )->fromRequest($request);
            $this->contextOf = \WeakReference::create($request);
        }
        $context = $this->context;

        $urls = $this->deferred !== null ? $this->compiledUrls() : null;

        if ($urls !== null && isset($urls[$name])) {
            $generator = $this->compiledGenerator ??= new CompiledUrlGenerator($urls, $context);
        } elseif ($urls === null && $this->routes->get($name)) {
            $generator = $this->urlGenerator ??= new UrlGenerator($this->routes, $context);
        } elseif ($this->addresses?->get($name)) {
            $generator = $this->addressGenerator ??= new UrlGenerator($this->addresses, $context);
        } else {
            throw new Exception("Route '{$name}' not found.");
        }

        $generator->setContext($context);

        return $generator->generate($name, $parameters);
    }

    public function hasRoute(string $uri, array|string $methods = []): bool
    {
        $uri = '/' . trim($uri, '/');
        $methods = array_map('strtoupper', (array) $methods);
        $this->trackDeferredRoutes();

        if (isset($this->registeredDynamicRoutes[$uri])) {
            if (empty($methods)) {
                return true;
            }

            foreach ($methods as $method) {
                if (in_array($method, $this->registeredDynamicRoutes[$uri], true)) {
                    return true;
                }
            }
        }

        if ($this->routePathIndex === null) {
            $this->buildRoutePathIndex();
        }

        if (!isset($this->routePathIndex[$uri])) {
            return false;
        }

        if (empty($methods)) {
            return true;
        }

        foreach ($this->routePathIndex[$uri] as $routeMethods) {
            if (empty($routeMethods)) {
                return true;
            }

            foreach ($methods as $method) {
                if (in_array($method, $routeMethods, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
